<?php
defined( 'ABSPATH' ) || exit;
require_once __DIR__ . '/class-mi-management-booking-repository.php';

/** Lettura su richiesta. Nessun aggiornamento di prenotazioni, inventario o code. */
final class MI_Room_Diagnostics {
	public static function read( $event_id ) {
		global $wpdb;
		$event_id = absint( $event_id );
		if ( ! $event_id || ! MI_Portal_Management::allowed() || ! MI_Access::can_access_event( $event_id ) ) {
			return new WP_Error( 'mi_room_diagnostics_scope', 'Evento non accessibile.' );
		}
		$payments = MI_Portal_Payments::allowed();
		$minutes = max( 1, (int) apply_filters( 'mi_room_diagnostics_minutes', 30, $event_id ) );
		$before = MI_Event_Read_Cache::state( $event_id );
		$snapshot = MI_Room_Availability::snapshot( $event_id );
		$rooms = ( new MI_Management_Booking_Repository( $wpdb ) )->rooms( $event_id );
		// Includere anche gli inattivi nella numerazione, come booking() nella scheda.
		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT r.id AS rid,r.order_code,r.status AS booking,r.expires_at,r.workspace_last_error,
			        r.waitlist_partial_type,r.capacity_released_at,p.id,p.status,p.first_name,p.last_name,p.options_json,p.room_code
			 FROM {$wpdb->prefix}mi_registrations r JOIN {$wpdb->prefix}mi_participants p ON p.registration_id=r.id
			 WHERE r.event_id=%d AND r.status IN ('CONFIRMED','PENDING_PAYMENT','TRAVEL_PENDING','WAITLIST_OFFERED','WAITLISTED')
			 ORDER BY r.id,p.id", $event_id
		), ARRAY_A );
		if ( $wpdb->last_error || ! is_array( $rows ) ) throw new RuntimeException( 'Lettura incompleta.' );
		if ( $before['token'] !== MI_Event_Read_Cache::state( $event_id )['token'] ) {
			return new WP_Error( 'mi_room_diagnostics_changed', 'Le iscrizioni sono cambiate. Ripeti la verifica.' );
		}
		$now = time();
		$report = self::analyse( $snapshot, $rooms, $rows, $payments, $now, $minutes );
		$report['checked'] = wp_date( 'd/m/Y H:i:s', $now );
		return $report;
	}

	private static function analyse( $snapshot, $rooms, $rows, $payments, $now, $minutes ) {
		$cfg = $snapshot['config'];
		$required = MI_Room_Availability::required_by_group( $snapshot );
		$inventory = array_column( $rooms, 'capacity', 'code' );
		$groups = array( 'SINGOLA' => 'Singole', 'DOPPIA' => 'Doppie', 'TRIPLA' => 'Triple', 'MULTIPLA_BEDS' => 'Posti in multipla' );
		$committed = array_fill_keys( array_keys( $groups ), 0 );
		$keys = MI_Room_Availability::OPTION_TO_GROUP;
		$keys['alloggio-multipla'] = 'MULTIPLA_BEDS';
		foreach ( $keys as $opt => $key ) $committed[$key] += (int) ( $snapshot['committed_by_option'][$opt] ?? 0 );
		$alerts = $excess = $full = $physical = array();
		$missing = count( $snapshot['missing_room_codes'] ?? array() );
		$legacy = count( $snapshot['nonstandard_codes'] ?? array() );
		if ( $missing || $legacy ) {
			$alerts[] = array( 'level' => 'critical', 'text' => "Codici assegnati senza camera fisica: $missing. Codici fisici fuori formato: $legacy. Verifica le assegnazioni prima di modificare l’inventario." );
		}
		foreach ( $groups as $key => $label ) $physical[$key] = 0;
		foreach ( $inventory as $code => $capacity ) {
			$kind = MI_Room_Availability::room_code_kind( $code, $snapshot['double_configs'] );
			if ( in_array( $kind, array( 'D', 'DM', 'DS' ), true ) ) ++$physical['DOPPIA'];
			elseif ( 'MULTIPLA' === $kind ) $physical['MULTIPLA_BEDS'] += (int) $capacity;
			elseif ( isset( $physical[$kind] ) ) ++$physical[$kind];
		}
		if ( ! empty( $cfg['enforced'] ) ) {
			$probe = array( 'SINGOLA' => 'alloggio-singola', 'DOPPIA' => 'alloggio-doppia-separati', 'TRIPLA' => 'alloggio-tripla', 'MULTIPLA_BEDS' => 'alloggio-multipla' );
			$beds = array( 'SINGOLA' => 1, 'DOPPIA' => 2, 'TRIPLA' => 3, 'MULTIPLA_BEDS' => 1 );
			foreach ( $groups as $key => $label ) {
				$limit = (int) ( $cfg['quantities'][$key] ?? 0 );
				$need = max( (int) $required[$key], (int) ceil( $committed[$key] / $beds[$key] ) );
				if ( $need > $limit ) {
					$excess[$key] = true;
					$alerts[] = array( 'level' => 'critical', 'text' => "$label · fabbisogno $need su $limit, persone impegnate $committed[$key]." );
				}
				if ( $physical[$key] !== $limit ) {
					$alerts[] = array( 'level' => 'check', 'text' => "$label · inventario dichiarato $limit, quantità ricavata dai codici $physical[$key]." );
				}
				$full[$key] = is_wp_error( MI_Room_Availability::validate_request( $snapshot, array( $probe[$key] ) ) );
			}
		}
		$expected = array( 'SINGOLA' => 'SINGOLA', 'TRIPLA' => 'TRIPLA', 'MULTIPLA' => 'MULTIPLA_BEDS', 'D' => 'DOPPIA', 'DS' => 'DOPPIA', 'DM' => 'DOPPIA' );
		$occupants = $people = $numbers = array();
		foreach ( $rows as $p ) {
			$rid = $p['rid'];
			$numbers[$rid] = ( $numbers[$rid] ?? 0 ) + 1;
			if ( 'ACTIVE' !== $p['status'] ) continue;
			$room = trim( (string) $p['room_code'] );
			$partial = 'WAITLIST_OFFERED' === $p['booking'] && ! empty( $p['waitlist_partial_type'] );
			$excluded = 'WAITLISTED' === $p['booking'] || $partial || ! empty( $p['capacity_released_at'] );
			if ( $excluded && '' === $room ) continue;
			$opt = MI_Room_Availability::extract_accommodation_code( $p['options_json'] );
			$key = $keys[$opt] ?? '';
			if ( ! $key && '' === $room ) continue;
			$id = (int) $p['id'];
			$issues = array();
			if ( '' !== $room ) {
				$occupants[$room][] = $id;
				if ( ! isset( $inventory[$room] ) ) $issues['unknown'] = 'Codice assente in inventario';
				$kind = MI_Room_Availability::room_code_kind( $room, $snapshot['double_configs'] );
				if ( ! $key || $excluded ) $issues['mismatch'] = 'Assegnazione da verificare';
				elseif ( ( isset( $expected[$kind] ) && $expected[$kind] !== $key )
					|| ( 'DM' === $kind && 'alloggio-doppia-matrimoniale' !== $opt )
					|| ( 'DS' === $kind && 'alloggio-doppia-separati' !== $opt ) ) $issues['mismatch'] = 'Tipologia e camera non corrispondono';
			} elseif ( 'WAITLIST_OFFERED' !== $p['booking'] ) {
				$issues['unassigned'] = ! empty( $full[$key] ) ? 'Da assegnare · disponibilità esaurita' : 'Da assegnare';
			}
			$deadline = '';
			if ( $payments && 'PENDING_PAYMENT' === $p['booking'] && ! $excluded ) {
				$ts = $p['expires_at'] ? strtotime( $p['expires_at'] . ' UTC' ) : false;
				if ( $ts ) $deadline = wp_date( 'd/m/Y H:i', $ts );
				if ( in_array( $p['workspace_last_error'], array( 'payment_expiry_review_required', 'payment_deadline_review_required' ), true ) ) {
					$issues['pending'] = 'Verifica manuale richiesta';
				} elseif ( $ts && $ts <= $now - $minutes * 60 ) {
					$issues['pending'] = 'Termine superato da ' . (int) floor( ( $now - $ts ) / 60 ) . ' min';
				}
			}
			$people[$id] = array(
				'order' => $p['order_code'], 'number' => $numbers[$rid], 'name' => trim( $p['last_name'] . ' ' . $p['first_name'] ),
				'room' => $room, 'type' => MI_Room_Availability::option_label( $opt ), 'issues' => $issues,
				'booking' => $p['booking'], 'deadline' => $deadline, 'released' => ! empty( $p['capacity_released_at'] ),
				'group' => $key, 'context' => ! $excluded && isset( $excess[$key] ),
			);
		}
		foreach ( $occupants as $code => $ids ) {
			if ( ! isset( $inventory[$code] ) || count( $ids ) <= (int) $inventory[$code] ) continue;
			$assigned = count( $ids );
			$capacity = (int) $inventory[$code];
			$text = 'Camera ' . $code . ' · ' . $assigned . ( 1 === $assigned ? ' persona assegnata' : ' persone assegnate' )
				. ' · capienza ' . $capacity . ( 1 === $capacity ? ' posto.' : ' posti.' );
			$alerts[] = array( 'level' => 'critical', 'text' => $text );
			foreach ( $ids as $id ) $people[$id]['issues']['capacity'] = 'Capienza superata';
		}
		$result = array();
		foreach ( $people as $person ) {
			if ( ! $person['issues'] && ! $person['context'] ) continue;
			$person['level'] = isset( $person['issues']['capacity'] ) ? 'critical' : ( array_diff( array_keys( $person['issues'] ), array( 'unassigned' ) ) ? 'check' : 'info' );
			if ( isset( $person['issues']['unassigned'] ) && ! empty( $full[$person['group']] ) ) $person['level'] = 'check';
			$result[] = $person;
		}
		return array( 'alerts' => $alerts, 'people' => $result, 'payments' => $payments, 'minutes' => $minutes, 'enforced' => ! empty( $cfg['enforced'] ) );
	}
}

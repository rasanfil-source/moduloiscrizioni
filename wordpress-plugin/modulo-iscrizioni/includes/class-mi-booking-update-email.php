<?php
defined( 'ABSPATH' ) || exit;

/** Coda transazionale delle notifiche per le modifiche della segreteria; non registra pagamenti. */
final class MI_Booking_Update_Email {
	public static function snapshot( $id, array $changes = array() ) {
		global $wpdb;
		$r = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}mi_registrations WHERE id=%d", $id ), ARRAY_A );
		if ( $wpdb->last_error ) throw new RuntimeException( 'Prenotazione non disponibile per la comunicazione.' );
		if ( ! $r || ! in_array( $r['status'], array( 'CONFIRMED', 'PENDING_PAYMENT' ), true ) || ! is_email( $r['buyer_email'] ) ) return null;
		$payments = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}mi_payments WHERE registration_id=%d ORDER BY id", $id ), ARRAY_A );
		if ( $wpdb->last_error ) throw new RuntimeException( 'Pagamenti non disponibili per la comunicazione.' );
		$position = null;
		try {
			$position = MI_Payment_People::read( $r, $payments );
		} catch ( InvalidArgumentException $error ) {
			// Una ripartizione storica incoerente non deve annullare una modifica
			// gestionale: accodiamo l’email senza importi e chiediamo verifica.
		}
		$people = $wpdb->get_results( $wpdb->prepare( "SELECT id,first_name,last_name,options_json,room_code,extra_json,status FROM {$wpdb->prefix}mi_participants WHERE registration_id=%d ORDER BY id", $id ), ARRAY_A );
		if ( $wpdb->last_error ) throw new RuntimeException( 'Partecipanti non disponibili per la comunicazione.' );
		$title = get_the_title( $r['event_id'] );
		$buyer_name = trim( ( $r['buyer_first_name'] ?? '' ) . ' ' . ( $r['buyer_last_name'] ?? '' ) );
		$lines = array( 'Buongiorno' . ( $buyer_name ? ' ' . $buyer_name : '' ) . ',', '', 'La segreteria ha aggiornato la prenotazione per ' . $title . '.', 'Di seguito la situazione attuale.' );
		$individual = is_array( $position ) ? array_column( $position['people'], null, 'id' ) : array();
		$managed = in_array( $r['economic_mode'], array( 'FULL_PAYMENT', 'DEPOSIT_BALANCE' ), true );
		$money = static function ( $cents ) { return number_format( $cents / 100, 2, ',', '.' ) . ' €'; };
		$summaries = array();
		foreach ( $people as $person ) {
			if ( 'ACTIVE' !== $person['status'] ) continue;
			$lines[] = ''; $lines[] = trim( $person['first_name'] . ' ' . $person['last_name'] );
			$options = json_decode( $person['options_json'] ?: '[]', true ) ?: array();
			foreach ( $options as $option ) if ( ! empty( $option['quantity'] ) ) $lines[] = '- ' . $option['name'] . ( (int) $option['quantity'] > 1 ? ' × ' . (int) $option['quantity'] : '' );
			if ( $person['room_code'] ) $lines[] = 'Camera: ' . $person['room_code'];
			$fields = json_decode( $person['extra_json'] ?: '{}', true ) ?: array();
			if ( ! empty( $fields['pullman'] ) ) $lines[] = 'Pullman assegnato: ' . $fields['pullman'];
			$p = $individual[$person['id']] ?? null;
			if ( $managed && $p && $position['quotes_known'] && $position['payments_known'] ) {
				$summaries[count( $lines )] = array( 'Quota' => $money( $p['total'] ), 'Versato netto' => $money( $p['paid'] ), $p['paid'] > $p['total'] ? 'Importo versato in più' : 'Residuo da versare' => $money( abs( $p['total'] - $p['paid'] ) ) );
				$lines[] = 'Quota: ' . $money( $p['total'] ) . ' — Versato netto: ' . $money( $p['paid'] );
				$lines[] = $p['paid'] > $p['total'] ? 'Importo versato in più: ' . $money( $p['paid'] - $p['total'] ) : 'Residuo da versare: ' . $money( max( 0, $p['total'] - $p['paid'] ) );
			}
		}
		$common = json_decode( $r['order_options_json'] ?? '[]', true ) ?: array();
		if ( $common ) {
			$lines[] = ''; $lines[] = 'Servizi comuni della prenotazione:';
			foreach ( $common as $option ) if ( ! empty( $option['quantity'] ) ) $lines[] = '- ' . ( $option['name'] ?? $option['code'] ) . ' × ' . (int) $option['quantity'];
		}
		if ( $managed && is_array( $position ) ) {
			$summary = MI_Payment_People::summary( $position );
			$lines[] = ''; $lines[] = $summary['totals_known'] ? 'Quota complessiva dei partecipanti attivi: ' . $money( $summary['total'] ) : 'Quota complessiva da verificare con la segreteria.';
			if ( ! $position['quotes_known'] || ! $position['payments_known'] ) $lines[] = 'La situazione individuale dei versamenti è in verifica presso la segreteria.';
		} elseif ( $managed ) {
			$lines[] = ''; $lines[] = 'La situazione economica è da verificare con la segreteria.';
		}
		$lines[] = ''; $lines[] = 'Per chiarimenti è possibile contattare la segreteria.';
		$snapshot = MI_Modello_Email::crea_istantanea( (int) $r['event_id'], array() );
		// Una notifica di modifica gestionale e distinta dalla conferma iniziale.
		$snapshot['attivo'] = true;
		$snapshot['oggetto'] = 'Prenotazione aggiornata — ' . $title;
		$snapshot['titolo'] = 'Prenotazione aggiornata';
		$snapshot['preheader'] = 'Servizi, assegnazioni e situazione aggiornata.';
		if ( $changes ) array_splice( $lines, 3, 0, array_merge( array( '', 'Modifiche della segreteria' ), $changes, array( '' ) ) );
		$snapshot['testo'] = implode( "\n", $lines );
		$snapshot['html'] = '';
		$start = 0;
		foreach ( $summaries as $index => $summary ) {
			$index += $changes ? count( $changes ) + 3 : 0;
			$snapshot['html'] .= MI_Modello_Email::formatta_comunicazione( implode( "\n", array_slice( $lines, $start, $index - $start ) ) );
			$snapshot['html'] .= MI_Modello_Email::riepilogo_email( $summary );
			$start = $index + 2;
		}
		$snapshot['html'] .= MI_Modello_Email::formatta_comunicazione( implode( "\n", array_slice( $lines, $start ) ) );
		$snapshot['identificativo'] = array( 'modalita' => 'NONE', 'codice' => '', 'payload_qr' => '' );
		$snapshot['gestione_partecipanti'] = array();
		$snapshot['status_url'] = $managed ? MI_Portal::balance_url( $id, $r['order_code'], $r['buyer_email'] ) : '';
		return array( 'event_id' => (int) $r['event_id'], 'recipient' => $r['buyer_email'], 'email_preview' => $snapshot );
	}
	/** Da chiamare nella stessa transazione della modifica registrata nel log. */
	public static function describe_changes( array $detail ) {
		$lines = array();
		foreach ( $detail['people'] ?? array( $detail ) as $person ) {
			$prefix = empty( $person['name'] ) ? '' : $person['name'] . ' — ';
			foreach ( array( 'type' => 'Sistemazione', 'room' => 'Camera' ) as $key => $label ) {
				if ( isset( $person["before_$key"], $person["after_$key"] ) && $person["before_$key"] !== $person["after_$key"] ) {
					$lines[] = '- ' . $prefix . $label . ': ' . ( $person["before_$key"] ?: 'da assegnare' ) . ' → ' . ( $person["after_$key"] ?: 'da assegnare' );
				}
			}
			$before = array_column( $person['before_options'] ?? array(), null, 'code' );
			$after = array_column( $person['after_options'] ?? array(), null, 'code' );
			foreach ( $after + $before as $code => $option ) {
				$old = (int) ( $before[$code]['quantity'] ?? 0 );
				$new = (int) ( $after[$code]['quantity'] ?? 0 );
				if ( $old === $new ) continue;
				$service = $option['name'] ?? $code;
				if ( 0 === $old && 1 === $new ) $change = 'Servizio aggiunto: ' . $service;
				elseif ( 1 === $old && 0 === $new ) $change = 'Servizio rimosso: ' . $service;
				else $change = $service . ': da ' . $old . ' a ' . $new;
				$lines[] = '- ' . $prefix . $change;
			}
		}
		foreach ( $detail['assignments'] ?? array() as $assignment ) {
			if ( 'room' === ( $assignment['key'] ?? '' ) && $assignment['before'] !== $assignment['after'] ) {
				$lines[] = '- Camera: ' . ( $assignment['before'] ?: 'da assegnare' ) . ' → ' . ( $assignment['after'] ?: 'da assegnare' );
			}
		}
		$amounts = $detail['economics'] ?? $detail;
		if ( isset( $amounts['before_total'], $amounts['after_total'] ) && $amounts['before_total'] !== $amounts['after_total'] ) {
			$money = static fn( $value ) => number_format( $value / 100, 2, ',', '.' ) . ' €';
			$lines[] = '- Quota: ' . $money( $amounts['before_total'] ) . ' → ' . $money( $amounts['after_total'] );
		}
		return $lines;
	}

	public static function enqueue( $id, $event_type, $audit_id, array $detail = array() ) {
		if ( ! in_array( strtolower( $event_type ), array( 'management_change_options', 'management_adjust_due', 'change_accommodation', 'room_assign', 'room_swap' ), true ) ) return;
		global $wpdb;
		$changes = self::describe_changes( $detail );
		$payload = self::snapshot( $id, $changes ); if ( ! $payload ) return;
		$payload['changes'] = $changes;
		$table = $wpdb->prefix . 'mi_email_outbox';
		if ( false === $wpdb->query( $wpdb->prepare( "UPDATE {$table} SET status='SUPERSEDED' WHERE registration_id=%d AND template_type='BOOKING_UPDATED' AND status IN ('PREVIEW','PENDING','TEST_PENDING','FAILED','TEST_FAILED')", $id ) ) ) throw new RuntimeException( 'Coda comunicazioni non aggiornata.' );
		if ( false === $wpdb->insert( $table, array( 'registration_id' => $id, 'recipient' => $payload['recipient'], 'template_type' => 'BOOKING_UPDATED', 'origin_key' => hash( 'sha256', 'booking-update|' . $audit_id ), 'payload_json' => wp_json_encode( $payload ), 'status' => MI_Spedizione_Email::stato_nuova_email( $payload['email_preview'] ), 'created_at' => current_time( 'mysql', true ) ) ) ) throw new RuntimeException( 'Comunicazione non accodata.' );
	}
	public static function refresh( $row ) {
		global $wpdb;
		$newer = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}mi_email_outbox WHERE registration_id=%d AND template_type='BOOKING_UPDATED' AND id>%d ORDER BY id DESC LIMIT 1", $row['registration_id'], $row['id'] ) );
		if ( $wpdb->last_error ) throw new RuntimeException( 'Coda comunicazioni non disponibile.' );
		$previous = json_decode( $row['payload_json'] ?? '', true );
		$changes = (array) ( $previous['changes'] ?? array() );
		$payload = $newer ? null : self::snapshot( (int) $row['registration_id'], $changes );
		if ( $payload ) $payload['changes'] = $changes;
		if ( ! $payload ) {
			if ( false === $wpdb->update( $wpdb->prefix . 'mi_email_outbox', array( 'status' => 'SUPERSEDED', 'processing_started_at' => null ), array( 'id' => $row['id'] ) ) ) throw new RuntimeException( 'Comunicazione superata non archiviata.' );
			return null;
		}
		if ( false === $wpdb->update( $wpdb->prefix . 'mi_email_outbox', array( 'recipient' => $payload['recipient'], 'payload_json' => wp_json_encode( $payload ) ), array( 'id' => $row['id'] ) ) ) throw new RuntimeException( 'Comunicazione non aggiornata.' );
		return $payload;
	}
}

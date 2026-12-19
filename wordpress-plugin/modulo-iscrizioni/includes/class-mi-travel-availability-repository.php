<?php
defined( 'ABSPATH' ) || exit;
require_once __DIR__ . '/class-mi-travel-reader.php';

/** Letture dei passaggi sulla stessa connessione della transazione chiamante. */
final class MI_Travel_Availability_Repository implements MI_Travel_Rows {
	private $db;

	public function __construct( $db ) {
		$this->db = $db;
	}

	private function check() {
		if ( $this->db->last_error ) throw new RuntimeException( 'Gestione passaggi momentaneamente non disponibile.' );
	}

	/** Istante UTC della prima causa nota di indisponibilità del conducente. */
	private static function unavailable_at_sql( $person, $booking ) {
		$dates = array(
			"CASE WHEN $person.status='CANCELLED' THEN $person.cancelled_at END",
			"$booking.capacity_released_at",
			"CASE WHEN $booking.status='PENDING_PAYMENT' THEN $booking.expires_at WHEN $person.status='EXPIRED' OR $booking.status='EXPIRED' THEN $booking.payment_deadline_at END",
		);
		$latest = "'9999-12-31 23:59:59'";
		$dates = array_map( static function ( $date ) use ( $latest ) { return "COALESCE($date,$latest)"; }, $dates );
		return "NULLIF(LEAST(" . implode( ',', $dates ) . "),$latest)";
	}

	/** Quattro contatori senza caricare nominativi o avviare assegnazioni. */
	public function management_overview( $event_id ) {
		$wpdb = $this->db;
		$driver_active = "d.mode='DRIVER' AND d.seats>0 AND dp.status='ACTIVE' AND dr.capacity_released_at IS NULL AND dr.status IN ('CONFIRMED','PENDING_PAYMENT','TRAVEL_PENDING') AND (dr.status<>'PENDING_PAYMENT' OR dr.expires_at IS NULL OR dr.expires_at>%s)";
		$unavailable = self::unavailable_at_sql( 'dp', 'dr' );
		$now = gmdate( 'Y-m-d H:i:s' );
		$row = $wpdb->get_row( $wpdb->prepare(
			"SELECT
				 COALESCE(SUM(CASE WHEN t.mode='NEED' AND (t.state='WAITING' OR (t.state='OFFERED' AND t.offer_expires_at<=%s)) THEN 1 ELSE 0 END),0) waiting,
			 COALESCE(SUM(CASE WHEN t.mode='NEED' AND t.state='ASSIGNED' AND (({$driver_active}) OR (d.mode='DRIVER' AND d.departure_at<=%s AND {$unavailable}>=d.departure_at)) THEN 1 ELSE 0 END),0) assigned,
			 COALESCE(SUM(CASE WHEN t.mode='NEED' AND t.state='OFFERED' AND t.offer_expires_at>%s AND {$driver_active} THEN 1 ELSE 0 END),0) reserved,
				 COALESCE(SUM(CASE WHEN t.mode='DRIVER' AND t.seats>0 AND (r.status<>'PENDING_PAYMENT' OR r.expires_at IS NULL OR r.expires_at>%s) AND t.departure_at>%s THEN GREATEST(0,CAST(t.seats AS SIGNED)-(
			  SELECT COUNT(*) FROM {$wpdb->prefix}mi_travel used
			  JOIN {$wpdb->prefix}mi_participants up ON up.id=used.participant_id AND up.registration_id=used.registration_id
			  JOIN {$wpdb->prefix}mi_registrations ur ON ur.id=used.registration_id AND ur.event_id=used.event_id
			  WHERE used.driver_id=t.participant_id AND used.event_id=t.event_id AND up.status='ACTIVE' AND ur.capacity_released_at IS NULL
				  AND ur.status IN ('CONFIRMED','PENDING_PAYMENT','TRAVEL_PENDING') AND (used.state='ASSIGNED' OR (used.state='OFFERED' AND used.offer_expires_at>%s))
			 )) ELSE 0 END),0) available
			 FROM {$wpdb->prefix}mi_travel t
			 JOIN {$wpdb->prefix}mi_participants p ON p.id=t.participant_id AND p.registration_id=t.registration_id
			 JOIN {$wpdb->prefix}mi_registrations r ON r.id=t.registration_id AND r.event_id=t.event_id
			 LEFT JOIN {$wpdb->prefix}mi_travel d ON d.participant_id=t.driver_id AND d.event_id=t.event_id
			 LEFT JOIN {$wpdb->prefix}mi_participants dp ON dp.id=d.participant_id AND dp.registration_id=d.registration_id
			 LEFT JOIN {$wpdb->prefix}mi_registrations dr ON dr.id=d.registration_id AND dr.event_id=d.event_id
			 WHERE t.event_id=%d AND p.status='ACTIVE' AND r.capacity_released_at IS NULL AND r.status IN ('CONFIRMED','PENDING_PAYMENT','TRAVEL_PENDING')",
				$now, $now, $now, $now, $now, $now, $now, $now, $event_id
		), ARRAY_A );
		$this->check();
		if ( ! is_array( $row ) ) throw new RuntimeException( 'Riepilogo passaggi non disponibile.' );
		return array_map( 'intval', $row );
	}

	public function has_records( $event_id ) {
		$wpdb = $this->db;
		$result = $wpdb->get_var( $wpdb->prepare( "SELECT participant_id FROM {$wpdb->prefix}mi_travel WHERE event_id=%d LIMIT 1", $event_id ) );
		$this->check();
		return (bool) $result;
	}

	public function rows( $event_id, $lock = false, $availability_only = false ) {
		$wpdb = $this->db;
		$columns = $availability_only
			? 't.participant_id,t.driver_id,t.mode,t.seats,t.state,t.offer_expires_at,t.origin,t.departure_at,t.price_cents,p.status person_status,r.status booking_status,r.expires_at booking_expires_at,r.capacity_released_at'
			: self::unavailable_at_sql( 'p', 'r' ) . ' unavailable_at,t.*,p.first_name,p.last_name,p.extra_json,p.ticket_type_code,p.ticket_index,p.status person_status,p.cancellation_actor,r.status booking_status,r.expires_at booking_expires_at,r.buyer_first_name,r.buyer_last_name,r.buyer_email,r.buyer_phone,r.order_code,r.economic_mode,r.capacity_released_at,r.snapshot_json' . ( $lock ? '' : ',r.total_cents booking_total_cents,r.total_qty booking_quantity' );
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT {$columns} FROM {$wpdb->prefix}mi_travel t JOIN {$wpdb->prefix}mi_participants p ON p.id=t.participant_id JOIN {$wpdb->prefix}mi_registrations r ON r.id=t.registration_id WHERE t.event_id=%d ORDER BY t.created_at,t.participant_id" . ( $lock ? ' FOR UPDATE' : '' ), $event_id ), ARRAY_A );
		$this->check();
		return $rows;
	}

	public function needs_ride_locked( $registration_id ) {
		$wpdb = $this->db;
		$value = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}mi_travel t JOIN {$wpdb->prefix}mi_participants p ON p.id=t.participant_id WHERE t.registration_id=%d AND p.status='ACTIVE' AND t.required_ride=1 AND t.state<>'ASSIGNED'", $registration_id ) );
		$this->check();
		return (int) $value > 0;
	}
}

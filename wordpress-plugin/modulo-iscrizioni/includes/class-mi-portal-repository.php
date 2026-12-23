<?php
defined( 'ABSPATH' ) || exit;
require_once __DIR__ . '/class-mi-booking-search.php';

/** Letture del portale. Permessi e decisioni operative restano nei gestori. */
final class MI_Portal_Repository {
	private $db;

	public function __construct( $db ) {
		$this->db = $db;
	}

	public static function current() {
		global $wpdb;
		return new self( $wpdb );
	}

	public function failed() {
		return (bool) $this->db->last_error;
	}

	/** Avvia una transazione o un savepoint annidato. Restituisce 0/1 se attiva, null in caso di errore DB. */
	public function begin_savepoint( $name ) {
		if ( ! is_object( $this->db ) || ! method_exists( $this->db, 'get_var' ) || ! method_exists( $this->db, 'query' ) ) {
			return null;
		}
		$nested = $this->db->get_var( 'SELECT @@in_transaction' );
		if ( null === $nested ) return null;
		$sql = $nested ? 'SAVEPOINT ' . $name : 'START TRANSACTION';
		return false === $this->db->query( $sql ) ? null : (int) $nested;
	}

	public function commit_savepoint( $nested, $name ) {
		$sql = $nested ? 'RELEASE SAVEPOINT ' . $name : 'COMMIT';
		return false !== $this->db->query( $sql );
	}

	public function rollback_savepoint( $nested, $name ) {
		$sql = $nested ? 'ROLLBACK TO SAVEPOINT ' . $name : 'ROLLBACK';
		return false !== $this->db->query( $sql );
	}

	public function registration_exists( $event_id ) {
		$wpdb = $this->db;
		return $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM {$wpdb->prefix}mi_registrations WHERE event_id=%d LIMIT 1", absint( $event_id ) ) );
	}

	public function registration_event( $registration_id, $order_code ) {
		$wpdb = $this->db;
		return absint( $wpdb->get_var( $wpdb->prepare( "SELECT event_id FROM {$wpdb->prefix}mi_registrations WHERE id=%d AND order_code=%s", absint( $registration_id ), sanitize_text_field( (string) $order_code ) ) ) );
	}

	public function verified_booking( $order_code, $event_id ) {
		$wpdb = $this->db;
		return $wpdb->get_row( $wpdb->prepare( "SELECT id,event_id FROM {$wpdb->prefix}mi_registrations WHERE order_code=%s AND event_id=%d LIMIT 1", $order_code, $event_id ), ARRAY_A );
	}

	public function active_participants( $registration_id ) {
		$wpdb = $this->db;
		return $wpdb->get_results( $wpdb->prepare( "SELECT id,first_name,last_name FROM {$wpdb->prefix}mi_participants WHERE registration_id=%d AND status='ACTIVE' ORDER BY id", $registration_id ), ARRAY_A );
	}

	public function event_revisions( $revision_ids ) {
		$wpdb = $this->db;
		$revision_list = implode( ',', array_map( 'absint', $revision_ids ) );
		return $wpdb->get_results( "SELECT event_id,config_json FROM {$wpdb->prefix}mi_event_revisions WHERE id IN ({$revision_list})", ARRAY_A );
	}

	public function participant_event( $participant_id ) {
		$wpdb = $this->db;
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT r.event_id FROM {$wpdb->prefix}mi_participants p JOIN {$wpdb->prefix}mi_registrations r ON r.id=p.registration_id WHERE p.id=%d", $participant_id ) );
	}

	public function registration_count( $event_id ) {
		$wpdb = $this->db;
		return $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}mi_registrations WHERE event_id=%d", $event_id ) );
	}

	public function cancellation_recipients( $event_id ) {
		$wpdb = $this->db;
		return $wpdb->get_results( $wpdb->prepare( "SELECT id,order_code,status,total_cents,economic_mode FROM {$wpdb->prefix}mi_registrations WHERE event_id=%d AND status IN ('CONFIRMED','PENDING_PAYMENT','TRAVEL_PENDING','WAITLISTED','WAITLIST_OFFERED') AND capacity_released_at IS NULL ORDER BY id", $event_id ), ARRAY_A );
	}

	public function event_recipients( $event_id, $template, $future_only ) {
		$wpdb = $this->db;
		$communication_status = in_array( $template, array( 'BALANCE_REMINDER', 'PRE_DEPARTURE_REMINDER', 'SIMILAR_EVENTS_INVITE' ), true ) ? "status IN ('CONFIRMED','PENDING_PAYMENT')" : ( 'PARTICIPATION_CANCELLATION_REMINDER' === $template ? "status IN ('CONFIRMED','PENDING_PAYMENT','TRAVEL_PENDING','WAITLISTED','WAITLIST_OFFERED')" : "status IN ('CONFIRMED','PENDING_PAYMENT','TRAVEL_PENDING')" );
		if ( $future_only ) $communication_status .= ' AND ' . MI_Spedizione_Email::future_events_condition();
		return $wpdb->get_results( $wpdb->prepare( "SELECT id,order_code,buyer_email,total_cents,economic_mode FROM {$wpdb->prefix}mi_registrations WHERE event_id=%d AND {$communication_status} AND capacity_released_at IS NULL ORDER BY id LIMIT 1001", $event_id ), ARRAY_A );
	}

	public function driver_bookings( $event_id, $orders ) {
		$wpdb = $this->db;
		$placeholders = implode( ',', array_fill( 0, count( $orders ), '%s' ) );
		$args = array_merge( array( $event_id ), array_values( $orders ) );
		return $wpdb->get_results( $wpdb->prepare( "SELECT id,order_code,buyer_first_name,buyer_last_name FROM {$wpdb->prefix}mi_registrations WHERE event_id=%d AND order_code IN ({$placeholders}) ORDER BY id LIMIT 1000", ...$args ), ARRAY_A );
	}

	public function participant_status( $id, $registration_id, $event_id ) {
		$wpdb = $this->db;
		return $wpdb->get_row( $wpdb->prepare( "SELECT p.status,r.status booking_status,r.economic_mode FROM {$wpdb->prefix}mi_participants p JOIN {$wpdb->prefix}mi_registrations r ON r.id=p.registration_id WHERE p.id=%d AND p.registration_id=%d AND r.event_id=%d", $id, $registration_id, $event_id ), ARRAY_A );
	}

	public function booking_by_order( $code, $event_id ) {
		$wpdb = $this->db;
		return $wpdb->get_row( $wpdb->prepare( "SELECT id,event_id,order_code,economic_mode FROM {$wpdb->prefix}mi_registrations WHERE order_code=%s AND event_id=%d", $code, $event_id ), ARRAY_A );
	}

	public function travel_participants( $registration_id ) {
		$wpdb = $this->db;
		return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT participant_id FROM {$wpdb->prefix}mi_travel WHERE registration_id=%d", $registration_id ) ) );
	}

	public function travel_membership( $participant_id, $registration_id, $event_id ) {
		$wpdb = $this->db;
		return $wpdb->get_var( $wpdb->prepare( "SELECT participant_id FROM {$wpdb->prefix}mi_travel WHERE participant_id=%d AND registration_id=%d AND event_id=%d", $participant_id, $registration_id, $event_id ) );
	}

	public function participant_membership( $participant_id, $registration_id ) {
		$wpdb = $this->db;
		return $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}mi_participants WHERE id=%d AND registration_id=%d", $participant_id, $registration_id ) );
	}

	public function order_event( $order ) {
		$wpdb = $this->db;
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT event_id FROM {$wpdb->prefix}mi_registrations WHERE order_code=%s", $order ) );
	}

	public function payment_booking( $id ) {
		$wpdb = $this->db;
		return $wpdb->get_row( $wpdb->prepare( "SELECT id,event_id,order_code,status FROM {$wpdb->prefix}mi_registrations WHERE id=%d", absint( $id ) ), ARRAY_A );
	}

	public function search_payments( $scope, $event_id, $query, $batch_size, $raw_offset ) {
		$wpdb = $this->db;
		$where = 'ALL' === $scope ? '1=1' : 'event_id IN (' . implode( ',', array_map( 'absint', $scope ) ) . ')';
		if ( $event_id ) $where .= $wpdb->prepare( ' AND r.event_id=%d', $event_id );
		$match = MI_Booking_Search::sql( $query, $wpdb );
		$batch_size = absint( $batch_size );
		$raw_offset = absint( $raw_offset );
		return $wpdb->get_results( "SELECT r.id,r.event_id,r.order_code,r.status,r.buyer_first_name,r.buyer_last_name,event_post.post_status AS event_status,event_post.post_title AS event_title FROM {$wpdb->prefix}mi_registrations r LEFT JOIN {$wpdb->posts} event_post ON event_post.ID=r.event_id WHERE {$where} AND {$match} ORDER BY r.buyer_last_name,r.buyer_first_name,r.id LIMIT {$batch_size} OFFSET {$raw_offset}", ARRAY_A );
	}

	public function payment_participants( $rows ) {
		$wpdb = $this->db;
		$ids = implode( ',', array_map( 'intval', array_column( $rows, 'id' ) ) );
		return $wpdb->get_results( "SELECT id,registration_id,first_name,last_name,status FROM {$wpdb->prefix}mi_participants WHERE registration_id IN ({$ids}) ORDER BY id", ARRAY_A );
	}

	public function pending_payments( $scope, $event_id, $after, $batch_size ) {
		$wpdb = $this->db;
		$where = '1=1';
		if ( 'ALL' !== $scope ) $where = 'r.event_id IN (' . implode( ',', array_map( 'absint', $scope ) ) . ')';
		if ( $event_id ) $where .= $wpdb->prepare( ' AND r.event_id=%d', $event_id );
		$batch_size = absint( $batch_size );
		$after = $after ? $wpdb->prepare( ' AND (r.created_at > %s OR (r.created_at = %s AND r.id > %d))', $after[0], $after[0], $after[1] ) : '';
		return $wpdb->get_results( "SELECT r.id,r.event_id,r.order_code,r.status,r.buyer_first_name,r.buyer_last_name,r.economic_mode,r.snapshot_json,r.payment_deadline_at,r.expires_at,r.created_at,event_post.post_status AS event_status,event_post.post_title AS event_title FROM {$wpdb->prefix}mi_registrations r LEFT JOIN {$wpdb->posts} event_post ON event_post.ID=r.event_id WHERE {$where} AND r.status IN ('CONFIRMED','PENDING_PAYMENT'){$after} ORDER BY r.created_at ASC,r.id ASC LIMIT {$batch_size}", ARRAY_A );
	}

	public function group_event_counts( array $group_ids ) {
		if ( ! $group_ids ) return array();
		$wpdb = $this->db;
		$safe_group_ids = implode( ',', array_map( 'absint', $group_ids ) );
		$sql = $wpdb->prepare(
			"SELECT CAST(pm.meta_value AS UNSIGNED) AS group_id, COUNT(DISTINCT p.ID) AS event_count FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} pm ON pm.post_id=p.ID AND pm.meta_key=%s WHERE p.post_type=%s AND p.post_status IN ('publish','draft','private','mi_archived') AND CAST(pm.meta_value AS UNSIGNED) IN ({$safe_group_ids}) GROUP BY CAST(pm.meta_value AS UNSIGNED)",
			'_mi_activity_id',
			MI_Event_Post_Type::EVENT_TYPE
		);
		return $wpdb->get_results( $sql, ARRAY_A );
	}

	public function event_totals( $event_id ) {
		$wpdb = $this->db;
		return $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(*) AS total_count,SUM(CASE WHEN status IN ('CONFIRMED','PENDING_PAYMENT','TRAVEL_PENDING','WAITLISTED','WAITLIST_OFFERED') AND capacity_released_at IS NULL THEN 1 ELSE 0 END) AS active_count FROM {$wpdb->prefix}mi_registrations WHERE event_id=%d", $event_id ), ARRAY_A );
	}

	public function lock_login_window( $lock ) {
		return 1 === (int) $this->db->get_var( $this->db->prepare( 'SELECT GET_LOCK(%s, 2)', $lock ) );
	}

	public function release_login_window( $lock ) {
		$this->db->get_var( $this->db->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
	}

	public function event_counters( array $ids ) {
		if ( ! $ids ) return array();
		$wpdb = $this->db;
		$safe_ids = implode( ',', array_map( 'absint', $ids ) );
		return $wpdb->get_results( "SELECT event_id,confirmed_count FROM {$wpdb->prefix}mi_event_counters WHERE event_id IN ({$safe_ids})", ARRAY_A );
	}

	public function registration_totals( array $ids ) {
		if ( ! $ids ) return array();
		$wpdb = $this->db;
		$safe_ids = implode( ',', array_map( 'absint', $ids ) );
		return $wpdb->get_results( "SELECT event_id,COUNT(*) AS total_count,SUM(CASE WHEN status IN ('CONFIRMED','PENDING_PAYMENT','TRAVEL_PENDING','WAITLISTED','WAITLIST_OFFERED') AND capacity_released_at IS NULL THEN 1 ELSE 0 END) AS active_count FROM {$wpdb->prefix}mi_registrations WHERE event_id IN ({$safe_ids}) GROUP BY event_id", ARRAY_A );
	}
}

<?php
defined( 'ABSPATH' ) || exit;

/** Letture limitate a un evento. Il chiamante verifica i permessi prima della selezione. */
final class MI_Management_List_Repository {
	private $db;
	private $event_id;
	private $context;
	private $individual;
	private $from;
	private $where;

	public function __construct( $wpdb, $event_id, array $context = array() ) {
		$this->db = $wpdb;
		$this->event_id = $event_id;
		$this->context = $context;
	}

	private function prepare_selection() {
		if ( isset( $this->where ) ) return;
		$wpdb = $this->db;
		$event_id = $this->event_id;
		$context = $this->context;
		$this->individual = $individual = 'orders' !== ( $context['view'] ?? 'people' );
		$this->from = $individual
			? "{$wpdb->prefix}mi_participants p JOIN {$wpdb->prefix}mi_registrations r ON r.id=p.registration_id"
			: "{$wpdb->prefix}mi_registrations r";
		$where = array( $wpdb->prepare( 'r.event_id=%d', $event_id ) );
		if ( empty( $context['includeClosed'] ) && ! in_array( strtoupper( (string) ( $context['state'] ?? '' ) ), array( 'CANCELLED', 'EXPIRED' ), true ) ) {
			$where[] = "r.status NOT IN ('CANCELLED','EXPIRED')";
			if ( $individual ) $where[] = "p.status='ACTIVE'";
		}
		$state = strtoupper( sanitize_key( (string) ( $context['state'] ?? '' ) ) );
		if ( in_array( $state, array( 'CONFIRMED', 'PENDING_PAYMENT', 'TRAVEL_PENDING', 'WAITLISTED', 'WAITLIST_OFFERED', 'CANCELLED', 'EXPIRED' ), true ) ) {
			if ( $individual && 'CANCELLED' === $state ) $where[] = "(p.status='CANCELLED' OR r.status='CANCELLED')";
			elseif ( $individual && 'EXPIRED' === $state ) $where[] = "(p.status='EXPIRED' OR r.status='EXPIRED')";
			else $where[] = $wpdb->prepare( 'r.status=%s', $state );
			if ( $individual && ! in_array( $state, array( 'CANCELLED', 'EXPIRED' ), true ) ) $where[] = "p.status='ACTIVE'";
		}
		$this->where = implode( ' AND ', $where );
	}

	private function check() {
		if ( $this->db->last_error ) throw new RuntimeException( 'Lettura del registro non disponibile.' );
	}

	public function chronological( $direction, $offset, $limit ) {
		$wpdb = $this->db;
		$this->prepare_selection();
		$from = $this->from;
		$where_sql = $this->where;
		$direction = 'ASC' === $direction ? 'ASC' : 'DESC';
		$offset = max( 0, (int) $offset );
		$limit = max( 1, min( 200, (int) $limit ) );
		$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$from} WHERE {$where_sql}" );
		$this->check();
		$selected = $this->individual
			? $wpdb->get_results( "SELECT p.id,r.id registration_id FROM {$from} WHERE {$where_sql} ORDER BY r.created_at {$direction},r.id {$direction},p.id ASC LIMIT {$limit} OFFSET {$offset}", ARRAY_A )
			: $wpdb->get_results( "SELECT r.id registration_id,r.order_code FROM {$from} WHERE {$where_sql} ORDER BY r.created_at {$direction},r.id {$direction} LIMIT {$limit} OFFSET {$offset}", ARRAY_A );
		$this->check();
		return array( $total, $selected );
	}

	public function chunk( $cursor, $chunk_size ) {
		$wpdb = $this->db;
		$this->prepare_selection();
		$from = $this->from;
		$where_sql = $this->where;
		$cursor = (int) $cursor;
		$chunk_size = max( 1, min( 200, (int) $chunk_size ) );
		$selected = $this->individual
			? $wpdb->get_results( "SELECT p.id,r.id registration_id FROM {$from} WHERE {$where_sql} AND p.id>{$cursor} ORDER BY p.id LIMIT {$chunk_size}", ARRAY_A )
			: $wpdb->get_results( "SELECT r.id registration_id,r.order_code FROM {$from} WHERE {$where_sql} AND r.id>{$cursor} ORDER BY r.id LIMIT {$chunk_size}", ARRAY_A );
		$this->check();
		return $selected;
	}

	public function revisions() {
		$wpdb = $this->db;
		$event_id = $this->event_id;
		$state_revision = $wpdb->get_var( $wpdb->prepare( "SELECT revision FROM {$wpdb->prefix}mi_management_state WHERE event_id=%d", $event_id ) );
		$this->check();
		$version = $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(*) total,COALESCE(MAX(id),0) max_id,COALESCE(SUM(workspace_revision),0) revisions FROM {$wpdb->prefix}mi_registrations WHERE event_id=%d", $event_id ), ARRAY_A );
		$this->check();
		return array( $version, (string) $state_revision );
	}

	public function summary_rows( $registration_ids ) {
		$wpdb = $this->db;
		$event_id = $this->event_id;
		$scope = '';
		if ( is_array( $registration_ids ) ) {
			$ids = array_map( 'absint', $registration_ids );
			$scope = $ids ? ' AND r.id IN (' . implode( ',', $ids ) . ')' : ' AND 1=0';
		}
		$orders = $wpdb->get_results( $wpdb->prepare( "SELECT r.* FROM {$wpdb->prefix}mi_registrations r WHERE r.event_id=%d{$scope} ORDER BY r.id", $event_id ), ARRAY_A );
		$this->check();
		$people = $wpdb->get_results( $wpdb->prepare( "SELECT p.id,p.registration_id,p.ticket_type_code,p.first_name,p.last_name,p.extra_json,p.options_json,p.room_code,p.status,p.cancelled_at,p.deposit_due_cents,t.state AS travel_state FROM {$wpdb->prefix}mi_participants p JOIN {$wpdb->prefix}mi_registrations r ON r.id=p.registration_id LEFT JOIN {$wpdb->prefix}mi_travel t ON t.participant_id=p.id AND t.event_id=r.event_id WHERE r.event_id=%d{$scope} ORDER BY p.id", $event_id ), ARRAY_A );
		$this->check();
		$payments = $wpdb->get_results( $wpdb->prepare( "SELECT p.* FROM {$wpdb->prefix}mi_payments p JOIN {$wpdb->prefix}mi_registrations r ON r.id=p.registration_id WHERE r.event_id=%d{$scope} ORDER BY p.registration_id,p.id", $event_id ), ARRAY_A );
		$this->check();
		$registration_items = $wpdb->get_results( $wpdb->prepare( "SELECT i.* FROM {$wpdb->prefix}mi_registration_items i JOIN {$wpdb->prefix}mi_registrations r ON r.id=i.registration_id WHERE r.event_id=%d{$scope} ORDER BY i.registration_id,i.id", $event_id ), ARRAY_A );
		$this->check();
		$review_rows = $wpdb->get_results( $wpdb->prepare( "SELECT a.* FROM {$wpdb->prefix}mi_registration_events a JOIN {$wpdb->prefix}mi_registrations r ON r.id=a.registration_id WHERE r.event_id=%d{$scope} AND a.event_type='MANAGEMENT_request_review' AND a.id=(SELECT MAX(b.id) FROM {$wpdb->prefix}mi_registration_events b WHERE b.registration_id=a.registration_id AND b.event_type='MANAGEMENT_request_review')", $event_id ), ARRAY_A );
		$this->check();
		$attendance_rows = $wpdb->get_results( $wpdb->prepare( "SELECT a.detail_json,a.actor_label,a.created_at FROM {$wpdb->prefix}mi_registration_events a JOIN {$wpdb->prefix}mi_registrations r ON r.id=a.registration_id WHERE r.event_id=%d{$scope} AND a.event_type='MANAGEMENT_attendance' ORDER BY a.id", $event_id ), ARRAY_A );
		$this->check();
		return compact( 'orders', 'people', 'payments', 'registration_items', 'review_rows', 'attendance_rows' );
	}
}

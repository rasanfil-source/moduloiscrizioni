<?php
defined( 'ABSPATH' ) || exit;
require_once __DIR__ . '/class-mi-registration-availability.php';

/**
 * Letture delle iscrizioni. Il chiamante mantiene la transazione, controlla
 * gli errori e decide quando confermare o annullare le modifiche.
 */
final class MI_Registration_Repository implements MI_Registration_Counts {
	private $db;

	public function __construct( $db ) {
		$this->db = $db;
	}

	// Pubblicazione, disponibilità e consultazione.

	public function accepted_offer( $registration_id ) {
		$wpdb = $this->db;
		return $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}mi_registration_events WHERE registration_id=%d AND event_type='WAITLIST_ACCEPTED' LIMIT 1", $registration_id ) );
	}

	public function event_post_status( $event_id ) {
		$wpdb = $this->db;
		return $wpdb->get_var( $wpdb->prepare( "SELECT post_status FROM {$wpdb->posts} WHERE ID=%d", $event_id ) );
	}

	public function revision_by_hash( $event_id, $hash ) {
		$wpdb = $this->db;
		return $wpdb->get_row( $wpdb->prepare( "SELECT id, revision_number, config_hash, config_json FROM {$wpdb->prefix}mi_event_revisions WHERE event_id = %d AND config_hash = %s", $event_id, $hash ), ARRAY_A );
	}

	public function next_revision_number( $event_id ) {
		$wpdb = $this->db;
		return $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(MAX(revision_number), 0) FROM {$wpdb->prefix}mi_event_revisions WHERE event_id = %d", $event_id ) );
	}

	public function revision_by_id( $revision_id, $event_id ) {
		$wpdb = $this->db;
		return $wpdb->get_row( $wpdb->prepare( "SELECT id, revision_number, config_hash, config_json FROM {$wpdb->prefix}mi_event_revisions WHERE id = %d AND event_id = %d", $revision_id, $event_id ), ARRAY_A );
	}

	public function latest_revision( $event_id ) {
		$wpdb = $this->db;
		return $wpdb->get_row( $wpdb->prepare( "SELECT id, revision_number, config_hash, config_json FROM {$wpdb->prefix}mi_event_revisions WHERE event_id = %d ORDER BY revision_number DESC LIMIT 1", $event_id ), ARRAY_A );
	}

	public function counts_failed() {
		return (bool) $this->db->last_error;
	}

	public function event_counts( $event_id ) {
		$wpdb = $this->db;
		return $wpdb->get_row( $wpdb->prepare( "SELECT confirmed_count, waitlisted_count FROM {$wpdb->prefix}mi_event_counters WHERE event_id = %d", $event_id ), ARRAY_A );
	}

	public function ticket_counts( $event_id ) {
		$wpdb = $this->db;
		return $wpdb->get_results( $wpdb->prepare( "SELECT ticket_type_code, confirmed_count, waitlisted_count FROM {$wpdb->prefix}mi_ticket_counters WHERE event_id = %d", $event_id ), ARRAY_A );
	}

	public function acquire_rate_lock( $lock_name ) {
		$wpdb = $this->db;
		// Rate counters have a bounded, lightweight critical section. Allow brief
		// request bursts to queue before rejecting a legitimate registration.
		return $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 5)', $lock_name ) );
	}

	public function release_rate_lock( $lock_name ) {
		$wpdb = $this->db;
		return $wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock_name ) );
	}

	public function expiry_event( $registration_id ) {
		$wpdb = $this->db;
		return $wpdb->get_var( $wpdb->prepare( "SELECT event_type FROM {$wpdb->prefix}mi_registration_events WHERE registration_id=%d AND to_status='EXPIRED' ORDER BY id DESC LIMIT 1", $registration_id ) );
	}

	public function by_order_code( $order_code ) {
		$wpdb = $this->db;
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}mi_registrations WHERE order_code=%s LIMIT 1", $order_code ), ARRAY_A );
	}

	public function lock_registration( $registration_id ) {
		$wpdb = $this->db;
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}mi_registrations WHERE id = %d FOR UPDATE", $registration_id ), ARRAY_A );
	}

	public function status_matches( $event_id, $first_name, $last_name ) {
		$wpdb = $this->db;
		$sql = "SELECT p.id,r.id registration_id,r.order_code,r.buyer_email FROM {$wpdb->prefix}mi_participants p JOIN {$wpdb->prefix}mi_registrations r ON r.id=p.registration_id WHERE r.event_id=%d AND p.last_name=%s AND p.status='ACTIVE' AND r.status NOT IN ('CANCELLED','EXPIRED')";
		$args = array( $event_id, $last_name );
		if ( $first_name ) { $sql .= ' AND p.first_name=%s'; $args[] = $first_name; }
		return $wpdb->get_results( $wpdb->prepare( $sql . ' LIMIT 2', $args ), ARRAY_A );
	}

	// Creazione e idempotenza.

	public function replay_id( $event_id, $idempotency_key ) {
		$wpdb = $this->db;
		return $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}mi_registrations WHERE event_id=%d AND idempotency_key=%s LIMIT 1", $event_id, $idempotency_key ) );
	}

	public function replay( $event_id, $idempotency_key ) {
		$wpdb = $this->db;
		return $wpdb->get_row( $wpdb->prepare( "SELECT id, order_code, status, workspace_status, economic_mode, total_cents, initial_due_cents, balance_cents, payment_methods_json, snapshot_json FROM {$wpdb->prefix}mi_registrations WHERE event_id = %d AND idempotency_key = %s", $event_id, $idempotency_key ), ARRAY_A );
	}

	public function lock_event_counts( $event_id ) {
		$wpdb = $this->db;
		return $wpdb->get_row( $wpdb->prepare( "SELECT confirmed_count, waitlisted_count FROM {$wpdb->prefix}mi_event_counters WHERE event_id = %d FOR UPDATE", $event_id ), ARRAY_A );
	}

	public function lock_replay( $event_id, $idempotency_key ) {
		$wpdb = $this->db;
		return $wpdb->get_row( $wpdb->prepare( "SELECT id, order_code, status, workspace_status, economic_mode, total_cents, initial_due_cents, balance_cents, payment_methods_json, snapshot_json FROM {$wpdb->prefix}mi_registrations WHERE event_id = %d AND idempotency_key = %s FOR UPDATE", $event_id, $idempotency_key ), ARRAY_A );
	}

	public function matching_participant( $event_id, $first, $last ) {
		$wpdb = $this->db;
		return $wpdb->get_var( $wpdb->prepare(
			"SELECT 1 FROM {$wpdb->prefix}mi_participants p JOIN {$wpdb->prefix}mi_registrations r ON r.id = p.registration_id
			 WHERE r.event_id = %d AND p.status = 'ACTIVE'
			   AND r.status IN ('PENDING_PAYMENT','CONFIRMED','WAITLISTED','WAITLIST_OFFERED','TRAVEL_PENDING')
			   AND p.first_name = %s AND p.last_name = %s LIMIT 1", $event_id, $first, $last ) );
	}

	public function lock_ticket_counts( $event_id, $ticket_code ) {
		$wpdb = $this->db;
		return $wpdb->get_row( $wpdb->prepare( "SELECT confirmed_count, waitlisted_count FROM {$wpdb->prefix}mi_ticket_counters WHERE event_id = %d AND ticket_type_code = %s FOR UPDATE", $event_id, $ticket_code ), ARRAY_A );
	}

	public function lock_booking_code( $event_id ) {
		$wpdb = $this->db;
		return $wpdb->get_row( $wpdb->prepare( "SELECT prefix,sequence FROM {$wpdb->prefix}mi_booking_codes WHERE event_id=%d FOR UPDATE", $event_id ), ARRAY_A );
	}

	// Proiezione e coda dei fogli evento.

	public function registration( $registration_id ) {
		$wpdb = $this->db;
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}mi_registrations WHERE id = %d", $registration_id ), ARRAY_A );
	}

	public function workspace_items( $registration_id ) {
		$wpdb = $this->db;
		return $wpdb->get_results( $wpdb->prepare( "SELECT ticket_type_code, ticket_type_name, quantity, unit_price_cents, options_json FROM {$wpdb->prefix}mi_registration_items WHERE registration_id = %d ORDER BY id", $registration_id ), ARRAY_A );
	}

	public function workspace_people( $registration_id ) {
		$wpdb = $this->db;
		return $wpdb->get_results( $wpdb->prepare( "SELECT id, ticket_type_code, ticket_index, first_name, last_name, extra_json, room_code, options_json, status, cancelled_at, deposit_due_cents FROM {$wpdb->prefix}mi_participants WHERE registration_id = %d ORDER BY id", $registration_id ), ARRAY_A );
	}

	public function workspace_payments( $registration_id ) {
		$wpdb = $this->db;
		return $wpdb->get_results( $wpdb->prepare( "SELECT id AS payment_id, transaction_kind, movement_kind, installment_kind, effective_at, amount_cents, payment_source, external_reference, operator_label, administrative_note, participant_allocations_json, origin_channel FROM {$wpdb->prefix}mi_payments WHERE registration_id = %d ORDER BY effective_at, id", $registration_id ), ARRAY_A );
	}

	public function attendance_events( $registration_id ) {
		$wpdb = $this->db;
		return $wpdb->get_results( $wpdb->prepare( "SELECT detail_json FROM {$wpdb->prefix}mi_registration_events WHERE registration_id=%d AND event_type='MANAGEMENT_attendance' ORDER BY id", $registration_id ), ARRAY_A );
	}

	public function workspace_revision( $registration_id ) {
		$wpdb = $this->db;
		return $wpdb->get_var( $wpdb->prepare( "SELECT workspace_revision FROM {$wpdb->prefix}mi_registrations WHERE id=%d", $registration_id ) );
	}

	public function management_revision( $event_id ) {
		$wpdb = $this->db;
		return $wpdb->get_var( $wpdb->prepare( "SELECT revision FROM {$wpdb->prefix}mi_management_state WHERE event_id=%d", $event_id ) );
	}

	public function rooms( $event_id ) {
		$wpdb = $this->db;
		return $wpdb->get_results( $wpdb->prepare( "SELECT code,name,capacity FROM {$wpdb->prefix}mi_rooms WHERE event_id=%d ORDER BY code", $event_id ), ARRAY_A );
	}

	public function pending_events_after( $now, $cursor ) {
		$wpdb = $this->db;
		return $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT event_id FROM {$wpdb->prefix}mi_registrations WHERE workspace_status = 'PENDING' AND (workspace_next_attempt_at IS NULL OR workspace_next_attempt_at <= %s) AND event_id > %d ORDER BY event_id LIMIT 10", $now, $cursor ) );
	}

	public function pending_events_through( $now, $cursor, $remaining ) {
		$wpdb = $this->db;
		return $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT event_id FROM {$wpdb->prefix}mi_registrations WHERE workspace_status = 'PENDING' AND (workspace_next_attempt_at IS NULL OR workspace_next_attempt_at <= %s) AND event_id <= %d ORDER BY event_id LIMIT %d", $now, $cursor, $remaining ) );
	}

	public function pending_registrations( $now ) {
		$wpdb = $this->db;
		return $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}mi_registrations WHERE workspace_status = 'PENDING' AND (workspace_next_attempt_at IS NULL OR workspace_next_attempt_at <= %s) ORDER BY workspace_attempts,id LIMIT 10", $now ) );
	}

	public function workspace_status( $registration_id ) {
		$wpdb = $this->db;
		return $wpdb->get_var( $wpdb->prepare( "SELECT workspace_status FROM {$wpdb->prefix}mi_registrations WHERE id = %d", $registration_id ) );
	}

	public function event_id( $registration_id ) {
		$wpdb = $this->db;
		return $wpdb->get_var( $wpdb->prepare( "SELECT event_id FROM {$wpdb->prefix}mi_registrations WHERE id=%d", $registration_id ) );
	}

	public function next_attempt( $registration_id ) {
		$wpdb = $this->db;
		return $wpdb->get_var( $wpdb->prepare( "SELECT workspace_next_attempt_at FROM {$wpdb->prefix}mi_registrations WHERE id = %d", $registration_id ) );
	}

	// Scadenze, annullamenti e lista di attesa.

	private function expiry_scan_lock_name() {
		return 'mi_expiry_scan_' . md5( ( defined( 'DB_NAME' ) ? DB_NAME : '' ) . ':' . $this->db->prefix );
	}

	public function acquire_expiry_scan() {
		return '1' === (string) $this->db->get_var( $this->db->prepare( 'SELECT GET_LOCK(%s, 0)', $this->expiry_scan_lock_name() ) );
	}

	public function release_expiry_scan() {
		$this->db->get_var( $this->db->prepare( 'SELECT RELEASE_LOCK(%s)', $this->expiry_scan_lock_name() ) );
	}

	public function read_failed() {
		return (bool) $this->db->last_error;
	}

	public function expired_registration_ceiling( $now ) {
		$wpdb = $this->db;
		return (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COALESCE(MAX(id),0) FROM {$wpdb->prefix}mi_registrations
			 WHERE status = 'PENDING_PAYMENT' AND capacity_released_at IS NULL AND expires_at IS NOT NULL AND expires_at <= %s", $now ) );
	}

	public function expired_registrations( $now, $after = 0, $through = PHP_INT_MAX ) {
		$wpdb = $this->db;
		return $wpdb->get_col( $wpdb->prepare(
			"SELECT id FROM {$wpdb->prefix}mi_registrations
			 WHERE status = 'PENDING_PAYMENT' AND capacity_released_at IS NULL AND expires_at IS NOT NULL AND expires_at <= %s
			 AND id > %d AND id <= %d ORDER BY id LIMIT 50", $now, $after, $through ) );
	}

	public function cancellation_person( $participant_id ) {
		$wpdb = $this->db;
		return $wpdb->get_row( $wpdb->prepare( "SELECT p.id,p.registration_id,p.first_name,p.last_name,p.status,p.cancellation_token_hash,r.event_id,r.order_code,r.status registration_status FROM {$wpdb->prefix}mi_participants p JOIN {$wpdb->prefix}mi_registrations r ON r.id=p.registration_id WHERE p.id=%d", $participant_id ), ARRAY_A );
	}

	public function valid_token( $participant_id, $token_hash ) {
		$wpdb = $this->db;
		return $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}mi_cancellation_tokens WHERE participant_id=%d AND token_hash=%s LIMIT 1", $participant_id, $token_hash ) );
	}

	public function active_names( $registration_id ) {
		$wpdb = $this->db;
		return $wpdb->get_results( $wpdb->prepare( "SELECT id,first_name,last_name FROM {$wpdb->prefix}mi_participants WHERE registration_id=%d AND status='ACTIVE' ORDER BY id", $registration_id ), ARRAY_A );
	}

	public function lock_participant( $participant_id ) {
		$wpdb = $this->db;
		return $wpdb->get_row( $wpdb->prepare( "SELECT id,registration_id,ticket_type_code,first_name,last_name,status,extra_json FROM {$wpdb->prefix}mi_participants WHERE id=%d FOR UPDATE", $participant_id ), ARRAY_A );
	}

	public function lock_travel( $participant_id ) {
		$wpdb = $this->db;
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}mi_travel WHERE participant_id=%d FOR UPDATE", $participant_id ), ARRAY_A );
	}

	public function reference_person( $registration_id ) {
		$wpdb = $this->db;
		return $wpdb->get_var( $wpdb->prepare( "SELECT MIN(id) FROM {$wpdb->prefix}mi_participants WHERE registration_id=%d", $registration_id ) );
	}

	public function lock_event_counter( $event_id ) {
		$wpdb = $this->db;
		return $wpdb->get_row( $wpdb->prepare( "SELECT event_id FROM {$wpdb->prefix}mi_event_counters WHERE event_id=%d FOR UPDATE", $event_id ), ARRAY_A );
	}

	public function lock_ticket_counter( $event_id, $ticket_code ) {
		$wpdb = $this->db;
		return $wpdb->get_row( $wpdb->prepare( "SELECT event_id FROM {$wpdb->prefix}mi_ticket_counters WHERE event_id=%d AND ticket_type_code=%s FOR UPDATE", $event_id, $ticket_code ), ARRAY_A );
	}

	public function remaining_people( $registration_id ) {
		$wpdb = $this->db;
		return $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}mi_participants WHERE registration_id=%d AND status='ACTIVE'", $registration_id ) );
	}

	public function driver_name( $participant_id ) {
		$wpdb = $this->db;
		return $wpdb->get_row( $wpdb->prepare( "SELECT d.first_name,d.last_name FROM {$wpdb->prefix}mi_travel t LEFT JOIN {$wpdb->prefix}mi_participants d ON d.id=t.driver_id WHERE t.participant_id=%d AND t.mode='NEED' AND t.state='ASSIGNED' FOR UPDATE", $participant_id ), ARRAY_A );
	}

	public function lock_passengers( $event_id, $participant_id ) {
		$wpdb = $this->db;
		return $wpdb->get_results( $wpdb->prepare( "SELECT participant_id,state,companion_of FROM {$wpdb->prefix}mi_travel WHERE event_id=%d AND ((driver_id=%d AND state IN ('ASSIGNED','OFFERED')) OR companion_of=%d) FOR UPDATE", $event_id, $participant_id, $participant_id ), ARRAY_A );
	}

	public function displaced_passengers( $participant_id, array $passenger_ids ) {
		$wpdb = $this->db;
		if ( ! $passenger_ids ) return array();
		$ids = implode( ',', array_map( 'intval', $passenger_ids ) );
		return $wpdb->get_results( $wpdb->prepare( "SELECT t.participant_id,p.first_name,p.last_name,t.state,t.decision_deadline_at FROM {$wpdb->prefix}mi_travel t JOIN {$wpdb->prefix}mi_participants p ON p.id=t.participant_id WHERE t.participant_id IN ({$ids}) AND p.status='ACTIVE' AND (t.driver_id IS NULL OR t.driver_id<>%d) ORDER BY t.participant_id", $participant_id ), ARRAY_A );
	}

	public function other_people( $registration_id, $participant_id ) {
		$wpdb = $this->db;
		return $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}mi_participants WHERE registration_id=%d AND id<>%d", $registration_id, $participant_id ) );
	}

	public function active_quantities( $registration_id ) {
		$wpdb = $this->db;
		return $wpdb->get_results( $wpdb->prepare( "SELECT ticket_type_code, COUNT(*) quantity FROM {$wpdb->prefix}mi_participants WHERE registration_id = %d AND status = 'ACTIVE' GROUP BY ticket_type_code ORDER BY ticket_type_code", $registration_id ), ARRAY_A );
	}

	public function lock_active_people( $registration_id ) {
		$wpdb = $this->db;
		return $wpdb->get_results( $wpdb->prepare( "SELECT id,ticket_type_code FROM {$wpdb->prefix}mi_participants WHERE registration_id=%d AND status='ACTIVE' ORDER BY id FOR UPDATE", $registration_id ), ARRAY_A );
	}

	public function offer( $registration_id ) {
		$wpdb = $this->db;
		return $wpdb->get_row( $wpdb->prepare( "SELECT id,event_id,status,buyer_first_name,buyer_last_name,waitlist_partial_type,waitlist_offer_token_hash,waitlist_offer_expires_at FROM {$wpdb->prefix}mi_registrations WHERE id=%d", $registration_id ), ARRAY_A );
	}

	public function eligible_people( $registration_id, $ticket_code ) {
		$wpdb = $this->db;
		return $wpdb->get_results( $wpdb->prepare( "SELECT id,first_name,last_name FROM {$wpdb->prefix}mi_participants WHERE registration_id=%d AND status='ACTIVE' AND ticket_type_code=%s ORDER BY id", $registration_id, $ticket_code ), ARRAY_A );
	}

	public function selected_options( $participant_id, $registration_id ) {
		$wpdb = $this->db;
		return $wpdb->get_var( $wpdb->prepare( "SELECT options_json FROM {$wpdb->prefix}mi_participants WHERE id=%d AND registration_id=%d AND status='ACTIVE'", $participant_id, $registration_id ) );
	}

	public function split_people( $parent_id ) {
		$wpdb = $this->db;
		return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}mi_participants WHERE registration_id=%d ORDER BY id FOR UPDATE", $parent_id ), ARRAY_A );
	}

	public function split_items( $parent_id ) {
		$wpdb = $this->db;
		return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}mi_registration_items WHERE registration_id=%d ORDER BY id FOR UPDATE", $parent_id ), ARRAY_A );
	}

	public function offers_after( $cursor ) {
		$wpdb = $this->db;
		return $wpdb->get_results( $wpdb->prepare( "SELECT id,event_id,waitlist_offer_expires_at FROM {$wpdb->prefix}mi_registrations WHERE status='WAITLIST_OFFERED' AND id>%d ORDER BY id LIMIT 200", $cursor ), ARRAY_A );
	}

	public function waiting_count( $event_id ) {
		$wpdb = $this->db;
		return $wpdb->get_var( $wpdb->prepare( "SELECT waitlisted_count FROM {$wpdb->prefix}mi_event_counters WHERE event_id=%d", $event_id ) );
	}

	public function lock_all_ticket_counts( $event_id ) {
		$wpdb = $this->db;
		return $wpdb->get_results( $wpdb->prepare( "SELECT ticket_type_code, confirmed_count, waitlisted_count FROM {$wpdb->prefix}mi_ticket_counters WHERE event_id = %d ORDER BY ticket_type_code FOR UPDATE", $event_id ), ARRAY_A );
	}

	public function lock_candidates( $event_id ) {
		$wpdb = $this->db;
		return $wpdb->get_results( $wpdb->prepare( "SELECT id, total_qty, total_cents, buyer_first_name, buyer_last_name, buyer_email, order_code, waitlist_together FROM {$wpdb->prefix}mi_registrations WHERE event_id = %d AND status = 'WAITLISTED' AND buyer_email <> '' AND capacity_released_at IS NULL ORDER BY created_at, id FOR UPDATE", $event_id ), ARRAY_A );
	}

	public function candidate_people( $registration_id ) {
		$wpdb = $this->db;
		return $wpdb->get_results( $wpdb->prepare( "SELECT id, ticket_type_code, options_json FROM {$wpdb->prefix}mi_participants WHERE registration_id = %d AND status = 'ACTIVE' ORDER BY id", $registration_id ), ARRAY_A );
	}
}

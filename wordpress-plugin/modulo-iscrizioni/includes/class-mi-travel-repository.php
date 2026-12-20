<?php
defined( 'ABSPATH' ) || exit;

/** Operazioni sui passaggi nella connessione della transazione corrente. */
final class MI_Travel_Repository {
	private $db;

	public function __construct( $db ) {
		$this->db = $db;
	}

	public function checked( $result = true ) {
		if ( false === $result || $this->db->last_error ) throw new RuntimeException( 'Gestione passaggi momentaneamente non disponibile.' );
		return $result;
	}

	public function begin() {
		$this->checked( $this->db->query( 'START TRANSACTION' ) );
	}

	public function commit() {
		$this->checked( $this->db->query( 'COMMIT' ) );
	}

	public function rollback( $check = true ) {
		$result = $this->db->query( 'ROLLBACK' );
		if ( $check ) $this->checked( $result );
	}

	public function event_id( $id ) {
		$wpdb = $this->db;
		$value = $wpdb->get_var( $wpdb->prepare( "SELECT event_id FROM {$wpdb->prefix}mi_travel WHERE participant_id=%d", $id ) );
		return $wpdb->last_error ? 0 : (int) $value;
	}

	public function acquire( $lock ) {
		$wpdb = $this->db;
		return '1' === (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 5)', $lock ) );
	}

	public function release( $lock ) {
		$wpdb = $this->db;
		$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
	}

	public function registration_locked( $id ) {
		$wpdb = $this->db;
		$value = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}mi_registrations WHERE id=%d FOR UPDATE", $id ), ARRAY_A );
		$this->checked();
		return $value;
	}

	public function deposits_locked( $id ) {
		$wpdb = $this->db;
		$value = $wpdb->get_results( $wpdb->prepare( "SELECT id,deposit_due_cents FROM {$wpdb->prefix}mi_participants WHERE registration_id=%d ORDER BY id FOR UPDATE", $id ), ARRAY_A );
		$this->checked();
		return $value;
	}

	public function accepted_waitlist( $id ) {
		$wpdb = $this->db;
		$value = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}mi_registration_events WHERE registration_id=%d AND event_type='WAITLIST_ACCEPTED' LIMIT 1", $id ) );
		$this->checked();
		return $value;
	}

	public function assigned_person( $id ) {
		$wpdb = $this->db;
		$value = $wpdb->get_var( $wpdb->prepare( "SELECT t.participant_id FROM {$wpdb->prefix}mi_travel t JOIN {$wpdb->prefix}mi_participants p ON p.id=t.participant_id AND p.registration_id=t.registration_id WHERE t.registration_id=%d AND p.status='ACTIVE' AND t.mode='NEED' AND t.required_ride=1 AND t.state='ASSIGNED' AND t.driver_id IS NOT NULL ORDER BY t.participant_id LIMIT 1", $id ) );
		$this->checked();
		return $value;
	}

	public function first_person( $id ) {
		$wpdb = $this->db;
		$value = $wpdb->get_var( $wpdb->prepare( "SELECT t.participant_id FROM {$wpdb->prefix}mi_travel t JOIN {$wpdb->prefix}mi_participants p ON p.id=t.participant_id AND p.registration_id=t.registration_id WHERE t.registration_id=%d AND p.status='ACTIVE' ORDER BY t.participant_id LIMIT 1", $id ) );
		$this->checked();
		return $value;
	}

	public function due_events() {
		$wpdb = $this->db;
		$value = $wpdb->get_col( "SELECT DISTINCT t.event_id FROM {$wpdb->prefix}mi_travel t JOIN {$wpdb->prefix}mi_registrations r ON r.id=t.registration_id WHERE t.state IN ('WAITING','OFFERED') OR (t.mode='NEED' AND t.state IN ('DECLINED','EXPIRED') AND r.capacity_released_at IS NULL AND r.status IN ('CONFIRMED','PENDING_PAYMENT','TRAVEL_PENDING')) OR r.status='TRAVEL_PENDING' ORDER BY t.event_id" );
		return $value;
	}

	public function due_people( $event ) {
		$wpdb = $this->db;
		$value = $wpdb->get_col( $wpdb->prepare( "SELECT t.participant_id FROM {$wpdb->prefix}mi_travel t JOIN {$wpdb->prefix}mi_registrations r ON r.id=t.registration_id JOIN {$wpdb->prefix}mi_participants p ON p.id=t.participant_id WHERE t.event_id=%d AND t.required_ride=1 AND t.state<>'ASSIGNED' AND (t.state<>'OFFERED' OR t.offer_expires_at<=UTC_TIMESTAMP()) AND r.status='TRAVEL_PENDING' AND p.status='ACTIVE' AND (t.decision_deadline_at IS NULL OR t.decision_deadline_at<=%s)", $event, current_time( 'mysql', true ) ) );
		return $value;
	}

	public function offered_driver( $id ) {
		$wpdb = $this->db;
		$value = $wpdb->get_var( $wpdb->prepare( "SELECT driver_id FROM {$wpdb->prefix}mi_travel WHERE participant_id=%d AND state='OFFERED'", $id ) );
		$this->checked();
		return $value;
	}

	public function waiting_history( $registration_id ) {
		$wpdb = $this->db;
		$value = $wpdb->get_col( $wpdb->prepare( "SELECT detail_json FROM {$wpdb->prefix}mi_registration_events WHERE registration_id=%d AND event_type='TRAVEL_WAITING' ORDER BY id DESC", $registration_id ) );
		return $value;
	}

	public function registration_event( $registration_id ) {
		$wpdb = $this->db;
		$value = $wpdb->get_var( $wpdb->prepare( "SELECT event_id FROM {$wpdb->prefix}mi_registrations WHERE id=%d", $registration_id ) );
		$this->checked();
		return $value;
	}

	public function waiting_names( $registration_id ) {
		$wpdb = $this->db;
		$value = $wpdb->get_col( $wpdb->prepare( "SELECT CONCAT_WS(' ',p.first_name,p.last_name) FROM {$wpdb->prefix}mi_travel t JOIN {$wpdb->prefix}mi_participants p ON p.id=t.participant_id WHERE t.registration_id=%d AND p.status='ACTIVE' AND t.required_ride=1 AND t.state<>'ASSIGNED' ORDER BY p.id", $registration_id ) );
		$this->checked();
		return $value;
	}

	public function active_people( $registration_id, $event_id ) {
		$wpdb = $this->db;
		$value = $wpdb->get_results( $wpdb->prepare( "SELECT t.*,p.first_name,p.last_name FROM {$wpdb->prefix}mi_travel t JOIN {$wpdb->prefix}mi_participants p ON p.id=t.participant_id WHERE t.registration_id=%d AND t.event_id=%d AND p.status='ACTIVE' ORDER BY t.participant_id", $registration_id, $event_id ), ARRAY_A );
		$this->checked();
		return $value;
	}

	public function cancelled_name( $participant_id, $registration_id ) {
		$wpdb = $this->db;
		$value = $wpdb->get_var( $wpdb->prepare( "SELECT CONCAT_WS(' ', first_name, last_name) FROM {$wpdb->prefix}mi_participants WHERE id=%d AND registration_id=%d AND status='CANCELLED'", $participant_id, $registration_id ) );
		$this->checked();
		return $value;
	}

	public function update_person( $id, array $data ) {
		$wpdb = $this->db;
		$this->checked( $wpdb->update( $wpdb->prefix . 'mi_travel', $data, array( 'participant_id' => $id ) ) );
	}

	public function update_booking( $id, array $data ) {
		$wpdb = $this->db;
		$this->checked( $wpdb->update( $wpdb->prefix . 'mi_registrations', $data, array( 'id' => $id ) ) );
	}

	public function update_deposit( $id, $pid, array $data ) {
		$wpdb = $this->db;
		$this->checked( $wpdb->update( $wpdb->prefix . 'mi_participants', $data, array( 'id' => $pid, 'registration_id' => $id ) ) );
	}

	public function insert_person( array $data ) {
		$wpdb = $this->db;
		$this->checked( $wpdb->insert( $wpdb->prefix . 'mi_travel', $data ) );
	}

	public function insert_notice( array $data ) {
		$wpdb = $this->db;
		$this->checked( $wpdb->insert( $wpdb->prefix . 'mi_email_outbox', $data ) );
	}

	public function insert_history( array $data ) {
		$wpdb = $this->db;
		$this->checked( $wpdb->insert( $wpdb->prefix . 'mi_registration_events', $data ) );
	}
}

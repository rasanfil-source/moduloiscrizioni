<?php
defined( 'ABSPATH' ) || exit;

/** Letture della scheda e delle modifiche. Il servizio verifica l'accesso prima di caricare i dettagli. */
final class MI_Management_Booking_Repository {
	private $db;

	public function __construct( $db ) {
		$this->db = $db;
	}

	private function read( $sql, $id, $single = false ) {
		$query = $this->db->prepare( $sql, $id );
		$result = $single ? $this->db->get_row( $query, ARRAY_A ) : $this->db->get_results( $query, ARRAY_A );
		$this->check();
		return $result;
	}

	private function check() {
		if ( $this->db->last_error ) throw new RuntimeException( 'Lettura del registro non disponibile.' );
	}

	public function by_order( $event_id, $code, $lock = false ) {
		$sql = "SELECT * FROM {$this->db->prefix}mi_registrations WHERE event_id=%d AND order_code=%s";
		if ( $lock ) $sql .= ' FOR UPDATE';
		$row = $this->db->get_row( $this->db->prepare( $sql, $event_id, $code ), ARRAY_A );
		$this->check();
		return $row;
	}

	public function accommodation_movements( $registration_id, $lock ) {
		return $this->read(
			"SELECT * FROM {$this->db->prefix}mi_payments WHERE registration_id=%d" . ( $lock ? ' FOR UPDATE' : '' ),
			$registration_id
		);
	}

	public function lock_attendance( $event_id, array $participant_ids ) {
		if ( ! $participant_ids ) return array();
		$ids = implode( ',', array_map( 'absint', $participant_ids ) );
		$rows = $this->db->get_results(
			"SELECT p.id,p.registration_id FROM {$this->db->prefix}mi_participants p
			 JOIN {$this->db->prefix}mi_registrations r ON r.id=p.registration_id
			 WHERE p.id IN ({$ids}) AND p.status='ACTIVE' AND r.event_id=" . absint( $event_id ) .
			" AND r.status IN ('CONFIRMED','PENDING_PAYMENT') ORDER BY r.id,p.id FOR UPDATE",
			ARRAY_A
		);
		$this->check();
		return $rows;
	}

	public function workspace_revision( $id ) {
		$revision = $this->db->get_var( $this->db->prepare(
			"SELECT workspace_revision FROM {$this->db->prefix}mi_registrations WHERE id=%d",
			$id
		) );
		$this->check();
		return $revision;
	}

	public function registration( $id, $lock = false ) {
		return $this->read(
			"SELECT * FROM {$this->db->prefix}mi_registrations WHERE id=%d" . ( $lock ? ' FOR UPDATE' : '' ),
			$id,
			true
		);
	}

	public function rooms( $event_id ) {
		return $this->read(
			"SELECT code,name,capacity FROM {$this->db->prefix}mi_rooms WHERE event_id=%d ORDER BY code",
			$event_id
		);
	}

	public function occupancy( $event_id ) {
		return $this->read(
			"SELECT p.room_code,COUNT(*) AS occupied FROM {$this->db->prefix}mi_participants p JOIN {$this->db->prefix}mi_registrations r ON r.id=p.registration_id WHERE r.event_id=%d AND r.status NOT IN ('CANCELLED','EXPIRED') AND p.status='ACTIVE' AND p.room_code<>'' GROUP BY p.room_code",
			$event_id
		);
	}

	public function participant_history( $registration_id ) {
		return $this->read(
			"SELECT event_type,detail_json,actor_label,created_at FROM {$this->db->prefix}mi_registration_events WHERE registration_id=%d AND event_type IN ('MANAGEMENT_attendance','MANAGEMENT_identity_link') ORDER BY id",
			$registration_id
		);
	}

	public function participants( $registration_id ) {
		return $this->read(
			"SELECT id,first_name,last_name,extra_json,options_json,ticket_type_code,room_code,status FROM {$this->db->prefix}mi_participants WHERE registration_id=%d ORDER BY id",
			$registration_id
		);
	}

	public function last_review( $registration_id ) {
		return $this->read(
			"SELECT id,detail_json,actor_label,created_at FROM {$this->db->prefix}mi_registration_events WHERE registration_id=%d AND event_type='MANAGEMENT_request_review' ORDER BY id DESC LIMIT 1",
			$registration_id,
			true
		);
	}

	public function option_changes( $registration_id ) {
		return $this->read(
			"SELECT detail_json,actor_label,created_at FROM {$this->db->prefix}mi_registration_events WHERE registration_id=%d AND event_type='MANAGEMENT_change_options' ORDER BY id DESC",
			$registration_id
		);
	}
}

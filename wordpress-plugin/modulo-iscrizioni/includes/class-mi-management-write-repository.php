<?php
defined( 'ABSPATH' ) || exit;

/** Usa la connessione del servizio, che decide i confini della transazione e gestisce gli errori. */
final class MI_Management_Write_Repository {
	private $db;

	public function __construct( $db ) {
		$this->db = $db;
	}

	public function begin() {
		return $this->db->query( 'START TRANSACTION' );
	}

	public function commit() {
		return $this->db->query( 'COMMIT' );
	}

	public function rollback() {
		return $this->db->query( 'ROLLBACK' );
	}

	public function participant( $id, array $changes ) {
		return $this->db->update( $this->db->prefix . 'mi_participants', $changes, array( 'id' => $id ) );
	}

	public function registration( $id, array $changes ) {
		return $this->db->update( $this->db->prefix . 'mi_registrations', $changes, array( 'id' => $id ) );
	}

	public function deposit( $person_id, $registration_id, $amount ) {
		return $this->db->update(
			$this->db->prefix . 'mi_participants',
			array( 'deposit_due_cents' => $amount ),
			array( 'id' => $person_id, 'registration_id' => $registration_id )
		);
	}

	public function options( $id, $person_id, $json ) {
		return $person_id
			? $this->participant( $person_id, array( 'options_json' => $json ) )
			: $this->registration( $id, array( 'order_options_json' => $json ) );
	}

	public function record_request( $request_id, $event_id, $registration_id, $hash ) {
		return $this->db->insert(
			$this->db->prefix . 'mi_management_requests',
			array(
				'request_id'      => $request_id,
				'event_id'        => $event_id,
				'registration_id' => $registration_id,
				'request_hash'    => $hash,
				'actor_id'        => get_current_user_id(),
				'created_at'      => current_time( 'mysql', true ),
			)
		);
	}

	public function lock_event( $event_id ) {
		return $this->db->query( $this->db->prepare(
			"INSERT INTO {$this->db->prefix}mi_management_state (event_id) VALUES (%d) ON DUPLICATE KEY UPDATE event_id=%d",
			$event_id, $event_id
		) );
	}

	public function advance_revision( $event_id ) {
		$changed = $this->db->query( $this->db->prepare(
			"UPDATE {$this->db->prefix}mi_management_state SET revision=revision+1 WHERE event_id=%d",
			$event_id
		) );
		// La chiave evento è univoca. Zero righe indica che la revisione non è avanzata.
		return 1 === $changed ? 1 : false;
	}

	public function queue_workspace( $event_id ) {
		return $this->db->query( $this->db->prepare(
			"UPDATE {$this->db->prefix}mi_registrations SET workspace_revision=workspace_revision+1,workspace_status='PENDING',workspace_attempts=0,workspace_next_attempt_at=NULL WHERE event_id=%d",
			$event_id
		) );
	}

	public function delete_room( $event_id, $code ) {
		return $this->db->query( $this->db->prepare(
			"DELETE FROM {$this->db->prefix}mi_rooms WHERE event_id=%d AND code=%s",
			$event_id, $code
		) );
	}

	public function store_room( $event_id, $code, $name, $capacity ) {
		return $this->db->query( $this->db->prepare(
			"INSERT INTO {$this->db->prefix}mi_rooms (event_id,code,name,capacity) VALUES (%d,%s,%s,%d) ON DUPLICATE KEY UPDATE name=VALUES(name),capacity=VALUES(capacity)",
			$event_id, $code, $name, $capacity
		) );
	}

	public function previous_request( $request_id ) {
		$row = $this->db->get_row( $this->db->prepare(
			"SELECT request_hash FROM {$this->db->prefix}mi_management_requests WHERE request_id=%s",
			$request_id
		), ARRAY_A );
		if ( $this->db->last_error ) throw new RuntimeException( 'Lettura del registro non disponibile.' );
		return $row;
	}
}

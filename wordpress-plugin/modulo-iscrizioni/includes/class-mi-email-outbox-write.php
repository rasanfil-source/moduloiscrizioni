<?php
defined( 'ABSPATH' ) || exit;

/** Scritture e blocchi della coda sulla stessa connessione del chiamante. */
final class MI_Email_Outbox_Write {
	private $db;
	private $table;

	public function __construct( $db ) {
		$this->db = $db;
		$this->table = $db->prefix . 'mi_email_outbox';
	}

	public function update( $data, $where ) {
		return $this->db->update( $this->table, $data, $where );
	}

	public function insert( $data ) {
		return $this->db->insert( $this->table, $data );
	}

	public function deletion_notice( $recipient, $key, $payload, $status ) {
		return $this->db->query( $this->db->prepare(
			"INSERT IGNORE INTO {$this->table} (registration_id,recipient,template_type,origin_key,payload_json,status,created_at) VALUES (0,%s,'EVENT_DELETED_NOTICE',%s,%s,%s,%s)",
			$recipient, $key, $payload, $status, current_time( 'mysql', true ) ) );
	}

	public function deletion_office( $segreteria, $key, $payload, $status ) {
		return $this->db->query( $this->db->prepare(
			"INSERT IGNORE INTO {$this->table} (registration_id,recipient,template_type,origin_key,payload_json,status,created_at) VALUES (0,%s,'EVENT_DELETED_SECRETARIAT',%s,%s,%s,%s)",
			$segreteria, $key, $payload, $status, current_time( 'mysql', true ) ) );
	}

	public function cancellation_office( $recipient, $key, $payload, $status ) {
		return $this->db->query( $this->db->prepare(
			"INSERT IGNORE INTO {$this->table} (registration_id,recipient,template_type,origin_key,payload_json,status,created_at) VALUES (0,%s,'EVENT_CANCELLED_SECRETARIAT',%s,%s,%s,%s)",
			$recipient, $key, $payload, $status, current_time( 'mysql', true ) ) );
	}

	public function manager_ready( $recipient, $origin_key, $payload_json, $status ) {
		return $this->db->query( $this->db->prepare(
			"INSERT IGNORE INTO {$this->table} (registration_id,recipient,template_type,origin_key,payload_json,status,created_at) VALUES (0,%s,'EVENT_MANAGER_READY',%s,%s,%s,%s)",
			$recipient, $origin_key, $payload_json, $status, current_time( 'mysql', true ) ) );
	}

	public function lock_campaign( $lock_name ) {
		return $this->db->get_var( $this->db->prepare( 'SELECT GET_LOCK(%s, 3)', $lock_name ) );
	}

	public function enqueue( $outbox_registration_id, $outbox_recipient, $outbox_type, $origin_key, $payload_json, $status, $now ) {
		return $this->db->query( $this->db->prepare(
			"INSERT IGNORE INTO {$this->table} (registration_id,recipient,template_type,origin_key,payload_json,status,created_at) VALUES (%d,%s,%s,%s,%s,%s,%s)",
			$outbox_registration_id, $outbox_recipient, $outbox_type, $origin_key, $payload_json, $status, $now ) );
	}

	public function release_lock( $lock_name ) {
		return $this->db->get_var( $this->db->prepare( 'SELECT RELEASE_LOCK(%s)', $lock_name ) );
	}

	public function enqueue_contact( $recipient, $type, $origin_key, $json, $status, $now ) {
		return $this->db->query( $this->db->prepare(
			"INSERT IGNORE INTO {$this->table} (registration_id,recipient,template_type,origin_key,payload_json,status,created_at) VALUES (0,%s,%s,%s,%s,%s,%s)",
			$recipient, $type, $origin_key, $json, $status, $now ) );
	}

	public function retry( $id ) {
		return $this->db->query( $this->db->prepare(
			"UPDATE {$this->table} SET status = CASE WHEN status = 'TEST_FAILED' THEN 'TEST_PENDING' ELSE 'PENDING' END, attempts = 0, last_error = NULL, sent_at = NULL, processing_started_at = NULL WHERE id = %d AND status IN ('FAILED', 'TEST_FAILED')",
			$id ) );
	}

	public function lock_worker( $lock ) {
		return $this->db->get_var( $this->db->prepare( 'SELECT GET_LOCK(%s, 0)', $lock ) );
	}

	public function recover_live( $stale ) {
		return $this->db->query( $this->db->prepare(
			"UPDATE {$this->table} SET status = 'PENDING', processing_started_at = NULL WHERE status = 'SENDING' AND processing_started_at < %s",
			$stale ) );
	}

	public function recover_tests( $stale ) {
		return $this->db->query( $this->db->prepare(
			"UPDATE {$this->table} SET status = 'TEST_PENDING', processing_started_at = NULL WHERE status = 'TEST_SENDING' AND processing_started_at < %s",
			$stale ) );
	}

	public function expire_live() {
		return $this->db->query( "UPDATE {$this->table} SET status = 'FAILED', processing_started_at = NULL, last_error = 'Tentativi esauriti; verifica l esito prima di riaccodare.' WHERE status = 'PENDING' AND attempts >= 5" );
	}

	public function expire_tests() {
		return $this->db->query( "UPDATE {$this->table} SET status = 'TEST_FAILED', processing_started_at = NULL, last_error = 'Tentativi esauriti; verifica l esito prima di riaccodare.' WHERE status = 'TEST_PENDING' AND attempts >= 5" );
	}

	public function claim( $stato_invio, $id, $riga ) {
		return $this->db->query( $this->db->prepare(
			"UPDATE {$this->table} SET status = %s, attempts = attempts + 1, processing_started_at = %s WHERE id = %d AND status = %s AND attempts = %d AND attempts < 5",
			$stato_invio, gmdate( 'Y-m-d H:i:s' ), $id, $riga['status'], (int) $riga['attempts'] ) );
	}

	public function defer( $row, $message, $id, $sending ) {
		return $this->db->query( $this->db->prepare(
			"UPDATE {$this->table} SET status=%s, attempts=GREATEST(0,attempts-1), processing_started_at=NULL, last_error=%s WHERE id=%d AND status=%s AND attempts=%d",
			$row['status'], $message, $id, $sending, (int) $row['attempts'] + 1 ) );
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
}

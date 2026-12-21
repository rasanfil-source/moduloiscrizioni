<?php
defined( 'ABSPATH' ) || exit;

/** Letture della coda e delle ricevute sulla connessione WordPress corrente. */
final class MI_Email_Outbox_Read {
	private $db;
	private $table;

	public function __construct( $db ) {
		$this->db = $db;
		$this->table = $db->prefix . 'mi_email_outbox';
	}

	public function pending_test() {
		return (int) $this->db->get_var( "SELECT COUNT(*) FROM {$this->table} WHERE template_type='PORTAL_COMMUNICATION_TEST' AND status IN ('TEST_PENDING','TEST_SENDING') AND attempts < 5" ) > 0;
	}

	public function first_test_id() {
		return absint( $this->db->get_var( "SELECT id FROM {$this->table} WHERE template_type='PORTAL_COMMUNICATION_TEST' AND status='TEST_PENDING' AND attempts < 5 ORDER BY id ASC LIMIT 1" ) );
	}

	public function batch( $status_filter, $cursor ) {
		$after = $cursor ? $this->db->prepare( ' AND id > %d', $cursor ) : '';
		return $this->db->get_results( "SELECT id, registration_id, recipient, template_type, payload_json, attempts, status FROM {$this->table} WHERE {$status_filter} AND attempts < 5{$after} ORDER BY id ASC LIMIT 10", ARRAY_A );
	}

	public function has_runnable( $status_filter ) {
		return (int) $this->db->get_var( "SELECT COUNT(*) FROM {$this->table} WHERE {$status_filter} AND attempts < 5" ) > 0;
	}

	public function receipt( $id, $lock = false ) {
		return $this->db->get_row( $this->db->prepare( "SELECT * FROM {$this->table} WHERE id = %d" . ( $lock ? ' FOR UPDATE' : '' ), $id ), ARRAY_A );
	}

	public function origin_id( $origin ) {
		return $this->db->get_var( $this->db->prepare( "SELECT id FROM {$this->table} WHERE origin_key = %s", $origin ) );
	}
}

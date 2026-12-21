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

	public function buyers( $event_id ) {
		return $this->db->get_results( $this->db->prepare(
			"SELECT buyer_email FROM {$this->db->prefix}mi_registrations WHERE event_id=%d AND status IN ('CONFIRMED','PENDING_PAYMENT','TRAVEL_PENDING','WAITLISTED','WAITLIST_OFFERED')",
			$event_id ), ARRAY_A );
	}

	public function registrations( $placeholders, $status_filter, $query_args ) {
		return $this->db->get_results( $this->db->prepare(
			"SELECT id,order_code,status,economic_mode,buyer_first_name,buyer_last_name,buyer_email,total_qty,total_cents,initial_due_cents,balance_cents,payment_methods_json,payment_deadline_at,snapshot_json FROM {$this->db->prefix}mi_registrations WHERE event_id=%d AND order_code IN ({$placeholders}) AND {$status_filter} ORDER BY id LIMIT 1000",
			$query_args ), ARRAY_A );
	}

	public function test_id( $origin_key ) {
		return $this->db->get_var( $this->db->prepare(
			"SELECT id FROM {$this->table} WHERE origin_key=%s AND template_type='PORTAL_COMMUNICATION_TEST'",
			$origin_key ) );
	}

	public function invite_matches( $order_placeholders, $condition, $group_id, $event_id, $order_codes ) {
		return $this->db->get_results( $this->db->prepare(
			"SELECT c.id,r.order_code FROM {$this->db->prefix}mi_group_contacts c JOIN {$this->db->prefix}mi_registrations r ON LOWER(TRIM(c.email))=LOWER(TRIM(r.buyer_email)) WHERE c.group_id=%d AND c.email<>'' AND r.event_id=%d AND r.capacity_released_at IS NULL AND r.order_code IN ({$order_placeholders}) AND " . $condition . " ORDER BY c.id FOR UPDATE", array_merge( array( $group_id, $event_id ), $order_codes ) ), ARRAY_A );
	}

	public function contacts( $placeholders, $group_id, $contact_ids ) {
		return $this->db->get_results( $this->db->prepare(
			"SELECT id,name,email FROM {$this->db->prefix}mi_group_contacts WHERE group_id=%d AND id IN ({$placeholders}) AND email<>'' ORDER BY id FOR UPDATE", array_merge( array( $group_id ), $contact_ids ) ), ARRAY_A );
	}

	public function legacy_origin( $marks, $legacy_keys ) {
		return $this->db->get_var( $this->db->prepare(
			"SELECT origin_key FROM {$this->table} WHERE origin_key IN ({$marks}) LIMIT 1",
			$legacy_keys ) );
	}

	public function active_contact( $event_payload ) {
		return $this->db->get_var( $this->db->prepare(
			"SELECT id FROM {$this->db->prefix}mi_group_contacts WHERE group_id=%d AND id=%d", absint( $event_payload['group_id'] ?? 0 ), absint( $event_payload['group_contact_id'] ) ) );
	}

	public function closed_registration( $riga ) {
		return $this->db->get_row( $this->db->prepare(
			"SELECT status,buyer_email FROM {$this->db->prefix}mi_registrations WHERE id=%d",
			$riga['registration_id'] ), ARRAY_A );
	}

	public function recipient( $riga ) {
		return $this->db->get_row( $this->db->prepare(
			"SELECT id,event_id,order_code,buyer_email FROM {$this->db->prefix}mi_registrations WHERE id=%d",
			$riga['registration_id'] ), ARRAY_A );
	}

	public function economics( $riga ) {
		return $this->db->get_row( $this->db->prepare(
			"SELECT economic_mode,total_cents FROM {$this->db->prefix}mi_registrations WHERE id=%d",
			$riga['registration_id'] ), ARRAY_A );
	}

	public function registration( $row ) {
		return $this->db->get_row( $this->db->prepare(
			"SELECT * FROM {$this->db->prefix}mi_registrations WHERE id=%d",
			$row['registration_id'] ), ARRAY_A );
	}
}

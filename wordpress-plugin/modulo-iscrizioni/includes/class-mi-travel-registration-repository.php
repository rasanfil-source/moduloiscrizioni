<?php
defined( 'ABSPATH' ) || exit;

/** Letture sulla connessione della transazione che gestisce i passaggi. */
final class MI_Travel_Registration_Repository {
	private $db;

	public function __construct( $db ) {
		$this->db = $db;
	}

	private function check() {
		if ( $this->db->last_error ) throw new RuntimeException( 'Gestione passaggi momentaneamente non disponibile.' );
	}

	public function cancellation( $id, $cancellation_id, $lock ) {
		$wpdb = $this->db;
		$table = $wpdb->prefix . 'mi_registration_events';
		$invite = $wpdb->get_row( $wpdb->prepare( "SELECT e.registration_id,e.detail_json FROM {$table} e JOIN {$wpdb->prefix}mi_travel d ON d.registration_id=e.registration_id WHERE e.id=%d AND e.event_type='participant_cancelled' AND d.participant_id=%d" . ( $lock ? ' FOR UPDATE' : '' ), $cancellation_id, $id ), ARRAY_A );
		$this->check();
		return $invite;
	}

	public function confirmed( $cancellation_id, $lock ) {
		$wpdb = $this->db;
		$table = $wpdb->prefix . 'mi_registration_events';
		$confirmed = (bool) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE source_cancellation_id=%d" . ( $lock ? ' FOR UPDATE' : '' ), $cancellation_id ) );
		$this->check();
		return $confirmed;
	}

	public function participants( $registration_id ) {
		$wpdb = $this->db;
		$stored = $wpdb->get_results( $wpdb->prepare( "SELECT id,ticket_type_code,ticket_index FROM {$wpdb->prefix}mi_participants WHERE registration_id=%d", $registration_id ), ARRAY_A );
		$this->check();
		return $stored;
	}

	public function status( $registration_id ) {
		$wpdb = $this->db;
		$booking = $wpdb->get_var( $wpdb->prepare( "SELECT status FROM {$wpdb->prefix}mi_registrations WHERE id=%d", $registration_id ) );
		$this->check();
		return $booking;
	}
}

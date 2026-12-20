<?php
defined( 'ABSPATH' ) || exit;

/** Collegamenti personali ai passaggi. Usa la connessione della transazione chiamante. */
final class MI_Travel_Links {
	private $db;

	public function __construct( $db ) {
		$this->db = $db;
	}

	private function check( $result = true ) {
		if ( false === $result || $this->db->last_error ) throw new RuntimeException( 'Gestione passaggi momentaneamente non disponibile.' );
	}

	private static function generate() {
		return bin2hex( random_bytes( 32 ) );
	}

	/** Solo nuova iscrizione o sostituzione esplicita, mai per una lettura ordinaria. */
	public static function fresh_fields() {
		return array( 'access_token' => self::generate(), 'legacy_token_allowed' => 0 );
	}

	public function replace_locked( $id ) {
		$this->check( $this->db->update( $this->db->prefix . 'mi_travel', self::fresh_fields(), array( 'participant_id' => $id ) ) );
	}

	public function url( $id ) {
		return add_query_arg( array( 'mi_travel' => (int) $id, 'travel_token' => $this->token( $id ) ), home_url( '/' ) );
	}

	private function token( $id ) {
		$wpdb = $this->db;
		$table = $wpdb->prefix . 'mi_travel';
		$token = $wpdb->get_var( $wpdb->prepare( "SELECT access_token FROM {$table} WHERE participant_id=%d", $id ) );
		$this->check();
		if ( null === $token || '' === $token ) {
			// La scrittura condizionale rende stabile il link anche con due richieste simultanee.
			$this->check( $wpdb->query( $wpdb->prepare( "UPDATE {$table} SET access_token=%s WHERE participant_id=%d AND (access_token IS NULL OR access_token='')", self::generate(), $id ) ) );
			$token = $wpdb->get_var( $wpdb->prepare( "SELECT access_token FROM {$table} WHERE participant_id=%d", $id ) );
			$this->check();
		}
		if ( ! is_string( $token ) || ! preg_match( '/^[a-f0-9]{64}$/D', $token ) ) throw new RuntimeException( 'Collegamento del viaggio non disponibile.' );
		return $token;
	}

	public function valid_token( $id, $token ) {
		if ( ! is_string( $token ) || ! preg_match( '/^[a-f0-9]{64}$/D', $token ) ) return false;
		$wpdb = $this->db;
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT access_token,legacy_token_allowed FROM {$wpdb->prefix}mi_travel WHERE participant_id=%d", $id ), ARRAY_A );
		$this->check();
		if ( ! $row ) return false;
		if ( ! empty( $row['access_token'] ) && hash_equals( $row['access_token'], $token ) ) return true;
		return ! empty( $row['legacy_token_allowed'] ) && (int) get_option( 'mi_travel_legacy_tokens_until', 0 ) > time() && hash_equals( hash_hmac( 'sha256', 'mi-travel|' . (int) $id, wp_salt( 'auth' ) ), $token );
	}
}

<?php
defined( 'ABSPATH' ) || exit;

/** Viste di lettura ricostruibili. I chiamanti verificano i permessi a ogni richiesta;
 * la cache considera revisioni dei dati canonici, stato dell'evento e schema ereditato.
 */
final class MI_Event_Read_Cache {
	public static function state( $event_id ) {
		global $wpdb;
		$event_id = absint( $event_id );
		// Il solo passaggio della scadenza non libera camere. La transizione
		// effettiva incrementa workspace_revision anche per una scadenza parziale.
		$rows = $wpdb->get_row( $wpdb->prepare(
			"SELECT COUNT(*) total, COALESCE(MAX(id),0) max_id,
			        COALESCE(SUM(workspace_revision),0) revisions,
			        COALESCE(SUM(workspace_status<>'SYNCED'),0) pending
			 FROM {$wpdb->prefix}mi_registrations WHERE event_id=%d",
			$event_id
		), ARRAY_A );
		if ( $wpdb->last_error || ! is_array( $rows ) ) throw new RuntimeException( 'Versione delle iscrizioni non disponibile.' );
		$revision = $wpdb->get_var( $wpdb->prepare( "SELECT revision FROM {$wpdb->prefix}mi_management_state WHERE event_id=%d", $event_id ) );
		if ( $wpdb->last_error ) throw new RuntimeException( 'Versione della gestione non disponibile.' );
		$travel = $wpdb->get_results( $wpdb->prepare( "SELECT participant_id,driver_id,mode,state,seats,price_cents,origin,departure_at,offer_expires_at,decision_deadline_at,required_ride,companion_of,offer_revision FROM {$wpdb->prefix}mi_travel WHERE event_id=%d ORDER BY participant_id", $event_id ), ARRAY_A );
		if ( $wpdb->last_error || ! is_array( $travel ) ) throw new RuntimeException( 'Versione dei passaggi non disponibile.' );
		wp_cache_delete( $event_id, 'post_meta' );
		wp_cache_delete( $event_id, 'posts' );
		$event = get_post( $event_id );
		if ( ! $event || MI_Event_Post_Type::EVENT_TYPE !== $event->post_type ) throw new RuntimeException( 'Evento non disponibile.' );
		$meta = get_post_meta( $event_id );
		foreach ( array_keys( $meta ) as $key ) {
			if ( 0 !== strpos( $key, '_mi_' ) || preg_match( '/^_mi_(projection_|sheet_|operational_sheet_)/', $key ) ) unset( $meta[$key] );
		}
		$pending = (int) $rows['pending']; unset( $rows['pending'] );
		$context = array(
			'version' => defined( 'MI_VERSION' ) ? MI_VERSION : '',
			'timezone' => ( $travel || '1' === ( $meta['_mi_registration_timestamps'][0] ?? '' ) ) && function_exists( 'wp_timezone_string' ) ? wp_timezone_string() : '',
		);
		$token = hash( 'sha256', MI_Workspace_Client::stable_json( array( $context, $rows, (string) $revision, $travel, $event->post_title, $event->post_status, $meta, MI_Field_Schema::workspace_event_schema( $event_id ), MI_Field_Schema::resolved_operational_profile( $event_id ), get_locale() ) ) );
		return array( 'token' => $token, 'pending' => $pending );
	}
	public static function get( $event_id, $token ) {
		$cached = get_transient( 'mi_read_267_' . absint( $event_id ) );
		if ( ! is_array( $cached ) || ( $cached['token'] ?? '' ) !== $token || ! isset( $cached['data'] ) || ! is_string( $cached['data'] ) ) return null;
		$compressed = base64_decode( $cached['data'], true );
		if ( false === $compressed ) return null;
		$json = gzuncompress( $compressed, 32000000 );
		$result = is_string( $json ) ? json_decode( $json, true ) : null;
		return is_array( $result ) ? $result : null;
	}
	public static function put( $event_id, $token, array $model ) {
		$json = wp_json_encode( $model );
		if ( ! is_string( $json ) || strlen( $json ) > 32000000 ) return;
		$data = gzcompress( $json, 1 );
		if ( false === $data ) return;
		$cached = array( 'token' => $token, 'data' => base64_encode( $data ) );
		global $wpdb;
		$packet = (int) $wpdb->get_var( 'SELECT @@max_allowed_packet' );
		// Include base64, serializzazione e margine per escaping SQL e nome opzione.
		$limit = min( 524288, max( 0, (int) ( ( $packet - 8192 ) / 2 ) ) );
		if ( strlen( serialize( $cached ) ) <= $limit ) set_transient( 'mi_read_267_' . absint( $event_id ), $cached, 300 );
	}
}

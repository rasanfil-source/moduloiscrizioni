<?php
define( 'ABSPATH', __DIR__ );
define( 'MI_WORKSPACE_WEBAPP_URL', 'https://script.google.com/macros/s/test-deployment/exec' );
define( 'MI_WORKSPACE_SHARED_SECRET', str_repeat( 's', 40 ) );

class WP_Error {
	public $code;
	public $message;
	public $data;
	public function __construct( $code, $message = '', $data = null ) { $this->code = $code; $this->message = $message; $this->data = $data; }
	public function get_error_code() { return $this->code; }
}
function is_wp_error( $value ) { return $value instanceof WP_Error; }
function get_option( $key, $default = false ) { return $GLOBALS['workspace_test_options'][ $key ] ?? $default; }
function update_option( $key, $value, $autoload = null ) { $GLOBALS['workspace_test_options'][ $key ] = $value; return true; }
function sanitize_key( $value ) { return strtolower( preg_replace( '/[^a-z0-9_\-]/', '', (string) $value ) ); }
function wp_json_encode( $value, $flags = 0 ) { return json_encode( $value, $flags ); }
function wp_remote_post( $url, $args ) { $GLOBALS['workspace_test_request'] = $args; return ( $GLOBALS['workspace_test_responder'] )( $args ); }
function wp_remote_get() { throw new RuntimeException( 'Unexpected redirect.' ); }
function wp_remote_retrieve_response_code( $response ) { return $response['status']; }
function wp_remote_retrieve_body( $response ) { return $response['body']; }
function wp_remote_retrieve_header( $response, $header ) { return $response['headers'][ $header ] ?? ''; }
function current_user_can() { return false; }
function sanitize_text_field( $value ) { return (string) $value; }

require __DIR__ . '/../modulo-iscrizioni/includes/class-mi-workspace-client.php';

function workspace_assert( $condition, $message ) {
	if ( ! $condition ) throw new RuntimeException( $message );
}

function workspace_signed_body( array $request, array $payload, array $changes = array() ) {
	$payload_json = json_encode( $payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
	$timestamp = (int) floor( microtime( true ) * 1000 );
	$payload_hash = hash( 'sha256', $payload_json );
	$nonce = $request['nonce'];
	$action = $request['action'];
	$request_timestamp = (int) $request['timestamp'];
	$message = "1\n" . $timestamp . "\n" . $request_timestamp . "\n" . $nonce . "\n" . $action . "\n" . $payload_hash;
	$signature = rtrim( strtr( base64_encode( hash_hmac( 'sha256', $message, MI_WORKSPACE_SHARED_SECRET, true ) ), '+/', '-_' ), '=' );
	$envelope = array_merge( array(
		'protocol' => 1,
		'timestamp' => $timestamp,
		'request_timestamp' => $request_timestamp,
		'nonce' => $nonce,
		'action' => $action,
		'payload_base64url' => rtrim( strtr( base64_encode( $payload_json ), '+/', '-_' ), '=' ),
		'payload_hash' => $payload_hash,
		'signature' => $signature,
	), $changes );
	return json_encode( array( '_mi_workspace_response' => $envelope ) );
}

function workspace_call( callable $responder ) {
	$GLOBALS['workspace_test_responder'] = $responder;
	return MI_Workspace_Client::request( 'PING', array( 'source' => 'WORDPRESS' ) );
}

$GLOBALS['workspace_test_options'] = array();
$legacy = workspace_call( static function () { return array( 'status' => 200, 'body' => '{"ok":true,"service":"legacy"}' ); } );
workspace_assert( is_array( $legacy ) && 'legacy' === $legacy['service'], 'Legacy response should work during migration.' );
workspace_assert( empty( $GLOBALS['workspace_test_options']['mi_workspace_response_signature_enforced'] ), 'Legacy response must not enable enforcement.' );

$signed = workspace_call( static function ( $args ) {
	$request = json_decode( $args['body'], true );
	return array( 'status' => 200, 'body' => workspace_signed_body( $request, array( 'ok' => true, 'service' => 'signed', 'message' => 'è valido' ) ) );
} );
workspace_assert( is_array( $signed ) && 'signed' === $signed['service'] && 'è valido' === $signed['message'], 'Signed payload should be verified and unwrapped.' );
workspace_assert( '1' === $GLOBALS['workspace_test_options']['mi_workspace_response_signature_enforced'], 'A valid signed response must enable downgrade protection.' );

$unsigned = workspace_call( static function () { return array( 'status' => 200, 'body' => '{"ok":true}' ); } );
workspace_assert( is_wp_error( $unsigned ) && 'mi_workspace_response_unsigned' === $unsigned->get_error_code(), 'Unsigned downgrade should be rejected.' );

$tampered = workspace_call( static function ( $args ) {
	$request = json_decode( $args['body'], true );
	$body = json_decode( workspace_signed_body( $request, array( 'ok' => true ) ), true );
	$body['_mi_workspace_response']['payload_base64url'] = rtrim( strtr( base64_encode( '{"ok":true,"tampered":true}' ), '+/', '-_' ), '=' );
	return array( 'status' => 200, 'body' => json_encode( $body ) );
} );
workspace_assert( is_wp_error( $tampered ) && 'mi_workspace_response_invalid_signature' === $tampered->get_error_code(), 'Tampered payload should be rejected.' );

$mismatch = workspace_call( static function ( $args ) {
	$request = json_decode( $args['body'], true );
	$body = json_decode( workspace_signed_body( $request, array( 'ok' => true ) ), true );
	$body['_mi_workspace_response']['action'] = 'OTHER_ACTION';
	return array( 'status' => 200, 'body' => json_encode( $body ) );
} );
workspace_assert( is_wp_error( $mismatch ) && 'mi_workspace_response_invalid_signature' === $mismatch->get_error_code(), 'Response must be correlated to action and request.' );

echo "PASS Workspace response signatures, request binding, TOFU migration, and downgrade rejection.\n";

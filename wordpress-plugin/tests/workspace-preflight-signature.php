<?php
require __DIR__ . '/../../tools/verifica-deployment-workspace.php';

function workspace_preflight_assert( $condition, $message ) {
	if ( ! $condition ) throw new RuntimeException( $message );
}

$secret = str_repeat( 'p', 40 );
$request = json_decode( mi_workspace_request_body( $secret ), true, 16, JSON_THROW_ON_ERROR );
$payload = array(
	'ok' => true,
	'schema_version' => '1.14.2',
	'direct_projection' => true,
	'standalone' => true,
	'central_workbook' => false,
	'projection_pull' => true,
	'response_signing' => true,
	'response_protocol' => 1,
);
$payload_json = json_encode( $payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
$timestamp = (int) floor( microtime( true ) * 1000 );
$payload_hash = hash( 'sha256', $payload_json );
$message = "1\n" . $timestamp . "\n" . (int) $request['timestamp'] . "\n" . $request['nonce'] . "\nSTATO_SCHEMA\n" . $payload_hash;
$signature = rtrim( strtr( base64_encode( hash_hmac( 'sha256', $message, $secret, true ) ), '+/', '-_' ), '=' );
$outer = array( '_mi_workspace_response' => array(
	'protocol' => 1,
	'timestamp' => $timestamp,
	'request_timestamp' => (int) $request['timestamp'],
	'nonce' => $request['nonce'],
	'action' => 'STATO_SCHEMA',
	'payload_base64url' => rtrim( strtr( base64_encode( $payload_json ), '+/', '-_' ), '=' ),
	'payload_hash' => $payload_hash,
	'signature' => $signature,
) );
$decoded = mi_workspace_verify_response( $outer, $secret, (int) $request['timestamp'], $request['nonce'], 'STATO_SCHEMA' );
workspace_preflight_assert( mi_workspace_capabilities( $decoded ) === array(), 'Valid signed deployment should pass preflight.' );

$tampered = $outer;
$tampered['_mi_workspace_response']['nonce'] = 'other-request';
$rejected = false;
try { mi_workspace_verify_response( $tampered, $secret, (int) $request['timestamp'], $request['nonce'], 'STATO_SCHEMA' ); }
catch ( RuntimeException $error ) { $rejected = true; }
workspace_preflight_assert( $rejected, 'Preflight must reject an uncorrelated response.' );

$legacy = $payload;
$legacy['schema_version'] = '1.14.1';
workspace_preflight_assert( count( mi_workspace_capabilities( $legacy ) ) >= 2, 'Legacy unsigned schema should fail capability preflight.' );

echo "PASS Workspace deployment preflight requires current signed response capabilities.\n";

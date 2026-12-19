<?php
define( 'ABSPATH', __DIR__ );
require __DIR__ . '/../modulo-iscrizioni/includes/class-mi-email-transport.php';
class WP_Error {
	public $code, $data;
	function __construct( $code, $message, $data = null ) {
		$this->code = $code;
		$this->data = $data;
	}
}
function is_wp_error( $value ) { return $value instanceof WP_Error; }
function sanitize_key( $value ) { return strtolower( $value ); }
function sanitize_email( $value ) { return $value; }
function verify_mail( $ok ) {
	if ( ! $ok ) throw new RuntimeException( 'Trasporto email, riga ' . debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS, 1 )[0]['line'] );
}
$calls = $options = $results = $deliveries = array();
$transport = new MI_Email_Transport(
	static function ( $action, $payload ) use ( &$calls, &$reply ) {
		$calls[] = array( $action, $payload );
		if ( $reply instanceof Throwable ) throw $reply;
		return $reply;
	},
	static function ( $key, $value, $autoload ) use ( &$options ) {
		verify_mail( false === $autoload );
		$options[$key] = $value;
	}
);
$reply = array( 'ok' => true, 'channel' => 'GOOGLE_WORKSPACE' );
verify_mail( $reply === $transport->test( array() ) && 'INVIA_EMAIL_PROVA' === $calls[0][0] );
verify_mail( true === $transport->send( 'INVIA_EMAIL_CONFERMA', array() ) );
$reply['channel'] = 'OTHER';
verify_mail( false === $transport->send( 'INVIA_EMAIL_CONFERMA_MITTENTE', array() ) );
foreach ( array( 'a', 'b', 'c' ) as $key ) {
	$deliveries[] = array( 'row' => array( 'id' => $key ), 'payload' => array( 'delivery_key' => $key, 'indirizzo_mittente' => $key . '@example.invalid' ) );
}
$record = static function ( $row, $result ) use ( &$results ) { $results[$row['id']] = $result; };
$reply = array( 'quota_remaining' => -1, 'results' => array(
	'b' => array( 'ok' => true, 'channel' => 'GOOGLE_WORKSPACE' ),
	'a' => array( 'error' => 'EMAIL_ALIAS_NOT_AUTHORIZED' ),
) );
$transport->batch( $deliveries, $record );
verify_mail( true === $results['b'] && 'EMAIL_RESULT_MISSING' === $results['c']->data['remote_code'] );
verify_mail( 'EMAIL_ALIAS_NOT_AUTHORIZED' === $results['a']->data['remote_code'] );
verify_mail( 0 === $options['mi_email_quota_remaining'] && 'a@example.invalid' === $options['mi_last_alias_failure']['sender'] );
$reply = new RuntimeException();
$results = array();
$transport->batch( $deliveries, $record );
verify_mail( 5 === count( $calls ) && $calls[3] === $calls[4] && 3 === count( $results ) );
foreach ( $results as $result ) verify_mail( 'mi_email_transport' === $result->code );
echo "PASS email transport\n";

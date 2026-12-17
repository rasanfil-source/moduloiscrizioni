<?php
define( 'ABSPATH', __DIR__ );
require __DIR__ . '/../modulo-iscrizioni/includes/class-mi-event-payment-schedule.php';
function get_post_meta( $id, $key, $single ) {
	if ( 42 !== $id || ! $single ) throw new RuntimeException( 'Evento inatteso' );
	return $GLOBALS['dates'][ $key ] ?? '';
}
$dates = array( '_mi_payment_deadline_at' => '2025-01-03T18:00', '_mi_balance_deadline_at' => '2025-02-01T12:00' );
foreach ( array( false, true ) as $modern ) {
	if ( $modern ) {
		$dates['_mi_full_payment_deadline_at'] = '2026-03-01T13:00';
		$dates['_mi_deposit_deadline_at'] = '2026-02-01T13:00';
	}
	$full = MI_Event_Payment_Schedule::stored( 42, 'FULL_PAYMENT' );
	$split = MI_Event_Payment_Schedule::stored( 42, 'DEPOSIT_BALANCE' );
	if ( $full['full'] !== ($dates['_mi_full_payment_deadline_at'] ?? $dates['_mi_payment_deadline_at']) ||
		$split['deposit'] !== ($dates['_mi_deposit_deadline_at'] ?? $dates['_mi_payment_deadline_at']) ||
		$split['balance'] !== $dates['_mi_balance_deadline_at'] ) throw new RuntimeException( 'Scadenze incoerenti' );
}
if ( array_filter( MI_Event_Payment_Schedule::stored( 0, 'FULL_PAYMENT' ) ) ||
	array_filter( MI_Event_Payment_Schedule::stored( 42, 'REGISTRATION_ONLY' ) ) ) throw new RuntimeException( 'Scadenza inattesa' );
echo "PASS scadenze storiche, specifiche e inattive.\n";

require_once __DIR__ . '/../modulo-iscrizioni/includes/class-mi-registration-service.php';
require_once __DIR__ . '/../modulo-iscrizioni/includes/class-mi-event-post-type.php';
class WP_Error {
	public $field;
	function __construct( $code, $message, $field = null ) { $this->field = $field; }
}
function is_wp_error( $value ) { return $value instanceof WP_Error; }
function sanitize_key( $value ) { return strtolower( $value ); }
function sanitize_text_field( $value ) { return trim( $value ); }
function wp_unslash( $value ) { return $value; }
function wp_timezone() { return new DateTimeZone( 'Europe/Rome' ); }
function current_time( $format ) { return '2026-03-10T12:00'; }
$dates = array( '_mi_economic_mode' => 'DEPOSIT_BALANCE', '_mi_payment_deadline_at' => '2026-03-01T10:00', '_mi_balance_deadline_at' => '2026-03-08T10:00' );
foreach ( array(
	array( '2026-03-01T10:00', '2026-03-08T10:00', true, true ),
	array( '2026-03-02T10:00', '2026-03-08T10:00', false, true ),
	array( '2026-03-01T10:00', '2026-03-09T10:00', false, true ),
	array( '2026-03-01T10:00', '2026-03-10T12:00', true, true ),
	array( '2026-03-01T10:00', '2026-03-01T10:00', false, false ),
	array( '2026-02-31T10:00', '2026-03-15T10:00', false, false ),
	array( '2026-03-01T10:00', '2026-05-01T12:01', false, false ),
) as list( $deposit, $balance, $edit_ok, $saved_ok ) ) {
	$_POST = array( 'mi_economic_mode'=>'DEPOSIT_BALANCE', 'mi_pricing_mode'=>'FIXED', 'mi_deposit_payment_deadline_at'=>$deposit, 'mi_balance_payment_deadline_at'=>$balance, 'mi_event_starts_at'=>'2026-05-01T12:00' );
	$config = array( 'economic_mode'=>'DEPOSIT_BALANCE', 'payment_deadline_deposit_at'=>$deposit, 'payment_deadline_balance_at'=>$balance, 'event_starts_at'=>$_POST['mi_event_starts_at'] );
	$editor = MI_Event_Post_Type::validate_editor_schedule( 42 );
	$wizard = MI_Registration_Service::validate_payment_deadlines( $config, true, MI_Event_Payment_Schedule::stored( 42, 'DEPOSIT_BALANCE' ) );
	$saved = MI_Registration_Service::validate_payment_deadlines( $config );
	if ( ( true === $editor ) !== $edit_ok || ( true === $wizard ) !== $edit_ok || ( true === $saved ) !== $saved_ok ) throw new RuntimeException( "Scadenze divergenti: $deposit, $balance" );
}
if ( array_filter( MI_Event_Payment_Schedule::stored( 42, 'FULL_PAYMENT' ) ) ) throw new RuntimeException( 'Cambio modalità ha ereditato una scadenza inattiva' );
$dates = array( '_mi_payment_deadline_at' => '2026-03-01T10:00' );
$full = array( 'economic_mode'=>'FULL_PAYMENT', 'event_starts_at'=>'2026-05-01T12:00', 'payment_deadline_at'=>$dates['_mi_payment_deadline_at'] );
foreach ( array( 42 => true, 0 => false ) as $id => $accepted ) {
	$result = MI_Registration_Service::validate_payment_deadlines( $full, true, MI_Event_Payment_Schedule::stored( $id, 'FULL_PAYMENT' ) );
	if ( ( true === $result ) !== $accepted ) throw new RuntimeException( 'Scadenza storica in creazione o modifica' );
}
$full['opens_at'] = $full['payment_deadline_at'];
if ( ! is_wp_error( MI_Registration_Service::validate_payment_deadlines( $full ) ) ) throw new RuntimeException( 'Scadenza salvata uguale all’apertura' );
echo "PASS contratto editor, dati wizard e configurazione salvata.\n";

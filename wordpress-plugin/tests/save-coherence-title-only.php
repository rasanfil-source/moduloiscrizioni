<?php
// Simulazione autonoma. Il collaudo WP verifica nonce reali e persistenza da una seconda connessione.
define('ABSPATH',__DIR__.'/');
final class WP_Error {
 public $code, $message;
 function __construct($code,$message,$data=null){$this->code=$code;$this->message=$message;}
 function get_error_message(){return $this->message;}
 function get_error_code(){return $this->code;}
}
function is_wp_error($v){return $v instanceof WP_Error;}
function absint($v){return abs((int)$v);}
function sanitize_key($v){return preg_replace('/[^a-z0-9_-]/','',strtolower((string)$v));}
function sanitize_text_field($v){return trim(strip_tags((string)$v));}
function sanitize_textarea_field($v){return sanitize_text_field($v);}
function wp_timezone(){return new DateTimeZone('Europe/Rome');}
function wp_date($format,$stamp=null,$tz=null){return (new DateTimeImmutable('@'.($stamp??time())))->setTimezone($tz?:wp_timezone())->format($format);}
$root=dirname(__DIR__,2);
require_once __DIR__.'/../modulo-iscrizioni/includes/class-mi-field-schema.php';
require_once __DIR__.'/../modulo-iscrizioni/includes/class-mi-registration-service.php';
define( 'MINUTE_IN_SECONDS', 60 );
define( 'ARRAY_A', 'ARRAY_A' );
function wp_unslash( $v ) { return $v; }
function wp_verify_nonce( $nonce, $action ) { return 'synthetic' === $nonce && 'mi_save_event' === $action; }
function wp_is_post_autosave( $id ) { return false; }
function wp_is_post_revision( $id ) { return false; }
function current_user_can( ...$v ) { return true; }
function get_current_user_id() { return 1; }
function current_time( $format, $gmt = false ) { return ( new DateTimeImmutable( 'now', wp_timezone() ) )->format( $format ); }
function get_privacy_policy_url() { return 'https://example.invalid/privacy'; }
function get_option( $key, $default = false ) { return $default; }
function get_post_type( $id ) { return MI_Event_Post_Type::ACTIVITY_TYPE; }
function get_post_status( $id ) { return 'draft'; }
function get_post_meta( $id, $key, $single = true ) { return $GLOBALS['meta'][ $id ][ $key ] ?? ''; }
function update_post_meta( $id, $key, $v ) { $GLOBALS['meta'][ $id ][ $key ] = $v; }
function delete_post_meta( $id, $key ) { unset( $GLOBALS['meta'][ $id ][ $key ] ); }
function set_transient( $key, $value, $ttl = 0 ) { $GLOBALS['transients'][ $key ] = $value; return true; }
function get_transient( $key ) { return $GLOBALS['transients'][ $key ] ?? false; }
function wp_json_encode( $v ) { return json_encode( $v ); }
function sanitize_title( $v ) { return sanitize_key( $v ); }
function get_posts( ...$v ) { return array(); }
function wp_die( $v ) { throw new RuntimeException( $v ); }
class MI_Access { static function can_access_activity( $id ) { return true; } static function can_access_event( $id ) { return true; } }
foreach ( array( 'place-links', 'event-post-type', 'admin', 'extra-services', 'attendance-report', 'payment-ledger' ) as $name ) {
	require_once $root . '/wordpress-plugin/modulo-iscrizioni/includes/class-mi-' . $name . '.php';
}

function title_only_fail( $message ) {
	fwrite( STDERR, "FAIL: {$message}\n" );
	exit( 1 );
}

$questions = array(
	array( 'key' => 'custom_turno', 'label' => 'Turno', 'type' => 'select', 'options' => array( 'Mattina', 'Sera' ), 'required' => true, 'retention' => 'STANDARD' ),
	array( 'key' => 'custom_q2', 'label' => 'Nota 2', 'type' => 'text', 'options' => array(), 'required' => false, 'retention' => 'STANDARD' ),
	array( 'key' => 'custom_q3', 'label' => 'Nota 3', 'type' => 'text', 'options' => array(), 'required' => false, 'retention' => 'STANDARD' ),
	array( 'key' => 'custom_q4', 'label' => 'Nota 4', 'type' => 'text', 'options' => array(), 'required' => true, 'retention' => 'STANDARD' ),
	array( 'key' => 'custom_q5', 'label' => 'Nota 5', 'type' => 'select', 'options' => array( 'A', 'B' ), 'required' => true, 'retention' => 'STANDARD' ),
	array( 'key' => 'custom_q6', 'label' => 'Nota 6', 'type' => 'yesno', 'options' => array(), 'required' => false, 'retention' => 'STANDARD' ),
	array( 'key' => 'custom_q7', 'label' => 'Nota 7', 'type' => 'textarea', 'options' => array(), 'required' => true, 'retention' => 'STANDARD' ),
);
$GLOBALS['meta'][42] = array(
	'_mi_activity_id' => 5,
	'_mi_capacity' => 44,
	'_mi_waitlist_enabled' => '1',
	'_mi_waitlist_capacity' => 35,
	'_mi_waitlist_offer_hours' => 36,
	'_mi_waitlist_fast' => '1',
	'_mi_reopened_payment_hours' => 24,
	'_mi_custom_participant_fields' => $questions,
	'_mi_pricing_mode' => 'CALCULATED',
	'_mi_fixed_price_cents' => 4000,
	'_mi_economic_mode' => 'FULL_PAYMENT',
	'_mi_deposit_mode' => 'FIXED',
	'_mi_deposit_fixed_cents' => 1000,
	'_mi_deposit_percentage' => 40,
	'_mi_payment_methods' => array( 'CASH' ),
	'_mi_event_starts_at' => '2027-06-02T10:00',
	'_mi_registration_closes_at' => '2027-06-01T10:00',
	'_mi_full_payment_deadline_at' => '2027-05-20T10:00',
	'_mi_ticket_types' => array( array( 'code' => 'standard', 'name' => 'Quota', 'price_cents' => 2500, 'max_per_order' => 5, 'capacity' => 0 ) ),
);
$GLOBALS['meta'][42]['_mi_event_location']='Prima';
$before = $GLOBALS['meta'][42];
$_POST = array(
	'mi_event_nonce' => 'synthetic',
	'mi_activity_id' => 5,
	'mi_event_location' => 'Completo',
	'mi_capacity' => 44,
	'mi_waitlist_enabled' => '1',
	'mi_waitlist_capacity' => 35,
	'mi_waitlist_offer_hours' => 36,
	'mi_waitlist_fast' => '1',
	'mi_waitlist_fast_present' => '1',
	'mi_reopened_payment_hours' => 24,
	'mi_registration_closes_at' => '2027-06-01T10:00',
	'mi_event_starts_at' => '2027-06-02T10:00',
	'mi_pricing_mode' => 'CALCULATED',
	'mi_economic_mode' => 'FULL_PAYMENT',
	'mi_full_payment_deadline_at' => '2027-05-20T10:00',
	'mi_payment_methods' => array( 'CASH' ),
	'mi_ticket_code' => array( 'standard' ),
	'mi_ticket_name' => array( 'Quota' ),
	'mi_ticket_price' => array( '25' ),
	'mi_ticket_max' => array( '5' ),
	'mi_custom_field_key' => array( 'turno', 'q2', 'q3', 'q4', 'q5', 'q6', 'q7' ),
	'mi_custom_field_label' => array( 'Turno', 'Nota 2', 'Nota 3', 'Nota 4', 'Nota 5', 'Nota 6', 'Nota 7' ),
	'mi_custom_field_type' => array( 'select', 'text', 'text', 'text', 'select', 'yesno', 'textarea' ),
	'mi_custom_field_options' => array( "Mattina\nSera", '', '', '', "A\nB", '', '' ),
	'mi_custom_field_retention' => array( 'STANDARD', 'STANDARD', 'STANDARD', 'STANDARD', 'STANDARD', 'STANDARD', 'STANDARD' ),
	'mi_custom_field_required' => array( 0 => '1', 3 => '1', 4 => '1', 6 => '1' ),
);
MI_Event_Post_Type::save_event( 42, (object) array( 'post_status' => 'draft' ) );
$after = $GLOBALS['meta'][42];
if(!empty($GLOBALS['transients']) || 'Completo' !== $after['_mi_event_location']) title_only_fail('Salvataggio completo respinto o ignorato');
foreach ( array( '_mi_capacity', '_mi_waitlist_enabled', '_mi_waitlist_capacity', '_mi_waitlist_offer_hours', '_mi_waitlist_fast', '_mi_reopened_payment_hours', '_mi_pricing_mode', '_mi_fixed_price_cents', '_mi_economic_mode', '_mi_deposit_mode', '_mi_deposit_fixed_cents', '_mi_deposit_percentage', '_mi_payment_methods' ) as $key ) {
	if ( ( $after[ $key ] ?? null ) != ( $before[ $key ] ?? null ) ) {
		title_only_fail( "Il salvataggio di sola configurazione ha alterato {$key}." );
	}
}
$saved_questions = $after['_mi_custom_participant_fields'] ?? array();
if ( count( $saved_questions ) !== 7 ) title_only_fail( 'Le sette domande devono restare dopo un salvataggio che le reinvia tutte.' );
if ( ( $saved_questions[4]['key'] ?? '' ) !== 'custom_q5' || ( $saved_questions[4]['options'] ?? array() ) !== array( 'A', 'B' ) || empty( $saved_questions[4]['required'] ) ) {
	title_only_fail( 'La quinta domanda deve conservare identificativo, opzioni e obbligatorietà.' );
}

$title_only_before = $GLOBALS['meta'][42];
$_POST = array('mi_event_location'=>'Ignorato');
MI_Event_Post_Type::save_event( 42, (object) array( 'post_status' => 'draft' ) );
foreach ( array( '_mi_capacity', '_mi_waitlist_enabled', '_mi_waitlist_capacity', '_mi_waitlist_offer_hours', '_mi_waitlist_fast', '_mi_reopened_payment_hours', '_mi_pricing_mode', '_mi_fixed_price_cents', '_mi_economic_mode', '_mi_deposit_mode', '_mi_deposit_fixed_cents', '_mi_deposit_percentage', '_mi_custom_participant_fields' ) as $key ) {
	if ( ( get_post_meta( 42, $key ) ?? null ) != ( $title_only_before[ $key ] ?? null ) ) {
		title_only_fail( "Un salvataggio di solo titolo senza nonce ha alterato {$key}." );
	}
}

if ($title_only_before !== $GLOBALS['meta'][42] || !empty($GLOBALS['transients'])) title_only_fail('Richiesta senza nonce non ignorata');
$partial_before = $GLOBALS['meta'][42];
$_POST = array(
	'mi_event_nonce' => 'synthetic',
	'mi_activity_id' => 5,
	'mi_pricing_mode' => 'CALCULATED',
	'mi_economic_mode' => 'FULL_PAYMENT',
	'mi_full_payment_deadline_at' => '2027-05-20T10:00',
	'mi_payment_methods' => array( 'CASH' ),
	'mi_ticket_code' => array( 'standard' ),
	'mi_ticket_name' => array( 'Quota' ),
	'mi_ticket_price' => array( '25' ),
);
MI_Event_Post_Type::save_event( 42, (object) array( 'post_status' => 'draft' ) );
if (empty($GLOBALS['transients']['mi_publication_error_1']) || $partial_before !== $GLOBALS['meta'][42]) title_only_fail('Mancato rifiuto della richiesta senza data o scrittura parziale');
echo "PASS completo, ignorato senza nonce, respinto senza data\n";
$GLOBALS['transients']=array();
$_POST['mi_event_starts_at']='2027-06-02T10:00';
$_POST['mi_event_location']='Parziale';
MI_Event_Post_Type::save_event(42,(object)array('post_status'=>'draft'));
if (!empty($GLOBALS['transients']) || 'Parziale' !== get_post_meta(42,'_mi_event_location')) title_only_fail('Sentinella non salvata o richiesta respinta');
$expected=$partial_before;
$expected['_mi_event_location']='Parziale';
$changed=array();
foreach(array_unique(array_merge(array_keys($expected),array_keys($GLOBALS['meta'][42]))) as $k){
 if(!array_key_exists($k,$expected)||!array_key_exists($k,$GLOBALS['meta'][42])||$expected[$k]!==$GLOBALS['meta'][42][$k])$changed[]=$k;
}
if($changed)title_only_fail('Modifiche inattese: '.implode(', ',$changed));
foreach ( array( '_mi_waitlist_capacity', '_mi_waitlist_offer_hours', '_mi_waitlist_fast', '_mi_reopened_payment_hours', '_mi_fixed_price_cents', '_mi_deposit_fixed_cents', '_mi_deposit_percentage', '_mi_deposit_mode' ) as $key ) {
	if ( ( get_post_meta( 42, $key ) ?? null ) != ( $partial_before[ $key ] ?? null ) ) {
		title_only_fail( "Un salvataggio parziale ha alterato {$key}." );
	}
}

echo "PASS integrità titolo/configurazione: parametri inattivi e domande oltre la quarta conservati.\n";

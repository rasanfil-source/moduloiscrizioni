<?php
// Coerenza dei salvataggi: domande a scelta, caparra inattiva e avviso del portale.
$root = dirname( __DIR__, 2 );
$fixture = $root . '/wordpress-plugin/tests/php-behavior.php';
$prefix = explode( '$event = array(', file_get_contents( $fixture ), 2 )[0];
$prefix = str_replace( '$format, $timestamp, $timezone = null', '$format, $timestamp = null, $timezone = null', $prefix );
$prefix = str_replace( "new DateTimeImmutable( '@' . \$timestamp )", "new DateTimeImmutable( '@' . (\$timestamp ?? time()) )", $prefix );
eval( '?>' . str_replace( '__DIR__', var_export( dirname( $fixture ), true ), $prefix ) );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'ARRAY_A', 'ARRAY_A' );
function wp_unslash( $v ) { return $v; }
function wp_verify_nonce( ...$v ) { return true; }
function wp_is_post_autosave( $id ) { return false; }
function wp_is_post_revision( $id ) { return false; }
function current_user_can( ...$v ) { return true; }
function get_current_user_id() { return 1; }
function is_user_logged_in() { return true; }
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
function delete_transient( $key ) { unset( $GLOBALS['transients'][ $key ] ); return true; }
function wp_json_encode( $v ) { return json_encode( $v ); }
function sanitize_title( $v ) { return sanitize_key( $v ); }
function get_posts( ...$v ) { return array(); }
function wp_die( $v ) { throw new RuntimeException( $v ); }
class MI_Access { static function can_access_activity( $id ) { return true; } static function can_access_event( $id ) { return true; } }
foreach ( array( 'place-links', 'event-post-type', 'admin', 'extra-services', 'attendance-report', 'payment-ledger' ) as $name ) {
	require_once $root . '/wordpress-plugin/modulo-iscrizioni/includes/class-mi-' . $name . '.php';
}

function coherence_fail( $message ) {
	fwrite( STDERR, "FAIL: {$message}\n" );
	exit( 1 );
}

$previous_questions = array(
	array( 'key' => 'custom_turno', 'label' => 'Turno', 'type' => 'select', 'options' => array( 'Mattina', 'Sera' ), 'required' => false, 'retention' => 'STANDARD' ),
);
$GLOBALS['meta'][42] = array(
	'_mi_activity_id' => 5,
	'_mi_capacity' => 30,
	'_mi_custom_participant_fields' => $previous_questions,
	'_mi_pricing_mode' => 'FIXED',
	'_mi_fixed_price_cents' => 4000,
	'_mi_economic_mode' => 'DEPOSIT_BALANCE',
	'_mi_deposit_mode' => 'FIXED',
	'_mi_deposit_fixed_cents' => 1000,
	'_mi_deposit_percentage' => 40,
	'_mi_payment_methods' => array( 'CASH' ),
	'_mi_event_starts_at' => '2027-06-02T10:00',
	'_mi_registration_closes_at' => '2027-06-01T10:00',
);
$valid_editor = array(
	'mi_event_nonce' => 'synthetic',
	'mi_activity_id' => 5,
	'mi_capacity' => 30,
	'mi_registration_closes_at' => '2027-06-01T10:00',
	'mi_event_starts_at' => '2027-06-02T10:00',
	'mi_pricing_mode' => 'FIXED',
	'mi_fixed_price' => '40',
	'mi_economic_mode' => 'DEPOSIT_BALANCE',
	'mi_deposit_mode' => 'FIXED',
	'mi_deposit_fixed' => '10',
	'mi_deposit_payment_deadline_at' => '2027-05-20T10:00',
	'mi_balance_payment_deadline_at' => '2027-05-25T10:00',
	'mi_payment_methods' => array( 'CASH' ),
	'mi_ticket_code' => array( 'standard' ),
	'mi_ticket_name' => array( 'Quota' ),
	'mi_ticket_price' => array( '40' ),
	'mi_custom_field_key' => array( 'turno' ),
	'mi_custom_field_label' => array( 'Turno' ),
	'mi_custom_field_type' => array( 'select' ),
	'mi_custom_field_options' => array( "Mattina\nSera" ),
	'mi_custom_field_retention' => array( 'STANDARD' ),
);

$label_missing = MI_Field_Schema::choice_question_error( '', 'select', "Mattina\nSera", 0 );
if ( ( $label_missing['code'] ?? '' ) !== 'mi_choice_label_missing' || ( $label_missing['field'] ?? '' ) !== 'label' ) {
	coherence_fail( 'Una domanda a scelta parziale senza testo deve usare il codice mi_choice_label_missing.' );
}
$empty_row = MI_Field_Schema::choice_question_error( '', 'select', '', 0 );
if ( ( $empty_row['code'] ?? '' ) !== '' ) {
	coherence_fail( 'Una riga completamente vuota non deve essere trattata come domanda incompleta.' );
}
$options_invalid = MI_Field_Schema::choice_question_error( 'Turno', 'select', 'Mattina', 0 );
if ( ( $options_invalid['code'] ?? '' ) !== 'mi_choice_options_invalid' ) {
	coherence_fail( 'Una domanda a scelta con una sola opzione deve usare il codice mi_choice_options_invalid.' );
}

$_POST = $valid_editor;
$_POST['mi_custom_field_options'] = array( 'Mattina' );
MI_Event_Post_Type::save_event( 42, (object) array( 'post_status' => 'draft' ) );
$saved_questions = get_post_meta( 42, '_mi_custom_participant_fields' );
if ( $saved_questions !== $previous_questions ) {
	coherence_fail( 'Una domanda a scelta con una sola opzione deve essere respinta e conservare le domande precedenti.' );
}
if ( empty( $GLOBALS['transients']['mi_publication_error_1'] ) || false === strpos( (string) $GLOBALS['transients']['mi_publication_error_1'], 'due opzioni' ) ) {
	coherence_fail( 'Il rifiuto della domanda incompleta deve registrare un errore visibile sulle opzioni.' );
}

$_POST = $valid_editor;
$_POST['mi_custom_field_label'] = array( '' );
$_POST['mi_custom_field_options'] = array( "Mattina\nSera" );
MI_Event_Post_Type::save_event( 42, (object) array( 'post_status' => 'draft' ) );
if ( get_post_meta( 42, '_mi_custom_participant_fields' ) !== $previous_questions ) {
	coherence_fail( 'Una domanda a scelta senza testo deve essere respinta e conservare domande, identificativi e opzioni precedenti.' );
}

$_POST = $valid_editor;
$_POST['mi_custom_field_options'] = array( "Mattina\nMattina" );
MI_Event_Post_Type::save_event( 42, (object) array( 'post_status' => 'draft' ) );
if ( get_post_meta( 42, '_mi_custom_participant_fields' ) !== $previous_questions ) {
	coherence_fail( 'Due opzioni uguali devono essere respinte senza cancellare la domanda salvata.' );
}

$_POST = $valid_editor;
unset( $GLOBALS['transients']['mi_publication_error_1'] );
MI_Event_Post_Type::save_event( 42, (object) array( 'post_status' => 'draft' ) );
$kept = get_post_meta( 42, '_mi_custom_participant_fields' );
if ( ! is_array( $kept ) || ( $kept[0]['options'] ?? array() ) !== array( 'Mattina', 'Sera' ) ) {
	coherence_fail( 'Una domanda a scelta valida deve restare salvata.' );
}

$_POST = $valid_editor;
$_POST['mi_economic_mode'] = 'FULL_PAYMENT';
$_POST['mi_full_payment_deadline_at'] = '2027-05-20T10:00';
unset( $_POST['mi_deposit_mode'], $_POST['mi_deposit_fixed'], $_POST['mi_deposit_percentage'], $_POST['mi_deposit_payment_deadline_at'], $_POST['mi_balance_payment_deadline_at'] );
MI_Event_Post_Type::save_event( 42, (object) array( 'post_status' => 'draft' ) );
if ( get_post_meta( 42, '_mi_economic_mode' ) !== 'FULL_PAYMENT' ) {
	coherence_fail( 'Il passaggio a pagamento intero deve essere salvato.' );
}
if ( get_post_meta( 42, '_mi_deposit_mode' ) !== 'FIXED' || (int) get_post_meta( 42, '_mi_deposit_fixed_cents' ) !== 1000 || (int) get_post_meta( 42, '_mi_deposit_percentage' ) !== 40 ) {
	coherence_fail( 'La caparra inattiva deve restare invariata dopo il passaggio a pagamento intero.' );
}

update_post_meta( 42, '_mi_economic_mode', 'DEPOSIT_BALANCE' );
update_post_meta( 42, '_mi_deposit_mode', 'FIXED' );
update_post_meta( 42, '_mi_deposit_fixed_cents', 1000 );
update_post_meta( 42, '_mi_deposit_percentage', 40 );
$_POST = $valid_editor;
$_POST['mi_deposit_mode'] = 'PERCENTAGE';
$_POST['mi_deposit_percentage'] = '40';
unset( $_POST['mi_deposit_fixed'] );
MI_Event_Post_Type::save_event( 42, (object) array( 'post_status' => 'draft' ) );
if ( get_post_meta( 42, '_mi_deposit_mode' ) !== 'PERCENTAGE' || (int) get_post_meta( 42, '_mi_deposit_percentage' ) !== 40 || (int) get_post_meta( 42, '_mi_deposit_fixed_cents' ) !== 1000 ) {
	coherence_fail( 'Il passaggio a caparra percentuale deve conservare l’importo fisso inattivo.' );
}

$_POST = $valid_editor;
$_POST['mi_custom_field_label'] = array( 'Turno aggiornato' );
MI_Event_Post_Type::save_event( 42, (object) array( 'post_status' => 'draft' ) );
if ( (int) get_post_meta( 42, '_mi_deposit_fixed_cents' ) !== 1000 || get_post_meta( 42, '_mi_deposit_mode' ) !== 'FIXED' ) {
	coherence_fail( 'Un salvataggio che reinvia la caparra attiva deve conservarne i valori.' );
}

$_POST = $valid_editor;
$_POST['mi_deposit_percentage'] = '150';
$_POST['mi_deposit_mode'] = 'PERCENTAGE';
unset( $GLOBALS['transients']['mi_publication_error_1'] );
MI_Event_Post_Type::save_event( 42, (object) array( 'post_status' => 'draft' ) );
if ( (int) get_post_meta( 42, '_mi_deposit_percentage' ) !== 40 ) {
	coherence_fail( 'Una percentuale attiva non valida deve essere respinta senza sostituire il valore precedente.' );
}

update_post_meta( 42, '_mi_pricing_mode', 'FIXED' );
update_post_meta( 42, '_mi_fixed_price_cents', 4000 );
$_POST = $valid_editor;
$_POST['mi_pricing_mode'] = 'CALCULATED';
unset( $_POST['mi_fixed_price'] );
MI_Event_Post_Type::save_event( 42, (object) array( 'post_status' => 'draft' ) );
if ( get_post_meta( 42, '_mi_pricing_mode' ) !== 'CALCULATED' || (int) get_post_meta( 42, '_mi_fixed_price_cents' ) !== 4000 ) {
	coherence_fail( 'Il passaggio a quota calcolata deve conservare la quota fissa inattiva.' );
}

update_post_meta( 42, '_mi_waitlist_capacity', 35 );
update_post_meta( 42, '_mi_waitlist_offer_hours', 36 );
update_post_meta( 42, '_mi_reopened_payment_hours', 24 );
$_POST = $valid_editor;
unset( $_POST['mi_waitlist_capacity'], $_POST['mi_waitlist_offer_hours'], $_POST['mi_reopened_payment_hours'] );
MI_Event_Post_Type::save_event( 42, (object) array( 'post_status' => 'draft' ) );
if ( (int) get_post_meta( 42, '_mi_waitlist_capacity' ) !== 35 || (int) get_post_meta( 42, '_mi_waitlist_offer_hours' ) !== 36 || (int) get_post_meta( 42, '_mi_reopened_payment_hours' ) !== 24 ) {
	coherence_fail( 'Capienza lista, durata offerta e ore di pagamento riaperto devono restare quelle già salvate se i campi non partono.' );
}

require_once $root . '/wordpress-plugin/modulo-iscrizioni/includes/class-mi-portal.php';
$_GET = array( 'mi_portal_message' => 'Evento pubblicato correttamente.' );
$notice = new ReflectionMethod( MI_Portal::class, 'notice' );
$notice->setAccessible( true );
$load = new ReflectionProperty( MI_Portal::class, 'notice_loaded' );
$load->setAccessible( true );
$flash_prop = new ReflectionProperty( MI_Portal::class, 'notice_flash' );
$flash_prop->setAccessible( true );
$reset_notice = static function () use ( $load, $flash_prop ) {
	$load->setValue( null, false );
	$flash_prop->setValue( null, null );
};
$reset_notice();
ob_start();
$notice->invoke( null );
$html = ob_get_clean();
if ( false !== strpos( $html, 'mi-portal-success' ) || false !== strpos( $html, 'Evento pubblicato correttamente.' ) ) {
	coherence_fail( 'L’avviso del portale non deve fidarsi del testo presente nella query string.' );
}

$token_a = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';
$token_b = 'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb';
set_transient( 'mi_portal_notice_1_' . $token_a, array( 'message' => 'Bozza aggiornata correttamente.', 'error' => false, 'event_id' => 0, 'outputs' => false, 'user_id' => 1, 'destination' => 'manage|0|0|||0', 'expires' => time() + 60 ), 60 );
set_transient( 'mi_portal_notice_1_' . $token_b, array( 'message' => 'Pubblicazione sospesa.', 'error' => true, 'event_id' => 7, 'outputs' => false, 'user_id' => 1, 'destination' => 'manage|7|0|||0', 'expires' => time() + 60 ), 60 );
$_GET = array( 'mi_portal_view' => 'manage', 'mi_portal_notice' => $token_a, 'mi_portal_message' => 'Evento pubblicato correttamente.' );
$reset_notice();
ob_start();
$notice->invoke( null );
$html = ob_get_clean();
if ( false === strpos( $html, 'mi-portal-success' ) || false === strpos( $html, 'Bozza aggiornata correttamente.' ) || false !== strpos( $html, 'Evento pubblicato correttamente.' ) ) {
	coherence_fail( 'L’avviso legittimo deve provenire dal messaggio memorizzato sul server.' );
}
$reset_notice();
ob_start();
$notice->invoke( null );
$html = ob_get_clean();
if ( '' !== trim( $html ) ) {
	coherence_fail( 'Il token dell’avviso deve essere consumato una sola volta.' );
}

$_GET = array( 'mi_portal_view' => 'manage', 'mi_portal_event' => 7, 'mi_portal_notice' => $token_b );
$reset_notice();
ob_start();
$notice->invoke( null );
$html = ob_get_clean();
if ( false === strpos( $html, 'Pubblicazione sospesa.' ) ) {
	coherence_fail( 'Due operazioni concorrenti dello stesso operatore non devono scambiarsi gli avvisi.' );
}

$demo_message = MI_Event_Limits::demo_publication_error( 42 );
if ( null !== $demo_message ) {
	coherence_fail( 'Senza database delle iscrizioni il conteggio dimostrativo non deve inventare un blocco.' );
}

echo "PASS coerenza editor: domande a scelta, caparra inattiva e avviso non preso dalla query.\n";

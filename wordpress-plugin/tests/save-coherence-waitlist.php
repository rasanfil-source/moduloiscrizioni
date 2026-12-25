<?php
// La coda rapida resta impostata quando la lista d’attesa è temporaneamente spenta.
define( 'MI_SAVE_COHERENCE_FIXTURE', true );
define( 'ARRAY_A', 'ARRAY_A' );
require __DIR__ . '/event-transport-save.php';
$GLOBALS['transport_writes'] = 0;

$GLOBALS['transport_meta'] = array(
	'_mi_activity_id' => 12,
	'_mi_custom_participant_fields' => array(),
	'_mi_options' => array(),
	'_mi_ticket_types' => array( array( 'code' => 'standard', 'name' => 'Iscrizione', 'price_cents' => 0, 'max_per_order' => 5, 'capacity' => 0 ) ),
	'_mi_capacity' => 30,
	'_mi_waitlist_enabled' => '1',
	'_mi_waitlist_capacity' => 35,
	'_mi_waitlist_offer_hours' => 36,
	'_mi_waitlist_fast' => '1',
	'_mi_pricing_mode' => 'ZERO',
	'_mi_economic_mode' => 'REGISTRATION_ONLY',
);
$start = ( new DateTimeImmutable( '+4 days', wp_timezone() ) )->format( 'd/m/Y H:i' );
$close = ( new DateTimeImmutable( '+1 day', wp_timezone() ) )->format( 'd/m/Y H:i' );
$_SERVER['REQUEST_METHOD'] = 'POST';
$_POST = array(
	'mi_portal_action' => 'create_event',
	'event_id' => 42,
	'event_edit_version' => absint( get_post_meta( 42, '_mi_portal_edit_version', true ) ),
	'activity_id' => 12,
	'title' => 'Coda rapida conservata',
	'starts_at' => $start,
	'closes_at' => $close,
	'capacity' => 30,
	'pricing_mode' => 'ZERO',
	'economic_mode' => 'REGISTRATION_ONLY',
	'confirmation_email_subject' => 'Conferma',
	'confirmation_email_text' => 'Testo conferma iscrizione laboratorio.',
	'mi_confirmation_mode' => 'STANDARD',
);
$_POST['location'] = 'Sede aggiornata';
try {
	MI_Portal::handle_actions();
	throw new RuntimeException( 'Salvataggio parziale non intercettato' );
} catch ( TransportSaved $done ) {
}
if ( 'Sede aggiornata' !== get_post_meta( 42, '_mi_event_location', true ) || '1' !== get_post_meta( 42, '_mi_waitlist_enabled', true ) ) {
	throw new RuntimeException( 'Modifica parziale ignorata o lista disattivata senza indicatore' );
}
$_POST['event_edit_version'] = absint( get_post_meta( 42, '_mi_portal_edit_version', true ) );
$_POST['waitlist_enabled_present'] = '1';
try {
	MI_Portal::handle_actions();
	throw new RuntimeException( 'Salvataggio non intercettato' );
} catch ( TransportSaved $done ) {
}
if ( ( $GLOBALS['transport_meta']['_mi_waitlist_enabled'] ?? '' ) !== '0' ) {
	throw new RuntimeException( 'La lista d’attesa doveva risultare disattivata.' );
}
if ( ( $GLOBALS['transport_meta']['_mi_waitlist_fast'] ?? '' ) !== '1' ) {
	throw new RuntimeException( 'La coda rapida deve restare impostata quando la lista d’attesa è spenta.' );
}
if ( (int) ( $GLOBALS['transport_meta']['_mi_waitlist_capacity'] ?? 0 ) !== 35 || (int) ( $GLOBALS['transport_meta']['_mi_waitlist_offer_hours'] ?? 0 ) !== 36 ) {
	throw new RuntimeException( 'Capienza e durata della lista devono restare quelle già salvate.' );
}

$_POST['event_edit_version'] = absint( get_post_meta( 42, '_mi_portal_edit_version', true ) );
$_POST['waitlist_enabled'] = '1';
$_POST['waitlist_capacity'] = 35;
$_POST['waitlist_offer_hours'] = 36;
$_POST['waitlist_fast'] = '1';
try {
	MI_Portal::handle_actions();
	throw new RuntimeException( 'Riattivazione non intercettata' );
} catch ( TransportSaved $done ) {
}
if ( ( $GLOBALS['transport_meta']['_mi_waitlist_enabled'] ?? '' ) !== '1' || ( $GLOBALS['transport_meta']['_mi_waitlist_fast'] ?? '' ) !== '1' ) {
	throw new RuntimeException( 'Riattivando la lista, la coda rapida conservata deve tornare disponibile.' );
}

$_POST['event_edit_version'] = absint( get_post_meta( 42, '_mi_portal_edit_version', true ) );
unset( $_POST['waitlist_fast'] );
try {
	MI_Portal::handle_actions();
	throw new RuntimeException( 'Salvataggio parziale non intercettato' );
} catch ( TransportSaved $done ) {
}
if ( ( $GLOBALS['transport_meta']['_mi_waitlist_fast'] ?? '' ) !== '1' ) {
	throw new RuntimeException( 'Senza il marcatore del modulo, l’assenza del checkbox non deve spegnere la coda rapida.' );
}

$_POST['event_edit_version'] = absint( get_post_meta( 42, '_mi_portal_edit_version', true ) );
$_POST['waitlist_fast_present'] = '1';
unset( $_POST['waitlist_fast'] );
try {
	MI_Portal::handle_actions();
	throw new RuntimeException( 'Disattivazione esplicita non intercettata' );
} catch ( TransportSaved $done ) {
}
if ( ( $GLOBALS['transport_meta']['_mi_waitlist_fast'] ?? '' ) !== '0' ) {
	throw new RuntimeException( 'Con lista attiva e controllo presente, il checkbox deselezionato spegne la coda rapida.' );
}

$seven = array();
for ( $i = 1; $i <= 7; $i++ ) {
	$seven[] = array(
		'key' => 'custom_q' . $i,
		'label' => 'Nota ' . $i,
		'type' => 5 === $i ? 'select' : 'text',
		'options' => 5 === $i ? array( 'A', 'B' ) : array(),
		'required' => in_array( $i, array( 1, 5, 7 ), true ),
		'retention' => 'STANDARD',
	);
}
$GLOBALS['transport_meta']['_mi_custom_participant_fields'] = $seven;
$_POST['event_edit_version'] = absint( get_post_meta( 42, '_mi_portal_edit_version', true ) );
$_POST['waitlist_enabled'] = '1';
$_POST['waitlist_capacity'] = 35;
$_POST['waitlist_offer_hours'] = 36;
$_POST['waitlist_fast'] = '1';
$_POST['waitlist_fast_present'] = '1';
$_POST['custom_question_label'] = array( 'Nota 1', 'Nota 2', 'Nota 3', 'Nota 4' );
$_POST['custom_question_key'] = array( 'custom_q1', 'custom_q2', 'custom_q3', 'custom_q4' );
$_POST['custom_question_type'] = array( 'text', 'text', 'text', 'text' );
$_POST['custom_question_options'] = array( '', '', '', '' );
$_POST['custom_question_required'] = array( 0 => '1' );
try {
	MI_Portal::handle_actions();
	throw new RuntimeException( 'Salvataggio wizard con domande extra non intercettato' );
} catch ( TransportSaved $done ) {
}
$kept_questions = $GLOBALS['transport_meta']['_mi_custom_participant_fields'] ?? array();
if ( count( $kept_questions ) !== 7 ) {
	throw new RuntimeException( 'Il wizard deve conservare le domande oltre la quarta.' );
}
if ( ( $kept_questions[4]['key'] ?? '' ) !== 'custom_q5' || ( $kept_questions[4]['options'] ?? array() ) !== array( 'A', 'B' ) || empty( $kept_questions[4]['required'] ) ) {
	throw new RuntimeException( 'La quinta domanda deve conservare identificativo, opzioni e obbligatorietà.' );
}

echo "PASS coda rapida: conservazione se il campo manca, spegnimento solo se il controllo è presente.\n";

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
	throw new RuntimeException( 'Disattivazione esplicita non intercettata' );
} catch ( TransportSaved $done ) {
}
if ( ( $GLOBALS['transport_meta']['_mi_waitlist_fast'] ?? '' ) !== '0' ) {
	throw new RuntimeException( 'Con lista attiva, l’assenza del checkbox resta una disattivazione esplicita della coda rapida.' );
}

echo "PASS coda rapida conservata con lista d’attesa temporaneamente spenta.\n";

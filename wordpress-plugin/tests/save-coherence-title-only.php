<?php
require __DIR__.'/save-coherence-fixture.php';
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

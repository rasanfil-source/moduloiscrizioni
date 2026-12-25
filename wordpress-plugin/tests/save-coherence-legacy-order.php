<?php
// Eventi storici incompleti e ordine delle configurazioni nelle modifiche parziali.
require __DIR__ . '/save-coherence-fixture.php';

function legacy_fail( $message ) {
	fwrite( STDERR, "FAIL: {$message}\n" );
	exit( 1 );
}

function legacy_save( array $request ) {
	$_POST = $request + array( 'mi_event_nonce' => 'synthetic', 'mi_activity_id' => 5, 'mi_event_starts_at' => '2027-06-02T10:00' );
	$GLOBALS['transients'] = array();
	MI_Event_Post_Type::save_event( 42, (object) array( 'post_status' => 'draft' ) );
	if ( ! empty( $GLOBALS['transients']['mi_publication_error_1'] ) ) {
		legacy_fail( 'Salvataggio respinto: ' . $GLOBALS['transients']['mi_publication_error_1'] );
	}
}

function legacy_questions( $count ) {
	$rows = array();
	for ( $i = 1; $i <= $count; $i++ ) {
		$rows[] = array(
			'key' => 'custom_q' . $i,
			'label' => 'Domanda ' . $i,
			'type' => 5 === $i ? 'select' : 'text',
			'options' => 5 === $i ? array( 'A', 'B' ) : array(),
			'required' => in_array( $i, array( 1, 5, $count ), true ),
			'retention' => 'STANDARD',
			'max_length' => 180,
			'help' => '',
		);
	}
	return $rows;
}

$tickets = array(
	array( 'code' => 'intero', 'name' => 'Intero', 'price_cents' => 2500, 'max_per_order' => 4, 'capacity' => 10, 'legacy' => 'intero' ),
	array( 'code' => 'ridotto', 'name' => 'Ridotto', 'price_cents' => 1200, 'max_per_order' => 3, 'capacity' => 8, 'legacy' => 'ridotto' ),
	array( 'code' => 'gruppo', 'name' => 'Gruppo', 'price_cents' => 800, 'max_per_order' => 6, 'capacity' => 20, 'legacy' => 'gruppo' ),
);
$options = array(
	array( 'code' => 'pranzo', 'name' => 'Pranzo', 'scope' => 'TICKET', 'price_cents' => 1200, 'max_quantity' => 2, 'legacy' => 'pranzo' ),
	array( 'code' => 'cena', 'name' => 'Cena', 'scope' => 'ORDER', 'price_cents' => 1800, 'max_quantity' => 1, 'legacy' => 'cena' ),
	array( 'code' => 'bus', 'name' => 'Bus', 'scope' => 'TICKET', 'price_cents' => 500, 'max_quantity' => 1, 'legacy' => 'bus' ),
);
$answers = array( 'custom_q1' => 'Mario', 'custom_q5' => 'A', 'custom_q7' => 'Nota storica' );

$historical_questions = legacy_questions( 7 );
$GLOBALS['meta'][42] = array(
	'_mi_activity_id' => 5,
	'_mi_custom_participant_fields' => $historical_questions,
	'_mi_ticket_types' => $tickets,
	'_mi_options' => $options,
	'_mi_fixed_price_cents' => 4000,
	'_mi_economic_mode' => 'FULL_PAYMENT',
	'_mi_full_payment_deadline_at' => '2027-05-20T10:00',
	'_mi_payment_methods' => array( 'CASH', 'BANK_TRANSFER' ),
	'_mi_event_starts_at' => '2027-06-02T10:00',
	'_mi_registration_closes_at' => '2027-06-01T10:00',
	'_mi_event_location' => 'Storico',
	'_mi_waitlist_enabled' => '1',
	'_mi_waitlist_capacity' => 12,
	'_mi_registration_timestamps' => '1',
);
legacy_save( array( 'mi_event_location' => 'Parziale storico' ) );
$after = $GLOBALS['meta'][42];
if ( isset( $after['_mi_capacity'] ) && '' !== (string) $after['_mi_capacity'] ) legacy_fail( 'Un evento storico senza capienza non deve ricevere il valore predefinito 30.' );
if ( isset( $after['_mi_pricing_mode'] ) && '' !== (string) $after['_mi_pricing_mode'] ) legacy_fail( 'Un evento storico senza tariffa non deve ricevere NONE.' );
if ( ( $after['_mi_payment_methods'] ?? null ) !== array( 'CASH', 'BANK_TRANSFER' ) ) legacy_fail( 'I metodi di pagamento storici sono stati cancellati.' );
if ( (string) ( $after['_mi_waitlist_enabled'] ?? '' ) !== '1' || (int) ( $after['_mi_waitlist_capacity'] ?? 0 ) !== 12 ) legacy_fail( 'La lista d’attesa storica è stata reimpostata.' );
if ( ( $after['_mi_economic_mode'] ?? '' ) !== 'FULL_PAYMENT' || (int) ( $after['_mi_fixed_price_cents'] ?? 0 ) !== 4000 ) legacy_fail( 'Le impostazioni economiche storiche sono state alterate.' );
if ( array_column( $after['_mi_custom_participant_fields'], 'key' ) !== array_column( $historical_questions, 'key' ) ) legacy_fail( 'Le domande storiche non sono state conservate nell’ordine originale.' );
if ( ( $after['_mi_custom_participant_fields'][4]['options'] ?? null ) !== array( 'A', 'B' ) || empty( $after['_mi_custom_participant_fields'][4]['required'] ) ) legacy_fail( 'La quinta domanda storica ha perso opzioni o obbligatorietà.' );
if ( array_column( $after['_mi_ticket_types'], 'price_cents' ) !== array( 2500, 1200, 800 ) ) legacy_fail( 'I prezzi storici non sono stati conservati.' );
if ( array_column( $after['_mi_options'], 'code' ) !== array( 'pranzo', 'cena', 'bus' ) ) legacy_fail( 'Le opzioni economiche storiche non sono state conservate.' );
foreach ( $answers as $key => $value ) {
	if ( ! in_array( $key, array_column( $after['_mi_custom_participant_fields'], 'key' ), true ) ) legacy_fail( 'La risposta storica ' . $key . ' non è più associabile.' );
}

$seven = legacy_questions( 7 );
$base = array(
	'_mi_activity_id' => 5,
	'_mi_capacity' => 44,
	'_mi_pricing_mode' => 'CALCULATED',
	'_mi_custom_participant_fields' => $seven,
	'_mi_ticket_types' => $tickets,
	'_mi_options' => $options,
	'_mi_event_starts_at' => '2027-06-02T10:00',
	'_mi_registration_closes_at' => '2027-06-01T10:00',
	'_mi_economic_mode' => 'PRICE_ONLY',
	'_mi_event_location' => 'Ordine',
);
$GLOBALS['meta'][42] = $base;
legacy_save( array(
	'mi_custom_field_key' => array( 'q5' ),
	'mi_custom_field_label' => array( 'Domanda 5 aggiornata' ),
	'mi_custom_field_type' => array( 'select' ),
	'mi_custom_field_options' => array( 'A | B' ),
	'mi_custom_field_required' => array( 0 => '1' ),
	'mi_custom_field_retention' => array( 'STANDARD' ),
) );
$saved = $GLOBALS['meta'][42]['_mi_custom_participant_fields'];
if ( array_column( $saved, 'key' ) !== array_column( $seven, 'key' ) ) legacy_fail( 'La modifica della quinta di sette domande ha cambiato l’ordine.' );
if ( ( $saved[4]['label'] ?? '' ) !== 'Domanda 5 aggiornata' || ( $saved[4]['options'] ?? null ) !== array( 'A', 'B' ) || empty( $saved[4]['required'] ) ) legacy_fail( 'La quinta domanda ha perso etichetta, opzioni o obbligatorietà.' );
if ( empty( $saved[0]['required'] ) || empty( $saved[6]['required'] ) ) legacy_fail( 'Le obbligatorietà delle domande non modificate sono state perse.' );
foreach ( $answers as $key => $value ) {
	if ( ! in_array( $key, array_column( $saved, 'key' ), true ) ) legacy_fail( 'Dopo la modifica parziale la risposta ' . $key . ' non è più associabile.' );
}

$twenty = legacy_questions( 20 );
$GLOBALS['meta'][42] = array_replace( $base, array( '_mi_custom_participant_fields' => $twenty ) );
legacy_save( array(
	'mi_custom_field_key' => array( 'custom_q20' ),
	'mi_custom_field_label' => array( 'Domanda 20 aggiornata' ),
	'mi_custom_field_type' => array( 'text' ),
	'mi_custom_field_required' => array( 0 => '1' ),
) );
$saved = $GLOBALS['meta'][42]['_mi_custom_participant_fields'];
if ( array_column( $saved, 'key' ) !== array_column( $twenty, 'key' ) ) legacy_fail( 'La modifica dell’ultima di venti domande ha cambiato l’ordine.' );
if ( ( $saved[19]['label'] ?? '' ) !== 'Domanda 20 aggiornata' || empty( $saved[19]['required'] ) ) legacy_fail( 'L’ultima domanda ha perso etichetta o obbligatorietà.' );

$GLOBALS['meta'][42] = $base;
legacy_save( array(
	'mi_ticket_code' => array( 'ridotto' ),
	'mi_ticket_name' => array( 'Ridotto aggiornato' ),
	'mi_ticket_price' => array( '13' ),
) );
$saved_tickets = $GLOBALS['meta'][42]['_mi_ticket_types'];
if ( array_column( $saved_tickets, 'code' ) !== array( 'intero', 'ridotto', 'gruppo' ) ) legacy_fail( 'La modifica della seconda tariffa ha cambiato l’ordine.' );
if ( ( $saved_tickets[1]['name'] ?? '' ) !== 'Ridotto aggiornato' || (int) ( $saved_tickets[1]['price_cents'] ?? 0 ) !== 1300 ) legacy_fail( 'La seconda tariffa non è stata aggiornata.' );
if ( ( $saved_tickets[0]['legacy'] ?? '' ) !== 'intero' || ( $saved_tickets[1]['legacy'] ?? '' ) !== 'ridotto' ) legacy_fail( 'Gli attributi storici delle tariffe sono stati persi.' );

$GLOBALS['meta'][42] = $base;
legacy_save( array(
	'mi_option_code' => array( 'cena' ),
	'mi_option_name' => array( 'Cena aggiornata' ),
	'mi_option_price' => array( '19' ),
) );
$saved_options = $GLOBALS['meta'][42]['_mi_options'];
if ( array_column( $saved_options, 'code' ) !== array( 'pranzo', 'cena', 'bus' ) ) legacy_fail( 'La modifica della seconda opzione economica ha cambiato l’ordine.' );
if ( ( $saved_options[1]['name'] ?? '' ) !== 'Cena aggiornata' || (int) ( $saved_options[1]['price_cents'] ?? 0 ) !== 1900 ) legacy_fail( 'La seconda opzione economica non è stata aggiornata.' );
if ( ( $saved_options[0]['legacy'] ?? '' ) !== 'pranzo' || ( $saved_options[1]['scope'] ?? '' ) !== 'ORDER' ) legacy_fail( 'Gli attributi storici delle opzioni sono stati persi.' );

$GLOBALS['meta'][42] = $base;
$reversed = array_reverse( $seven );
legacy_save( array(
	'mi_custom_fields_present' => 1,
	'mi_custom_field_key' => array_column( $reversed, 'key' ),
	'mi_custom_field_label' => array_column( $reversed, 'label' ),
	'mi_custom_field_type' => array_column( $reversed, 'type' ),
	'mi_custom_field_options' => array_map( static function ( $row ) { return implode( ' | ', $row['options'] ); }, $reversed ),
	'mi_custom_field_required' => array( 0 => '1', 2 => '1', 6 => '1' ),
) );
if ( array_column( $GLOBALS['meta'][42]['_mi_custom_participant_fields'], 'key' ) !== array_column( $reversed, 'key' ) ) legacy_fail( 'Il riordino esplicito delle domande non è stato applicato.' );

$GLOBALS['meta'][42] = $base;
legacy_save( array(
	'mi_tickets_present' => 1,
	'mi_ticket_code' => array( 'gruppo', 'ridotto', 'intero' ),
	'mi_ticket_name' => array( 'Gruppo', 'Ridotto', 'Intero' ),
) );
if ( array_column( $GLOBALS['meta'][42]['_mi_ticket_types'], 'code' ) !== array( 'gruppo', 'ridotto', 'intero' ) ) legacy_fail( 'Il riordino esplicito delle tariffe non è stato applicato.' );

$GLOBALS['meta'][42] = $base;
legacy_save( array(
	'mi_options_present' => 1,
	'mi_option_code' => array( 'bus', 'cena', 'pranzo' ),
	'mi_option_name' => array( 'Bus', 'Cena', 'Pranzo' ),
) );
if ( array_column( $GLOBALS['meta'][42]['_mi_options'], 'code' ) !== array( 'bus', 'cena', 'pranzo' ) ) legacy_fail( 'Il riordino esplicito delle opzioni non è stato applicato.' );

$GLOBALS['meta'][42] = $base;
legacy_save( array(
	'mi_custom_field_key' => array( 'custom_q8' ),
	'mi_custom_field_label' => array( 'Domanda 8' ),
	'mi_custom_field_type' => array( 'text' ),
) );
$added = array_column( $GLOBALS['meta'][42]['_mi_custom_participant_fields'], 'key' );
if ( $added !== array( 'custom_q1', 'custom_q2', 'custom_q3', 'custom_q4', 'custom_q5', 'custom_q6', 'custom_q7', 'custom_q8' ) ) legacy_fail( 'L’aggiunta di una domanda deve conservare l’ordine e accodare la nuova riga.' );

$GLOBALS['meta'][42] = $base;
legacy_save( array(
	'mi_ticket_code' => array( 'omaggio' ),
	'mi_ticket_name' => array( 'Omaggio' ),
	'mi_ticket_price' => array( '0' ),
) );
if ( array_column( $GLOBALS['meta'][42]['_mi_ticket_types'], 'code' ) !== array( 'intero', 'ridotto', 'gruppo', 'omaggio' ) ) legacy_fail( 'L’aggiunta di una tariffa deve conservare l’ordine e accodare la nuova riga.' );

$GLOBALS['meta'][42] = $base;
legacy_save( array(
	'mi_option_code' => array( 'guida' ),
	'mi_option_name' => array( 'Guida' ),
	'mi_option_price' => array( '7' ),
) );
if ( array_column( $GLOBALS['meta'][42]['_mi_options'], 'code' ) !== array( 'pranzo', 'cena', 'bus', 'guida' ) ) legacy_fail( 'L’aggiunta di un’opzione deve conservare l’ordine e accodare la nuova riga.' );

$GLOBALS['meta'][42] = $base;
legacy_save( array(
	'mi_custom_fields_present' => 1,
	'mi_custom_field_key' => array( 'custom_q1', 'custom_q2', 'custom_q3', 'custom_q4', 'custom_q6', 'custom_q7' ),
	'mi_custom_field_label' => array( 'Domanda 1', 'Domanda 2', 'Domanda 3', 'Domanda 4', 'Domanda 6', 'Domanda 7' ),
	'mi_custom_field_type' => array( 'text', 'text', 'text', 'text', 'text', 'text' ),
	'mi_custom_field_required' => array( 0 => '1', 5 => '1' ),
) );
if ( array_column( $GLOBALS['meta'][42]['_mi_custom_participant_fields'], 'key' ) !== array( 'custom_q1', 'custom_q2', 'custom_q3', 'custom_q4', 'custom_q6', 'custom_q7' ) ) legacy_fail( 'La cancellazione esplicita della quinta domanda non è stata applicata.' );

$GLOBALS['meta'][42] = $base;
legacy_save( array(
	'mi_tickets_present' => 1,
	'mi_ticket_code' => array( 'intero', 'gruppo' ),
	'mi_ticket_name' => array( 'Intero', 'Gruppo' ),
) );
if ( array_column( $GLOBALS['meta'][42]['_mi_ticket_types'], 'code' ) !== array( 'intero', 'gruppo' ) ) legacy_fail( 'La cancellazione esplicita della seconda tariffa non è stata applicata.' );

$GLOBALS['meta'][42] = $base;
legacy_save( array(
	'mi_options_present' => 1,
	'mi_option_code' => array( 'pranzo', 'bus' ),
	'mi_option_name' => array( 'Pranzo', 'Bus' ),
) );
if ( array_column( $GLOBALS['meta'][42]['_mi_options'], 'code' ) !== array( 'pranzo', 'bus' ) ) legacy_fail( 'La cancellazione esplicita della seconda opzione non è stata applicata.' );

$GLOBALS['meta'][42] = array();
legacy_save( array( 'mi_event_location' => 'Nuovo' ) );
$created = $GLOBALS['meta'][42];
if ( (int) ( $created['_mi_capacity'] ?? 0 ) !== 30 || ( $created['_mi_pricing_mode'] ?? '' ) !== 'NONE' ) legacy_fail( 'Un evento nuovo deve ancora ricevere capienza e tariffa predefinite.' );

echo "PASS eventi storici incompleti e ordine delle configurazioni parziali.\n";

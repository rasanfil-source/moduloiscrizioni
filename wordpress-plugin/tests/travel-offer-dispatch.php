<?php
require __DIR__ . '/travel-notification-links.php';
$wpdb = new class {
	public $prefix = 'wp_', $last_error = '', $rows = array();
	function prepare( $query, ...$args ) { return $query; }
	function get_results( $query, $format ) { return $this->rows; }
};
$base = array( 'event_id' => 42, 'registration_id' => 9, 'booking_status' => 'CONFIRMED', 'person_status' => 'ACTIVE' );
$driver = array( 'participant_id' => 7, 'mode' => 'DRIVER', 'seats' => 2, 'departure_at' => gmdate( 'Y-m-d H:i:s', time() + 172800 ), 'origin' => 'Roma' ) + $base;
$offer = array( 'participant_id' => 8, 'mode' => 'NEED', 'state' => 'OFFERED', 'driver_id' => 7, 'offer_revision' => 3, 'offer_expires_at' => gmdate( 'Y-m-d H:i:s', time() + 3600 ) ) + $base;
$block = $offer + array( 'text' => 'Proposta Giulia', 'html' => '<p>Proposta Giulia</p>', 'url' => 'https://example.invalid/giulia' );
$original = array( 'html' => $block['html'] . '<p>Altra persona</p>', 'testo' => "Proposta Giulia\nAltra persona", 'azioni' => array( array( 'url' => $block['url'] ) ), 'travel_offers' => array( $block ) );
foreach ( array( array(), array( 'driver_id' => 12 ), array( 'offer_revision' => 4 ), array( 'state' => 'DECLINED' ), array( 'offer_expires_at' => '2000-01-01 00:00:00' ) ) as $change ) {
	$wpdb->rows = array( $driver, array_merge( $offer, $change ) );
	$snapshot = $original;
	expect( MI_Travel::refresh_offer_blocks( $snapshot, 42 ), 'Perso il secondo blocco' );
	expect( str_contains( $snapshot['html'], 'Giulia' ) === ! $change && str_contains( $snapshot['testo'], 'Altra persona' ), 'Controllo proposta errato' );
}
$assignment = array_merge( $offer, array( 'state' => 'ASSIGNED', 'offer_expires_at' => null ) );
$confirmation = array( 'html' => '<p>Passaggio confermato</p>', 'testo' => 'Passaggio confermato', 'azioni' => array( array( 'url' => $block['url'] ) ) );
$confirmation['travel_assignments'] = array( array_merge( $assignment, array( 'html' => $confirmation['html'], 'text' => $confirmation['testo'], 'url' => $block['url'] ) ) );
foreach ( array( array(), array( 'driver_id' => 12 ), array( 'state' => 'WAITING' ), array( 'offer_revision' => 4 ) ) as $change ) {
	$wpdb->rows = array( $driver, array_merge( $assignment, $change ) );
	$snapshot = $confirmation;
	expect( MI_Travel::refresh_offer_blocks( $snapshot, 42 ) === ! $change, 'Conferma obsoleta dopo ritiro, nuova proposta o cambio auto' );
	$other = array( 'testo' => 'Aggiornamento attuale', 'html' => '<p>Aggiornamento attuale</p>', 'azioni' => $confirmation['azioni'] );
	$snapshot = array( 'travel_notices' => array( $confirmation, $other ) );
	expect( MI_Travel::refresh_offer_blocks( $snapshot, 42 ) && count( $snapshot['azioni'] ) === 1 && str_contains( $snapshot['testo'], 'Aggiornamento attuale' ), 'Collegamento condiviso rimosso dal blocco valido' );
	expect( str_contains( $snapshot['html'], 'confermato' ) === ! $change, 'Conferma familiare superata' );
}
$driver['seats'] = 0;
expect( (new ReflectionMethod('MI_Travel','can_offer_cancellation_seat'))->invoke(null,$driver), 'Primo posto della famiglia escluso' );
echo "PASS: proposta valida, cambio conducente, revisione, ritiro, scadenza, blocco familiare e primo posto.\n";

$notices = array();
foreach ( array( 'Ada', 'Bruno' ) as $person ) {
	$notices[] = array( 'html' => '<p>Buongiorno,</p><p>Per ' . $person . ' è disponibile un passaggio per Roma.</p><p>Partenza da Roma.</p>', 'testo' => "Buongiorno,\n\nPer $person è disponibile un passaggio per Roma.\n\nPartenza da Roma." );
}
$snapshot = array( 'travel_notices' => $notices );
expect( MI_Travel::refresh_offer_blocks( $snapshot, 42 ), 'Proposte familiari mancanti' );
foreach ( array( 'html', 'testo' ) as $key ) {
	expect( substr_count( $snapshot[$key], 'Partenza da Roma.' ) === 1 && substr_count( $snapshot[$key], 'Buongiorno,' ) === 1 && str_contains( $snapshot[$key], 'Per tutte le proposte' ) && str_contains( $snapshot[$key], 'Ada' ) && str_contains( $snapshot[$key], 'Bruno' ), 'Riepilogo familiare incompleto' );
}

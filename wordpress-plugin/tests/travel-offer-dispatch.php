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
$driver['seats'] = 0;
expect( (new ReflectionMethod('MI_Travel','can_offer_cancellation_seat'))->invoke(null,$driver), 'Primo posto della famiglia escluso' );
echo "PASS: proposta valida, cambio conducente, revisione, ritiro, scadenza, blocco familiare e primo posto.\n";

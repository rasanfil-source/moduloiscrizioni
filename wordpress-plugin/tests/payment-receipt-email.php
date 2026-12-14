<?php
ob_start();
require __DIR__ . '/email-newlines.php';
ob_end_clean();
require __DIR__ . '/../modulo-iscrizioni/includes/class-mi-payment-receipt-email.php';

define( 'ARRAY_A', 'ARRAY_A' );
function current_time( $type, $gmt = false ) { return '2027-05-10 09:00:00'; }
class MI_Portal {
	public static function balance_url( $id, $code, $email ) { return 'https://example.invalid/saldo'; }
}

$wpdb = new class {
	public $prefix = 'wp_';
	public $last_error = '';
	public $total = 6000;
	public $payload;
	public function prepare( $sql, ...$args ) { return array( $sql, $args ); }
	public function get_results( $query, $format ) {
		if ( str_contains( $query[0], 'mi_participants' ) ) {
			return array( array( 'id' => 11, 'ticket_type_code' => 'base', 'first_name' => 'Anna', 'last_name' => 'Rossi', 'status' => 'ACTIVE', 'options_json' => '[]', 'deposit_due_cents' => 6000 ) );
		}
		return array( array( 'ticket_type_code' => 'base', 'unit_price_cents' => $this->total ) );
	}
	public function query( $query ) {
		$this->payload = json_decode( $query[1][3], true, 512, JSON_THROW_ON_ERROR );
		return 1;
	}
};

$registration = array(
	'id' => 7, 'event_id' => 42, 'order_code' => 'DEMO', 'buyer_email' => 'anna@example.invalid',
	'buyer_first_name' => 'Anna', 'buyer_last_name' => 'Rossi', 'status' => 'CONFIRMED',
	'economic_mode' => 'DEPOSIT_BALANCE', 'total_cents' => 6000, 'initial_due_cents' => 6000,
);
$deposit = array(
	'amount_cents' => 6000, 'transaction_kind' => 'PAYMENT', 'movement_kind' => 'INCASSO',
	'payment_source' => 'BANK_TRANSFER', 'effective_at' => '2027-05-10 09:00:00',
);
$render_receipt = static function ( $definition, $total, $movement, $payments, $mode = 'DEPOSIT_BALANCE' ) use ( $wpdb, $registration ) {
	$GLOBALS['email_meta'][42] = array( '_mi_email_style' => array( 'banner_url' => 'https://example.invalid/copertina-evento.jpg' ), '_mi_balance_definition' => $definition );
	$wpdb->total = $total;
	MI_Payment_Receipt_Email::enqueue( array_replace( $registration, array( 'total_cents' => $total, 'economic_mode' => $mode ) ), $movement, 9, $payments );
	expect( 'PAYMENT_RECEIPT' === $wpdb->payload['template_type'], 'Ricevuta operativa non accodata' );
	$snapshot = $wpdb->payload['email_preview'];
	$html = MI_Modello_Email::componi_html( $snapshot );
	expect( str_contains( $html, 'https://example.invalid/copertina-evento.jpg' ), 'Banner evento mancante' );
	return array( $html, MI_Modello_Email::componi_testo( $snapshot ) );
};

foreach ( array( array( 'PENDING', 6000 ), array( 'PENDING', 14000 ), array( '', 6000 ) ) as list( $definition, $total ) ) {
	foreach ( $render_receipt( $definition, $total, $deposit, array( $deposit ) ) as $body ) {
		expect( str_contains( $body, 'Abbiamo ricevuto la caparra. Il saldo sarà calcolato in base ai servizi scelti da ciascuno.' ), 'Dicitura dopo l’incasso della caparra' );
		expect( ! str_contains( $body, 'interamente versata' ) && ! str_contains( $body, '80,00 €' ) && ! str_contains( $body, 'La scadenza per il prossimo versamento' ), 'Saldo provvisorio comunicato come definitivo' );
	}
}
foreach ( $render_receipt( 'DEFINED', 6000, $deposit, array( $deposit ) ) as $body ) {
	expect( str_contains( $body, 'La quota risulta interamente versata.' ) && ! str_contains( $body, 'Il saldo sarà calcolato in base ai servizi scelti da ciascuno.' ), 'Zero definitivo dopo la caparra' );
}
foreach ( $render_receipt( 'DEFINED', 14000, $deposit, array( $deposit ) ) as $body ) {
	expect( str_contains( $body, 'Restano da versare 80,00 €.' ), 'Saldo definito ancora da versare' );
}
$saldo = array_replace( $deposit, array( 'amount_cents' => 8000 ) );
foreach ( $render_receipt( 'DEFINED', 14000, $saldo, array( $deposit, $saldo ) ) as $body ) {
	expect( str_contains( $body, 'La quota risulta interamente versata.' ) && ! str_contains( $body, 'Il saldo sarà calcolato in base ai servizi scelti da ciascuno.' ), 'Residuo azzerato versando il saldo' );
}
foreach ( $render_receipt( '', 6000, $deposit, array( $deposit ), 'FULL_PAYMENT' ) as $body ) {
	expect( str_contains( $body, 'La quota risulta interamente versata.' ), 'Quota unica interamente versata' );
}
foreach ( array( true, false ) as $confirmed ) {
	foreach ( $render_receipt( 'DEFINED', 14000, $deposit + array( 'participation_confirmed' => $confirmed ), array( $deposit ) ) as $body ) {
		expect( str_contains( $body, 'La partecipazione è confermata.' ) === $confirmed, 'Conferma solo al cambio di stato' );
	}
}
echo "Ricevute verificate in HTML e testo semplice per caparra incassata, saldo esigibile e residuo definitivo zero.\n";

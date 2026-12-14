<?php
require __DIR__ . '/payment-receipt-email.php';
$registration['status'] = 'PENDING_PAYMENT';
$registration['payment_deadline_at'] = '2027-05-15 12:00:00';
$registration['total_cents'] = 14000;
$wpdb->total = 14000;
$partial = array_replace( $deposit, array( 'amount_cents' => 2000 ) );
foreach ( array( 'PENDING', 'DEFINED', '' ) as $definition ) {
    $GLOBALS['email_meta'][42] = array( '_mi_balance_definition' => $definition );
    MI_Payment_Receipt_Email::enqueue( $registration, $partial, 10, array( $partial ) );
    $message = $wpdb->payload['email_preview'];
    foreach ( array( MI_Modello_Email::componi_html( $message ), MI_Modello_Email::componi_testo( $message ) ) as $body ) {
        expect( str_contains( $body, '20,00 €' ) && str_contains( $body, 'Per completare la caparra restano da versare 40,00 €.' ), 'Movimento e prossima rata distinti' );
        expect( str_contains( $body, 'La scadenza per completare la caparra è il 15 maggio 2027' ) && ! str_contains( $body, '120,00 €' ), 'Scadenza della sola caparra' );
        expect( str_contains( $body, 'saldo successivo è di 80,00 €' ) === ( 'DEFINED' === $definition ), 'Saldo definitivo separato' );
        expect( str_contains( $body, 'Il saldo sarà calcolato in base ai servizi scelti da ciascuno.' ) === ( 'PENDING' === $definition ), 'Definizione esplicita del saldo' );
    }
}
echo "PASS caparra parziale, tre stati del saldo, HTML e testo.\n";

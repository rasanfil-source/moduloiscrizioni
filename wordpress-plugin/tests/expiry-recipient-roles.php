<?php
ob_start(); require __DIR__ . '/email-newlines.php'; ob_end_clean();
$wpdb = new class {
    public $prefix = 'wp_';
    public $rows = array();
    function insert( $table, $row ) { $this->rows[] = $row; return 1; }
};
$method = new ReflectionMethod( MI_Registration_Service::class, 'queue_expiry_notices' );
$office = MI_Spedizione_Email::destinatario_evento( 42 );
$GLOBALS['email_meta'][42]['_mi_email_style'] = array( 'banner_url' => 'https://example.invalid/copertina-evento.jpg' );
$row = array( 'event_id'=>42, 'id'=>7, 'order_code'=>'PROVA' );
foreach ( array( strtoupper( $office )=>1, 'anna@example.invalid'=>2, ''=>1 ) as $buyer=>$expected ) {
    $wpdb->rows = array();
    $method->invoke( null, $row + array( 'buyer_email'=>$buyer ), array( array( 'name'=>'Anna Prova', 'paid'=>0 ) ), '2027-05-01' );
    expect( count( $wpdb->rows ) === $expected, 'Una copia per casella valida' );
    expect( $wpdb->rows[0]['template_type'] === ( '' === $buyer ? 'PAYMENT_EXPIRY_OFFICE' : 'PAYMENT_EXPIRY_BUYER' ), 'Priorità del ruolo' );
    if ( 2 === $expected ) expect( $wpdb->rows[1]['recipient'] === $office, 'Avviso organizzativo' );
}
$wpdb->rows = array();
$method->invoke( null, $row + array( 'buyer_email'=>'anna@example.invalid' ), array( array( 'name'=>'Anna', 'paid'=>1250 ), array( 'name'=>'Luca','paid'=>0 ) ), '2027-05-01' );
$mail = json_decode( $wpdb->rows[0]['payload_json'], true )['email_preview'];
$html = MI_Modello_Email::componi_html( $mail );
expect( str_contains( $html, 'src="https://example.invalid/copertina-evento.jpg"' ), 'Il banner configurato deve essere presente nell’HTML inviato' );
foreach ( array( $html, MI_Modello_Email::componi_testo( $mail ) ) as $body ) {
    foreach ( array( 'Anna, Luca', '12,50 €', 'può rispondere' ) as $expected ) expect( str_contains( $body, $expected ), $expected );
    expect( ! str_contains( $body, 'Prenotazione PROVA' ) && ! str_contains( $body, 'versamento da verificare' ), 'Testo interno nella copia per il referente' );
}
$office_mail = json_decode( $wpdb->rows[1]['payload_json'], true )['email_preview'];
expect( str_contains( $office_mail['testo'], 'Prenotazione PROVA' ) && str_contains( $office_mail['testo'], 'versamento da verificare' ), 'Dettagli operativi mancanti' );
echo "PASS deduplicazione, caselle distinte e recapito mancante.\n";

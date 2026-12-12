<?php
ob_start(); require __DIR__ . '/email-newlines.php'; ob_end_clean();
$wpdb = new class {
    public $prefix = 'wp_';
    public $rows = array();
    function insert( $table, $row ) { $this->rows[] = $row; return 1; }
};
$method = new ReflectionMethod( MI_Registration_Service::class, 'queue_expiry_notices' );
$office = MI_Spedizione_Email::destinatario_evento( 42 );
$row = array( 'event_id'=>42, 'id'=>7, 'order_code'=>'PROVA' );
foreach ( array( strtoupper( $office )=>1, 'anna@example.invalid'=>2, ''=>1 ) as $buyer=>$expected ) {
    $wpdb->rows = array();
    $method->invoke( null, $row + array( 'buyer_email'=>$buyer ), array( array( 'name'=>'Anna Prova', 'paid'=>0 ) ), '2027-05-01' );
    expect( count( $wpdb->rows ) === $expected, 'Una copia per casella valida' );
    expect( $wpdb->rows[0]['template_type'] === ( '' === $buyer ? 'PAYMENT_EXPIRY_OFFICE' : 'PAYMENT_EXPIRY_BUYER' ), 'Priorità del ruolo' );
    if ( 2 === $expected ) expect( $wpdb->rows[1]['recipient'] === $office, 'Avviso organizzativo' );
}
echo "PASS deduplicazione, caselle distinte e recapito mancante.\n";

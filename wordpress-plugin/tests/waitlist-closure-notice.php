<?php
ob_start(); require __DIR__ . '/email-newlines.php'; ob_end_clean();
class MI_Spedizione_Email_Closure_Test_DB {
    public $prefix = 'wp_';
    public $rows = array();
    public $fail = false;
    function insert( $table, $notice ) { if ( $this->fail ) return false; $this->rows[] = $notice; return 1; }
}
$wpdb = new MI_Spedizione_Email_Closure_Test_DB();
$GLOBALS['email_meta'][42]['_mi_email_style'] = ['banner_url'=>'https://example.invalid/lista.jpg','secondary_color'=>'#aaccee'];
$method = new ReflectionMethod( MI_Registration_Service::class, 'queue_waitlist_expiry' );
$row = array( 'event_id'=>42, 'id'=>7, 'order_code'=>'PROVA', 'buyer_email'=>'anna@example.invalid' );
foreach ( array( 1=>'Il posto è stato liberato.', 2=>'I posti sono stati liberati.' ) as $places=>$expected ) {
    $method->invoke( null, $row, $places, '2027-01-01 09:00:00' );
    $notice = end( $wpdb->rows );
    $mail = json_decode( $notice['payload_json'], true )['email_preview'];
    expect( $row['buyer_email'] === $notice['recipient'] && str_contains( $mail['oggetto'], 'Offerta di posto scaduta' ), 'Esito e referente' );
    expect(str_contains(MI_Modello_Email::componi_html($mail),'https://example.invalid/lista.jpg'),'Banner scadenza');
    foreach ( array( MI_Modello_Email::componi_html( $mail ), MI_Modello_Email::componi_testo( $mail ) ) as $body ) {
        expect( str_contains( $body, 'PROVA' ) && str_contains( $body, $expected ) && ! str_contains( $body, 'mi_waitlist_token' ), 'Messaggio conclusivo' );
    }
}
$method->invoke( null, array_replace( $row, array( 'buyer_email'=>'' ) ), 1, '2027-01-01 10:00:00' );
expect( count( $wpdb->rows ) === 2, 'Indirizzo vuoto' );
foreach (['EXPIRE','DECLINE'] as $decision) {
    $method->invoke(null,$row+['waitlist_partial_type'=>'base'],1,'2027-01-01 09:00:00',$decision);
    $notice=end($wpdb->rows);
    $mail=json_decode($notice['payload_json'],true)['email_preview'];
    expect(str_contains($mail['testo'],'Entrambe le persone') && str_contains(MI_Modello_Email::componi_html($mail),'lista.jpg'),'Esito coppia e banner');
    expect(str_contains($mail['oggetto'],'Rinuncia')===($decision==='DECLINE'),'Esito rinuncia');
}
$offer=MI_Modello_Email::crea_istantanea_offerta_lista_attesa(42,[],'https://example.invalid/offerta','domani');
expect(str_contains(MI_Modello_Email::componi_html($offer),'background-color:#aaccee'),'Colore evento nella proposta');
$wpdb->fail = true;
try { $method->invoke( null, $row, 1, '2027-01-01 11:00:00' ); }
catch ( RuntimeException $e ) { echo "PASS esiti, recapito e propagazione errore transazionale.\n"; return; }
throw new RuntimeException( 'Inserimento fallito senza errore' );

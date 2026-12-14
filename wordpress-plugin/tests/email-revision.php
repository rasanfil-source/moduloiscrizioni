<?php
// Modelli reali, nessuna consegna esterna.
ob_start();
require __DIR__ . '/email-newlines.php';
ob_end_clean();

$mixed = array( 'MON-2764' => array( 'deposit' => 1300 ), 'MON-2763' => array( 'balance' => 5000 ) );
expect( MI_Payment_Reference::combine( $mixed ) === 'MON-2763 MON-2764 - Caparra e saldo', 'Riferimenti misti non ordinati' );
expect( MI_Payment_Reference::combine( array() ) === '', 'Causale senza dovuto' );
$many = array_fill_keys( array_map( fn( $i ) => 'MON-' . $i, range( 1000, 1019 ) ), array( 'deposit' => 1500 ) );
$split = MI_Payment_Reference::combine( $many );
expect( substr_count( $split, '15,00 €: MON-' ) === 20 && str_contains( $split, 'MON-1019 - Caparra' ), 'Più bonifici con codici troncati' );

$event = array( 'id' => 42, 'title' => 'Festa &amp; amici', 'event_starts_at' => '2027-05-01T10:00' );
$money = array( 'mode' => 'DEPOSIT_BALANCE', 'total_cents' => 9000, 'initial_due_cents' => 3000, 'balance_cents' => 6000, 'payment_methods' => array( 'BANK_TRANSFER' ) );
$values = MI_Modello_Email::valori_ordine( $event, 'MON-1234', 'Da pagare', 1, 'Anna Rossi', $money );
expect( $values['{{pagamento.causale}}'] === 'MON-1234 - Caparra', 'Saldo futuro incluso nella caparra' );
$GLOBALS['email_meta'][42] = array( '_mi_email_template' => array(
	'confirmation_mode' => 'standard', 'subject' => 'Bozza', 'preheader' => 'Quota da pagare', 'footer' => 'Saluto personale',
	'html' => '<p>Testo personale</p><p><a title="carta" href="{{pagamento.link_carta}}">Altro gestore</a></p>',
	'text' => "Testo personale\nAltro gestore: {{pagamento.link_carta}}",
) );
$standard = MI_Modello_Email::crea_conferma_iscrizione( 42, $values );
expect( str_starts_with( $standard['oggetto'], 'Caparra da versare' ), 'Oggetto non coerente con posto in attesa' );
$trial = ( new ReflectionMethod( MI_Spedizione_Email::class, 'prepara_istantanea_prova' ) )->invoke( null, $standard, '', true );
foreach ( array( MI_Modello_Email::componi_html( $trial ), MI_Modello_Email::componi_testo( $trial ) ) as $body ) {
	expect( str_contains( $body, 'Campione anonimizzato' ) && strpos( $body, 'Campione anonimizzato' ) < strpos( $body, 'Buongiorno' ), 'Avviso di prova sotto la conferma' );
}
expect( str_contains( MI_Modello_Email::componi_testo( $trial ), 'Festa & amici' ), 'Entità nel testo semplice' );
$GLOBALS['email_meta'][42]['_mi_email_template']['confirmation_mode'] = 'custom';
$custom = MI_Modello_Email::crea_conferma_iscrizione( 42, $values );
expect( str_contains( $custom['html'], 'Testo personale' ) && ! str_contains( $custom['html'] . $custom['testo'], 'Altro gestore' ), 'Link carta disattivata' );
$free = MI_Modello_Email::valori_ordine( $event, 'MON-1234', 'Confermata', 1, 'Anna Rossi', array() );
expect( ! str_contains( MI_Modello_Email::crea_conferma_iscrizione( 42, $free )['preheader'], 'Quota' ), 'Preheader economico su evento gratuito' );
$mail = MI_Modello_Email::crea_istantanea_operativa( 42, $free, 'PRE_DEPARTURE_REMINDER', "Buongiorno,\nRitrovo per {{evento.titolo}}.", 'https://example.invalid/saldo' );
expect( substr_count( $mail['testo'], 'Buongiorno' ) === 1 && ! str_contains( $mail['testo'], '{{' ) && ! $mail['status_url'], 'Saluto, segnaposto o saldo impropri' );
foreach ( array( 'DEPOSIT_REMINDER', 'BALANCE_REMINDER' ) as $type ) {
	$demo = MI_Modello_Email::esempio_operativo( array( 'economic_mode' => 'DEPOSIT_BALANCE' ) + $event, $type );
	expect( ! str_contains( $demo['{{pagamento.scadenza}}'], 'Caparra:' ) && ( 'DEPOSIT_REMINDER' === $type ) === $demo['_deposit_remaining'], 'Scadenza della rata dimostrativa' );
}
$full = MI_Modello_Email::valori_ordine( $event, 'ASS-1234', 'Da pagare', 1, 'Anna Rossi', array( 'mode'=>'FULL_PAYMENT', 'total_cents'=>10000, 'initial_due_cents'=>10000, 'balance_cents'=>6500, 'payment_methods'=>array('BANK_TRANSFER') ) );
foreach ( array( 'DEPOSIT_REMINDER', 'BALANCE_REMINDER' ) as $type ) {
	foreach ( array( '', MI_Modello_Email::default_communication_message( $type ), MI_Modello_Email::default_communication_message( $type ) . ' Nota aggiuntiva.' ) as $message ) {
		$reminder = MI_Modello_Email::aggiorna_promemoria_pagamento( array(), $type, $message, $full );
		foreach ( array( 'html', 'testo' ) as $format ) {
			$body = $reminder[$format];
			expect( str_contains( $body, '65,00' ) && ! preg_match( '/caparra|il saldo di|100,00/iu', $body ), 'Quota unica parzialmente pagata: fase o importo errato' );
			if ( str_contains( $message, 'Nota aggiuntiva.' ) ) expect( str_contains( $body, 'Nota aggiuntiva.' ), 'Nota personale persa' );
			expect( str_contains( $body, 'per l’iscrizione' ), 'Maiuscola dopo il saluto' );
		}
	}
}
foreach ( array( "Buongiorno Ada,\n\nLa quota" => "Buongiorno Ada,\n\nla quota", '<p>Buongiorno,</p><p><strong>È disponibile' => '<p>Buongiorno,</p><p><strong>è disponibile', "Buongiorno,\nAnna Rossi" => "Buongiorno,\nAnna Rossi", "Buongiorno,\nIBAN" => "Buongiorno,\nIBAN", "Buongiorno.\nLa quota" => "Buongiorno.\nLa quota" ) as $input => $output ) {
	expect( MI_Email_Copy::dopo_saluto( $input ) === $output, 'Saluto: ' . $input );
}
echo "PASS revisione email, riferimenti, modelli e prova.\n";

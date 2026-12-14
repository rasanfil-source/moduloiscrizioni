<?php
// Modelli reali e adattatori WordPress sintetici. Nessun trasporto email.
ob_start(); require __DIR__ . '/email-newlines.php'; ob_end_clean();
$GLOBALS['email_meta'][42] = array( '_mi_activity_id' => 9 );
$GLOBALS['email_meta'][9] = array( '_mi_email_style' => array(
	'banner_url' => 'https://example.invalid/gruppo.jpg',
	'identity_name' => 'Gruppo di prova',
	'contact_email' => 'gruppo@example.invalid',
	'sender_email' => 'mittente@example.invalid',
) );
$values = array( '{{evento.titolo}}' => 'Gita dimostrativa', '{{sottoscrittore.nome_completo}}' => 'Elena Rossi' );
$participant = MI_Modello_Email::crea_istantanea_annullamento_partecipazione_iscritto( 42, 'Elena Rossi' );
$internal = MI_Modello_Email::crea_istantanea_annullamento_partecipazione_segreteria( 42, 'Elena Rossi', 'DEMO' );
$with_ride = MI_Modello_Email::crea_istantanea_annullamento_partecipazione_segreteria( 42, 'Elena Rossi', 'DEMO', '', 'Antonio Colitti' );
foreach ( ['html', 'testo'] as $format ) {
	expect( str_contains( strip_tags( $with_ride[$format] ), 'Si è liberato un posto nell’auto di Antonio Colitti.' ), 'Conducente assente nella conferma alla segreteria' );
	expect( ! str_contains( $internal[$format], 'Si è liberato un posto' ), 'Posto segnalato senza passaggio assegnato' );
}
expect( str_contains( MI_Modello_Email::componi_html( $participant ), 'gruppo.jpg' ), 'Banner ereditato assente nella comunicazione personale' );
expect( ! str_contains( MI_Modello_Email::componi_html( $internal ), 'gruppo.jpg' ), 'Banner presente nella comunicazione interna' );
expect( $participant['identita_email']['indirizzo_mittente'] === 'mittente@example.invalid', 'Mittente del gruppo perso' );
$offer = MI_Modello_Email::crea_istantanea_offerta_lista_attesa( 42, $values, 'https://example.invalid/proposta', '4 dicembre alle 18:00' );
foreach ( array( MI_Modello_Email::componi_html( $offer ), MI_Modello_Email::componi_testo( $offer ) ) as $body ) {
	expect( substr_count( $body, 'https://example.invalid/proposta' ) === 1, 'Azione duplicata nell’offerta' );
	expect( strpos( $body, '4 dicembre' ) < strpos( $body, 'Rispondere alla proposta' ), 'Scadenza dopo l’azione' );
}
$proof = (new ReflectionMethod( 'MI_Spedizione_Email', 'prepara_istantanea_prova' ))->invoke( null, $offer, '', true );
expect( str_contains( MI_Modello_Email::componi_html( $proof ), 'gruppo.jpg' ), 'Banner perso nella prova' );
$custom = $participant;
$custom['identita']['firma'] = 'I responsabili del gruppo';
$custom['footer'] = 'I responsabili del gruppo';
foreach ( array( MI_Modello_Email::componi_html( $custom ), MI_Modello_Email::componi_testo( $custom ) ) as $body ) {
	expect( substr_count( strip_tags( $body ), 'I responsabili del gruppo' ) === 1, 'Firma personalizzata ripetuta' );
}
echo "PASS: banner secondo destinatario, mittenti, prova, scadenza, azione singola e firma personalizzata.\n";

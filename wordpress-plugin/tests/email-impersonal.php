<?php
ob_start(); require __DIR__ . '/email-newlines.php'; ob_end_clean();
function add_query_arg( $key, $value, $url ) { return $url . '?' . http_build_query( array( $key => $value ) ); }
$GLOBALS['email_meta'][42] = array( '_mi_pricing_mode' => 'NONE' );
$values = MI_Modello_Email::valori_ordine( array( 'title' => 'Evento', 'economic_mode' => 'REGISTRATION_ONLY' ), 'TEST', 'Confermata', 1, 'Ada Esempio', array() );
$samples = array(
    'conferma' => MI_Modello_Email::crea_istantanea( 42, $values ),
    'attesa' => MI_Modello_Email::crea_istantanea_lista_attesa( 42, $values ),
    'offerta' => MI_Modello_Email::crea_istantanea_offerta_lista_attesa( 42, $values, 'https://example.invalid/offerta', '15/11/2026 18:00' ),
);
$samples['offerta-parziale'] = MI_Modello_Email::crea_offerta_un_posto_per_due( 42, $values, 'https://example.invalid/offerta', '15/11/2026 18:00' );
foreach ( array( 1 => 'Si è liberato il posto richiesto', 2 => 'Si sono liberati i posti richiesti' ) as $quantity => $expected ) {
    $offer_values = array_replace( $values, array( '{{ordine.partecipanti}}' => (string) $quantity ) );
    $offer = MI_Modello_Email::crea_istantanea_offerta_lista_attesa( 42, $offer_values, 'https://example.invalid/offerta', 'domani' );
    foreach ( array( 'html', 'testo' ) as $format ) expect( str_contains( $offer[$format], $expected ), 'Numero grammaticale della proposta errato' );
}
foreach ( array( 'PRE_DEPARTURE_REMINDER', 'BALANCE_REMINDER', 'DEPOSIT_REMINDER', 'EVENT_CANCELLATION', 'REGISTRATION_CANCELLATION', 'MATERIAL_DELIVERY' ) as $type ) {
    $samples[$type] = MI_Modello_Email::crea_istantanea_operativa( 42, $values, $type, '', '' );
}
$paid_values = MI_Modello_Email::valori_ordine( array( 'title' => 'Evento', 'economic_mode' => 'FULL_PAYMENT' ), 'TEST', 'Da pagare', 1, 'Ada Esempio', array( 'mode' => 'FULL_PAYMENT', 'total_cents' => 1000, 'initial_due_cents' => 1000, 'balance_cents' => 1000, 'payment_methods' => array( 'BANK_TRANSFER', 'CARD', 'CASH' ) ) );
$GLOBALS['email_test_options']['mi_custom_communication_types'] = array( 'CUSTOM_TEST' => 'Avviso personalizzato' );
$custom = MI_Modello_Email::crea_istantanea_operativa( 42, $values, 'CUSTOM_TEST', 'Testo scritto in Messaggi.', '' );
expect( $custom['html'] === '<p>Buongiorno Ada Esempio,</p>Testo scritto in Messaggi.<br>', 'Introduzione automatica nel messaggio personalizzato HTML' );
expect( $custom['testo'] === "Buongiorno Ada Esempio,\n\nTesto scritto in Messaggi.", 'Introduzione automatica nel messaggio personalizzato testo' );
expect( ! str_contains( $samples['PRE_DEPARTURE_REMINDER']['testo'], 'Ecco le informazioni aggiornate' ), 'Introduzione evento rimossa dal messaggio di sistema' );
$samples['conferma-pagamento'] = MI_Modello_Email::crea_istantanea( 42, $paid_values );
expect( str_contains( $samples['conferma-pagamento']['testo'], 'Importo da versare in un’unica soluzione: 10,00 €.' ), 'Pagamento richiesto eliminato dalla conferma' );
expect( str_contains( $samples['conferma-pagamento']['testo'], 'Causale: TEST' ) && ! preg_match( '/\b(usa|segui|concorda)\b/u', $samples['conferma-pagamento']['testo'] ), 'Istruzioni di pagamento confidenziali' );
foreach ( $samples as $name => $sample ) {
    foreach ( array( 'html', 'testo' ) as $format ) {
        $greeting = in_array($name, ['conferma','conferma-pagamento'],true) ? 'Buongiorno Ada,' : 'Buongiorno Ada Esempio,';
        expect( str_contains( strip_tags($sample[$format]), $greeting ), 'Saluto incompleto: ' . $name . '/' . $format );
        expect( ! preg_match( '/\b(tua|tuo|tuoi|tue|puoi|devi|riceverai|rispondi|ti)\b/iu', str_replace( 'Rispondere alla proposta', '', strip_tags( $sample[$format] ) ) ), 'Tono confidenziale: ' . $name . '/' . $format );
    }
}
foreach ( array( 'html', 'testo' ) as $format ) {
    expect( ! preg_match( '/pagamento|situazione economica|causale|rimbors/iu', $samples['conferma'][$format] ), 'Riferimenti economici nel gratuito' );
    expect( ! str_contains( $samples['EVENT_CANCELLATION'][$format], 'rimborsi' ), 'Rimborsi nell’annullamento gratuito' );
}
$html = MI_Modello_Email::componi_html( $samples['conferma'] );
$text = MI_Modello_Email::componi_testo( $samples['conferma'] );
$signed = $samples['conferma'];
$signed['evento']['url'] = 'https://example.invalid/evento';
$signed['html'] = '<p>Messaggio.</p><p>A presto!</p>';
$signed['testo'] = "Messaggio.\n\nA presto!";
$signed['identita']['firma'] = MI_Modello_Email::NOME_SEGRETERIA;
$signed['footer'] = "A presto!\n" . MI_Modello_Email::NOME_SEGRETERIA;
foreach ( array( MI_Modello_Email::componi_html( $signed ), MI_Modello_Email::componi_testo( $signed ) ) as $signed_body ) {
    $signed_body = html_entity_decode( strip_tags( $signed_body ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
    expect( substr_count( $signed_body, 'A presto!' ) === 1 && substr_count( $signed_body, 'Segreteria parrocchiale Sant’Eugenio' ) === 1, 'Firma duplicata o assente nel messaggio con link evento' );
    expect( ! str_contains( $signed_body, MI_Modello_Email::NOME_SEGRETERIA ), 'Firma abbreviata ripetuta sotto il pulsante' );
}
expect( str_contains( html_entity_decode( strip_tags( $html ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ), 'Per assistenza scrivere a: info@parrocchiasanteugenio.it.' ), 'Assistenza HTML non aggiornata' );
expect( str_contains( $text, 'Per assistenza scrivere a: info@parrocchiasanteugenio.it.' ), 'Assistenza testo non aggiornata' );
$single = MI_Modello_Email::crea_istantanea_annullamento_partecipazione_iscritto( 42, 'Ada Esempio', '', 0, 'Ada Esempio', false );
$multiple = MI_Modello_Email::crea_istantanea_annullamento_partecipazione_iscritto( 42, 'Ada Esempio', '', 1, 'Referente Esempio', false );
$own = MI_Modello_Email::crea_istantanea_annullamento_partecipazione_iscritto( 42, 'Ada Esempio', '', 1, 'Ada Esempio', false );
foreach ( array( 'html', 'testo' ) as $format ) {
    expect( ! str_contains( $single[$format], 'altre partecipazioni' ) && ! str_contains( $single[$format], 'soltanto la persona' ), 'Singola con riferimenti ad altre persone' );
    expect( str_contains( $multiple[$format], 'È stata annullata soltanto la partecipazione di Ada Esempio.' ) && !str_contains( $multiple[$format], 'resta invariata' ), 'Multipla senza precisazione nominativa' );
    expect( str_contains( $own[$format], 'È stata annullata soltanto la partecipazione di Ada Esempio.' ), 'Annullamento personale senza precisazione' );
    expect( str_contains( $single[$format], 'Buongiorno Ada Esempio,' ) && str_contains( $single[$format], 'le confermiamo che la sua partecipazione' ), 'Saluto o conferma personale errati' );
}
$automatic = MI_Modello_Email::crea_istantanea_annullamento_partecipazione_iscritto( 42, 'Ada Esempio', 'TRAVEL_DEADLINE', 0, 'Ada Esempio', false );
expect( str_contains( $automatic['testo'], 'passaggio richiesto' ) && ! str_contains( $automatic['testo'], 'rimbors' ), 'Motivo automatico perso o rimborsi nel gratuito' );
// Saved standard wording is upgraded before rendering, without modifying data, markup or URLs.
$legacy = '<p>Ciao {{sottoscrittore.nome}},</p><p>la tua iscrizione è stata registrata.</p><a title="la tua iscrizione" href="https://example.invalid/?test=tuo">Dettagli</a>';
$GLOBALS['email_meta'][42]['_mi_email_template'] = array( 'html' => $legacy, 'text' => 'Ciao {{sottoscrittore.nome}},' );
$upgraded = MI_Modello_Email::crea_istantanea( 42, $values );
expect( str_contains( $upgraded['html'], 'Ciao ' ) && str_contains( $upgraded['html'], 'la tua iscrizione è stata registrata.' ), 'Formulazione personalizzata alterata' );
expect( str_contains( $upgraded['html'], 'title="la tua iscrizione" href="https://example.invalid/?test=tuo"' ), 'Attributi personalizzati alterati' );
expect( $GLOBALS['email_meta'][42]['_mi_email_template']['html'] === $legacy, 'Modello salvato sovrascritto' );
$old_reminder = 'Ti ricordiamo che per la tua iscrizione a {{evento.titolo}} resta da versare il saldo.';
$clean = MI_Modello_Email::uniforma_testo_comunicazione( $old_reminder );
expect( $clean === 'Per l’iscrizione a {{evento.titolo}} resta da versare il saldo.', 'Promemoria storico non aggiornato' );
expect( $clean === MI_Modello_Email::uniforma_testo_comunicazione( $clean ), 'Conversione non idempotente' );
if ( in_array( '--render', $argv, true ) ) {
    $dir = dirname( __DIR__, 2 ) . '/output/email-3.27.58';
    if ( ! is_dir( $dir ) ) mkdir( $dir, 0777, true );
    foreach ( array_merge( $samples, array( 'annullamento-singola' => $single, 'annullamento-multipla' => $multiple ) ) as $name => $sample ) {
        file_put_contents( $dir . '/' . $name . '.html', MI_Modello_Email::componi_html( $sample ) );
        file_put_contents( $dir . '/' . $name . '.txt', MI_Modello_Email::componi_testo( $sample ) );
    }
}
echo "PASS: tono impersonale, saluto completo, assistenza, gratuiti, annullamenti singoli/multipli, modelli storici e integrità URL.\n";

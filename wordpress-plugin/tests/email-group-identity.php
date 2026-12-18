<?php
require __DIR__ . '/email-newlines.php';

$GLOBALS['email_meta'][42] = ['_mi_activity_id' => 9];
$GLOBALS['email_meta'][9] = ['_mi_email_style' => ['identity_name' => 'Gruppo Giovani', 'signature' => 'I responsabili del gruppo']];
$snapshot = MI_Modello_Email::crea_istantanea(42, []);
expect($snapshot['identita_email']['nome_mittente'] === 'Gruppo Giovani', 'nome del gruppo ignorato');
class MI_Workspace_Client {
    static $payload;
    static $action;
    static function request($action, $payload) { expect(in_array($action, ['INVIA_EMAIL_CONFERMA','INVIA_EMAIL_CONFERMA_MITTENTE'], true), 'azione invio'); self::$action = $action; self::$payload = $payload; return ['ok' => true, 'channel' => 'GOOGLE_WORKSPACE']; }
}
$send = new ReflectionMethod(MI_Spedizione_Email::class, 'invia_istantanea');
$send->setAccessible(true);
expect(true === $send->invoke(null, 'test@example.invalid', $snapshot, str_repeat('a', 64), false), 'invio simulato');
expect(MI_Workspace_Client::$payload['nome_mittente'] === 'Gruppo Giovani', 'nome perso nel payload Apps Script');
expect(str_contains(MI_Workspace_Client::$payload['html'], 'I responsabili del gruppo') && str_contains(MI_Workspace_Client::$payload['testo'], 'I responsabili del gruppo'), 'firma persa nel payload');
foreach (['componi_html', 'componi_testo'] as $method) {
    $body = MI_Modello_Email::$method($snapshot);
    expect(str_contains($body, 'I responsabili del gruppo'), 'saluto nasconde la firma: ' . $method);
    $snapshot['footer'] = 'I responsabili del gruppo';
    expect(substr_count(MI_Modello_Email::$method($snapshot), 'I responsabili del gruppo') === 1, 'firma duplicata: ' . $method);
    $snapshot['footer'] = 'A presto!';
}
$GLOBALS['email_meta'][42]['_mi_email_style'] = ['identity_name' => 'Equipe evento', 'signature' => 'La squadra evento'];
$snapshot = MI_Modello_Email::crea_istantanea(42, []);
expect($snapshot['identita_email']['nome_mittente'] === 'Equipe evento' && $snapshot['identita']['firma'] === 'La squadra evento', 'override evento ignorato');
$GLOBALS['email_meta'][42] = [];
$snapshot = MI_Modello_Email::crea_istantanea(42, []);
expect($snapshot['identita_email']['nome_mittente'] === 'Segreteria', 'fallback identità default');
expect(str_contains(MI_Modello_Email::componi_testo($snapshot), 'Segreteria parrocchiale Sant’Eugenio'), 'firma default assente');
echo "Group identity and signature: OK\n";
$snapshot = MI_Modello_Email::crea_istantanea_annullamento_partecipazione_iscritto(42, 'Persona Esempio', '', 1);
expect(str_contains($snapshot['html'], 'Persona Esempio') && str_contains($snapshot['testo'], 'Persona Esempio'), 'persona cancellata assente');
expect(!str_contains($snapshot['testo'], 'annullata dalla segreteria') && str_contains($snapshot['testo'], 'È stata annullata soltanto la partecipazione di Persona Esempio.'), 'conferma parziale ambigua');
$seat_url = 'https://example.invalid/?mi_travel=12&mi_cancellation_seat=37';
$invite = MI_Modello_Email::crea_istantanea_annullamento_partecipazione_iscritto(42,'Giulia Rossi','ADMIN',1,'Ada',false,false,$seat_url,'Giulia');
$personal = MI_Modello_Email::crea_istantanea_annullamento_partecipazione_iscritto(42,'Giulia','ADMIN',1,'Giulia',false,false);
foreach (['componi_html','componi_testo'] as $render) {
    $reference_body = MI_Modello_Email::$render($invite);
    $personal_body = MI_Modello_Email::$render($personal);
    expect(str_contains(strip_tags($reference_body),'Buongiorno Ada,') && str_contains(strip_tags($reference_body),'È stata annullata soltanto la partecipazione di Giulia Rossi.'),'L’invito al referente ha cancellato i dettagli della disiscrizione');
    expect(str_contains(strip_tags($reference_body),'Se Giulia doveva viaggiare nella sua auto, desidera offrire un posto in più a chi cerca un passaggio?') && str_contains($reference_body,'Offrire un posto in più') && str_contains($reference_body,'mi_cancellation_seat=37'),'Proposta assente nella conferma al referente');
    expect(str_contains($personal_body,'Buongiorno Giulia') && !str_contains($personal_body,'mi_cancellation_seat'),'Conferma personale errata');
}
$travel_cancel = MI_Modello_Email::crea_istantanea_annullamento_partecipazione_iscritto(42, 'Persona Esempio', 'TRAVEL_DEADLINE');
expect(str_contains($travel_cancel['html'], 'passaggio richiesto') && str_contains($travel_cancel['testo'], 'non vengono rimborsate automaticamente'), 'cancellazione automatica per passaggio senza spiegazione o indicazioni sui rimborsi');
$travel_secretariat = MI_Modello_Email::crea_istantanea_annullamento_partecipazione_segreteria(42, 'Persona Esempio', 'EXAMPLE', 'TRAVEL_DEADLINE');
expect(str_contains($travel_secretariat['html'], 'gestire manualmente') && str_contains($travel_secretariat['testo'], 'rimborsi'), 'segreteria non informata della cancellazione automatica o dei rimborsi');
echo "Participant cancellation template: OK\n";

$GLOBALS['email_meta'][42] = ['_mi_activity_id' => 9];
$GLOBALS['email_meta'][9]['_mi_email_style'] = ['identity_name' => 'Gruppo Giovani', 'sender_email' => 'sender@example.invalid', 'contact_email' => 'contact@example.invalid'];
// I gestori evento non possono sostituire l'indirizzo scelto per il gruppo.
$GLOBALS['email_meta'][42]['_mi_email_style'] = ['sender_email' => 'other@example.invalid'];
$snapshots = [MI_Modello_Email::crea_istantanea(42, []), MI_Modello_Email::crea_istantanea_annullamento_iscrizione_iscritto(42, 'Persona Esempio', 'EXAMPLE'), MI_Modello_Email::crea_istantanea_annullamento_partecipazione_iscritto(42, 'Persona Esempio'), MI_Modello_Email::crea_istantanea_operativa(42, [], 'REGISTRATION_CANCELLATION', '', '')];
foreach ($snapshots as $snapshot) {
    expect($snapshot['identita_email']['indirizzo_mittente'] === 'sender@example.invalid', 'mittente gruppo perso in conferma/annullamento');
    expect($snapshot['identita_email']['nome_mittente'] === 'Gruppo Giovani', 'nome gruppo perso in annullamento');
    expect($snapshot['identita_email']['indirizzo_risposte'] === 'contact@example.invalid', 'risposte devono restare distinte dal mittente');
    $send->invoke(null, 'test@example.invalid', $snapshot, str_repeat('a', 64), false);
    expect(MI_Workspace_Client::$action === 'INVIA_EMAIL_CONFERMA_MITTENTE', 'vecchio GAS non deve poter ignorare il mittente');
    expect(MI_Workspace_Client::$payload['indirizzo_mittente'] === 'sender@example.invalid', 'mittente assente dal payload');
    expect(MI_Workspace_Client::$payload['reply_to'] === 'contact@example.invalid', 'risposte alterate nel payload');
}
$internal = MI_Modello_Email::crea_istantanea_nuova_iscrizione_segreteria(42, []);
expect($internal['identita_email']['indirizzo_mittente'] === MI_Modello_Email::EMAIL_SEGRETERIA, 'notifica istituzionale alterata');
$GLOBALS['email_meta'][43] = ['_mi_activity_id' => 10];
expect(MI_Modello_Email::crea_istantanea(43, [])['identita_email']['indirizzo_mittente'] === MI_Modello_Email::EMAIL_SEGRETERIA, 'mittente propagato ad altro gruppo');
expect(!isset(MI_Modello_Email::sanitizza_stile(['sender_email' => 'invalid'])['sender_email']), 'mittente non valido accettato');
echo "Group From, Reply-To and cancellation routing: OK\n";

// Il nome numerico del gruppo deve avere una destinazione esplicita in entrambe le firme.
foreach ($snapshots as $snapshot) {
    if ('INSTITUTIONAL' === ($snapshot['layout'] ?? '')) continue;
    $snapshot['identita']['nome'] = '12 Gruppo & Esempio';
    $snapshot['identita']['firma'] = "Il Team 12 Gruppo & Esempio\nA presto!";
    $snapshot['identita']['contatto'] = 'contact@example.invalid';
    $html = MI_Modello_Email::componi_html($snapshot);
    $link = '<a href="mailto:contact@example.invalid" style="color:#294c6a;text-decoration:none;">12 Gruppo &amp; Esempio</a>';
    expect(substr_count($html, $link) === 1 && preg_match('/mailto:contact@example.invalid" style="color:#(?:ffffff|000000);text-decoration:none;">12 Gruppo/i',$html), 'nome non collegato al contatto in firma e footer');
    expect(str_contains($html, 'Il Team ' . $link . '<br'), 'firma o a capo alterati');
    expect(str_contains(MI_Modello_Email::componi_testo($snapshot), "Il Team 12 Gruppo & Esempio\nA presto!"), 'firma testo semplice alterata');
    $snapshot['identita']['contatto'] = 'invalid';
    expect(!str_contains(MI_Modello_Email::componi_html($snapshot), 'mailto:invalid'), 'link identità creato senza contatto valido');
}
echo "Explicit signature contact links: OK\n";

$highlight = new ReflectionMethod(MI_Modello_Email::class, 'evidenzia_titolo_evento');
$highlight->setAccessible(true);
$title = 'L’Uomo & il progetto – Chi sono?';
foreach ([$title, 'L&#8217;Uomo &amp; il progetto &ndash; Chi sono?'] as $stored_title) {
    $body = '<p>Iscrizione a L&#8217;Uomo &amp; il progetto &ndash; Chi sono? registrata.</p>';
    $expected = '<p>Iscrizione a <strong style="font-weight:700;">' . esc_html($title) . '</strong> registrata.</p>';
    expect($highlight->invoke(null, $body, $stored_title) === $expected, 'titolo con entità HTML non evidenziato');
    expect($highlight->invoke(null, $expected, $stored_title) === $expected, 'grassetto annidato');
}
$already_bold = '<p><strong class="title">Evento esempio</strong><a title="Evento esempio" href="https://example.invalid/">Apri</a></p>';
expect($highlight->invoke(null, $already_bold, 'Evento esempio') === $already_bold, 'markup o attributi alterati');
echo "Email title emphasis: OK\n";

$values = MI_Modello_Email::valori_ordine([], 'EXAMPLE', 'Confermata', 1, 'Maria Luisa Esempio', [], [], 'Maria Luisa');
expect($values['{{sottoscrittore.nome}}'] === 'Maria Luisa', 'nome composto troncato');
expect($values['{{sottoscrittore.nome_completo}}'] === 'Maria Luisa Esempio', 'nome completo alterato');
expect(in_array('{{sottoscrittore.nome}}', MI_Modello_Email::segnaposto_ammessi(), true), 'segnaposto nome non ammesso');
MI_Modello_Email::salva_testo_portale(42, wp_slash('Conferma'), wp_slash('Ciao {{sottoscrittore.nome}},'));
$snapshot = MI_Modello_Email::crea_istantanea(42, $values);
expect(str_contains($snapshot['html'], 'Ciao Maria Luisa,') && str_contains($snapshot['testo'], 'Ciao Maria Luisa,'), 'Saluto personalizzato o nome composto alterato');
echo "First-name confirmation placeholder: OK\n";
$GLOBALS['email_test_options']['mi_email_segreteria_eventi']='segreteria@example.invalid';
unset($snapshot['identita_email']['indirizzo_risposte'], $snapshot['identita_email']['indirizzo_mittente']);
$snapshot['attivo']=true;
$prepare=new ReflectionMethod(MI_Spedizione_Email::class,'invia_istantanea');
$prepared=$prepare->invoke(null,'prova@example.invalid',$snapshot,'test',true,null,true);
expect($prepared['reply_to']==='segreteria@example.invalid' && $prepared['indirizzo_mittente']===MI_Modello_Email::EMAIL_SEGRETERIA,'Ripiego mittente e risposte');

unset($GLOBALS['email_test_options']['mi_email_segreteria_eventi'],$GLOBALS['email_test_options']['mi_email_stile_default']);
$GLOBALS['email_test_options']['mi_organization']=[
    'name'=>'Centro attività','address'=>'Via Roma 1','email'=>'ufficio@example.invalid',
    'sender'=>'alias@example.invalid','secretariat'=>'Ufficio','signature'=>'La direzione'
];
$style=MI_Modello_Email::stile_risolto(777);
expect($style['identity_name']==='Centro attività' && $style['identity_detail']==='Via Roma 1','Identità generale');
expect($style['signature']==='La direzione' && $style['contact_email']==='ufficio@example.invalid','Firma e contatto');
expect($style['sender_email']==='alias@example.invalid','Mittente distinto dalle risposte');
$GLOBALS['email_meta'][777]=['_mi_activity_id'=>778,'_mi_email_style'=>['signature'=>'Firma evento']];
$GLOBALS['email_meta'][778]=['_mi_email_style'=>['identity_name'=>'Gruppo storico','contact_email'=>'gruppo@example.invalid']];
$style=MI_Modello_Email::stile_risolto(777);
expect($style['identity_name']==='Gruppo storico' && $style['signature']==='Firma evento' && $style['contact_email']==='gruppo@example.invalid','Precedenze personalizzazioni');
echo "PASS identità organizzazione e personalizzazioni\n";

<?php
// Trasporto e database in memoria: verifica servizio operativo senza inviare email.
$fixture = file_get_contents(__DIR__ . '/operational-email-deadline.php');
$fixture = str_replace('$tests = __DIR__;', '$tests = ' . var_export(__DIR__, true) . ';', $fixture);
$fixture = str_replace("'effective_paid'=>0", "'effective_paid'=>(\$GLOBALS['auditPaid']??0)", $fixture);
ob_start(); eval('?>' . $fixture); ob_end_clean();
class RecipientAuditDatabase extends AuditReminderDatabase {
    public $recipient = '', $deposit = 1000;
    function get_results($sql, ...$args) {
        $row = parent::get_results($sql, ...$args)[0];
        $row['buyer_email'] = $this->recipient;
        $row['initial_due_cents'] = $this->deposit;
        $row['economic_mode'] = 'DEPOSIT_BALANCE';
        return array($row);
    }
}
function prepare_recipient_audit($type, $extra = array()) {
    return MI_Spedizione_Email::accoda_comunicazione_operativa(array_replace(array('event_id'=>42,'communication_id'=>'synthetic-audit','template_type'=>$type,'message'=>'Avviso','recipients'=>array(array('order_code'=>'AUDIT1'))), $extra));
}
$wpdb = new RecipientAuditDatabase();
$result = prepare_recipient_audit('PRE_DEPARTURE_REMINDER');
expect($result['count']===0 && $result['excluded']===1 && !$wpdb->payloads, 'Email assente non esclusa prima della coda');
$result = prepare_recipient_audit('PRE_DEPARTURE_REMINDER', array('test_only'=>true,'test_recipient'=>'test@example.invalid'));
expect(!is_wp_error($result) && $result['count']===1, 'Prova anonima bloccata dal recapito assente del campione');
$wpdb = new RecipientAuditDatabase(); $wpdb->recipient='person@example.invalid'; $GLOBALS['auditPaid']=1000;
$result = prepare_recipient_audit('DEPOSIT_REMINDER', array('message'=>''));
expect($result['count']===0 && !$wpdb->payloads, 'Sollecito inviato con caparra coperta');
$GLOBALS['auditPaid']=300;
$result = prepare_recipient_audit('DEPOSIT_REMINDER', array('message'=>''));
expect($result['count']===1 && str_contains($wpdb->payloads[1]['email_preview']['testo'], '7,00'), 'Sollecito non usa residuo caparra');
$result = prepare_recipient_audit('REGISTRATION_CANCELLATION');
expect(str_contains($wpdb->last_select,"status='CANCELLED'"), 'Annullamento cerca iscrizioni attive');
$result = prepare_recipient_audit('PRE_DEPARTURE_REMINDER', array('recipients'=>array_fill(0,1001,array('order_code'=>'AUDIT1'))));
expect(is_wp_error($result), 'Oltre 1000 destinatari troncati senza errore');
$wpdb = new RecipientAuditDatabase();
$wpdb->recipient = 'persona@example.invalid';
$invite = prepare_recipient_audit('SIMILAR_EVENTS_INVITE', array('message'=>'', 'subject'=>'Domenica al cineforum'));
expect($invite['count'] === 1 && str_contains($wpdb->last_select, "status IN ('CONFIRMED','PENDING_PAYMENT','WAITLISTED','WAITLIST_OFFERED')") && !str_contains($wpdb->last_select, "'TRAVEL_PENDING'") && str_contains($wpdb->last_select, MI_Spedizione_Email::future_events_condition()), 'Filtro stato o futuro mancante nel worker inviti');
$snapshot = $wpdb->payloads[1]['email_preview'];
expect($snapshot['oggetto'] === 'Domenica al cineforum' && $snapshot['titolo'] === 'Invito eventi simili', 'Oggetto o titolo invito errato');
foreach (array('testo','html') as $format) expect(str_contains($snapshot[$format], 'è stato espresso') && str_contains($snapshot[$format], 'Evento sintetico') && !str_contains($snapshot[$format], 'allegat'), 'Invito non impersonale o incompleto');
expect($snapshot['status_url'] === '' && $snapshot['evento']['url'] === '', 'Invito con link alla vecchia prenotazione');
$old_invite = MI_Modello_Email::crea_istantanea_operativa(42, [], 'SIMILAR_EVENTS_INVITE', "Un nuovo appuntamento.\n\nA presto!", '', [], false, false, 'https://example.invalid/revoca');
foreach (array(MI_Modello_Email::componi_html($old_invite), MI_Modello_Email::componi_testo($old_invite)) as $body) {
    expect(substr_count($body, 'Un saluto,') === 1 && !str_contains($body,'A presto') && str_contains($body, 'https://example.invalid/revoca'), 'Saluto duplicato o revoca assente');
}
$old_invite['chiusura_sobria'] = true;
expect(!str_contains(MI_Modello_Email::componi_html($old_invite), 'A presto') && !str_contains(MI_Modello_Email::componi_testo($old_invite), 'A presto'), 'Chiusura sobria ignorata');
// Lo stesso controllo precede sia il gruppo sia i destinatari dell’evento.
$GLOBALS['email_test_options'][MI_Spedizione_Email::OPZIONE_MODALITA] = 'OPERATIVO';
foreach ( array( 'group_contacts', 'invite_from_event' ) as $source ) {
    $incomplete = prepare_recipient_audit('SIMILAR_EVENTS_INVITE', array('message'=>'Ritrovo [giorno e data] a [luogo]', 'allow_operational'=>true, $source=>true));
    expect(is_wp_error($incomplete) && str_contains($incomplete->get_error_message(), '[giorno e data], [luogo]'), 'Invito incompleto ammesso');
}
expect(is_wp_error(MI_Modello_Email::verifica_invito('')), 'Modello di invito vuoto ammesso');
expect(true === MI_Modello_Email::verifica_invito('Domenica in sala. [Consulta la locandina](https://example.invalid/info) [ingresso libero]'), 'Invito completo bloccato');
unset($GLOBALS['email_test_options'][MI_Spedizione_Email::OPZIONE_MODALITA]);
$note = 'Contatta l’organizzazione entro venerdì. Apri l’evento sul telefono.';
foreach ( array( 'PRE_DEPARTURE_REMINDER', 'BALANCE_REMINDER', 'EVENT_CANCELLATION' ) as $type ) {
    $result = prepare_recipient_audit($type, array('message'=>$note));
    expect(!is_wp_error($result) && $result['count'] === 1, 'Accodamento ' . $type);
    $mail = $wpdb->payloads[1]['email_preview'];
    foreach ( array( MI_Modello_Email::componi_html($mail), MI_Modello_Email::componi_testo($mail) ) as $body ) {
        expect(str_contains($body, $note), 'Istruzioni alterate in ' . $type);
        if ('EVENT_CANCELLATION' === $type) expect(!str_contains($body, 'https://example.invalid/evento') && !str_contains($body, 'Visita la pagina'), 'Link evento annullato presente');
    }
}
$GLOBALS['email_test_options']['mi_custom_communication_types'] = array('CUSTOM_CINEFORUM'=>'Invito esteso a tutti');
foreach (array(false, true) as $test_only) {
    $result = prepare_recipient_audit('CUSTOM_CINEFORUM', array('subject'=>'Domenica al cineforum', 'test_only'=>$test_only, 'test_recipient'=>'test@example.invalid'));
    expect($result['count'] === 1, 'Messaggio personalizzato non preparato');
    $custom = $wpdb->payloads[$test_only ? 0 : 1]['email_preview'];
    expect($custom['oggetto'] === 'Domenica al cineforum' && $custom['titolo'] === 'Domenica al cineforum', 'Oggetto personalizzato perso nella coda o sotto il banner');
}
foreach (array(false, true) as $test_only) {
	$wpdb = new RecipientAuditDatabase();
	$wpdb->recipient = 'persona@example.invalid';
    $result = prepare_recipient_audit('PRE_DEPARTURE_REMINDER', array('subject'=>'Ritrovo aggiornato', 'test_only'=>$test_only, 'test_recipient'=>'test@example.invalid'));
    expect($result['count'] === 1, 'Promemoria con oggetto personalizzato non preparato');
	$reminder = $wpdb->payloads[$test_only ? 0 : 1]['email_preview'];
    expect($reminder['oggetto'] === 'Ritrovo aggiornato', 'Oggetto del promemoria ignorato nella coda o nella prova');
}
prepare_recipient_audit('PRE_DEPARTURE_REMINDER', array('future_only'=>true));
expect(str_contains($wpdb->last_select, MI_Spedizione_Email::future_events_condition()), 'Filtro facoltativo perso nel worker');
prepare_recipient_audit('PRE_DEPARTURE_REMINDER');
expect(!str_contains($wpdb->last_select, MI_Spedizione_Email::future_events_condition()), 'Filtro applicato anche senza richiesta');
echo "PASS: recapiti esclusi, prova anonima, caparra coperta/residua, annullamenti e limite esplicito.\n";

class InviteLockDatabase extends AuditReminderDatabase {
    public $log=[];
    function query($sql){ $this->log[]=$sql; return 1; }
    function get_results($sql,...$args){
        $this->log[]=str_contains($sql,'FOR UPDATE')?'lock':'unlocked';
        return count($this->log)===2 ? [['id'=>1,'order_code'=>'AUDIT1']] : [];
    }
}
$wpdb=new InviteLockDatabase();
$GLOBALS['email_meta'][42]['_mi_activity_id']=7;
$method=new ReflectionMethod(MI_Spedizione_Email::class,'enqueue_group_contact_message');
$invite=$method->invoke(null,['group_id'=>7,'invite_from_event'=>true],[],['AUDIT1'=>[]],42,'SIMILAR_EVENTS_INVITE','test','Test','Prova','ANTEPRIMA',false,'','wp_mi_email_outbox');
expect(!is_wp_error($invite) && $wpdb->log===['START TRANSACTION','lock','lock','COMMIT'],'Abbinamento contatti esterno alla transazione');
echo "PASS verifiche dei contatti nella stessa transazione.\n";

class InviteBatchDatabase extends AuditReminderDatabase {
    public $keys = [];
    public $pending_key;
    public $legacy_candidates = [];
    function get_var($sql) {
        foreach ($this->legacy_candidates as $candidate) if (isset($this->keys[$candidate])) return $candidate;
        return null;
    }
    function get_results($sql, ...$args) {
        if (str_contains($sql, 'JOIN')) return [['id'=>1, 'order_code'=>'AUDIT1']];
        return [['id'=>1, 'email'=>'persona@example.invalid', 'name'=>'Referente']];
    }
    function prepare($sql, ...$args) {
        if (str_starts_with($sql, 'INSERT')) $this->pending_key = $args[2];
        if (str_starts_with($sql, 'SELECT origin_key')) $this->legacy_candidates = $args[0];
        return $sql;
    }
    function query($sql) {
        if (!str_starts_with($sql, 'INSERT')) return 1;
        if (isset($this->keys[$this->pending_key])) return 0;
        $this->keys[$this->pending_key] = true;
        return 1;
    }
}
$wpdb = new InviteBatchDatabase();
foreach ([['campagna',0,1], ['campagna',10,0], ['altra',0,1]] as [$campaign,$offset,$expected]) {
    $result = $method->invoke(null,['group_id'=>7,'invite_from_event'=>true],['title'=>'Evento'],['AUDIT1'=>[]],42,'SIMILAR_EVENTS_INVITE',$campaign.'-'.$offset,'Test','Prova','ANTEPRIMA',false,'','wp_mi_email_outbox',$campaign);
    expect(!is_wp_error($result) && $result['count']===$expected, 'Deduplicazione invito tra lotti o campagne errata.');
}
$legacy_key = hash('sha256','precedente-0|group-contact|1');
$wpdb->keys[$legacy_key] = true;
$result = $method->invoke(null,['group_id'=>7,'invite_from_event'=>true],['title'=>'Evento'],['AUDIT1'=>[]],42,'SIMILAR_EVENTS_INVITE','precedente-10','Test','Prova','ANTEPRIMA',false,'','wp_mi_email_outbox','precedente',10);
expect($result['count']===0 && $result['origin_keys']===[$legacy_key], 'Invito già preparato prima dell’aggiornamento duplicato.');

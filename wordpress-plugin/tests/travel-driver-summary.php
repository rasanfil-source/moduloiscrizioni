<?php
// Modelli e accodamento effettivi con database in memoria. Nessuna email reale.
$fixture = file_get_contents(__DIR__ . '/operational-email-deadline.php');
$fixture = str_replace('$tests = __DIR__;', '$tests = ' . var_export(__DIR__, true) . ';', $fixture);
$fixture = str_replace("'payment_deadline_at'=>'2026-10-01T18:00'", "'payment_deadline_at'=>'2026-10-01T18:00', 'id'=>42, 'travel'=>['enabled'=>(\$GLOBALS['driver_summary_enabled']??true)]", $fixture);
ob_start(); eval('?>' . $fixture); ob_end_clean();
require __DIR__ . '/../modulo-iscrizioni/includes/class-mi-travel.php';
function wp_strip_all_tags($text) { return strip_tags($text); }
function home_url($path='') { return 'https://example.invalid/' . ltrim($path,'/'); }
function add_query_arg($args,$url) { return $url . '?' . http_build_query($args); }
class DriverSummaryDatabase extends AuditReminderDatabase {
    public $people = array();
    public $selectedCodes = array();
    public function prepare($sql,...$args) {
        if (str_contains($sql, 'order_code IN')) $this->selectedCodes = array_slice(is_array($args[0]) ? $args[0] : $args, 1);
        return parent::prepare($sql,...$args);
    }
    public function get_results($sql, ...$args) {
        return str_contains($sql, 'mi_travel') ? $this->people : array_values(array_filter(parent::get_results($sql, ...$args), fn($row)=>in_array($row['order_code'],$this->selectedCodes,true)));
    }
    public function get_var($sql) {
        return str_contains($sql, 'access_token') ? str_repeat('a', 64) : 1;
    }
}
$GLOBALS['email_meta'][42] = ['_mi_travel'=>['enabled'=>true]];
$driver = [
    'participant_id'=>11,'registration_id'=>1,'event_id'=>42,'mode'=>'DRIVER','state'=>'NONE','seats'=>2,'price_cents'=>500,
    'origin'=>'Roma','departure_at'=>'2099-12-13 07:00:00','first_name'=>'Conducente','last_name'=>'Uno',
    'person_status'=>'ACTIVE','booking_status'=>'CONFIRMED','capacity_released_at'=>null,
    'booking_expires_at'=>null,'booking_total_cents'=>10000,'buyer_phone'=>'060000001','buyer_email'=>'conducente-uno@example.invalid',
    'driver_id'=>0,'companion_of'=>0,'decision_deadline_at'=>null,'snapshot_json'=>'{}',
];
$wpdb = new DriverSummaryDatabase();
$wpdb->people = [
    $driver,
    array_replace($driver,['participant_id'=>21,'registration_id'=>2,'mode'=>'NEED','state'=>'ASSIGNED','driver_id'=>11,'first_name'=>'Passeggero','last_name'=>'Assegnato']),
    array_replace($driver,['participant_id'=>22,'registration_id'=>2,'mode'=>'NEED','state'=>'OFFERED','driver_id'=>11,'offer_expires_at'=>'2099-12-04 17:00:00','first_name'=>'Passeggero','last_name'=>'In attesa']),
    array_replace($driver,['participant_id'=>23,'registration_id'=>1,'mode'=>'OWN','companion_of'=>11,'first_name'=>'Accompagnatore','last_name'=>'Confermato']),
    array_replace($driver,['participant_id'=>31,'registration_id'=>3,'first_name'=>'Altro','last_name'=>'Conducente']),
    array_replace($driver,['participant_id'=>41,'registration_id'=>4,'seats'=>0]),
    array_replace($driver,['participant_id'=>51,'registration_id'=>5,'person_status'=>'CANCELLED']),
];
$eligible = MI_Travel::driver_registrations(42);
expect(array_keys($eligible)===[1,3], 'Destinatari non limitati alle prenotazioni con conducenti attivi');
$payload = ['event_id'=>42,'communication_id'=>'driver-summary','template_type'=>'TRAVEL_DRIVER_SUMMARY',
    'recipients'=>array_map(static fn($id)=>['order_code'=>'AUDIT'.$id],range(1,5))];
$result = MI_Spedizione_Email::accoda_comunicazione_operativa($payload);
expect(!is_wp_error($result) && $result['count']===2, 'Accodamento per soli conducenti non riuscito');
expect(array_keys($wpdb->payloads)===[1,3], 'Sono stati inclusi passeggeri o conducenti non attivi');
$snapshot = $wpdb->payloads[1]['email_preview'];
foreach(['html','testo'] as $format) {
    expect(str_contains($snapshot[$format],'Conducente Uno'), 'Conducente della prenotazione assente');
    expect(str_contains($snapshot[$format],'Passeggero Assegnato') && str_contains($snapshot[$format],'Passeggeri confermati'), 'Passeggero assegnato assente');
    expect(str_contains($snapshot[$format],'Passeggero In attesa') && str_contains($snapshot[$format],'Proposte in attesa di risposta'), 'Proposta ancora in attesa persa');
    expect(str_contains($snapshot[$format],'Accompagnatore Confermato'), 'Accompagnatore della prenotazione assente');
    expect(!str_contains($snapshot[$format],'Altro Conducente'), 'Riepilogo di un’altra prenotazione incluso');
}
$other = $wpdb->payloads[3]['email_preview'];
foreach(['html','testo'] as $format) {
    expect(str_contains($other[$format],'Altro Conducente'), 'Conducente della seconda prenotazione assente');
    expect(!str_contains($other[$format],'Conducente Uno') && !str_contains($other[$format],'Passeggero Assegnato'), 'Dati della prima auto nel riepilogo della seconda');
}
$complete = MI_Modello_Email::componi_html($snapshot);
expect(str_contains(strip_tags($complete),'Per assistenza scrivere a: info@parrocchiasanteugenio.it.'), 'Dicitura assistenza non corretta');
expect(str_contains(MI_Modello_Email::default_communication_message('TRAVEL_DRIVER_SUMMARY'),'ogni conducente'), 'Testo ogni conducente non aggiornato');
$wpdb->payloads = [];
$result = MI_Spedizione_Email::accoda_comunicazione_operativa($payload + ['test_only'=>true,'test_recipient'=>'prova@example.invalid']);
expect(!is_wp_error($result) && $result['count']===1, 'Prova puntuale non preparata ' . json_encode($result));
$demo = $wpdb->payloads[0]['email_preview'];
foreach(['html','testo'] as $format) {
    expect(str_contains($demo[$format],'Passeggero di prova'), 'Passeggero dimostrativo assente');
    expect(!str_contains($demo[$format],'Passeggero Assegnato') && !str_contains($demo[$format],'060000001'), 'Dati reali presenti nella prova');
    expect(!str_contains($demo[$format],'travel_token'), 'Token reale presente nella prova');
}
$GLOBALS['driver_summary_enabled']=false;
expect(is_wp_error(MI_Spedizione_Email::accoda_comunicazione_operativa($payload)), 'Evento senza passaggi accettato');
$GLOBALS['email_meta'][42]['_mi_travel']['enabled']=false;
expect(MI_Travel::driver_registrations(42)===[], 'Destinatari presenti in evento senza passaggi');
if(in_array('--render',$argv,true)){
    $target=dirname(__DIR__,2).'/.tmp/driver-summary-192';
    if(!is_dir($target))mkdir($target,0777,true);
    file_put_contents($target.'/email.html',MI_Modello_Email::componi_html($snapshot));
    file_put_contents($target.'/prova.html',MI_Modello_Email::componi_html($demo));
}
echo "PASS: conducenti attivi, prenotazioni multiple, assegnati/accompagnatori/proposte, isolamento, prova anonima ed evento senza passaggi.\n";

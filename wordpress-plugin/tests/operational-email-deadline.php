<?php
// Diagnostica locale: WordPress e database simulati; nessun invio email.
$tests = __DIR__;
$base = file_get_contents($tests . '/php-behavior.php');
$base = substr($base, 5, strpos($base, '$event = array(') - 5);
$base = str_replace("require_once __DIR__ . '/../modulo-iscrizioni/includes/class-mi-registration-service.php';", '', $base);
$base = str_replace('__DIR__', var_export($tests, true), $base);
eval($base);
$email = file_get_contents($tests . '/email-newlines.php');
$email = substr($email, strpos($email, '// Riproduce'), strpos($email, '$text = ') - strpos($email, '// Riproduce'));
eval(str_replace('__DIR__', var_export($tests, true), $email));
define('ARRAY_A', 'ARRAY_A'); define('DAY_IN_SECONDS', 86400);
function get_post_status($id) { return 'publish'; }
function get_transient($key) { return false; }
function set_transient(...$args) {}
function current_time(...$args) { return '2026-10-05 10:00:00'; }
class MI_Registration_Service {
    static function public_event(...$args) { return ['title'=>'Evento sintetico', 'payment_deadline_at'=>'2026-10-01T18:00']; }
}
class MI_Payment_Ledger {
    static function positions($rows) { return array_fill_keys(array_column($rows, 'id'), ['effective_paid'=>0,'effective_balance'=>10000,'managed'=>true,'effective_total'=>10000,'individual_known'=>false,'individual_people_count'=>1,'individual_active_count'=>1]); }
}
class MI_Portal {
    static function status_url(...$args) { return 'https://example.invalid/status'; }
    static function balance_url(...$args) { return 'https://example.invalid/balance'; }
}
class AuditReminderDatabase {
    public $prefix='wp_', $last_error='', $payloads=[], $last_select='';
    function prepare($sql,...$args) {
        if (str_starts_with($sql, 'INSERT')) $this->payloads[$args[0]]=json_decode($args[4], true);
        return $sql;
    }
    function get_var($sql) { return 1; }
    function get_results($sql,...$args) {
        $this->last_select = $sql;
        expect(str_contains($sql, 'payment_deadline_at'), 'scadenza non caricata dal database');
        $rows=[];
        foreach (['2026-10-07 16:00:00','2026-12-07 17:00:00',null,'','2026-02-30 10:00:00'] as $index=>$deadline) {
            $rows[]=['id'=>$index+1,'order_code'=>'AUDIT'.($index+1),'status'=>'PENDING_PAYMENT','economic_mode'=>'FULL_PAYMENT','buyer_first_name'=>'Persona','buyer_last_name'=>'Test','buyer_email'=>'test@example.invalid','total_qty'=>1,'total_cents'=>10000,'initial_due_cents'=>10000,'balance_cents'=>10000,'payment_methods_json'=>'["BANK_TRANSFER"]','payment_deadline_at'=>$deadline];
        }
        return $rows;
    }
    function query($sql) { return 1; }
}
foreach (['BALANCE_REMINDER','DEPOSIT_REMINDER'] as $template) {
    $wpdb = new AuditReminderDatabase();
    $recipients=array_map(static fn($id)=>['order_code'=>'AUDIT'.$id], range(1,5));
    $result = MI_Spedizione_Email::accoda_comunicazione_operativa(['event_id'=>42,'communication_id'=>'audit-deadline','template_type'=>$template,'recipients'=>$recipients]);
    expect(!is_wp_error($result) && $result['count']===5, 'preparazione promemoria non riuscita');
    expect(!str_contains($wpdb->last_select, "'TRAVEL_PENDING'"), "$template non deve includere chi è in attesa di passaggio");
    foreach ([1=>'7 ottobre 2026, ore 18:00',2=>'7 dicembre 2026, ore 18:00',3=>'Per concordare la scadenza, può contattare la segreteria',4=>'Per concordare la scadenza, può contattare la segreteria',5=>'Per concordare la scadenza, può contattare la segreteria'] as $id=>$expected) {
        foreach (['testo','html'] as $format) {
            $body=$wpdb->payloads[$id]['email_preview'][$format];
            expect(!str_contains($body, 'entro da concordare'), 'scadenza senza data');
            expect(str_contains($body, $expected), "$template $format: scadenza errata per $id");
            expect(!str_contains($body, '01/10/2026'), 'scadenza evento riutilizzata');
            if ($id!==1) expect(!str_contains($body, '07/10/2026'), 'scadenza propagata da altra prenotazione');
        }
    }
}
$wpdb = new AuditReminderDatabase();
$recipients=array_map(static fn($id)=>['order_code'=>'AUDIT'.$id], range(1,5));
$result = MI_Spedizione_Email::accoda_comunicazione_operativa(['event_id'=>42,'communication_id'=>'audit-predeparture','template_type'=>'PRE_DEPARTURE_REMINDER','message'=>'Informazioni per la partenza','recipients'=>$recipients]);
expect(!is_wp_error($result) && !str_contains($wpdb->last_select, "'TRAVEL_PENDING'"), 'avviso prima della partenza non deve raggiungere chi attende ancora un passaggio');
class RefreshReminderDatabase extends AuditReminderDatabase {
    public $stored;
    function get_row($sql,$format) {
        return $this->get_results('payment_deadline_at')[0]+['event_id'=>42,'capacity_released_at'=>null];
    }
    function update($table,$values,$where) {
        if ($where!==['id'=>71,'status'=>'TEST_SENDING']) return 0;
        $this->stored=$values['payload_json'];
        return 1;
    }
}
$wpdb=new RefreshReminderDatabase();
$row=['id'=>71,'registration_id'=>1,'template_type'=>'BALANCE_REMINDER','status'=>'TEST_PENDING','payload_json'=>json_encode(['reminder_message'=>'Promemoria','email_preview'=>[]])];
$refresh=new ReflectionMethod(MI_Spedizione_Email::class,'refresh_payment_reminder');
expect($refresh->invokeArgs(null,[&$row]) && $wpdb->stored===$row['payload_json'],'Il database deve conservare il promemoria di prova ricalcolato');
$portalSource=file_get_contents($tests . '/../modulo-iscrizioni/includes/class-mi-portal.php')
    . file_get_contents($tests . '/../modulo-iscrizioni/includes/trait-mi-portal-communication-actions.php')
    . file_get_contents($tests . '/../modulo-iscrizioni/includes/class-mi-portal-repository.php');
expect(str_contains($portalSource,"array( 'BALANCE_REMINDER', 'PRE_DEPARTURE_REMINDER', 'SIMILAR_EVENTS_INVITE' )") && str_contains($portalSource,"status IN ('CONFIRMED','PENDING_PAYMENT')"), 'anteprima portale non deve includere chi attende ancora un passaggio');
$split = ['status'=>'CONFIRMED', 'economic_mode'=>'DEPOSIT_BALANCE', 'payment_deadline_at'=>'2027-03-20 11:00:00',
    'snapshot_json'=>json_encode(['event'=>['payment_deadline_balance_at'=>'2027-04-20T12:00']])];
expect(MI_Payment_Deadline::next_utc($split, 9000, 1000)==='2027-03-20 11:00:00', 'caparra parziale conserva il termine personale');
expect(MI_Payment_Deadline::next_utc($split, 8000, 0)==='2027-04-20 10:00:00', 'caparra coperta usa il termine del saldo nel fuso del sito');
expect(MI_Payment_Deadline::next_utc($split, 0, 0)==='', 'a residuo zero nessuna data');
expect(MI_Payment_Deadline::next_utc($split, 8000, null)==='', 'una caparra indeterminata non attribuisce una data');
echo "PASS: scadenze personali, passaggio dalla caparra al saldo, residuo zero e cambio di ora legale.\n";

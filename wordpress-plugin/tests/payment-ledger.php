<?php
// Eseguire con PHP CLI e mbstring; nessuna connessione al sito.
define('ABSPATH', __DIR__);
require __DIR__ . '/payment-receipt-email-stub.php';
function wp_timezone() { return new DateTimeZone('Europe/Rome'); }
function sanitize_text_field($v) { return strip_tags((string)$v); }
function sanitize_textarea_field($v) { return strip_tags((string)$v); }
require __DIR__ . '/../modulo-iscrizioni/includes/class-mi-payment-ledger.php';
$base = ['request_id'=>'wp_7_12345678-1234-4234-8234-123456789abc','importo'=>'12,34','tipo'=>'INCASSO','metodo'=>'BONIFICO','data'=>'2026-09-09'];
function check($condition,$message) { if (!$condition) throw new RuntimeException($message); }
check(!MI_Payment_Ledger::position(['total_cents'=>1000],0)['managed'],'Missing economic mode must not imply collection');
function rejected($base,$patch) {
 try { MI_Payment_Ledger::normalize(array_replace($base,$patch)); }
 catch (InvalidArgumentException $e) { return; }
 throw new RuntimeException('Input accettato indebitamente: '.json_encode($patch));
}
$p=MI_Payment_Ledger::normalize($base);
check($p===MI_Payment_Ledger::normalize($base+['reverses_payment_id'=>'']),'Campo vuoto altera hash storico');
rejected($base,['reverses_payment_id'=>1]);
foreach([0,-1,[],true,1.5,'1e2','01','99999999999999999999999']as $original)rejected($base,['tipo'=>'STORNO','reverses_payment_id'=>$original]);
check(MI_Payment_Ledger::normalize(array_replace($base,['tipo'=>'STORNO','reverses_payment_id'=>'3']))['reverses_payment_id']===3,'Riferimento strutturato perso');
check($p['amount_cents']===1234,'Centesimi esatti');
check($p['effective_at']==='2026-09-08 22:00:00','Data locale convertita in UTC');
check($p['transaction_kind']==='PAYMENT','Incasso');
$p=MI_Payment_Ledger::normalize(array_replace($base,['tipo'=>'STORNO']));
check($p['transaction_kind']==='REFUND' && $p['movement_kind']==='STORNO','Storno distinto e sottrattivo');
foreach (['0','-1','1e3','1.00,00','42949673','NaN',[], '42.949.672,96','5,000'] as $amount) rejected($base,['importo'=>$amount]);
foreach (['1.001'=>100100,'1.500,00'=>150000,'1,500.00'=>150000,'42.949.672,95'=>4294967295] as $amount=>$expected) {
 check(MI_Payment_Ledger::normalize(array_replace($base,['importo'=>$amount]))['amount_cents']===$expected,'Formato monetario incoerente: '.$amount);
}
foreach (['2026-02-30','2026-13-01','09/09/2026'] as $date) rejected($base,['data'=>$date]);
rejected($base,['request_id'=>'wp_7_------------------------------------']);
rejected($base,['metodo'=>'ALTRO']);
rejected($base,['tipo'=>'ALTRO']);
rejected($base,['nota'=>'4111 1111 1111 1111']);
rejected($base,['nota'=>'4111111111111111']);
rejected($base,['nota'=>'378282246310005']);
// Riferimenti sintetici con Luhn valido: non sono carte e non vanno troncati.
function audit_numeric_reference($length) {
 $prefix='1'.str_repeat('0',$length-2);
 for($checkDigit=0;$checkDigit<10;$checkDigit++) {
  $candidate=$prefix.$checkDigit;$sum=0;$double=false;
  for($i=strlen($candidate)-1;$i>=0;$i--){$n=(int)$candidate[$i];if($double){$n*=2;if($n>9)$n-=9;}$sum+=$n;$double=!$double;}
  if($sum%10===0)return $candidate;
 }
 throw new RuntimeException('Riferimento sintetico non generato');
}
foreach([13,17,19,20,27] as $length) {
 $reference=audit_numeric_reference($length);
 check(MI_Payment_Ledger::normalize(array_replace($base,['riferimento'=>$reference]))['external_reference']===$reference,'Riferimento numerico respinto');
}
$reference='IT'.'00'.'A'.audit_numeric_reference(22);
check(MI_Payment_Ledger::normalize(array_replace($base,['riferimento'=>$reference]))['external_reference']===$reference,'Sottosequenza IBAN scambiata per carta');
echo "Controlli PHP del registro pagamenti superati.\n";

define('ARRAY_A','ARRAY_A');
class WP_Error { public $code; function __construct($code,$message){$this->code=$code;} }
class MI_Access { static function can_access_event($id){return $id===42;} }
class MI_Portal_Payments { static function allowed(){return true;} }
class MI_Registration_Service {
	static function reopened_payment_deadline($registration,$now=null){$now=$now??time();$deadline=trim((string)($registration['payment_deadline_at']??''));$timestamp=$deadline===''?false:strtotime($deadline.' UTC');return false!==$timestamp&&$timestamp>$now?$deadline:gmdate('Y-m-d H:i:s',$now+48*3600);}
 static function append_registration_event(...$args){return true;}
 static function accoda_iscrizione_workspace($id){throw new RuntimeException('Cron non disponibile');}
}
function get_current_user_id(){return 7;}
function wp_get_current_user(){return (object)['display_name'=>'Operatore prova'];}
function wp_json_encode($v){return json_encode($v);}
function current_time(...$args){return '2026-09-09 10:00:00';}
class LedgerDatabase {
 public $prefix='wp_', $last_error='', $insert_id=0, $payments=[], $failUpdate=false;
 public $registration=['id'=>1,'event_id'=>42,'workspace_revision'=>0,'status'=>'PENDING_PAYMENT','economic_mode'=>'DEPOSIT_BALANCE','total_cents'=>10000,'initial_due_cents'=>3000,'payment_deadline_at'=>'2026-10-01 10:00:00'];
 private $snapshot;
 function prepare($sql,...$args){return [$sql,$args];}
 function query($sql){
  if($sql==='START TRANSACTION')$this->snapshot=[$this->payments,$this->registration];
  if($sql==='ROLLBACK')[$this->payments,$this->registration]=$this->snapshot;
  return 1;
 }
 function get_row($query,$mode){
  [$sql,$args]=$query;
  if(str_contains($sql,'mi_registrations'))return $args[0]===1?$this->registration:null;
  foreach($this->payments as $p)if($p['origin_id']===$args[0])return $p;
  return null;
 }
 function get_var($query){return array_sum(array_map(fn($p)=>($p['transaction_kind']==='REFUND'?-1:1)*$p['amount_cents'],$this->payments));}
 function get_results($query,$mode){
  [$sql]=$query;
  if(str_contains($sql,'mi_participants'))return [['id'=>1,'ticket_type_code'=>'base','first_name'=>'Persona','last_name'=>'Test','options_json'=>'[]','status'=>'ACTIVE','deposit_due_cents'=>3000]];
  if(str_contains($sql,'mi_registration_items'))return [['ticket_type_code'=>'base','unit_price_cents'=>10000]];
  return $this->payments;
 }
 function insert($table,$data){$data['id']=++$this->insert_id;$this->payments[]=$data;return 1;}
 function update($table,$changes,$where){if($this->failUpdate)return false;$this->registration=array_replace($this->registration,$changes);return 1;}
}
$wpdb=new LedgerDatabase();
$input=array_replace($base,['importo'=>'30','participant_ids'=>'[1]','rata'=>'DEPOSIT']);
$saved=MI_Payment_Ledger::save(1,$input);
function wp_date($format){return (new DateTimeImmutable('now',wp_timezone()))->format($format);}
function get_the_title($id){return 'Evento sintetico';}
$originalDatabase = $wpdb;
$wpdb = new class extends LedgerDatabase {
    function get_results($query, $mode) {
        $rows = parent::get_results($query, $mode);
        if (str_contains($query[0], 'mi_participants')) {
            $rows[] = array_replace($rows[0], ['id'=>2]);
            $rows[0]['status'] = 'CANCELLED';
        }
        return $rows;
    }
};
$wpdb->registration += ['buyer_first_name'=>'Ada','buyer_last_name'=>'Prova','order_code'=>'TEST'];
$wpdb->registration['total_cents'] = 20000;
$wpdb->registration['initial_due_cents'] = 6000;
$wpdb->payments = $originalDatabase->payments;
$balance = MI_Payment_Ledger::detail(1)['saldo'];
check($balance['versato'] === 0 && $balance['residuo'] === 10000, 'Il versato della persona annullata non copre la quota della persona attiva');
check($balance['individual']['net_movements'] === 3000 && $balance['individual']['inactive_paid'] === 3000, 'Netto e rimborso da registrare');
$wpdb = $originalDatabase;
check($saved['saved']===true && count($wpdb->payments)===1,'Salvataggio anche con cron non disponibile');
check($wpdb->registration['workspace_revision']===1,'Nuovo movimento incrementa revisione');
check($wpdb->registration['status']==='CONFIRMED' && $wpdb->registration['workspace_status']==='PENDING','Stato e coda atomici');
check(end(MI_Payment_Receipt_Email::$queued)[1]['participation_confirmed']===true,'Caparra conferma la partecipazione');
$retry=MI_Payment_Ledger::save(1,$input);
check($retry['replayed']===true && count($wpdb->payments)===1,'Retry non duplica');
check($wpdb->registration['workspace_revision']===1,'Retry non incrementa revisione');
check(MI_Payment_Ledger::save(1,array_replace($input,['importo'=>'31']))['saved']===false,'Identificativo con contenuto diverso');
$second=array_replace($input,['request_id'=>str_replace('abc','abd',$input['request_id'])]);
check(MI_Payment_Ledger::save(1,array_replace($second,['importo'=>'71']))['saved']===false,'No sovrapagamento');
check(MI_Payment_Ledger::save(1,array_replace($second,['tipo'=>'RIMBORSO','importo'=>'31']))['saved']===false,'No rimborso eccessivo');
$wpdb->failUpdate=true;
check(MI_Payment_Ledger::save(1,array_replace($second,['rata'=>'BALANCE','importo'=>'70'])) instanceof WP_Error,'Errore database segnalato');
check(count($wpdb->payments)===1,'Rollback del movimento quando fallisce aggiornamento');
$wpdb->failUpdate=false;
$wpdb->registration['payment_deadline_at']='2000-01-01 00:00:00';
check($wpdb->registration['status']==='CONFIRMED','La posizione di partenza del rimborso deve essere confermata');
$refund=MI_Payment_Ledger::save(1,array_replace($second,['tipo'=>'STORNO','importo'=>'20']));
check(end(MI_Payment_Receipt_Email::$queued)[1]['participation_confirmed']===false,'Storno senza conferma');
check($refund['saved']===true && $wpdb->registration['status']==='PENDING_PAYMENT','Storno ricalcola stato');
check(strtotime($wpdb->registration['expires_at'].' UTC')>time() && $wpdb->registration['payment_deadline_at']===$wpdb->registration['expires_at'],'Rimborso sotto caparra riapre la posizione con una nuova scadenza');
echo "Retry, saldo, rollback e coda verificati con database simulato.\n";
$wpdb=new LedgerDatabase();
$first=MI_Payment_Ledger::save(1,$input);
$refundInput=array_replace($second,['tipo'=>'STORNO','importo'=>'20','reverses_payment_id'=>$first['payment_id']]);
$refund=MI_Payment_Ledger::save(1,$refundInput);
check(end(MI_Payment_Receipt_Email::$queued)[1]['movement_kind']==='STORNO','Comunicazione di storno mancante');
check(end(MI_Payment_Receipt_Email::$queued)[1]['participation_confirmed']===false,'Storno senza conferma');
check($refund['saved']&&MI_Payment_Ledger::save(1,$refundInput)['replayed'],'Storno collegato e retry');
check(MI_Payment_Ledger::save(1,array_replace($refundInput,['reverses_payment_id'=>99]))['saved']===false,'Retry con incasso diverso');
check((int)$wpdb->payments[1]['reverses_payment_id']===$first['payment_id'],'Collegamento non persistito');
echo "PASS: hash storici e storni collegati idempotenti.\n";

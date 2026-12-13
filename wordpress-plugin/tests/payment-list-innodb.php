<?php
// Solo tabelle temporanee nella connessione di test.
define('ABSPATH',__DIR__);
define('ARRAY_A','ARRAY_A');
function absint($value){return abs((int)$value);}
function get_date_from_gmt($v,$format){return $v;}
function is_wp_error($v){return $v instanceof WP_Error;}
class WP_Error {function __construct(public $code,public $message){}}
function number_format_i18n($v,$d){return number_format($v,$d,',','.');}
function wp_timezone(){return new DateTimeZone('Europe/Rome');}
function get_post_meta($id,$key,$single){return $GLOBALS['definition']??'PENDING';}
class MI_Access {
 static function event_ids(){return [42];}
 static function can_access_event($id){return $id===42;}
}
require __DIR__.'/../modulo-iscrizioni/includes/class-mi-admin.php';
require __DIR__.'/../modulo-iscrizioni/includes/class-mi-payment-ledger.php';
require __DIR__.'/../modulo-iscrizioni/includes/class-mi-portal-payments.php';
require_once __DIR__.'/../modulo-iscrizioni/includes/class-mi-payment-deadline.php';
function verify_list($ok,$msg){if(!$ok)throw new RuntimeException($msg);}
mysqli_report(MYSQLI_REPORT_ERROR|MYSQLI_REPORT_STRICT);
$db=new mysqli('127.0.0.1','root','local-ledger-test-only','mi_ledger_test',33317);
$wpdb=new class($db) {
 public $prefix='q_', $posts='q_posts', $last_error='';
 function __construct(public $db){}
 function get_results($sql,$mode){return $this->db->query($sql)->fetch_all(MYSQLI_ASSOC);}
 function prepare($sql,...$args){return vsprintf(str_replace('%s',"'%s'",$sql),$args);}
};
$db->query("CREATE TEMPORARY TABLE q_posts (ID INT,post_title TEXT,post_status TEXT)");
$db->query("INSERT INTO q_posts VALUES(42,'Evento','publish')");
$db->query("CREATE TEMPORARY TABLE q_mi_registrations (id INT PRIMARY KEY,event_id INT,order_code TEXT,status TEXT,buyer_first_name TEXT,buyer_last_name TEXT,payment_deadline_at DATETIME,expires_at DATETIME,created_at DATETIME,total_cents INT,initial_due_cents INT,economic_mode TEXT,snapshot_json TEXT)");
$db->query("CREATE TEMPORARY TABLE q_mi_participants (id INT,registration_id INT,ticket_type_code TEXT,first_name TEXT,last_name TEXT,options_json TEXT,status TEXT,deposit_due_cents INT)");
$db->query("CREATE TEMPORARY TABLE q_mi_registration_items (id INT,registration_id INT,ticket_type_code TEXT,unit_price_cents INT)");
$db->query("CREATE TEMPORARY TABLE q_mi_payments (id INT,registration_id INT,transaction_kind TEXT,amount_cents INT,participant_allocations_json TEXT)");
for($i=1;$i<=101;$i++){
 $event=$i===101?43:42;
 $db->query("INSERT INTO q_mi_registrations VALUES ($i,$event,'R$i','CONFIRMED','Ada','Rossi',NULL,NULL,'2026-01-01 10:00:00',10000,10000,'FULL_PAYMENT','{}')");
 $db->query("INSERT INTO q_mi_participants VALUES ($i,$i,'base','Ada','Rossi','{}','ACTIVE',NULL)");
 $db->query("INSERT INTO q_mi_registration_items VALUES ($i,$i,'base',10000)");
 if($i>6&&$i<=100)$db->query("INSERT INTO q_mi_payments VALUES ($i,$i,'PAYMENT',10000,NULL)");
}
$page=MI_Portal_Payments::pending_queue();
verify_list(count($page['iscrizioni'])===6&&!$page['has_more'],'Sei esatte e ambito');
verify_list(!MI_Portal_Payments::pending_queue(43)['iscrizioni'],'Evento non assegnato');
$db->query('UPDATE q_mi_registrations SET event_id=42 WHERE id=101');
$page=MI_Portal_Payments::pending_queue(42);
verify_list($page['has_more']&&count($page['iscrizioni'])===6,'Settima oltre il primo blocco di cento');
$db->query("UPDATE q_mi_registrations SET status='CANCELLED' WHERE id=1");
$last=MI_Portal_Payments::pending_queue(42,6,$page['next_cursor']);
verify_list(!$last['has_more']&&array_column($last['iscrizioni'],'id')===[101],'Continuità dopo annullamento');
verify_list(is_wp_error(MI_Portal_Payments::pending_queue(42,6,'errato')),'Cursore non valido');
$db->query("INSERT INTO q_mi_payments VALUES (102,2,'PAYMENT',5000,NULL),(103,2,'REFUND',1000,NULL)");
$position=MI_Payment_Ledger::positions([['id'=>2]])[2];
$amounts=new ReflectionMethod(MI_Admin::class,'registration_amounts');
$row=['event_id'=>42,'economic_mode'=>'FULL_PAYMENT','status'=>'CONFIRMED','total_cents'=>10000];
verify_list($amounts->invoke(null,$row,$position)===['Totale 100,00 €','Versato 40,00 €','Residuo 60,00 €'],'Netto dopo rimborso');
$closed=$amounts->invoke(null,array_replace($row,['status'=>'CANCELLED']),$position);
verify_list(in_array('Versato netto 40,00 €',$closed)&&!str_contains(implode(' ',$closed),'Residuo'),'Annullamento');
$position['paid']=6000;
verify_list(in_array('Netto annullati 20,00 €',$amounts->invoke(null,$row,$position)),'Importi inattivi separati');
$row['economic_mode']='DEPOSIT_BALANCE';
$position['individual_deposit_missing']=1000;
verify_list(in_array('Saldo da definire',$amounts->invoke(null,$row,$position)),'Saldo non definitivo');
$position['individual']['payments_known']=false;
verify_list($amounts->invoke(null,$row,$position)[0]==='Importi da verificare','Attribuzione incerta');
echo "OK elenco pagamenti e coda su MariaDB.\n";
$db->query("UPDATE q_mi_registrations SET status='CANCELLED' WHERE id<>2");
$snapshot=json_encode(['event'=>['payment_deadline_balance_at'=>'2027-01-15T10:00']]);
$db->query("UPDATE q_mi_registrations SET economic_mode='DEPOSIT_BALANCE',initial_due_cents=3000,payment_deadline_at='2026-12-10 09:00:00',snapshot_json='$snapshot' WHERE id=2");
verify_list(!MI_Portal_Payments::pending_queue(42)['iscrizioni'],'Saldo provvisorio esposto');
$definition='DEFINED';
$due=MI_Portal_Payments::pending_queue(42)['iscrizioni'][0];
verify_list($due['scadenza']==='2027-01-15 09:00:00' && $due['importo_da_incassare']===6000,'Scadenza saldo');
$definition='PENDING';
$db->query("UPDATE q_mi_registrations SET initial_due_cents=5000 WHERE id=2");
$due=MI_Portal_Payments::pending_queue(42)['iscrizioni'][0];
verify_list($due['scadenza']==='2026-12-10 09:00:00' && $due['importo_da_incassare']===1000,'Scadenza caparra');
$db->query("INSERT INTO q_mi_participants VALUES (200,2,'base','Alba','Rossi','{}','CANCELLED',NULL)");
$db->query("DELETE FROM q_mi_payments WHERE registration_id=2");
$due=MI_Portal_Payments::pending_queue(42)['iscrizioni'][0];
verify_list($due['importo_da_verificare'] && !isset($due['importo_da_incassare']),'Importo incerto con persona annullata');
echo "PASS scadenze e importi da verificare.\n";

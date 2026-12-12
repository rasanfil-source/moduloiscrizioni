<?php
require __DIR__.'/publication-email.php';
require_once __DIR__.'/../modulo-iscrizioni/includes/class-mi-automatic-reminder.php';
require_once __DIR__.'/../modulo-iscrizioni/includes/class-mi-payment-deadline.php';
function update_option($k,$v,$autoload=false){$GLOBALS['email_options'][$k]=$v;}
class MI_Portal {static function balance_url($id,$code,$email){return 'https://example.invalid/saldo';}}
class MI_Payment_Ledger {
	static function positions($rows){return [7=>['managed'=>true,'individual_known'=>true,'individual_active_count'=>1,'individual_deposit_missing'=>$GLOBALS['due'],'effective_balance'=>12500]];}
}
class ReminderDB extends EmailTestDB {
	public $posts='wp_posts';
	function get_row($sql,$mode){return $this->get_results($sql,$mode)[0]??null;}
}
$db=$wpdb->db;
$wpdb=new ReminderDB();
$wpdb->db=$db;
$wpdb->query("CREATE TEMPORARY TABLE wp_posts (ID INT,post_status VARCHAR(30))");
$wpdb->query("INSERT INTO wp_posts VALUES (42,'publish')");
$wpdb->query("CREATE TEMPORARY TABLE wp_mi_registrations (id INT,event_id INT,buyer_email VARCHAR(100),status VARCHAR(30),economic_mode VARCHAR(30),expires_at DATETIME,capacity_released_at DATETIME,order_code VARCHAR(30),snapshot_json TEXT)");
$deadline=gmdate('Y-m-d H:i:s',time()+25*3600);
$wpdb->query("INSERT INTO wp_mi_registrations VALUES (7,42,'anna@example.invalid','PENDING_PAYMENT','DEPOSIT_BALANCE','$deadline',NULL,'TEST',JSON_OBJECT('event',JSON_OBJECT('reservation_minutes',3000)))");
$email_meta[42]['_mi_email_style']=['banner_url'=>'https://example.invalid/cover42.jpg','secondary_color'=>'#ffee88'];
$email_options['mi_modalita_spedizione_email']='PROVA';
$due=3000;
$sql="SELECT * FROM wp_mi_email_outbox WHERE template_type='AUTO_PAYMENT_REMINDER'";
foreach([0,24,48,48] as $hours){
	update_option('mi_payment_reminder_hours',$hours);
	MI_Automatic_Reminder::scan();
	expect(count($wpdb->get_results($sql,ARRAY_A))===($hours===48?1:0),'Finestra e deduplicazione '.$hours);
}
$message=$wpdb->get_row($sql,ARRAY_A);
expect($message['status']==='TEST_PENDING','Modalità prova');
$wpdb->query("UPDATE wp_mi_email_outbox SET status='TEST_SENDING' WHERE id=".$message['id']);
$due=1000;
expect(MI_Automatic_Reminder::refresh($message),'Aggiornamento');
$mail=json_decode($message['payload_json'],true)['email_preview'];
$html=MI_Modello_Email::componi_html($mail);
foreach(['cover42.jpg','10,00 €','caparra','bgcolor="#ffee88"','background-color:#ffee88',MI_Payment_Deadline::display($deadline)] as $expected) expect(str_contains($html,$expected),$expected);
expect(str_contains(MI_Modello_Email::componi_testo($mail),'10,00 €'),'Testo semplice');
$due=0;
expect(!MI_Automatic_Reminder::refresh($message),'Caparra pagata');
$due=1000;
update_option('mi_payment_reminder_hours',0);
expect(!MI_Automatic_Reminder::refresh($message),'Disattivato');
update_option('mi_payment_reminder_hours',48);
foreach(["status='CONFIRMED'","status='PENDING_PAYMENT',buyer_email='altro@example.invalid'","buyer_email='anna@example.invalid',expires_at=DATE_ADD(expires_at,INTERVAL 1 HOUR)"] as $change){
	$wpdb->query("UPDATE wp_mi_registrations SET ".$change);
	expect(!MI_Automatic_Reminder::refresh($message),$change);
}
$wpdb->query("UPDATE wp_mi_registrations SET economic_mode='FULL_PAYMENT'");
MI_Automatic_Reminder::scan();
$full=$wpdb->get_row($sql.' ORDER BY id DESC LIMIT 1',ARRAY_A);
expect($full['id']!==$message['id'] && str_contains(json_decode($full['payload_json'],true)['email_preview']['testo'],'125,00 €'),'Nuova scadenza quota intera');
echo "PASS promemoria automatico.\n";

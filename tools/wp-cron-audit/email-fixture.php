<?php
$_SERVER['HTTP_HOST']='127.0.0.1:39558'; $_SERVER['REQUEST_METHOD']='GET';
require __DIR__.'/wp/wp-load.php';
if(DB_NAME!=='mi_cron_test'||DB_HOST!=='127.0.0.1:33553'||wp_get_environment_type()!=='local')exit(3);
global $wpdb;$mode=$argv[1]??'';
if($mode==='setup'){
 update_option('mi_modalita_spedizione_email','PROVA');update_option('mi_destinatario_prova_email','test@example.invalid');
 update_option('mi_workspace_webapp_url','https://script.google.com/macros/s/LOCAL_SIMULATOR/exec');
 update_option('mi_workspace_shared_secret',str_repeat('x',40));
 update_option('mi_payment_reminder_hours',48);
 $wpdb->query("UPDATE wp_mi_registrations SET expires_at=UTC_TIMESTAMP()+INTERVAL 3 DAY WHERE event_id=91 AND status='PENDING_PAYMENT'");
 $wpdb->query("UPDATE wp_mi_registrations SET expires_at=UTC_TIMESTAMP()+INTERVAL 1 HOUR,payment_deadline_at=UTC_TIMESTAMP()+INTERVAL 1 HOUR WHERE event_id=91 AND status='PENDING_PAYMENT' ORDER BY id LIMIT 101");
}
if($mode==='scan'){for($i=0;$i<3;$i++)MI_Automatic_Reminder::scan();}
if($mode==='reconcile'){
 $id=$wpdb->get_var("SELECT registration_id FROM wp_mi_email_outbox WHERE template_type IN ('AUTO_PAYMENT_REMINDER') ORDER BY id LIMIT 1");
 if($id)$wpdb->update('wp_mi_registrations',['status'=>'CONFIRMED','expires_at'=>null],['id'=>$id]);
}
if($mode==='send'){for($i=0;$i<25;$i++)MI_Spedizione_Email::spedisci_coda();}
echo wp_json_encode(['counts'=>$wpdb->get_results("SELECT template_type,status,COUNT(*) n,COUNT(DISTINCT origin_key) distinct_keys FROM wp_mi_email_outbox WHERE template_type IN ('AUTO_PAYMENT_REMINDER') GROUP BY template_type,status",ARRAY_A)])."\n";

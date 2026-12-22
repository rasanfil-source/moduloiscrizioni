<?php
$_SERVER['HTTP_HOST']='127.0.0.1:39558'; $_SERVER['REQUEST_METHOD']='GET';
require __DIR__.'/wp/wp-load.php';
if(DB_NAME!=='mi_cron_test'||DB_HOST!=='127.0.0.1:33553'||wp_get_environment_type()!=='local')exit(3);
function check_x($v,$label){if(!$v)throw new RuntimeException($label);echo "OK $label\n";}
global $wpdb;
$id=(int)$wpdb->get_var("SELECT MIN(id) FROM wp_mi_registrations WHERE event_id=91");
$ids=[];
foreach([['SENDING',14,1],['SENDING',16,1],['TEST_SENDING',14,1],['TEST_SENDING',16,5]] as $i=>$v){
 [$status,$minutes,$attempts]=$v;
 $wpdb->insert('wp_mi_email_outbox',['registration_id'=>$id,'recipient'=>'test@example.invalid','template_type'=>'CRON_TEST','origin_key'=>hash('sha256','cron-test-'.$i),'payload_json'=>'{}','status'=>$status,'attempts'=>$attempts,'processing_started_at'=>gmdate('Y-m-d H:i:s',time()-60*$minutes),'created_at'=>gmdate('Y-m-d H:i:s')]);
 $ids[]=$wpdb->insert_id;
}
update_option('mi_modalita_spedizione_email','ANTEPRIMA');delete_option('mi_email_retry_after');
MI_Spedizione_Email::spedisci_coda();
$states=[];foreach($ids as $i)$states[]=$wpdb->get_var($wpdb->prepare("SELECT status FROM wp_mi_email_outbox WHERE id=%d",$i));
check_x($states===['SENDING','PENDING','TEST_SENDING','TEST_FAILED'],'21 soglie distinte e tentativi');
update_option('timezone_string','Europe/Rome');
$m=new ReflectionMethod('MI_Travel','local_timestamp');
$a=$m->invoke(null,'2026-03-29T01:59');$b=$m->invoke(null,'2026-03-29T03:00');
check_x($a && $b && $b-$a===60,'29 passaggio primaverile');
check_x($m->invoke(null,'2026-03-29T02:30')===false,'29 ora inesistente');
$c=$m->invoke(null,'2026-10-25T01:59');$d=$m->invoke(null,'2026-10-25T03:00');
check_x($c && $d && $d-$c===7260,'29 passaggio autunnale');
echo '29 ora ambigua scelta UTC '.gmdate('c',$m->invoke(null,'2026-10-25T02:30'))."\n";

<?php
$_SERVER['HTTP_HOST']='127.0.0.1:39558'; $_SERVER['REQUEST_METHOD']='GET';
require __DIR__.'/wp/wp-load.php';
if(DB_NAME!=='mi_cron_test'||DB_HOST!=='127.0.0.1:33553'||wp_get_environment_type()!=='local')exit(3);
global $wpdb;
if (($argv[1]??'')==='setup') {
 $r=$wpdb->get_row("SELECT r.id,p.id pid FROM wp_mi_registrations r JOIN wp_mi_participants p ON p.registration_id=r.id WHERE r.event_id=91 AND p.status='ACTIVE' ORDER BY r.id LIMIT 1",ARRAY_A);
 if(!$r)exit(4);
 update_post_meta(91,'_mi_travel',['enabled'=>true,'price_mode'=>'FIXED','price_cents'=>0,'deadline'=>wp_date('Y-m-d\\TH:i',time()-3600)]);
 $wpdb->update('wp_mi_registrations',['status'=>'TRAVEL_PENDING','expires_at'=>null],['id'=>$r['id']]);
 $wpdb->replace('wp_mi_travel',['participant_id'=>$r['pid'],'registration_id'=>$r['id'],'event_id'=>91,'mode'=>'NEED','required_ride'=>1,'state'=>'WAITING','decision_deadline_at'=>gmdate('Y-m-d H:i:s',time()-3600),'created_at'=>gmdate('Y-m-d H:i:s')]);
}
echo wp_json_encode($wpdb->get_results("SELECT t.participant_id,t.state,r.id,r.status FROM wp_mi_travel t JOIN wp_mi_registrations r ON r.id=t.registration_id WHERE t.event_id=91",ARRAY_A))."\n";

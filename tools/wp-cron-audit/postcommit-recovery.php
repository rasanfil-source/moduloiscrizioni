<?php
$_SERVER['HTTP_HOST']='127.0.0.1:39558'; $_SERVER['REQUEST_METHOD']='GET';
require __DIR__.'/wp/wp-load.php';
if(DB_NAME!=='mi_cron_test'||DB_HOST!=='127.0.0.1:33553'||wp_get_environment_type()!=='local')exit(3);
global $wpdb;
if(($argv[1]??'')==='setup'){
 update_post_meta(91,'_mi_travel',['enabled'=>true,'price_mode'=>'FIXED','price_cents'=>0,'deadline'=>wp_date('Y-m-d\\TH:i',time()-3600)]);
 $wpdb->query("UPDATE wp_mi_travel SET decision_deadline_at=UTC_TIMESTAMP()-INTERVAL 1 HOUR WHERE event_id=91 AND state='WAITING'");
}
echo wp_json_encode($wpdb->get_results("SELECT t.mode,t.state,r.status FROM wp_mi_travel t JOIN wp_mi_registrations r ON r.id=t.registration_id WHERE t.event_id=91",ARRAY_A))."\n";

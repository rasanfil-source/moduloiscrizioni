<?php
$_SERVER['HTTP_HOST']='127.0.0.1:39558'; $_SERVER['REQUEST_METHOD']='GET';
require __DIR__.'/wp/wp-load.php';
if(DB_NAME!=='mi_cron_test'||DB_HOST!=='127.0.0.1:33553'||wp_get_environment_type()!=='local')exit(3);
wp_set_current_user(1); ini_set('log_errors','1'); ini_set('error_log',__DIR__.'/postcommit-errors.log'); update_post_meta(91,'_mi_event_starts_at',wp_date('Y-m-d\\TH:i',time()+30*DAY_IN_SECONDS));
update_post_meta(91,'_mi_travel',['enabled'=>true,'price_mode'=>'FIXED','price_cents'=>0,'deadline'=>wp_date('Y-m-d\\TH:i',time()+10*DAY_IN_SECONDS)]);
MI_Registration_Service::ensure_published_revision(91,true);
$inserted=false;$committed=false;$faults=0;
add_filter('query',static function($sql)use(&$inserted,&$committed,&$faults){
 if(str_contains($sql,'INSERT INTO')&&str_contains($sql,'mi_registrations'))$inserted=true;
 if($inserted&&trim($sql)==='COMMIT')$committed=true;
 if($committed&&in_array(trim($sql),['START TRANSACTION','ROLLBACK'],true)){$faults++;throw new RuntimeException('synthetic postcommit');}
 return $sql;
},PHP_INT_MAX);

$buyer=['first_name'=>'Test','last_name'=>'Sintetico','email'=>wp_generate_uuid4().'@example.invalid','phone'=>'+39000000000'];
$pp=[['ticket_type_code'=>'standard','ticket_index'=>1,'first_name'=>'Test','last_name'=>'Sintetico','options'=>['alloggio-singola'=>1],'fields'=>[],'travel'=>['mode'=>'NEED','fallback'=>'REQUIRED','waitlist'=>true]]];
$out=MI_Registration_Service::create(91,['tickets'=>['standard'=>1],'buyer'=>$buyer,'participants'=>$pp,'confirm_duplicate'=>true,'privacy_accepted'=>true,'waitlist_accepted'=>true],wp_generate_uuid4(),true,'ADMIN',true);
if(is_wp_error($out)){echo wp_json_encode(['error'=>$out->get_error_code()]);exit(4);}
$wpdb->query($wpdb->prepare("UPDATE {$wpdb->prefix}mi_registrations SET expires_at=UTC_TIMESTAMP()-INTERVAL 1 SECOND WHERE order_code=%s AND status='PENDING_PAYMENT'",$out['order_code']));
echo wp_json_encode(['created'=>true,'status'=>$out['status'],'committed'=>$committed,'faults'=>$faults,'code'=>$out['order_code']])."\n";

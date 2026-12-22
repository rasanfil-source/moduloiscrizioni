<?php
$_SERVER['HTTP_HOST']='127.0.0.1:39558'; $_SERVER['REQUEST_METHOD']='GET';
require __DIR__.'/wp/wp-load.php';
if(DB_NAME!=='mi_cron_test'||DB_HOST!=='127.0.0.1:33553'||wp_get_environment_type()!=='local')exit(3);
function check_x($v,$label){if(!$v)throw new RuntimeException($label);echo "OK $label\n";}
global $wpdb;
$reg=(int)$wpdb->get_var("SELECT MIN(id) FROM wp_mi_registrations WHERE event_id=91");
$jobs=[];
for($i=0;$i<103;$i++){
 $id=hash('sha256','cron-job-'.$i);$key=hash('sha256','cron-origin-'.$i);
 $wpdb->insert('wp_mi_email_outbox',['registration_id'=>$reg,'recipient'=>'test@example.invalid','template_type'=>'CRON_TEST','origin_key'=>$key,'payload_json'=>'{}','status'=>'SENT','created_at'=>gmdate('Y-m-d H:i:s')]);
 add_option('mi_email_job_'.$id,['state'=>$i===101?'pending':($i===102?'draft':'prepared'),'origin_keys'=>[$key],'owner'=>1], '', false);
 add_option('mi_email_job_completed_'.$id,time()-10000000,'',false);$jobs[]=$id;
}
delete_option('mi_email_cleanup_cursor');wp_clear_scheduled_hook('mi_pulisci_email_jobs');
MI_Email_Jobs::cleanup();
check_x((bool)wp_next_scheduled('mi_pulisci_email_jobs'),'27 continuazione');
for($i=0;$i<6;$i++)MI_Email_Jobs::cleanup();
$removed=0;foreach(array_slice($jobs,0,101)as$id)if(!get_option('mi_email_job_'.$id))++$removed;
check_x($removed===101 && get_option('mi_email_job_'.$jobs[101]) && get_option('mi_email_job_'.$jobs[102]),'27 conclusi rimossi e attivi conservati');
update_option('mi_workspace_webapp_url','https://script.google.com/macros/s/LOCAL_SIMULATOR/exec');
update_option('mi_workspace_shared_secret',str_repeat('x',40));
update_post_meta(91,'_mi_sheet_organization',get_post_meta(91,'_mi_operational_sheet_id',true).'|current');
$ids=[];
for($i=0;$i<4;$i++){
 $id=wp_insert_post(['post_type'=>MI_Event_Post_Type::EVENT_TYPE,'post_status'=>'draft','post_title'=>'Archivio sintetico '.$i]);
 update_post_meta($id,'_mi_operational_sheet_id','SYNTHETIC_'.str_pad((string)$i,20,'0',STR_PAD_LEFT));
 update_post_meta($id,'_mi_event_archived_at','2020-01-01 00:00:00');$ids[]=$id;
}
$failed=false;
$sim=static function($pre,$args,$url)use(&$failed){
 if($url!=='https://script.google.com/macros/s/LOCAL_SIMULATOR/exec')return $pre;
 $e=json_decode($args['body'],true);$p=json_decode($e['payload_firmato'],true);
 $result=['ok'=>true];
 if($e['action']==='VERIFICA_FOGLI_EVENTO')$result['stati']=array_map(fn($f)=>['id_evento'=>$f['id_evento'],'ok'=>true,'esiste'=>true],$p['fogli']);
 if($e['action']==='ORGANIZZA_FOGLI_EVENTO'){
  $result['risultati']=[];
  foreach(array_merge($p['fogli_correnti'],$p['fogli_passati'])as$f){
   $ok=$failed; if(!$failed){$failed=true;$ok=false;}
   $result['risultati'][]=['id_evento'=>$f['id_evento'],'ok'=>$ok];
  }
 }
 return ['response'=>['code'=>200,'message'=>'OK'],'headers'=>[],'cookies'=>[],'body'=>json_encode($result)];
};
add_filter('pre_http_request',$sim,PHP_INT_MAX,3);
try{
 delete_option('mi_sheet_organization_cursor');wp_clear_scheduled_hook('mi_organizza_fogli_evento');
 MI_Portal::archive_completed_event_sheets();
 check_x((bool)wp_next_scheduled('mi_organizza_fogli_evento'),'27 continuazione fogli');
 for($i=0;$i<5;$i++)MI_Portal::archive_completed_event_sheets();
 foreach($ids as$id)check_x((bool)get_post_meta($id,'_mi_sheet_archived_at',true),'27 foglio archiviato');
}finally{remove_filter('pre_http_request',$sim,PHP_INT_MAX);}

<?php
$_SERVER['HTTP_HOST']='127.0.0.1:39558'; $_SERVER['REQUEST_METHOD']='GET';
require __DIR__.'/wp/wp-load.php';
if(DB_NAME!=='mi_cron_test'||DB_HOST!=='127.0.0.1:33553'||wp_get_environment_type()!=='local')exit(3);
function check_x($v,$label){if(!$v)throw new RuntimeException($label);echo "OK $label\n";}
update_option('mi_workspace_webapp_url','https://script.google.com/macros/s/LOCAL_SIMULATOR/exec');
update_option('mi_workspace_shared_secret',str_repeat('x',40));
$id='SYNTHETIC_SHEET_123456789';
update_post_meta(91,'_mi_operational_sheet_id',$id);
update_post_meta(91,'_mi_operational_sheet_url','https://docs.google.com/spreadsheets/d/'.$id.'/edit');
wp_clear_scheduled_hook('mi_refresh_event_sheet',[91]);
$success=false;$calls=0;
$simulate=static function($pre,$args,$url)use(&$success,&$calls,$id){
 if($url!=='https://script.google.com/macros/s/LOCAL_SIMULATOR/exec')return $pre;
 $envelope=json_decode($args['body'],true);
 if(($envelope['action']??'')!=='PROIETTA_EVENTO')return new WP_Error('unexpected','Offline');
 ++$calls;
 if(!$success)return new WP_Error('synthetic_offline','Offline simulato');
 $payload=json_decode($envelope['payload_firmato'],true);
 $snapshot=MI_Event_Projection::snapshot(91);
 $result=['ok'=>true,'ready'=>true,'event_sheet_complete'=>true,'id_foglio'=>$id,'url_foglio'=>'https://docs.google.com/spreadsheets/d/'.$id.'/edit','operational_profile'=>$snapshot['profile'],'event_schema'=>$snapshot['schema'],'projection_hash'=>$payload['projection_hash']];
 return ['response'=>['code'=>200,'message'=>'OK'],'headers'=>[],'cookies'=>[],'body'=>json_encode($result)];
};
add_filter('pre_http_request',$simulate,PHP_INT_MAX,3);
try{
 MI_Sheet_Open::refresh_background(91);
 $next=wp_next_scheduled('mi_refresh_event_sheet',[91]);
 check_x($calls===1 && $next>time() && get_transient('mi_sheet_failures_91')===1,'26 errore e recupero pianificato');
 $success=true;MI_Sheet_Open::refresh_background(91);
 check_x($calls===2 && !wp_next_scheduled('mi_refresh_event_sheet',[91]) && !get_transient('mi_sheet_failures_91'),'26 successo e pulizia');
}finally{remove_filter('pre_http_request',$simulate,PHP_INT_MAX);}

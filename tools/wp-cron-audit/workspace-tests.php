<?php
$_SERVER['HTTP_HOST']='127.0.0.1:39558'; $_SERVER['REQUEST_METHOD']='GET';
require __DIR__.'/wp/wp-load.php';
if(DB_NAME!=='mi_cron_test'||DB_HOST!=='127.0.0.1:33553'||wp_get_environment_type()!=='local')exit(3);
function check_x($v,$label){if(!$v)throw new RuntimeException($label);echo "OK $label\n";}
update_option('mi_workspace_webapp_url','https://script.google.com/macros/s/LOCAL_SIMULATOR/exec');
update_option('mi_workspace_shared_secret',str_repeat('x',40));
$ids=[];
for($i=0;$i<12;$i++){
 $id=wp_insert_post(['post_type'=>MI_Event_Post_Type::EVENT_TYPE,'post_status'=>'draft','post_title'=>'Evento sintetico cron '.$i]);
 if(!$id||is_wp_error($id))throw new RuntimeException('fixture');
 $wpdb->update($wpdb->posts,['post_status'=>'publish'],['ID'=>$id]);clean_post_cache($id);
 update_post_meta($id,'_mi_workspace_event_pending','token-'.$i);
 update_post_meta($id,'_mi_workspace_event_attempts',2);
 wp_clear_scheduled_hook('mi_sync_workspace_event',[$id]);$ids[]=$id;
}
for($i=0;$i<3;$i++)MI_Event_Workspace_Sync::recover_pending();
foreach($ids as $i=>$id){
 $next=wp_next_scheduled('mi_sync_workspace_event',[$id]);
 check_x($next && $next>time() && $next<=time()+121 && get_post_meta($id,'_mi_workspace_event_pending',true)==='token-'.$i,'23/25 recupero '.$i);
}
update_post_meta(91,'_mi_workspace_event_pending','old-token');
wp_clear_scheduled_hook('mi_sync_workspace_event',[91]);
$calls=0;
$fail=static function($pre,$args,$url)use(&$calls){
 if($url!=='https://script.google.com/macros/s/LOCAL_SIMULATOR/exec')return $pre;
 ++$calls;
 if($calls===1)update_post_meta(91,'_mi_workspace_event_pending','new-token');
 return new WP_Error('synthetic_offline','Offline simulato');
};
add_filter('pre_http_request',$fail,PHP_INT_MAX,3);
try{
 MI_Event_Workspace_Sync::sync_queued(91);
 check_x($calls===1 && get_post_meta(91,'_mi_workspace_event_pending',true)==='new-token' && wp_next_scheduled('mi_sync_workspace_event',[91]),'24 token nuovo preservato');
 MI_Event_Workspace_Sync::sync_queued(91);
 check_x($calls===2 && get_post_meta(91,'_mi_workspace_event_pending',true)==='new-token' && (int)get_post_meta(91,'_mi_workspace_event_attempts',true)>=1 && wp_next_scheduled('mi_sync_workspace_event',[91]),'24 errore e ripresa pianificata');
}finally{remove_filter('pre_http_request',$fail,PHP_INT_MAX);}

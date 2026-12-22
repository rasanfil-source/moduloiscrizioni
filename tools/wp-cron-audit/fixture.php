<?php
$_SERVER['HTTP_HOST']='127.0.0.1:39558';$_SERVER['REQUEST_METHOD']='GET';
require __DIR__.'/wp/wp-load.php';
if(DB_NAME!=='mi_cron_test'||DB_HOST!=='127.0.0.1:33553'||wp_get_environment_type()!=='local'||!WP_HTTP_BLOCK_EXTERNAL)exit(3);
wp_set_current_user(1);
$mode=$argv[1]??'';
if($mode==='orphan'){
 $wpdb->query("UPDATE wp_mi_registrations SET workspace_status='SYNCED',workspace_next_attempt_at=NULL WHERE event_id=91");
 update_post_meta(91,'_mi_workspace_event_pending','synthetic-orphan');
 update_post_meta(91,'_mi_workspace_event_attempts',0);
 wp_clear_scheduled_hook('mi_sync_workspace_event',[91]);
 wp_clear_scheduled_hook('mi_refresh_event_sheet',[91]);
}
if($mode==='inspect'){
 echo wp_json_encode(['pending'=>(bool)get_post_meta(91,'_mi_workspace_event_pending',true),'scheduled'=>wp_next_scheduled('mi_sync_workspace_event',[91]),'sheet'=>wp_next_scheduled('mi_refresh_event_sheet',[91])])."\n";
}

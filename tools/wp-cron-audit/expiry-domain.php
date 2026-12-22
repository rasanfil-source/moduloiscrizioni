<?php
$_SERVER['HTTP_HOST']='127.0.0.1:39558'; $_SERVER['REQUEST_METHOD']='GET';
require __DIR__.'/wp/wp-load.php';
if(DB_NAME!=='mi_cron_test'||DB_HOST!=='127.0.0.1:33553'||wp_get_environment_type()!=='local')exit(3);
$mode=$argv[1]??'';global $wpdb;
$id=(int)$wpdb->get_var("SELECT MIN(id) FROM wp_mi_registrations WHERE event_id=91 AND status='PENDING_PAYMENT'");
if(in_array($mode,['room','uncertain'],true)){
 update_post_meta(91,'_mi_overnight_enabled','1');
 update_post_meta(91,MI_Room_Availability::META_MANAGEMENT,'PREBOOKED');
 update_post_meta(91,MI_Room_Availability::META_INVENTORY_MODE,'KNOWN');
 update_post_meta(91,MI_Room_Availability::META_QUANTITIES,['SINGOLA'=>300]);
 $wpdb->query("UPDATE wp_mi_registrations SET expires_at=UTC_TIMESTAMP()+INTERVAL 3 DAY WHERE event_id=91 AND status='PENDING_PAYMENT'");
 $wpdb->query($wpdb->prepare("UPDATE wp_mi_registrations SET expires_at=UTC_TIMESTAMP()-INTERVAL 1 SECOND WHERE id=%d",$id));
 if($mode==='uncertain')$wpdb->query($wpdb->prepare("DELETE FROM wp_mi_registration_items WHERE registration_id=%d",$id));
}
$row=$wpdb->get_row($wpdb->prepare("SELECT status,expires_at,capacity_released_at,workspace_last_error FROM wp_mi_registrations WHERE id=%d",$id),ARRAY_A);
if($mode==='inspect'){
 $row=$wpdb->get_row("SELECT status,expires_at,capacity_released_at,workspace_last_error FROM wp_mi_registrations WHERE event_id=91 ORDER BY id LIMIT 1",ARRAY_A);
}
$s=MI_Room_Availability::snapshot(91);$pub=MI_Room_Availability::public_summary(91);
echo wp_json_encode(['order'=>$row,'occupied'=>$s['occupied_rooms']['SINGOLA']??null,'public'=>$pub['committed_by_option']['alloggio-singola']??null,'inventory'=>$pub['quantities']['SINGOLA']??null])."\n";

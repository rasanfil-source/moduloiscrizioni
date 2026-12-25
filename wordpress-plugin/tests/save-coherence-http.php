<?php
// Solo sul banco temporaneo. La prova attraversa gli hook ordinari di wp_update_post.
if (!defined('ABSPATH') || DB_NAME!=='mi_partial61' || DB_HOST!=='127.0.0.1:33559'
 || getenv('MI_SAVE_LAB')!=='isolated' || !DISABLE_WP_CRON || !WP_HTTP_BLOCK_EXTERNAL
 || PHP_SAPI!=='cli-server' || ($_SERVER['REMOTE_ADDR']??'')!=='127.0.0.1')return;
add_action('wp_ajax_mi_probe61',static function(){
 global $wpdb;
 if(!current_user_can('manage_options'))wp_die('permission',403);
 if($_SERVER['REQUEST_METHOD']==='GET')wp_send_json_success(wp_create_nonce('mi_save_event'));
 check_ajax_referer('mi_save_event','mi_event_nonce');
 $request=$_POST;
 $_POST=[];
 $id=wp_insert_post(['post_type'=>MI_Event_Post_Type::EVENT_TYPE,'post_status'=>'draft','post_title'=>'HTTP probe']);
 if(!$id||!current_user_can('edit_post',$id))wp_die('fixture');
 update_post_meta($id,'_mi_capacity',44);
 update_post_meta($id,'_mi_pricing_mode','CALCULATED');
 update_post_meta($id,'_mi_marketing_enabled','1');
 update_post_meta($id,'_mi_event_location','Prima');
 update_post_meta($id,'_mi_privacy_policy_version','2026-01');
 update_post_meta($id,'_mi_privacy_consent_id','p-lab');
 update_post_meta($id,'_mi_marketing_consent_id','m-lab');
 $read=static function()use($id,$wpdb){
  $db=new mysqli('127.0.0.1',DB_USER,DB_PASSWORD,DB_NAME,33559);
  $rows=$db->query("SELECT meta_key,meta_value FROM {$wpdb->postmeta} WHERE post_id=$id ORDER BY meta_id");
  $values=[];
  while($row=$rows->fetch_row())$values[$row[0]][]=$row[1];
  return $values;
 };
 $expected=$read();
 $expected['_mi_event_location']=['HTTP'];
 $expected['_mi_portal_edit_version']=[(string)((int)($expected['_mi_portal_edit_version'][0]??0)+1)];
 $_POST=$request;
 $result=wp_update_post(['ID'=>$id,'post_title'=>'HTTP salvato'],true);
 if($result!==$id)wp_send_json_error('update',409);
 $actual=$read();
 $changed=[];
 foreach(array_unique(array_merge(array_keys($expected),array_keys($actual))) as $key){
  if(($expected[$key]??null)!==($actual[$key]??null))$changed[]=$key;
 }
 wp_send_json_success(['sentinel'=>$actual['_mi_event_location'][0]??null,'unexpected'=>$changed]);
});


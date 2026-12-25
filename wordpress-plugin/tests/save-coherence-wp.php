<?php
// Solo CLI sul banco usa e getta, mai su un'installazione operativa.
if ( PHP_SAPI !== 'cli' || !defined('ABSPATH') || !WP_HTTP_BLOCK_EXTERNAL || !DISABLE_WP_CRON
 || !in_array(DB_NAME, ['mi_lab61','mi_partial61'], true) || strpos(DB_HOST,'127.0.0.1:') !== 0
 || getenv('MI_SAVE_LAB') !== 'isolated' || !current_user_can('manage_options') ) exit(77);
global $wpdb,$observer,$problems;
$observer = new mysqli('127.0.0.1',DB_USER,DB_PASSWORD,DB_NAME,(int)explode(':',DB_HOST)[1]);
$observer->set_charset('utf8mb4');
if ( $observer->thread_id == $wpdb->get_var('SELECT CONNECTION_ID()') ) throw new Exception('observer');
function mi61_post($id){
 global $wpdb,$observer;
 return $observer->query("SELECT post_title,post_content,post_status FROM {$wpdb->posts} WHERE ID=".(int)$id)->fetch_row();
}
function mi61_read($id) {
 global $observer,$wpdb;
 $r=$observer->query("SELECT meta_key,meta_value FROM {$wpdb->postmeta} WHERE post_id=".(int)$id." ORDER BY meta_id");
 $a=[];
 while($row=$r->fetch_assoc())$a[$row['meta_key']][]=$row['meta_value'];
 ksort($a);return $a;
}
function mi61_check($name,$pass,$detail=[]) {
 global $problems;
 echo json_encode(['test'=>$name,'pass'=>(bool)$pass,'info'=>$detail],JSON_UNESCAPED_UNICODE).PHP_EOL;
 if(!$pass)$problems[]=$name;
}
function mi61_changed($old,$new) {
 $diff=[];
 foreach(array_unique(array_merge(array_keys($old),array_keys($new))) as $key){
  if(($old[$key]??null)!==($new[$key]??null))$diff[]=$key;
 }
 return $diff;
}
function mi61_tick(&$map){
 $map['_mi_portal_edit_version']=[(string)((int)($map['_mi_portal_edit_version'][0]??0)+1)];
 ksort($map);
}
function mi61_edit($id,$request,$title) {
 delete_transient('mi_publication_error_'.get_current_user_id());
 $_POST=wp_slash($request);
 $r=wp_update_post(['ID'=>$id,'post_title'=>$title],true);
 $_POST=[];
 $error=get_transient('mi_publication_error_'.get_current_user_id());
 return [is_wp_error($r)?$r->get_error_code():'ok',(string)$error];
}
$problems=[];
echo json_encode(['wp'=>get_bloginfo('version'),'db'=>$observer->server_info,'php'=>PHP_VERSION,'plugin'=>MI_VERSION,'independent'=>true]).PHP_EOL;
$group=wp_insert_post(['post_type'=>MI_Event_Post_Type::ACTIVITY_TYPE,'post_status'=>'publish','post_title'=>'Laboratorio 61']);
$nonce=wp_create_nonce('mi_save_event');
if(!wp_verify_nonce($nonce,'mi_save_event')||!$group)throw new Exception('nonce/group');
$base=['mi_event_nonce'=>$nonce,'mi_activity_id'=>$group,'mi_pricing_mode'=>'CALCULATED',
 'mi_economic_mode'=>'FULL_PAYMENT','mi_full_payment_deadline_at'=>'2032-05-20T10:00','mi_payment_methods'=>['CASH'],
 'mi_ticket_code'=>['standard'],'mi_ticket_name'=>['Quota'],'mi_ticket_price'=>['25']];
foreach([7,0,1,4,20] as $n){
 $id=wp_insert_post(['post_type'=>MI_Event_Post_Type::EVENT_TYPE,'post_status'=>'draft','post_title'=>"Laboratorio $n"]);
 if(!$id||!current_user_can('edit_post',$id))throw new Exception('permission');
 $full=$base+['mi_event_starts_at'=>'2032-06-02T10:00','mi_registration_closes_at'=>'2032-06-01T10:00',
  'mi_ticket_max'=>[5],'mi_ticket_capacity'=>[18],'mi_capacity'=>44,'mi_waitlist_enabled'=>1,
  'mi_waitlist_capacity'=>37,'mi_waitlist_offer_hours'=>72,'mi_waitlist_fast'=>1,'mi_reopened_payment_hours'=>24,
  'mi_deposit_mode'=>'PERCENTAGE','mi_deposit_percentage'=>41,'mi_fixed_price'=>'75',
  'mi_event_location'=>'Completo','mi_marketing_enabled'=>1,'mi_special_requests_enabled'=>1,
  'mi_event_qr_enabled'=>1,'mi_cash_payment_place'=>'Segreteria','mi_custom_fields_present'=>1];
 for($j=0;$j<$n;$j++){
  $full['mi_custom_field_key'][]='q'.$j;
  $full['mi_custom_field_label'][]='Domanda '.$j;
  $full['mi_custom_field_type'][]=$j%2?'text':'select';
  $full['mi_custom_field_options'][]=$j%2?'':'Prima | Seconda';
  $full['mi_custom_field_required'][]=$j%2;
  $full['mi_custom_field_retention'][]=$j%2?'STANDARD':'SHEETS_ONLY';
 }
 $status=mi61_edit($id,$full,'Completo');
 $r=mi61_read($id);
 mi61_check("complete-$n",$status===['ok','']&&($r['_mi_event_location'][0]??'')==='Completo'&&count(maybe_unserialize($r['_mi_custom_participant_fields'][0]??'a:0:{}'))===$n,[$status]);
 update_post_meta($id,'_mi_fixed_price_cents',7500);
 update_post_meta($id,'_mi_deposit_fixed_cents',1700);
 update_post_meta($id,'_mi_deposit_deadline_at','');
 if($n===7){
  $now=current_time('mysql');
  $code='LAB61-'.wp_generate_password(14,false);
  if(!$wpdb->insert($wpdb->prefix.'mi_registrations',[
   'order_code'=>$code,'event_id'=>$id,'status'=>'CONFIRMED','buyer_first_name'=>'Test','buyer_last_name'=>'Demo',
   'buyer_email'=>'demo@example.invalid','buyer_phone'=>'0000','total_qty'=>1,'idempotency_key'=>$code,'created_at'=>$now
  ]))throw new Exception('demo');
  $rid=(int)$wpdb->insert_id;
  if(!$wpdb->insert($wpdb->prefix.'mi_registration_events',[
   'registration_id'=>$rid,'event_type'=>'CREATED','actor_label'=>'admin_demo','created_at'=>$now
  ]))throw new Exception('demo history');
  $history=static function()use($observer,$wpdb,$rid){
   return $observer->query("SELECT * FROM {$wpdb->prefix}mi_registrations r JOIN {$wpdb->prefix}mi_registration_events a ON a.registration_id=r.id WHERE r.id=$rid")->fetch_row();
  };
  $oldHistory=$history();
  $saved=mi61_read($id);
  $_POST=['mi_event_nonce'=>$nonce,'post_status'=>'publish','mi_event_location'=>'Respinta'];
  $pub=wp_update_post(['ID'=>$id,'post_status'=>'publish'],true);
  $_POST=[];
  $why=get_transient('mi_publication_error_'.get_current_user_id());
  mi61_check('demo',is_wp_error($pub)&&mi61_post($id)[2]==='draft'&&strpos((string)$why,'dimostrativa')!==false&&mi61_read($id)===$saved);
 }
 $before=mi61_read($id);
 $status=mi61_edit($id,['mi_event_location'=>'Ignorata'],'Solo titolo');
 mi61_tick($before);
 mi61_check("ignored-$n",$status===['ok','']&&mi61_read($id)===$before&&mi61_post($id)===['Solo titolo','','draft'],$status);
 $status=mi61_edit($id,$base,'Rifiutato');
 mi61_check("rejected-$n",$status[0]!=='ok'&&$status[1]!==''&&mi61_read($id)===$before&&mi61_post($id)===['Solo titolo','','draft'],$status);
 $req=$base+['mi_event_location'=>'Parziale','mi_event_starts_at'=>'2032-06-02T10:00'];
 $status=mi61_edit($id,$req,'Accettato');
 $r=mi61_read($id);
 $expected=$before;mi61_tick($expected);$expected['_mi_event_location']=['Parziale'];
 $diff=mi61_changed($expected,$r);
 mi61_check("partial-$n",$status===['ok','']&&$expected===$r&&mi61_post($id)===['Accettato','','draft'],[$status,$diff,count(maybe_unserialize($r['_mi_custom_participant_fields'][0]??'a:0:{}')),maybe_unserialize($r['_mi_ticket_types'][0]??'a:0:{}')[0]['max_per_order']??null,$r['_mi_deposit_deadline_at'][0]??null]);
 $expected=$r;mi61_tick($expected);$expected['_mi_event_location']=['Solo luogo'];
 $status=mi61_edit($id,['mi_event_nonce'=>$nonce,'mi_event_location'=>'Solo luogo'],'Omissione sezioni');
 $r=mi61_read($id);
 mi61_check("sections-$n",$status===['ok','']&&$expected===$r,[$status,mi61_changed($expected,$r)]);
 if($n===7)mi61_check('storia-demo',$oldHistory&&$history()===$oldHistory);
}
echo json_encode(['failures'=>$problems]).PHP_EOL;
if($problems)exit(21);


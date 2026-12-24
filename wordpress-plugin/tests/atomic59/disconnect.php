<?php
require getcwd().'/wp-load.php';
if(getenv('GITHUB_ACTIONS')!=='true'||DB_NAME!=='mi_atomic59'||DB_HOST!=='127.0.0.1:33559'||DB_USER!=='lab59'||!DISABLE_WP_CRON||!WP_HTTP_BLOCK_EXTERNAL)exit(2);
wp_set_current_user(1);
$case=$argv[1];
$source=(int)json_decode(file_get_contents('../ids.json'))[0];
$id=wp_insert_post(['post_type'=>MI_Event_Post_Type::EVENT_TYPE,'post_status'=>'draft','post_title'=>'Before14']);
if(!$id||!$source)throw new Exception('fixture');
$wpdb->query("DELETE FROM wp_postmeta WHERE post_id=$id");
$wpdb->query("INSERT INTO wp_postmeta(post_id,meta_key,meta_value) SELECT $id,meta_key,meta_value FROM wp_postmeta WHERE post_id=$source AND meta_key NOT IN ('_mi_published_revision_id','_mi_workspace_event_pending','_mi_portal_edit_version','_thumbnail_id')");
$wpdb->update($wpdb->posts,['post_status'=>'publish'],['ID'=>$id]);
clean_post_cache($id);
update_post_meta($id,'_mi_portal_edit_version',1);
update_post_meta($id,'_mi_event_location','Before');
$obs=new mysqli('127.0.0.1','root','',DB_NAME,33559);
$socket=$wpdb->dbh;$cid=$socket->thread_id;
$cache=$GLOBALS['wp_object_cache'];
$state=function()use($obs,$id){
 $out=[];
 foreach(['posts'=>"ID=$id OR post_parent=$id",'postmeta'=>"post_id=$id",'mi_rooms'=>"event_id=$id",'mi_event_revisions'=>"event_id=$id",'mi_management_requests'=>"event_id=$id",'mi_management_state'=>"event_id=$id",'mi_email_outbox'=>'1=1','options'=>"option_name='cron'"] as $t=>$where){
  $r=$obs->query("SELECT * FROM wp_$t WHERE $where ORDER BY 1");
  if(!$r)throw new Exception('observer '.$t);
  $out[$t]=hash('sha256',serialize($r->fetch_all()));
 }
 return $out;
};
$flags=(new mysqli_driver)->report_mode;
$before=$state();$hit=false;$seen=false;$after=false;$writes=0;$sent=0;$out='unknown';
add_filter('pre_wp_mail',function()use(&$sent){$sent++;return true;});
$kill=function()use(&$hit,$obs,$cid,$socket,$case){
 if($hit)return;
 if(!$obs->query("KILL CONNECTION $cid"))throw new Exception('KILL');
 $hit=true;
 usleep(30000);
 // Drain the broken transport before the next wpdb statement (mysqlnd 2006).
 if($case==='replay')try{@$socket->query('DO 1');}catch(Throwable $e){}
};
$filter=function($q)use($case,$kill,&$hit,&$seen,&$writes,$socket){
 if($hit&&$GLOBALS['wpdb']->dbh!==$socket&&preg_match('/^(INSERT|UPDATE|DELETE|REPLACE)/i',ltrim($q)))$writes++;
 if($hit)return $q;
 $sql=str_replace(chr(96),'',$q);
 if($case==='inventory'&&preg_match('/^INSERT INTO wp_mi_rooms/i',$sql))$kill();
 if($case==='revision'&&preg_match('/^INSERT INTO wp_mi_event_revisions/i',$sql))$kill();
 if($q==='COMMIT'&&$case==='before-commit')$kill();
 if($q==='COMMIT'&&$case==='lost-reply'){
  if(!$socket->commit())throw new Exception('commit');
  $kill();throw new RuntimeException('fixture lost reply');
 }
 return $q;
};
$save=new MI_Portal_Event_Save;
$wpdb->suppress_errors(true);
try{
 $save->begin($id,1,'publish');
 add_filter('query',$filter,PHP_INT_MAX);
 if(in_array($case,['first','replay'],true))$kill();
 $wpdb->update($wpdb->posts,['post_title'=>'After14'],['ID'=>$id]);
 clean_post_cache($id);
 if($case==='title')$kill();
 update_post_meta($id,'_mi_event_location','After');
 if($case==='meta')$kill();
 update_post_meta($id,'_mi_portal_edit_version',2);
 $r=MI_Room_Availability::apply_inventory_change($id,'1','PREBOOKED','KNOWN',['SINGOLA'=>2],null,$save->inventory_parent());
 if(is_wp_error($r))throw new RuntimeException('inventory');
 $save->revision();
 $save->commit('publish');
 $after=true;$save->after(false);$out='success';
}catch(Throwable $e){
 try{$msg=$save->failure($e);$out=strpos($msg,'incerto')!==false?'uncertain':'failure';}
 catch(Throwable $e2){$out='cleanup-error';}
}
remove_filter('query',$filter,PHP_INT_MAX);
$changes=array_keys(array_diff_assoc($state(),$before));
$still=(int)$obs->query("SELECT COUNT(*) FROM information_schema.processlist WHERE id=$cid")->fetch_row()[0];
try{$next=(int)$wpdb->dbh->thread_id;}catch(Throwable $e){$next=0;}
$restored=$cache===$GLOBALS['wp_object_cache'];
echo 'T14 '.json_encode([$case,(int)wp_using_ext_object_cache(),$cid,$next,$still,$hit,$out,$changes,$writes,$after,$sent,$restored])."\n";
if(!$hit||$still||$after||$sent||!$restored)exit(4);
if($case==='lost-reply'&&!in_array('mi_event_revisions',$changes,true))exit(5);
if($out!=='uncertain'||$writes||$flags!==(new mysqli_driver)->report_mode)exit(6);
if($case!=='lost-reply'&&$changes)exit(7);
if($case==='lost-reply'&&array_diff(['posts','postmeta','mi_rooms','mi_management_state','mi_event_revisions'],$changes))exit(8);

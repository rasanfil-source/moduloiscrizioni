<?php
require getcwd().'/wp-load.php';
if(getenv('GITHUB_ACTIONS')!=='true'||DB_NAME!=='mi_atomic59'||DB_HOST!=='127.0.0.1:33559'||DB_USER!=='lab59'||!DISABLE_WP_CRON||!WP_HTTP_BLOCK_EXTERNAL)exit(2);
if(($argv[1]??'')==='cron'){
 $target=(int)$argv[2];
 $hook='mi_promote_available_places';
 $time=wp_next_scheduled($hook,[$target]);
 if(!$time||$time>time()||!has_action($hook))exit(4);
 $start=microtime(true);
 if(!wp_unschedule_event($time,$hook,[$target]))exit(5);
 do_action($hook,$target);
 $next=wp_next_scheduled($hook,[$target]);
 echo 'W14 cron waited='.(int)(microtime(true)-$start).' scheduled='.(int)(bool)$next."\n";
 exit($next>time()&&microtime(true)-$start>4.5&&!lab_transaction59()?0:6);
}
wp_set_current_user(1);
$peer=new mysqli('127.0.0.1',DB_USER,DB_PASSWORD,DB_NAME,33559);
$peer->query('SET SESSION innodb_lock_wait_timeout=6');
$wpdb->query('SET SESSION innodb_lock_wait_timeout=2');
$ids=[];
for($i=0;$i<12;$i++){
 $ids[]=wp_insert_post(['post_type'=>MI_Event_Post_Type::EVENT_TYPE,'post_status'=>'draft','post_title'=>"Lock $i"]);
}
$id=array_shift($ids);
update_post_meta($id,'_mi_portal_edit_version',1);
$other=$ids[0];
foreach([1205,1213] as $expected){
 $cache=$GLOBALS['wp_object_cache'];
 $peer->begin_transaction();
 foreach($ids as $key)$peer->query("UPDATE wp_posts SET post_title='peer' WHERE ID=$key");
 $save=new MI_Portal_Event_Save;
 $save->begin($id,1,'draft');
 $wpdb->query("UPDATE wp_posts SET post_title='partial' WHERE ID=$id");
 if($expected===1213){
  $peer->query("SELECT ID FROM wp_posts WHERE ID=$id FOR UPDATE",MYSQLI_ASYNC);
  usleep(100000);
 }
 try{
  $wpdb->query("SELECT ID FROM wp_posts WHERE ID=$other FOR UPDATE");
  throw new LogicException('lock not exercised');
 }catch(mysqli_sql_exception $e){
  $code=$e->getCode();
  $notice=$save->failure($e);
 }
 if($expected===1213)$peer->reap_async_query();
 $peer->rollback();
 $title=$peer->query("SELECT post_title FROM wp_posts WHERE ID=$id")->fetch_row()[0];
 echo "W14 errno=$code unchanged=".(int)($title==='Lock 0')." uncertain=".(int)(strpos($notice,'incerto')!==false)."\n";
 if($code!==$expected||$title!=='Lock 0'||$cache!==$GLOBALS['wp_object_cache']||(new MI_Transaction)->active())exit(3);
}
// Run WordPress cron in a separate process while an event save holds its lease.
$hook='mi_promote_available_places';
wp_clear_scheduled_hook($hook,[$id]);
if(!wp_schedule_single_event(time()-5,$hook,[$id]))throw new Exception('schedule');
if(is_wp_error(MI_Event_Deletion::enter($id)))throw new Exception('lease');
$save=new MI_Portal_Event_Save;
$save->begin($id,1,'draft');
$wpdb->query("UPDATE wp_posts SET post_title='pending' WHERE ID=$id");
$child=proc_open(['timeout','16',PHP_BINARY,__FILE__,'cron',(string)$id],[], $pipes);
if(!is_resource($child)||proc_close($child)!==0)throw new Exception('cron failed');
$save->abort();
MI_Event_Deletion::release($id);
$key='mi_event_'.md5($wpdb->prefix.':'.$id);
if($peer->query("SELECT IS_FREE_LOCK('$key')")->fetch_row()[0]!=1||$peer->query("SELECT post_title FROM wp_posts WHERE ID=$id")->fetch_row()[0]!=='Lock 0'||(new MI_Transaction)->active())throw new Exception('cron cleanup');
echo "W14 cron deferred, rollback and lock release OK\n";

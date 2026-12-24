<?php
require getcwd().'/wp-load.php';
if(DB_NAME!=='mi_atomic59'||DB_HOST!=='127.0.0.1:33559'||DB_USER!=='lab60'||!DISABLE_WP_CRON||!WP_HTTP_BLOCK_EXTERNAL)exit(2);
wp_set_current_user(1);
function require60($x,$why){if(!$x)throw new RuntimeException($why);}
$id=(int)file_get_contents('../id60');
require60(get_post_field('post_title',$id,'raw')==='Legacy60'&&get_post_meta($id,'_mi_portal_edit_version',true)==='1','legacy');
echo "CHECK60 ".get_bloginfo('version').' '.PHP_VERSION.' '.ini_get('memory_limit').' opcache='.(int)ini_get('opcache.enable').' '.$wpdb->get_var('SELECT VERSION()')."\n";
$db=$wpdb->dbh;
$reader=new mysqli('127.0.0.1',DB_USER,DB_PASSWORD,DB_NAME,33559);
if(!isset($GLOBALS['instrument60'])){
 foreach(['commit','abort','late'] as $mode){
  $key='_mi_test60_'.$mode;
  $session=$db->thread_id;
  $save=new MI_Portal_Event_Save;
  $save->begin($id,1,'draft');
  $fired=false;
  $swap=function()use($db,&$fired){
   if($fired)return;
   $fired=true;
   require60($db->commit()&&$db->begin_transaction(),'swap');
  };
  $hook=function($mid,$post,$k)use($swap,$key){if($k===$key)$swap();};
  $late=function($sql)use($swap){if($sql==='COMMIT')$swap();return $sql;};
  if($mode==='late')add_filter('query',$late,PHP_INT_MAX);
  else add_action('added_post_meta',$hook,10,3);
  $effects=0;
  $monitor=function($q)use(&$effects,&$fired){
   if($fired&&preg_match('/^\s*(INSERT|UPDATE|DELETE|REPLACE)\b/i',$q))$effects++;
   return $q;
  };
  $side=function($v)use(&$effects,&$fired){if($fired)$effects++;return $v;};
  add_filter('query',$monitor);
  foreach(['pre_wp_mail','pre_schedule_event','pre_http_request'] as $name)add_filter($name,$side);
  $out='success';$notice='';
  try{
   add_post_meta($id,$key,'first',true);
   if($mode==='abort')throw new RuntimeException('fixture');
   $save->commit('draft');
   $save->after(false);
  }catch(Throwable $e){$notice=$save->failure($e);$out=strpos($notice,'incerto')!==false?'uncertain':'failure';}
  remove_filter('query',$monitor);
  foreach(['pre_wp_mail','pre_schedule_event','pre_http_request'] as $name)remove_filter($name,$side);
  require60(!$effects&&preg_match('/Ricarica.*verifica.*prima di riprovare/',$notice),'T15 effects or notice');
  remove_action('added_post_meta',$hook,10);
  remove_filter('query',$late,PHP_INT_MAX);
  $seen=$reader->query("SELECT COUNT(*) FROM wp_postmeta WHERE post_id=$id AND meta_key='$key'")->fetch_row()[0];
  $active=(new MI_Transaction)->active();
  echo "T15 $mode fired=".(int)$fired." same=".(int)($session===$db->thread_id)." visible=$seen outcome=$out replacement_active=".(int)$active."\n";
  require60($active&&$out==='uncertain','T15 foreign transaction');
  $db->rollback();
  require60($fired&&$session===$db->thread_id&&$seen==1,'T15 fixture');
 }
 $db->query("SET SESSION completion_type=1");
 try{(new MI_Transaction)->active();throw new LogicException('T05');}
 catch(RuntimeException $e){require60($e->getMessage()==='session','T05 wrong');}
 finally{$db->query("SET SESSION completion_type=0");}
 $real=$wpdb;
 foreach(['deny','wrong','state'] as $fault60){
  $socket=new class($db,$fault60){
   public $thread_id,$mode,$db,$server_info='8.0.46',$errno=1305,$sqlstate='42000',$error='other';
   public function __construct($db,$mode){$this->db=$db;$this->thread_id=$db->thread_id;$this->mode=$mode;}
   public function query($sql){
    if(strpos($sql,'SELECT CONNECTION_ID')===0)return $this->db->query($sql);
    if(strpos($sql,'SAVEPOINT ')===0)return $this->mode!=='deny';
    if(strpos($sql,'RELEASE SAVEPOINT ')!==0)throw new LogicException('unexpected control');
    if($this->mode==='state'){$this->error=$sql;$this->sqlstate='HY000';}
    return false;
   }
  };
  try{$GLOBALS['wpdb']=(object)['dbh'=>$socket];(new MI_Transaction)->active();throw new LogicException('T06');}
  catch(RuntimeException $e){require60($e->getMessage()==='session','T06 wrong');}
  finally{$GLOBALS['wpdb']=$real;}
 }
 echo "T05 T06 OK\n";
 $s=new MI_Portal_Event_Save;
 $s->begin($id,1,'draft');
 update_post_meta($id,'_mi_abort60','transient');
 $hit=false;
 $deny=function($sql)use(&$hit){if($sql==='ROLLBACK'){$hit=true;throw new RuntimeException('fixture');}return $sql;};
 add_filter('query',$deny);
 $message=$s->failure(new RuntimeException('fixture'));
 remove_filter('query',$deny);
 require60($hit&&strpos($message,'incerto')!==false&&!(new MI_Transaction)->active()&&!$reader->query("SELECT COUNT(*) FROM wp_postmeta WHERE post_id=$id AND meta_key='_mi_abort60'")->fetch_row()[0],'T13 rollback');
 echo "T13 rollback OK\n";
 // T09: a required parent may not silently turn into a standalone write.
 $owner=new MI_Transaction;
 $owner->control('START TRANSACTION',false,true);
 $db->rollback();
 $apply=fn($n,$parent=false)=>MI_Room_Availability::apply_inventory_change($id,'1','PREBOOKED','KNOWN',['SINGOLA'=>$n],null,$parent);
 $rows=fn()=>(int)$reader->query("SELECT COUNT(*) FROM wp_mi_rooms WHERE event_id=$id")->fetch_row()[0];
 require60(is_wp_error($apply(2,$owner))&&$rows()===0&&!$owner->active(),'T09');
 echo "T09 OK\n";
 update_post_meta($id,'_mi_options',[['code'=>'alloggio-singola','scope'=>'TICKET','name'=>'Singola','price_cents'=>8000,'max_quantity'=>1]]);
 require60(true===$apply(2)&&$rows()===2,'T08');
 $owner=new MI_Transaction;
 $owner->control('START TRANSACTION',false,true);
 $db->query("UPDATE wp_posts SET post_title='BeforeChild' WHERE ID=$id");
 $hit=false;
 $fault=function($sql)use(&$hit){if(strpos($sql,'UPDATE wp_mi_management_state SET revision = revision + 1')===0){$hit=true;throw new RuntimeException('fixture');}return $sql;};
 add_filter('query',$fault);
 $bad=$apply(3,$owner);
 remove_filter('query',$fault);
 require60($hit&&is_wp_error($bad)&&$owner->active()&&$wpdb->get_var("SELECT post_title FROM wp_posts WHERE ID=$id")==='BeforeChild'&&(int)$wpdb->get_var("SELECT COUNT(*) FROM wp_mi_rooms WHERE event_id=$id")===2,'T12');
 $owner->control('ROLLBACK',true,false);
 require60($rows()===2&&$reader->query("SELECT post_title FROM wp_posts WHERE ID=$id")->fetch_row()[0]==='Legacy60','T12 rollback');
 echo "T12 OK\n";
 foreach(['ROLLBACK TO SAVEPOINT','RELEASE SAVEPOINT'] as $target){
  $owner=new MI_Transaction;
  $owner->control('START TRANSACTION',false,true);
  $hit=false;
  $block=function($sql)use($target,&$hit){
   if(!$hit&&strpos($sql,$target.' mi_inventory_')===0){$hit=true;throw new RuntimeException('fixture');}
   if($target==='ROLLBACK TO SAVEPOINT'&&strpos($sql,'UPDATE wp_mi_management_state SET revision = revision + 1')===0)throw new RuntimeException('fixture');
   return $sql;
  };
  add_filter('query',$block);
  $error=$apply(3,$owner);
  remove_filter('query',$block);
  require60($hit&&is_wp_error($error)&&$error->get_error_code()==='mi_room_uncertain'&&$owner->active(),'T13 '.$target);
  $owner->control('ROLLBACK',true,false);
  require60(!$owner->active()&&$rows()===2,'T13 cleanup');
  echo "T13 $target OK\n";
 }
 $method=new ReflectionMethod('MI_Management_Service','rooms');
 $method->setAccessible(true);
 $version=hash('sha256',wp_json_encode($method->invoke(null,$id)));
 $key='wp_1_'.wp_generate_uuid4();
 $do=fn($n)=>MI_Management_Service::save_event_room($id,'room_save',['inventory'=>['SINGOLA'=>$n]],$version,$key);
 $state=fn()=>[$rows(),$reader->query("SELECT * FROM wp_mi_management_state WHERE event_id=$id")->fetch_assoc(),$reader->query("SELECT COUNT(*) FROM wp_mi_management_requests WHERE event_id=$id")->fetch_row()[0],$reader->query("SELECT meta_key,meta_value FROM wp_postmeta WHERE post_id=$id ORDER BY meta_id")->fetch_all()];
 $before=$state();$hit=false;
 $fault=function($sql)use(&$hit){if(strpos($sql,'INSERT INTO')===0&&strpos($sql,'mi_management_requests')!==false){$hit=true;throw new RuntimeException('fixture');}return $sql;};
 add_filter('query',$fault);
 $bad=$do(3);
 remove_filter('query',$fault);
 require60($hit&&is_wp_error($bad)&&$state()===$before&&!$owner->active(),'W06');
 echo "W06 OK\n";
 $ok=$do(3);$after=$state();
 $again=$do(3);$conflict=$do(4);
 require60(!is_wp_error($ok)&&!empty($ok['saved'])&&$rows()===3&&!is_wp_error($again)&&!empty($again['replayed'])&&!is_wp_error($conflict)&&!empty($conflict['rejected'])&&$state()===$after&&!$owner->active(),'W07');
 echo "W06 W07 OK\n";
 return;
}
function questions60($db){return (int)$db->query("SHOW SESSION STATUS LIKE 'Questions'")->fetch_row()[1];}
function quant60($a,$p){sort($a);return round($a[(int)ceil(count($a)*$p)-1],3);}
echo "CLIENT60 ".mysqli_get_client_info()."\n";
foreach([MYSQLI_REPORT_OFF,MYSQLI_REPORT_ERROR,MYSQLI_REPORT_STRICT,MYSQLI_REPORT_ERROR|MYSQLI_REPORT_STRICT] as $flags){
 mysqli_report($flags);
 $guard=new MI_Transaction;
 $guard->expect(false);
 $db->begin_transaction();
 $guard->expect(true);
 $db->rollback();
 $guard->expect(false);
 echo "REPORT60 flags=$flags OK\n";
}
mysqli_report(MYSQLI_REPORT_OFF);
foreach(['commit','abort','inventory','nested'] as $mode){
 $ownerTimes=$times=$totals=$counts=$errors=$direct=[];
 for($i=0;$i<32;$i++){
  $q=questions60($db);
  $n=$wpdb->num_queries;
  $GLOBALS['metrics60']=[0,0,0,0];
  if($mode!=='inventory'){
   $save=new MI_Portal_Event_Save;
   $save->begin($id,1,'draft');
   update_post_meta($id,'_mi_probe60',$mode.$i);
  }
  if(in_array($mode,['inventory','nested'],true)){
   $r=MI_Room_Availability::apply_inventory_change($id,'1','PREBOOKED','KNOWN',['SINGOLA'=>2],null,$mode==='nested'?$save->inventory_parent():false);
   require60($r===true,'inventory');
  }
  if($mode==='abort')$save->abort();
  elseif($mode!=='inventory'){$save->commit('draft');$save->after(false);}
  $total=questions60($db)-$q-1;
  if($i<2)continue;
  [$count,$ns,$err]=$GLOBALS['metrics60'];
  $ownerTimes[]=$GLOBALS['metrics60'][3]/1e6;$times[]=$ns/1e6;$counts[]=$count;$errors[]=$err;$totals[]=$total;$direct[]=$total-($wpdb->num_queries-$n);
 }
 echo "PROBE60 $mode n=30 counts=".json_encode(array_map('array_values',array_map('array_unique',[$counts,$errors,$direct])))." total=".min($totals).'-'.max($totals)." p50=".quant60($times,.5)." p95=".quant60($times,.95)." renew50=".quant60($ownerTimes,.5)." renew95=".quant60($ownerTimes,.95)."\n";
}

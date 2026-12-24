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
  $out='success';
  try{
   add_post_meta($id,$key,'first',true);
   if($mode==='abort')throw new RuntimeException('fixture');
   $save->commit('draft');
   $save->after(false);
  }catch(Throwable $e){$out=strpos($save->failure($e),'incerto')!==false?'uncertain':'failure';}
  remove_action('added_post_meta',$hook,10);
  remove_filter('query',$late,PHP_INT_MAX);
  $seen=$reader->query("SELECT COUNT(*) FROM wp_postmeta WHERE post_id=$id AND meta_key='$key'")->fetch_row()[0];
  $active=(new MI_Transaction)->active();
  echo "T15 $mode fired=".(int)$fired." same=".(int)($session===$db->thread_id)." visible=$seen outcome=$out replacement_active=".(int)$active."\n";
  if($active)$db->rollback();
  require60($fired&&$session===$db->thread_id&&$seen==1,'T15 fixture');
 }
 return;
}
function questions60($db){return (int)$db->query("SHOW SESSION STATUS LIKE 'Questions'")->fetch_row()[1];}
function quant60($a,$p){sort($a);return round($a[(int)ceil(count($a)*$p)-1],3);}
foreach([MYSQLI_REPORT_OFF,MYSQLI_REPORT_ERROR,MYSQLI_REPORT_ERROR|MYSQLI_REPORT_STRICT] as $flags){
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
 $times=$totals=$counts=$errors=$direct=[];
 for($i=0;$i<32;$i++){
  $q=questions60($db);
  $n=$wpdb->num_queries;
  $GLOBALS['metrics60']=[0,0,0];
  if($mode!=='inventory'){
   $save=new MI_Portal_Event_Save;
   $save->begin($id,1,'draft');
   update_post_meta($id,'_mi_probe60',$mode.$i);
  }
  if(in_array($mode,['inventory','nested'],true)){
   $r=MI_Room_Availability::apply_inventory_change($id,'1','PREBOOKED','KNOWN',['SINGOLA'=>2]);
   require60($r===true,'inventory');
  }
  if($mode==='abort')$save->abort();
  elseif($mode!=='inventory'){$save->commit('draft');$save->after(false);}
  $total=questions60($db)-$q-1;
  if($i<2)continue;
  [$count,$ns,$err]=$GLOBALS['metrics60'];
  $times[]=$ns/1e6;$counts[]=$count;$errors[]=$err;$totals[]=$total;$direct[]=$total-($wpdb->num_queries-$n);
 }
 echo "PROBE60 $mode n=30 counts=".json_encode(array_map('array_values',array_map('array_unique',[$counts,$errors,$direct])))." total=".min($totals).'-'.max($totals)." p50=".quant60($times,.5)." p95=".quant60($times,.95)."\n";
}

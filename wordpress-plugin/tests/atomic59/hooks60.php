<?php
if(!defined('ABSPATH')||DB_NAME!=='mi_atomic59'||DB_HOST!=='127.0.0.1:33559'||getenv('GITHUB_ACTIONS')!=='true')exit;
$action60=sanitize_key($_POST['mi_portal_action']??'');
if(!in_array($action60,['create_event','update_event','publish_event_portal'],true)&&PHP_SAPI!=='cli')return;
if(!$action60&&PHP_SAPI==='cli'&&!in_array(basename($_SERVER['SCRIPT_FILENAME']),['pub.php','functional.php','preflight60.php'],true))return;
if(!$action60)$action60=basename($_SERVER['SCRIPT_FILENAME']);
if(!empty($_POST['copy_event_id']))$action60='copy';
$hooks60=[];$tx60=false;
add_action('all',static function($tag,...$args)use(&$hooks60,&$tx60){
 if($tag==='query'){
  $q=trim($args[0]??'');
  if($q==='START TRANSACTION')$tx60=true;
  if($tx60&&preg_match('/^(START TRANSACTION|COMMIT|ROLLBACK|SET AUTOCOMMIT|CREATE|ALTER|DROP|TRUNCATE|LOCK TABLES|UNLOCK TABLES|RENAME|BEGIN)\b/i',$q,$m)){
   $stack=[];
   foreach(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,16) as $f)if(strpos($f['class']??'','MI_')===0)$stack[]=$f['class'].'::'.$f['function'];
   $hooks60['control'][strtoupper($m[1]).' '.implode('/',$stack)]=1;
   if(in_array($q,['COMMIT','ROLLBACK'],true))$tx60=false;
  }
 }
 if(!isset($hooks60['hooks'][$tag]))$hooks60['hooks'][$tag]=1;
 if(!$tx60)return;
 foreach(($GLOBALS['wp_filter'][$tag]->callbacks??[]) as $group)foreach($group as $entry){
  $fn=$entry['function'];
  if(is_array($fn))$fn=(is_object($fn[0])?get_class($fn[0]):$fn[0]).'::'.$fn[1];
  if(is_string($fn)&&strpos($fn,'MI_')===0)$hooks60['internal'][$tag.' '.$fn]=1;
 }
},-999,99);
register_shutdown_function(static function()use(&$hooks60,$action60){
 file_put_contents(getenv('RUNNER_TEMP').'/trace60',json_encode([$action60,$hooks60])."\n",FILE_APPEND|LOCK_EX);
});
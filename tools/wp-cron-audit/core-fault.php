<?php
// Solo CLI, clone usa e getta, rete isolata, nessun servizio esterno configurato.
if ( PHP_SAPI !== 'cli' || $argc !== 3 || getenv('MI_CRON_SANDBOX') !== 'solo-dati-sintetici' ) exit(2);
$root = realpath($argv[1]);
if (!$root || !is_file($root.'/wp-cron.php') || !is_file($root.'/.mi-cron-sandbox')) exit(3);
$cases = [
    'scadenze'=>['mi_expire_registrations','mi_five_minutes',[
        ['MI_Registration_Service','expire_due_registrations',10],
        ['MI_Registration_Service','expire_due_waitlist_offers',20],
        ['MI_Travel','tick',30], ['MI_Automatic_Reminder','scan',30]]],
    'code'=>['mi_sync_workspace_pending','mi_five_minutes',[
        ['MI_Registration_Service','sync_pending_workspace',10],
        ['MI_Group_Contacts','sync',20],['MI_Spedizione_Email','spedisci_coda',30]]],
    'giorno'=>['mi_pulisci_bozze_cestinate','daily',[
        ['MI_Portal','purge_trashed_drafts',10],['MI_Portal','archive_completed_event_sheets',20],
        ['MI_Email_Jobs','cleanup',30]]],
];
if(!isset($cases[$argv[2]]))exit(4);
[$hook,$freq,$callbacks]=$cases[$argv[2]];
$http=$mail=0;
$done=false;
register_shutdown_function(static function()use(&$done){
    if(!$done){fwrite(STDERR,json_encode(['fail'=>'incomplete','loaded'=>function_exists('did_action')?did_action('wp_loaded'):null,'cron'=>defined('DOING_CRON'),'last'=>error_get_last()])."\n");exit(9);}
});
function mi_test_filter($name,$fn){
    $GLOBALS['wp_filter'][$name][PHP_INT_MAX][]=['function'=>$fn,'accepted_args'=>1];
}
mi_test_filter('pre_wp_mail',static function($v)use(&$mail){++$mail;return false;});
mi_test_filter('pre_http_request',static function($v)use(&$http){++$http;return new WP_Error('offline','Offline');});
mi_test_filter('wp_loaded',static function()use($hook,$freq,$callbacks,&$done,&$http,&$mail){
    if(!wp_doing_cron() || !defined('DISABLE_WP_CRON') || !DISABLE_WP_CRON ||
       wp_get_environment_type()!=='local'||DB_NAME!=='mi_cron_test'||
       !in_array(DB_HOST,['localhost','127.0.0.1','127.0.0.1:33553'],true)||is_multisite()||
       wp_using_ext_object_cache()||get_transient('doing_cron'))exit(5);
    foreach($callbacks as [$c,$m,$priority]){
        if(!is_callable([$c,$m])||has_action($hook,[$c,$m])!==$priority)throw new Exception($c.'::'.$m);
    }
    if(wp_get_schedule($hook)!==$freq)throw new Exception('Calendario iniziale');
    global $wpdb;
    $metric=['start'=>hrtime(true),'queries'=>$wpdb->num_queries];
    add_action($hook,static function()use(&$metric,$wpdb){
      $metric=['start'=>hrtime(true),'queries'=>$wpdb->num_queries,'sql'=>$GLOBALS['mi_sql_metrics']??['lock_ms'=>0,'locks'=>0]];
    },PHP_INT_MIN);
    add_action($hook,static function()use(&$metric,$wpdb){
      $metric=['ms'=>(hrtime(true)-$metric['start'])/1e6,'queries'=>$wpdb->num_queries-$metric['queries'],'lock_ms'=>($GLOBALS['mi_sql_metrics']['lock_ms']??0)-($metric['sql']['lock_ms']??0),'locks'=>($GLOBALS['mi_sql_metrics']['locks']??0)-($metric['sql']['locks']??0)];
      $GLOBALS['mi_bench']=$metric;
    },PHP_INT_MAX-1);
    if (getenv('MI_TEST_FAIL_TRAVEL') && $hook === 'mi_expire_registrations') {
      $fault=static function($sql){if (trim($sql)==='START TRANSACTION') throw new RuntimeException('synthetic travel fault'); return $sql;};
      add_action($hook,static function()use($fault){add_filter('query',$fault,PHP_INT_MAX);},29);
      add_action($hook,static function()use($fault){remove_filter('query',$fault,PHP_INT_MAX);},31);
    }
    if (getenv('MI_TEST_SCAN_MODE') && $hook === 'mi_expire_registrations') {
      $mode=getenv('MI_TEST_SCAN_MODE'); $injected=false;
      $probe=static function($sql)use($mode,&$injected){
        if (!$injected && $mode==='slow' && str_contains($sql,'mi_registrations') && str_contains($sql,'FOR UPDATE')) {
          $injected=true; usleep(12100000);
        }
        if (!$injected && $mode==='read-error' && str_contains($sql,'SELECT id FROM') && str_contains($sql,'PENDING_PAYMENT') && str_contains($sql,'ORDER BY id LIMIT 50')) {
          $injected=true; return 'SELECT missing_column FROM wp_mi_registrations';
        }
        return $sql;
      };
      add_action($hook,static function()use($probe){add_filter('query',$probe,PHP_INT_MAX);},9);
      add_action($hook,static function()use($probe,&$injected){remove_filter('query',$probe,PHP_INT_MAX);$GLOBALS['mi_injected']=$injected;},11);
    }
    $ts=time()-1801;
    $clear=wp_clear_scheduled_hook($hook,[],true);
    if(is_wp_error($clear)||$clear!==1||true!==wp_schedule_event($ts,$freq,$hook,[],true))exit(6);
    add_filter('pre_get_ready_cron_jobs',static function()use($ts,$hook){
        $list=_get_cron_array();
        $one=$list[$ts][$hook]??[];
        if(count($one)!==1||reset($one)['args']!==[])exit(7);
        return [$ts=>[$hook=>$one]];
    },PHP_INT_MAX);
    add_action($hook,static function()use($ts,$hook,$freq,&$done,&$http,&$mail){
        $next=wp_next_scheduled($hook);
        if(did_action($hook)!==1||$next<=time()||wp_get_schedule($hook)!==$freq||
            wp_get_scheduled_event($hook,[],$ts)!==false)exit(8);
        $done=true;
        register_shutdown_function(static function()use($hook,$next,&$http,&$mail){
            if(get_transient('doing_cron')||error_get_last() && (error_get_last()['type'] & (E_ERROR|E_PARSE|E_COMPILE_ERROR|E_USER_ERROR)))exit(10);
            echo json_encode(['dispatch'=>'OK','hook'=>$hook,'next'=>$next,'http_blocked'=>$http,'mail_blocked'=>$mail,
                 'cursor'=>get_option('mi_payment_expiry_cursor',0),'metric'=>$GLOBALS['mi_bench']??null])."\n";
        });
    },PHP_INT_MAX);
});
require $root.'/wp-cron.php';

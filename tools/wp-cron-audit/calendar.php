<?php
$_SERVER['HTTP_HOST']='127.0.0.1:39558'; $_SERVER['REQUEST_METHOD']='GET';
require __DIR__.'/wp/wp-load.php';
if(DB_NAME!=='mi_cron_test'||DB_HOST!=='127.0.0.1:33553'||wp_get_environment_type()!=='local')exit(3);
function check_cron($ok,$label){if(!$ok)throw new RuntimeException($label);echo "OK $label\n";}
$m=new ReflectionMethod('MI_Activator','ensure_schedule');
$rec=['mi_sync_workspace_pending'=>'mi_five_minutes','mi_expire_registrations'=>'mi_five_minutes','mi_pulisci_bozze_cestinate'=>'daily'];
foreach($rec as $h=>$f)wp_clear_scheduled_hook($h);
$m->invoke(null); $m->invoke(null);
foreach($rec as $h=>$f)check_cron(wp_get_schedule($h)===$f && wp_next_scheduled($h)!==false,"01 $h");
foreach($rec as $h=>$f){wp_clear_scheduled_hook($h);wp_schedule_event(time()+600,'hourly',$h);}
$m->invoke(null);
foreach($rec as $h=>$f)check_cron(wp_get_schedule($h)===$f,"02 $h");
$single=['mi_avvia_comunicazione_programmata'=>[1],'mi_prepare_email_banner'=>['https://example.invalid/banner.png'],
'mi_promote_available_places'=>[91],'mi_sync_workspace_registration'=>[1],'mi_spedisci_email_in_coda'=>[],
'mi_prepara_comunicazioni'=>[],'mi_web_push_registration'=>[1,1,[]],
'mi_riprova_notifica_pubblicazione'=>[91,1],'mi_organizza_fogli_evento'=>[],'mi_refresh_event_sheet'=>[91],'mi_sync_workspace_event'=>[91]];
foreach($single as $h=>$a)wp_schedule_single_event(time()+3600,$h,$a);
$before=(int)$wpdb->get_var('SELECT COUNT(*) FROM wp_mi_registrations');
MI_Activator::deactivate();
foreach(array_merge(array_keys($rec),array_keys($single)) as $h)check_cron(!wp_get_scheduled_event($h,$single[$h]??[]) , "03 $h");
check_cron($before===(int)$wpdb->get_var('SELECT COUNT(*) FROM wp_mi_registrations'),'03 dati conservati');
$m->invoke(null);
foreach($rec as $h=>$f)wp_clear_scheduled_hook($h);
add_filter('pre_schedule_event','__return_false',PHP_INT_MAX);
$m->invoke(null);
foreach($rec as $h=>$f)check_cron(!wp_next_scheduled($h),"07 rifiuto $h");
remove_filter('pre_schedule_event','__return_false',PHP_INT_MAX);
$m->invoke(null);
foreach($rec as $h=>$f)check_cron(wp_get_schedule($h)===$f,"07 recupero $h");

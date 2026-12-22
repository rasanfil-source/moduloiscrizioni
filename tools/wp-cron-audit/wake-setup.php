<?php
$_SERVER['HTTP_HOST']='127.0.0.1:39558'; $_SERVER['REQUEST_METHOD']='GET';
require __DIR__.'/wp/wp-load.php';
if(DB_NAME!=='mi_cron_test'||DB_HOST!=='127.0.0.1:33553'||wp_get_environment_type()!=='local')exit(3);
delete_transient('doing_cron');wp_clear_scheduled_hook('mi_pulisci_bozze_cestinate');
if(!wp_schedule_event(time()-1,'daily','mi_pulisci_bozze_cestinate'))exit(4);

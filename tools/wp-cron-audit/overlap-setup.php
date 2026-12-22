<?php
$_SERVER['HTTP_HOST']='127.0.0.1:39558'; $_SERVER['REQUEST_METHOD']='GET';
require __DIR__.'/wp/wp-load.php';
if(DB_NAME!=='mi_cron_test'||DB_HOST!=='127.0.0.1:33553'||wp_get_environment_type()!=='local')exit(3);
wp_clear_scheduled_hook('mi_expire_registrations');
if(!wp_schedule_event(time()-1,'mi_five_minutes','mi_expire_registrations'))exit(4);

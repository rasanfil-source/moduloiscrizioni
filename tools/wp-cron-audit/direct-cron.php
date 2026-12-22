<?php
if(getenv('MI_CRON_SANDBOX')!=='solo-dati-sintetici'||!is_file(__DIR__.'/wp/.mi-cron-sandbox'))exit(2);
$_SERVER['HTTP_HOST']='127.0.0.1:39558'; $_SERVER['REQUEST_METHOD']='GET';
require __DIR__.'/wp/wp-cron.php';

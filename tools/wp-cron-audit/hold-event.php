<?php
if(getenv('MI_CRON_SANDBOX')!=='solo-dati-sintetici')exit(2);
$db=new mysqli('127.0.0.1','root','','mi_cron_test',33553);
$name='mi_event_'.md5('wp_:91');
$r=$db->query("SELECT GET_LOCK('".$name."',0) v")->fetch_assoc();
if($r['v']!=1)exit(3);
file_put_contents(__DIR__.'/held','1');
for($i=0;$i<600&&!file_exists(__DIR__.'/release');$i++)usleep(100000);
$db->query("SELECT RELEASE_LOCK('".$name."')");

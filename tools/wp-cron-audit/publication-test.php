<?php
$_SERVER['HTTP_HOST']='127.0.0.1:39558'; $_SERVER['REQUEST_METHOD']='GET';
require __DIR__.'/wp/wp-load.php';
if(DB_NAME!=='mi_cron_test'||DB_HOST!=='127.0.0.1:33553'||wp_get_environment_type()!=='local')exit(3);
function check_x($v,$label){if(!$v)throw new RuntimeException($label);echo "OK $label\n";}
update_post_meta(91,'_mi_publication_notification_pending','1');
wp_clear_scheduled_hook('mi_riprova_notifica_pubblicazione',[91,2]);
wp_clear_scheduled_hook('mi_riprova_notifica_pubblicazione',[91,3]);
$fail=static function($sql){if(str_starts_with(ltrim($sql),'INSERT')&&str_contains($sql,'mi_email_outbox'))return 'INSERT INTO wp_missing_cron_test VALUES (1)';return $sql;};
add_filter('query',$fail,PHP_INT_MAX);
try{
 MI_Spedizione_Email::riprova_pubblicazione(91,1);
 check_x(($n=wp_next_scheduled('mi_riprova_notifica_pubblicazione',[91,2])) && $n>=time()+299,'28 secondo tentativo');
 MI_Spedizione_Email::riprova_pubblicazione(91,2);
 check_x((bool)wp_next_scheduled('mi_riprova_notifica_pubblicazione',[91,3]),'28 terzo tentativo');
 MI_Spedizione_Email::riprova_pubblicazione(91,3);
 check_x(!wp_next_scheduled('mi_riprova_notifica_pubblicazione',[91,4]) && get_post_meta(91,'_mi_publication_notification_pending',true),'28 limite e stato conservato');
}finally{remove_filter('query',$fail,PHP_INT_MAX);}
$url='https://example.invalid/missing.png';
$result=MI_Modello_Email::optimized_banner_url($url,true);
check_x($result===$url && wp_next_scheduled('mi_prepare_email_banner',[$url]),'28 banner mancante rinviato');

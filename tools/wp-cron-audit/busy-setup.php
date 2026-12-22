<?php
$_SERVER['HTTP_HOST']='127.0.0.1:39558'; $_SERVER['REQUEST_METHOD']='GET';
require __DIR__.'/wp/wp-load.php';
if(DB_NAME!=='mi_cron_test'||DB_HOST!=='127.0.0.1:33553'||wp_get_environment_type()!=='local')exit(3);
$wpdb->query("UPDATE wp_mi_registrations SET expires_at=UTC_TIMESTAMP()+INTERVAL 3 DAY WHERE status='PENDING_PAYMENT'");
$wpdb->query("UPDATE wp_mi_registrations SET expires_at=UTC_TIMESTAMP()-INTERVAL 1 SECOND WHERE event_id=91 AND status='PENDING_PAYMENT' ORDER BY id LIMIT 50");
$wpdb->query("UPDATE wp_mi_registrations SET expires_at=UTC_TIMESTAMP()-INTERVAL 1 SECOND WHERE event_id=92 AND status='PENDING_PAYMENT' ORDER BY id LIMIT 1");

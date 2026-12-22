<?php
$_SERVER['HTTP_HOST']='127.0.0.1:39558'; $_SERVER['REQUEST_METHOD']='GET';
require __DIR__.'/wp/wp-load.php';
if(DB_NAME!=='mi_cron_test'||DB_HOST!=='127.0.0.1:33553'||wp_get_environment_type()!=='local')exit(3);
global $wpdb;
if(($argv[1]??'')==='setup'){
 update_post_meta(91,'_mi_payment_deadline_at','2000-01-01T00:00');
 update_post_meta(91,'_mi_event_starts_at',wp_date('Y-m-d\TH:i',time()+30*DAY_IN_SECONDS));
 $wpdb->query("UPDATE wp_mi_registrations SET status='WAITLIST_OFFERED',waitlist_offer_expires_at=UTC_TIMESTAMP()+INTERVAL 3 DAY WHERE event_id=91 AND status='PENDING_PAYMENT' LIMIT 201");
 update_option('mi_waitlist_expiry_cursor',0,false);
}
echo wp_json_encode(['offers'=>(int)$wpdb->get_var("SELECT COUNT(*) FROM wp_mi_registrations WHERE event_id=91 AND status='WAITLIST_OFFERED'"),'expired'=>(int)$wpdb->get_var("SELECT COUNT(*) FROM wp_mi_registrations WHERE event_id=91 AND status='EXPIRED'"),'cursor'=>(int)get_option('mi_waitlist_expiry_cursor',0)])."\n";

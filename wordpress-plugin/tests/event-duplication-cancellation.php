<?php
define('ABSPATH', __DIR__);
class WP_Error { function __construct(public $code, public $message) {} }
function is_wp_error($v) { return $v instanceof WP_Error; }
function current_user_can(...$args) { return true; }
function get_current_user_id() { return 7; }
function wp_slash($v) { return $v; }
function maybe_unserialize($v) { return $v; }
function get_post($id) { return $GLOBALS['posts'][$id] ?? null; }
function get_post_meta($id) { return array_map(fn($v) => [$v], $GLOBALS['meta'][$id] ?? []); }
function add_post_meta($id, $key, $value, $unique = false) { $GLOBALS['meta'][$id][$key] = $value; return true; }
function wp_insert_post($data, $error = false) { $GLOBALS['posts'][43] = (object)($data + ['ID' => 43]); return 43; }
class MI_Event_Post_Type { const EVENT_TYPE = 'mi_event'; }
class MI_Access { static function can_access_event($id) { return true; } }
class MI_Event_Deletion {
    public static $held = false;
    static function enter($id) { self::$held = true; return true; }
    static function has_lease($id) { return self::$held; }
    static function release($id) { self::$held = false; }
}
class DuplicateDB {
    public $prefix = 'wp_', $posts = 'wp_posts', $postmeta = 'wp_postmeta';
    function prepare($sql, ...$args) { return $sql; }
    function get_var($sql) { return str_contains($sql, 'GET_LOCK') || str_contains($sql, 'RELEASE_LOCK') ? '1' : null; }
}
$wpdb = new DuplicateDB();
$posts = [42 => (object)['ID' => 42, 'post_type' => 'mi_event', 'post_status' => 'draft', 'post_title' => 'Evento annullato sintetico', 'post_content' => '', 'post_excerpt' => '', 'menu_order' => 0, 'comment_status' => 'closed', 'ping_status' => 'closed']];
$meta = [42 => ['_mi_capacity' => 10, '_mi_event_cancelled_at' => '2026-09-29 12:00:00', '_mi_event_cancellation_reason' => 'Prova', '_mi_event_cancellation_job' => ['reason' => 'Prova', 'recipients' => [['order_code' => 'TEST-OLD']]]]];
$meta[42] += ['_mi_event_starts_at'=>'2026-12-01T10:00','_mi_event_ends_at'=>'2026-12-01T18:00','_mi_registration_opens_at'=>'2026-11-01T10:00','_mi_registration_closes_at'=>'2026-11-30T10:00','_mi_registration_timestamps'=>['old'],'_mi_travel'=>['enabled'=>true,'deadline'=>'2026-11-30T09:00','price_cents'=>500,'instructions'=>'Partenza da Roma']];
$meta[42] += array_fill_keys(['_mi_payment_deadline_at', '_mi_full_payment_deadline_at', '_mi_deposit_deadline_at', '_mi_balance_deadline_at'], '2026-10-10T12:00');
$original = $meta[42];
require __DIR__ . '/../modulo-iscrizioni/includes/class-mi-event-duplicator.php';
$copy = MI_Event_Duplicator::duplicate(42, '12345678-1234-4234-8234-123456789abc');
if (MI_Event_Deletion::$held) throw new RuntimeException('Lock trattenuto dopo la copia');
MI_Event_Deletion::enter(42);
if (!is_wp_error(MI_Event_Duplicator::duplicate(42, 'invalid')) || !MI_Event_Deletion::$held) throw new RuntimeException('Lock esterno perso');
MI_Event_Deletion::release(42);
if (!is_wp_error(MI_Event_Duplicator::duplicate(42, 'invalid')) || MI_Event_Deletion::$held) throw new RuntimeException('Lock trattenuto dopo errore');
if ($copy !== 43 || $posts[43]->post_status !== 'draft' || $meta[43]['_mi_capacity'] !== 10 || $meta[42] !== $original) throw new RuntimeException('Copy or source configuration changed unexpectedly');
foreach (['_mi_event_cancelled_at', '_mi_event_cancellation_reason', '_mi_event_cancellation_job'] as $key) {
    if (isset($meta[43][$key])) throw new RuntimeException('Copied cancellation state: ' . $key);
}
if ($meta[43]['_mi_privacy_consent_id'] !== 'privacy-43') throw new RuntimeException('Copied consent identity');
foreach (['_mi_event_starts_at','_mi_event_ends_at','_mi_registration_opens_at','_mi_registration_closes_at','_mi_registration_timestamps', '_mi_payment_deadline_at', '_mi_full_payment_deadline_at', '_mi_deposit_deadline_at', '_mi_balance_deadline_at'] as $key) if (isset($meta[43][$key])) throw new RuntimeException('Old date copied: '.$key);
$expected_travel = $original['_mi_travel']; $expected_travel['deadline']='';
if ($meta[43]['_mi_travel'] !== $expected_travel) throw new RuntimeException('Travel settings lost or deadline retained');
echo "PASS: cancelled event duplicates retain configuration and new consent IDs, without cancellation state; source remains intact.\n";

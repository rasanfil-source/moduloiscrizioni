<?php
// Profilazione dettagliata cache HIT vs MISS, base64/gzuncompress/json_decode (nessuna modifica al plugin).
if (PHP_SAPI !== 'cli' || $argc < 4) {
    fwrite(STDERR, "Usage: php profile_cache.php <wp-root> <version> <size>\n");
    exit(64);
}
$wpRoot  = $argv[1];
$version = $argv[2];
$size    = (int)$argv[3];

if (!defined('DISABLE_WP_CRON')) define('DISABLE_WP_CRON', true);
if (!defined('WP_HTTP_BLOCK_EXTERNAL')) define('WP_HTTP_BLOCK_EXTERNAL', true);
if (!defined('SAVEQUERIES')) define('SAVEQUERIES', true);
$_SERVER['HTTP_HOST']   = '127.0.0.1';
$_SERVER['REQUEST_URI'] = '/?mi_portal=1';
$_SERVER['HTTPS']       = 'off';

require_once $wpRoot . '/wp-load.php';
add_filter('pre_wp_mail', '__return_true', PHP_INT_MAX);
add_filter('pre_http_request', static function () { return new WP_Error('offline', 'offline'); }, PHP_INT_MAX);

global $wpdb;
$admin = get_user_by('login', 'lab');
wp_set_current_user($admin ? (int)$admin->ID : 1);

$event_id = (int)$wpdb->get_var("SELECT ID FROM {$wpdb->posts} WHERE post_type='" . MI_Event_Post_Type::EVENT_TYPE . "' AND post_status='publish' ORDER BY ID DESC LIMIT 1");
if (!$event_id) {
    fwrite(STDERR, "PRECONDITION FAIL: missing event_id\n");
    exit(67);
}
$context = ['status' => '', 'query' => '', 'sort' => 'created_at'];
$tkey = 'mi_read_267_' . $event_id;

// 1. Forced MISS
delete_transient($tkey);
$wpdb->queries = [];
$t0 = hrtime(true);
$pageMiss = MI_Management_Service::page($event_id, $context, 0, 30);
$missMs = (hrtime(true) - $t0) / 1e6;
$missQ = count((array)$wpdb->queries);

// 2. Forced HIT (same process, transient just populated or populated now)
$wpdb->queries = [];
$t0 = hrtime(true);
$pageHit = MI_Management_Service::page($event_id, $context, 0, 30);
$hitMs = (hrtime(true) - $t0) / 1e6;
$hitQ = count((array)$wpdb->queries);

// 3. Detailed transient breakdown
$raw = get_transient($tkey);
$breakdown = ['present' => is_array($raw)];
if (is_array($raw) && isset($raw['data']) && is_string($raw['data'])) {
    $breakdown['serialized_bytes'] = strlen(serialize($raw));
    $breakdown['b64_bytes'] = strlen($raw['data']);

    $t0 = hrtime(true);
    $comp = base64_decode($raw['data'], true);
    $breakdown['base64_decode_ms'] = round((hrtime(true) - $t0) / 1e6, 3);
    $breakdown['compressed_bytes'] = is_string($comp) ? strlen($comp) : 0;

    $t0 = hrtime(true);
    $json = is_string($comp) ? gzuncompress($comp, 32000000) : false;
    $breakdown['gzuncompress_ms'] = round((hrtime(true) - $t0) / 1e6, 3);
    $breakdown['json_bytes'] = is_string($json) ? strlen($json) : 0;

    gc_collect_cycles();
    $m0 = memory_get_usage(false);
    $t0 = hrtime(true);
    $decoded = is_string($json) ? json_decode($json, true) : null;
    $breakdown['json_decode_ms'] = round((hrtime(true) - $t0) / 1e6, 3);
    $breakdown['decoded_mem_delta_kb'] = (int)round((memory_get_usage(false) - $m0) / 1024);
    unset($decoded, $json, $comp);
}

// 4. Measure state() directly
$t0 = hrtime(true);
$wpdb->queries = [];
$st = MI_Event_Read_Cache::state($event_id);
$stateMs = (hrtime(true) - $t0) / 1e6;
$stateQ = count((array)$wpdb->queries);

echo json_encode([
    'version'   => $version,
    'size'      => $size,
    'miss_ms'   => round($missMs, 3),
    'miss_q'    => $missQ,
    'hit_ms'    => round($hitMs, 3),
    'hit_q'     => $hitQ,
    'state_ms'  => round($stateMs, 3),
    'state_q'   => $stateQ,
    'breakdown' => $breakdown,
], JSON_PRETTY_PRINT) . PHP_EOL;

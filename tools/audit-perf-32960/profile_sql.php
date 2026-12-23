<?php
// Profilazione SQL, EXPLAIN e memoria incrementale (nessuna modifica ai sorgenti del plugin).
if (PHP_SAPI !== 'cli' || $argc < 4) {
    fwrite(STDERR, "Usage: php profile_sql.php <wp-root> <version> <size>\n");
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
$reg_id   = (int)$wpdb->get_var("SELECT id FROM {$wpdb->prefix}mi_registrations WHERE event_id={$event_id} ORDER BY id ASC LIMIT 1");
if (!$event_id || !$reg_id) {
    fwrite(STDERR, "PRECONDITION FAIL: missing event_id or reg_id\n");
    exit(67);
}

$normalize = static function (string $sql): string {
    $s = preg_replace('/\s+/', ' ', trim($sql));
    $s = preg_replace("/'[^']*'/", "'?'", $s);
    $s = preg_replace('/\b\d+\b/', '?', $s);
    return $s;
};

$context = ['status' => '', 'query' => '', 'sort' => 'created_at'];
$ops = [
    'L01_list_page_1' => static fn() => MI_Management_Service::page($event_id, $context, 0, 30),
    'L02_event_summary' => static fn() => MI_Management_Service::summary($event_id),
    'L03_detail' => static fn() => MI_Management_Service::detail($reg_id),
    'C01_room_snapshot' => static fn() => MI_Room_Availability::snapshot($event_id, false),
];

$report = ['version' => $version, 'size' => $size, 'wp_base_mem_kb' => (int)round(memory_get_usage(false) / 1024), 'ops' => []];
$explain_targets = [];

foreach ($ops as $name => $fn) {
    $fn(); // warmup
    gc_collect_cycles();
    $mem_before = memory_get_usage(false);
    $wpdb->queries = [];
    $t0 = hrtime(true);
    $res = $fn();
    $ms = (hrtime(true) - $t0) / 1e6;
    $mem_after = memory_get_usage(false);

    $fingerprints = [];
    $total_sql_ms = 0.0;
    foreach ((array)$wpdb->queries as $q) {
        $sql   = (string)($q[0] ?? '');
        $qms   = (float)($q[1] ?? 0) * 1000.0;
        $trace = (string)($q[2] ?? '');
        $total_sql_ms += $qms;
        $fp = $normalize($sql);
        if (!isset($fingerprints[$fp])) {
            $fingerprints[$fp] = ['count' => 0, 'ms' => 0.0, 'sample_sql' => $sql, 'caller' => substr($trace, -140)];
        }
        $fingerprints[$fp]['count']++;
        $fingerprints[$fp]['ms'] += $qms;
        if (stripos(ltrim($sql), 'SELECT ') === 0 && !isset($explain_targets[$fp])) {
            $explain_targets[$fp] = $sql;
        }
    }
    uasort($fingerprints, static fn($a, $b) => $b['ms'] <=> $a['ms']);
    $top = [];
    foreach (array_slice($fingerprints, 0, 8, true) as $fp => $info) {
        $top[] = [
            'fingerprint' => substr($fp, 0, 220),
            'count'       => $info['count'],
            'ms'          => round($info['ms'], 3),
            'caller'      => $info['caller'],
        ];
    }
    unset($res);
    $report['ops'][$name] = [
        'total_ms'       => round($ms, 3),
        'sql_ms'         => round($total_sql_ms, 3),
        'php_ms'         => round(max(0.0, $ms - $total_sql_ms), 3),
        'query_count'    => count((array)$wpdb->queries),
        'mem_delta_kb'   => (int)round(($mem_after - $mem_before) / 1024),
        'top_queries'    => $top,
    ];
}

// Run EXPLAIN on top SELECT queries
$explains = [];
foreach (array_slice($explain_targets, 0, 10, true) as $fp => $sql) {
    $rows = $wpdb->get_results('EXPLAIN ' . $sql, ARRAY_A);
    if (is_array($rows)) {
        $explains[] = ['fingerprint' => substr($fp, 0, 180), 'plan' => $rows];
    }
}
$report['explains'] = $explains;
echo json_encode($report, JSON_PRETTY_PRINT) . PHP_EOL;

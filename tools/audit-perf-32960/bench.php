<?php
// Banco di sola misurazione per audit prestazionale 3.29.60 (nessuna modifica ai sorgenti del plugin).
if (PHP_SAPI !== 'cli' || $argc < 5) {
    fwrite(STDERR, "Usage: php bench.php <wp-root> <version> <size> <mode:seed|measure> [samples] [warmup]\n");
    exit(64);
}
$wpRoot  = $argv[1];
$version = $argv[2];
$size    = (int)$argv[3];
$mode    = $argv[4];
$samples = isset($argv[5]) ? max(1, (int)$argv[5]) : 5;
$warmup  = isset($argv[6]) ? max(0, (int)$argv[6]) : 2;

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
$uid   = $admin ? (int)$admin->ID : 1;
wp_set_current_user($uid);

if ($mode === 'seed') {
    $act_id = wp_insert_post([
        'post_type'   => MI_Event_Post_Type::GROUP_TYPE,
        'post_title'  => "Gruppo Perf {$version} N{$size}",
        'post_status' => 'publish',
    ]);
    $start = (new DateTimeImmutable('+15 days', wp_timezone()))->format('Y-m-d\TH:i');
    $end   = (new DateTimeImmutable('+17 days', wp_timezone()))->format('Y-m-d\TH:i');
    $close = (new DateTimeImmutable('+10 days', wp_timezone()))->format('Y-m-d\TH:i');
    $dead  = (new DateTimeImmutable('+12 days', wp_timezone()))->format('Y-m-d\TH:i');
    $now   = current_time('mysql');

    $event_id = wp_insert_post([
        'post_type'    => MI_Event_Post_Type::EVENT_TYPE,
        'post_title'   => "Evento Perf {$version} N{$size}",
        'post_content' => 'Descrizione sintetica audit 3.29.60',
        'post_status'  => 'publish',
    ]);
    $options = [[
        'code'         => 'alloggio-singola',
        'name'         => 'Camera singola',
        'category'     => 'alloggio',
        'scope'        => 'PARTICIPANT',
        'price_cents'  => 31000,
        'max_quantity' => $size,
    ]];
    $metas = [
        '_mi_activity_id'                 => $act_id,
        '_mi_event_starts_at'             => $start,
        '_mi_event_ends_at'               => $end,
        '_mi_registration_closes_at'      => $close,
        '_mi_event_location'              => 'Sede Sintetica',
        '_mi_capacity'                    => $size + 10,
        '_mi_pricing_mode'                => 'CALCULATED',
        '_mi_economic_mode'               => 'FULL_PAYMENT',
        '_mi_payment_methods'             => ['CASH'],
        '_mi_full_payment_deadline_at'    => $dead,
        '_mi_deposit_mode'                => 'PERCENTAGE',
        '_mi_deposit_percentage'          => 30,
        '_mi_deposit_fixed_cents'         => 0,
        '_mi_overnight_enabled'           => '1',
        '_mi_accommodation_management'    => 'PREBOOKED',
        '_mi_accommodation_inventory_mode'=> 'KNOWN',
        '_mi_accommodation_quantities'    => ['SINGOLA' => $size],
        '_mi_options'                     => $options,
        '_mi_portal_edit_version'         => 1,
        '_mi_public_slug'                 => "perf-{$version}-n{$size}",
    ];
    foreach ($metas as $k => $v) {
        update_post_meta($event_id, $k, $v);
    }
    update_option("mi_public_slug_perf-{$version}-n{$size}", $event_id, false);
    $wpdb->replace($wpdb->prefix . 'mi_management_state', ['event_id' => $event_id, 'revision' => 1]);

    // Seed S1..SN physical rooms (capacity 1)
    $wpdb->query('START TRANSACTION');
    for ($i = 1; $i <= $size; $i++) {
        $wpdb->replace($wpdb->prefix . 'mi_rooms', [
            'event_id' => $event_id,
            'code'     => 'S' . $i,
            'name'     => 'S' . $i,
            'capacity' => 1,
        ]);
    }
    $opt_json = json_encode([['code' => 'alloggio-singola', 'name' => 'Camera singola', 'quantity' => 1, 'unit_price_cents' => 31000]]);
    for ($i = 1; $i <= $size; $i++) {
        $status = ($i <= (int)floor($size * 0.9)) ? 'CONFIRMED' : 'PENDING_PAYMENT';
        $room_code = ($i === $size) ? '' : 'S' . $i;
        $wpdb->insert($wpdb->prefix . 'mi_registrations', [
            'event_id'            => $event_id,
            'order_code'          => sprintf('P%s-%04d', $version, $i),
            'status'              => $status,
            'buyer_first_name'    => 'Nome' . $i,
            'buyer_last_name'     => 'Cognome' . $i,
            'buyer_email'         => "p{$i}@example.invalid",
            'buyer_phone'         => sprintf('333%07d', $i),
            'total_qty'           => 1,
            'economic_mode'       => 'FULL_PAYMENT',
            'total_cents'         => 31000,
            'initial_due_cents'   => 31000,
            'balance_cents'       => $status === 'CONFIRMED' ? 0 : 31000,
            'idempotency_key'     => "perf-{$version}-{$size}-{$i}",
            'payment_deadline_at' => $dead . ':00',
            'created_at'          => $now,
        ]);
        $reg_id = (int)$wpdb->insert_id;
        $wpdb->insert($wpdb->prefix . 'mi_participants', [
            'registration_id' => $reg_id,
            'ticket_type_code'=> 'standard',
            'first_name'      => 'Nome' . $i,
            'last_name'       => 'Cognome' . $i,
            'room_code'       => $room_code,
            'options_json'    => $opt_json,
            'status'          => 'ACTIVE',
        ]);
    }
    $wpdb->replace($wpdb->prefix . 'mi_event_counters', [
        'event_id'         => $event_id,
        'confirmed_count'  => (int)floor($size * 0.9),
        'waitlisted_count' => 0,
        'updated_at'       => $now,
    ]);
    $wpdb->query('COMMIT');
    if (class_exists('MI_Registration_Service')) {
        MI_Registration_Service::ensure_published_revision($event_id, true);
    }
    echo json_encode(['version' => $version, 'size' => $size, 'event_id' => $event_id, 'activity_id' => $act_id]) . PHP_EOL;
    exit(0);
}

// Measure mode
$event_id = (int)$wpdb->get_var("SELECT ID FROM {$wpdb->posts} WHERE post_type='" . MI_Event_Post_Type::EVENT_TYPE . "' AND post_status='publish' ORDER BY ID DESC LIMIT 1");
$reg_id   = (int)$wpdb->get_var("SELECT id FROM {$wpdb->prefix}mi_registrations WHERE event_id={$event_id} ORDER BY id ASC LIMIT 1");

$run_one = static function (string $scenario, callable $fn) use ($wpdb) {
    $wpdb->queries = [];
    $mem0 = memory_get_usage(false);
    $t0   = hrtime(true);
    $ok   = true;
    $err  = '';
    try {
        $fn();
    } catch (Throwable $e) {
        $ok  = false;
        $err = $e->getMessage();
    }
    $ms    = (hrtime(true) - $t0) / 1e6;
    $qcnt  = is_array($wpdb->queries) ? count($wpdb->queries) : 0;
    $sqlms = 0.0;
    if (is_array($wpdb->queries)) {
        foreach ($wpdb->queries as $q) {
            $sqlms += (float)($q[1] ?? 0) * 1000.0;
        }
    }
    $memkb = (int)round(memory_get_peak_usage(false) / 1024);
    return [
        'scenario' => $scenario,
        'ok'       => $ok ? 1 : 0,
        'err'      => $err,
        'ms'       => round($ms, 3),
        'queries'  => $qcnt,
        'sql_ms'   => round($sqlms, 3),
        'mem_kb'   => $memkb,
    ];
};

$context = ['status' => '', 'query' => '', 'sort' => 'created_at'];
$scenarios = [
    'L01_list_page_1' => static function () use ($event_id, $context) {
        if (class_exists('MI_Management_Service') && method_exists('MI_Management_Service', 'page')) {
            MI_Management_Service::page($event_id, $context, 0, 30);
        }
    },
    'L04_list_page_last' => static function () use ($event_id, $size, $context) {
        $lastOffset = max(0, ((int)ceil($size / 30) - 1) * 30);
        if (class_exists('MI_Management_Service') && method_exists('MI_Management_Service', 'page')) {
            MI_Management_Service::page($event_id, $context, $lastOffset, 30);
        }
    },
    'L02_event_summary' => static function () use ($event_id) {
        if (class_exists('MI_Management_Service') && method_exists('MI_Management_Service', 'summary')) {
            MI_Management_Service::summary($event_id);
        }
    },
    'L03_detail' => static function () use ($reg_id) {
        if ($reg_id && class_exists('MI_Management_Service') && method_exists('MI_Management_Service', 'detail')) {
            MI_Management_Service::detail($reg_id);
        }
    },
    'C01_room_snapshot' => static function () use ($event_id) {
        if (class_exists('MI_Room_Availability') && method_exists('MI_Room_Availability', 'snapshot')) {
            MI_Room_Availability::snapshot($event_id, false);
        }
    },
    'C01_room_config' => static function () use ($event_id) {
        if (class_exists('MI_Room_Availability') && method_exists('MI_Room_Availability', 'config')) {
            MI_Room_Availability::config($event_id);
        }
    },
];

$results = [];
foreach ($scenarios as $name => $fn) {
    for ($w = 0; $w < $warmup; $w++) {
        $fn();
    }
    for ($s = 1; $s <= $samples; $s++) {
        $r = $run_one($name, $fn);
        $r['version'] = $version;
        $r['size']    = $size;
        $r['round']   = $s;
        $results[]    = $r;
    }
}
echo json_encode($results) . PHP_EOL;

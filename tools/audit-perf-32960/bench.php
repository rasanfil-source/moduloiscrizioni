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
            'order_code'          => sprintf('P%s-%d-%04d', $version, $size, $i),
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
    $wpdb->update($wpdb->posts, ['post_status' => 'publish'], ['ID' => $event_id], ['%s'], ['%d']);
    clean_post_cache($event_id);
    echo json_encode(['version' => $version, 'size' => $size, 'event_id' => $event_id, 'activity_id' => $act_id]) . PHP_EOL;
    exit(0);
}

// Measure mode with mandatory preconditions
if (!current_user_can('manage_options')) {
    fwrite(STDERR, "PRECONDITION FAIL: user lacks manage_options\n");
    exit(66);
}
$event_id = (int)$wpdb->get_var("SELECT ID FROM {$wpdb->posts} WHERE post_type='" . MI_Event_Post_Type::EVENT_TYPE . "' AND post_status='publish' ORDER BY ID DESC LIMIT 1");
if (!$event_id) {
    fwrite(STDERR, "PRECONDITION FAIL: no published event found\n");
    exit(67);
}
$actual_regs = (int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}mi_registrations WHERE event_id={$event_id}");
$actual_parts = (int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}mi_participants p JOIN {$wpdb->prefix}mi_registrations r ON r.id=p.registration_id WHERE r.event_id={$event_id} AND p.status='ACTIVE'");
$actual_rooms = (int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}mi_rooms WHERE event_id={$event_id}");
if ($actual_regs !== $size || $actual_parts !== $size || $actual_rooms !== $size) {
    fwrite(STDERR, "PRECONDITION FAIL: ver={$version} size={$size} regs={$actual_regs} parts={$actual_parts} rooms={$actual_rooms}\n");
    exit(68);
}
$reg_row = $wpdb->get_row("SELECT id, order_code FROM {$wpdb->prefix}mi_registrations WHERE event_id={$event_id} ORDER BY id ASC LIMIT 1", ARRAY_A);
$reg_id  = (int)($reg_row['id'] ?? 0);
$order_code = (string)($reg_row['order_code'] ?? '');
if (!$reg_id || !$order_code) {
    fwrite(STDERR, "PRECONDITION FAIL: missing reg_id/order_code\n");
    exit(69);
}

$run_one = static function (string $scenario, callable $fn) use ($wpdb) {
    $wpdb->queries = [];
    $t0   = hrtime(true);
    $ok   = true;
    $err  = '';
    try {
        $res = $fn();
        if (is_wp_error($res) || $res === null || $res === false) {
            throw new RuntimeException('Invalid return value for ' . $scenario);
        }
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
$expectedLastRows = $size % 30 === 0 ? 30 : $size % 30;
$scenarios = [
    'L01_list_page_1' => static function () use ($event_id, $context) {
        $r = MI_Management_Service::page($event_id, $context, 0, 30);
        if (!is_array($r) || count($r['rows'] ?? $r['items'] ?? $r) < 1) {
            throw new RuntimeException('L01 empty page 1');
        }
        return $r;
    },
    'L04_list_page_last' => static function () use ($event_id, $size, $context, $expectedLastRows) {
        $lastOffset = max(0, ((int)ceil($size / 30) - 1) * 30);
        $r = MI_Management_Service::page($event_id, $context, $lastOffset, 30);
        if (!is_array($r) || (count($r['rows'] ?? $r['items'] ?? $r) < 1 && $expectedLastRows > 0)) {
            throw new RuntimeException('L04 empty last page');
        }
        return $r;
    },
    'L02_event_summary' => static function () use ($event_id) {
        return MI_Management_Service::summary($event_id);
    },
    'L03_detail' => static function () use ($reg_id) {
        return MI_Management_Service::detail($reg_id);
    },
    'C01_room_snapshot' => static function () use ($event_id, $size) {
        $snap = MI_Room_Availability::snapshot($event_id, false);
        $committed = (int)array_sum($snap['committed_by_option'] ?? []);
        if ($committed !== $size) {
            throw new RuntimeException("C01 committed={$committed} expected={$size}");
        }
        return $snap;
    },
    'C01_room_config' => static function () use ($event_id) {
        $cfg = MI_Room_Availability::config($event_id);
        if (empty($cfg['enforced'])) {
            throw new RuntimeException('C01 config not enforced');
        }
        return $cfg;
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

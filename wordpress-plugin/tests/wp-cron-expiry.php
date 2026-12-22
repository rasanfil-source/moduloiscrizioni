<?php
// Prova isolata della rotazione. I lock reali sono verificati nei test di integrazione.
define('ABSPATH', __DIR__ . '/');
require __DIR__ . '/../modulo-iscrizioni/includes/trait-mi-registration-lifecycle.php';
function absint($v) { return abs((int)$v); }
function current_time($f, $gmt) { return '2026-12-22 12:00:00'; }
function get_option($k, $d) { return $GLOBALS['opts'][$k] ?? $d; }
function update_option($k, $v, $autoload) { $GLOBALS['opts'][$k] = $v; }
function is_wp_error($v) { return $v instanceof WP_Error; }
class WP_Error {
    private $code;
    function __construct($code) { $this->code = $code; }
    function get_error_code() { return $this->code; }
}
class MI_Event_Deletion {
    static $leases = [2 => true];
    static function registration_event($id) { return $id <= 50 ? 1 : 2; }
    static function has_lease($id) { return isset(self::$leases[$id]); }
    static function release($id) { unset(self::$leases[$id]); }
}
class ScanRepository {
    public $ids, $locked = false, $failed = false;
    function __construct() { $this->ids = range(1, 300); }
    function acquire_expiry_scan() { if ($this->locked) return false; return $this->locked = true; }
    function release_expiry_scan() { $this->locked = false; }
    function read_failed() { return $this->failed; }
    function expired_registration_ceiling($now) { return max($this->ids ?: [0]); }
    function expired_registrations($now, $after, $through) {
        return array_slice(array_values(array_filter($this->ids, fn($i) => $i > $after && $i <= $through)), 0, 50);
    }
}
class ScanRunner {
    use MI_Registration_Lifecycle;
    static $repo, $seen = [], $busy = true, $slow = false;
    static function repository() { return self::$repo; }
    static function transition_registration_status($id, $target, $actor) {
        if ($target !== 'EXPIRED' || $actor !== 'SYSTEM_CRON') throw new Exception('transizione');
        self::$seen[] = $id;
        if (self::$slow) { self::$slow = false; usleep(12100000); }
        if ($id <= 50 && self::$busy) return new WP_Error('mi_event_busy');
        self::$repo->ids = array_values(array_diff(self::$repo->ids, [$id]));
        return 'EXPIRED';
    }
}
function verify($ok, $label) { if (!$ok) throw new Exception($label); echo "OK $label\n"; }
ScanRunner::$repo = $r = new ScanRepository;
ScanRunner::expire_due_registrations();
$key = 'mi_payment_expiry_scan';
verify(ScanRunner::$seen === [1] && $opts[$key] === ['after'=>50,'ceiling'=>300], 'evento occupato e frontiera');
$r->failed = true;
ScanRunner::expire_due_registrations();
verify($opts[$key]['after'] === 50 && ScanRunner::$seen === [1], 'errore lettura conserva cursore');
$r->failed = false;
$r->ids = array_merge($r->ids, range(301, 400));
ScanRunner::expire_due_registrations();
verify(ScanRunner::$seen === array_merge([1], range(51, 100)) && $opts[$key]['after'] === 100, 'secondo lotto raggiunge ordine 51');
for ($i=0; $i<4; ++$i) ScanRunner::expire_due_registrations();
verify($opts[$key] === ['after'=>0,'ceiling'=>0] && min($r->ids) === 1 && max($r->ids) === 400, 'nuovi arrivi non estendono il giro');
ScanRunner::$busy = false;
ScanRunner::expire_due_registrations();
verify(in_array(1, ScanRunner::$seen, true) && !in_array(1, $r->ids, true), 'recupero evento sbloccato');
verify(MI_Event_Deletion::$leases === [2=>true] && !$r->locked, 'rilascio solo dei lock propri');
$r->locked = true;
$before = ScanRunner::$seen;
ScanRunner::expire_due_registrations();
verify(ScanRunner::$seen === $before && $r->locked, 'secondo worker escluso');
$r->locked = false;
$opts[$key] = ['after'=>0,'ceiling'=>0];
ScanRunner::$slow = true;
ScanRunner::expire_due_registrations();
verify($opts[$key]['after'] > 0 && $opts[$key]['after'] < 400 && !$r->locked, 'limite morbido e ripresa');

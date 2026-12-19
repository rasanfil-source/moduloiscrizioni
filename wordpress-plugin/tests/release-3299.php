<?php
// Prove senza rete: il foglio e le opzioni sono simulati.
define( 'ABSPATH', __DIR__ );
define( 'ARRAY_A', 'ARRAY_A' );
$dir = __DIR__ . '/../modulo-iscrizioni/includes/';
require $dir . 'class-mi-event-workspace-sync.php';
require $dir . 'class-mi-group-contacts.php';
require $dir . 'class-mi-admin.php';
require $dir . 'class-mi-event-qr.php';
function check_case( $value, $message ) {
    if ( ! $value ) throw new RuntimeException( $message );
}
class WP_Error {
    public $code;
    function __construct( $code ) { $this->code = $code; }
}
function is_wp_error( $v ) { return $v instanceof WP_Error; }
function absint( $v ) { return abs( (int) $v ); }
function get_option( $key ) { return $GLOBALS['settings'][$key] ?? false; }
function update_option( $key, $value ) {
    if ( $GLOBALS['fail'] ) return false;
    $GLOBALS['settings'][$key] = $value;
    return true;
}
$store = new ReflectionMethod( 'MI_Admin', 'store_setting' );
$store->setAccessible( true );
$fail = false;
check_case( $store->invoke( null, 'payment', array( 'iban' => 'A' ) ), 'Scrittura' );
$fail = true;
check_case( $store->invoke( null, 'payment', array( 'iban' => 'A' ) ), 'Valore invariato' );
check_case( ! $store->invoke( null, 'payment', array( 'iban' => 'B' ) ), 'Falso successo' );
function get_post_thumbnail_id() { return 0; }
function get_post_meta( $id, $key ) { return $GLOBALS['meta'][$key] ?? ''; }
function update_post_meta( $id, $key, $value ) {
    check_case( MI_Event_Deletion::$held, 'Scrittura senza lock' );
    $GLOBALS['meta'][$key] = $value;
}
function delete_post_meta( $id, $key ) { unset( $GLOBALS['meta'][$key] ); }
check_case( 0 === strpos( MI_Event_QR::logo( 1 ), 'data:image/png;base64,' ), 'Icona di riserva' );
$logo = new ReflectionMethod( 'MI_Event_QR', 'logo_data' );
$logo->setAccessible( true );
foreach ( array( false, '', 'not png', str_repeat( 'x', 2097153 ) ) as $bytes ) {
    check_case( false === $logo->invoke( null, $bytes ), 'Logo non valido' );
}
function get_post( $id ) { return $id ? (object) array( 'post_type' => 'mi_event' ) : null; }
function get_post_field() { return 0; }
function get_users() { return array(); }
function sanitize_text_field( $v ) { return $v; }
function esc_url_raw( $v ) { return $v; }
function current_time() { return '2026-01-01'; }
class MI_Event_Post_Type { const EVENT_TYPE = 'mi_event'; }
class MI_Shortcode { static function url_iscrizione() { return 'https://example.invalid'; } }
class MI_Sheet_Open { static function enqueue() { check_case( MI_Event_Deletion::$held, 'Accodamento senza lock' ); } }
class MI_Event_Deletion {
    static $held = false;
    static function has_lease() { return self::$held; }
    static function enter() { self::$held = true; return true; }
    static function release() { self::$held = false; }
}
class MI_Event_Projection {
    static function request_payload() {
        check_case( MI_Event_Deletion::$held, 'Lettura senza lock' );
        return array( 'payload'=>array( 'sheet_id'=>'' ), 'snapshot'=>array( 'generation'=>1, 'fingerprint'=>'same' ) );
    }
    static function snapshot() {
        check_case( MI_Event_Deletion::$held, 'Confronto senza lock' );
        if ( 'throw' === $GLOBALS['case'] ) throw new RuntimeException( 'Simulazione' );
        return array( 'generation'=>'change' === $GLOBALS['case'] ? 2 : 1, 'fingerprint'=>'same' );
    }
}
class MI_Workspace_Client {
    static function request() {
        check_case( ! MI_Event_Deletion::$held, 'Lock durante HTTP' );
        $id = str_repeat( 'a', 24 );
        return array( 'id_foglio'=>$id, 'url_foglio'=>'https://docs.google.com/spreadsheets/d/' . $id );
    }
}
foreach ( array( 'change'=>'mi_projection_changed', 'throw'=>'mi_proiezione_evento', 'ok'=>'' ) as $case=>$error ) {
    $meta = array();
    $result = MI_Event_Workspace_Sync::prepare( 12, 'BOZZA' );
    check_case( ! MI_Event_Deletion::$held && ( $result->code ?? '' ) === $error, $case );
    check_case( $error ? ! $meta : isset( $meta['_mi_operational_sheet_id'] ), 'Scrittura inattesa' );
}
MI_Event_Deletion::$held = true;
check_case( is_wp_error( MI_Event_Workspace_Sync::prepare( 12, 'BOZZA' ) ) && MI_Event_Deletion::$held, 'Lock esterno' );
$wpdb = new class {
    public $prefix = 'wp_', $last_error = '', $locked = false, $verified = false;
    function prepare( $sql ) { return $sql; }
    function query( $sql ) { return true; }
    function get_row() { return array( 'group_id'=>1, 'contact_id'=>2 ); }
    function get_var( $sql ) {
        if ( false !== strpos( $sql, 'mi_contact_groups' ) ) { $this->locked = true; return 1; }
        check_case( $this->locked && false !== strpos( $sql, 'token_hash' ) && false !== strpos( $sql, 'FOR UPDATE' ), 'Token non riletto' );
        $this->verified = true;
        return null;
    }
};
$result = MI_Group_Contacts::revoke_by_token( str_repeat( 'a', 64 ) );
check_case( $wpdb->verified && 'inactive' === $result['status'], 'Revoca già superata' );
echo "PASS impostazioni, QR, proiezione e revoca\n";

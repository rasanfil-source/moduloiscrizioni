<?php
// Prova isolata del contratto di MI_Event_Read_Cache. Nessun accesso a WordPress.
if ( PHP_SAPI !== 'cli' || defined( 'ABSPATH' ) ) exit( 1 );
define( 'ABSPATH', __DIR__ );
define( 'ARRAY_A', 'ARRAY_A' );
require dirname( __DIR__, 2 ) . '/includes/class-mi-event-read-cache.php';
function absint( $n ) { return abs( (int) $n ); }
function wp_cache_delete( $id, $group ) {}
function wp_json_encode( $v ) { return json_encode( $v, JSON_THROW_ON_ERROR ); }
function wp_timezone_string() { return $GLOBALS['test_timezone'] ?? 'UTC'; }
function get_locale() { return 'it_IT'; }
function get_post( $id ) { return (object) array( 'post_type' => 'mi_event', 'post_status' => 'publish', 'post_title' => 'Test' ); }
function get_post_meta( $id ) { return $GLOBALS['metadata']; }
function get_transient( $key ) { return $GLOBALS['store'][$key] ?? false; }
function set_transient( $key, $data, $ttl ) { $GLOBALS['store'][$key] = $data; }
final class MI_Event_Post_Type { const EVENT_TYPE = 'mi_event'; }
final class MI_Field_Schema {
    public static function workspace_event_schema( $id ) { return array(); }
    public static function resolved_operational_profile( $id ) { return array(); }
}
final class MI_Workspace_Client {
    public static function stable_json( $v ) { return wp_json_encode( $v ); }
}
function verify_cache( $ok, $label ) {
    if ( ! $ok ) throw new RuntimeException( $label );
}
$wpdb = new class {
    public $prefix = 'test_', $last_error = '', $revision = 0, $travel = array();
    public $rows = array( 'total' => 300, 'max_id' => 300, 'revisions' => 300, 'pending' => 0 );
    public function prepare( $sql, ...$args ) { return sprintf( $sql, ...$args ); }
    public function get_row( $sql, $mode ) { verify_cache( false === strpos( $sql, 'expires_at' ), 'Il termine da solo non libera la camera' ); return $this->rows; }
    public function get_var( $sql ) { return str_contains( $sql, 'max_allowed_packet' ) ? 4194304 : $this->revision; }
    public function get_results( $sql, $mode ) { return $this->travel; }
};
$metadata = array();
$model = array( 'people' => array_map( static fn( $n ) => array( 'id' => $n, 'name' => 'Test ' . $n ), range( 1, 300 ) ) );
foreach ( array( 'total', 'max_id', 'revisions', 'revision', 'travel', 'meta', 'pending', 'sheet' ) as $key ) {
    $old = MI_Event_Read_Cache::state( 9 )['token'];
    MI_Event_Read_Cache::put( 9, $old, $model );
    verify_cache( $model === MI_Event_Read_Cache::get( 9, $old ), 'Cache vuota' );
    switch ( $key ) {
        case 'travel': $wpdb->travel[] = array( 'participant_id' => 2, 'seats' => 4 ); break;
        case 'revision': ++$wpdb->revision; break;
        case 'meta': $metadata['_mi_capacity'] = array( 310 ); break;
        case 'sheet': $metadata['_mi_sheet_last_sync'] = array( 12 ); break;
        default: ++$wpdb->rows[$key];
    }
    $new = MI_Event_Read_Cache::state( 9 )['token'];
    $ignored = in_array( $key, array( 'pending', 'sheet' ), true );
    verify_cache( $ignored === ( $old === $new ), $key );
    verify_cache( $ignored === ( null !== MI_Event_Read_Cache::get( 9, $new ) ), $key . ' cache' );
    echo $key . " OK\n";
}

$wpdb->travel = array();
foreach ( array( '0', '1' ) as $flag ) {
    $metadata['_mi_registration_timestamps'] = array( $flag );
    $test_timezone = 'UTC';
    $old = MI_Event_Read_Cache::state( 9 )['token'];
    $test_timezone = 'America/New_York';
    verify_cache( ( '1' === $flag ) === ( $old !== MI_Event_Read_Cache::state( 9 )['token'] ), 'timezone ' . $flag );
}

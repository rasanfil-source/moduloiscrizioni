<?php
// Test autonomo, senza bootstrap WP né accesso a servizi.
define( 'ABSPATH', __DIR__ );
require_once dirname( __DIR__ ) . '/modulo-iscrizioni/includes/class-mi-portal-event-save.php';
class MI_Event_Post_Type { const EVENT_TYPE = 'mi_event'; }
class MI_Event_Workspace_Sync {
	public static function schedule( $id, $delay ) {
		global $wpdb;
		if ( $wpdb->tx ) throw new LogicException( 'schedule anticipato' );
		$wpdb->scheduled++;
		throw new RuntimeException( 'errore simulato' );
	}
}
function add_filter( $tag, $callback ) { $GLOBALS['filters'][$tag] = $callback; }
function remove_filter( $tag ) { unset( $GLOBALS['filters'][$tag] ); }
function has_action() { return false; }
function wp_cache_delete() {}
function maybe_serialize( $v ) { return is_array( $v ) ? serialize( $v ) : $v; }
function wp_generate_uuid4() { return 'token'; }
function is_wp_error( $v ) { return false; }
function update_post_meta( $id, $key, $value ) {
	global $wpdb, $filters;
	call_user_func( $filters['update_post_metadata'], null, $id, $key, $value );
	if ( $key !== $wpdb->skip ) $wpdb->data[$key] = (string) maybe_serialize( $value );
	return false; // false può essere un no-op.
}
function delete_post_meta( $id, $key ) {
	global $wpdb, $filters;
	call_user_func( $filters['delete_post_metadata'], null, $id, $key, '' );
	if ( $key !== $wpdb->skip ) unset( $wpdb->data[$key] );
}
class MI_Registration_Service {
	public static function ensure_published_revision( $id, $force ) {
		global $wpdb;
		if ( $wpdb->skip === 'revision' ) return null;
		update_post_meta( $id, '_mi_published_revision_id', 17 );
		return array( 'id' => 17 );
	}
}
require_once __DIR__ . '/transaction-socket.php';
class Atomic_DB {
	public $dbh, $last_query;
	public function __construct() { $this->dbh = new MI_Test_Socket( $this ); }
	public $posts = 'p', $postmeta = 'm', $options = 'o', $prefix = 'wp_', $last_error = '', $tx = 0, $connection = 45;
	public $skip = '', $data = array( '_mi_capacity' => '310' ), $original, $sql = array(), $scheduled = 0;
	public function prepare( $s ) { return $s; }
	public function get_col() { return array( '3' ); }
	public function get_row() { return (object) array( 'post_status' => 'publish', 'post_type' => 'mi_event' ); }
	public function get_results() {
		$r = array();
		foreach ( $this->data as $k => $v ) $r[] = (object) array( 'meta_key' => $k, 'meta_value' => $v );
		if ( 'duplicate' === $this->skip ) $r[] = $r[0];
		return $r;
	}
	public function get_var( $s ) {
		if ( 'SELECT @@in_transaction' === $s ) return (string) $this->tx;
		if ( false !== strpos( $s, 'information_schema' ) ) return 'engine' === $this->skip ? 5 : 6;
		if ( false !== strpos( $s, 'SELECT IF(' ) ) return $this->tx ? $this->connection : 0;
		if ( 'SELECT CONNECTION_ID()' === $s ) return $this->connection;
		if ( false !== strpos( $s, 'SELECT post_status' ) ) return 'publish';
		throw new LogicException( $s );
	}
	public function query( $s ) {
		$this->last_query = $s;
		$this->sql[] = $s;
		if ( $s === $this->skip ) return false;
		if ( 'START TRANSACTION' === $s ) { $this->tx = 1; $this->original = $this->data; }
		if ( 'ROLLBACK' === $s ) { $this->tx = 0; $this->data = $this->original; }
		if ( 'COMMIT' === $s ) $this->tx = 0;
		return 0;
	}
}
function expect59( $ok, $case ) { if ( ! $ok ) throw new LogicException( 'KO ' . $case ); }
foreach ( array( 'engine', 'nested', 'START TRANSACTION', 'stale', 'post', 'revision', '_mi_capacity', '_mi_published_revision_id', '_mi_workspace_event_pending', 'delete', 'duplicate', 'connection', 'COMMIT', 'ok', 'noop' ) as $case ) {
	$wpdb = new Atomic_DB();
	$filters = array();
	$wpdb->skip = 'delete' === $case ? '_mi_workspace_event_error' : $case;
	if ( 'delete' === $case ) $wpdb->data['_mi_workspace_event_error'] = 'vecchio';
	if ( 'nested' === $case ) $wpdb->tx = 1;
	$initial = $wpdb->data;
	$save = new MI_Portal_Event_Save();
	$done = false;
	try {
		$save->begin( 12, 'stale' === $case ? 2 : 3, 'publish' );
		update_post_meta( 12, '_mi_capacity', 'noop' === $case ? 310 : 320 );
		if ( 'post' === $case ) throw new MI_Event_Save_Rejected( 'post' );
		$save->revision();
		if ( 'connection' === $case ) $wpdb->connection++;
		$save->commit( 'publish' );
		$done = true;
	} catch ( Throwable $e ) {
		if ( ! ( $e instanceof RuntimeException ) ) throw $e;
		$message = $save->failure( $e );
		if ( in_array( $case, array( 'connection', 'COMMIT' ), true ) ) expect59( false !== strpos( $message, 'incerto' ), $case );
	}
	expect59( $done === in_array( $case, array( 'ok', 'noop' ), true ), $case );
	if ( $done ) {
		expect59( 0 === $wpdb->scheduled && '' !== $save->after() && 1 === $wpdb->scheduled && 'token' === $wpdb->data['_mi_workspace_event_pending'] && ! in_array( 'ROLLBACK', $wpdb->sql, true ), $case );
	} elseif ( 'connection' !== $case ) {
		expect59( $initial === $wpdb->data && 0 === $wpdb->scheduled && (int) ( 'nested' === $case ) === $wpdb->tx, $case );
	}
	expect59( ! $filters, $case );
	echo "OK $case\n";
}

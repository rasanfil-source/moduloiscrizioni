<?php
// Regressione permanente per l'atomicità del salvataggio evento (3.29.59):
// verifica che qualsiasi rifiuto (inventario, versione concorrente, post, slug, luoghi, email, commit)
// esegua rollback integrale e invalidi le cache, preservando il comportamento con savepoint annidati.
define( 'ABSPATH', __DIR__ . '/../modulo-iscrizioni/' );

class WP_Error {
	private $code;
	private $message;
	private $data;
	public function __construct( $code, $message, $data = null ) {
		$this->code = $code;
		$this->message = $message;
		$this->data = $data;
	}
	public function get_error_code() { return $this->code; }
	public function get_error_message() { return $this->message; }
	public function get_error_data() { return $this->data; }
}
class WP_User { public $ID = 7; }

$mi_state = array( 'post' => array(), 'meta' => array(), 'slug' => 'orig', 'maps' => 'orig', 'email' => 'orig' );
$mi_cache = array();
$mi_tx_log = array();
$mi_nested = 0;
$mi_fail = array();
$mi_snap = null;

function is_wp_error( $v ) { return $v instanceof WP_Error; }
function absint( $v ) { return abs( (int) $v ); }
if ( ! function_exists( 'mb_substr' ) ) { function mb_substr( $s, $start, $len = null ) { return null === $len ? substr( (string) $s, $start ) : substr( (string) $s, $start, $len ); } }
function sanitize_key( $v ) { return strtolower( preg_replace( '/[^a-z0-9_\-]/i', '', (string) $v ) ); }
function sanitize_text_field( $v ) { return trim( strip_tags( (string) $v ) ); }
function esc_url_raw( $v, $p = null ) { return (string) $v; }
function wp_unslash( $v ) { return $v; }
function wp_date( $f ) { return '2026-12'; }
function get_current_user_id() { return 7; }
function wp_generate_uuid4() { return '11111111-2222-3333-4444-555555555555'; }
function has_action( $hook, $cb ) { return false; }
function remove_action( $hook, $cb, $p = 10 ) {}
function add_action( $hook, $cb, $p = 10, $a = 1 ) {}
function wp_cache_delete( $id, $group = '' ) {
	global $mi_cache;
	$mi_cache[] = $group . ':' . $id;
}
function get_post_meta( $id, $key, $single = false ) {
	global $mi_state;
	return $mi_state['meta'][ $id ][ $key ] ?? '';
}
function update_post_meta( $id, $key, $val ) {
	global $mi_state;
	$mi_state['meta'][ $id ][ $key ] = $val;
	return true;
}
function delete_post_meta( $id, $key ) {
	global $mi_state;
	unset( $mi_state['meta'][ $id ][ $key ] );
	return true;
}
function wp_update_post( $arr, $wp_error = false ) {
	global $mi_state, $mi_fail;
	if ( ! empty( $mi_fail['post'] ) ) return new WP_Error( 'post_fail', 'Errore aggiornamento post.' );
	$mi_state['post'][ $arr['ID'] ]['post_title']   = $arr['post_title'];
	$mi_state['post'][ $arr['ID'] ]['post_content'] = $arr['post_content'];
	return $arr['ID'];
}
function wp_insert_post( $arr, $wp_error = false ) {
	global $mi_state, $mi_fail;
	if ( ! empty( $mi_fail['post'] ) ) return new WP_Error( 'post_fail', 'Errore creazione bozza.' );
	$mi_state['post'][99] = array( 'post_title' => $arr['post_title'], 'post_content' => $arr['post_content'] );
	return 99;
}

class MI_Event_Post_Type { const EVENT_TYPE = 'mi_event'; }
class MI_Group_Links { const EVENT_META = '_mi_group_link'; }
class MI_Management_Service {
	public static $on_lock = null;
	public static function lock_room_event( $id ) {
		global $mi_tx_log;
		$mi_tx_log[] = 'LOCK:' . $id;
		if ( is_callable( self::$on_lock ) ) ( self::$on_lock )( $id );
	}
}
class MI_Shortcode {
	public static function save_public_slug( $id, $slug, $perm ) {
		global $mi_state, $mi_fail;
		if ( ! empty( $mi_fail['slug'] ) ) return new WP_Error( 'slug_fail', 'Slug non valido.' );
		$mi_state['slug'] = $slug;
		return true;
	}
}
class MI_Place_Links {
	public static function save_from_request( $id ) {
		global $mi_state, $mi_fail;
		if ( ! empty( $mi_fail['maps'] ) ) return new WP_Error( 'maps_fail', 'Link mappa non valido.' );
		$mi_state['maps'] = 'updated';
		return true;
	}
}
class MI_Field_Schema {
	public static function sanitize_operational_profile( $v ) { return (string) $v ?: 'AUTOMATICO'; }
	public static function sanitize_configuration( $p, $e, $r ) { return array( 'profile' => $p, 'enabled' => $e, 'required' => $r ); }
	public static function has_high_impact_fields( $c ) { return false; }
	public static function sanitize_custom_fields( $f ) { return is_array( $f ) ? array_values( array_filter( $f, 'is_array' ) ) : array(); }
}
class MI_Room_Availability {
	public static function apply_inventory_change( $id, $overnight, $mgmt, $mode, $qty, $req ) {
		global $mi_state, $mi_fail;
		if ( ! empty( $mi_fail['inventory'] ) ) return new WP_Error( 'mi_room_inventory_save', $mi_fail['inventory'] );
		$mi_state['meta'][ $id ]['_mi_overnight_enabled']            = $overnight;
		$mi_state['meta'][ $id ]['_mi_accommodation_management']     = $mgmt;
		$mi_state['meta'][ $id ]['_mi_accommodation_inventory_mode'] = $mode;
		return true;
	}
}
class MI_Modello_Email {
	public static function salva_testo_portale( $id, $sub, $txt, $mode ) {
		global $mi_state, $mi_fail;
		if ( ! empty( $mi_fail['email'] ) ) return new WP_Error( 'email_fail', 'Testo email non valido.' );
		$mi_state['email'] = $txt;
		return true;
	}
}

class MI_Atomicity_DB {
	public function get_var( $sql ) {
		global $mi_nested;
		return $mi_nested;
	}
	public function query( $sql ) {
		global $mi_state, $mi_snap, $mi_tx_log, $mi_fail;
		$mi_tx_log[] = $sql;
		if ( 'START TRANSACTION' === $sql || 'SAVEPOINT mi_portal_event_save' === $sql ) {
			$mi_snap = $mi_state;
			return true;
		}
		if ( 'ROLLBACK' === $sql || 'ROLLBACK TO SAVEPOINT mi_portal_event_save' === $sql ) {
			if ( null !== $mi_snap ) $mi_state = $mi_snap;
			$mi_snap = null;
			return true;
		}
		if ( 'COMMIT' === $sql || 'RELEASE SAVEPOINT mi_portal_event_save' === $sql ) {
			if ( ! empty( $mi_fail['commit'] ) ) return false;
			$mi_snap = null;
			return true;
		}
		return true;
	}
}

class MI_Portal_Repository {
	private $db;
	public function __construct( $db ) { $this->db = $db; }
	public static function current() { global $wpdb; return new self( $wpdb ); }
	public function begin_savepoint( $name ) {
		$nested = $this->db->get_var( 'SELECT @@in_transaction' );
		if ( null === $nested ) return null;
		return false === $this->db->query( $nested ? 'SAVEPOINT ' . $name : 'START TRANSACTION' ) ? null : (int) $nested;
	}
	public function commit_savepoint( $nested, $name ) {
		return false !== $this->db->query( $nested ? 'RELEASE SAVEPOINT ' . $name : 'COMMIT' );
	}
	public function rollback_savepoint( $nested, $name ) {
		return false !== $this->db->query( $nested ? 'ROLLBACK TO SAVEPOINT ' . $name : 'ROLLBACK' );
	}
}
$wpdb = new MI_Atomicity_DB();
require_once ABSPATH . 'includes/trait-mi-portal-request-handlers.php';

final class MI_Atomicity_Harness {
	use MI_Portal_Request_Handlers;
	private static $portal_event_save = false;
	private static function risolvi_gestore_evento( $id, $create ) { return new WP_User(); }
	private static function save_date( $id, $key, $val ) { update_post_meta( $id, $key, $val ); }
	private static function copy_configuration( $from, $to ) {}
	public static function invoke( array $overrides = array() ) {
		$existing_event = (object) array( 'ID' => 42, 'post_status' => 'publish' );
		$event_id = 0;
		$error_field = '';
		$args = array(
			$existing_event,
			$overrides['existing_event_id'] ?? 42,
			$overrides['edit_version'] ?? 5,
			0,
			$overrides['title'] ?? 'Titolo nuovo',
			$overrides['description'] ?? 'Descrizione nuova',
			$overrides['slug'] ?? 'nuovo-slug',
			null,
			1,
			'',
			'2027-01-10T10:00',
			'',
			'',
			'',
			true,
			50,
			false,
			$overrides['overnight'] ?? '0',
			$overrides['inv_mode'] ?? 'KNOWN',
			array( 'SINGOLA' => 1 ),
			true,
			false,
			array(),
			'CALCULATED',
			array(),
			0,
			3000,
			true,
			'FULL_PAYMENT',
			'2027-01-05T10:00',
			'',
			'',
			'PERCENTAGE',
			0,
			array( 'BANK_TRANSFER' ),
			&$event_id,
			&$error_field,
		);
		$ref = new ReflectionMethod( __CLASS__, 'wizard_save_event_atomic' );
		$ref->setAccessible( true );
		$res = $ref->invokeArgs( null, $args );
		return array( 'result' => $res, 'error_field' => $error_field, 'event_id' => $event_id );
	}
}

function reset_fixture() {
	global $mi_state, $mi_cache, $mi_tx_log, $mi_nested, $mi_fail, $mi_snap;
	$mi_state = array(
		'post' => array( 42 => array( 'post_title' => 'Titolo originale', 'post_content' => 'Descrizione originale' ) ),
		'meta' => array( 42 => array(
			'_mi_portal_edit_version'        => 5,
			'_mi_overnight_enabled'          => '1',
			'_mi_accommodation_management'   => 'PREBOOKED',
			'_mi_accommodation_inventory_mode' => 'KNOWN',
			'_mi_event_starts_at'            => '2027-01-01T10:00',
		) ),
		'slug' => 'orig',
		'maps' => 'orig',
		'email' => 'orig',
	);
	$mi_cache = array();
	$mi_tx_log = array();
	$mi_nested = 0;
	$mi_fail = array();
	$mi_snap = null;
	MI_Management_Service::$on_lock = null;
	$_POST = array( 'accommodation_management' => 'PREBOOKED' );
}

$failed = 0;
function assert_eq( $label, $expected, $actual ) {
	global $failed;
	if ( $expected === $actual ) { echo "OK $label\n"; return; }
	$detail = is_wp_error( $actual ) ? 'WP_Error(' . $actual->get_error_message() . ')' : json_encode( $actual );
	echo "FAIL $label\n  expected: " . json_encode( $expected ) . "\n  actual:   " . $detail . "\n";
	$failed++;
}

// 1-3. Disattivazione pernottamento / riduzione inventario / cambio modalità con impegni attivi -> rollback integrale.
foreach ( array(
	'disattivazione pernottamento' => array( 'overnight' => '0', 'inv_mode' => 'KNOWN', 'msg' => 'Sono presenti impegni. Mantieni le camere dichiarate.' ),
	'riduzione inventario' => array( 'overnight' => '1', 'inv_mode' => 'KNOWN', 'msg' => 'Non puoi ridurre le camere singole.' ),
	'cambio a ON_DEMAND/DEFERRED' => array( 'overnight' => '1', 'inv_mode' => 'DEFERRED', 'msg' => 'Sono presenti impegni. Mantieni le camere dichiarate.' ),
) as $name => $case ) {
	reset_fixture();
	$baseline = $mi_state;
	$mi_fail['inventory'] = $case['msg'];
	$out = MI_Atomicity_Harness::invoke( array( 'overnight' => $case['overnight'], 'inv_mode' => $case['inv_mode'] ) );
	assert_eq( "$name restituisce WP_Error", true, is_wp_error( $out['result'] ) );
	assert_eq( "$name indica campo accommodation_management", 'accommodation_management', $out['error_field'] );
	assert_eq( "$name rollback completo DB", $baseline, $mi_state );
	assert_eq( "$name invalida cache posts/post_meta", true, in_array( 'posts:42', $mi_cache, true ) && in_array( 'post_meta:42', $mi_cache, true ) );
}

// 4. Versione modificata concorrentemente da un altro admin prima del lock.
reset_fixture();
$mi_state['meta'][42]['_mi_portal_edit_version'] = 6;
$baseline = $mi_state;
$out = MI_Atomicity_Harness::invoke( array( 'edit_version' => 5 ) );
assert_eq( 'concorrenza admin restituisce WP_Error', true, is_wp_error( $out['result'] ) );
assert_eq( 'concorrenza admin non modifica DB', $baseline, $mi_state );

// 5-9. Errori in post, slug, maps, email, commit -> rollback integrale.
foreach ( array( 'post', 'slug', 'maps', 'email', 'commit' ) as $step ) {
	reset_fixture();
	$baseline = $mi_state;
	$mi_fail[ $step ] = true;
	$out = MI_Atomicity_Harness::invoke();
	assert_eq( "errore $step restituisce WP_Error", true, is_wp_error( $out['result'] ) );
	assert_eq( "errore $step rollback completo DB", $baseline, $mi_state );
}

// 10. Savepoint annidato quando già in transazione.
reset_fixture();
$mi_nested = 1;
$out = MI_Atomicity_Harness::invoke();
assert_eq( 'savepoint annidato riesce', true, $out['result'] );
assert_eq( 'savepoint annidato usa SAVEPOINT e RELEASE', array( 'SAVEPOINT mi_portal_event_save', 'LOCK:42', 'RELEASE SAVEPOINT mi_portal_event_save' ), $mi_tx_log );

// 11. Ripetizione valida dopo errore riesce partendo dallo stato intatto.
reset_fixture();
$mi_fail['inventory'] = 'Sono presenti impegni.';
$baseline = $mi_state;
$fail_out = MI_Atomicity_Harness::invoke();
assert_eq( 'primo tentativo fallito invariato', $baseline, $mi_state );
$mi_fail = array();
$ok_out = MI_Atomicity_Harness::invoke( array( 'overnight' => '1', 'inv_mode' => 'KNOWN' ) );
assert_eq( 'secondo tentativo riuscito', true, $ok_out['result'] );
assert_eq( 'versione incrementata una sola volta', 6, $mi_state['meta'][42]['_mi_portal_edit_version'] );
assert_eq( 'titolo aggiornato', 'Titolo nuovo', $mi_state['post'][42]['post_title'] );

exit( $failed > 0 ? 1 : 0 );

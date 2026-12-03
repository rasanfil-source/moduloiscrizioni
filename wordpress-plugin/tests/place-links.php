<?php
define( 'ABSPATH', __DIR__ );
define( 'OBJECT', 'OBJECT' );
class WP_Error { public function __construct( $code, $message ) {} }
class MI_Event_Post_Type { const EVENT_TYPE = 'mi_event'; }
function is_wp_error( $value ) { return $value instanceof WP_Error; }
function wp_unslash( $value ) { return stripslashes( $value ); }
function sanitize_text_field( $value ) { return preg_replace( '/%[0-9a-f]{2}/i', '', $value ); }
function esc_url_raw( $url, $protocols ) { return str_starts_with( $url, 'https://' ) ? $url : ''; }
function wp_parse_url( $url, $part = -1 ) { return parse_url( $url, $part ); }
function get_post_meta( $id, $key, $single ) { return $GLOBALS['meta'][$id][$key] ?? ''; }
function update_post_meta( $id, $key, $value ) { $GLOBALS['meta'][$id][$key] = $value; }
function delete_post_meta( $id, $key ) { unset( $GLOBALS['meta'][$id][$key] ); }
function get_posts( $args ) {
	$owners = array();
	foreach ( $GLOBALS['meta'] as $id => $fields ) {
		if ( ($fields[MI_Place_Links::ALIAS_META] ?? '') === $args['meta_query'][0]['value'] ) $owners[] = $id;
	}
	return $owners;
}
function get_post( $id ) { return (object) array( 'post_status' => 'publish' ); }
function get_option( $key, $default ) { return $default; }
function get_page_by_path( $path, $output, $types ) { return null; }
function get_post_types( $args ) { return array( 'page' ); }
function wp_timezone() { return new DateTimeZone( 'Europe/Rome' ); }
function absint( $value ) { return abs( (int) $value ); }
function home_url( $path ) { return 'https://example.invalid/sito' . $path; }
function nocache_headers() {}
function do_action( ...$args ) {}
function wp_redirect( $url, $status, $source ) { throw new RuntimeException( $status . ' ' . $url ); }
function verify_place( $condition, $message ) { if ( ! $condition ) throw new LogicException( $message ); }
$wpdb = new class {
	public $prefix = 'wp_';
	function prepare( $query, $lock ) { return $query; }
	function get_var( $query ) { return 1; }
};
require __DIR__ . '/../modulo-iscrizioni/includes/class-mi-place-links.php';
$meta = array();
$url = 'https://www.google.it/maps/search/?api=1&query=Piazza%20San%20Pietro%2C%20Roma';
$_POST = array( 'mi_maps_place_alias' => 'posto', 'mi_maps_place_url' => $url );
verify_place( true === MI_Place_Links::save_from_request( 1 ), 'Save failed' );
verify_place( get_post_meta( 1, MI_Place_Links::URL_META, true ) === $url, 'Encoded URL changed' );
verify_place( is_wp_error( MI_Place_Links::save_from_request( 2 ) ), 'Active alias was reassigned' );
$_SERVER['REQUEST_URI'] = '/sito/posto/?origine=invito';
try {
	MI_Place_Links::route();
	throw new LogicException( 'Missing redirect' );
} catch ( RuntimeException $redirect ) {
	verify_place( $redirect->getMessage() === '302 ' . $url, 'Wrong redirect' );
}
update_post_meta( 1, '_mi_event_ends_at', '2000-01-01T10:00' );
verify_place( true === MI_Place_Links::save_from_request( 2 ), 'Expired alias still reserved' );
$_POST['mi_maps_place_url'] = 'https://example.invalid/maps';
verify_place( is_wp_error( MI_Place_Links::save_from_request( 2 ) ), 'Unexpected destination accepted' );
$_POST = array( 'mi_maps_place_alias' => '', 'mi_maps_place_url' => '' );
verify_place( true === MI_Place_Links::save_from_request( 2 ) && '' === get_post_meta( 2, MI_Place_Links::URL_META, true ), 'Removal failed' );
echo "Segnaposto Maps verificati.\n";

<?php
define( 'ABSPATH', __DIR__ );
require __DIR__ . '/../modulo-iscrizioni/includes/class-mi-shortcode.php';
function is_admin() { return false; }
function wp_doing_ajax() { return false; }
function wp_unslash( $s ) { return $s; }
function wp_parse_url( $s, $component ) { return parse_url( $s, $component ); }
function home_url( $path ) { return 'https://example.invalid/wp' . $path; }
function get_option( $key ) { return 'mi_public_slug_cammino' === $key ? 42 : false; }
function absint( $id ) { return abs( (int) $id ); }
function add_filter( $hook, $callback, ...$args ) { $GLOBALS['filters'][ $hook ] = $callback; }
class MI_Event_Post_Type { const EVENT_TYPE = 'mi_event'; }
$fixture = (object) array( 'ID' => 42, 'post_type' => 'mi_event', 'post_status' => 'publish' );
function get_post( $id ) { return 42 === $id ? $GLOBALS['fixture'] : null; }
class RegistrationQuery {
	public $post, $queried_object, $queried_object_id;
	public $found_posts = 4, $max_num_pages = 2, $mode;
	public function is_main_query() { return 'secondary' !== $this->mode; }
	public function __call( $name, $args ) { return $this->mode === $name; }
}
function verify_route( $ok ) {
	if ( ! $ok ) throw new RuntimeException( 'Percorso inatteso, riga ' . debug_backtrace()[0]['line'] );
}
$q = new RegistrationQuery();
$_SERVER['REQUEST_METHOD'] = 'GET';
foreach ( array(
	'/wp/?mi_iscrizione=42' => true, '/wp/?mi_iscrizione=42&utm_source=a' => true,
	'/wp/v/cammino/' => true, '/wp/v/cammino' => true, '/wp/v/manca' => false,
	'/v/cammino' => false, '/wp/' => false, '/wp/?mi_iscrizione=0' => false,
	'/wp/articolo?mi_iscrizione=42' => false, '/wp/?mi_iscrizione=42&et_fb=1' => false,
	'/wp/?mi_iscrizione=42&preview=true' => false, '/wp/?mi_iscrizione=42&rest_route=x' => false,
) as $url => $skip ) {
	$_SERVER['REQUEST_URI'] = $url;
	parse_str( parse_url( $url, PHP_URL_QUERY ) ?: '', $_GET );
	$before = $_GET;
	verify_route( ( $skip ? array( $fixture ) : null ) === MI_Shortcode::skip_registration_query( null, $q ) );
	if ( $skip ) verify_route( 42 === $q->post->ID && $fixture === $q->queried_object && 42 === $q->queried_object_id );
	verify_route( $_GET === $before );
}
verify_route( $filters['pre_handle_404']( false, $q ) && ! $filters['pre_handle_404']( false, clone $q ) );
$_GET = array( 'mi_iscrizione' => '42' );
$_SERVER['REQUEST_URI'] = '/wp/?mi_iscrizione=42';
foreach ( array( 'draft', 'private', 'trash' ) as $status ) {
	$fixture->post_status = $status;
	verify_route( null === MI_Shortcode::skip_registration_query( null, new RegistrationQuery() ) );
}
$fixture->post_status = 'publish';
$fixture->post_type = 'page';
verify_route( null === MI_Shortcode::skip_registration_query( null, new RegistrationQuery() ) );
$fixture->post_type = 'mi_event';
foreach ( array( 'secondary', 'is_preview', 'is_search', 'is_embed', 'is_feed', 'is_paged' ) as $mode ) {
	$q->mode = $mode;
	verify_route( null === MI_Shortcode::skip_registration_query( null, $q ) );
}
$q->mode = '';
verify_route( array( 7 ) === MI_Shortcode::skip_registration_query( array( 7 ), $q ) );
foreach ( array( 'themes/Divi/style.css', 'plugins/divi-builder/app.js', 'et-cache/page.css' ) as $asset ) {
	verify_route( '' === MI_Shortcode::filter_focused_divi_asset( 'test', '', '/wp-content/' . $asset ) );
}
verify_route( 'test' === MI_Shortcode::filter_focused_divi_asset( 'test', '', '/assets/public.css' ) );
$_GET = array();
verify_route( 'test' === MI_Shortcode::filter_focused_divi_asset( 'test', '', '/themes/Divi/style.css' ) );
echo "OK percorsi pubblici e filtri Divi\n";

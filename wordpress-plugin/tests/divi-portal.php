<?php
define( 'ABSPATH', __DIR__ . '/' );
define( 'MI_PLUGIN_DIR', dirname( __DIR__ ) . '/modulo-iscrizioni/' );
require MI_PLUGIN_DIR . 'includes/class-mi-portal.php';
require MI_PLUGIN_DIR . 'includes/class-mi-integrazione-divi.php';
function is_admin() { return $GLOBALS['admin']; }
function wp_doing_ajax() { return $GLOBALS['ajax']; }
function add_action( $hook, $callback ) {
	if ( 'et_builder_ready' === $hook ) $GLOBALS['builder'] = $callback;
}
class ET_Builder_Module {
	public function __construct() { $GLOBALS['instances']++; }
}
function check_divi( $portal, $admin, $action, $expected ) {
	$_GET = $portal ? array( 'mi_portal' => '1' ) : array();
	$_REQUEST = array( 'action' => $action );
	$GLOBALS['admin'] = $admin;
	$GLOBALS['ajax'] = '' !== $action;
	$GLOBALS['builder'] = null;
	MI_Integrazione_Divi::avvia();
	if ( is_callable( $GLOBALS['builder'] ) !== $expected ) throw new Exception( 'Registrazione Divi errata ' . $action );
}
check_divi( true, false, '', false );
foreach ( MI_Portal::PORTAL_AJAX_ACTIONS as $action ) check_divi( false, true, $action, false );
check_divi( true, true, '', true );
check_divi( false, true, 'et_builder', true );
check_divi( false, false, '', true );
$instances = 0;
call_user_func( $builder );
if ( 1 !== $instances ) throw new Exception( 'Modulo Divi non disponibile' );
echo "PASS Divi e portale\n";

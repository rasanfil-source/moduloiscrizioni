<?php
/**
 * Plugin Name: Modulo Iscrizioni
 * Description: Gestione essenziale di gruppi, eventi, capienza e iscrizioni.
 * Version: 3.28.51
 * Requires at least: 6.4
 * Requires PHP: 7.4
 * Author: HappyDuck
 * Text Domain: modulo-iscrizioni
 */

defined( 'ABSPATH' ) || exit;

define( 'MI_VERSION', '3.28.51' );
define( 'MI_PLUGIN_FILE', __FILE__ );
define( 'MI_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'MI_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

require_once MI_PLUGIN_DIR . 'includes/class-mi-database-requirements.php';
register_activation_hook( __FILE__, array( 'MI_Database_Requirements', 'activation_check' ) );
if ( ! MI_Database_Requirements::supported() ) {
	add_action( 'admin_notices', array( 'MI_Database_Requirements', 'notice' ) );
	return;
}

require_once MI_PLUGIN_DIR . 'includes/class-mi-assets.php';
add_filter( 'script_loader_src', array( 'MI_Assets', 'filter_url' ) );
add_filter( 'style_loader_src', array( 'MI_Assets', 'filter_url' ) );

require_once MI_PLUGIN_DIR . 'includes/class-mi-group-contacts.php';
// Prima spedisce la coda email; la proiezione della rubrica usa un solo gruppo per passaggio.
add_action( 'mi_sync_workspace_pending', array( 'MI_Group_Contacts', 'sync' ), 40 );
require_once MI_PLUGIN_DIR . 'includes/class-mi-activator.php';
require_once MI_PLUGIN_DIR . 'includes/class-mi-field-schema.php';
require_once MI_PLUGIN_DIR . 'includes/class-mi-extra-services.php';
require_once MI_PLUGIN_DIR . 'includes/class-mi-event-post-type.php';
require_once MI_PLUGIN_DIR . 'includes/class-mi-event-activity-migration.php';
require_once MI_PLUGIN_DIR . 'includes/class-mi-access.php';
require_once MI_PLUGIN_DIR . 'includes/class-mi-admin.php';
require_once MI_PLUGIN_DIR . 'includes/class-mi-modello-email.php';
require_once MI_PLUGIN_DIR . 'includes/class-mi-code-image.php';
require_once MI_PLUGIN_DIR . 'includes/class-mi-event-qr.php';
MI_Event_QR::boot();
require_once MI_PLUGIN_DIR . 'includes/class-mi-spedizione-email.php';
require_once MI_PLUGIN_DIR . 'includes/class-mi-email-jobs.php';
require_once MI_PLUGIN_DIR . 'includes/class-mi-booking-update-email.php';
require_once MI_PLUGIN_DIR . 'includes/class-mi-workspace-client.php';
require_once MI_PLUGIN_DIR . 'includes/class-mi-workspace-settings.php';
require_once MI_PLUGIN_DIR . 'includes/class-mi-travel.php';
require_once MI_PLUGIN_DIR . 'includes/class-mi-registration-service.php';
require_once MI_PLUGIN_DIR . 'includes/class-mi-event-projection.php';
require_once MI_PLUGIN_DIR . 'includes/class-mi-event-read-cache.php';
require_once MI_PLUGIN_DIR . 'includes/class-mi-rest-controller.php';
require_once MI_PLUGIN_DIR . 'includes/class-mi-shortcode.php';
require_once MI_PLUGIN_DIR . 'includes/class-mi-group-links.php';
MI_Group_Links::boot();
require_once MI_PLUGIN_DIR . 'includes/class-mi-place-links.php';
MI_Place_Links::boot();
require_once MI_PLUGIN_DIR . 'includes/class-mi-portal-payments.php';
require_once MI_PLUGIN_DIR . 'includes/class-mi-payment-ledger.php';
require_once MI_PLUGIN_DIR . 'includes/class-mi-portal.php';
require_once MI_PLUGIN_DIR . 'includes/class-mi-portal-pwa.php';
require_once MI_PLUGIN_DIR . 'includes/class-mi-web-push.php';
require_once MI_PLUGIN_DIR . 'includes/class-mi-public-balance.php';
require_once MI_PLUGIN_DIR . 'includes/class-mi-event-duplicator.php';
require_once MI_PLUGIN_DIR . 'includes/class-mi-event-deletion.php';
require_once MI_PLUGIN_DIR . 'includes/class-mi-portal-management.php';
require_once MI_PLUGIN_DIR . 'includes/class-mi-sheet-open.php';
require_once MI_PLUGIN_DIR . 'includes/class-mi-management-service.php';
require_once MI_PLUGIN_DIR . 'includes/class-mi-management-list.php';
require_once MI_PLUGIN_DIR . 'includes/class-mi-attendance-report.php';
require_once MI_PLUGIN_DIR . 'includes/class-mi-site-performance.php';
require_once MI_PLUGIN_DIR . 'includes/class-mi-integrazione-divi.php';
require_once MI_PLUGIN_DIR . 'includes/class-mi-plugin.php';

register_activation_hook( __FILE__, array( 'MI_Activator', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'MI_Activator', 'deactivate' ) );

add_action( 'mi_promote_available_places', static function ( $event_id ) {
	$event_id = absint( $event_id );
	try {
		$lease = MI_Event_Deletion::enter( $event_id );
		if ( is_wp_error( $lease ) ) throw new RuntimeException( $lease->get_error_message() );
		$reset_partial_attempts = (bool) get_option( 'mi_promote_reset_partial_attempts_' . $event_id, false );
		MI_Registration_Service::promote_available_places( $event_id, true, $reset_partial_attempts );
		if ( $reset_partial_attempts ) delete_option( 'mi_promote_reset_partial_attempts_' . $event_id );
		delete_option( 'mi_promote_failures_' . $event_id );
		delete_option( 'mi_promote_last_error_' . $event_id );
	} catch ( Throwable $error ) {
		$attempts = absint( get_option( 'mi_promote_failures_' . $event_id, 0 ) ) + 1;
		update_option( 'mi_promote_failures_' . $event_id, $attempts, false );
		update_option( 'mi_promote_last_error_' . $event_id, sanitize_text_field( $error->getMessage() ), false );
		$delays = array( MINUTE_IN_SECONDS, 5 * MINUTE_IN_SECONDS, 15 * MINUTE_IN_SECONDS, HOUR_IN_SECONDS, 6 * HOUR_IN_SECONDS );
		if ( isset( $delays[ $attempts - 1 ] ) ) {
			wp_schedule_single_event( time() + $delays[ $attempts - 1 ], 'mi_promote_available_places', array( $event_id ) );
		} else {
			error_log( 'MODULO ISCRIZIONI: promozione lista d’attesa interrotta dopo i tentativi previsti per l’evento ' . $event_id . ': ' . $error->getMessage() );
		}
	} finally {
		MI_Event_Deletion::release( $event_id );
	}
} );
MI_Plugin::instance()->boot();








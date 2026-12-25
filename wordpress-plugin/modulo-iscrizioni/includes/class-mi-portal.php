<?php

defined( 'ABSPATH' ) || exit;
require_once __DIR__ . '/class-mi-portal-repository.php';
require_once __DIR__ . '/class-mi-organization.php';
require_once __DIR__ . '/class-mi-event-limits.php';
require_once __DIR__ . '/class-mi-event-payment-schedule.php';
require_once __DIR__ . '/class-mi-rate-window.php';
require_once __DIR__ . '/class-mi-booking-search.php';
require_once __DIR__ . '/class-mi-amount.php';
require_once __DIR__ . '/class-mi-portal-event-card.php';
require_once __DIR__ . '/class-mi-event-workspace-sync.php';
require_once __DIR__ . '/class-mi-portal-event-save.php';

require_once __DIR__ . '/trait-mi-portal-communication-actions.php';
require_once __DIR__ . '/trait-mi-portal-event-actions.php';
require_once __DIR__ . '/trait-mi-portal-views.php';

require_once __DIR__ . '/trait-mi-portal-request-handlers.php';
require_once __DIR__ . '/trait-mi-portal-public-views.php';

final class MI_Portal {
	use MI_Portal_Request_Handlers;
	use MI_Portal_Public_Views;
	use MI_Portal_Communication_Actions;
	use MI_Portal_Event_Actions;
	use MI_Portal_Views;
	const PORTAL_AJAX_ACTIONS = array( 'mi_portal_payment', 'mi_portal_management', 'mi_wizard_payment_preview', 'mi_communication_events', 'mi_email_progress', 'mi_delete_event' );
	const SHORTCODE = 'mi_portale_gestione';
	const CUSTOM_COMMUNICATION_TYPES_OPTION = 'mi_custom_communication_types';
	private static $event_wizard_request = false;
	private static $portal_event_save = false;
	private static $notice_flash = null;
	private static $notice_loaded = false;
	public static function is_saving_event() {
		return self::$portal_event_save;
	}

	public static function boot() {
		add_action( 'save_post_page', array( __CLASS__, 'invalidate_page' ) );
		add_action( 'deleted_post', array( __CLASS__, 'invalidate_page' ), 10, 2 );
		add_shortcode( self::SHORTCODE, array( __CLASS__, 'render' ) );
		// Il portale autonomo deve terminare la richiesta prima che tema, builder e
		// plugin frontend eseguano i propri callback su template_redirect.
		add_action( 'template_redirect', array( __CLASS__, 'handle_actions' ), -100 );
		add_action( 'template_redirect', array( __CLASS__, 'open_card_payment' ), -95 );
		add_action( 'template_redirect', array( __CLASS__, 'render_virtual_page' ), -90 );
		add_filter( 'posts_pre_query', array( __CLASS__, 'skip_unused_main_query' ), 10, 2 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'wp_ajax_mi_communication_default_text', array( __CLASS__, 'ajax_communication_default_text' ) );
		add_action( 'wp_ajax_mi_wizard_payment_preview', array( __CLASS__, 'ajax_wizard_payment_preview' ) );
		add_action( 'wp_ajax_mi_communication_events', array( __CLASS__, 'ajax_communication_events' ) );
		// Dopo il logout, admin-ajax altrimenti restituisce solo "0". Non eseguire operazioni.
		foreach ( self::PORTAL_AJAX_ACTIONS as $action ) {
			add_action( 'wp_ajax_nopriv_' . $action, static function () {
				wp_send_json_error( array( 'code' => 'mi_session_expired', 'message' => 'Sessione scaduta. Accedi di nuovo al portale.' ), 401 );
			} );
		}
		add_action( 'wp_head', array( __CLASS__, 'portal_icon_links' ), 99 );
		add_action( 'send_headers', array( __CLASS__, 'secure_cancellation_headers' ) );
		add_action( 'mi_pulisci_bozze_cestinate', array( __CLASS__, 'purge_trashed_drafts' ) );
		add_action( 'mi_pulisci_bozze_cestinate', array( __CLASS__, 'archive_completed_event_sheets' ), 20 );
		add_action( 'mi_organizza_fogli_evento', array( __CLASS__, 'archive_completed_event_sheets' ) );
		add_action( 'mi_sync_workspace_event', array( __CLASS__, 'sincronizza_evento_in_coda' ) );
		add_action( 'save_post_' . MI_Event_Post_Type::EVENT_TYPE, array( __CLASS__, 'track_event_editor_version' ), 30, 3 );
	}

	/** Invalida le schede di modifica aperte quando un evento viene salvato dal pannello WordPress. */
	public static function track_event_editor_version( $post_id, $post, $update ) {
		if ( self::$portal_event_save || ! $update || ! $post || MI_Event_Post_Type::EVENT_TYPE !== $post->post_type || wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) return;
		$version = absint( get_post_meta( $post_id, '_mi_portal_edit_version', true ) );
		update_post_meta( $post_id, '_mi_portal_edit_version', $version + 1 );
	}

	private static function can_manage_communications() {
		return is_user_logged_in() && ! MI_Access::is_suspended() && ( current_user_can( 'mi_manage_communications' ) || current_user_can( 'manage_options' ) );
	}

	/** Restituisce solo il testo richiesto dal tipo selezionato nella schermata Comunicazioni. */
	public static function ajax_communication_default_text() {
		if ( ! self::can_manage_communications() ) wp_send_json_error( array( 'message' => 'Accesso non consentito.' ), 403 );
		check_ajax_referer( 'mi_communication_default_text', 'nonce' );
		$type = strtoupper( sanitize_key( wp_unslash( $_POST['template_type'] ?? '' ) ) );
		$allowed = array( 'PRE_DEPARTURE_REMINDER', 'PARTICIPATION_CANCELLATION_REMINDER', 'BALANCE_REMINDER', 'SIMILAR_EVENTS_INVITE', 'TRAVEL_DRIVER_SUMMARY' );
		$custom = self::custom_communication_types();
		if ( ! in_array( $type, $allowed, true ) && ! isset( $custom[ $type ] ) ) wp_send_json_error( array( 'message' => 'Tipo di comunicazione non valido.' ), 400 );
		wp_send_json_success( array( 'message' => MI_Modello_Email::default_communication_message( $type ), 'help' => MI_Modello_Email::default_communication_help( $type ) ) );
	}

	/** Il portale autonomo non usa gli articoli della home; le query delle schede restano normali. */
	public static function skip_unused_main_query( $posts, $query ) {
		if ( null !== $posts || is_admin() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) return $posts;
		if ( empty( $_GET['mi_portal'] ) || ! $query->is_main_query() ) return $posts;
		$query->found_posts = 0;
		$query->max_num_pages = 0;
		return array();
	}

	/** La cancellazione definitiva passa sempre dalla procedura coordinata. */
	public static function purge_trashed_drafts() {
		// L'eliminazione richiede una verifica e può essere ripresa dal punto raggiunto.
	}

	/** Allinea i fogli alla stessa distinzione tra eventi correnti e passati mostrata nel portale. */
	public static function archive_completed_event_sheets() {
		// Tre eventi per esecuzione: le chiamate Drive proseguono anche dopo un
		// timeout HTTP. Il cursore evita che gli eventi oltre i primi 200 siano ignorati.
		$events = array_map( 'intval', get_posts( array( 'post_type' => MI_Event_Post_Type::EVENT_TYPE, 'post_status' => array( 'publish', 'draft', 'private' ), 'numberposts' => -1, 'fields' => 'ids', 'orderby' => 'ID', 'order' => 'ASC', 'meta_key' => '_mi_operational_sheet_id', 'no_found_rows' => true ) ) );
		$cursor = (int) get_option( 'mi_sheet_organization_cursor', 0 );
		$remaining = array_values( array_filter( $events, static function ( $id ) use ( $cursor ) { return $id > $cursor; } ) );
		$batch = array_slice( $remaining, 0, 3 );
		if ( ! $batch ) { delete_option( 'mi_sheet_organization_cursor' ); return; }
		$fogli = array_map( static function ( $id ) { return array( 'id_evento' => (string) $id, 'id_foglio' => (string) get_post_meta( $id, '_mi_operational_sheet_id', true ) ); }, $batch );
		$verifica = MI_Workspace_Client::request( 'VERIFICA_FOGLI_EVENTO', array( 'fogli' => $fogli, 'direct_projection' => true ) );
		if ( ! is_wp_error( $verifica ) ) foreach ( (array) ( $verifica['stati'] ?? array() ) as $stato ) {
			$id = absint( $stato['id_evento'] ?? 0 );
			if ( ! in_array( $id, $batch, true ) ) continue;
			if ( isset( $stato['ok'] ) && true !== $stato['ok'] ) {
				update_post_meta( $id, '_mi_sheet_unavailable', '1' );
				continue;
			}
			if ( ! array_key_exists( 'esiste', $stato ) ) continue;
			delete_post_meta( $id, '_mi_sheet_unavailable' );
			if ( empty( $stato['esiste'] ) ) update_post_meta( $id, '_mi_sheet_missing', '1' );
			else delete_post_meta( $id, '_mi_sheet_missing' );
		}
		$correnti = $passati = $versions = array();
		foreach ( $batch as $event_id ) {
			$passato = self::event_in_history( $event_id );
			// Anche la sostituzione del file deve invalidare lo stato già confermato.
			$version = get_post_meta( $event_id, '_mi_operational_sheet_id', true ) . '|' . ( $passato ? 'past' : 'current' );
			if ( $version === get_post_meta( $event_id, '_mi_sheet_organization', true ) ) continue;
			$versions[ $event_id ] = $version;
			if ( $passato ) $passati[] = (string) $event_id;
			else $correnti[] = (string) $event_id;
		}
		if ( $versions ) {
			$map_sheet = static function ( $id ) { return array( 'id_evento' => (string) $id, 'id_foglio' => (string) get_post_meta( (int) $id, '_mi_operational_sheet_id', true ) ); };
			$result = MI_Workspace_Client::request( 'ORGANIZZA_FOGLI_EVENTO', array( 'fogli_correnti' => array_map( $map_sheet, $correnti ), 'fogli_passati' => array_map( $map_sheet, $passati ), 'direct_projection' => true ) );
			// L'ok della busta non garantisce il successo di ogni singolo spostamento.
			if ( ! is_wp_error( $result ) ) foreach ( (array) ( $result['risultati'] ?? array() ) as $item ) {
				$id = absint( $item['id_evento'] ?? 0 );
				if ( empty( $item['ok'] ) || ! isset( $versions[ $id ] ) ) continue;
				update_post_meta( $id, '_mi_sheet_organization', $versions[ $id ] );
				if ( in_array( (string) $id, $passati, true ) ) update_post_meta( $id, '_mi_sheet_archived_at', current_time( 'mysql', true ) );
				else delete_post_meta( $id, '_mi_sheet_archived_at' );
			}
		}
		// Gli errori non sono certificati: saranno ritentati nel ciclo giornaliero
		// evento successivo, lasciando spazio agli altri eventi tra un nuovo tentativo e l'altro.
		if ( count( $remaining ) > count( $batch ) ) {
			update_option( 'mi_sheet_organization_cursor', max( $batch ), false );
			if ( ! wp_next_scheduled( 'mi_organizza_fogli_evento' ) ) wp_schedule_single_event( time() + 60, 'mi_organizza_fogli_evento' );
		} else delete_option( 'mi_sheet_organization_cursor' );
	}

	public static function secure_cancellation_headers() {
		if ( ( empty( $_GET['mi_cancel_participant'] ) || empty( $_GET['mi_cancel_token'] ) ) && empty( $_GET['mi_cancel_demo'] ) && empty( $_GET['mi_status'] ) && empty( $_GET['mi_waitlist_offer'] ) && empty( $_GET['mi_group_unsubscribe'] ) && empty( $_GET['mi_group_unsubscribe_result'] ) ) return;
		header( 'Referrer-Policy: no-referrer' );
		header( 'X-Robots-Tag: noindex, nofollow, noarchive', true );
	}

	private static function needs_portal_script() {
		return is_user_logged_in() && ! self::is_public_response_view() && ! MI_Access::is_suspended() && ( current_user_can( 'mi_portal_access' ) || current_user_can( 'manage_options' ) );
	}

	private static function needs_management_script() {
		return self::needs_portal_script() && in_array( self::current_view(), array( 'management', 'registrations', 'groups' ), true );
	}

	private static function needs_management_styles() {
		return self::needs_management_script();
	}

	private static function is_public_response_view() {
		foreach ( array( 'mi_status', 'mi_waitlist_offer', 'mi_cancel_participant', 'mi_cancel_token', 'mi_cancel_result', 'mi_cancel_demo', 'mi_group_unsubscribe', 'mi_group_unsubscribe_result' ) as $flag ) {
			if ( ! empty( $_GET[ $flag ] ) ) return true;
		}
		return false;
	}

	private static function needs_payment_assets() {
		return self::needs_portal_script() && in_array( self::current_view(), array( 'payments', 'payment-report' ), true ) && MI_Portal_Payments::allowed();
	}

	private static function current_view() {
		// La schermata iniziale e le risorse condizionali restano allineate anche all'apertura dalla PWA.
		return sanitize_key( wp_unslash( $_GET['mi_portal_view'] ?? 'management' ) );
	}

	public static function assets() {
		if ( ! is_singular() && empty( $_GET['mi_portal'] ) && empty( $_GET['mi_status'] ) && empty( $_GET['mi_waitlist_offer'] ) ) return;
		$post = get_post();
		if ( empty( $_GET['mi_portal'] ) && empty( $_GET['mi_status'] ) && empty( $_GET['mi_waitlist_offer'] ) && ( ! $post || ! has_shortcode( $post->post_content, self::SHORTCODE ) ) ) return;
		if ( ! empty( $_GET['mi_status'] ) ) wp_enqueue_script( 'mi-core', MI_PLUGIN_URL . 'assets/core.js', array(), MI_VERSION, array( 'in_footer' => true, 'strategy' => 'defer' ) );
		wp_enqueue_style( 'mi-ui-tokens', MI_PLUGIN_URL . 'assets/ui-tokens.css', array(), MI_VERSION );
		wp_enqueue_style( 'mi-portal', MI_PLUGIN_URL . 'assets/portal.css', array( 'mi-ui-tokens' ), MI_VERSION );
		if ( self::needs_portal_script() || ! empty( $_GET['mi_waitlist_offer'] ) ) wp_enqueue_script( 'mi-dialog', MI_PLUGIN_URL . 'assets/dialog.js', array(), MI_VERSION, array( 'in_footer' => true, 'strategy' => 'defer' ) );
		if ( self::needs_portal_script() || ! empty( $_GET['mi_waitlist_offer'] ) ) wp_enqueue_script( 'mi-form-submit', MI_PLUGIN_URL . 'assets/form-submit.js', array( 'mi-dialog' ), MI_VERSION, array( 'in_footer' => true, 'strategy' => 'defer' ) );
		if ( self::needs_portal_script() ) wp_enqueue_script( 'mi-portal', MI_PLUGIN_URL . 'assets/portal.js', array( 'mi-form-submit' ), MI_VERSION, array( 'in_footer' => true, 'strategy' => 'defer' ) );
		if ( self::needs_portal_script() && 'communications' === self::current_view() ) wp_enqueue_script( 'mi-portal-communications', MI_PLUGIN_URL . 'assets/portal-communications.js', array( 'mi-portal' ), MI_VERSION, array( 'in_footer' => true, 'strategy' => 'defer' ) );
		if ( self::needs_management_script() ) wp_enqueue_script( 'mi-portal-management', MI_PLUGIN_URL . 'assets/portal-management.js', array( 'mi-form-submit' ), MI_VERSION, array( 'in_footer' => true, 'strategy' => 'defer' ) );
		if ( self::needs_management_styles() ) wp_enqueue_style( 'mi-portal-management', MI_PLUGIN_URL . 'assets/portal-management.css', array( 'mi-portal' ), MI_VERSION );
		if ( self::needs_payment_assets() ) {
			wp_enqueue_style( 'mi-portal-payments', MI_PLUGIN_URL . 'assets/portal-payments.css', array( 'mi-portal' ), MI_VERSION );
			wp_enqueue_script( 'mi-portal-payments', MI_PLUGIN_URL . 'assets/portal-payments.js', array(), MI_VERSION, array( 'in_footer' => true, 'strategy' => 'defer' ) );
		}
	}

	/** Usa l'identità operativa soltanto nella Segreteria eventi, senza alterare le pagine pubbliche. */
	public static function portal_icon_links() {
		if ( ! empty( $_GET['mi_status'] ) || ! empty( $_GET['mi_waitlist_offer'] ) ) return;
		$is_portal = ! empty( $_GET['mi_portal'] );
		if ( ! $is_portal ) {
			if ( ! is_singular() ) return;
			$post = get_post();
			if ( ! $post || ! has_shortcode( $post->post_content, self::SHORTCODE ) ) return;
		}
		$icon = 'assets/portal-icon-32.png';
		$asset_url = MI_PLUGIN_URL . $icon . '?ver=' . rawurlencode( MI_VERSION );
		$ico = 'assets/segreteria-eventi.ico';
		$ico_url = MI_PLUGIN_URL . $ico . '?ver=' . rawurlencode( MI_VERSION );
		echo '<link rel="shortcut icon" type="image/x-icon" href="' . esc_url( $ico_url ) . '">';
		echo '<link rel="icon" type="image/png" href="' . esc_url( $asset_url ) . '">';
		$apple_icon = class_exists( 'MI_Portal_PWA' ) ? MI_Portal_PWA::apple_icon() : '';
		echo '<link rel="apple-touch-icon" sizes="' . ( $apple_icon ? '192x192' : '180x180' ) . '" href="' . esc_url( $apple_icon ?: MI_PLUGIN_URL . 'assets/portal-icon-180.png?ver=' . rawurlencode( MI_VERSION ) ) . '">';
		if ( class_exists( 'MI_Portal_PWA' ) ) MI_Portal_PWA::render_head();
	}

	/** Crea o riallinea il foglio operativo e conserva tutti i collegamenti restituiti. */
	private static function accoda_evento_workspace( $event_id ) {
		MI_Event_Workspace_Sync::queue( $event_id );
	}

	private static function pianifica_evento_workspace( $event_id, $delay ) {
		MI_Event_Workspace_Sync::schedule( $event_id, $delay );
	}

	public static function sincronizza_evento_in_coda( $event_id ) {
		MI_Event_Workspace_Sync::sync_queued( $event_id );
	}

	private static function prepara_produzioni_workspace( $event_id, $stato ) {
		return MI_Event_Workspace_Sync::prepare( $event_id, $stato );
	}

	/** Individua un solo gestore responsabile, senza ampliare implicitamente l'accesso ai dati. */
	private static function risolvi_gestore_evento( $event_id, $obbligatorio ) {
		return MI_Event_Workspace_Sync::resolve_manager( $event_id, $obbligatorio );
	}

	private static function operator_roles() {
		$roles = array(
			'mi_registration_manager'   => 'Gestore iscrizioni — tutto il servizio',
			'mi_group_manager'          => 'Gestore gruppo — gruppi assegnati',
			'mi_assigned_event_manager' => 'Gestore evento — eventi assegnati',
		);
		if ( ! current_user_can( 'manage_options' ) ) unset( $roles['mi_registration_manager'] );
		return $roles;
	}

	private static function editable_operator( $user, $roles ) {
		if ( ! $user || (int) $user->ID === get_current_user_id() || user_can( $user, 'manage_options' ) ) return false;
		if ( ! current_user_can( 'manage_options' ) && ( user_can( $user, 'mi_manage_module_users' ) || array_diff( (array) $user->roles, array_keys( $roles ) ) ) ) return false;
		return (bool) array_intersect( array_keys( $roles ), (array) $user->roles );
	}

	private static function can_manage_module_users() {
		return ! MI_Access::is_suspended() && ( current_user_can( 'manage_options' ) || current_user_can( 'mi_manage_module_users' ) );
	}

	private static function save_operator_scope( $user_id, $role, $groups, $events ) {
		$previous_events = get_user_meta( $user_id, '_mi_event_scope', true );
		$previous_events = array_values( array_filter( array_map( 'absint', is_array( $previous_events ) ? $previous_events : array() ) ) );
		if ( 'mi_group_manager' === $role ) update_user_meta( $user_id, '_mi_activity_scope', $groups ); else delete_user_meta( $user_id, '_mi_activity_scope' );
		if ( 'mi_assigned_event_manager' === $role ) {
			update_user_meta( $user_id, '_mi_event_scope', $events );
			foreach ( $events as $event_id ) update_post_meta( $event_id, '_mi_manager_user_id', $user_id );
		} else {
			$events = array();
			delete_user_meta( $user_id, '_mi_event_scope' );
		}
		foreach ( array_diff( $previous_events, $events ) as $event_id ) {
			if ( $user_id === absint( get_post_meta( $event_id, '_mi_manager_user_id', true ) ) ) delete_post_meta( $event_id, '_mi_manager_user_id' );
		}
	}

	private static function limit_text_lines( $value, $maximum_lines, $maximum_characters ) {
		$lines = preg_split( '/\R/u', (string) $value );
		$lines = array_slice( is_array( $lines ) ? $lines : array(), 0, max( 1, (int) $maximum_lines ) );
		return mb_substr( implode( "\n", $lines ), 0, max( 1, (int) $maximum_characters ) );
	}

	private static function notice_destination( array $args ) {
		return implode( '|', array(
			sanitize_key( $args['mi_portal_view'] ?? 'manage' ),
			(string) absint( $args['mi_portal_event'] ?? 0 ),
			(string) absint( $args['mi_portal_edit'] ?? 0 ),
			sanitize_key( $args['mi_comm_job'] ?? '' ),
			sanitize_key( $args['mi_comm_preview'] ?? '' ),
			(string) absint( $args['mi_portal_group'] ?? 0 ),
		) );
	}

	private static function current_notice_destination() {
		return self::notice_destination( array(
			'mi_portal_view'    => $_GET['mi_portal_view'] ?? 'manage',
			'mi_portal_event'   => $_GET['mi_portal_event'] ?? 0,
			'mi_portal_edit'    => $_GET['mi_portal_edit'] ?? 0,
			'mi_comm_job'       => $_GET['mi_comm_job'] ?? '',
			'mi_comm_preview'   => $_GET['mi_comm_preview'] ?? '',
			'mi_portal_group'   => $_GET['mi_portal_group'] ?? 0,
		) );
	}

	private static function remember_notice( $message, $error = false, $event_id = 0, $outputs = false, $destination = '', $field = '', $restore = false ) {
		if ( ! is_user_logged_in() ) return '';
		$user_id = get_current_user_id();
		if ( ! $user_id ) return '';
		$token = bin2hex( random_bytes( 16 ) );
		set_transient( 'mi_portal_notice_' . $user_id . '_' . $token, array(
			'message'     => (string) $message,
			'error'       => (bool) $error,
			'event_id'    => absint( $event_id ),
			'outputs'     => (bool) $outputs,
			'field'       => (string) $field,
			'restore'     => (bool) $restore,
			'user_id'     => $user_id,
			'destination' => (string) $destination,
			'expires'     => time() + 5 * MINUTE_IN_SECONDS,
		), 5 * MINUTE_IN_SECONDS );
		return $token;
	}

	private static function redirect_with_notice( array $args, $message, $error = false, $event_id = 0, $outputs = false, $field = '', $restore = false, $url = null ) {
		$token = self::remember_notice( $message, $error, $event_id, $outputs, self::notice_destination( $args ), $field, $restore );
		if ( $token ) $args['mi_portal_notice'] = $token;
		unset( $args['mi_portal_message'], $args['mi_portal_error'] );
		wp_safe_redirect( add_query_arg( $args, $url ?? self::url() ) );
		exit;
	}

	private static function redirect_communication_preview( $token, $message, $error = false ) {
		self::redirect_with_notice( array( 'mi_portal_view' => 'communications', 'mi_comm_preview' => $token ), $message, $error, 0, false, '', false, self::base_url() );
	}

	private static function redirect_portal_result( $message, $error, $view ) {
		self::redirect_with_notice( array( 'mi_portal' => '1', 'mi_portal_view' => sanitize_key( $view ) ), $message, $error );
	}

	/** Calcola la chiusura automatica, abbassandola alla prima scadenza futura di pagamento. */
	private static function automatic_closing( $starts_at, $first_deadline ) {
		$start = DateTimeImmutable::createFromFormat( '!Y-m-d\TH:i', (string) $starts_at, wp_timezone() );
		if ( ! $start ) return '';
		$closing = $start->modify( '-30 minutes' )->format( 'Y-m-d\TH:i' );
		$now = current_time( 'Y-m-d\TH:i' );
		return ( $first_deadline && $first_deadline < $closing && $first_deadline >= $now ) ? $first_deadline : $closing;
	}

	/** Prima scadenza di pagamento salvata; vuota per eventi gratuiti o senza incasso. */
	private static function stored_first_payment_deadline( $event_id ) {
		$pricing_mode = strtoupper( (string) get_post_meta( $event_id, '_mi_pricing_mode', true ) );
		if ( 'ZERO' === $pricing_mode ) return '';
		$legacy = (string) get_post_meta( $event_id, '_mi_payment_deadline_at', true );
		$mode = (string) get_post_meta( $event_id, '_mi_economic_mode', true );
		if ( 'DEPOSIT_BALANCE' === $mode ) return (string) ( get_post_meta( $event_id, '_mi_deposit_deadline_at', true ) ?: $legacy );
		if ( 'FULL_PAYMENT' === $mode ) return (string) ( get_post_meta( $event_id, '_mi_full_payment_deadline_at', true ) ?: $legacy );
		return '';
	}

	/** Restituisce true se esistono registrazioni; in caso di errore SQL interrompe il salvataggio. */
	private static function event_has_registrations( $event_id ) {
		$repo = MI_Portal_Repository::current();
		$row = $repo->registration_exists( $event_id );
		if ( $repo->failed() ) return new WP_Error( 'mi_registration_check_unavailable', 'Non è stato possibile verificare le iscrizioni già presenti. Riprova senza salvare.' );
		return (bool) $row;
	}

	/** Evita di ridurre i posti sotto le iscrizioni attive o di lasciare persone senza lista d’attesa. */
	private static function validate_capacity_change( $event_id, $capacity, $waitlist_enabled = null, $previous_capacity = null ) {
		return MI_Event_Limits::validate_capacity_change( $event_id, $capacity, $waitlist_enabled, $previous_capacity );
	}

	// Anche cestino e ripristino passano per save_post_page.
	public static function invalidate_page( $id, $post = null ) {
		if ( $post && 'page' !== $post->post_type ) return;
		delete_option( 'mi_portal_page_cache' );
	}

	public static function url() {
		$cached = get_option( 'mi_portal_page_cache' );
		if ( is_array( $cached ) && isset( $cached['id'] ) && is_int( $cached['id'] ) && $cached['id'] > 0 ) {
			$page = get_post( $cached['id'] );
			if ( $page && 'page' === $page->post_type && 'publish' === $page->post_status && has_shortcode( $page->post_content, self::SHORTCODE ) ) {
				return get_permalink( $page );
			}
		} elseif ( is_array( $cached ) && isset( $cached['miss'] ) && is_int( $cached['miss'] )
			&& $cached['miss'] <= time() && $cached['miss'] > time() - 6 * HOUR_IN_SECONDS ) {
			return add_query_arg( 'mi_portal', '1', home_url( '/' ) );
		}

		$pages = get_posts( array( 'post_type' => 'page', 'post_status' => 'publish', 'numberposts' => -1, 's' => '[' . self::SHORTCODE ) );
		foreach ( $pages as $page ) {
			if ( ! has_shortcode( $page->post_content, self::SHORTCODE ) ) continue;
			update_option( 'mi_portal_page_cache', array( 'id' => (int) $page->ID ), false );
			return get_permalink( $page );
		}
		update_option( 'mi_portal_page_cache', array( 'miss' => time() ), false );
		return add_query_arg( 'mi_portal', '1', home_url( '/' ) );
	}

	public static function participant_cancel_url( $participant_id, $token ) {
		return add_query_arg( array( 'mi_cancel_participant' => absint( $participant_id ), 'mi_cancel_token' => (string) $token ), self::url() );
	}

	public static function group_contact_revocation_url( $token ) {
		return add_query_arg( array( 'mi_portal' => '1', 'mi_group_unsubscribe' => (string) $token ), home_url( '/' ) );
	}

	public static function waitlist_offer_url( $registration_id, $token ) {
		return add_query_arg( array( 'mi_waitlist_offer' => absint( $registration_id ), 'mi_waitlist_token' => (string) $token ), home_url( '/' ) );
	}

	public static function status_url( $registration_id, $order_code, $email ) {
		$repo = MI_Portal_Repository::current();
		$event_id = $repo->registration_event( $registration_id, $order_code );
		return add_query_arg( array( 'mi_status' => '1', 'evento' => $event_id, 'ordine' => sanitize_text_field( (string) $order_code ), 'token' => MI_Registration_Service::public_status_token( $registration_id, $order_code, $email ) ), home_url( '/' ) );
	}

	public static function card_attempt_key( $token, $stage, $cents ) {
		return 'mi_card_attempt_' . hash( 'sha256', $token . '|' . $stage . '|' . (int) $cents );
	}

	public static function open_card_payment() {
		if ( 'card' !== ( $_GET['mi_status'] ?? '' ) ) return;
		$event_id = absint( $_GET['evento'] ?? 0 );
		$order = sanitize_text_field( wp_unslash( $_GET['ordine'] ?? '' ) );
		$token = sanitize_text_field( wp_unslash( $_GET['token'] ?? '' ) );
		$stage = sanitize_key( wp_unslash( $_GET['rata'] ?? '' ) );
		$cents = absint( $_GET['importo'] ?? 0 );
		$result = $event_id && $order && $token ? MI_Registration_Service::public_status( $order, '', $token, $event_id ) : null;
		$destination = '';
		if ( is_array( $result ) && $cents > 0 && $cents === $result['next_payment_cents'] && $stage === $result['next_payment_stage'] && in_array( 'CARD', $result['payment_methods'], true ) ) {
			$destination = esc_url_raw( MI_Public_Balance::payment_config( $event_id )['cardUrl'] ?? '', array( 'https' ) );
		}
		nocache_headers();
		header( 'Referrer-Policy: no-referrer' );
		if ( $destination ) {
			// Le scansioni automatiche possono aprire l’URL, ma non attestano un clic.
			if ( 'GET' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) && '?1' === ( $_SERVER['HTTP_SEC_FETCH_USER'] ?? '' ) ) {
				set_transient( self::card_attempt_key( $token, $stage, $cents ), 1, MONTH_IN_SECONDS );
			}
			wp_redirect( $destination, 302 );
			exit;
		}
		wp_safe_redirect( add_query_arg( array( 'mi_status' => 'balance', 'evento' => $event_id, 'ordine' => $order, 'token' => $token ), home_url( '/' ) ) );
		exit;
	}
	public static function balance_url( $registration_id, $order_code, $email ) {
		return add_query_arg( 'mi_status', 'balance', self::status_url( $registration_id, $order_code, $email ) );
	}

	public static function render_virtual_page() {
		$status_event = absint( $_GET['evento'] ?? 0 );
		$protected = ! empty( $_GET['mi_status'] ) && $status_event && '1' === get_post_meta( $status_event, '_mi_balance_phone_check', true ) && in_array( get_post_meta( $status_event, '_mi_economic_mode', true ), array( 'FULL_PAYMENT', 'DEPOSIT_BALANCE' ), true ) && 'ZERO' !== get_post_meta( $status_event, '_mi_pricing_mode', true );
		if ( 'balance' === (string) ( $_GET['mi_status'] ?? '' ) && ! empty( $_GET['ordine'] ) && ! empty( $_GET['token'] ) ) {
			$code = sanitize_text_field( wp_unslash( $_GET['ordine'] ) );
			$requested_event = absint( $_GET['evento'] ?? 0 );
			$verified = MI_Registration_Service::public_status( $code, '', sanitize_text_field( wp_unslash( $_GET['token'] ) ), $requested_event );
			if ( is_array( $verified ) && ! empty( $verified['collectible'] ) ) {
				$repo = MI_Portal_Repository::current();
				$verified_event = absint( $verified['event_id'] );
				$registration = $repo->verified_booking( $verified['order_code'], $verified_event );
				$participants = $registration ? $repo->active_participants( $registration['id'] ) : array();
				$prefill_people = array_map( static function ( $participant ) { return array( 'row' => (int) $participant['id'], 'nome' => $participant['first_name'], 'cognome' => $participant['last_name'] ); }, $participants ?: array() );
				$prefill = $prefill_people ? array_merge( $prefill_people[0], array( 'people' => $prefill_people ) ) : array();
				MI_Public_Balance::render( $verified_event, $prefill ); exit;
			}
		}
		if ( $protected && 'balance' === (string) $_GET['mi_status'] ) { MI_Public_Balance::render( $status_event ); exit; }
		if ( empty( $_GET['mi_portal'] ) && empty( $_GET['mi_status'] ) && empty( $_GET['mi_waitlist_offer'] ) && empty( $_GET['mi_group_unsubscribe'] ) && empty( $_GET['mi_group_unsubscribe_result'] ) ) return;
		status_header( 200 );
		nocache_headers();
		$is_event_panel_request = ! empty( $_GET['mi_portal_event_panel'] ) && 'xmlhttprequest' === strtolower( sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_REQUESTED_WITH'] ?? '' ) ) );
		if ( $is_event_panel_request ) {
			if ( ! is_user_logged_in() || ( ! current_user_can( 'mi_portal_access' ) && ! current_user_can( 'manage_options' ) ) ) wp_die( 'Accesso non consentito.', 403 );
			$event_id = absint( $_GET['mi_portal_event'] ?? 0 );
			if ( ! $event_id || ! MI_Access::can_access_event( $event_id ) ) wp_die( 'Evento non accessibile.', 403 );
			header( 'Content-Type: text/html; charset=' . get_option( 'blog_charset' ) );
			echo '<div id="mi-event-inline-panel-' . esc_attr( $event_id ) . '" class="mi-event-inline-panel" data-mi-event-inline-panel data-mi-event-id="' . esc_attr( $event_id ) . '">';
			self::event_management_card( $event_id );
			echo '</div>';
			exit;
		}
		$is_detail_request = ! empty( $_GET['mi_portal_booking'] ) && 'xmlhttprequest' === strtolower( sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_REQUESTED_WITH'] ?? '' ) ) );
		if ( $is_detail_request ) {
			if ( ! is_user_logged_in() || ( ! current_user_can( 'mi_portal_access' ) && ! current_user_can( 'manage_options' ) ) ) wp_die( 'Accesso non consentito.', 403 );
			header( 'Content-Type: text/html; charset=' . get_option( 'blog_charset' ) );
			self::booking_detail( absint( $_GET['mi_portal_booking'] ) );
			exit;
		}
		$asset_version = rawurlencode( MI_VERSION );
		$page_title = ! empty( $_GET['mi_group_unsubscribe'] ) || ! empty( $_GET['mi_group_unsubscribe_result'] ) ? 'Revoca informazioni eventi simili' : ( ! empty( $_GET['mi_status'] ) ? 'Stato dell’iscrizione' : ( ! empty( $_GET['mi_waitlist_offer'] ) ? 'Posto disponibile' : ( ! empty( $_GET['mi_cancel_result'] ) ? 'Esito annullamento' : 'Segreteria eventi' ) ) );
		?><!doctype html>
		<html <?php language_attributes(); ?>>
		<head>
			<meta charset="<?php bloginfo( 'charset' ); ?>">
			<meta name="viewport" content="width=device-width,initial-scale=1">
			<meta name="robots" content="noindex,nofollow,noarchive">
			<meta name="referrer" content="no-referrer">
			<title><?php echo esc_html( get_bloginfo( 'name' ) . ' — ' . $page_title ); ?></title>
			<?php self::portal_icon_links(); ?>
			<link rel="stylesheet" href="<?php echo esc_url( MI_Assets::filter_url( MI_PLUGIN_URL . 'assets/ui-tokens.css?ver=' . $asset_version ) ); ?>">
			<link rel="stylesheet" href="<?php echo esc_url( MI_Assets::filter_url( MI_PLUGIN_URL . 'assets/portal.css?ver=' . $asset_version ) ); ?>">
			<?php if ( self::needs_payment_assets() ) : ?><link rel="stylesheet" href="<?php echo esc_url( MI_Assets::filter_url( MI_PLUGIN_URL . 'assets/portal-payments.css?ver=' . $asset_version ) ); ?>"><?php endif; ?>
			<?php if ( self::needs_management_styles() ) : ?><link rel="stylesheet" href="<?php echo esc_url( MI_Assets::filter_url( MI_PLUGIN_URL . 'assets/portal-management.css?ver=' . $asset_version ) ); ?>"><?php endif; ?>
		</head>
		<body class="mi-portal-standalone">
			<?php echo self::render(); ?>
			<?php if ( ! empty( $_GET['mi_status'] ) ) : ?><script defer src="<?php echo esc_url( MI_Assets::filter_url( MI_PLUGIN_URL . 'assets/core.js?ver=' . $asset_version ) ); ?>"></script><?php endif; ?>
			<?php if ( self::needs_portal_script() || ! empty( $_GET['mi_waitlist_offer'] ) ) : ?><script defer src="<?php echo esc_url( MI_Assets::filter_url( MI_PLUGIN_URL . 'assets/dialog.js?ver=' . $asset_version ) ); ?>"></script><?php endif; ?>
			<?php if ( self::needs_portal_script() || ! empty( $_GET['mi_waitlist_offer'] ) ) : ?><script defer src="<?php echo esc_url( MI_Assets::filter_url( MI_PLUGIN_URL . 'assets/form-submit.js?ver=' . $asset_version ) ); ?>"></script><?php endif; ?>
			<?php if ( self::needs_portal_script() ) : ?><script defer src="<?php echo esc_url( MI_Assets::filter_url( MI_PLUGIN_URL . 'assets/portal.js?ver=' . $asset_version ) ); ?>"></script><?php endif; ?>
				<?php if ( self::needs_portal_script() && 'communications' === self::current_view() ) : ?><script defer src="<?php echo esc_url( MI_Assets::filter_url( MI_PLUGIN_URL . 'assets/portal-communications.js?ver=' . $asset_version ) ); ?>"></script><?php endif; ?>
			<?php if ( self::needs_payment_assets() ) : ?><script defer src="<?php echo esc_url( MI_Assets::filter_url( MI_PLUGIN_URL . 'assets/portal-payments.js?ver=' . $asset_version ) ); ?>"></script><?php endif; ?>
			<?php if ( self::needs_management_script() ) : ?><script defer src="<?php echo esc_url( MI_Assets::filter_url( MI_PLUGIN_URL . 'assets/portal-management.js?ver=' . $asset_version ) ); ?>"></script><?php endif; ?>
		</body>
		</html>
		<?php
		exit;
	}

	private static function redirect_cancel_result( $result, $public = false ) {
		$error = is_wp_error( $result );
		if ( $public ) {
			wp_safe_redirect( add_query_arg( array( 'mi_portal' => '1', 'mi_cancel_result' => $error ? 'error' : 'success' ), self::url() ) );
			exit;
		}
		self::redirect_with_notice( array( 'mi_portal' => '1' ), $error ? $result->get_error_message() : 'L’annullamento è stato registrato.', $error );
	}

	private static function save_date( $event_id, $key, $value ) {
		$value = sanitize_text_field( wp_unslash( $value ) );
		if ( '' === $value ) { delete_post_meta( $event_id, $key ); return; }
		if ( preg_match( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $value ) ) update_post_meta( $event_id, $key, $value );
	}

	private static function valid_portal_date( $value ) {
		if ( ! is_string( $value ) || ! preg_match( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $value ) ) return false;
		$date = DateTimeImmutable::createFromFormat( '!Y-m-d\\TH:i', $value, wp_timezone() );
		$errors = DateTimeImmutable::getLastErrors();
		return $date && ( false === $errors || ( 0 === $errors['warning_count'] && 0 === $errors['error_count'] ) ) && $date->format( 'Y-m-d\\TH:i' ) === $value;
	}

	private static function normalize_portal_date( $value ) {
		$value = trim( (string) $value );
		if ( self::valid_portal_date( $value ) ) return $value;
		if ( ! preg_match( '/^(\d{2})\/(\d{2})\/(\d{4}) (\d{2}):(\d{2})$/', $value, $parts ) ) return '';
		$day = (int) $parts[1]; $month = (int) $parts[2]; $year = (int) $parts[3]; $hour = (int) $parts[4]; $minute = (int) $parts[5];
		if ( ! checkdate( $month, $day, $year ) || $hour > 23 || $minute > 59 ) return '';
		return sprintf( '%04d-%02d-%02dT%02d:%02d', $year, $month, $day, $hour, $minute );
	}

	private static function portal_date_input_value( $value ) {
		$date = DateTimeImmutable::createFromFormat( '!Y-m-d\TH:i', (string) $value, wp_timezone() );
		return $date instanceof DateTimeImmutable ? $date->format( 'Y-m-d\TH:i' ) : '';
	}

	private static function portal_date_text_input_value( $value ) {
		$date = DateTimeImmutable::createFromFormat( '!Y-m-d\TH:i', (string) $value, wp_timezone() );
		return $date instanceof DateTimeImmutable ? $date->format( 'd/m/Y H:i' ) : '';
	}

	private static function save_cover_upload( $event_id ) {
		if ( empty( $_FILES['cover_image']['name'] ) ) return '';
		$file = $_FILES['cover_image'];
		if ( ! empty( $file['error'] ) || empty( $file['tmp_name'] ) ) return 'caricamento incompleto';
		if ( (int) $file['size'] > 2 * MB_IN_BYTES ) return 'file superiore a 2 MB';
		$checked = wp_check_filetype_and_ext( $file['tmp_name'], sanitize_file_name( $file['name'] ) );
		if ( ! in_array( $checked['type'] ?? '', array( 'image/jpeg', 'image/png', 'image/webp' ), true ) ) return 'formato non ammesso';
		$dimensions = wp_getimagesize( $file['tmp_name'] );
		if ( ! is_array( $dimensions ) || empty( $dimensions[0] ) || empty( $dimensions[1] ) ) return 'immagine non leggibile';
		if ( $dimensions[0] > 4096 || $dimensions[1] > 4096 || ( $dimensions[0] * $dimensions[1] ) > 20000000 ) return 'immagine troppo grande: riducila a non più di 4096 pixel per lato';
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		try {
			$attachment_id = media_handle_upload( 'cover_image', $event_id, array(), array( 'test_form' => false ) );
		} catch ( Throwable $error ) {
			return 'WordPress non ha potuto elaborare l’immagine';
		}
		if ( is_wp_error( $attachment_id ) ) return 'WordPress non ha potuto salvare il file';
		set_post_thumbnail( $event_id, $attachment_id );
		return '';
	}

	/** Salva un'immagine del gruppo controllando formato e limite di 2 MB. */
	private static function save_group_image_upload( $field_name, $group_id ) {
		if ( empty( $_FILES[ $field_name ]['name'] ) ) return 0;
		$file = $_FILES[ $field_name ];
		if ( ! empty( $file['error'] ) || empty( $file['tmp_name'] ) ) return new WP_Error( 'mi_group_upload', 'Caricamento immagine incompleto.' );
		if ( (int) $file['size'] > 2 * MB_IN_BYTES ) return new WP_Error( 'mi_group_upload_size', 'L’immagine non può superare 2 MB.' );
		$checked = wp_check_filetype_and_ext( $file['tmp_name'], sanitize_file_name( $file['name'] ) );
		if ( ! in_array( $checked['type'] ?? '', array( 'image/jpeg', 'image/png', 'image/webp' ), true ) ) return new WP_Error( 'mi_group_upload_type', 'Sono ammesse soltanto immagini JPG, PNG o WebP.' );
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		$attachment_id = media_handle_upload( $field_name, $group_id, array(), array( 'test_form' => false ) );
		return is_wp_error( $attachment_id ) ? new WP_Error( 'mi_group_upload_failed', 'WordPress non ha potuto salvare l’immagine.' ) : absint( $attachment_id );
	}

	private static function can_manage_groups() {
		return ! MI_Access::is_suspended() && ( current_user_can( 'manage_options' ) || current_user_can( 'mi_manage_groups' ) );
	}

	private static function redirect_group_result( $message, $error = false, $group_id = 0 ) {
		$args = array(
			'mi_portal'      => '1',
			'mi_portal_view' => 'groups',
		);
		if ( $group_id ) $args['mi_portal_group'] = absint( $group_id );
		self::redirect_with_notice( $args, $message, $error );
	}

	private static function parse_euro_cents( $value ) {
		$value = trim( (string) $value );
		if ( '' === $value ) return 0;
		$cents = MI_Amount::cents( $value );
		return null === $cents ? new WP_Error( 'invalid_amount' ) : $cents;
	}

	private static function copy_configuration( $source, $target ) {
		if ( class_exists( 'MI_Travel' ) ) { $travel = MI_Travel::config( $source ); $travel['deadline'] = ''; update_post_meta( $target, '_mi_travel', $travel ); }
		$keys = array( '_mi_activity_id', '_mi_capacity', '_mi_availability_count_visible', '_mi_waitlist_enabled', '_mi_waitlist_capacity', '_mi_waitlist_offer_hours', '_mi_waitlist_fast', '_mi_reopened_payment_hours', '_mi_pricing_mode', '_mi_fixed_price_cents', '_mi_economic_mode', '_mi_deposit_mode', '_mi_deposit_percentage', '_mi_deposit_fixed_cents', '_mi_payment_methods', '_mi_cash_payment_place', '_mi_cash_payment_hours', '_mi_operational_profile', '_mi_data_profile', '_mi_participant_fields', '_mi_participant_required_fields', '_mi_custom_participant_fields', '_mi_participant_extra_scope', '_mi_ticket_types', '_mi_options', '_mi_marketing_enabled', '_mi_special_requests_enabled', '_mi_completion_url', '_mi_overnight_enabled', '_mi_accommodation_management', '_mi_room_required', '_mi_accommodation_inventory_mode', '_mi_accommodation_quantities', '_mi_bus_assignment_enabled', '_mi_accommodations', '_mi_email_template', '_mi_email_style', '_mi_identifier_display', '_mi_event_qr_enabled' );
		foreach ( $keys as $key ) {
			$value = get_post_meta( $source, $key, true );
			if ( '' !== $value ) update_post_meta( $target, $key, $value );
		}
	}

	private static function wizard_field_error( $field, $message ) {
		return self::redirect_result( $message, true, absint( $_POST['event_id'] ?? 0 ), false, true, $field );
	}

	private static function redirect_result( $message, $error = false, $event_id = 0, $show_outputs = false, $restore_wizard = true, $field = '' ) {
		$url = self::url();
		$args = array( 'mi_portal' => '1', 'mi_portal_view' => 'manage' );
		if ( $event_id ) {
			$args['mi_portal_event'] = $event_id;
			// Mantieni l'esito vicino alla scheda e al pulsante anche in caso di errore.
			if ( $show_outputs ) $args['mi_portal_outputs'] = '1';
		}
		$wizard_error = $error && self::$event_wizard_request;
		if ( $wizard_error ) {
			$wizard_event_id = $event_id ?: absint( $_POST['event_id'] ?? 0 );
			$args['mi_portal_view'] = 'create';
			if ( $field ) $args['mi_wizard_field'] = $field;
			if ( $restore_wizard ) $args['mi_wizard_restore'] = '1';
			unset( $args['mi_portal_event'], $args['mi_portal_outputs'] );
			if ( $wizard_event_id ) $args['mi_portal_edit'] = $wizard_event_id;
			else {
				$copy_id = absint( $_POST['copy_event_id'] ?? 0 );
				if ( $copy_id ) $args['mi_copy_from'] = $copy_id;
			}
		}
		$token = self::remember_notice( $message, $error, $event_id, $show_outputs, self::notice_destination( $args ), $field, $restore_wizard && $wizard_error );
		if ( $token ) $args['mi_portal_notice'] = $token;
		$destination = add_query_arg( $args, $url );
		if ( $event_id && ! $error && $show_outputs ) $destination .= '#mi-produzioni-evento';
		wp_safe_redirect( $destination );
		exit;
	}

	public static function render() {
		if ( ! is_ssl() ) return '<div class="mi-portal-notice mi-portal-error"><strong>Connessione sicura necessaria.</strong><p>Il portale non può essere usato finché HTTPS non è configurato correttamente.</p></div>';
		if ( ! empty( $_GET['mi_group_unsubscribe_result'] ) ) return self::group_contact_unsubscribe_result_view();
		if ( ! empty( $_GET['mi_group_unsubscribe'] ) ) return self::group_contact_unsubscribe_view();
		if ( ! empty( $_GET['mi_cancel_demo'] ) ) return self::cancellation_demo_view();
		if ( ! empty( $_GET['mi_status'] ) ) return self::public_status_view();
		if ( ! empty( $_GET['mi_waitlist_offer'] ) ) return self::waitlist_offer_view();
		if ( ! empty( $_GET['mi_cancel_participant'] ) && ! empty( $_GET['mi_cancel_token'] ) ) return self::cancellation_view();
		if ( ! empty( $_GET['mi_cancel_result'] ) ) return self::cancellation_result_view();
		if ( ! is_user_logged_in() ) return self::login_view();
		if ( MI_Access::is_suspended() ) return '<div class="mi-portal-empty"><h2>Accesso sospeso</h2><p>Questo account non può accedere alla Segreteria eventi. Contatta un amministratore.</p></div>';
		if ( ! current_user_can( 'mi_portal_access' ) && ! current_user_can( 'manage_options' ) ) return '<div class="mi-portal-empty"><h2>C’è qualcuno qui…?</h2><p>Il tuo account non è abilitato al servizio iscrizioni.</p></div>';
		$view = self::current_view();
		self::load_notice();
		if ( 'communications' === $view && ! self::can_manage_communications() ) return '<div class="mi-portal-notice mi-portal-error">Accesso ai messaggi non consentito.</div>';
		$can_view_groups = self::can_manage_groups() || ( class_exists( 'MI_Portal_PWA' ) && MI_Portal_PWA::enabled() && MI_Portal_PWA::allowed_groups() );
		$can_create = current_user_can( 'mi_create_events' ) || current_user_can( 'manage_options' );
		$requested_edit_id = absint( $_GET['mi_portal_edit'] ?? $_GET['mi_portal_draft'] ?? 0 );
		$can_edit_requested = $requested_edit_id && ( current_user_can( 'mi_manage_events' ) || current_user_can( 'manage_options' ) ) && MI_Access::can_access_event( $requested_edit_id );
		ob_start();
		?><main class="mi-portal" data-mi-portal-scope="reserved"><header class="mi-portal-header"><div class="mi-portal-header__identity"><div><span class="mi-portal-eyebrow">Area riservata</span><h1>Segreteria eventi</h1></div></div><div class="mi-portal-header__actions"><?php if ( class_exists( 'MI_Web_Push' ) ) MI_Web_Push::render_control(); ?><a class="mi-portal-logout" href="<?php echo esc_url( wp_logout_url( self::base_url() ) ); ?>"><span aria-hidden="true">↗</span> Esci</a></div></header>
		<nav class="mi-portal-switcher" aria-label="Segreteria eventi"><a class="<?php echo in_array( $view, array( 'management', 'registrations' ), true ) ? 'is-active' : ''; ?>" <?php if ( in_array( $view, array( 'management', 'registrations' ), true ) ) echo 'aria-current="page"'; ?> href="<?php echo esc_url( ( isset( $_GET['mi_portal_event'] ) ? MI_Portal_Management::url( absint( $_GET['mi_portal_event'] ) ) : add_query_arg( 'mi_portal_view', 'management', self::base_url() ) ) ); ?>">Iscrizioni</a><a class="<?php echo 'manage' === $view ? 'is-active' : ''; ?>" <?php if ( 'manage' === $view ) echo 'aria-current="page"'; ?> href="<?php echo esc_url( add_query_arg( 'mi_portal_view', 'manage', self::base_url() ) ); ?>">Eventi</a><?php if ( $can_create ) : ?><a class="<?php echo 'create' === $view ? 'is-active' : ''; ?>" <?php if ( 'create' === $view ) echo 'aria-current="page"'; ?> href="<?php echo esc_url( add_query_arg( 'mi_portal_view', 'create', self::base_url() ) ); ?>">+ Crea evento</a><?php endif; ?><?php if ( MI_Portal_Payments::allowed() ) : ?><a class="<?php echo in_array( $view, array( 'payments', 'payment-report' ), true ) ? 'is-active' : ''; ?>" <?php if ( in_array( $view, array( 'payments', 'payment-report' ), true ) ) echo 'aria-current="page"'; ?> href="<?php echo esc_url( add_query_arg( array( 'mi_portal_view' => 'payments', 'mi_portal_event' => absint( $_GET['mi_portal_event'] ?? 0 ) ), self::base_url() ) ); ?>">Pagamenti</a><?php endif; ?><?php if ( self::can_manage_communications() ) : ?><a class="<?php echo 'communications' === $view ? 'is-active' : ''; ?>" <?php if ( 'communications' === $view ) echo 'aria-current="page"'; ?> href="<?php echo esc_url( add_query_arg( 'mi_portal_view', 'communications', self::base_url() ) ); ?>">Messaggi</a><?php endif; ?><?php if ( $can_view_groups ) : ?><a class="<?php echo 'groups' === $view ? 'is-active' : ''; ?>" <?php if ( 'groups' === $view ) echo 'aria-current="page"'; ?> href="<?php echo esc_url( add_query_arg( 'mi_portal_view', 'groups', self::base_url() ) ); ?>">Gruppi</a><?php endif; ?><?php if ( self::can_manage_module_users() ) : ?><a class="<?php echo 'operators' === $view ? 'is-active' : ''; ?>" <?php if ( 'operators' === $view ) echo 'aria-current="page"'; ?> href="<?php echo esc_url( add_query_arg( 'mi_portal_view', 'operators', self::base_url() ) ); ?>">Operatori</a><?php endif; ?></nav>

		<?php $notice_near_outputs = 'manage' === $view && ! empty( $_GET['mi_portal_event'] ) && ! empty( $_GET['mi_portal_outputs'] ); if ( ! $notice_near_outputs ) self::notice(); ?>
		<?php if ( self::can_manage_groups() ) :
			$failure = get_option( 'mi_last_alias_failure', array() );
			if ( ! empty( $failure['sender'] ) && $failure['time'] > time() - 7 * DAY_IN_SECONDS ) : ?>
				<p class="mi-portal-notice mi-portal-error" role="alert">Il <?php echo esc_html( wp_date( 'd/m/Y H:i', $failure['time'] ) ); ?> Google ha bloccato un invio dal mittente <?php echo esc_html( $failure['sender'] ); ?>. Verifica il mittente in Gruppi e controlla le email fallite nella coda WordPress.</p>
			<?php endif; ?>
		<?php endif; ?>
		<?php if ( 'delete' === $view ) MI_Event_Deletion::render(); elseif ( 'create' === $view && ( $can_create || $can_edit_requested ) ) self::create_view( $requested_edit_id ); elseif ( 'management' === $view ) MI_Portal_Management::render(); elseif ( 'registrations' === $view ) MI_Portal_Management::render( absint( $_GET['mi_portal_booking'] ?? 0 ) ); elseif ( 'payments' === $view ) MI_Portal_Payments::render(); elseif ( 'payment-report' === $view ) MI_Portal_Payments::render_report(); elseif ( 'communications' === $view ) self::communications_view(); elseif ( 'groups' === $view && $can_view_groups ) self::groups_tab(); elseif ( 'operators' === $view && self::can_manage_module_users() ) self::operators_view(); else self::manage_view(); ?>
		</main><?php
		return ob_get_clean();
	}

	public static function ajax_communication_events() {
		if ( ! is_user_logged_in() || MI_Access::is_suspended() || ( ! current_user_can( 'mi_manage_communications' ) && ! current_user_can( 'manage_options' ) ) ) wp_send_json_error( array( 'message' => 'Accesso non consentito.' ), 403 );
		check_ajax_referer( 'mi_communication_events', 'nonce' );
		$events = self::accessible_events( '1' === (string) ( $_POST['past'] ?? '' ) );
		wp_send_json_success( array( 'events' => array_map( static function ( $event ) { return array( 'id' => (int) $event->ID, 'title' => $event->post_title, 'travel_shared' => ( class_exists( 'MI_Travel' ) && ! empty( MI_Travel::config( $event->ID )['enabled'] ) ) ); }, $events ) ) );
	}

	private static function event_in_history( $event_id ) {
		if ( get_post_meta( $event_id, '_mi_event_archived_at', true ) ) return true;
		if ( get_post_meta( $event_id, '_mi_event_cancelled_at', true ) ) return false;
		return self::event_dates_past( $event_id );
	}

	public static function event_dates_past( $event_id, array $published = array() ) {
		$end = $published['event_ends_at'] ?? get_post_meta( $event_id, '_mi_event_ends_at', true );
		$start = $published['event_starts_at'] ?? get_post_meta( $event_id, '_mi_event_starts_at', true );
		$close = $published['closes_at'] ?? get_post_meta( $event_id, '_mi_registration_closes_at', true );
		return self::is_past_event( $end ?: ( $start ?: $close ) );
	}

	private static function accessible_events( $past = false ) {
		$scope = MI_Access::event_ids();
		if ( 'ALL' !== $scope && ! $scope ) return array();
		$query = array( 'post_type' => MI_Event_Post_Type::EVENT_TYPE, 'post_status' => array( 'publish', 'draft', 'private' ), 'numberposts' => -1, 'orderby' => 'title', 'order' => 'ASC', 'update_post_meta_cache' => true, 'update_post_term_cache' => false, 'no_found_rows' => true );
		if ( 'ALL' !== $scope ) $query['post__in'] = $scope ?: array( 0 );
		// La scheda Messaggi esegue questa lettura prima di apparire. I confronti
		// OR/NOT EXISTS su postmeta generavano numerosi JOIN sullo stesso evento.
		// WordPress carica i metadati in blocco; la classificazione usa poi la cache.
		return array_values( array_filter( get_posts( $query ), static function ( $event ) use ( $past ) {
			return (bool) $past === self::event_in_history( $event->ID );
		} ) );
	}

	private static function manage_label() {
		$scope = MI_Access::event_ids();
		if ( 'ALL' !== $scope && 1 === count( $scope ) ) return 'Gestisci evento';
		if ( 'ALL' !== $scope ) return 'I miei eventi';
		return 'Gestisci eventi';
	}

	/** L'etichetta dipende dalla dichiarazione esplicita del gestore, non dai prezzi calcolati. */
	public static function is_free_configuration( array $config ) {
		return 'ZERO' === ( $config['pricing_mode'] ?? '' );
	}

	/** Gli identificativi di revisione immutabili identificano anche la cache delle schede; il chiamante verifica l'ambito. */
	private static function published_card_summaries( array $revision_ids ) {
		$repo = MI_Portal_Repository::current();
		$revision_ids = array_values( array_unique( array_filter( array_map( 'absint', $revision_ids ) ) ) );
		if ( ! $revision_ids ) return array();
		sort( $revision_ids, SORT_NUMERIC );
		$revision_list = implode( ',', $revision_ids );
		$key = 'mi_event_cards_v3_' . hash( 'sha256', $revision_list );
		$cached = get_transient( $key );
		if ( is_array( $cached ) ) return $cached;
		$rows = $repo->event_revisions( $revision_ids );
		if ( $repo->failed() || ! is_array( $rows ) ) return array();
		$keys = array_flip( array( 'title', 'activity', 'event_starts_at', 'event_ends_at', 'opens_at', 'closes_at', 'capacity', 'waitlist_enabled', 'cover_image', 'pricing_mode', 'economic_mode', 'payment_deadline_at' ) );
		$summaries = array();
		foreach ( $rows as $revision ) {
			$config = json_decode( (string) $revision['config_json'], true );
			if ( ! is_array( $config ) ) return array();
			$summaries[ (int) $revision['event_id'] ] = array_intersect_key( $config, $keys );
		}
		// Non salvare una lettura incompleta; la richiesta successiva recupera le revisioni mancanti.
		if ( count( $rows ) === count( $revision_ids ) ) set_transient( $key, $summaries, HOUR_IN_SECONDS );
		return $summaries;
	}

	private static function format_date( $value, $format = 'd/m/Y H:i' ) {
		if ( ! $value ) return 'Data da definire';
		$date = DateTimeImmutable::createFromFormat( '!Y-m-d\TH:i', (string) $value, wp_timezone() );
		return $date instanceof DateTimeImmutable ? wp_date( $format, $date->getTimestamp(), wp_timezone() ) : (string) $value;
	}
	private static function date_badge( $value ) {
		if ( ! $value ) return array( 'month' => 'DATA', 'day' => '—' );
		$timezone = wp_timezone();
		$date = DateTimeImmutable::createFromFormat( '!Y-m-d\TH:i', (string) $value, $timezone );
		if ( ! $date instanceof DateTimeImmutable ) return array( 'month' => 'DATA', 'day' => '—' );
		return array(
			'month' => mb_strtoupper( rtrim( wp_date( 'M', $date->getTimestamp(), $timezone ), '.' ) ),
			'day'   => wp_date( 'd', $date->getTimestamp(), $timezone ),
		);
	}
	private static function date_timestamp( $value ) {
		if ( ! $value ) return 0;
		$date = DateTimeImmutable::createFromFormat( '!Y-m-d\TH:i', (string) $value, wp_timezone() );
		return $date instanceof DateTimeImmutable ? $date->getTimestamp() : 0;
	}
	public static function is_past_event( $value ) {
		$timestamp = self::date_timestamp( $value );
		if ( $timestamp <= 0 ) return false;
		$today = ( new DateTimeImmutable( '@' . current_time( 'timestamp', true ) ) )->setTimezone( wp_timezone() )->setTime( 0, 0 );
		return $timestamp < $today->getTimestamp();
	}
	private static function registration_deadline_passed( $value ) {
		$timestamp = self::date_timestamp( $value );
		return $timestamp > 0 && $timestamp < current_time( 'timestamp', true );
	}
	private static function format_utc_date( $value ) {
		if ( ! $value ) return 'Data non disponibile';
		$date = DateTimeImmutable::createFromFormat( '!Y-m-d H:i:s', (string) $value, new DateTimeZone( 'UTC' ) );
		return $date instanceof DateTimeImmutable ? wp_date( 'd/m/Y H:i', $date->getTimestamp(), wp_timezone() ) : (string) $value;
	}
	private static function format_utc_date_long( $value ) {
		if ( ! $value ) return 'Data non disponibile';
		$date = DateTimeImmutable::createFromFormat( '!Y-m-d H:i:s', (string) $value, new DateTimeZone( 'UTC' ) );
		return $date instanceof DateTimeImmutable ? wp_date( 'j F Y, \\o\\r\\e H:i', $date->getTimestamp(), wp_timezone() ) : (string) $value;
	}
	private static function format_money( $cents ) { return number_format( max( 0, (int) $cents ) / 100, 2, ',', '.' ) . ' €'; }
	private static function group_cover_url( $activity_id, $size = 'large' ) {
		$activity_id = absint( $activity_id );
		if ( ! $activity_id ) return '';
		$cover_id = absint( get_post_meta( $activity_id, '_mi_group_cover_image_id', true ) );
		if ( ! $cover_id ) $cover_id = get_post_thumbnail_id( $activity_id );
		if ( $cover_id ) return esc_url( (string) wp_get_attachment_image_url( $cover_id, $size ) );
		$external_cover = esc_url( (string) get_post_meta( $activity_id, '_mi_group_cover_image_url', true ) );
		return $external_cover ?: esc_url( (string) get_post_meta( $activity_id, '_mi_group_logo_url', true ) );
	}
	private static function group_logo_url( $activity_id, $size = 'thumbnail' ) {
		$activity_id = absint( $activity_id );
		if ( ! $activity_id ) return '';
		$logo_id = get_post_thumbnail_id( $activity_id );
		if ( $logo_id ) return esc_url( (string) wp_get_attachment_image_url( $logo_id, $size ) );
		return esc_url( (string) get_post_meta( $activity_id, '_mi_group_logo_url', true ) );
	}
	private static function draft_configuration_complete( $event_id ) {
		$event = get_post( $event_id );
		if ( ! $event || ! trim( (string) $event->post_title ) ) return false;
		if ( ! self::valid_portal_date( (string) get_post_meta( $event_id, '_mi_event_starts_at', true ) ) ) return false;
		if ( ! self::valid_portal_date( (string) get_post_meta( $event_id, '_mi_registration_closes_at', true ) ) ) return false;
		if ( absint( get_post_meta( $event_id, '_mi_capacity', true ) ) < 1 ) return false;
		return true;
	}
	private static function draft_initial_step( $event_id ) {
		// La configurazione copiata richiede la verifica iniziale di titolo, gruppo e date.
		if ( get_post_meta( $event_id, '_mi_duplicate_request', true ) ) return 0;
		$event = get_post( $event_id );
		if ( ! $event || ! trim( (string) $event->post_title ) ) return 0;
		if ( ! self::valid_portal_date( (string) get_post_meta( $event_id, '_mi_event_starts_at', true ) ) || ! self::valid_portal_date( (string) get_post_meta( $event_id, '_mi_registration_closes_at', true ) ) || absint( get_post_meta( $event_id, '_mi_capacity', true ) ) < 1 ) return 2;
		return 8;
	}

	private static function base_url() {
		$url = ! empty( $_GET['mi_portal'] ) ? add_query_arg( 'mi_portal', '1', home_url( '/' ) ) : get_permalink();
		return class_exists( 'MI_Portal_PWA' ) ? MI_Portal_PWA::with_group_url( $url ) : $url;
	}
	private static function load_notice() {
		if ( self::$notice_loaded ) return self::$notice_flash;
		self::$notice_loaded = true;
		self::$notice_flash = null;
		if ( ! is_user_logged_in() ) return null;
		$user_id = get_current_user_id();
		if ( ! $user_id ) return null;
		$token = isset( $_GET['mi_portal_notice'] ) ? strtolower( preg_replace( '/[^a-f0-9]/', '', (string) wp_unslash( $_GET['mi_portal_notice'] ) ) ) : '';
		if ( ! preg_match( '/^[a-f0-9]{32}$/', $token ) ) return null;
		$key = 'mi_portal_notice_' . $user_id . '_' . $token;
		$flash = get_transient( $key );
		if ( ! is_array( $flash ) || empty( $flash['message'] ) ) return null;
		if ( (int) ( $flash['user_id'] ?? 0 ) !== (int) $user_id ) return null;
		if ( ! empty( $flash['expires'] ) && (int) $flash['expires'] < time() ) {
			delete_transient( $key );
			return null;
		}
		if ( (string) ( $flash['destination'] ?? '' ) !== self::current_notice_destination() ) return null;
		delete_transient( $key );
		self::$notice_flash = $flash;
		return $flash;
	}

	public static function wizard_notice() {
		$flash = self::load_notice();
		return is_array( $flash ) ? $flash : array();
	}

	private static function notice() {
		$flash = self::load_notice();
		if ( ! is_array( $flash ) || empty( $flash['message'] ) ) return;
		$error = ! empty( $flash['error'] );
		$event_id = absint( $flash['event_id'] ?? 0 );
		$outputs = ! empty( $flash['outputs'] );
		// Il pannello conclusivo contiene già stato e collegamenti dell'evento:
			// evitiamo di duplicare il riepilogo di pubblicazione nel riquadro sottostante.
		if ( ! $error && $event_id && $outputs && 'publish' === get_post_status( $event_id ) ) return;
		echo '<div class="mi-portal-notice ' . ( $error ? 'mi-portal-error' : 'mi-portal-success' ) . '"><strong>' . esc_html( sanitize_text_field( $flash['message'] ) ) . '</strong>';
		if ( ! $error && $event_id && MI_Access::can_access_event( $event_id ) ) {
			// La bozza appartiene al percorso guidato della Segreteria: riprendiamo
			// lo stesso evento senza passare dall'editor interno di WordPress.
			$is_published = 'publish' === get_post_status( $event_id );
			if ( $is_published ) echo '<p>L’evento è pubblicato.</p>';
		}
		echo '</div>';
	}
}

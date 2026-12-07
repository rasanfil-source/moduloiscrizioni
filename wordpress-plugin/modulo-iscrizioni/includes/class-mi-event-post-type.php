<?php

defined( 'ABSPATH' ) || exit;
require_once __DIR__ . '/class-mi-amount.php';

final class MI_Event_Post_Type {
	private static $rejected_saves = array();
	private static $invalid_submission_errors = array();
	public static function reject_save( $post_id ) { self::$rejected_saves[(int) $post_id] = true; }
	const EVENT_TYPE = 'mi_event';
	// Identificativo del tipo evento usato nelle query e nelle associazioni WordPress.
	const ACTIVITY_TYPE = 'mi_activity';
	const GROUP_TYPE = 'mi_activity';

	private static function price_cents( $raw ) {
		return MI_Amount::cents( $raw );
	}
	private static function valid_local_datetime( $value ) {
		if ( '' === $value ) return true;
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', (string) $value ) ) return false;
		$parsed = DateTimeImmutable::createFromFormat( '!Y-m-d\\TH:i', (string) $value, wp_timezone() );
		$errors = DateTimeImmutable::getLastErrors();
		return $parsed && $parsed->format( 'Y-m-d\\TH:i' ) === $value && ( false === $errors || ( 0 === $errors['warning_count'] && 0 === $errors['error_count'] ) );
	}

	public static function boot() {
		add_action( 'init', array( __CLASS__, 'register_types' ) );
		add_filter( 'wp_insert_post_data', array( __CLASS__, 'guard_invalid_event_submission' ), 99, 5 );
		add_action( 'add_meta_boxes', array( __CLASS__, 'add_meta_boxes' ) );
		add_action( 'save_post_' . self::EVENT_TYPE, array( __CLASS__, 'initialize_registration_timestamps' ), 5, 3 );
		add_action( 'save_post_' . self::EVENT_TYPE, array( __CLASS__, 'save_event' ), 10, 2 );
		add_action( 'save_post_' . self::EVENT_TYPE, array( __CLASS__, 'publish_revision' ), 30, 2 );
		add_action( 'save_post_' . self::ACTIVITY_TYPE, array( __CLASS__, 'save_activity' ), 10, 2 );
		add_filter( 'manage_' . self::EVENT_TYPE . '_posts_columns', array( __CLASS__, 'event_columns' ) );
		add_action( 'manage_' . self::EVENT_TYPE . '_posts_custom_column', array( __CLASS__, 'render_event_column' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'admin_assets' ) );
	}

	/** Blocca la scrittura parziale del post prima che save_post validi i metadati. */
	public static function guard_invalid_event_submission( $data, $postarr, $unsanitized_postarr, $update, $post_before = null ) {
		if ( self::EVENT_TYPE !== ( $data['post_type'] ?? '' ) || ! isset( $_POST['mi_event_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['mi_event_nonce'] ) ), 'mi_save_event' ) ) return $data;
		$post_id = absint( $postarr['ID'] ?? 0 );
		if ( ( $post_id && ( wp_is_post_autosave( $post_id ) || wp_is_post_revision( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) ) || ( ! $post_id && ! current_user_can( 'edit_posts' ) ) ) return $data;
		$validation = self::validate_event_submission( $post_id );
		if ( ! is_wp_error( $validation ) ) return $data;
		if ( $update && ! is_object( $post_before ) && $post_id ) $post_before = get_post( $post_id );
		self::$invalid_submission_errors[ $post_id ?: 'new' ] = $validation->get_error_message();
		if ( $update && is_object( $post_before ) ) {
			$previous = (array) $post_before;
			foreach ( $data as $field => $value ) {
				if ( 'post_status' !== $field && array_key_exists( $field, $previous ) ) $data[ $field ] = $previous[ $field ];
			}
			// Rispetta eventuali filtri precedenti che hanno impedito una pubblicazione non valida.
			if ( ( $postarr['post_status'] ?? null ) === ( $data['post_status'] ?? null ) && isset( $previous['post_status'] ) ) $data['post_status'] = $previous['post_status'];
		} else {
			$data['post_status'] = 'draft';
		}
		return $data;
	}

	/** Un gestore assegnato può mantenere il gruppo dell'evento che gli è stato assegnato. */
	private static function can_access_submission_activity( $post_id, $activity_id ) {
		if ( MI_Access::can_access_activity( $activity_id ) ) return true;
		$user = wp_get_current_user();
		$current_activity_id = absint( get_post_meta( absint( $post_id ), '_mi_activity_id', true ) );
		return $post_id && $current_activity_id === absint( $activity_id ) && in_array( 'mi_assigned_event_manager', (array) ( $user->roles ?? array() ), true ) && MI_Access::can_access_event( absint( $post_id ) );
	}

	/** Convalida senza scrivere metadati, riutilizzata dal filtro pre-salvataggio e da save_post. */
	private static function validate_event_submission( $post_id ) {
		if ( ! MI_Amount::valid_event_prices( $_POST ) ) return new WP_Error( 'mi_event_prices_invalid', "Metadati dell'evento non salvati: correggi gli importi vuoti o non validi. Tutte le impostazioni precedenti sono state conservate." );
		$economic_mode = strtoupper( sanitize_key( wp_unslash( $_POST['mi_economic_mode'] ?? 'REGISTRATION_ONLY' ) ) );
		$deposit_mode = strtoupper( sanitize_key( wp_unslash( $_POST['mi_deposit_mode'] ?? 'PERCENTAGE' ) ) );
		$deposit_percentage = absint( $_POST['mi_deposit_percentage'] ?? 30 );
		$pricing_mode = strtoupper( sanitize_key( wp_unslash( $_POST['mi_pricing_mode'] ?? 'NONE' ) ) );
		$payment_methods = array_values( array_intersect( array( 'BANK_TRANSFER', 'CARD', 'CASH' ), array_map( 'strtoupper', array_map( 'sanitize_key', (array) wp_unslash( $_POST['mi_payment_methods'] ?? array() ) ) ) ) );
		if ( 'DEPOSIT_BALANCE' === $economic_mode && 'PERCENTAGE' === $deposit_mode && ( $deposit_percentage < 1 || $deposit_percentage > 99 ) ) return new WP_Error( 'mi_event_deposit_invalid', 'Evento non salvato: indica una percentuale di caparra compresa tra 1 e 99.' );
		if ( 'ZERO' !== $pricing_mode && in_array( $economic_mode, array( 'FULL_PAYMENT', 'DEPOSIT_BALANCE' ), true ) && ! $payment_methods ) return new WP_Error( 'mi_event_payment_method_missing', 'Evento non salvato: se è richiesto un pagamento, seleziona almeno un metodo accettato.' );
		$activity_id = absint( $_POST['mi_activity_id'] ?? 0 ) ?: absint( get_post_meta( $post_id, '_mi_activity_id', true ) );
		if ( ! $activity_id || self::ACTIVITY_TYPE !== get_post_type( $activity_id ) || ! self::can_access_submission_activity( $post_id, $activity_id ) ) return new WP_Error( 'mi_event_activity_invalid', 'Evento non salvato: scegli un gruppo valido e accessibile.' );
		$event_starts_at = sanitize_text_field( wp_unslash( $_POST['mi_event_starts_at'] ?? get_post_meta( $post_id, '_mi_event_starts_at', true ) ) );
		$opens_at = sanitize_text_field( wp_unslash( $_POST['mi_registration_opens_at'] ?? get_post_meta( $post_id, '_mi_registration_opens_at', true ) ) );
		$closes_at = sanitize_text_field( wp_unslash( $_POST['mi_registration_closes_at'] ?? get_post_meta( $post_id, '_mi_registration_closes_at', true ) ) );
		$event_ends_at = sanitize_text_field( wp_unslash( $_POST['mi_event_ends_at'] ?? get_post_meta( $post_id, '_mi_event_ends_at', true ) ) );
		$date_validation = MI_Registration_Service::validate_event_dates( array( 'opens_at' => $opens_at, 'closes_at' => $closes_at, 'event_starts_at' => $event_starts_at, 'event_ends_at' => $event_ends_at ), (string) get_post_meta( $post_id, '_mi_registration_closes_at', true ) );
		if ( is_wp_error( $date_validation ) ) return $date_validation;
		$travel_dates = class_exists( 'MI_Travel' ) ? MI_Travel::validate_event_start( $post_id, $event_starts_at ) : true;
		if ( is_wp_error( $travel_dates ) ) return $travel_dates;
		$payment_deadline = sanitize_text_field( wp_unslash( $_POST['mi_payment_deadline_at'] ?? '' ) );
		if ( ! self::valid_local_datetime( $payment_deadline ) ) return new WP_Error( 'mi_event_payment_deadline_invalid', "Metadati dell'evento non salvati: la scadenza dei pagamenti non è una data e ora valida." );
		$previous_deadline = (string) get_post_meta( $post_id, '_mi_payment_deadline_at', true );
		$previous_start = (string) get_post_meta( $post_id, '_mi_event_starts_at', true );
		if ( $payment_deadline && ( $payment_deadline !== $previous_deadline || $event_starts_at !== $previous_start ) ) {
			$now = new DateTimeImmutable( 'now', wp_timezone() );
			$start_date = self::valid_local_datetime( $event_starts_at ) && $event_starts_at ? DateTimeImmutable::createFromFormat( '!Y-m-d\\TH:i', $event_starts_at, wp_timezone() ) : null;
			$deadline_date = DateTimeImmutable::createFromFormat( '!Y-m-d\\TH:i', $payment_deadline, wp_timezone() );
			if ( $start_date && $start_date > $now && ( $deadline_date <= $now || $deadline_date > $start_date ) ) return new WP_Error( 'mi_event_payment_deadline_range', "Metadati dell'evento non salvati: per un evento futuro la scadenza dei pagamenti deve essere futura e non successiva all'inizio dell'evento." );
		}
		if ( class_exists( 'MI_Place_Links' ) ) {
			$maps = MI_Place_Links::validate_request( $post_id );
			if ( is_wp_error( $maps ) ) return $maps;
		}
		return true;
	}

	/** Solo i nuovi eventi adottano le colonne: il salvataggio di un evento esistente non le attiva. */
	public static function initialize_registration_timestamps( $post_id, $post, $update ) {
		if ( ! $update && self::EVENT_TYPE === $post->post_type ) add_post_meta( $post_id, '_mi_registration_timestamps', '1', true );
	}

	public static function register_types() {
		register_post_status(
			'mi_archived',
			array(
				'label'                     => 'Archiviato',
				'public'                    => false,
				'internal'                  => false,
				'protected'                 => true,
				'show_in_admin_all_list'    => true,
				'show_in_admin_status_list' => true,
				'label_count'               => _n_noop( 'Archiviato <span class="count">(%s)</span>', 'Archiviati <span class="count">(%s)</span>', 'modulo-iscrizioni' ),
			)
		);

		$event_caps = array(
			'edit_post'              => 'edit_mi_event',
			'read_post'              => 'read_mi_event',
			'delete_post'            => 'delete_mi_event',
			'edit_posts'             => 'mi_manage_events',
			'edit_others_posts'      => 'mi_manage_events',
			'publish_posts'          => 'mi_publish_events',
			'read_private_posts'     => 'mi_manage_events',
			'delete_posts'           => 'mi_manage_events',
			'delete_private_posts'   => 'mi_manage_events',
			'delete_published_posts' => 'mi_manage_events',
			'edit_private_posts'     => 'mi_manage_events',
			'edit_published_posts'   => 'mi_manage_events',
			'create_posts'           => 'mi_create_events',
		);

		register_post_type(
			self::EVENT_TYPE,
			array(
				'labels' => array(
					'name'          => 'Eventi iscrizioni',
					'singular_name' => 'Evento iscrizioni',
					'add_new_item'  => 'Aggiungi evento',
					'edit_item'     => 'Modifica evento',
					'menu_name'     => 'Modulo iscrizioni',
				),
				'public'              => false,
				'show_ui'             => true,
				'show_in_menu'        => true,
				'menu_icon'           => 'dashicons-tickets-alt',
				'supports'            => array( 'title', 'editor', 'thumbnail' ),
				'capabilities'        => $event_caps,
				'map_meta_cap'        => true,
				'show_in_rest'        => false,
				'exclude_from_search' => true,
			)
		);

		register_post_type(
			self::ACTIVITY_TYPE,
			array(
				'labels' => array(
					'name'          => 'Gruppi',
					'singular_name' => 'Gruppo',
					'add_new_item'  => 'Aggiungi gruppo',
					'edit_item'     => 'Modifica gruppo',
					'menu_name'     => 'Gruppi',
				),
				'public'              => false,
				'show_ui'             => true,
				'show_in_menu'        => 'edit.php?post_type=' . self::EVENT_TYPE,
				'supports'            => array( 'title', 'editor', 'thumbnail' ),
				'capabilities'        => array_fill_keys( array_keys( $event_caps ), 'manage_options' ),
				'map_meta_cap'        => false,
				'show_in_rest'        => false,
				'exclude_from_search' => true,
			)
		);
	}

	public static function add_meta_boxes() {
		add_meta_box( 'mi_event_configuration', 'Configurazione iscrizioni', array( __CLASS__, 'render_event_box' ), self::EVENT_TYPE, 'normal', 'high' );
		add_meta_box( 'mi_event_shortcode', 'Pubblicazione nel sito', array( __CLASS__, 'render_shortcode_box' ), self::EVENT_TYPE, 'side', 'default' );
		add_meta_box( 'mi_activity_branding', 'Identità del gruppo', array( __CLASS__, 'render_activity_box' ), self::GROUP_TYPE, 'side', 'default' );
	}

	public static function render_event_box( $post ) {
		wp_nonce_field( 'mi_save_event', 'mi_event_nonce' );
		echo '<p><label><input type="checkbox" name="mi_event_qr_enabled" value="1" ' . checked( get_post_meta( $post->ID, '_mi_event_qr_enabled', true ), '1', false ) . '> Genera il QR delle iscrizioni con il logo del gruppo</label></p><p>PNG scaricabile dopo la pubblicazione. Usa il logo del gruppo, il logo del sito o l’icona predefinita.</p>';
		if ( class_exists( 'MI_Event_QR' ) ) MI_Event_QR::render( $post->ID );
		$activity_id = absint( get_post_meta( $post->ID, '_mi_activity_id', true ) );
		$opens_at = (string) get_post_meta( $post->ID, '_mi_registration_opens_at', true );
		$closes_at = (string) get_post_meta( $post->ID, '_mi_registration_closes_at', true );
		$event_starts_at = (string) get_post_meta( $post->ID, '_mi_event_starts_at', true );
		$event_ends_at = (string) get_post_meta( $post->ID, '_mi_event_ends_at', true );
		$event_location = (string) get_post_meta( $post->ID, '_mi_event_location', true );
		$capacity = max( 1, absint( get_post_meta( $post->ID, '_mi_capacity', true ) ?: 30 ) );
		$waitlist = '1' === get_post_meta( $post->ID, '_mi_waitlist_enabled', true );
		$waitlist_capacity = min( 10000, max( 1, absint( get_post_meta( $post->ID, '_mi_waitlist_capacity', true ) ?: 20 ) ) );
		$waitlist_offer_hours = min( 168, max( 1, absint( get_post_meta( $post->ID, '_mi_waitlist_offer_hours', true ) ?: 48 ) ) );
		$pricing_mode = get_post_meta( $post->ID, '_mi_pricing_mode', true ) ?: 'NONE';
		$fixed_price_cents = max( 0, (int) get_post_meta( $post->ID, '_mi_fixed_price_cents', true ) );
		$economic_mode = get_post_meta( $post->ID, '_mi_economic_mode', true ) ?: 'REGISTRATION_ONLY';
		$deposit_mode = 'FIXED' === get_post_meta( $post->ID, '_mi_deposit_mode', true ) ? 'FIXED' : 'PERCENTAGE';
		$deposit_percentage = min( 99, max( 1, absint( get_post_meta( $post->ID, '_mi_deposit_percentage', true ) ?: 30 ) ) );
		$deposit_fixed_cents = max( 0, absint( get_post_meta( $post->ID, '_mi_deposit_fixed_cents', true ) ) );
		$payment_methods = get_post_meta( $post->ID, '_mi_payment_methods', true );
		$payment_methods = is_array( $payment_methods ) ? $payment_methods : array();
		$identifier_display = get_post_meta( $post->ID, '_mi_identifier_display', true ) ?: 'TEXT';
		$reopened_payment_hours = min( 168, max( 1, absint( get_post_meta( $post->ID, '_mi_reopened_payment_hours', true ) ?: 48 ) ) );
		$payment_deadline_at = (string) get_post_meta( $post->ID, '_mi_payment_deadline_at', true );
		$marketing_enabled = '1' === get_post_meta( $post->ID, '_mi_marketing_enabled', true );
		$custom_participant_fields = MI_Field_Schema::sanitize_custom_fields( get_post_meta( $post->ID, '_mi_custom_participant_fields', true ) );
		$special_requests_enabled = '1' === get_post_meta( $post->ID, '_mi_special_requests_enabled', true );
		$ticket_types = get_post_meta( $post->ID, '_mi_ticket_types', true );
		$options = get_post_meta( $post->ID, '_mi_options', true );
		$options = is_array( $options ) ? $options : array();
		$field_configuration = MI_Field_Schema::event_configuration( $post->ID );
		$field_catalog = MI_Field_Schema::catalog();
		$field_profiles = MI_Field_Schema::profiles();
		$operational_profile = MI_Field_Schema::sanitize_operational_profile( get_post_meta( $post->ID, '_mi_operational_profile', true ) );
		if ( ! is_array( $ticket_types ) || empty( $ticket_types ) ) {
			$ticket_types = array( array( 'code' => 'standard', 'name' => 'Iscrizione', 'price_cents' => 0, 'max_per_order' => 5, 'capacity' => 0 ) );
		}
		$has_priced_options = (bool) array_filter( $options, static function ( $option ) { return is_array( $option ) && absint( $option['price_cents'] ?? 0 ) > 0; } );
		$ticket_prices_are_zero = ! array_filter( $ticket_types, static function ( $ticket ) { return is_array( $ticket ) && absint( $ticket['price_cents'] ?? 0 ) > 0; } );
		$service_pricing_saved = $has_priced_options && ( 'NONE' === strtoupper( (string) $pricing_mode ) || ( 'CALCULATED' === strtoupper( (string) $pricing_mode ) && $ticket_prices_are_zero ) );
		$reopened_payment_visible = $service_pricing_saved && in_array( $economic_mode, array( 'FULL_PAYMENT', 'DEPOSIT_BALANCE' ), true );
		$activities = get_posts( array( 'post_type' => self::GROUP_TYPE, 'post_status' => array( 'publish', 'draft' ), 'numberposts' => -1, 'orderby' => 'title', 'order' => 'ASC' ) );
		if ( class_exists( 'MI_Access' ) && 'ALL' !== MI_Access::activity_ids() ) {
			$scope = array_map( 'absint', (array) MI_Access::activity_ids() );
			$current_event_group_access = MI_Access::can_access_event( $post->ID );
			$activities = array_values( array_filter( $activities, static function ( $activity ) use ( $scope, $activity_id, $current_event_group_access ) {
				$group_id = absint( $activity->ID );
				return in_array( $group_id, $scope, true ) || ( $current_event_group_access && $group_id === $activity_id );
			} ) );
		}
		?>
		<div class="mi-admin-grid">
			<h3 class="mi-admin-section-title">Gruppo e disponibilità</h3>
			<p><label for="mi_activity_id"><strong>Gruppo</strong></label><br>
			<select id="mi_activity_id" name="mi_activity_id" required>
				<option value="">Seleziona gruppo</option>
				<?php foreach ( $activities as $activity ) : ?>
					<option value="<?php echo esc_attr( $activity->ID ); ?>" <?php selected( $activity_id, $activity->ID ); ?>><?php echo esc_html( $activity->post_title ); ?></option>
				<?php endforeach; ?>
			</select></p>
			<p><label for="mi_capacity"><strong>Posti disponibili</strong></label><br><input id="mi_capacity" name="mi_capacity" type="number" min="1" max="10000" value="<?php echo esc_attr( $capacity ); ?>" required></p>
			<h3 class="mi-admin-section-title">Date e lista d’attesa</h3>
			<p><label for="mi_registration_opens_at"><strong>Apertura iscrizioni</strong></label><br><input id="mi_registration_opens_at" name="mi_registration_opens_at" type="datetime-local" value="<?php echo esc_attr( $opens_at ); ?>"><br><small>Facoltativa: se vuota, le iscrizioni aprono subito alla pubblicazione.</small></p>
			<p><label for="mi_registration_closes_at"><strong>Chiusura iscrizioni</strong></label><br><input id="mi_registration_closes_at" name="mi_registration_closes_at" type="datetime-local" value="<?php echo esc_attr( $closes_at ); ?>" required></p>
			<p><label for="mi_event_starts_at"><strong>Data e ora dell’evento</strong></label><br><input id="mi_event_starts_at" name="mi_event_starts_at" type="datetime-local" value="<?php echo esc_attr( $event_starts_at ); ?>"></p>
			<p><label for="mi_event_ends_at"><strong>Data e ora di conclusione (facoltativa)</strong></label><br><input id="mi_event_ends_at" name="mi_event_ends_at" type="datetime-local" value="<?php echo esc_attr( $event_ends_at ); ?>"><br><small>Se manca, per la conservazione del registro email vale la data di inizio.</small></p>
			<p><label for="mi_event_location"><strong>Luogo dell’evento</strong></label><br><input id="mi_event_location" name="mi_event_location" type="text" maxlength="180" value="<?php echo esc_attr( $event_location ); ?>" placeholder="Es. Piazza San Pietro, Roma"></p>
			<?php MI_Place_Links::render_fields( $post->ID ); ?>
			<p><label><input name="mi_waitlist_enabled" type="checkbox" value="1" <?php checked( $waitlist ); ?>> Attiva automaticamente la lista d’attesa a esaurimento posti</label></p>
			<p><label for="mi_waitlist_capacity"><strong>Capienza massima lista d’attesa</strong></label><br><input id="mi_waitlist_capacity" name="mi_waitlist_capacity" type="number" min="1" max="10000" value="<?php echo esc_attr( $waitlist_capacity ); ?>"> persone<br><small>Quando la lista è piena, il modulo non accetta altre richieste. Valore predefinito: 20 persone.</small></p>
			<p><label><input type="checkbox" name="mi_waitlist_fast" value="1" <?php checked( '1', get_post_meta( $post->ID, '_mi_waitlist_fast', true ) ); ?>> Coda rapida negli ultimi giorni</label><br><small>A una settimana dall’evento, il tempo per accettare un posto si dimezza. Negli ultimi 3 giorni si dimezza di nuovo. Le scadenze delle email già inviate non cambiano.</small></p><p><label for="mi_waitlist_offer_hours"><strong>Tempo per accettare un posto liberato</strong></label><br><input id="mi_waitlist_offer_hours" name="mi_waitlist_offer_hours" type="number" min="1" max="168" value="<?php echo esc_attr( $waitlist_offer_hours ); ?>"> ore<br><small>La proposta scade dopo queste ore o alla scadenza comune dell’evento, se precedente. Se la scadenza comune è già passata, non vengono inviate nuove proposte.</small></p>
			<h3 class="mi-admin-section-title">Quote e pagamenti</h3>
			<p data-mi-reopened-payment-setting data-mi-service-pricing-saved="<?php echo esc_attr( $service_pricing_saved ? '1' : '0' ); ?>" <?php echo $reopened_payment_visible ? '' : 'hidden'; ?>><label for="mi_reopened_payment_hours"><strong>Tempo per pagare dopo una rettifica</strong></label><br><input id="mi_reopened_payment_hours" name="mi_reopened_payment_hours" type="number" min="1" max="168" value="<?php echo esc_attr( $reopened_payment_hours ); ?>"> ore<br><small>Se la rettifica riapre un pagamento e la scadenza comune è trascorsa o troppo vicina, concede almeno queste ore; una scadenza futura più lontana resta valida. Senza scadenza comune non viene creato un nuovo termine. L’offerta della lista d’attesa ha un termine dedicato, limitato dalla scadenza comune se presente.</small></p>
			<p><label for="mi_payment_deadline_at"><strong>Scadenza prenotazioni non saldate</strong></label><br><input id="mi_payment_deadline_at" name="mi_payment_deadline_at" type="datetime-local" value="<?php echo esc_attr( $payment_deadline_at ); ?>"></p>
			<p class="description">Lascia vuoto per non applicare una scadenza automatica. È usata soltanto per gli eventi con versamenti tracciati.</p>
			<p><label for="mi_pricing_mode"><strong>Prezzo</strong></label><br><select id="mi_pricing_mode" name="mi_pricing_mode"><option value="NONE" <?php selected( $pricing_mode, 'NONE' ); ?>>Nessun prezzo</option><option value="ZERO" <?php selected( $pricing_mode, 'ZERO' ); ?>>Gratuito</option><option value="FIXED" <?php selected( $pricing_mode, 'FIXED' ); ?>>Quota di partecipazione uguale per tutti</option><option value="CALCULATED" <?php selected( $pricing_mode, 'CALCULATED' ); ?>>Prezzi diversi secondo la tipologia</option></select></p>
			<p data-mi-fixed-price><label for="mi_fixed_price"><strong>Quota di partecipazione per persona</strong></label><br><input id="mi_fixed_price" name="mi_fixed_price" type="number" min="0.01" step="0.01" value="<?php echo esc_attr( number_format( $fixed_price_cents / 100, 2, '.', '' ) ); ?>"> €</p>
			<p><label for="mi_economic_mode"><strong>Modalità di pagamento richiesta</strong></label><br><select id="mi_economic_mode" name="mi_economic_mode"><option value="REGISTRATION_ONLY" <?php selected( $economic_mode, 'REGISTRATION_ONLY' ); ?>>Nessun pagamento previsto</option><option value="PRICE_ONLY" <?php selected( $economic_mode, 'PRICE_ONLY' ); ?>>Prezzo solamente informativo</option><option value="FULL_PAYMENT" <?php selected( $economic_mode, 'FULL_PAYMENT' ); ?>>Pagamento completo richiesto</option><option value="DEPOSIT_BALANCE" <?php selected( $economic_mode, 'DEPOSIT_BALANCE' ); ?>>Caparra richiesta, saldo successivo</option></select></p>
			<div data-mi-economic-deposit><p><label for="mi_deposit_mode"><strong>Come calcolare la caparra</strong></label><br><select id="mi_deposit_mode" name="mi_deposit_mode"><option value="PERCENTAGE" <?php selected( $deposit_mode, 'PERCENTAGE' ); ?>>Percentuale (%)</option><option value="FIXED" <?php selected( $deposit_mode, 'FIXED' ); ?>>Importo fisso (€)</option></select></p><p data-mi-deposit-percentage><label for="mi_deposit_percentage"><strong>Percentuale caparra</strong></label><br><input id="mi_deposit_percentage" name="mi_deposit_percentage" type="number" min="1" max="99" value="<?php echo esc_attr( $deposit_percentage ); ?>"> %</p><p data-mi-deposit-fixed><label for="mi_deposit_fixed"><strong>Importo fisso della caparra</strong></label><br><input id="mi_deposit_fixed" name="mi_deposit_fixed" type="number" min="0.01" step="0.01" value="<?php echo esc_attr( number_format( $deposit_fixed_cents / 100, 2, '.', '' ) ); ?>"> €</p></div>
			<fieldset data-mi-economic-payments><legend><strong>Fonti di pagamento ammesse</strong></legend><label><input type="checkbox" name="mi_payment_methods[]" value="BANK_TRANSFER" <?php checked( in_array( 'BANK_TRANSFER', $payment_methods, true ) ); ?>> Bonifico</label><br><label><input type="checkbox" name="mi_payment_methods[]" value="CARD" <?php checked( in_array( 'CARD', $payment_methods, true ) ); ?>> Carta</label><br><label><input type="checkbox" name="mi_payment_methods[]" value="CASH" <?php checked( in_array( 'CASH', $payment_methods, true ) ); ?>> Contante</label></fieldset>
			<p class="description" data-mi-economic-help aria-live="polite"></p>
			<h3 class="mi-admin-section-title">Comunicazioni e richieste</h3>
			<p><label><input name="mi_marketing_enabled" type="checkbox" value="1" <?php checked( $marketing_enabled ); ?>> Chiedi al referente se desidera ricevere informazioni su eventi simili</label></p>
			<p class="description">Attivando la domanda, l’indirizzo email del referente sarà obbligatorio per le nuove iscrizioni. La scelta di ricevere gli inviti resta facoltativa.</p>
			<p><label><input name="mi_special_requests_enabled" type="checkbox" value="1" <?php checked( $special_requests_enabled ); ?>> Mostra il campo facoltativo “Richieste particolari”</label></p>
		</div>
		<hr>
		<h3>Dati dei partecipanti</h3>
		<p><label for="mi_operational_profile"><strong>Vista operativa della segreteria</strong></label><br>
		<select id="mi_operational_profile" name="mi_operational_profile">
		<?php foreach ( MI_Field_Schema::operational_profiles() as $profile_key => $profile_label ) : ?>
			<option value="<?php echo esc_attr( $profile_key ); ?>" <?php selected( $operational_profile, $profile_key ); ?>><?php echo esc_html( $profile_label ); ?></option>
		<?php endforeach; ?>
		</select></p>
		<p class="description">La Segreteria parte da questa struttura e consente comunque di personalizzare le colonne. I dettagli collegati restano comprimibili.</p>
		<?php $participant_extra_scope = 'ALL' === strtoupper( (string) get_post_meta( $post->ID, '_mi_participant_extra_scope', true ) ) ? 'ALL' : 'ONE'; ?>
		<fieldset><legend><strong>A chi chiedere i dati aggiuntivi</strong></legend>
			<label><input type="radio" name="mi_participant_extra_scope" value="ONE" <?php checked( $participant_extra_scope, 'ONE' ); ?>> Solo a uno degli iscritti (il primo è selezionato automaticamente)</label><br>
			<label><input type="radio" name="mi_participant_extra_scope" value="ALL" <?php checked( $participant_extra_scope, 'ALL' ); ?>> A tutti gli iscritti</label>
		</fieldset>
		<p class="description">Nome e cognome restano sempre obbligatori per ogni partecipante. Se scegli “solo a uno”, gli altri dati possono comunque essere aggiunti facoltativamente.</p>
		<p><label for="mi_data_profile"><strong>Profilo iniziale</strong></label><br>
		<select id="mi_data_profile" name="mi_data_profile">
		<?php foreach ( $field_profiles as $profile_key => $profile ) : ?>
			<option value="<?php echo esc_attr( $profile_key ); ?>" <?php selected( $field_configuration['profile'], $profile_key ); ?>><?php echo esc_html( $profile['label'] ); ?></option>
		<?php endforeach; ?>
		</select></p>
		<p class="description">Nome e cognome sono sempre richiesti. Attiva soltanto gli altri dati realmente necessari per questo evento.</p>
		<div class="mi-field-config" data-mi-profiles="<?php echo esc_attr( wp_json_encode( $field_profiles ) ); ?>">
		<?php foreach ( $field_catalog as $field_key => $field ) : ?>
			<div class="mi-field-config__item" data-mi-field="<?php echo esc_attr( $field_key ); ?>">
				<label><input type="checkbox" name="mi_participant_fields[]" value="<?php echo esc_attr( $field_key ); ?>" <?php checked( in_array( $field_key, $field_configuration['enabled'], true ) ); ?> data-mi-field-enabled> <strong><?php echo esc_html( $field['label'] ); ?></strong></label>
				<label class="mi-field-config__required"><input type="checkbox" name="mi_participant_required[]" value="<?php echo esc_attr( $field_key ); ?>" <?php checked( in_array( $field_key, $field_configuration['required'], true ) ); ?> data-mi-field-required> Obbligatorio</label>
				<small><?php echo esc_html( $field['help'] ?? '' ); ?></small>
			</div>
		<?php endforeach; ?>
		</div>
		<div class="mi-field-preview" aria-live="polite">
			<strong>Anteprima partecipante</strong>
			<ul data-mi-field-preview></ul>
		</div>
		<h3>Domande personalizzate</h3>
		<p class="description">Aggiungi domande specifiche per questo evento. Le risposte seguiranno la scelta “solo uno” oppure “tutti gli iscritti”.</p>
		<div class="mi-responsive-table mi-config-table" tabindex="0" role="region" aria-label="Domande personalizzate"><table class="widefat striped" id="mi-custom-fields"><thead><tr><th scope="col">Codice</th><th scope="col">Domanda</th><th scope="col">Tipo risposta</th><th scope="col">Scelte</th><th scope="col">Conservazione</th><th scope="col">Obbligatoria</th><th scope="col"></th></tr></thead><tbody>
		<?php foreach ( $custom_participant_fields as $custom_index => $field ) : ?>
			<tr><td><input name="mi_custom_field_key[<?php echo esc_attr( $custom_index ); ?>]" value="<?php echo esc_attr( preg_replace( '/^custom_/', '', $field['key'] ) ); ?>" pattern="[a-z0-9_\-]+"></td><td><input name="mi_custom_field_label[<?php echo esc_attr( $custom_index ); ?>]" value="<?php echo esc_attr( $field['label'] ); ?>" required></td><td><select name="mi_custom_field_type[<?php echo esc_attr( $custom_index ); ?>]"><?php foreach ( array( 'text' => 'Risposta breve', 'yesno' => 'Sì / No', 'textarea' => 'Risposta lunga', 'date' => 'Data', 'select' => 'Scelta singola', 'email' => 'Email', 'tel' => 'Cellulare' ) as $type => $label ) : ?><option value="<?php echo esc_attr( $type ); ?>" <?php selected( $field['type'], $type ); ?>><?php echo esc_html( $label ); ?></option><?php endforeach; ?></select></td><td><input name="mi_custom_field_options[<?php echo esc_attr( $custom_index ); ?>]" value="<?php echo esc_attr( implode( ' | ', $field['options'] ?? array() ) ); ?>" placeholder="Opzione A | Opzione B"></td><td><select name="mi_custom_field_retention[<?php echo esc_attr( $custom_index ); ?>]"><option value="STANDARD">WordPress e Sheets</option><option value="SHEETS_ONLY" <?php selected( $field['retention'] ?? '', 'SHEETS_ONLY' ); ?>>Escludi dalle copie di riepilogo</option></select></td><td><input type="hidden" name="mi_custom_field_required[<?php echo esc_attr( $custom_index ); ?>]" value="0"><input name="mi_custom_field_required[<?php echo esc_attr( $custom_index ); ?>]" type="checkbox" value="1" <?php checked( ! empty( $field['required'] ) ); ?>></td><td><button type="button" class="button mi-remove-custom-field">Rimuovi</button></td></tr>
		<?php endforeach; ?>
		</tbody></table></div>
		<p><button type="button" class="button" id="mi-add-custom-field">Aggiungi domanda</button></p>
		<h3>Tipologie di iscrizione</h3>
		<div class="mi-responsive-table mi-config-table" tabindex="0" role="region" aria-label="Tipologie di iscrizione"><table class="widefat striped" id="mi-ticket-types"><thead><tr><th scope="col">Codice</th><th scope="col">Nome</th><th scope="col">Prezzo €</th><th scope="col">Massimo per ordine</th><th scope="col">Capienza tipo</th><th scope="col"></th></tr></thead><tbody>
		<?php foreach ( $ticket_types as $index => $ticket ) : ?>
			<tr><td><input name="mi_ticket_code[]" value="<?php echo esc_attr( $ticket['code'] ); ?>" pattern="[a-z0-9\-]+" required></td><td><input name="mi_ticket_name[]" value="<?php echo esc_attr( $ticket['name'] ); ?>" required></td><td><input name="mi_ticket_price[]" type="number" min="0" step="0.01" value="<?php echo esc_attr( number_format( (int) $ticket['price_cents'] / 100, 2, '.', '' ) ); ?>" required></td><td><input name="mi_ticket_max[]" type="number" min="1" max="20" value="<?php echo esc_attr( $ticket['max_per_order'] ); ?>" required></td><td><input name="mi_ticket_capacity[]" type="number" min="0" max="10000" value="<?php echo esc_attr( absint( $ticket['capacity'] ?? 0 ) ); ?>"><small>0 = capienza evento</small></td><td><button type="button" class="button mi-remove-ticket">Rimuovi</button></td></tr>
		<?php endforeach; ?>
		</tbody></table></div>
		<p><button type="button" class="button" id="mi-add-ticket">Aggiungi tipologia</button></p>
		<h3>Opzioni</h3>
		<div class="mi-responsive-table mi-config-table" tabindex="0" role="region" aria-label="Opzioni"><table class="widefat striped" id="mi-options"><thead><tr><th scope="col">Codice</th><th scope="col">Etichetta</th><th scope="col">Ambito</th><th scope="col">Prezzo €</th><th scope="col">Massimo</th><th scope="col"></th></tr></thead><tbody>
		<?php foreach ( $options as $option ) : ?>
		<tr><td><input name="mi_option_code[]" value="<?php echo esc_attr( $option['code'] ); ?>" pattern="[a-z0-9\-]+" required></td><td><input name="mi_option_name[]" value="<?php echo esc_attr( $option['name'] ); ?>" required></td><td><select name="mi_option_scope[]"><option value="ORDER" <?php selected( $option['scope'], 'ORDER' ); ?>>Ordine</option><option value="TICKET" <?php selected( $option['scope'], 'TICKET' ); ?>>Partecipante</option></select></td><td><input name="mi_option_price[]" type="number" min="0" step="0.01" required value="<?php echo esc_attr( number_format( (int) $option['price_cents'] / 100, 2, '.', '' ) ); ?>"></td><td><input name="mi_option_max[]" type="number" min="1" max="20" value="<?php echo esc_attr( absint( $option['max_quantity'] ?? 1 ) ); ?>"></td><td><button type="button" class="button mi-remove-option">Rimuovi</button></td></tr>
		<?php endforeach; ?>
		</tbody></table></div><p><button type="button" class="button" id="mi-add-option">Aggiungi opzione</button></p>
		<p class="description">Il totale sarà sempre ricalcolato sul server. La spedizione delle conferme dipende dalla modalità email scelta dall’amministratore.</p>
		<?php
	}

	public static function render_shortcode_box( $post ) {
		echo '<p>Inserisci questo shortcode nella bozza destinata al modulo:</p>';
		echo '<code>[modulo_iscrizioni event=&quot;' . esc_html( $post->ID ) . '&quot;]</code>';
		$preview_url = wp_nonce_url( add_query_arg( array( 'action' => 'mi_anteprima_evento', 'event' => $post->ID ), admin_url( 'admin-post.php' ) ), 'mi_anteprima_evento_' . $post->ID );
		echo '<p><a class="button button-primary" href="' . esc_url( $preview_url ) . '" target="_blank" rel="noopener">Apri anteprima riservata</a></p>';
		echo '<p><strong>Pagina consigliata:</strong> scegli il modello “Iscrizione — modalità concentrata” negli attributi della pagina. Il modello nasconde soltanto in quella pagina menu, intestazione, barra laterale e piè di pagina del tema.</p>';
		echo '<p>Per completare la testata pubblica imposta data, ora e luogo e usa l’immagine in evidenza come copertina.</p>';
	}

	public static function render_activity_box( $post ) {
		wp_nonce_field( 'mi_save_activity', 'mi_activity_nonce' );
		MI_Attendance_Report::period_fields( $post->ID );
		echo '<p><label><input type="checkbox" name="mi_annual_attendance_report" value="1" ' . checked( get_post_meta( $post->ID, '_mi_annual_attendance_report', true ), '1', false ) . '> Serve avere un Rapporto annuale delle presenze del gruppo?</label></p>';
		$primary_color = sanitize_hex_color( get_post_meta( $post->ID, '_mi_primary_color', true ) ) ?: ( sanitize_hex_color( get_post_meta( $post->ID, '_mi_accent_color', true ) ) ?: '#151b38' );
		$secondary_color = sanitize_hex_color( get_post_meta( $post->ID, '_mi_secondary_color', true ) ) ?: '#337ab7';
		$cover_id = absint( get_post_meta( $post->ID, '_mi_group_cover_image_id', true ) );
		echo '<p>Usa l’immagine in evidenza come logo del gruppo. Logo, immagine e colori vengono ereditati dagli eventi, salvo sostituzione nel singolo evento.</p>';
		echo '<input type="hidden" id="mi_group_cover_image_id" name="mi_group_cover_image_id" value="' . esc_attr( $cover_id ) . '">';
		echo '<p><button type="button" class="button" data-mi-group-cover>Scegli immagine del gruppo</button> <button type="button" class="button-link-delete" data-mi-group-cover-remove>Rimuovi</button></p>';
		echo '<div data-mi-group-cover-preview>' . ( $cover_id ? wp_get_attachment_image( $cover_id, 'medium' ) : '<span class="description">Nessuna immagine predefinita.</span>' ) . '</div>';
		echo '<p><label for="mi_primary_color"><strong>Colore primario</strong></label><br><input id="mi_primary_color" name="mi_primary_color" type="color" value="' . esc_attr( $primary_color ) . '"></p>';
		echo '<p><label for="mi_secondary_color"><strong>Colore secondario / CTA</strong></label><br><input id="mi_secondary_color" name="mi_secondary_color" type="color" value="' . esc_attr( $secondary_color ) . '"></p>';
		echo '<p class="description">Il primario identifica intestazioni e stati attivi; il secondario viene usato per pulsanti e link. Il testo email sceglie automaticamente bianco o scuro per il contrasto.</p>';
	}

	public static function save_activity( $post_id, $post ) {
		if ( ! isset( $_POST['mi_activity_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['mi_activity_nonce'] ) ), 'mi_save_activity' ) ) return;
		if ( wp_is_post_autosave( $post_id ) || wp_is_post_revision( $post_id ) || ! current_user_can( 'manage_options' ) ) return;
		try { $period = MI_Attendance_Report::submitted_period( $post_id, wp_unslash( $_POST ) ); }
		catch ( InvalidArgumentException $e ) { wp_die( esc_html( $e->getMessage() ) ); }
		update_post_meta( $post_id, '_mi_attendance_from_month', $period[0] );
		update_post_meta( $post_id, '_mi_attendance_to_month', $period[1] );
		update_post_meta( $post_id, '_mi_annual_attendance_report', isset( $_POST['mi_annual_attendance_report'] ) && '1' === $_POST['mi_annual_attendance_report'] ? '1' : '0' );
		$primary_color = isset( $_POST['mi_primary_color'] ) ? sanitize_hex_color( wp_unslash( $_POST['mi_primary_color'] ) ) : '';
		$secondary_color = isset( $_POST['mi_secondary_color'] ) ? sanitize_hex_color( wp_unslash( $_POST['mi_secondary_color'] ) ) : '';
		$cover_id = isset( $_POST['mi_group_cover_image_id'] ) ? absint( $_POST['mi_group_cover_image_id'] ) : 0;
		if ( $cover_id && ! wp_attachment_is_image( $cover_id ) ) $cover_id = 0;
		$primary_color = $primary_color ?: '#151b38';
		$secondary_color = $secondary_color ?: '#337ab7';
		update_post_meta( $post_id, '_mi_primary_color', $primary_color );
		update_post_meta( $post_id, '_mi_secondary_color', $secondary_color );
		update_post_meta( $post_id, '_mi_accent_color', $primary_color );
		if ( $cover_id ) update_post_meta( $post_id, '_mi_group_cover_image_id', $cover_id ); else delete_post_meta( $post_id, '_mi_group_cover_image_id' );
		$dependent_events = get_posts( array( 'post_type' => self::EVENT_TYPE, 'post_status' => array( 'publish', 'private', 'mi_archived' ), 'numberposts' => -1, 'fields' => 'ids', 'meta_key' => '_mi_activity_id', 'meta_value' => $post_id ) );
		foreach ( $dependent_events as $event_id ) update_post_meta( $event_id, '_mi_needs_republish', '1' );
	}

	public static function save_event( $post_id, $post ) {
		if ( ! isset( $_POST['mi_event_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['mi_event_nonce'] ) ), 'mi_save_event' ) ) {
			return;
		}
		if ( wp_is_post_autosave( $post_id ) || wp_is_post_revision( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$preflight_error = self::$invalid_submission_errors[(int) $post_id] ?? self::$invalid_submission_errors['new'] ?? '';
		unset( self::$invalid_submission_errors[(int) $post_id], self::$invalid_submission_errors['new'] );
		if ( $preflight_error ) {
			self::reject_save( $post_id );
			set_transient( 'mi_publication_error_' . get_current_user_id(), $preflight_error, MINUTE_IN_SECONDS );
			return;
		}
		if ( ! MI_Amount::valid_event_prices( $_POST ) ) {
			self::reject_save( $post_id );
			set_transient( 'mi_publication_error_' . get_current_user_id(), 'Metadati dell’evento non salvati: correggi gli importi vuoti o non validi. Tutte le impostazioni precedenti sono state conservate, non soltanto i prezzi.', MINUTE_IN_SECONDS );
			return;
		}

		$posted_economic_mode = strtoupper( sanitize_key( wp_unslash( $_POST['mi_economic_mode'] ?? 'REGISTRATION_ONLY' ) ) );
		$posted_deposit_mode = strtoupper( sanitize_key( wp_unslash( $_POST['mi_deposit_mode'] ?? 'PERCENTAGE' ) ) );
		$posted_deposit_percentage = absint( $_POST['mi_deposit_percentage'] ?? 30 );
		$posted_pricing_mode = strtoupper( sanitize_key( wp_unslash( $_POST['mi_pricing_mode'] ?? 'NONE' ) ) );
		$posted_payment_methods = array_values( array_intersect( array( 'BANK_TRANSFER', 'CARD', 'CASH' ), array_map( 'strtoupper', array_map( 'sanitize_key', (array) wp_unslash( $_POST['mi_payment_methods'] ?? array() ) ) ) ) );
		if ( 'DEPOSIT_BALANCE' === $posted_economic_mode && 'PERCENTAGE' === $posted_deposit_mode && ( $posted_deposit_percentage < 1 || $posted_deposit_percentage > 99 ) ) {
			self::reject_save( $post_id );
			set_transient( 'mi_publication_error_' . get_current_user_id(), 'Evento non salvato: indica una percentuale di caparra compresa tra 1 e 99.', MINUTE_IN_SECONDS );
			return;
		}
		if ( 'ZERO' !== $posted_pricing_mode && in_array( $posted_economic_mode, array( 'FULL_PAYMENT', 'DEPOSIT_BALANCE' ), true ) && ! $posted_payment_methods ) {
			self::reject_save( $post_id );
			set_transient( 'mi_publication_error_' . get_current_user_id(), 'Evento non salvato: se è richiesto un pagamento, seleziona almeno un metodo accettato.', MINUTE_IN_SECONDS );
			return;
		}
		$activity_id = isset( $_POST['mi_activity_id'] ) ? absint( $_POST['mi_activity_id'] ) : 0;
		$current_activity_id = absint( get_post_meta( $post_id, '_mi_activity_id', true ) );
		if ( ! $activity_id ) $activity_id = $current_activity_id;
		if ( ! $activity_id || self::ACTIVITY_TYPE !== get_post_type( $activity_id ) || ! self::can_access_submission_activity( $post_id, $activity_id ) ) {
			self::reject_save( $post_id );
			set_transient( 'mi_publication_error_' . get_current_user_id(), 'Evento non salvato: scegli un gruppo valido e accessibile.', MINUTE_IN_SECONDS );
			return;
		}
		$event_starts_at_input = sanitize_text_field( wp_unslash( $_POST['mi_event_starts_at'] ?? get_post_meta( $post_id, '_mi_event_starts_at', true ) ) );
		$opens_at_input = sanitize_text_field( wp_unslash( $_POST['mi_registration_opens_at'] ?? get_post_meta( $post_id, '_mi_registration_opens_at', true ) ) );
		$closes_at_input = sanitize_text_field( wp_unslash( $_POST['mi_registration_closes_at'] ?? get_post_meta( $post_id, '_mi_registration_closes_at', true ) ) );
		$event_ends_at = sanitize_text_field( wp_unslash( $_POST['mi_event_ends_at'] ?? get_post_meta( $post_id, '_mi_event_ends_at', true ) ) );
		$date_validation = MI_Registration_Service::validate_event_dates( array( 'opens_at' => $opens_at_input, 'closes_at' => $closes_at_input, 'event_starts_at' => $event_starts_at_input, 'event_ends_at' => $event_ends_at ), (string) get_post_meta( $post_id, '_mi_registration_closes_at', true ) );
		if ( is_wp_error( $date_validation ) ) {
			self::reject_save( $post_id );
			set_transient( 'mi_publication_error_' . get_current_user_id(), $date_validation->get_error_message(), MINUTE_IN_SECONDS );
			return;
		}
		$travel_dates = class_exists( 'MI_Travel' ) ? MI_Travel::validate_event_start( $post_id, $event_starts_at_input ) : true;
		if ( is_wp_error( $travel_dates ) ) {
			self::reject_save( $post_id );
			set_transient( 'mi_publication_error_' . get_current_user_id(), $travel_dates->get_error_message(), MINUTE_IN_SECONDS );
			return;
		}
		$payment_deadline_at = sanitize_text_field( wp_unslash( $_POST['mi_payment_deadline_at'] ?? '' ) );
		if ( ! self::valid_local_datetime( $payment_deadline_at ) ) {
			self::reject_save( $post_id );
			set_transient( 'mi_publication_error_' . get_current_user_id(), 'Metadati dell’evento non salvati: la scadenza dei pagamenti non è una data e ora valida. Le impostazioni precedenti sono state conservate.', MINUTE_IN_SECONDS );
			return;
		}
		$previous_payment_deadline = (string) get_post_meta( $post_id, '_mi_payment_deadline_at', true );
		$event_starts_at_input = sanitize_text_field( wp_unslash( $_POST['mi_event_starts_at'] ?? get_post_meta( $post_id, '_mi_event_starts_at', true ) ) );
		$previous_event_starts_at = (string) get_post_meta( $post_id, '_mi_event_starts_at', true );
		$payment_settings_changed = $payment_deadline_at !== $previous_payment_deadline || $event_starts_at_input !== $previous_event_starts_at;
		if ( $payment_deadline_at && $payment_settings_changed ) {
			$now = new DateTimeImmutable( 'now', wp_timezone() );
			$event_starts_at_date = self::valid_local_datetime( $event_starts_at_input ) && $event_starts_at_input ? DateTimeImmutable::createFromFormat( '!Y-m-d\\TH:i', $event_starts_at_input, wp_timezone() ) : null;
			$payment_deadline_date = DateTimeImmutable::createFromFormat( '!Y-m-d\\TH:i', $payment_deadline_at, wp_timezone() );
			if ( $event_starts_at_date && $event_starts_at_date > $now && ( $payment_deadline_date <= $now || $payment_deadline_date > $event_starts_at_date ) ) {
				self::reject_save( $post_id );
				set_transient( 'mi_publication_error_' . get_current_user_id(), 'Metadati dell’evento non salvati: per un evento futuro la scadenza dei pagamenti deve essere futura e non successiva all’inizio dell’evento. Le impostazioni precedenti sono state conservate.', MINUTE_IN_SECONDS );
				return;
			}
		}
		$maps_place = MI_Place_Links::save_from_request( $post_id );
		if ( is_wp_error( $maps_place ) ) { self::reject_save( $post_id ); set_transient( 'mi_publication_error_' . get_current_user_id(), $maps_place->get_error_message(), MINUTE_IN_SECONDS ); return; }
		if ( $current_activity_id && $activity_id !== $current_activity_id ) {
			global $wpdb;
			$has_registrations = (bool) $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM {$wpdb->prefix}mi_registrations WHERE event_id = %d LIMIT 1", $post_id ) );
			if ( $has_registrations ) {
				$activity_id = $current_activity_id;
				set_transient( 'mi_publication_error_' . get_current_user_id(), 'Gruppo non modificato: un evento con iscrizioni richiede una migrazione amministrativa esplicita.', MINUTE_IN_SECONDS );
			}
		}
		update_post_meta( $post_id, '_mi_activity_id', $activity_id );

		$capacity = isset( $_POST['mi_capacity'] ) ? min( 10000, max( 1, absint( $_POST['mi_capacity'] ) ) ) : 30;
		update_post_meta( $post_id, '_mi_capacity', $capacity );
		update_post_meta( $post_id, '_mi_waitlist_enabled', isset( $_POST['mi_waitlist_enabled'] ) ? '1' : '0' );
		update_post_meta( $post_id, '_mi_waitlist_capacity', min( 10000, max( 1, absint( $_POST['mi_waitlist_capacity'] ?? 20 ) ) ) );
		update_post_meta( $post_id, '_mi_waitlist_fast', empty( $_POST['mi_waitlist_fast'] ) ? '0' : '1' );
		update_post_meta( $post_id, '_mi_waitlist_offer_hours', min( 168, max( 1, absint( $_POST['mi_waitlist_offer_hours'] ?? 48 ) ) ) );
		if ( isset( $_POST['mi_reopened_payment_hours'] ) ) update_post_meta( $post_id, '_mi_reopened_payment_hours', min( 168, max( 1, absint( $_POST['mi_reopened_payment_hours'] ) ) ) );
		update_post_meta( $post_id, '_mi_payment_deadline_at', $payment_deadline_at );
		delete_post_meta( $post_id, '_mi_reservation_minutes' );
		if ( ! get_post_meta( $post_id, '_mi_privacy_policy_version', true ) ) update_post_meta( $post_id, '_mi_privacy_policy_version', wp_date( 'Y-m' ) );
		if ( ! get_post_meta( $post_id, '_mi_privacy_consent_id', true ) ) update_post_meta( $post_id, '_mi_privacy_consent_id', 'privacy-' . $post_id );
		update_post_meta( $post_id, '_mi_marketing_enabled', isset( $_POST['mi_marketing_enabled'] ) ? '1' : '0' );
		if ( ! get_post_meta( $post_id, '_mi_marketing_consent_id', true ) ) update_post_meta( $post_id, '_mi_marketing_consent_id', 'marketing-' . $post_id );
		update_post_meta( $post_id, '_mi_special_requests_enabled', isset( $_POST['mi_special_requests_enabled'] ) ? '1' : '0' );

		foreach ( array( 'opens_at', 'closes_at' ) as $field ) {
			$key = 'mi_registration_' . $field;
			$value = isset( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : '';
			if ( ( 'opens_at' === $field && isset( $_POST[ $key ] ) && '' === $value ) || preg_match( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $value ) ) {
				update_post_meta( $post_id, '_mi_registration_' . $field, $value );
			}
		}
		$event_starts_at = isset( $_POST['mi_event_starts_at'] ) ? sanitize_text_field( wp_unslash( $_POST['mi_event_starts_at'] ) ) : '';
		if ( '' === $event_starts_at || preg_match( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $event_starts_at ) ) {
			update_post_meta( $post_id, '_mi_event_starts_at', $event_starts_at );
		}
		$event_location = isset( $_POST['mi_event_location'] ) ? sanitize_text_field( wp_unslash( $_POST['mi_event_location'] ) ) : '';
		update_post_meta( $post_id, '_mi_event_ends_at', $event_ends_at );
		update_post_meta( $post_id, '_mi_event_location', mb_substr( $event_location, 0, 180 ) );

		$pricing_mode = isset( $_POST['mi_pricing_mode'] ) ? sanitize_key( wp_unslash( $_POST['mi_pricing_mode'] ) ) : 'none';
		$pricing_mode = strtoupper( $pricing_mode );
		$pricing_mode = in_array( $pricing_mode, array( 'NONE', 'ZERO', 'FIXED', 'CALCULATED' ), true ) ? $pricing_mode : 'NONE';
		update_post_meta( $post_id, '_mi_pricing_mode', $pricing_mode );
		$fixed_price_raw = isset( $_POST['mi_fixed_price'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['mi_fixed_price'] ) ) ) : '';
		update_post_meta( $post_id, '_mi_fixed_price_cents', 'FIXED' === $pricing_mode ? self::price_cents( $fixed_price_raw ) : 0 );

		$economic_mode = isset( $_POST['mi_economic_mode'] ) ? strtoupper( sanitize_key( wp_unslash( $_POST['mi_economic_mode'] ) ) ) : 'REGISTRATION_ONLY';
		$economic_modes = array( 'REGISTRATION_ONLY', 'PRICE_ONLY', 'FULL_PAYMENT', 'DEPOSIT_BALANCE' );
		$economic_mode = in_array( $economic_mode, $economic_modes, true ) ? $economic_mode : 'REGISTRATION_ONLY';
		update_post_meta( $post_id, '_mi_economic_mode', $economic_mode );
		$deposit_mode = isset( $_POST['mi_deposit_mode'] ) && 'FIXED' === strtoupper( sanitize_key( wp_unslash( $_POST['mi_deposit_mode'] ) ) ) ? 'FIXED' : 'PERCENTAGE';
		$deposit_percentage = isset( $_POST['mi_deposit_percentage'] ) ? min( 99, max( 1, absint( $_POST['mi_deposit_percentage'] ) ) ) : 30;
		$deposit_fixed_raw = isset( $_POST['mi_deposit_fixed'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['mi_deposit_fixed'] ) ) ) : '';
		$deposit_fixed = self::price_cents( $deposit_fixed_raw );
		update_post_meta( $post_id, '_mi_deposit_mode', $deposit_mode );
		update_post_meta( $post_id, '_mi_deposit_percentage', $deposit_percentage );
		update_post_meta( $post_id, '_mi_deposit_fixed_cents', 'DEPOSIT_BALANCE' === $economic_mode && 'FIXED' === $deposit_mode ? $deposit_fixed : 0 );
		$raw_payment_methods = isset( $_POST['mi_payment_methods'] ) ? (array) wp_unslash( $_POST['mi_payment_methods'] ) : array();
		$payment_methods = array_values( array_intersect( array( 'BANK_TRANSFER', 'CARD', 'CASH' ), array_map( 'strtoupper', array_map( 'sanitize_key', $raw_payment_methods ) ) ) );
		if ( ! in_array( $economic_mode, array( 'FULL_PAYMENT', 'DEPOSIT_BALANCE' ), true ) ) {
			$payment_methods = array();
		}
		update_post_meta( $post_id, '_mi_payment_methods', $payment_methods );
		update_post_meta( $post_id, '_mi_operational_profile', MI_Field_Schema::sanitize_operational_profile( wp_unslash( $_POST['mi_operational_profile'] ?? 'AUTOMATICO' ) ) );

		update_post_meta( $post_id, '_mi_event_qr_enabled', ! empty( $_POST['mi_event_qr_enabled'] ) ? '1' : '0' );
		if ( isset( $_POST['mi_identifier_display'] ) ) {
			$identifier = strtoupper( sanitize_key( wp_unslash( $_POST['mi_identifier_display'] ) ) );
			update_post_meta( $post_id, '_mi_identifier_display', in_array( $identifier, array( 'NONE', 'TEXT', 'QR', 'BARCODE' ), true ) ? $identifier : 'TEXT' );
		}

		$field_configuration = MI_Field_Schema::sanitize_configuration(
			isset( $_POST['mi_data_profile'] ) ? wp_unslash( $_POST['mi_data_profile'] ) : 'MINIMAL',
			isset( $_POST['mi_participant_fields'] ) ? (array) wp_unslash( $_POST['mi_participant_fields'] ) : array(),
			isset( $_POST['mi_participant_required'] ) ? (array) wp_unslash( $_POST['mi_participant_required'] ) : array()
		);
		update_post_meta( $post_id, '_mi_data_profile', $field_configuration['profile'] );
		update_post_meta( $post_id, '_mi_participant_fields', $field_configuration['enabled'] );
		update_post_meta( $post_id, '_mi_participant_required_fields', $field_configuration['required'] );
		$custom_keys = (array) wp_unslash( $_POST['mi_custom_field_key'] ?? array() );
		$custom_labels = (array) wp_unslash( $_POST['mi_custom_field_label'] ?? array() );
		$custom_types = (array) wp_unslash( $_POST['mi_custom_field_type'] ?? array() );
		$custom_options = (array) wp_unslash( $_POST['mi_custom_field_options'] ?? array() );
		$custom_retention = (array) wp_unslash( $_POST['mi_custom_field_retention'] ?? array() );
		$custom_required = (array) wp_unslash( $_POST['mi_custom_field_required'] ?? array() );
		$custom_rows = array();
		foreach ( $custom_labels as $index => $label ) $custom_rows[] = array( 'key' => $custom_keys[ $index ] ?? '', 'label' => $label, 'type' => $custom_types[ $index ] ?? 'text', 'options' => $custom_options[ $index ] ?? '', 'retention' => $custom_retention[ $index ] ?? 'STANDARD', 'required' => ! empty( $custom_required[ $index ] ) );
		update_post_meta( $post_id, '_mi_custom_participant_fields', wp_slash( MI_Field_Schema::sanitize_custom_fields( $custom_rows ) ) );
		update_post_meta( $post_id, '_mi_high_impact_approved', MI_Field_Schema::has_high_impact_fields( $field_configuration ) ? '1' : '0' );
		$participant_extra_scope = isset( $_POST['mi_participant_extra_scope'] ) ? strtoupper( sanitize_key( wp_unslash( $_POST['mi_participant_extra_scope'] ) ) ) : 'ONE';
		update_post_meta( $post_id, '_mi_participant_extra_scope', 'ALL' === $participant_extra_scope ? 'ALL' : 'ONE' );

		$codes = isset( $_POST['mi_ticket_code'] ) ? (array) wp_unslash( $_POST['mi_ticket_code'] ) : array();
		$names = isset( $_POST['mi_ticket_name'] ) ? (array) wp_unslash( $_POST['mi_ticket_name'] ) : array();
		$prices = isset( $_POST['mi_ticket_price'] ) ? (array) wp_unslash( $_POST['mi_ticket_price'] ) : array();
		$maximums = isset( $_POST['mi_ticket_max'] ) ? (array) wp_unslash( $_POST['mi_ticket_max'] ) : array();
		$capacities = isset( $_POST['mi_ticket_capacity'] ) ? (array) wp_unslash( $_POST['mi_ticket_capacity'] ) : array();
		$tickets = array();
		$seen = array();
		foreach ( array_slice( $codes, 0, 50, true ) as $index => $raw_code ) {
			$code = sanitize_title( $raw_code );
			$name = isset( $names[ $index ] ) ? sanitize_text_field( $names[ $index ] ) : '';
			if ( ! $code || ! $name || isset( $seen[ $code ] ) ) {
				continue;
			}
			$seen[ $code ] = true;
			$tickets[] = array(
				'code'          => $code,
				'name'          => $name,
				'price_cents'   => self::price_cents( $prices[ $index ] ?? 0 ),
				'max_per_order' => min( 20, max( 1, absint( $maximums[ $index ] ?? 1 ) ) ),
				'capacity'      => min( 10000, absint( $capacities[ $index ] ?? 0 ) ),
			);
		}
		if ( empty( $tickets ) ) {
			$tickets[] = array( 'code' => 'standard', 'name' => 'Iscrizione', 'price_cents' => 0, 'max_per_order' => 5, 'capacity' => 0 );
		}
		update_post_meta( $post_id, '_mi_ticket_types', wp_slash( $tickets ) );

		$option_codes = isset( $_POST['mi_option_code'] ) ? (array) wp_unslash( $_POST['mi_option_code'] ) : array();
		$option_names = isset( $_POST['mi_option_name'] ) ? (array) wp_unslash( $_POST['mi_option_name'] ) : array();
		$option_scopes = isset( $_POST['mi_option_scope'] ) ? (array) wp_unslash( $_POST['mi_option_scope'] ) : array();
		$option_prices = isset( $_POST['mi_option_price'] ) ? (array) wp_unslash( $_POST['mi_option_price'] ) : array();
		$option_maximums = isset( $_POST['mi_option_max'] ) ? (array) wp_unslash( $_POST['mi_option_max'] ) : array();
		$options = array();
		$seen_options = array();
		$previous_options = array_column( (array) get_post_meta( $post_id, '_mi_options', true ), null, 'code' );
		foreach ( array_slice( $option_codes, 0, 50, true ) as $index => $raw_code ) {
			$code = sanitize_title( $raw_code );
			$name = sanitize_text_field( $option_names[ $index ] ?? '' );
			if ( ! $code || ! $name || isset( $seen_options[ $code ] ) ) {
				continue;
			}
			$seen_options[ $code ] = true;
			$scope = strtoupper( sanitize_key( $option_scopes[ $index ] ?? 'ORDER' ) );
			$options[] = array(
				'code'         => $code,
				'name'         => $name,
				'scope'        => in_array( $scope, array( 'ORDER', 'TICKET' ), true ) ? $scope : 'ORDER',
				'price_cents'  => self::price_cents( $option_prices[ $index ] ?? 0 ),
				'max_quantity' => min( 20, max( 1, absint( $option_maximums[ $index ] ?? 1 ) ) ),
			);
		}
		foreach ( $options as &$option ) foreach ( array( 'category', 'choice_group', 'direction' ) as $key ) {
			$previous = $previous_options[$option['code']] ?? array();
			if ( array_key_exists( $key, $previous ) ) $option[$key] = $previous[$key];
		}
		unset( $option );
		update_post_meta( $post_id, '_mi_options', wp_slash( $options ) );
		update_post_meta( $post_id, '_mi_overnight_enabled', array_filter( $options, static function ( $option ) { return 0 === strpos( $option['code'], 'alloggio-' ); } ) ? '1' : '0' );
	}

	public static function publish_revision( $post_id, $post ) {
		if ( ! empty( self::$rejected_saves[(int) $post_id] ) ) return;
		if ( 'publish' !== $post->post_status || wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) || ! MI_Access::can_access_event( $post_id ) ) {
			return;
		}
		MI_Registration_Service::ensure_published_revision( $post_id, true );
	}

	public static function event_columns( $columns ) {
		$columns['mi_activity'] = 'Gruppo';
		$columns['mi_window'] = 'Finestra iscrizioni';
		$columns['mi_capacity'] = 'Capienza';
		return $columns;
	}

	public static function render_event_column( $column, $post_id ) {
		if ( 'mi_activity' === $column ) {
			$activity_id = absint( get_post_meta( $post_id, '_mi_activity_id', true ) );
			$activity = $activity_id ? get_post( $activity_id ) : null;
			echo $activity ? esc_html( $activity->post_title ) : '—';
			if ( get_post_meta( $post_id, '_mi_needs_republish', true ) ) {
				echo '<br><strong style="color:#b32d2e">Ripubblicazione richiesta</strong>';
			}
		} elseif ( 'mi_window' === $column ) {
			echo esc_html( get_post_meta( $post_id, '_mi_registration_opens_at', true ) . ' → ' . get_post_meta( $post_id, '_mi_registration_closes_at', true ) );
		} elseif ( 'mi_capacity' === $column ) {
			$published_event = MI_Registration_Service::public_event( $post_id );
			if ( is_wp_error( $published_event ) && 'mi_availability_unavailable' === $published_event->get_error_code() ) { echo esc_html( $published_event->get_error_message() ); return; }
			$draft_capacity = absint( get_post_meta( $post_id, '_mi_capacity', true ) );
			$capacity_event = is_wp_error( $published_event ) ? array( 'id' => $post_id, 'capacity' => $draft_capacity ) : $published_event;
			$availability = $capacity_event['availability'] ?? MI_Registration_Service::availability( $capacity_event );
			if ( is_wp_error( $availability ) ) { echo esc_html( $availability->get_error_message() ); return; }
			echo esc_html( $availability['confirmed'] . '/' . $availability['capacity'] . ' posti occupati' );
			if ( ! is_wp_error( $published_event ) && $draft_capacity !== (int) $availability['capacity'] ) echo '<br><small style="color:#b32d2e">Bozza: ' . esc_html( $draft_capacity ) . ' · ripubblicare</small>';
			if ( $availability['waitlisted'] ) {
				echo '<br><small>' . esc_html( $availability['waitlisted'] . ' in attesa' ) . '</small>';
			}
		}
	}

	public static function admin_assets( $hook ) {
		$screen = get_current_screen();
		if ( ! $screen || ! in_array( $screen->post_type, array( self::EVENT_TYPE, self::GROUP_TYPE ), true ) ) {
			return;
		}
		if ( self::GROUP_TYPE === $screen->post_type ) wp_enqueue_media();
		wp_enqueue_style( 'mi-admin', MI_PLUGIN_URL . 'assets/admin.css', array(), MI_VERSION );
		wp_enqueue_script( 'mi-admin', MI_PLUGIN_URL . 'assets/admin.js', array(), MI_VERSION, true );
	}
}

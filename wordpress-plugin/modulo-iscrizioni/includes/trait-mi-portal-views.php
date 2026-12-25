<?php

defined( 'ABSPATH' ) || exit;

/** Methods retain the scope of the hosting class. */
trait MI_Portal_Views {
	private static function communications_view() {
		$token = sanitize_key( $_GET['mi_comm_preview'] ?? '' );
		$draft = $token ? get_transient( 'mi_comm_' . get_current_user_id() . '_' . $token ) : false;
		if ( is_array( $draft ) && MI_Access::can_access_event( $draft['event_id'] ) ) {
			if ( ! empty( $draft['test_job'] ) ) MI_Email_Jobs::render_progress( $draft['test_job'] );
			$test_recipient = $draft['test_recipient'] ?? MI_Spedizione_Email::destinatario_evento( $draft['event_id'] );
			$display_mode = 'publish' === get_post_status( $draft['event_id'] ) ? $draft['mode'] : 'ANTEPRIMA';
			$preview = null;
			$driver_cards = null;
			if ( 'TRAVEL_DRIVER_SUMMARY' === $draft['template_type'] ) {
				try {
					$driver_cards = self::driver_summary_preview( $draft );
				} catch ( Throwable $error ) {
					$driver_cards = false;
				}
			} else {
				$event = MI_Registration_Service::public_event( $draft['event_id'], true );
				if ( is_array( $event ) ) {
					$values = MI_Modello_Email::esempio_operativo( $event, $draft['template_type'] );
					$preview = MI_Modello_Email::corpo_operativo( array(), $draft['event_id'], $values, $draft['template_type'], $draft['message'], '', array(), false, true );
				}
			}
			require dirname( __DIR__ ) . '/templates/portal-communication-preview.php';
			return;
		}
		MI_Email_Jobs::render_progress( sanitize_key( $_GET['mi_comm_job'] ?? get_option( 'mi_email_last_job_' . get_current_user_id(), '' ) ) );
		MI_Email_Jobs::render_scheduled();
		$edit_token = sanitize_key( $_GET['mi_comm_edit'] ?? '' );
		$edit = $edit_token ? get_transient( 'mi_comm_' . get_current_user_id() . '_' . $edit_token ) : false;
		if ( ! is_array( $edit ) || ! MI_Access::can_access_event( $edit['event_id'] ) ) $edit = array();
		$selected_event = absint( $edit['event_id'] ?? ( $_GET['mi_portal_event'] ?? 0 ) );
		$show_past = $selected_event && MI_Access::can_access_event( $selected_event ) && self::event_in_history( $selected_event );
		$events = self::accessible_events( $show_past );
		$custom_types = self::custom_communication_types();
		$test_mode = 'PROVA' === MI_Spedizione_Email::modalita();
		$test_ready = $test_mode && 'TEST_PENDING' === MI_Spedizione_Email::stato_nuova_email( array( 'attivo' => true ) );
		require dirname( __DIR__ ) . '/templates/portal-communications.php';
	}

	private static function groups_tab() {
		if ( ! self::can_manage_groups() ) echo '<h2>Gruppi</h2>';
		if ( class_exists( 'MI_Portal_PWA' ) ) MI_Portal_PWA::render_install_help();
		if ( self::can_manage_groups() ) self::groups_view();
	}

	private static function groups_view() {
		if ( ! self::can_manage_groups() ) { wp_die( 'Solo un amministratore o un Gestore iscrizioni può gestire i gruppi.', 403 ); }
		$groups = get_posts( array( 'post_type' => MI_Event_Post_Type::GROUP_TYPE, 'post_status' => array( 'publish', 'draft' ), 'numberposts' => -1, 'orderby' => 'title', 'order' => 'ASC' ) );
		$event_counts = array();
		$group_ids = array_map( 'absint', wp_list_pluck( $groups, 'ID' ) );
		if ( $group_ids ) {
			$rows = MI_Portal_Repository::current()->group_event_counts( $group_ids );
			foreach ( $rows as $row ) $event_counts[ (int) $row['group_id'] ] = (int) $row['event_count'];
		}
		require __DIR__ . '/../templates/portal-groups.php';
	}

	private static function operators_view() {
		if ( ! self::can_manage_module_users() ) wp_die( 'Solo un amministratore o un Gestore iscrizioni può gestire gli operatori.', 403 );
		$roles = self::operator_roles();
		$groups = get_posts( array( 'post_type' => MI_Event_Post_Type::ACTIVITY_TYPE, 'post_status' => array( 'publish', 'draft' ), 'numberposts' => -1, 'orderby' => 'title', 'order' => 'ASC' ) );
		$all_events = get_posts( array( 'post_type' => MI_Event_Post_Type::EVENT_TYPE, 'post_status' => array( 'publish', 'draft', 'private' ), 'numberposts' => -1, 'orderby' => 'title', 'order' => 'ASC' ) );
		$events = array_values( array_filter( $all_events, static function ( $event ) {
			if ( get_post_meta( $event->ID, '_mi_event_cancelled_at', true ) || get_post_meta( $event->ID, '_mi_event_archived_at', true ) ) return false;
			return ! self::event_dates_past( $event->ID );
		} ) );
		$group_names = wp_list_pluck( $groups, 'post_title', 'ID' );
		$event_names = wp_list_pluck( $all_events, 'post_title', 'ID' );
		$operators = get_users( array( 'role__in' => array_keys( $roles ), 'orderby' => 'display_name', 'order' => 'ASC' ) );
		require __DIR__ . '/../templates/portal-operators.php';
	}

	private static function operator_scope_fields( $groups, $events, $event_names, $role = 'mi_registration_manager', $selected_groups = array(), $selected_events = array() ) {
		$current_event_ids = array_map( 'absint', wp_list_pluck( $events, 'ID' ) );
		$historical_event_ids = array_values( array_diff( $selected_events, $current_event_ids ) );
		?>
		<fieldset data-mi-operator-groups <?php echo 'mi_group_manager' === $role ? '' : 'hidden'; ?>><legend>Gruppi assegnati</legend><p class="mi-portal-muted">Può creare e gestire eventi soltanto in questi gruppi.</p><div class="mi-operator-groups"><?php foreach ( $groups as $group ) : ?><label class="mi-check"><input type="checkbox" name="operator_groups[]" value="<?php echo esc_attr( $group->ID ); ?>" <?php checked( in_array( $group->ID, $selected_groups, true ) ); ?>> <?php echo esc_html( $group->post_title ); ?></label><?php endforeach; ?></div></fieldset>
		<fieldset data-mi-operator-events <?php echo 'mi_assigned_event_manager' === $role ? '' : 'hidden'; ?>><legend>Eventi in corso assegnati</legend><p class="mi-portal-muted">Può gestire completamente gli eventi selezionati, ma non crearne di nuovi.</p><div class="mi-operator-groups"><?php foreach ( $events as $event ) : ?><label class="mi-check"><input type="checkbox" name="operator_events[]" value="<?php echo esc_attr( $event->ID ); ?>" <?php checked( in_array( $event->ID, $selected_events, true ) ); ?>> <?php echo esc_html( $event->post_title ); ?></label><?php endforeach; ?></div><?php if ( $historical_event_ids ) : ?><p class="mi-portal-muted">Restano consultabili nello storico: <?php echo esc_html( implode( ', ', array_values( array_filter( array_map( static function ( $event_id ) use ( $event_names ) { return $event_names[ $event_id ] ?? ''; }, $historical_event_ids ) ) ) ) ); ?>.</p><?php foreach ( $historical_event_ids as $event_id ) : ?><input type="hidden" name="operator_events[]" value="<?php echo esc_attr( $event_id ); ?>"><?php endforeach; ?><?php endif; ?></fieldset>
		<?php
	}

	private static function manage_view() {

		$scope = MI_Access::event_ids();
		if ( 'ALL' !== $scope && ! $scope ) { echo '<section class="mi-portal-empty"><div class="mi-portal-bubble">Na⁺</div><h2>C’è qualcuno qui…?</h2><p>Al momento non ti è stato assegnato nessun evento. Chiedi all’amministratore o al Gestore iscrizioni di associarti a un gruppo o a un evento.</p></section>'; return; }
		$query = array( 'post_type' => MI_Event_Post_Type::EVENT_TYPE, 'post_status' => array( 'publish', 'draft', 'private' ), 'numberposts' => -1, 'orderby' => 'date', 'order' => 'DESC', 'update_post_term_cache' => false );
		if ( 'ALL' !== $scope ) $query['post__in'] = $scope;
		$all_events = get_posts( $query );
		if ( ! $all_events ) { echo '<section class="mi-portal-empty"><div class="mi-portal-bubble">Na⁺</div><h2>C’è qualcuno qui…?</h2><p>Non ci sono eventi visibili.</p></section>'; return; }
		$revision_ids = array();
		foreach ( $all_events as $event ) if ( 'publish' === $event->post_status ) { $revision_id = absint( get_post_meta( $event->ID, '_mi_published_revision_id', true ) ); if ( $revision_id ) $revision_ids[] = $revision_id; }
		$published_summaries = self::published_card_summaries( $revision_ids );
		$show_past = ! empty( $_GET['mi_portal_history'] ) && '1' === sanitize_text_field( wp_unslash( $_GET['mi_portal_history'] ) );
		$current_events = array();
		$past_events = array();
		$start_timestamps = array();
		$cancelled_events = array();
		$archived_events = array();
		foreach ( $all_events as $event ) {
			$published = (array) ( $published_summaries[ $event->ID ] ?? array() );
			$starts_at = (string) ( $published['event_starts_at'] ?? get_post_meta( $event->ID, '_mi_event_starts_at', true ) );
			$start_timestamps[ $event->ID ] = self::date_timestamp( $starts_at );
			$cancelled_events[ $event->ID ] = (bool) get_post_meta( $event->ID, '_mi_event_cancelled_at', true );
			$archived_events[ $event->ID ] = (bool) get_post_meta( $event->ID, '_mi_event_archived_at', true );
			if ( $archived_events[ $event->ID ] ) $past_events[] = $event;
			elseif ( $cancelled_events[ $event->ID ] ) $current_events[] = $event;
			elseif ( self::event_dates_past( $event->ID, $published ) ) $past_events[] = $event;
			else $current_events[] = $event;
		}
		$events = $show_past ? $past_events : $current_events;
		usort( $events, static function ( $a, $b ) use ( $start_timestamps, $cancelled_events, $show_past ) {
			if ( ! $show_past && $cancelled_events[ $a->ID ] !== $cancelled_events[ $b->ID ] ) return $cancelled_events[ $a->ID ] ? 1 : -1;
			$a_time = (int) ( $start_timestamps[ $a->ID ] ?? 0 );
			$b_time = (int) ( $start_timestamps[ $b->ID ] ?? 0 );
			if ( ! $a_time ) $a_time = $show_past ? 0 : PHP_INT_MAX;
			if ( ! $b_time ) $b_time = $show_past ? 0 : PHP_INT_MAX;
			return $show_past ? $b_time <=> $a_time : $a_time <=> $b_time;
		} );
		$per_page = 20;
		$total_events = count( $events );
		$total_pages = max( 1, (int) ceil( $total_events / $per_page ) );
		$page = max( 1, absint( $_GET['mi_portal_page'] ?? 1 ) );
		$selected_event_id = absint( $_GET['mi_portal_event'] ?? 0 );
		if ( $selected_event_id ) {
			foreach ( $events as $index => $event ) {
				if ( (int) $event->ID !== $selected_event_id ) continue;
				// I link ai dettagli restano raggiungibili anche se il loro evento
				// si trova in una pagina diversa da quella aperta in precedenza.
				$page = (int) floor( $index / $per_page ) + 1;
				break;
			}
		}
		$page = min( $page, $total_pages );
		$events = array_slice( $events, ( $page - 1 ) * $per_page, $per_page );
		$ids = array_map( 'absint', wp_list_pluck( $events, 'ID' ) );
		$counts = array();
		$registration_counts = array();
		$active_registration_counts = array();
		if ( $ids ) {
			$repo = MI_Portal_Repository::current();
			foreach ( $repo->event_counters( $ids ) as $counter ) $counts[ (int) $counter['event_id'] ] = (int) $counter['confirmed_count'];
			foreach ( $repo->registration_totals( $ids ) as $counter ) {
				$registration_counts[ (int) $counter['event_id'] ] = (int) $counter['total_count'];
				$active_registration_counts[ (int) $counter['event_id'] ] = (int) $counter['active_count'];
			}
		}
		$base_url = self::base_url();
		// Eventi apre sempre le tessere chiuse; una selezione esplicita resta rispettata.
		$selected = isset( $_GET['mi_portal_event'] ) ? absint( $_GET['mi_portal_event'] ) : 0;
		if ( ! in_array( $selected, $ids, true ) ) $selected = 0;
		require dirname( __DIR__ ) . '/templates/portal-events.php';
	}

	private static function event_management_card( $event_id, $active_count = null, $registration_count = null ) {
		if ( ! get_post( $event_id ) || ! MI_Access::can_access_event( $event_id ) ) return;
		$list_args = array( 'mi_portal_view' => 'manage' );
		if ( ! empty( $_GET['mi_portal_history'] ) ) $list_args['mi_portal_history'] = '1';
		$list_url = add_query_arg( $list_args, self::base_url() ) . '#mi-elenco-eventi';
		MI_Portal_Event_Card::render( $event_id, $active_count, $registration_count, $list_url, self::base_url(), self::stored_first_payment_deadline( $event_id ) );
	}

	private static function booking_detail( $registration_id ) { echo '<div id="mi-portal-booking-detail">'; MI_Portal_Management::render( $registration_id ); echo '</div>'; }

	private static function create_view( $existing_event_id = 0 ) {
		$event = $existing_event_id ? get_post( $existing_event_id ) : null;
		if ( $event && ( MI_Event_Post_Type::EVENT_TYPE !== $event->post_type || ! in_array( $event->post_status, array( 'draft', 'publish', 'private' ), true ) || get_post_meta( $existing_event_id, '_mi_event_cancelled_at', true ) || ! MI_Access::can_access_event( $existing_event_id ) ) ) $event = null;
		$is_editing = (bool) $event;
		$is_draft = $is_editing && 'draft' === $event->post_status;
		$copy_from = $is_editing ? 0 : absint( $_GET['mi_copy_from'] ?? 0 );
		$model = $copy_from ? get_post( $copy_from ) : null;
		if ( $copy_from && ( ! $model || MI_Event_Post_Type::EVENT_TYPE !== $model->post_type || ! in_array( $model->post_status, array( 'draft', 'publish', 'private' ), true ) || ! MI_Access::can_access_event( $copy_from ) ) ) $copy_from = 0;
		$configuration_id = $is_editing ? $existing_event_id : $copy_from;
		$value = static function ( $key, $default = '' ) use ( $configuration_id, $is_editing ) {
			if ( ! $configuration_id || ( ! $is_editing && in_array( $key, array( '_mi_registration_opens_at', '_mi_registration_closes_at', '_mi_event_starts_at', '_mi_event_ends_at', '_mi_payment_deadline_at', '_mi_full_payment_deadline_at', '_mi_deposit_deadline_at', '_mi_balance_deadline_at' ), true ) ) ) return $default;
			return metadata_exists( 'post', $configuration_id, $key ) ? get_post_meta( $configuration_id, $key, true ) : $default;
		};
		$activity_id = absint( $value( '_mi_activity_id' ) );
		$participant_fields = (array) $value( '_mi_participant_fields', array() );
		$participant_required = (array) $value( '_mi_participant_required_fields', array() );
		$custom_questions = array_values( (array) $value( '_mi_custom_participant_fields', array() ) );
		$options = array();
		foreach ( (array) $value( '_mi_options', array() ) as $option ) if ( ! empty( $option['code'] ) ) $options[ sanitize_key( $option['code'] ) ] = (array) $option;
		$bus_routes = array();
		foreach ( $options as $option_code => $option ) {
			if ( 'pullman' !== $option_code && 0 !== strpos( $option_code, 'pullman-' ) ) continue;
			$bus_routes[] = array(
				'id'    => $option_code,
				'direction' => $option['direction'] ?? '',
				'label' => preg_replace( '/^Pullman\\s*[—-]\\s*/u', '', (string) ( $option['name'] ?? '' ) ),
				'price' => number_format( absint( $option['price_cents'] ?? 0 ) / 100, 2, ',', '' ),
			);
		}
		$has_accommodations_meta = $configuration_id && metadata_exists( 'post', $configuration_id, '_mi_accommodations' );
		$has_overnight_meta = $configuration_id && metadata_exists( 'post', $configuration_id, '_mi_overnight_enabled' );
		$accommodations_selected = (array) $value( '_mi_accommodations', array() );
		$accommodation_management = strtoupper( (string) $value( '_mi_accommodation_management', $is_editing ? 'PREBOOKED' : 'ON_DEMAND' ) );
		if ( ! in_array( $accommodation_management, array( 'PREBOOKED', 'ON_DEMAND' ), true ) ) $accommodation_management = 'ON_DEMAND';
		$accommodation_inventory_mode = strtoupper( (string) $value( '_mi_accommodation_inventory_mode', '' ) );
		$accommodation_quantities = ! $accommodation_inventory_mode ? array() : MI_Room_Availability::sanitize_quantities( (array) $value( '_mi_accommodation_quantities', array() ) );
		$accommodation_required = $is_editing && $accommodation_inventory_mode ? MI_Room_Availability::required_by_group( MI_Room_Availability::snapshot( $existing_event_id ) ) : array();
		$payment_methods_selected = (array) $value( '_mi_payment_methods', array() );
		$pricing_mode_saved = strtoupper( (string) $value( '_mi_pricing_mode', 'ZERO' ) );
		$pricing_mode_selected = 'ZERO' === $pricing_mode_saved ? 'ZERO' : ( 'FIXED' === $pricing_mode_saved ? 'FIXED' : 'CALCULATED' );
		$overnight_enabled = '1' === (string) $value( '_mi_overnight_enabled', '' );
		$option_accommodations = array();
		foreach ( array( 'alloggio-singola' => 'SINGOLA', 'alloggio-doppia-separati' => 'DOPPIA_SEPARATI', 'alloggio-doppia-matrimoniale' => 'DOPPIA_MATRIMONIALE', 'alloggio-tripla' => 'TRIPLA', 'alloggio-multipla' => 'MULTIPLA' ) as $option_code => $accommodation_code ) {
			if ( isset( $options[ $option_code ] ) ) $option_accommodations[] = $accommodation_code;
		}
		if ( ! $has_accommodations_meta && $option_accommodations && ( ! $has_overnight_meta || $overnight_enabled ) ) $accommodations_selected = $option_accommodations;
		if ( ! $has_overnight_meta && $option_accommodations && 'CALCULATED' === $pricing_mode_selected ) $overnight_enabled = true;
		$pricing_help = array(
			'ZERO' => 'Il modulo raccoglie i dati senza calcolare importi. Scegli questa modalità se l’evento è gratuito o se quote e pagamenti si gestiscono fuori dal modulo, per esempio con un’agenzia.',
			'FIXED' => 'La stessa quota si applica a ogni iscritto. Inserisci l’importo per persona; caparra e modalità di pagamento si configurano separatamente.',
			'CALCULATED' => 'Il totale dipende dai servizi scelti. Se prevista, la quota di partecipazione si aggiunge per ogni iscritto; caparra e modalità di pagamento si configurano separatamente.',
		)[ $pricing_mode_selected ] ?? 'Scegli come calcolare gli importi dell’iscrizione.';
		$economic_mode_selected = strtoupper( (string) $value( '_mi_economic_mode', 'FULL_PAYMENT' ) );
		$deposit_mode_selected = 'FIXED' === strtoupper( (string) $value( '_mi_deposit_mode', $configuration_id ? 'PERCENTAGE' : 'FIXED' ) ) ? 'FIXED' : 'PERCENTAGE';
		$saved_ticket_types = array_values( array_filter( (array) $value( '_mi_ticket_types', array() ), 'is_array' ) );
		$participation_price_cents = 'CALCULATED' === $pricing_mode_saved ? max( 0, absint( $saved_ticket_types[0]['price_cents'] ?? 0 ) ) : 0;
		$participation_price_value = $participation_price_cents > 0 ? number_format( $participation_price_cents / 100, 2, ',', '' ) : '';
		$fixed_price_cents = max( 0, absint( $value( '_mi_fixed_price_cents', 0 ) ) );
		$fixed_price_value = $fixed_price_cents > 0 ? number_format( $fixed_price_cents / 100, 2, ',', '' ) : '';
		$max_per_order = $configuration_id ? min( 20, max( 1, absint( $saved_ticket_types[0]['max_per_order'] ?? 1 ) ) ) : 1;
		$multiple_per_order = $max_per_order > 1;
		$booking_limit_supported = count( $saved_ticket_types ) <= 1 && ( empty( $saved_ticket_types ) || 'standard' === sanitize_key( $saved_ticket_types[0]['code'] ?? '' ) );
		$model_query = array( 'post_type' => MI_Event_Post_Type::EVENT_TYPE, 'post_status' => array( 'publish', 'draft' ), 'numberposts' => 100, 'orderby' => 'date', 'order' => 'DESC', 'update_post_meta_cache' => true, 'update_post_term_cache' => false, 'no_found_rows' => true );
		$model_scope = MI_Access::activity_ids();
		if ( 'ALL' !== $model_scope ) {
			if ( empty( $model_scope ) ) $model_query['post__in'] = array( 0 );
			else $model_query['meta_query'] = array( array( 'key' => '_mi_activity_id', 'value' => array_map( 'absint', $model_scope ), 'compare' => 'IN', 'type' => 'NUMERIC' ) );
		}
		$models = get_posts( $model_query );
		$models = array_values( array_filter( $models, static function ( $model ) { return MI_Access::can_access_event( $model->ID ); } ) );
		$model_dates = array();
		$current_models = array();
		$past_models = array();
		foreach ( $models as $model ) {
			$starts_at = (string) get_post_meta( $model->ID, '_mi_event_starts_at', true );
			$closes_at = (string) get_post_meta( $model->ID, '_mi_registration_closes_at', true );
			$model_dates[ $model->ID ] = strtotime( $starts_at ?: $closes_at ) ?: 0;
			if ( get_post_meta( $model->ID, '_mi_event_archived_at', true ) || self::event_dates_past( $model->ID ) ) $past_models[] = $model;
			else $current_models[] = $model;
		}
		usort( $current_models, static function ( $a, $b ) use ( $model_dates ) {
			$a_time = $model_dates[ $a->ID ] ?: PHP_INT_MAX;
			$b_time = $model_dates[ $b->ID ] ?: PHP_INT_MAX;
			return $a_time <=> $b_time;
		} );
		usort( $past_models, static function ( $a, $b ) use ( $model_dates ) { return $model_dates[ $b->ID ] <=> $model_dates[ $a->ID ]; } );
		$models = array_merge( $current_models, array_slice( $past_models, 0, 10 ) );
		$current_model_ids = array_flip( array_map( static function ( $model ) { return (int) $model->ID; }, $current_models ) );
		$model_booking_limits = array();
		foreach ( $models as $model ) {
			$model_tickets = array_values( array_filter( (array) get_post_meta( $model->ID, '_mi_ticket_types', true ), 'is_array' ) );
			$model_booking_limits[ $model->ID ] = min( 20, max( 1, absint( $model_tickets[0]['max_per_order'] ?? 1 ) ) );
		}
		$activities = get_posts( array( 'post_type' => MI_Event_Post_Type::ACTIVITY_TYPE, 'post_status' => array( 'publish', 'draft' ), 'numberposts' => -1, 'orderby' => 'title', 'order' => 'ASC' ) );
		$activity_scope = MI_Access::activity_ids();
		if ( 'ALL' !== $activity_scope ) $activities = array_values( array_filter( $activities, static function ( $activity ) use ( $activity_scope, $activity_id ) { return (int) $activity->ID === $activity_id || in_array( (int) $activity->ID, $activity_scope, true ); } ) );
		$catalog = MI_Field_Schema::catalog();
		$common_fields = array_intersect_key( $catalog, array_flip( array( 'email', 'phone', 'birth_date' ) ) );
		$additional_fields = array_diff_key( $catalog, $common_fields );
		$today_start = current_time( 'Y-m-d\TH:i' );
		$email_settings = MI_Modello_Email::impostazioni( $configuration_id );
		$draft_registration_count = 0;
		$draft_initial_step = 0;
		if ( $is_editing ) {

			$draft_registration_count = (int) MI_Portal_Repository::current()->registration_count( $existing_event_id );
			if ( $is_draft ) $draft_initial_step = self::draft_initial_step( $existing_event_id );
		}
		$wizard_back_url = '';
		if ( $is_editing ) {
			$wizard_back_args = array( 'mi_portal_view' => 'manage', 'mi_portal_event' => $existing_event_id );
			if ( ! empty( $_GET['mi_portal_history'] ) ) $wizard_back_args['mi_portal_history'] = '1';
			$wizard_back_url = add_query_arg( $wizard_back_args, self::base_url() ) . '#mi-event-inline-panel-' . $existing_event_id;
		}
		$balance_phone_visible = in_array( $pricing_mode_selected, array( 'FIXED', 'CALCULATED' ), true );
		$legacy_payment_deadline = (string) $value( '_mi_payment_deadline_at' );
		$payment_deadline_fields = self::payment_deadline_fields_markup(
			(string) ( $value( '_mi_full_payment_deadline_at' ) ?: ( 'FULL_PAYMENT' === $economic_mode_selected ? $legacy_payment_deadline : '' ) ),
			(string) ( $value( '_mi_deposit_deadline_at' ) ?: ( 'DEPOSIT_BALANCE' === $economic_mode_selected ? $legacy_payment_deadline : '' ) ),
			(string) $value( '_mi_balance_deadline_at' ),
			(string) $value( '_mi_cash_payment_place' ),
			$is_editing ? (string) $value( '_mi_balance_definition' ) : '',
			(string) $value( '_mi_cash_payment_hours' )
		);
		$wizard_notice = self::wizard_notice();
		$custom_question_total = count( $custom_questions );
		require __DIR__ . '/../templates/portal-wizard.php';
	}

	private static function payment_deadline_fields_markup( $full_deadline, $deposit_deadline, $balance_deadline, $cash_payment_place = '', $balance_definition = '', $cash_payment_hours = '' ) {
		ob_start(); ?>
		<label data-mi-full-payment-deadline hidden>Entro quando versare l’intera quota<div class="mi-wizard-date-control"><input class="mi-wizard-date-display" type="text" name="full_payment_deadline_at_display" value="<?php echo esc_attr( self::portal_date_text_input_value( $full_deadline ) ); ?>" maxlength="16" inputmode="numeric" autocomplete="off" data-mi-date-display data-mi-payment-deadline-display disabled><button type="button" class="mi-wizard-date-picker-button" data-mi-date-picker-button aria-label="Scegli data e ora per il pagamento dell’intera quota">▦</button><input type="datetime-local" class="mi-wizard-date-native" name="full_payment_deadline_at" value="<?php echo esc_attr( self::portal_date_input_value( $full_deadline ) ); ?>" data-mi-date-picker tabindex="-1" aria-hidden="true" disabled></div><small>Per le nuove iscrizioni vale la prima scadenza tra questa data e la chiusura delle iscrizioni. La data sarà riportata nell’email di conferma.</small></label>
		<label data-mi-deposit-payment-deadline hidden>Entro quando versare la caparra<div class="mi-wizard-date-control"><input class="mi-wizard-date-display" type="text" name="deposit_payment_deadline_at_display" value="<?php echo esc_attr( self::portal_date_text_input_value( $deposit_deadline ) ); ?>" maxlength="16" inputmode="numeric" autocomplete="off" data-mi-date-display data-mi-payment-deadline-display disabled><button type="button" class="mi-wizard-date-picker-button" data-mi-date-picker-button aria-label="Scegli data e ora per il pagamento della caparra">▦</button><input type="datetime-local" class="mi-wizard-date-native" name="deposit_payment_deadline_at" value="<?php echo esc_attr( self::portal_date_input_value( $deposit_deadline ) ); ?>" data-mi-date-picker tabindex="-1" aria-hidden="true" disabled></div><small>Per le nuove iscrizioni vale la prima scadenza tra questa data e la chiusura delle iscrizioni. La data sarà riportata nell’email di conferma.</small></label>
		<div data-mi-balance-payment-deadline hidden><label>Entro quando versare il saldo<div class="mi-wizard-date-control"><input class="mi-wizard-date-display" type="text" name="balance_payment_deadline_at_display" value="<?php echo esc_attr( self::portal_date_text_input_value( $balance_deadline ) ); ?>" maxlength="16" inputmode="numeric" autocomplete="off" data-mi-date-display data-mi-payment-deadline-display disabled><button type="button" class="mi-wizard-date-picker-button" data-mi-date-picker-button aria-label="Scegli data e ora per il pagamento del saldo">▦</button><input type="datetime-local" class="mi-wizard-date-native" name="balance_payment_deadline_at" value="<?php echo esc_attr( self::portal_date_input_value( $balance_deadline ) ); ?>" data-mi-date-picker tabindex="-1" aria-hidden="true" disabled></div><small>Deve essere successiva alla scadenza della caparra.</small></label><?php MI_Event_Post_Type::balance_definition_field( $balance_definition, 'balance_definition' ); ?></div>
		<label>Luogo per la consegna del contante<input name="cash_payment_place" maxlength="180" value="<?php echo esc_attr( $cash_payment_place ); ?>" placeholder="<?php echo esc_attr( MI_Organization::cash_place() ); ?>"><small>Facoltativo: se vuoto, viene usato il luogo configurato nel gruppo.</small></label><label class="mi-group-contact-field">Orari per i contanti<input name="cash_payment_hours" maxlength="180" value="<?php echo esc_attr( $cash_payment_hours ); ?>" placeholder="Facoltativi se già indicati nel luogo"></label>
		<?php return ob_get_clean();
	}

	private static function event_email_appearance_fields( $event_id, $group_id ) {
		$style = $event_id ? (array) get_post_meta( $event_id, '_mi_email_style', true ) : array();
		$resolved = $event_id ? MI_Modello_Email::stile_risolto( $event_id ) : MI_Modello_Email::stile_default();
		$identity = ! empty( array_intersect_key( $style, array_flip( array( 'identity_name', 'identity_detail', 'signature' ) ) ) );
		$colors = ! empty( array_intersect_key( $style, array_flip( array( 'primary_color', 'secondary_color' ) ) ) );
		$source = $group_id ? 'Gruppo: ' . get_the_title( $group_id ) : 'Default parrocchia';
		ob_start(); ?>
		<details class="mi-email-appearance"><summary>Aspetto email</summary><input type="hidden" name="event_email_style_present" value="1"><label><span data-mi-email-logo-label>Logo nelle email (<?php echo esc_html( $group_id ? 'Gruppo ' . get_the_title( $group_id ) : 'Parrocchia' ); ?>)</span><select name="event_email_logo_mode"><option value="SHOW" <?php selected( ! empty( $resolved['logo_enabled'] ), true ); ?>>Sì</option><option value="HIDE" <?php selected( empty( $resolved['logo_enabled'] ), true ); ?>>No</option></select></label><label class="mi-check"><input type="checkbox" name="event_email_identity_enabled" value="1" <?php checked( $identity ); ?>> Personalizza identità e firma</label><div class="mi-wizard-grid"><label>Nome visualizzato<input name="event_email_identity_name" maxlength="120" value="<?php echo esc_attr( $style['identity_name'] ?? '' ); ?>"></label><label>Dettaglio<input name="event_email_identity_detail" maxlength="180" value="<?php echo esc_attr( $style['identity_detail'] ?? '' ); ?>"></label><label>Firma<input name="event_email_signature" maxlength="240" value="<?php echo esc_attr( $style['signature'] ?? '' ); ?>"></label></div><label class="mi-check"><input type="checkbox" name="event_email_colors_enabled" value="1" <?php checked( $colors ); ?>> Personalizza colori</label><div class="mi-wizard-grid"><label>Colore principale<input type="color" name="event_email_primary_color" value="<?php echo esc_attr( $style['primary_color'] ?? $resolved['primary_color'] ); ?>"></label><label>Colore CTA<input type="color" name="event_email_secondary_color" value="<?php echo esc_attr( $style['secondary_color'] ?? $resolved['secondary_color'] ); ?>"></label></div><label class="mi-check"><input type="checkbox" name="event_email_banner_enabled" value="1" <?php checked( ! empty( $style['banner_url'] ) ); ?>> Sostituisci soltanto il banner</label><label>URL HTTPS del banner<input type="url" name="event_email_banner_url" value="<?php echo esc_attr( $style['banner_url'] ?? '' ); ?>" placeholder="https://…"></label></details>
		<?php return ob_get_clean();
	}

	private static function render_field_choices( $fields, $enabled = array(), $required = array() ) {
		foreach ( $fields as $key => $field ) {
			echo '<div class="mi-field-choice"><label class="mi-check"><input type="checkbox" name="participant_fields[]" value="' . esc_attr( $key ) . '" data-mi-field="' . esc_attr( $key ) . '" ' . checked( in_array( $key, $enabled, true ), true, false ) . '> ' . esc_html( $field['label'] ) . '</label><label class="mi-check mi-field-required"><input type="checkbox" name="participant_required[]" value="' . esc_attr( $key ) . '" data-mi-required="' . esc_attr( $key ) . '" ' . checked( in_array( $key, $required, true ), true, false ) . '> Obbligatorio</label><small>' . esc_html( $field['help'] ?? '' ) . '</small></div>';
		}
	}

	private static function event_outputs_panel( $event_id ) {
		if ( ! $event_id || ! MI_Access::can_access_event( $event_id ) ) return;
		$event = get_post( $event_id );
		$event_title = $event ? trim( (string) $event->post_title ) : '';
		if ( ! $event_title ) $event_title = 'Evento';
		$group_id = absint( get_post_meta( $event_id, '_mi_activity_id', true ) );
		$group_title = $group_id ? trim( (string) get_the_title( $group_id ) ) : '';
		if ( ! $group_title ) $group_title = MI_Organization::value( 'name' );
		$group_logo_id = $group_id ? get_post_thumbnail_id( $group_id ) : 0;
		$group_logo = $group_logo_id ? (string) wp_get_attachment_image_url( $group_logo_id, 'thumbnail' ) : '';
		if ( ! $group_logo && $group_id ) $group_logo = esc_url( (string) get_post_meta( $group_id, '_mi_group_logo_url', true ) );
		$group_initials = implode( '', array_map( static function ( $word ) { return function_exists( 'mb_substr' ) ? mb_substr( $word, 0, 1 ) : substr( $word, 0, 1 ); }, array_slice( preg_split( '/\s+/', $group_title ) ?: array(), 0, 2 ) ) );
		$ticket_types = get_post_meta( $event_id, '_mi_ticket_types', true );
		if ( ! is_array( $ticket_types ) || empty( $ticket_types ) ) {
			$pricing_mode = (string) get_post_meta( $event_id, '_mi_pricing_mode', true );
			$fixed_price = max( 0, absint( get_post_meta( $event_id, '_mi_fixed_price_cents', true ) ) );
			update_post_meta( $event_id, '_mi_ticket_types', array( array( 'code' => 'standard', 'name' => 'ZERO' === $pricing_mode ? 'Iscrizione' : 'Quota di partecipazione', 'price_cents' => 'FIXED' === $pricing_mode ? $fixed_price : 0, 'max_per_order' => 20, 'capacity' => 0 ) ) );
		}
		$shared_sheet_url = esc_url( (string) get_post_meta( $event_id, '_mi_operational_sheet_url', true ) );
		$sheet_url = $shared_sheet_url ? esc_url( MI_Sheet_Open::url( $event_id ) ) : '';
		$sheet_missing = '1' === get_post_meta( $event_id, '_mi_sheet_missing', true );
		$sheet_unavailable = '1' === get_post_meta( $event_id, '_mi_sheet_unavailable', true );
		$registration_url = esc_url( (string) get_post_meta( $event_id, '_mi_registration_url', true ) );
		if ( ! $registration_url ) $registration_url = esc_url( MI_Shortcode::url_iscrizione( $event_id ) );
		// Genera il collegamento pubblico anche quando l'evento contiene un URL operativo.
		$balance_url = esc_url( add_query_arg( array( 'mi_status' => 'balance', 'evento' => $event_id ), home_url( '/' ) ) );
		$has_balance = 'DEPOSIT_BALANCE' === get_post_meta( $event_id, '_mi_economic_mode', true );
		$is_published = 'publish' === get_post_status( $event_id );
		$preview_url = wp_nonce_url( admin_url( 'admin-post.php?action=mi_anteprima_evento&event=' . $event_id ), 'mi_anteprima_evento_' . $event_id );
		echo '<section class="mi-event-outputs' . ( $is_published ? ' is-published' : '' ) . '" id="mi-produzioni-evento" tabindex="-1" data-mi-event-outputs>';
		echo '<header class="mi-event-outputs__header"><div class="mi-event-outputs__brand">' . ( $group_logo ? '<img src="' . esc_url( $group_logo ) . '" alt="">' : '<span aria-hidden="true">' . esc_html( strtoupper( $group_initials ?: 'SE' ) ) . '</span>' ) . '<div><small>Gruppo organizzatore</small><strong>' . esc_html( $group_title ) . '</strong></div></div><div class="mi-event-outputs__event"><span class="mi-portal-eyebrow">Passaggio conclusivo</span><h2>' . esc_html( $event_title ) . '</h2></div></header>';
		if ( ! $is_published ) {
			echo '<h3>Controlla e pubblica</h3>';
			echo '<p>Controlla il modulo. L’evento sarà pubblicato e verrà creato il foglio di calcolo per la registrazione delle iscrizioni.</p><ol><li><strong>Visualizza anteprima</strong><span class="mi-preview-action"><a href="' . esc_url( $preview_url ) . '" target="_blank" rel="noopener noreferrer">Apri l’anteprima del modulo di iscrizione <span aria-hidden="true">↗</span></a></span></li><li><strong>Pubblica evento</strong><span>Crea il foglio Google e attiva il modulo di iscrizione.</span></li></ol>';
		}
		if ( ! $is_published && ( current_user_can( 'mi_publish_events' ) || current_user_can( 'manage_options' ) ) ) {
			echo '<div class="mi-event-outputs__actions"><form method="post"><input type="hidden" name="mi_portal_action" value="publish_event_portal"><input type="hidden" name="event_id" value="' . esc_attr( $event_id ) . '">';
			wp_nonce_field( 'mi_portal_publish_event_' . $event_id, 'mi_portal_nonce' );
			echo '<button class="mi-primary" type="submit">Pubblica evento</button><span class="mi-action-progress" role="status" aria-live="polite" hidden></span></form></div>';
		} elseif ( $is_published ) {
			echo '<div class="mi-event-outputs__success"><span aria-hidden="true">✓</span><div><strong>L’evento è pubblicato</strong><p>Il modulo di iscrizione è pronto. Puoi condividerlo con le persone interessate.</p></div></div>';
			if ( class_exists( 'MI_Event_QR' ) ) MI_Event_QR::render( $event_id );
			echo '<div class="mi-event-outputs__grid"><article class="mi-output-card mi-output-card--public"><span class="mi-output-card__audience">Per i partecipanti</span><h3>Condividi il modulo di iscrizione</h3><label>Link per le iscrizioni<div class="mi-output-copy"><input type="url" readonly value="' . esc_attr( $registration_url ) . '"><button type="button" class="mi-primary" data-mi-copy="' . esc_attr( $registration_url ) . '">Copia link</button></div></label><a class="mi-secondary mi-output-link" href="' . $registration_url . '" target="_blank" rel="noopener noreferrer">Apri il modulo <span aria-hidden="true">↗</span></a></article>';
			echo '<article class="mi-output-card mi-output-card--internal"><span class="mi-output-card__audience">Per gli operatori</span><h3>Gestisci le iscrizioni</h3><p>Consulta e aggiorna i dati nel foglio Google dell’evento.</p><div class="mi-output-document"><span aria-hidden="true">▦</span><div><strong>Foglio iscrizioni</strong><small>' . esc_html( $event_title ) . '</small></div></div>' . ( $sheet_unavailable ? '<p class="mi-portal-notice" role="status">Verifica del foglio temporaneamente non disponibile. Riprova più tardi; il collegamento conservato non è stato sostituito.</p>' : '' ) . ( $sheet_missing && ! $sheet_unavailable ? '<p class="mi-portal-notice mi-portal-error"><strong>Foglio non disponibile.</strong> Usa il comando qui sotto per ricrearlo dai dati conservati.</p>' : ( $sheet_url ? '<a class="mi-secondary mi-output-link" href="' . $sheet_url . '" target="_blank" rel="noopener noreferrer">Apri <span aria-hidden="true">↗</span></a><div class="mi-output-copy-action"><button type="button" class="mi-secondary mi-output-link" data-mi-copy="' . esc_attr( $shared_sheet_url ) . '" data-mi-copy-success-label="Copiato">Copia il collegamento al foglio</button></div>' : '<p class="mi-portal-muted">Collegamento al foglio non ancora disponibile.</p>' ) );
			echo '<form method="post" class="mi-output-sheet-check"><input type="hidden" name="mi_portal_action" value="repair_event_sheet"><input type="hidden" name="event_id" value="' . esc_attr( $event_id ) . '">';
			wp_nonce_field( 'mi_portal_repair_event_sheet_' . $event_id, 'mi_portal_nonce' );
			echo '<button type="submit" class="mi-secondary mi-output-link">Verifica o ricrea il foglio Google</button></form></article></div>';
			if ( $has_balance ) echo '<div class="mi-output-balance"><h3>Controllo stato e saldo</h3>' . ( $balance_url ? '<a class="mi-secondary mi-output-link" href="' . $balance_url . '" target="_blank" rel="noopener noreferrer">Apri la pagina stato e saldo <span aria-hidden="true">↗</span></a><label>Collegamento per il pulsante Saldo<div class="mi-output-copy"><input type="url" readonly value="' . esc_attr( $balance_url ) . '"><button type="button" class="mi-secondary" data-mi-copy="' . esc_attr( $balance_url ) . '">Copia</button></div></label>' : '<p>Collegamento non ancora disponibile.</p>' ) . '</div>';
		}
		echo '</section>';
	}
}

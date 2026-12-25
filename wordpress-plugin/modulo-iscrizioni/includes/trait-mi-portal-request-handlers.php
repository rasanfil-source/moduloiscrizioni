<?php

defined( 'ABSPATH' ) || exit;

/** Methods retain the scope of the hosting class. */
trait MI_Portal_Request_Handlers {
	public static function handle_actions() {
		if ( 'POST' !== strtoupper( $_SERVER['REQUEST_METHOD'] ?? '' ) ) return;
		if ( ! empty( $_GET['mi_cancel_demo'] ) ) return;
		$action = sanitize_key( wp_unslash( $_POST['mi_portal_action'] ?? '' ) );
		if ( 'accedi_portale' === $action ) return self::gestisci_accesso_portale();
		if ( 'revoke_group_contact_consent' === $action ) {
			$token = sanitize_text_field( wp_unslash( $_POST['revocation_token'] ?? '' ) );
			$nonce = sanitize_text_field( wp_unslash( $_POST['mi_portal_nonce'] ?? '' ) );
			$nonce_action = 'mi_group_contact_revocation_' . hash( 'sha256', $token );
			$result_code = 'error';
			if ( is_ssl() && preg_match( '/^[a-f0-9]{64}$/D', $token ) && wp_verify_nonce( $nonce, $nonce_action ) ) {
				try {
					$result = MI_Group_Contacts::revoke_by_token( $token );
					$result_code = 'revoked' === $result['status'] ? ( ! empty( $result['sheet_synced'] ) ? 'revoked' : 'revoked_pending' ) : 'inactive';
				} catch ( Throwable $error ) {
					$result_code = 'error';
				}
			}
			wp_safe_redirect( add_query_arg( array( 'mi_portal' => '1', 'mi_group_unsubscribe_result' => $result_code ), home_url( '/' ) ) );
			exit;
		}
		if ( 'cancel_participant_public' === $action ) {
			$participant_id = absint( $_POST['participant_id'] ?? 0 );
			check_admin_referer( 'mi_cancel_participant_public_' . $participant_id, 'mi_portal_nonce' );
			return self::redirect_cancel_result( MI_Registration_Service::cancel_participant_with_token( $participant_id, sanitize_text_field( wp_unslash( $_POST['cancel_token'] ?? '' ) ) ), true );
		}
		if ( 'waitlist_offer_decision' === $action ) {
			$registration_id = absint( $_POST['registration_id'] ?? 0 );
			check_admin_referer( 'mi_waitlist_offer_' . $registration_id, 'mi_portal_nonce' );
			$result = MI_Registration_Service::respond_waitlist_offer( $registration_id, sanitize_text_field( wp_unslash( $_POST['offer_token'] ?? '' ) ), sanitize_key( wp_unslash( $_POST['decision'] ?? '' ) ), false, absint( $_POST['participant_id'] ?? 0 ) );
			$code = is_wp_error( $result ) ? 'error' : strtolower( (string) $result );
			wp_safe_redirect( add_query_arg( array( 'mi_waitlist_offer' => $registration_id, 'mi_waitlist_result' => $code ), home_url( '/' ) ) );
			exit;
		}
		if ( 'cancel_participant_portal' === $action ) {
			if ( ! is_user_logged_in() || ( ! current_user_can( 'mi_manage_events' ) && ! current_user_can( 'manage_options' ) ) ) wp_die( 'Accesso non consentito.', 403 );
			$participant_id = absint( $_POST['participant_id'] ?? 0 );
			check_admin_referer( 'mi_cancel_participant_portal_' . $participant_id, 'mi_portal_nonce' );
			$repo = MI_Portal_Repository::current(); $event_id = $repo->participant_event( $participant_id );
			if ( ! $event_id || ! MI_Access::can_access_event( $event_id ) ) wp_die( 'Partecipante non accessibile.', 403 );
			return self::redirect_cancel_result( MI_Registration_Service::cancel_participant( $participant_id, wp_get_current_user()->display_name ) );
		}
		if ( in_array( $action, array( 'update_event', 'cancel_event', 'archive_event', 'trash_event', 'duplicate_event' ), true ) ) return self::handle_event_management_action( $action );
		if ( 'prepare_event_outputs' === $action ) return self::handle_event_outputs_action();
		if ( 'repair_event_sheet' === $action ) return self::handle_event_sheet_repair_action();
		if ( 'publish_event_portal' === $action ) return self::handle_event_publication_action();
		if ( 'prepare_communication' === $action ) return self::handle_communication_action();
		if ( 'cancel_scheduled_communication' === $action ) {
			if ( ! self::can_manage_communications() ) wp_die( 'Accesso non consentito.', 403 );
			check_admin_referer( 'mi_portal_cancel_scheduled_communication', 'mi_portal_nonce' );
			$cancelled = MI_Email_Jobs::cancel_scheduled( sanitize_key( $_POST['scheduled_job'] ?? '' ) );
			return self::redirect_portal_result( $cancelled ? 'Invio programmato annullato.' : 'Invio non annullabile in questo momento. Controlla lo stato e riprova.', ! $cancelled, 'communications' );
		}
		if ( in_array( $action, array( 'add_communication_type', 'delete_communication_type' ), true ) ) return self::handle_communication_type_action( $action );
		if ( in_array( $action, array( 'create_operator', 'update_operator' ), true ) ) return self::handle_operator_action( $action );
		if ( in_array( $action, array( 'create_group', 'update_group', 'delete_group', 'revoke_contact' ), true ) ) return self::handle_group_action( $action );
		if ( 'create_event' !== $action ) return;
		self::$event_wizard_request = true;
		$existing_event_id = absint( $_POST['event_id'] ?? $_POST['draft_event_id'] ?? 0 );
		$required_capability = $existing_event_id ? 'mi_manage_events' : 'mi_create_events';
		if ( ! is_user_logged_in() || ( ! current_user_can( $required_capability ) && ! current_user_can( 'manage_options' ) ) ) wp_die( 'Accesso non consentito.', 403 );
		check_admin_referer( 'mi_portal_create_event', 'mi_portal_nonce' );
		$edit_version = 0;
		if ( $existing_event_id ) {
			$edit_lock = class_exists( 'MI_Event_Deletion' ) ? MI_Event_Deletion::enter( $existing_event_id ) : true;
			if ( is_wp_error( $edit_lock ) ) return self::redirect_result( $edit_lock->get_error_message(), true, $existing_event_id, false, false );
			MI_Portal_Event_Save::refresh( $existing_event_id );
			$edit_version = absint( get_post_meta( $existing_event_id, '_mi_portal_edit_version', true ) );
			$submitted_edit_version = isset( $_POST['event_edit_version'] ) && is_scalar( $_POST['event_edit_version'] ) ? absint( $_POST['event_edit_version'] ) : null;
			if ( null === $submitted_edit_version || $submitted_edit_version !== $edit_version ) return self::redirect_result( 'Un altro operatore ha modificato questo evento. Ricarica la scheda, verifica le modifiche e ripeti il salvataggio.', true, $existing_event_id, false, false );
		}
		$extra_services = MI_Extra_Services::parse( wp_unslash( $_POST ) );
		if ( is_wp_error( $extra_services ) ) return self::wizard_field_error( $extra_services->get_error_data()['field'] ?? 'extra_service_label[]', $extra_services->get_error_message() );
		$existing_event = null;
		if ( $existing_event_id ) {
			$existing_event = get_post( $existing_event_id );
			$allowed_statuses = array( 'draft', 'publish', 'private' );
			if ( ! $existing_event || MI_Event_Post_Type::EVENT_TYPE !== $existing_event->post_type || ! in_array( $existing_event->post_status, $allowed_statuses, true ) || get_post_meta( $existing_event_id, '_mi_event_cancelled_at', true ) || ! MI_Access::can_access_event( $existing_event_id ) ) wp_die( 'Evento non accessibile.', 403 );
		}
		foreach ( array_slice( (array) ( $_POST['custom_question_label'] ?? array() ), 0, 20, true ) as $index => $label ) {
			if ( ! empty( $_POST['custom_question_removed'][ $index ] ) ) { $_POST['custom_question_label'][ $index ] = ''; continue; }
			$choice_error = MI_Field_Schema::choice_question_error( wp_unslash( $label ), $_POST['custom_question_type'][ $index ] ?? '', wp_unslash( $_POST['custom_question_options'][ $index ] ?? '' ), $index, true );
			if ( ! empty( $choice_error['code'] ) ) {
				$choice_field = 'mi_choice_label_missing' === $choice_error['code'] ? 'custom_question_label[' . (int) $index . ']' : 'custom_question_options[' . (int) $index . ']';
				return self::wizard_field_error( $choice_field, $choice_error['message'] );
			}
		}
		$title = sanitize_text_field( wp_unslash( $_POST['title'] ?? '' ) );
		if ( ! $title ) return self::wizard_field_error( 'title', 'Titolo obbligatorio.' );
		$starts_at = self::normalize_portal_date( sanitize_text_field( wp_unslash( $_POST['starts_at'] ?? '' ) ) );
		if ( ! $starts_at ) return self::wizard_field_error( 'starts_at', 'Controlla la data e l’ora di inizio dell’evento.' );
		$start_date = DateTimeImmutable::createFromFormat( '!Y-m-d\TH:i', $starts_at, wp_timezone() );
		$unchanged_start = $existing_event && $starts_at === (string) get_post_meta( $existing_event_id, '_mi_event_starts_at', true );
		if ( ! $start_date || ( ! $unchanged_start && $start_date->format( 'Y-m-d' ) < current_time( 'Y-m-d' ) ) ) return self::wizard_field_error( 'starts_at', 'La data di inizio non può essere precedente a oggi.' );
		$latest_event_date = ( new DateTimeImmutable( 'today', wp_timezone() ) )->modify( '+10 years' )->setTime( 23, 59 );
		if ( $start_date > $latest_event_date ) return self::wizard_field_error( 'starts_at', 'La data dell’evento non può essere oltre dieci anni nel futuro.' );
		$ends_input = sanitize_text_field( wp_unslash( $_POST['ends_at'] ?? ( $existing_event ? get_post_meta( $existing_event_id, '_mi_event_ends_at', true ) : '' ) ) );
		$ends_at = '' === $ends_input ? '' : self::normalize_portal_date( $ends_input );
		if ( $ends_input && ! $ends_at ) return self::wizard_field_error( 'ends_at', 'Controlla la data e l’ora di conclusione dell’evento.' );
		$end_valid = '' === $ends_at ? true : MI_Registration_Service::validate_event_end( $starts_at, $ends_at );
		if ( is_wp_error( $end_valid ) ) return self::wizard_field_error( 'ends_at', $end_valid->get_error_message() );
		$opens_input = sanitize_text_field( wp_unslash( $_POST['opens_at'] ?? ( $existing_event ? get_post_meta( $existing_event_id, '_mi_registration_opens_at', true ) : '' ) ) );
		$closes_input = sanitize_text_field( wp_unslash( $_POST['closes_at'] ?? ( $existing_event ? get_post_meta( $existing_event_id, '_mi_registration_closes_at', true ) : '' ) ) );
		$opens_at = $opens_input ? self::normalize_portal_date( $opens_input ) : '';
		$closes_auto = '' === $closes_input;
		$closes_at = $closes_auto ? '' : self::normalize_portal_date( $closes_input );
		if ( ( $opens_input && ! $opens_at ) || ( ! $closes_auto && ! $closes_at ) ) return self::wizard_field_error( $opens_input && ! $opens_at ? 'opens_at' : 'closes_at', 'Controlla le date e gli orari di apertura e chiusura delle iscrizioni.' );
		$open_date = $opens_at ? DateTimeImmutable::createFromFormat( '!Y-m-d\TH:i', $opens_at, wp_timezone() ) : null;
		$now_minute = DateTimeImmutable::createFromFormat( '!Y-m-d\TH:i', current_time( 'Y-m-d\TH:i' ), wp_timezone() );
		if ( $opens_at && ! $open_date ) return self::wizard_field_error( 'opens_at', 'Controlla la data di apertura delle iscrizioni.' );
		$pricing_mode_default = $existing_event ? ( get_post_meta( $existing_event_id, '_mi_pricing_mode', true ) ?: 'NONE' ) : 'NONE';
		$portal_pricing_mode = strtoupper( sanitize_key( wp_unslash( $_POST['pricing_mode'] ?? $pricing_mode_default ) ) );
		if ( 'NONE' === $portal_pricing_mode ) $portal_pricing_mode = 'CALCULATED';
		if ( ! in_array( $portal_pricing_mode, array( 'ZERO', 'FIXED', 'CALCULATED' ), true ) ) return self::wizard_field_error( 'pricing_mode', 'La modalità delle quote non è valida. Le impostazioni precedenti sono state conservate.' );
		$existing_pricing_mode = strtoupper( (string) $pricing_mode_default );
		if ( in_array( $existing_pricing_mode, array( '', 'NONE' ), true ) ) $existing_pricing_mode = 'CALCULATED';
		// In modalità ZERO/FIXED i campi del pullman sono disabilitati dal browser:
		// la loro assenza non deve essere interpretata come richiesta di cancellazione.
		$transport_settings_present = isset( $_POST['transport_settings_present'] ) && 'CALCULATED' === $portal_pricing_mode;
		$bus_requested = $transport_settings_present && ! empty( $_POST['bus_enabled'] );
		if ( ! $transport_settings_present ) {
			$_POST['bus_route_code'] = $_POST['bus_route_id'] = $_POST['bus_route_direction'] = $_POST['bus_route_price'] = array();
		} elseif ( ! $bus_requested ) {
			// I campi delle tratte nascoste non devono mantenere un servizio disattivato.
			$_POST['bus_route_code'] = $_POST['bus_route_id'] = $_POST['bus_route_price'] = array();
			unset( $_POST['bus_assignment_enabled'] );
		}
		if ( $bus_requested && empty( $_POST['bus_route_code'] ) ) return self::wizard_field_error( 'bus_enabled', 'Aggiungi almeno una tratta per il pullman, oppure disattiva il pullman.' );
		$fixed_price = self::parse_euro_cents( wp_unslash( $_POST['fixed_price'] ?? '' ) );
		if ( $existing_event && ! isset( $_POST['fixed_price'] ) ) $fixed_price = absint( get_post_meta( $existing_event_id, '_mi_fixed_price_cents', true ) );
		if ( 'FIXED' === $portal_pricing_mode && ( is_wp_error( $fixed_price ) || $fixed_price < 1 ) ) return self::wizard_field_error( 'fixed_price', 'Indica una quota valida, uguale per tutti.' );
		$participation_price = self::parse_euro_cents( wp_unslash( $_POST['participation_price'] ?? '' ) );
		if ( $existing_event && ! isset( $_POST['participation_price'] ) ) $participation_price = self::wizard_standard_price( $existing_event_id, $portal_pricing_mode );
		if ( 'CALCULATED' === $portal_pricing_mode && is_wp_error( $participation_price ) ) return self::wizard_field_error( 'participation_price', 'Indica una quota di partecipazione valida.' );
		if ( 'CALCULATED' === $portal_pricing_mode ) {
			foreach ( array( 'colazione' => 'Colazione', 'assicurazione-disdetta' => 'Assicurazione disdetta', 'assicurazione-sanitaria' => 'Assicurazione sanitaria', 'pranzo' => 'Pranzo', 'rimborso-spese' => 'Rimborso spese' ) as $service_code => $service_label ) {
				if ( empty( $_POST['service_enabled'][ $service_code ] ) ) continue;
				if ( null === MI_Amount::cents( wp_unslash( $_POST['service_price'][ $service_code ] ?? '' ) ) ) return self::wizard_field_error( 'service_price[' . $service_code . ']', 'Indica una quota valida per ' . $service_label . '.' );
			}
			$route_codes = (array) wp_unslash( $_POST['bus_route_code'] ?? array() );
			$route_ids = (array) wp_unslash( $_POST['bus_route_id'] ?? array() );
			$route_prices = (array) wp_unslash( $_POST['bus_route_price'] ?? array() );
			foreach ( array_slice( $route_codes, 0, 12, true ) as $index => $route_label ) {
				$has_route = $bus_requested || '' !== trim( (string) $route_label ) || '' !== trim( (string) ( $route_ids[ $index ] ?? '' ) ) || '' !== trim( (string) ( $route_prices[ $index ] ?? '' ) );
				if ( $has_route && null === MI_Amount::cents( $route_prices[ $index ] ?? '' ) ) return self::wizard_field_error( 'bus_route_price[' . (int) $index . ']', 'Indica una quota valida per ogni tratta del pullman.' );
			}
			if ( '1' === (string) ( $_POST['overnight'] ?? '0' ) ) foreach ( (array) wp_unslash( $_POST['accommodations'] ?? array() ) as $accommodation_code ) {
				$accommodation_code = strtoupper( sanitize_key( $accommodation_code ) );
				if ( ! in_array( $accommodation_code, array( 'SINGOLA', 'DOPPIA_SEPARATI', 'DOPPIA_MATRIMONIALE', 'TRIPLA', 'MULTIPLA' ), true ) ) continue;
				if ( null === MI_Amount::cents( wp_unslash( $_POST['accommodation_price'][ $accommodation_code ] ?? '' ) ) ) return self::wizard_field_error( 'accommodation_price[' . $accommodation_code . ']', 'Indica una quota valida per ogni tipo di alloggio selezionato.' );
			}
		}
		$economic_mode_default = $existing_event ? ( get_post_meta( $existing_event_id, '_mi_economic_mode', true ) ?: 'FULL_PAYMENT' ) : 'FULL_PAYMENT';
		$portal_economic_mode = strtoupper( sanitize_key( wp_unslash( $_POST['economic_mode'] ?? $economic_mode_default ) ) );
		if ( ! in_array( $portal_economic_mode, array( 'REGISTRATION_ONLY', 'PRICE_ONLY', 'FULL_PAYMENT', 'DEPOSIT_BALANCE' ), true ) ) return self::wizard_field_error( 'economic_mode', 'La modalità di pagamento non è valida. Le impostazioni precedenti sono state conservate.' );
		$deposit_mode_default = $existing_event ? ( get_post_meta( $existing_event_id, '_mi_deposit_mode', true ) ?: 'PERCENTAGE' ) : 'FIXED';
		$portal_deposit_mode = strtoupper( sanitize_key( wp_unslash( $_POST['deposit_mode'] ?? $deposit_mode_default ) ) );
		if ( ! in_array( $portal_deposit_mode, array( 'FIXED', 'PERCENTAGE' ), true ) ) return self::wizard_field_error( 'deposit_mode', 'La modalità della caparra non è valida. Le impostazioni precedenti sono state conservate.' );
		$deposit_fixed = self::parse_euro_cents( wp_unslash( $_POST['deposit_fixed'] ?? '' ) );
		if ( $existing_event && ! isset( $_POST['deposit_fixed'] ) ) $deposit_fixed = absint( get_post_meta( $existing_event_id, '_mi_deposit_fixed_cents', true ) );
		$quote_copy_id = absint( $_POST['copy_event_id'] ?? 0 );
		if ( $quote_copy_id && ! MI_Access::can_access_event( $quote_copy_id ) ) wp_die( 'Evento modello non accessibile.', 403 );
		list( $max_ticket_cents, $max_selectable_cents, $has_positive_amount ) = self::wizard_quote_limits( $_POST, $existing_event_id ?: $quote_copy_id, $portal_pricing_mode, $fixed_price, $participation_price, $extra_services, $transport_settings_present, $bus_requested );
		if ( $has_positive_amount && 'REGISTRATION_ONLY' === $portal_economic_mode ) $portal_economic_mode = 'FULL_PAYMENT';
		$collects_payment = $has_positive_amount && in_array( $portal_economic_mode, array( 'FULL_PAYMENT', 'DEPOSIT_BALANCE' ), true );
		$payment_methods = array_values( array_intersect( array( 'BANK_TRANSFER', 'CARD', 'CASH' ), array_map( 'strtoupper', array_map( 'sanitize_key', (array) wp_unslash( $_POST['payment_methods'] ?? ( $existing_event && empty( $_POST['payment_methods_present'] ) ? get_post_meta( $existing_event_id, '_mi_payment_methods', true ) : array() ) ) ) ) ) );
		$payment_issues = self::wizard_payment_method_issues( $collects_payment, $payment_methods, $existing_event_id );
		if ( $payment_issues ) return self::wizard_field_error( $payment_methods ? 'payment_methods[1]' : 'payment_methods[]', $payment_issues[0] );
		if ( $collects_payment && 'DEPOSIT_BALANCE' === $portal_economic_mode && 'FIXED' === $portal_deposit_mode ) {
			if ( is_wp_error( $deposit_fixed ) || $deposit_fixed < 1 ) return self::wizard_field_error( 'deposit_fixed', 'Indica un importo fisso valido per la caparra.' );
			$deposit_limit_cents = 'FIXED' === $portal_pricing_mode ? $max_ticket_cents : $max_selectable_cents;
			if ( ! MI_Event_Limits::valid_fixed_deposit( $deposit_fixed, $deposit_limit_cents ) ) return self::wizard_field_error( 'deposit_fixed', sprintf( 'La caparra fissa deve essere inferiore a %s € (%s).', number_format( $deposit_limit_cents / 100, 2, ',', '.' ), 'FIXED' === $portal_pricing_mode ? 'quota per persona senza supplementi' : 'quota massima selezionabile' ) );
		}
		if ( $collects_payment && 'DEPOSIT_BALANCE' === $portal_economic_mode && 'PERCENTAGE' === $portal_deposit_mode && isset( $_POST['deposit_percentage'] ) && '' !== trim( (string) wp_unslash( $_POST['deposit_percentage'] ) ) ) {
			$raw_percentage = trim( (string) wp_unslash( $_POST['deposit_percentage'] ) );
			$parsed_percentage = absint( $raw_percentage );
			if ( ! preg_match( '/^\d+$/', $raw_percentage ) || $parsed_percentage < 1 || $parsed_percentage > 99 ) {
				return self::wizard_field_error( 'deposit_percentage', 'La percentuale della caparra deve essere un numero intero da 1 a 99.' );
			}
		}
		$full_payment_deadline = self::normalize_portal_date( sanitize_text_field( wp_unslash( $_POST['full_payment_deadline_at'] ?? ( $existing_event ? get_post_meta( $existing_event_id, '_mi_full_payment_deadline_at', true ) : '' ) ) ) );
		$deposit_payment_deadline = self::normalize_portal_date( sanitize_text_field( wp_unslash( $_POST['deposit_payment_deadline_at'] ?? ( $existing_event ? get_post_meta( $existing_event_id, '_mi_deposit_deadline_at', true ) : '' ) ) ) );
		$balance_payment_deadline = self::normalize_portal_date( sanitize_text_field( wp_unslash( $_POST['balance_payment_deadline_at'] ?? ( $existing_event ? get_post_meta( $existing_event_id, '_mi_balance_deadline_at', true ) : '' ) ) ) );
		$previous_dates = MI_Event_Payment_Schedule::stored( $existing_event_id, $economic_mode_default );
		if ( $collects_payment ) {
			$payment_deadline_validation = MI_Registration_Service::validate_payment_deadlines( array(
				'economic_mode' => $portal_economic_mode,
				'event_starts_at' => $starts_at,
				'opens_at' => $opens_at,
				'payment_deadline_at' => 'FULL_PAYMENT' === $portal_economic_mode ? $full_payment_deadline : $deposit_payment_deadline,
				'payment_deadline_full_at' => $full_payment_deadline,
				'payment_deadline_deposit_at' => $deposit_payment_deadline,
				'payment_deadline_balance_at' => $balance_payment_deadline,
			), true, $previous_dates );
			if ( is_wp_error( $payment_deadline_validation ) ) {
				$field = $payment_deadline_validation->get_error_data();
				if ( is_array( $field ) ) $field = $field['field'] ?? '';
				return self::wizard_field_error( is_string( $field ) && $field && 'event_starts_at' !== $field ? $field : 'starts_at', $payment_deadline_validation->get_error_message() );
			}
		}
		$saved_closing = $existing_event ? (string) get_post_meta( $existing_event_id, '_mi_registration_closes_at', true ) : '';
		$first_deadline = $collects_payment ? ( 'DEPOSIT_BALANCE' === $portal_economic_mode ? $deposit_payment_deadline : $full_payment_deadline ) : '';
		$first_deadline_before = 'DEPOSIT_BALANCE' === $portal_economic_mode ? $previous_dates['deposit'] : $previous_dates['full'];
		if ( $closes_auto ) {
			$closes_at = self::automatic_closing( $starts_at, $first_deadline );
		} elseif ( $first_deadline && $closes_at > $first_deadline && ( ! $existing_event || $closes_at !== $saved_closing || '1' === (string) get_post_meta( $existing_event_id, '_mi_registration_closes_auto', true ) || $first_deadline !== $first_deadline_before ) ) {
			return self::wizard_field_error( 'closes_at', sprintf( 'La chiusura delle iscrizioni (%s) è successiva alla scadenza di pagamento (%s). Anticipa la chiusura oppure lascia il campo vuoto per adattarla in automatico.', self::format_date( $closes_at ), self::format_date( $first_deadline ) ) );
		}
		$close_date = DateTimeImmutable::createFromFormat( '!Y-m-d\TH:i', $closes_at, wp_timezone() );
		if ( ! $close_date ) return self::wizard_field_error( 'closes_at', 'Controlla le date di apertura e chiusura delle iscrizioni.' );
		$unchanged_auto_close = $closes_auto && $existing_event && '1' === (string) get_post_meta( $existing_event_id, '_mi_registration_closes_auto', true ) && $starts_at === (string) get_post_meta( $existing_event_id, '_mi_event_starts_at', true ) && $first_deadline === $first_deadline_before;
		$unchanged_close = $existing_event && ( $closes_at === $saved_closing || $unchanged_auto_close );
		if ( $now_minute && ! $unchanged_close && $close_date < $now_minute ) return self::wizard_field_error( 'closes_at', 'La chiusura delle iscrizioni non può essere precedente a questo momento.' );
		if ( $open_date && $close_date <= $open_date ) return self::wizard_field_error( 'closes_at', $closes_auto && $first_deadline && $close_date->format( 'Y-m-d\TH:i' ) === $first_deadline ? 'La scadenza di pagamento cade prima dell’apertura delle iscrizioni: sposta la scadenza oppure l’apertura.' : 'La chiusura delle iscrizioni deve essere successiva all’apertura.' );
		$travel_config = null;
		if ( class_exists( 'MI_Travel' ) ) {
			$travel_config = MI_Travel::validate_config( wp_unslash( $_POST ), $starts_at, $existing_event_id ? MI_Travel::config( $existing_event_id )['deadline'] : '' );
			if ( is_wp_error( $travel_config ) ) return self::wizard_field_error( 'mi_travel_price' === $travel_config->get_error_code() ? 'travel_price' : 'travel_deadline', $travel_config->get_error_message() );
			if ( $existing_event_id ) {
				$travel_start = MI_Travel::validate_event_start( $existing_event_id, $starts_at );
				if ( is_wp_error( $travel_start ) ) return self::wizard_field_error( 'travel_deadline', $travel_start->get_error_message() );
			}
			if ( $existing_event_id && MI_Travel::has_records( $existing_event_id ) && array_diff_assoc( array_diff_key( MI_Travel::config( $existing_event_id ), array( 'instructions' => true ) ), array_diff_key( $travel_config, array( 'instructions' => true ) ) ) ) return self::wizard_field_error( 'travel_enabled', 'Con viaggi già registrati, conserva le condizioni dei passaggi. Gestisci disponibilità e richieste dalla sezione Spostamenti.' );
		}
		$copy_id = absint( $_POST['copy_event_id'] ?? 0 );
		if ( $copy_id && ! MI_Access::can_access_event( $copy_id ) ) wp_die( 'Evento modello non accessibile.', 403 );
		$activity_id = absint( $_POST['activity_id'] ?? 0 );
		$current_activity_id = $existing_event ? absint( get_post_meta( $existing_event_id, '_mi_activity_id', true ) ) : 0;
		$keeps_assigned_activity = $existing_event && $activity_id === $current_activity_id;
		if ( $existing_event && ! $keeps_assigned_activity ) {
			// Cambiare gruppo cambia anche l'ambito di accesso: con iscritti serve
			// la migrazione esplicita, come nell'editor amministrativo.
			$has_registrations = self::event_has_registrations( $existing_event_id );
			if ( is_wp_error( $has_registrations ) ) return self::redirect_result( $has_registrations->get_error_message(), true, $existing_event_id );
			if ( $has_registrations ) return self::wizard_field_error( 'activity_id', 'Il gruppo di un evento con iscrizioni si cambia tramite la procedura di migrazione.' );
		}
		if ( ! $activity_id || MI_Event_Post_Type::GROUP_TYPE !== get_post_type( $activity_id ) || ( ! $keeps_assigned_activity && ! MI_Access::can_access_activity( $activity_id ) ) ) return self::wizard_field_error( 'activity_id', 'Scegli un gruppo organizzatore accessibile.' );
		$description = self::limit_text_lines( sanitize_textarea_field( wp_unslash( $_POST['description'] ?? '' ) ), 6, 1200 );
		$previous_group_link = $existing_event ? (string) get_post_meta( $existing_event_id, MI_Group_Links::EVENT_META, true ) : '';
		$group_link = MI_Group_Links::validate_event_link( $activity_id, wp_unslash( 'INDIVIDUAL' === ( $_POST['event_link_mode'] ?? '' ) ? '' : ( $_POST['group_link'] ?? ( $keeps_assigned_activity ? $previous_group_link : '' ) ) ), $keeps_assigned_activity ? $previous_group_link : '' );
		if ( is_wp_error( $group_link ) ) return self::redirect_result( $group_link->get_error_message(), true, $existing_event_id );
		if ( '' === $group_link && ( 'PERMANENT' === ( $_POST['event_link_mode'] ?? '' ) || ( ! isset( $_POST['event_link_mode'] ) && MI_Group_Links::has_enabled_links( $activity_id ) ) ) ) return self::wizard_field_error( 'group_link', 'Scegli la categoria del link permanente del gruppo: senza questa associazione il link non può trovare l’evento.' );
		$public_slug = MI_Shortcode::validate_public_slug( wp_unslash( 'PERMANENT' === ( $_POST['event_link_mode'] ?? '' ) ? '' : ( $_POST['public_slug'] ?? '' ) ), $existing_event_id );
		if ( is_wp_error( $public_slug ) ) return self::wizard_field_error( 'public_slug', $public_slug->get_error_message() );
		if ( class_exists( 'MI_Place_Links' ) ) {
			$maps_validation = MI_Place_Links::validate_request( $existing_event_id, true );
			if ( is_wp_error( $maps_validation ) ) {
				$url_field = 'mi_maps_place_url' === $maps_validation->get_error_code() || ( 'mi_maps_place_pair' === $maps_validation->get_error_code() && empty( $_POST['mi_maps_place_url'] ) );
				return self::wizard_field_error( $url_field ? 'mi_maps_place_url' : 'mi_maps_place_alias', $maps_validation->get_error_message() );
			}
		}
		$email_validation = MI_Modello_Email::valida_testo_portale( $existing_event_id ?: $copy_id, $_POST['confirmation_email_subject'] ?? '', $_POST['confirmation_email_text'] ?? '', $portal_pricing_mode, $_POST['mi_confirmation_mode'] ?? '' );
		if ( is_wp_error( $email_validation ) ) return self::wizard_field_error( 'confirmation_email_text', 'Controlla il testo dell’email: ' . $email_validation->get_error_message() );
		$capacity_source_id = $existing_event_id ?: $copy_id;
		$previous_capacity = $capacity_source_id ? max( 1, absint( get_post_meta( $capacity_source_id, '_mi_capacity', true ) ) ) : 30;
		$event_capacity = min( 10000, max( 1, isset( $_POST['capacity'] ) ? absint( $_POST['capacity'] ) : $previous_capacity ) );
		$waitlist_enabled = array_key_exists( 'waitlist_enabled', $_POST ) ? ! empty( $_POST['waitlist_enabled'] ) : ( array_key_exists( 'waitlist_enabled_present', $_POST ) ? false : ( $capacity_source_id && '1' === (string) get_post_meta( $capacity_source_id, '_mi_waitlist_enabled', true ) ) );
		$capacity_validation = self::validate_capacity_change( $existing_event_id, $event_capacity, $waitlist_enabled, $previous_capacity );
		if ( is_wp_error( $capacity_validation ) ) return self::wizard_field_error( 'mi_waitlist_has_entries' === $capacity_validation->get_error_code() ? 'waitlist_enabled' : 'capacity', $capacity_validation->get_error_message() );
		$rooms_present = ! $existing_event || isset( $_POST['overnight_present'] ) || isset( $_POST['overnight'] ) || isset( $_POST['accommodations'] );
		$overnight = $rooms_present ? ( ! empty( $_POST['overnight'] ) ? '1' : '0' ) : (string) get_post_meta( $existing_event_id, '_mi_overnight_enabled', true );
		$effective_overnight = 'CALCULATED' === $portal_pricing_mode ? $overnight : '0';
		$saved_management_check = $existing_event_id ? ( get_post_meta( $existing_event_id, '_mi_accommodation_management', true ) ?: 'PREBOOKED' ) : 'ON_DEMAND';
		$submitted_management = 'PREBOOKED' === strtoupper( sanitize_key( wp_unslash( $_POST['accommodation_management'] ?? $saved_management_check ) ) ) ? 'PREBOOKED' : 'ON_DEMAND';
		$submitted_inv_mode = strtoupper( sanitize_key( wp_unslash( $_POST['accommodation_inventory_mode'] ?? '' ) ) );
		$submitted_quantities = '' === $submitted_inv_mode ? array() : MI_Room_Availability::sanitize_quantities( is_array( $_POST['accommodation_qty'] ?? null ) ? wp_unslash( $_POST['accommodation_qty'] ) : array() );
		if ( $existing_event_id && '1' === $effective_overnight && 'PREBOOKED' === $submitted_management && 'KNOWN' === $submitted_inv_mode ) {
			$inv_check = MI_Room_Availability::validate_inventory_change( $existing_event_id, 'KNOWN', $submitted_quantities );
			if ( is_wp_error( $inv_check ) ) {
				return self::wizard_field_error( 'accommodation_management', $inv_check->get_error_message() );
			}
		}
		$accommodations = '1' === $overnight ? array_values( array_intersect( array( 'SINGOLA', 'DOPPIA_SEPARATI', 'DOPPIA_MATRIMONIALE', 'TRIPLA', 'MULTIPLA' ), array_map( 'strtoupper', array_map( 'sanitize_key', (array) wp_unslash( $_POST['accommodations'] ?? array() ) ) ) ) ) : array();
		if ( ! $rooms_present ) $accommodations = array_values( array_filter( (array) get_post_meta( $existing_event_id, '_mi_accommodations', true ) ) );
        if ( '1' === $effective_overnight && 'PREBOOKED' === $submitted_management ) {
            $legacy = $existing_event_id && 'PREBOOKED' === $saved_management_check && ! get_post_meta( $existing_event_id, '_mi_accommodation_inventory_mode', true );
            if ( ! in_array( $submitted_inv_mode, array( 'KNOWN', 'DEFERRED' ), true ) && ! ( $legacy && '' === $submitted_inv_mode ) ) {
                return self::wizard_field_error( 'accommodation_management', 'Indica quando comunicherai le camere disponibili.' );
            }
            if ( 'KNOWN' === $submitted_inv_mode ) {
                $keys = array_unique( str_replace( array( 'DOPPIA_SEPARATI','DOPPIA_MATRIMONIALE','MULTIPLA' ), array( 'DOPPIA','DOPPIA','MULTIPLA_BEDS' ), $accommodations ) );
                if ( ! $keys || array_diff( $keys, array_keys( $submitted_quantities ) ) || array_diff( array_keys( $submitted_quantities ), $keys ) ) {
                    return self::wizard_field_error( 'accommodation_management', 'Indica un numero intero da 0 a 10000 per ogni tipologia abilitata.' );
                }
            }
        }

		$candidate_options = self::wizard_priced_options( $existing_event_id ?: $copy_id, $portal_pricing_mode, $accommodations, $extra_services, $transport_settings_present, $bus_requested );
		$options_present = ( isset( $_POST['pricing_mode'] ) && 'CALCULATED' === $pricing_mode_default && 'CALCULATED' !== $portal_pricing_mode ) || $rooms_present || $transport_settings_present || isset( $_POST['service_enabled'] ) || isset( $_POST['service_price'] ) || $extra_services;
		if ( ! $options_present ) $candidate_options = array_values( array_filter( (array) get_post_meta( $existing_event_id, '_mi_options', true ), 'is_array' ) );
		$options_valid = MI_Event_Limits::validate_options( $candidate_options );
		if ( is_wp_error( $options_valid ) ) return self::wizard_field_error( 'pricing_mode', $options_valid->get_error_message() );
		if ( $existing_event ) {
			$meta = static function ( $key ) use ( $existing_event_id ) { return get_post_meta( $existing_event_id, $key, true ); };
			$effective_mode = ! $has_positive_amount ? 'REGISTRATION_ONLY' : ( 'REGISTRATION_ONLY' === $portal_economic_mode ? 'FULL_PAYMENT' : $portal_economic_mode );
			$old_mode = $economic_mode_default;
			$terms = static function ( $mode, $methods, $full, $deposit, $balance, $deposit_mode, $deposit_value, $hours ) {
				sort( $methods );
				if ( 'FULL_PAYMENT' === $mode ) return array( $mode, $methods, $full, $hours );
				if ( 'DEPOSIT_BALANCE' === $mode ) return array( $mode, $methods, $deposit, $balance, $deposit_mode, $deposit_value, $hours );
				return array( $mode );
			};
			$old_hours = absint( $meta( '_mi_reopened_payment_hours' ) ) ?: 48;
			$old_deposit_mode = $deposit_mode_default;
			$before = array(
				$existing_pricing_mode,
				'FIXED' === $existing_pricing_mode ? absint( $meta( '_mi_fixed_price_cents' ) ) : 0,
				self::wizard_standard_price( $existing_event_id, $existing_pricing_mode ),
				self::wizard_option_snapshot( (array) $meta( '_mi_options' ) ),
				$terms( $old_mode, (array) $meta( '_mi_payment_methods' ), $previous_dates['full'], $previous_dates['deposit'], $previous_dates['balance'], $old_deposit_mode, absint( $meta( 'FIXED' === $old_deposit_mode ? '_mi_deposit_fixed_cents' : '_mi_deposit_percentage' ) ) ?: ( 'FIXED' === $old_deposit_mode ? 0 : 30 ), $old_hours ),
			);
			$after = array(
				$portal_pricing_mode,
				'FIXED' === $portal_pricing_mode ? (int) $fixed_price : 0,
				self::wizard_standard_price( $existing_event_id, $portal_pricing_mode, is_wp_error( $participation_price ) ? 0 : $participation_price ),
				self::wizard_option_snapshot( $candidate_options ),
				$terms( $effective_mode, $payment_methods, $full_payment_deadline, $deposit_payment_deadline, $balance_payment_deadline, $portal_deposit_mode, 'FIXED' === $portal_deposit_mode ? ( is_wp_error( $deposit_fixed ) ? 0 : $deposit_fixed ) : min( 99, max( 1, absint( $_POST['deposit_percentage'] ?? 30 ) ) ), min( 168, max( 1, absint( $_POST['reopened_payment_hours'] ?? $old_hours ) ) ) ),
			);
			if ( $before !== $after && '1' !== ( $_POST['economic_change_confirmed'] ?? '' ) ) {
				$has_registrations = self::event_has_registrations( $existing_event_id );
				if ( is_wp_error( $has_registrations ) ) return self::redirect_result( $has_registrations->get_error_message(), true, $existing_event_id );
				if ( $has_registrations ) {
					$changes = array();
					foreach ( array( 'tipo di quota', 'quota fissa', 'quota di partecipazione', 'servizi e opzioni', 'condizioni di pagamento' ) as $index => $label ) {
						if ( $before[ $index ] !== $after[ $index ] ) $changes[] = $label;
					}
					return self::wizard_field_error( 'economic_change_confirmed', 'Differenze rispetto ai dati salvati per ' . implode( ', ', $changes ) . '. Controlla le differenze prima di confermare. Se volevi modificare solo il titolo, interrompi il salvataggio e verifica le quote.' );
				}
			}
		}

		$save = new MI_Portal_Event_Save();
		$failed_field = '';
		try {
			$status = $existing_event ? $existing_event->post_status : 'draft';
			$save->begin( $existing_event_id, $edit_version, $status );
			$event_id = $existing_event_id;
			if ( ! $existing_event ) {
				$event_id = wp_insert_post( array( 'post_type' => MI_Event_Post_Type::EVENT_TYPE, 'post_status' => 'draft', 'post_title' => $title, 'post_content' => $description, 'post_author' => get_current_user_id() ), true );
				if ( ! $event_id || is_wp_error( $event_id ) ) throw new MI_Event_Save_Rejected( 'Non è stato possibile creare la bozza.' );
				$save->created( $event_id );
				if ( $copy_id ) self::copy_configuration( $copy_id, $event_id );
			}
			// Il controllo C29 avviene sotto lock prima di modificare il post esistente.
			if ( $rooms_present || isset( $_POST['accommodation_inventory_mode'] ) || isset( $_POST['accommodation_management'] ) ) {
				$saved_management = get_post_meta( $event_id, '_mi_accommodation_management', true ) ?: ( $existing_event_id ? 'PREBOOKED' : 'ON_DEMAND' );
				$accommodation_management = 'PREBOOKED' === strtoupper( sanitize_key( wp_unslash( $_POST['accommodation_management'] ?? $saved_management ) ) ) ? 'PREBOOKED' : 'ON_DEMAND';
				if ( '' === $submitted_inv_mode && ! get_post_meta( $event_id, '_mi_accommodation_inventory_mode', true ) ) {
					update_post_meta( $event_id, '_mi_overnight_enabled', $effective_overnight );
					update_post_meta( $event_id, '_mi_accommodation_management', $accommodation_management );
				} else {
					$inv_saved = MI_Room_Availability::apply_inventory_change( $event_id, $effective_overnight, $accommodation_management, $submitted_inv_mode, $submitted_quantities, ! empty( $_POST['room_required'] ), $save->inventory_parent() );
					if ( is_wp_error( $inv_saved ) ) {
						$failed_field = 'accommodation_management';
						throw new MI_Event_Save_Rejected( $inv_saved->get_error_message() );
					}
				}
			}
			if ( $existing_event ) {
				update_post_meta( $existing_event_id, '_mi_portal_edit_version', $edit_version + 1 );
				$revision_hook = 'save_post_' . MI_Event_Post_Type::EVENT_TYPE;
				$revision_callback = array( 'MI_Event_Post_Type', 'publish_revision' );
				$revision_priority = has_action( $revision_hook, $revision_callback );
				if ( false !== $revision_priority ) remove_action( $revision_hook, $revision_callback, $revision_priority );
				self::$portal_event_save = true;
				try {
					$content = isset( $_POST['description'] ) ? array( 'post_content' => $description ) : array();
					$event_id = wp_update_post( array( 'ID' => $existing_event_id, 'post_title' => $title ) + $content, true );
				} finally {
					self::$portal_event_save = false;
					if ( false !== $revision_priority ) add_action( $revision_hook, $revision_callback, $revision_priority, 2 );
				}
				if ( is_wp_error( $event_id ) || (int) $event_id !== $existing_event_id ) throw new MI_Event_Save_Rejected( 'Non è stato possibile aggiornare l’evento.' );
			}
			if ( ! $existing_event || isset( $_POST['public_slug'] ) || isset( $_POST['event_link_mode'] ) ) {
				$save->slug( $public_slug, 'PERMANENT' === ( $_POST['event_link_mode'] ?? '' ) );
			}
			if ( class_exists( 'MI_Place_Links' ) ) {
				$maps_saved = MI_Place_Links::save_from_request( $event_id, true );
				if ( is_wp_error( $maps_saved ) ) throw new MI_Event_Save_Rejected( $maps_saved->get_error_message() );
			}
			if ( ! get_post_meta( $event_id, '_mi_privacy_policy_version', true ) ) update_post_meta( $event_id, '_mi_privacy_policy_version', wp_date( 'Y-m' ) );
			if ( ! get_post_meta( $event_id, '_mi_privacy_consent_id', true ) ) update_post_meta( $event_id, '_mi_privacy_consent_id', 'privacy-' . $event_id );
			if ( ! get_post_meta( $event_id, '_mi_marketing_consent_id', true ) ) update_post_meta( $event_id, '_mi_marketing_consent_id', 'marketing-' . $event_id );
			if ( null !== $travel_config ) update_post_meta( $event_id, '_mi_travel', $travel_config );
			update_post_meta( $event_id, '_mi_activity_id', $activity_id );
			update_post_meta( $event_id, MI_Group_Links::EVENT_META, $group_link );
			$gestore = self::risolvi_gestore_evento( $event_id, false );
			if ( $gestore instanceof WP_User ) update_post_meta( $event_id, '_mi_manager_user_id', $gestore->ID );
			self::save_date( $event_id, '_mi_event_starts_at', $starts_at );
			self::save_date( $event_id, '_mi_event_ends_at', $ends_at );
			if ( ! $existing_event || isset( $_POST['opens_at'] ) || ! empty( $_POST['opens_at_present'] ) ) {
				self::save_date( $event_id, '_mi_registration_opens_at', $opens_at );
			}
			if ( ! $existing_event || isset( $_POST['closes_at'] ) ) {
				self::save_date( $event_id, '_mi_registration_closes_at', $closes_at );
				update_post_meta( $event_id, '_mi_registration_closes_auto', $closes_auto ? '1' : '0' );
			}
			if ( ! $existing_event || isset( $_POST['location'] ) || ! empty( $_POST['location_present'] ) ) {
				update_post_meta( $event_id, '_mi_event_location', mb_substr( sanitize_text_field( wp_unslash( $_POST['location'] ?? '' ) ), 0, 180 ) );
			}
			update_post_meta( $event_id, '_mi_capacity', $event_capacity );
			$availability_count_visible = isset( $_POST['availability_count_visible'] ) ? '1' === (string) wp_unslash( $_POST['availability_count_visible'] ) : ( '0' !== (string) get_post_meta( $event_id, '_mi_availability_count_visible', true ) );
			update_post_meta( $event_id, '_mi_availability_count_visible', $availability_count_visible ? '1' : '0' );
			update_post_meta( $event_id, '_mi_waitlist_enabled', $waitlist_enabled ? '1' : '0' );
			if ( ! $existing_event || isset( $_POST['waitlist_capacity'] ) || ! empty( $_POST['waitlist_capacity_present'] ) ) {
				update_post_meta( $event_id, '_mi_waitlist_capacity', MI_Event_Limits::resolve_stored_int( $event_id, '_mi_waitlist_capacity', $_POST, 'waitlist_capacity', 1, 10000, 20 ) );
			}
			if ( ! $existing_event || isset( $_POST['waitlist_offer_hours'] ) || ! empty( $_POST['waitlist_offer_hours_present'] ) ) {
				update_post_meta( $event_id, '_mi_waitlist_offer_hours', MI_Event_Limits::resolve_stored_int( $event_id, '_mi_waitlist_offer_hours', $_POST, 'waitlist_offer_hours', 1, 168, 48 ) );
			}
			if ( ! $existing_event || isset( $_POST['waitlist_fast'] ) || ! empty( $_POST['waitlist_fast_present'] ) ) {
				update_post_meta( $event_id, '_mi_waitlist_fast', MI_Event_Limits::resolve_waitlist_fast( $event_id, $waitlist_enabled, $_POST, 'waitlist_fast' ) );
			}
			if ( ! $existing_event || isset( $_POST['reopened_payment_hours'] ) || ! empty( $_POST['reopened_payment_hours_present'] ) ) {
				update_post_meta( $event_id, '_mi_reopened_payment_hours', MI_Event_Limits::resolve_stored_int( $event_id, '_mi_reopened_payment_hours', $_POST, 'reopened_payment_hours', 1, 168, 48 ) );
			}
			$operational_profile_default = $existing_event_id ? get_post_meta( $existing_event_id, '_mi_operational_profile', true ) : ( $copy_id ? get_post_meta( $copy_id, '_mi_operational_profile', true ) : 'AUTOMATICO' );
			if ( ! $existing_event || isset( $_POST['operational_profile'] ) || ! empty( $_POST['operational_profile_present'] ) ) {
				update_post_meta( $event_id, '_mi_operational_profile', MI_Field_Schema::sanitize_operational_profile( wp_unslash( $_POST['operational_profile'] ?? $operational_profile_default ) ) );
			}
			if ( $transport_settings_present ) {
				update_post_meta( $event_id, '_mi_bus_assignment_enabled', $bus_requested ? '1' : '0' );
			} elseif ( array_key_exists( 'bus_assignment_enabled', $_POST ) ) {
				update_post_meta( $event_id, '_mi_bus_assignment_enabled', empty( $_POST['bus_assignment_enabled'] ) ? '0' : '1' );
			}
			if ( $rooms_present ) {
				update_post_meta( $event_id, '_mi_accommodations', $accommodations );
			}
			if ( ! $existing_event || isset( $_POST['participant_fields'] ) || isset( $_POST['participant_required'] ) || isset( $_POST['participant_fields_present'] ) ) {
				$field_configuration = MI_Field_Schema::sanitize_configuration(
					'CUSTOM',
					(array) wp_unslash( $_POST['participant_fields'] ?? array() ),
					(array) wp_unslash( $_POST['participant_required'] ?? array() )
				);
				update_post_meta( $event_id, '_mi_data_profile', $field_configuration['profile'] );
				update_post_meta( $event_id, '_mi_participant_fields', $field_configuration['enabled'] );
				update_post_meta( $event_id, '_mi_participant_required_fields', $field_configuration['required'] );
				update_post_meta( $event_id, '_mi_high_impact_approved', MI_Field_Schema::has_high_impact_fields( $field_configuration ) ? '1' : '0' );
			}
			if ( isset( $_POST['booking_limit_mode'] ) ) {
				$scope = strtoupper( sanitize_key( wp_unslash( $_POST['participant_extra_scope'] ?? get_post_meta( $event_id, '_mi_participant_extra_scope', true ) ) ) );
				update_post_meta( $event_id, '_mi_participant_extra_scope', 'MULTIPLE' === strtoupper( (string) $_POST['booking_limit_mode'] ) && 'ALL' === $scope ? 'ALL' : 'ONE' );
			}
			if ( ! $existing_event || isset( $_POST['custom_question_label'] ) || isset( $_POST['custom_questions_present'] ) ) {
				$question_labels = (array) wp_unslash( $_POST['custom_question_label'] ?? array() );
				$question_keys = (array) wp_unslash( $_POST['custom_question_key'] ?? array() );
				$question_types = (array) wp_unslash( $_POST['custom_question_type'] ?? array() );
				$question_required = (array) wp_unslash( $_POST['custom_question_required'] ?? array() );
				$question_options = (array) wp_unslash( $_POST['custom_question_options'] ?? array() );
				$question_retentions = (array) wp_unslash( $_POST['custom_question_retention'] ?? array() );
				$existing_questions = MI_Field_Schema::sanitize_custom_fields( get_post_meta( $event_id, '_mi_custom_participant_fields', true ) );
				$existing_questions_by_key = array_column( $existing_questions, null, 'key' );
				$removed_question_keys = array();
				foreach ( (array) wp_unslash( $_POST['custom_question_removed'] ?? array() ) as $removed_index => $removed_flag ) {
					if ( empty( $removed_flag ) ) continue;
					$removed_question_key = sanitize_key( $question_keys[ $removed_index ] ?? '' );
					if ( $removed_question_key ) $removed_question_keys[] = $removed_question_key;
				}
				foreach ( (array) wp_unslash( $_POST['custom_question_retired_key'] ?? array() ) as $retired_question_key ) {
					$retired_question_key = sanitize_key( $retired_question_key );
					if ( $retired_question_key ) $removed_question_keys[] = $retired_question_key;
				}
				$removed_question_keys = array_values( array_unique( $removed_question_keys ) );
				$submitted_question_keys = array_values( array_filter( array_map( 'sanitize_key', $question_keys ) ) );
				$custom_questions = array();
				foreach ( array_slice( $question_labels, 0, 20, true ) as $index => $label ) {
					$label = sanitize_text_field( $label );
					if ( ! $label ) continue;
					$question_key = sanitize_key( $question_keys[ $index ] ?? '' );
					if ( in_array( $question_key, $removed_question_keys, true ) || ! preg_match( '/^custom_[a-z0-9_-]+$/', $question_key ) ) {
						$question_key = 'custom_domanda_' . substr( str_replace( '-', '', wp_generate_uuid4() ), 0, 16 );
					}
					$existing_question = $existing_questions_by_key[ $question_key ] ?? array();
					$existing_options = implode( "\n", (array) ( $existing_question['options'] ?? array() ) );
					$custom_questions[] = array( 'key' => $question_key, 'label' => $label, 'type' => $question_types[ $index ] ?? ( $existing_question['type'] ?? 'text' ), 'options' => $question_options[ $index ] ?? $existing_options, 'required' => isset( $question_required[ $index ] ) ? ! empty( $question_required[ $index ] ) : ! empty( $existing_question['required'] ), 'retention' => $question_retentions[ $index ] ?? ( $existing_question['retention'] ?? 'STANDARD' ) );
				}
				if ( empty( $_POST['custom_questions_present'] ) ) {
					$prior_questions = array();
					foreach ( $existing_questions as $existing_question ) {
						if ( ! in_array( $existing_question['key'], $removed_question_keys, true ) ) $prior_questions[] = $existing_question;
					}
					$custom_questions = MI_Field_Schema::merge_partial_configuration( $custom_questions, $prior_questions, 'key' );
				} else {
					foreach ( $existing_questions as $existing_question ) if ( ! in_array( $existing_question['key'], $submitted_question_keys, true ) && ! in_array( $existing_question['key'], $removed_question_keys, true ) ) $custom_questions[] = $existing_question;
				}
				update_post_meta( $event_id, '_mi_custom_participant_fields', MI_Field_Schema::sanitize_custom_fields( $custom_questions ) );
			}
			if ( ! $existing_event || isset( $_POST['special_requests_enabled'] ) || ! empty( $_POST['special_requests_enabled_present'] ) ) {
				update_post_meta( $event_id, '_mi_special_requests_enabled', ! empty( $_POST['special_requests_enabled'] ) ? '1' : '0' );
			}
			if ( isset( $_POST['completion_url'] ) ) update_post_meta( $event_id, '_mi_completion_url', esc_url_raw( wp_unslash( $_POST['completion_url'] ), array( 'http', 'https' ) ) );
			if ( ! $existing_event || isset( $_POST['marketing_enabled'] ) || ! empty( $_POST['marketing_enabled_present'] ) ) {
				update_post_meta( $event_id, '_mi_marketing_enabled', ! empty( $_POST['marketing_enabled'] ) ? '1' : '0' );
			}
			$pricing_mode = $portal_pricing_mode;
			$priced_options = $candidate_options;
			if ( $rooms_present ) {
				if ( 'CALCULATED' !== $pricing_mode ) {
					$accommodations = array();
					update_post_meta( $event_id, '_mi_accommodations', array() );
				}
			}
			if ( ! $existing_event || isset( $_POST['pricing_mode'] ) || ! empty( $_POST['pricing_mode_present'] ) ) {
				update_post_meta( $event_id, '_mi_pricing_mode', $pricing_mode );
			}
			if ( ! $existing_event || isset( $_POST['fixed_price'] ) || ! empty( $_POST['fixed_price_present'] ) ) {
				update_post_meta( $event_id, '_mi_fixed_price_cents', MI_Event_Limits::resolve_fixed_price_cents( $event_id, $pricing_mode, $fixed_price, isset( $_POST['fixed_price'] ) ) );
			}
			$booking_limit_mode = strtoupper( sanitize_key( wp_unslash( $_POST['booking_limit_mode'] ?? 'ONE' ) ) );
			$max_per_order = 'MULTIPLE' === $booking_limit_mode ? min( 20, max( 2, absint( $_POST['max_per_order'] ?? 2 ) ) ) : 1;
			$existing_ticket_types = array_values( array_filter( (array) get_post_meta( $event_id, '_mi_ticket_types', true ), 'is_array' ) );
			$participation_ticket_price = 'CALCULATED' === $pricing_mode ? max( 0, $participation_price ) : 0;
			if ( ! $existing_ticket_types ) update_post_meta( $event_id, '_mi_ticket_types', array( array(
				'code'          => 'standard',
				'name'          => 'ZERO' === $pricing_mode ? 'Iscrizione' : 'Quota di partecipazione',
				'price_cents'   => $participation_ticket_price,
				'max_per_order' => $max_per_order,
				'capacity'      => 0,
			) ) );
			elseif ( 1 === count( $existing_ticket_types ) && 'standard' === sanitize_key( $existing_ticket_types[0]['code'] ?? '' ) ) {
				if ( 'ONE' === ( $_POST['booking_limit_mode'] ?? '' ) || isset( $_POST['max_per_order'] ) ) {
					$existing_ticket_types[0]['max_per_order'] = $max_per_order;
				}
				if ( isset( $_POST['participation_price'] ) ) {
					if ( 'ZERO' !== $pricing_mode ) $existing_ticket_types[0]['price_cents'] = $participation_ticket_price;
				}
				update_post_meta( $event_id, '_mi_ticket_types', $existing_ticket_types );
			}
			if ( $options_present ) {
				update_post_meta( $event_id, '_mi_options', $priced_options );
			}
			$economic_mode = $portal_economic_mode;
			$economic_mode = 'ZERO' === $pricing_mode || ! $has_positive_amount ? 'REGISTRATION_ONLY' : ( in_array( $economic_mode, array( 'PRICE_ONLY', 'FULL_PAYMENT', 'DEPOSIT_BALANCE' ), true ) ? $economic_mode : 'FULL_PAYMENT' );
			update_post_meta( $event_id, '_mi_economic_mode', $economic_mode );
			if ( 'DEPOSIT_BALANCE' === $economic_mode && isset( $_POST['balance_definition'] ) ) {
				$definition = sanitize_text_field( wp_unslash( $_POST['balance_definition'] ) );
				if ( in_array( $definition, array( '', 'PENDING', 'DEFINED' ), true ) ) update_post_meta( $event_id, '_mi_balance_definition', $definition );
			}
			if ( 'FULL_PAYMENT' === $economic_mode ) {
				self::save_date( $event_id, '_mi_full_payment_deadline_at', $full_payment_deadline );
				self::save_date( $event_id, '_mi_payment_deadline_at', $full_payment_deadline );
			} elseif ( 'DEPOSIT_BALANCE' === $economic_mode ) {
				self::save_date( $event_id, '_mi_deposit_deadline_at', $deposit_payment_deadline );
				self::save_date( $event_id, '_mi_balance_deadline_at', $balance_payment_deadline );
				self::save_date( $event_id, '_mi_payment_deadline_at', $deposit_payment_deadline );
			} else {
				delete_post_meta( $event_id, '_mi_payment_deadline_at' );
			}
			if ( isset( $_POST['balance_phone_settings_present'] ) ) {
				$balance_phone_enabled = $has_positive_amount && in_array( $economic_mode, array( 'FULL_PAYMENT', 'DEPOSIT_BALANCE' ), true ) && ! empty( $_POST['balance_phone_check'] );
				update_post_meta( $event_id, '_mi_balance_phone_check', $balance_phone_enabled ? '1' : '0' );
			}
			$deposit_mode = $portal_deposit_mode;
			$resolved_deposit = self::wizard_resolve_deposit_meta( $event_id, $deposit_mode, $_POST, $deposit_fixed, $economic_mode );
			if ( is_wp_error( $resolved_deposit ) ) throw new MI_Event_Save_Rejected( $resolved_deposit->get_error_message() );
			list( $deposit_percentage_to_save, $deposit_fixed_to_save ) = $resolved_deposit;
			if ( ! $existing_event || isset( $_POST['deposit_mode'] ) || ! empty( $_POST['deposit_mode_present'] ) ) {
				update_post_meta( $event_id, '_mi_deposit_mode', $deposit_mode );
			}
			if ( ! $existing_event || isset( $_POST['deposit_percentage'] ) || ! empty( $_POST['deposit_percentage_present'] ) ) {
				update_post_meta( $event_id, '_mi_deposit_percentage', $deposit_percentage_to_save );
			}
			if ( ! $existing_event || isset( $_POST['deposit_fixed'] ) || ! empty( $_POST['deposit_fixed_present'] ) ) {
				update_post_meta( $event_id, '_mi_deposit_fixed_cents', $deposit_fixed_to_save );
			}
			if ( ! $existing_event || isset( $_POST['payment_methods'] ) || ! empty( $_POST['payment_methods_present'] ) ) {
				update_post_meta( $event_id, '_mi_payment_methods', in_array( $economic_mode, array( 'FULL_PAYMENT', 'DEPOSIT_BALANCE' ), true ) ? $payment_methods : array() );
			}
			$cash_payment_place = mb_substr( sanitize_text_field( wp_unslash( $_POST['cash_payment_place'] ?? '' ) ), 0, 180 );
			if ( isset( $_POST['cash_payment_hours'] ) ) update_post_meta( $event_id, '_mi_cash_payment_hours', mb_substr( sanitize_text_field( wp_unslash( $_POST['cash_payment_hours'] ) ), 0, 180 ) );
			if ( isset( $_POST['cash_payment_place'] ) ) {
				if ( $cash_payment_place ) update_post_meta( $event_id, '_mi_cash_payment_place', $cash_payment_place ); else delete_post_meta( $event_id, '_mi_cash_payment_place' );
			}
			if ( isset( $_POST['event_email_style_present'] ) ) {
				$email_style = array();
				if ( ! empty( $_POST['event_email_identity_enabled'] ) ) $email_style = array( 'identity_name' => $_POST['event_email_identity_name'] ?? '', 'identity_detail' => $_POST['event_email_identity_detail'] ?? '', 'signature' => $_POST['event_email_signature'] ?? '' );
				if ( ! empty( $_POST['event_email_colors_enabled'] ) ) $email_style = array_merge( $email_style, array( 'primary_color' => $_POST['event_email_primary_color'] ?? '', 'secondary_color' => $_POST['event_email_secondary_color'] ?? '' ) );
				if ( ! empty( $_POST['event_email_banner_enabled'] ) ) $email_style['banner_url'] = $_POST['event_email_banner_url'] ?? '';
				$email_style = MI_Modello_Email::logo_override( $email_style, $_POST['event_email_logo_mode'] ?? null, get_post_meta( $event_id, '_mi_email_style', true ) );
				$email_style = MI_Modello_Email::sanitizza_stile( wp_unslash( $email_style ) );
				if ( $email_style ) update_post_meta( $event_id, '_mi_email_style', wp_slash( $email_style ) ); else delete_post_meta( $event_id, '_mi_email_style' );
			}
			if ( ! $existing_event || isset( $_POST['confirmation_email_subject'], $_POST['confirmation_email_text'] ) ) {
				$email_result = MI_Modello_Email::salva_testo_portale( $event_id, $_POST['confirmation_email_subject'] ?? '', $_POST['confirmation_email_text'] ?? '', $_POST['mi_confirmation_mode'] ?? '' );
				if ( is_wp_error( $email_result ) ) throw new MI_Event_Save_Rejected( $email_result->get_error_message() );
			}
			if ( ! $existing_event || isset( $_POST['event_qr_enabled'] ) || ! empty( $_POST['event_qr_enabled_present'] ) ) {
				update_post_meta( $event_id, '_mi_event_qr_enabled', ! empty( $_POST['event_qr_enabled'] ) ? '1' : '0' );
			}
			$upload_warning = self::save_cover_upload( $event_id );
			$is_published_edit = $existing_event && 'publish' === $existing_event->post_status;
			$success_message = $is_published_edit ? 'Modifiche salvate.' : ( $existing_event ? 'Bozza aggiornata correttamente.' : 'Bozza creata correttamente.' );
			if ( $is_published_edit ) $save->revision();
			$save->commit( $status );
		} catch ( Throwable $error ) {
			$message = $save->failure( $error );
			if ( $failed_field ) return self::wizard_field_error( $failed_field, $message );
			return self::redirect_result( $message, true, $existing_event_id );
		}
		if ( $is_published_edit ) $success_message = 'Salvato in WordPress · sincronizzazione Google in attesa.';
		$success_message .= $save->after();
		self::redirect_result( $upload_warning ? $success_message . ' Immagine non caricata: ' . $upload_warning : $success_message, false, $event_id, ! $is_published_edit );
	}

	public static function ajax_wizard_payment_preview() {
		check_ajax_referer( 'mi_portal_create_event', 'mi_portal_nonce' );
		$event_id = absint( $_POST['event_id'] ?? 0 );
		$copy_id = $event_id ? 0 : absint( $_POST['copy_event_id'] ?? 0 );
		$capability = $event_id ? 'mi_manage_events' : 'mi_create_events';
		if ( ! ( current_user_can( $capability ) || current_user_can( 'manage_options' ) ) || ( ( $event_id || $copy_id ) && ! MI_Access::can_access_event( $event_id ?: $copy_id ) ) ) wp_send_json_error( null, 403 );
		$mode = strtoupper( sanitize_key( $_POST['pricing_mode'] ?? '' ) );
		$request = $_POST;
		$transport = isset( $request['transport_settings_present'] ) && 'CALCULATED' === $mode;
		$bus = $transport && ! empty( $request['bus_enabled'] );
		if ( ! $bus ) $request['bus_route_code'] = $request['bus_route_id'] = $request['bus_route_price'] = array();
		$extras = MI_Extra_Services::parse( wp_unslash( $request ) );
		if ( is_wp_error( $extras ) ) wp_send_json_error( $extras->get_error_message(), 422 );
		list( $base_max, $maximum, $positive ) = self::wizard_quote_limits( $request, $event_id ?: $copy_id, $mode, self::parse_euro_cents( wp_unslash( $request['fixed_price'] ?? '' ) ), self::parse_euro_cents( wp_unslash( $request['participation_price'] ?? '' ) ), $extras, $transport, $bus );
		$collects = $positive && in_array( $request['economic_mode'] ?? '', array( 'FULL_PAYMENT', 'DEPOSIT_BALANCE' ), true );
		$methods = array_intersect( array( 'BANK_TRANSFER', 'CARD', 'CASH' ), array_map( 'sanitize_text_field', (array) ( $request['payment_methods'] ?? array() ) ) );
		wp_send_json_success( array( 'positive' => $positive, 'base_max' => $base_max, 'maximum' => $maximum, 'deposit_fixed' => MI_Amount::cents( wp_unslash( $request['deposit_fixed'] ?? '' ) ), 'issues' => self::wizard_payment_method_issues( $collects, $methods, $event_id ) ) );
	}

	private static function wizard_standard_price( $event_id, $mode, $candidate = null ) {
		if ( 'CALCULATED' !== $mode ) return 0;
		$tickets = array_values( array_filter( (array) get_post_meta( $event_id, '_mi_ticket_types', true ), 'is_array' ) );
		if ( $tickets && ( count( $tickets ) !== 1 || 'standard' !== sanitize_key( $tickets[0]['code'] ?? '' ) ) ) return 0;
		return (int) ( $candidate ?? ( $tickets[0]['price_cents'] ?? 0 ) );
	}

	private static function wizard_option_snapshot( array $options ) {
		$snapshot = array();
		foreach ( $options as $option ) {
			if ( ! is_array( $option ) ) continue;
			$snapshot[] = array( sanitize_key( $option['code'] ?? '' ), (string) ( $option['name'] ?? '' ), (string) ( $option['direction'] ?? '' ), (int) ( $option['price_cents'] ?? 0 ), (int) ( $option['max_quantity'] ?? 1 ) );
		}
		sort( $snapshot );
		return $snapshot;
	}

	/** Una tratta esistente si rimuove solo se il wizard gestisce il pullman o se cambia una modalità calcolata già salvata. */
	private static function wizard_manages_bus_options( $event_id, $pricing_mode, $transport_settings_present, $wizard_transport_marker ) {
		if ( $transport_settings_present ) return true;
		return $wizard_transport_marker && 'CALCULATED' !== $pricing_mode
			&& 'CALCULATED' === get_post_meta( $event_id, '_mi_pricing_mode', true );
	}

	private static function wizard_resolve_deposit_meta( $event_id, $deposit_mode, array $request, $deposit_fixed, $economic_mode = '' ) {
		// In pagamento intero anche una caparra di tipo FIXED può essere disabilitata.
		// La validazione della caparra attiva precede la scrittura.
		if ( '' === $economic_mode ) $economic_mode = strtoupper( (string) ( $request['economic_mode'] ?? get_post_meta( $event_id, '_mi_economic_mode', true ) ) );
		return MI_Event_Limits::resolve_deposit_meta( $event_id, $request, 'deposit_percentage', 'deposit_fixed', $deposit_fixed, $economic_mode, $deposit_mode );
	}

	private static function wizard_existing_options_by_code( array $options ) {
		$by_code = array();
		foreach ( $options as $option ) {
			if ( ! is_array( $option ) ) continue;
			$code = sanitize_key( $option['code'] ?? '' );
			if ( '' !== $code ) $by_code[ $code ] = $option;
		}
		return $by_code;
	}

	private static function wizard_merge_existing_option( array $existing_by_code, $code, array $defaults, $price_cents, array $overrides = array() ) {
		$code = sanitize_key( $code );
		$option = isset( $existing_by_code[ $code ] ) ? $existing_by_code[ $code ] : $defaults;
		$option['code'] = $code;
		$option['price_cents'] = $price_cents;
		foreach ( $defaults as $key => $value ) {
			if ( ! array_key_exists( $key, $option ) ) $option[ $key ] = $value;
		}
		foreach ( $overrides as $key => $value ) {
			$option[ $key ] = $value;
		}
		return $option;
	}

	private static function wizard_managed_accommodation_codes( $event_id, array $accommodations, array $request ) {
		$all = array( 'SINGOLA', 'DOPPIA_SEPARATI', 'DOPPIA_MATRIMONIALE', 'TRIPLA', 'MULTIPLA' );
		$existing_overnight_enabled = $event_id && '1' === (string) get_post_meta( $event_id, '_mi_overnight_enabled', true );
		$has_existing_accommodations = $event_id && ( function_exists( 'metadata_exists' ) ? metadata_exists( 'post', $event_id, '_mi_accommodations' ) : is_array( get_post_meta( $event_id, '_mi_accommodations', true ) ) );
		$existing_accommodations = $has_existing_accommodations
			? array_map( 'strtoupper', array_map( 'sanitize_key', (array) get_post_meta( $event_id, '_mi_accommodations', true ) ) )
			: array();
		// Stessa inferenza della vista per il primo invio di un evento storico.
		// Con metadati espliciti manteniamo la distinzione tra assente, zero e lista vuota.
		if ( $event_id && ! $existing_overnight_enabled ) {
			$has_flag = function_exists( 'metadata_exists' ) ? metadata_exists( 'post', $event_id, '_mi_overnight_enabled' )
				: '' !== get_post_meta( $event_id, '_mi_overnight_enabled', true );
			$old_pricing = strtoupper( (string) get_post_meta( $event_id, '_mi_pricing_mode', true ) );
			if ( ! $has_flag && ! in_array( $old_pricing, array( '', 'ZERO', 'FIXED' ), true ) ) {
				$by_code = self::wizard_existing_options_by_code( (array) get_post_meta( $event_id, '_mi_options', true ) );
				foreach ( $all as $type ) {
					if ( isset( $by_code[ 'alloggio-' . strtolower( str_replace( '_', '-', $type ) ) ] ) ) {
						$existing_overnight_enabled = true;
						break;
					}
				}
			}
		}
		$submitted_overnight = '1' === (string) ( $request['overnight'] ?? '0' ) || ! empty( $request['overnight'] );
		$submitted_accommodations = array_map( 'strtoupper', array_map( 'sanitize_key', $accommodations ) );
		$codes = array();
		foreach ( $all as $accommodation_code ) {
			$selected_now = in_array( $accommodation_code, $submitted_accommodations, true );
			$selected_before = in_array( $accommodation_code, $existing_accommodations, true );
			$legacy_overnight = $existing_overnight_enabled && ! $has_existing_accommodations;
			if ( $selected_now || ( ( $submitted_overnight || $existing_overnight_enabled ) && ( $selected_before || $legacy_overnight ) ) ) {
				$codes[] = 'alloggio-' . strtolower( str_replace( '_', '-', $accommodation_code ) );
			}
		}
		return $codes;
	}

	private static function wizard_priced_options( $event_id, $pricing_mode, array $accommodations, array $extra_services, $transport_settings_present, $bus_requested ) {
		$existing_options = (array) get_post_meta( $event_id, '_mi_options', true );
		$existing_by_code = self::wizard_existing_options_by_code( $existing_options );
		$manage_bus_options = self::wizard_manages_bus_options( $event_id, $pricing_mode, $transport_settings_present, isset( $_POST['transport_settings_present'] ) );
		$service_labels = array( 'colazione' => 'Colazione', 'assicurazione-disdetta' => 'Assicurazione disdetta', 'assicurazione-sanitaria' => 'Assicurazione sanitaria', 'pranzo' => 'Pranzo', 'rimborso-spese' => 'Rimborso spese' );
		$service_options = array();
		foreach ( $service_labels as $service_code => $service_label ) {
			if ( empty( $_POST['service_enabled'][ $service_code ] ) ) continue;
			$service_price = self::parse_euro_cents( wp_unslash( $_POST['service_price'][ $service_code ] ?? '' ) );
			if ( is_wp_error( $service_price ) || $service_price < 0 ) continue;
			$category = 'pranzo' === $service_code ? 'pranzo' : ( in_array( $service_code, array( 'colazione', 'assicurazione-disdetta', 'assicurazione-sanitaria' ), true ) ? 'supplemento' : 'altro' );
			$service_options[] = self::wizard_merge_existing_option(
				$existing_by_code,
				$service_code,
				array( 'name' => $service_label, 'scope' => 'TICKET', 'max_quantity' => 1, 'category' => $category ),
				$service_price
			);
		}
		$bus_route_codes  = (array) wp_unslash( $_POST['bus_route_code'] ?? array() );
		$bus_route_ids    = (array) wp_unslash( $_POST['bus_route_id'] ?? array() );
		$bus_directions = (array) wp_unslash( $_POST['bus_route_direction'] ?? array() );
		$bus_route_prices = (array) wp_unslash( $_POST['bus_route_price'] ?? array() );
		$known_bus_routes = array();
		foreach ( array_slice( $bus_route_codes, 0, 12, true ) as $index => $route_label ) {
			$route_label = sanitize_text_field( $route_label );
			$route_id_input = sanitize_key( $bus_route_ids[ $index ] ?? '' );
			$route_price_input = trim( (string) ( $bus_route_prices[ $index ] ?? '' ) );
			if ( ! $route_label && ! $route_id_input && '' === $route_price_input && ! ( $bus_requested && 0 === $index ) ) continue;
			if ( ! $route_label ) $route_label = count( $bus_route_codes ) > 1 ? 'Tratta ' . ( $index + 1 ) : 'Pullman';
			$route_code = $route_id_input;
			if ( ! preg_match( '/^pullman(?:-[a-z0-9-]{1,64})?$/', $route_code ) ) {
				$route_code = 'pullman-' . substr( str_replace( '-', '', wp_generate_uuid4() ), 0, 16 );
			}
			if ( isset( $known_bus_routes[ $route_code ] ) ) continue;
			$route_price = self::parse_euro_cents( $bus_route_prices[ $index ] ?? '' );
			if ( is_wp_error( $route_price ) || $route_price < 0 ) continue;
			$known_bus_routes[ $route_code ] = true;
			$direction_input = sanitize_key( $bus_directions[$index] ?? '' );
			$direction = in_array( $direction_input, array( 'outbound', 'return' ), true ) ? $direction_input : '';
			$previous = $existing_by_code[ $route_code ] ?? null;
			$route_name = 'Pullman' === $route_label ? 'Pullman' : 'Pullman - ' . $route_label;
			$defaults = array( 'name' => $route_name, 'scope' => 'TICKET', 'max_quantity' => 1, 'category' => 'pullman' );
			$overrides = array();
			if ( $previous ) {
				$previous_label = trim( (string) preg_replace( '/^Pullman\\s*[—-]\\s*/u', '', (string) ( $previous['name'] ?? '' ) ) );
				if ( $route_label !== $previous_label ) $overrides['name'] = $route_name;
				if ( '' !== $direction || array_key_exists( 'direction', $previous ) ) $overrides['direction'] = $direction;
			} else {
				$defaults['direction'] = $direction;
			}
			$service_options[] = self::wizard_merge_existing_option( $existing_by_code, $route_code, $defaults, $route_price, $overrides );
		}
		$accommodation_labels = array( 'SINGOLA' => 'Singola', 'DOPPIA_SEPARATI' => 'Doppia con letti separati', 'DOPPIA_MATRIMONIALE' => 'Doppia matrimoniale', 'TRIPLA' => 'Tripla', 'MULTIPLA' => 'Multipla' );
		$accommodation_options = array();
		foreach ( $accommodations as $accommodation_code ) {
			$accommodation_price = self::parse_euro_cents( wp_unslash( $_POST['accommodation_price'][ $accommodation_code ] ?? '' ) );
			if ( is_wp_error( $accommodation_price ) || $accommodation_price < 0 ) continue;
			$option_code = 'alloggio-' . strtolower( str_replace( '_', '-', $accommodation_code ) );
			$accommodation_options[] = self::wizard_merge_existing_option(
				$existing_by_code,
				$option_code,
				array( 'name' => 'Alloggio: ' . $accommodation_labels[ $accommodation_code ], 'scope' => 'TICKET', 'max_quantity' => 1, 'category' => 'alloggio' ),
				$accommodation_price
			);
		}
		$managed_option_codes = array_merge(
			array_keys( $service_labels ),
			array_values( array_map( 'sanitize_key', $bus_route_ids ) ),
			self::wizard_managed_accommodation_codes( $event_id, $accommodations, $_POST ),
			array_column( $extra_services, 'code' )
		);
		// Le voci extra appartengono al configuratore del wizard in ogni modalità:
		// non devono restare pubbliche e a pagamento quando il wizard le nasconde.
		foreach ( $existing_options as $option ) {
			if ( ! is_array( $option ) ) continue;
			$code = sanitize_key( $option['code'] ?? '' );
			if ( 0 === strpos( $code, 'extra-' ) || ( $manage_bus_options && ( 'pullman' === $code || 0 === strpos( $code, 'pullman-' ) ) ) ) $managed_option_codes[] = $code;
		}
		$managed_option_codes = array_values( array_unique( array_map( 'sanitize_key', $managed_option_codes ) ) );
		$unmanaged_options = array_values( array_filter( $existing_options, static function ( $option ) use ( $managed_option_codes ) { return is_array( $option ) && ! in_array( sanitize_key( $option['code'] ?? '' ), $managed_option_codes, true ); } ) );
		$priced_options = array_merge( $unmanaged_options, $accommodation_options, $service_options, $extra_services );
		if ( in_array( $pricing_mode, array( 'ZERO', 'FIXED' ), true ) ) {
			// Cambiare la quota principale non autorizza il portale a cancellare opzioni
			// avanzate create altrove e che il portale non mostra.
			$bus_options = $transport_settings_present ? array_values( array_filter( $service_options, static function ( $option ) { return 'pullman' === ( $option['category'] ?? '' ); } ) ) : array();
			$priced_options = array_merge( $unmanaged_options, $bus_options );
		}
		return $priced_options;
	}

	private static function wizard_quote_limits( array $request, $existing_event_id, $portal_pricing_mode, $fixed_price, $participation_price, array $extra_services, $transport_settings_present, $bus_requested ) {
		$existing_options = (array) get_post_meta( $existing_event_id, '_mi_options', true );
		$existing_by_code = self::wizard_existing_options_by_code( $existing_options );
		$max_ticket_cents = 'FIXED' === $portal_pricing_mode && ! is_wp_error( $fixed_price ) ? max( 0, (int) $fixed_price ) : 0;
		$existing_ticket_types = array_values( array_filter( (array) get_post_meta( $existing_event_id, '_mi_ticket_types', true ), 'is_array' ) );
		if ( 'CALCULATED' === $portal_pricing_mode ) {
			if ( ! $existing_ticket_types || ( 1 === count( $existing_ticket_types ) && 'standard' === sanitize_key( $existing_ticket_types[0]['code'] ?? '' ) ) ) {
				$max_ticket_cents = is_wp_error( $participation_price ) ? 0 : max( 0, (int) $participation_price );
			} else {
				foreach ( $existing_ticket_types as $ticket_type ) $max_ticket_cents = max( $max_ticket_cents, max( 0, (int) ( $ticket_type['price_cents'] ?? 0 ) ) );
			}
		}
		$add_on_total_cents = 0;
		$exclusive_add_ons = array();
		$add_portal_price = static function ( $option ) use ( &$add_on_total_cents, &$exclusive_add_ons ) {
			if ( ! is_array( $option ) ) return;
			$price = max( 0, (int) ( $option['price_cents'] ?? 0 ) );
			if ( ! $price ) return;
			$amount = $price * max( 1, absint( $option['max_quantity'] ?? 1 ) );
			$group = class_exists( 'MI_Option_Rules' ) ? MI_Option_Rules::choice_group( $option ) : '';
			if ( $group ) $exclusive_add_ons[ $group ] = max( $exclusive_add_ons[ $group ] ?? 0, $amount );
			else $add_on_total_cents += $amount;
		};
		$submitted_accommodations = '1' === (string) ( $request['overnight'] ?? '0' )
			? array_values( array_intersect( array( 'SINGOLA', 'DOPPIA_SEPARATI', 'DOPPIA_MATRIMONIALE', 'TRIPLA', 'MULTIPLA' ), array_map( 'strtoupper', array_map( 'sanitize_key', (array) wp_unslash( $request['accommodations'] ?? array() ) ) ) ) )
			: array();
		if ( 'CALCULATED' === $portal_pricing_mode ) {
			foreach ( array( 'colazione', 'assicurazione-disdetta', 'assicurazione-sanitaria', 'pranzo', 'rimborso-spese' ) as $service_code ) {
				if ( empty( $request['service_enabled'][ $service_code ] ) ) continue;
				$add_portal_price( self::wizard_merge_existing_option( $existing_by_code, $service_code, array( 'max_quantity' => 1 ), MI_Amount::cents( wp_unslash( $request['service_price'][ $service_code ] ?? '' ) ) ) );
			}
			$route_codes = (array) wp_unslash( $request['bus_route_code'] ?? array() );
			$route_ids = (array) wp_unslash( $request['bus_route_id'] ?? array() );
			$route_prices = (array) wp_unslash( $request['bus_route_price'] ?? array() );
			$quoted_routes = array();
			foreach ( array_slice( $route_codes, 0, 12, true ) as $index => $route_label ) {
				$has_route = $bus_requested || '' !== trim( (string) $route_label ) || '' !== trim( (string) ( $route_ids[ $index ] ?? '' ) ) || '' !== trim( (string) ( $route_prices[ $index ] ?? '' ) );
				if ( ! $has_route ) continue;
				$route_id = sanitize_key( $route_ids[ $index ] ?? '' );
				// Come nel salvataggio, soltanto il primo ID valido contribuisce alla quota.
				// Le tratte nuove senza ID riceveranno ciascuna un codice distinto.
				if ( preg_match( '/^pullman(?:-[a-z0-9-]{1,64})?$/', $route_id ) ) {
					if ( isset( $quoted_routes[ $route_id ] ) ) continue;
					$quoted_routes[ $route_id ] = true;
				} else {
					$route_id = '';
				}
				$add_portal_price( self::wizard_merge_existing_option( $existing_by_code, $route_id, array( 'max_quantity' => 1 ), MI_Amount::cents( $route_prices[ $index ] ?? '' ) ) );
			}
			foreach ( $submitted_accommodations as $accommodation_code ) {
				$option_code = 'alloggio-' . strtolower( str_replace( '_', '-', $accommodation_code ) );
				$add_portal_price( self::wizard_merge_existing_option( $existing_by_code, $option_code, array( 'max_quantity' => 1 ), MI_Amount::cents( wp_unslash( $request['accommodation_price'][ $accommodation_code ] ?? '' ) ) ) );
			}
			foreach ( $extra_services as $extra_service ) $add_portal_price( $extra_service );
		}
		$manage_bus_options = self::wizard_manages_bus_options( $existing_event_id, $portal_pricing_mode, $transport_settings_present, isset( $request['transport_settings_present'] ) );
		$managed_option_codes = array_merge(
			array( 'colazione', 'assicurazione-disdetta', 'assicurazione-sanitaria', 'pranzo', 'rimborso-spese' ),
			array_map( 'sanitize_key', (array) wp_unslash( $request['bus_route_id'] ?? array() ) ),
			self::wizard_managed_accommodation_codes( $existing_event_id, $submitted_accommodations, $request ),
			array_column( $extra_services, 'code' )
		);
		foreach ( $existing_options as $option ) {
			if ( ! is_array( $option ) ) continue;
			$code = sanitize_key( $option['code'] ?? '' );
			if ( 0 === strpos( $code, 'extra-' ) || ( $manage_bus_options && ( 'pullman' === $code || 0 === strpos( $code, 'pullman-' ) ) ) ) $managed_option_codes[] = $code;
		}
		foreach ( $existing_options as $option ) {
			if ( ! is_array( $option ) || in_array( sanitize_key( $option['code'] ?? '' ), $managed_option_codes, true ) ) continue;
			$add_portal_price( $option );
		}
		$max_selectable_cents = $max_ticket_cents + $add_on_total_cents + array_sum( $exclusive_add_ons );
		$has_positive_amount = 'ZERO' !== $portal_pricing_mode && $max_selectable_cents > 0;
		return array( $max_ticket_cents, $max_selectable_cents, $has_positive_amount );
	}

	private static function wizard_payment_method_issues( $collects_payment, array $payment_methods, $event_id ) {
		if ( ! $collects_payment ) return array();
		if ( ! $payment_methods ) return array( 'Seleziona almeno una modalità di pagamento ammessa.' );
		if ( in_array( 'CARD', $payment_methods, true ) && empty( MI_Public_Balance::payment_config( $event_id )['cardUrl'] ) ) {
			return array( 'Per modificare il collegamento per il pagamento con carta, vai in WordPress a Modulo iscrizioni → Dati per i pagamenti e aggiorna il campo «Pagina per il pagamento con carta».' );
		}
		return array();
	}
}

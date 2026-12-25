<?php

defined( 'ABSPATH' ) || exit;

/** Methods retain the scope of the hosting class. */
trait MI_Portal_Event_Actions {
	private static function handle_event_outputs_action() {
		if ( ! is_user_logged_in() || ( ! current_user_can( 'mi_manage_events' ) && ! current_user_can( 'manage_options' ) ) ) wp_die( 'Accesso non consentito.', 403 );
		$event_id = absint( $_POST['event_id'] ?? 0 );
		check_admin_referer( 'mi_portal_prepare_event_outputs_' . $event_id, 'mi_portal_nonce' );
		$event = get_post( $event_id );
		if ( ! $event || MI_Event_Post_Type::EVENT_TYPE !== $event->post_type || ! MI_Access::can_access_event( $event_id ) ) wp_die( 'Evento non accessibile.', 403 );
		$result = self::prepara_produzioni_workspace( $event_id, 'BOZZA' );
		if ( is_wp_error( $result ) ) return self::redirect_result( 'Il foglio Google non è stato creato: ' . $result->get_error_message(), true, $event_id );
		return self::redirect_result( 'Foglio Google collegato. Ora puoi pubblicare l’evento.', false, $event_id, true );
	}

	/** Verifica il collegamento e ricrea dai dati centrali un foglio mancante. */
	private static function handle_event_sheet_repair_action() {
		if ( ! is_user_logged_in() || ( ! current_user_can( 'mi_manage_events' ) && ! current_user_can( 'manage_options' ) ) ) wp_die( 'Accesso non consentito.', 403 );
		$event_id = absint( $_POST['event_id'] ?? 0 );
		check_admin_referer( 'mi_portal_repair_event_sheet_' . $event_id, 'mi_portal_nonce' );
		if ( ! $event_id || ! MI_Access::can_access_event( $event_id ) ) wp_die( 'Evento non accessibile.', 403 );
		$verifica = MI_Workspace_Client::request( 'VERIFICA_FOGLIO_EVENTO', array( 'id_evento' => (string) $event_id, 'id_foglio' => (string) get_post_meta( $event_id, '_mi_operational_sheet_id', true ), 'direct_projection' => true ) );
		if ( is_wp_error( $verifica ) ) return self::redirect_result( 'Non è stato possibile verificare il foglio: ' . $verifica->get_error_message(), true, $event_id, true );
		if ( ! empty( $verifica['esiste'] ) ) {
			delete_post_meta( $event_id, '_mi_sheet_unavailable' );delete_post_meta( $event_id, '_mi_sheet_missing' );
			return self::redirect_result( 'Il foglio Google è disponibile e correttamente collegato.', false, $event_id, true );
		}
		update_post_meta( $event_id, '_mi_sheet_missing', '1' );
		delete_post_meta( $event_id, '_mi_operational_sheet_id' );
		delete_post_meta( $event_id, '_mi_operational_sheet_url' );
		$ricreato = self::prepara_produzioni_workspace( $event_id, 'publish' === get_post_status( $event_id ) ? 'PUBBLICATO' : 'BOZZA' );
		if ( is_wp_error( $ricreato ) ) return self::redirect_result( 'Il foglio non è disponibile e non è stato possibile ricrearlo: ' . $ricreato->get_error_message(), true, $event_id, true );
		return self::redirect_result( 'Il foglio mancante è stato ricreato dai dati autorevoli conservati in MySQL.', false, $event_id, true );
	}

	private static function handle_event_publication_action() {
		if ( ! is_user_logged_in() || ( ! current_user_can( 'mi_publish_events' ) && ! current_user_can( 'manage_options' ) ) ) wp_die( 'Non disponi del permesso per pubblicare eventi.', 403 );
		$event_id = absint( $_POST['event_id'] ?? 0 );
		check_admin_referer( 'mi_portal_publish_event_' . $event_id, 'mi_portal_nonce' );
		MI_Portal_Event_Save::refresh( $event_id );
		$before_prepare = absint( get_post_meta( $event_id, '_mi_portal_edit_version', true ) );
		$event = get_post( $event_id );
		if ( ! $event || MI_Event_Post_Type::EVENT_TYPE !== $event->post_type || 'draft' !== $event->post_status || ! MI_Access::can_access_event( $event_id ) ) return self::redirect_result( 'La bozza non è pubblicabile.', true, $event_id, true );
		$demo_error = MI_Event_Limits::demo_publication_error( $event_id );
		if ( is_wp_error( $demo_error ) ) return self::redirect_result( $demo_error->get_error_message(), true, $event_id, true );
		$configuration = MI_Registration_Service::public_event( $event_id, true );
		if ( is_wp_error( $configuration ) ) return self::redirect_result( 'Completa la configurazione prima di pubblicare: ' . $configuration->get_error_message(), true, $event_id, true );
		$configuration_pricing_mode = strtoupper( (string) ( $configuration['pricing_mode'] ?? '' ) );
		$payable_amounts = array();
		if ( 'ZERO' !== $configuration_pricing_mode ) {
			if ( 'FIXED' === $configuration_pricing_mode ) $payable_amounts[] = (int) ( $configuration['fixed_price_cents'] ?? 0 );
			if ( 'CALCULATED' === $configuration_pricing_mode ) $payable_amounts = array_merge( $payable_amounts, array_column( (array) ( $configuration['ticket_types'] ?? array() ), 'price_cents' ) );
			$payable_amounts = array_merge( $payable_amounts, array_column( (array) ( $configuration['options'] ?? array() ), 'price_cents' ) );
		}
		$has_positive_amount = max( array_merge( array( 0 ), array_map( 'intval', $payable_amounts ) ) ) > 0;
		$payment_mode_normalized = false;
		if ( ! $has_positive_amount && in_array( $configuration['economic_mode'] ?? '', array( 'FULL_PAYMENT', 'DEPOSIT_BALANCE' ), true ) ) {
			$configuration['economic_mode'] = 'REGISTRATION_ONLY';
			$payment_mode_normalized = true;
		}
		if ( $has_positive_amount && in_array( $configuration['economic_mode'] ?? '', array( 'FULL_PAYMENT', 'DEPOSIT_BALANCE' ), true ) ) {
			$payment_methods = array_values( array_intersect( array( 'BANK_TRANSFER', 'CARD', 'CASH' ), array_map( 'strtoupper', array_map( 'sanitize_key', (array) ( $configuration['payment_methods'] ?? array() ) ) ) ) );
			if ( empty( $payment_methods ) ) return self::redirect_result( 'Completa la configurazione prima di pubblicare: seleziona almeno una modalità di pagamento.', true, $event_id, true );
			if ( in_array( 'CARD', $payment_methods, true ) && empty( MI_Public_Balance::payment_config( $event_id )['cardUrl'] ) ) return self::redirect_result( 'Per modificare il collegamento per il pagamento con carta, vai in WordPress a Modulo iscrizioni → Dati per i pagamenti e aggiorna il campo «Pagina per il pagamento con carta».', true, $event_id, true );
		}
		$dates = MI_Registration_Service::validate_event_dates( $configuration );
		if ( is_wp_error( $dates ) ) return self::redirect_result( $dates->get_error_message(), true, $event_id, true );
		$limits = MI_Event_Limits::validate_publication( $event_id, $configuration );
		if ( is_wp_error( $limits ) ) return self::redirect_result( $limits->get_error_message(), true, $event_id, true );
		$preparazione = self::prepara_produzioni_workspace( $event_id, 'BOZZA' );
		if ( is_wp_error( $preparazione ) ) return self::redirect_result( 'L’evento è ancora in bozza: non abbiamo ricevuto conferma che il foglio Google sia pronto. ' . $preparazione->get_error_message() . ' I dati dell’evento sono conservati. Puoi riprovare la pubblicazione: se il foglio è già stato creato, sarà riutilizzato.', true, $event_id, true );
		$publication_error_key = 'mi_publication_error_' . get_current_user_id();
		delete_transient( $publication_error_key );
		$lease = MI_Event_Deletion::enter( $event_id );
		if ( is_wp_error( $lease ) ) return self::redirect_result( $lease->get_error_message(), true, $event_id, true );
		$demo_error = MI_Event_Limits::demo_publication_error( $event_id );
		if ( is_wp_error( $demo_error ) ) return self::redirect_result( $demo_error->get_error_message(), true, $event_id, true );
		$save = new MI_Portal_Event_Save();
		try {
			$save->begin( $event_id, $before_prepare, 'draft' );
			if ( ! MI_Access::can_access_event( $event_id ) ) throw new MI_Event_Save_Rejected( 'Evento non accessibile.' );
			if ( $payment_mode_normalized ) {
				update_post_meta( $event_id, '_mi_economic_mode', 'REGISTRATION_ONLY' );
				update_post_meta( $event_id, '_mi_payment_methods', array() );
				foreach ( array( '_mi_full_payment_deadline_at', '_mi_deposit_deadline_at', '_mi_balance_deadline_at', '_mi_payment_deadline_at' ) as $deadline_meta ) delete_post_meta( $event_id, $deadline_meta );
			}
			self::$portal_event_save = true;
			try {
				$result = wp_update_post( array( 'ID' => $event_id, 'post_status' => 'publish' ), true );
			} finally {
				self::$portal_event_save = false;
			}
			if ( is_wp_error( $result ) || (int) $result !== $event_id || 'publish' !== get_post_status( $event_id ) ) {
				$reason = (string) get_transient( $publication_error_key );
				throw new MI_Event_Save_Rejected( $reason ?: 'WordPress non ha potuto pubblicare l’evento.' );
			}
			update_post_meta( $event_id, '_mi_portal_edit_version', $before_prepare + 1 );
			$save->revision();
			$save->commit( 'publish' );
		} catch ( Throwable $error ) {
			return self::redirect_result( $save->failure( $error ), true, $event_id, true );
		}
		$warning = $save->after( false );
		try {
			$workspace = $preparazione;
			$gestore = self::risolvi_gestore_evento( $event_id, false );
			$email_segreteria = sanitize_email( get_option( 'mi_email_segreteria_eventi', '' ) ) ?: ( sanitize_email( MI_Organization::settings()['email'] ?? '' ) ?: sanitize_email( get_option( 'admin_email', '' ) ) );
			$notifica = MI_Spedizione_Email::accoda_notifiche_attivazione_evento( $event_id, $gestore, (string) ( $workspace['url_foglio'] ?? '' ), $email_segreteria );
			MI_Spedizione_Email::registra_esito_pubblicazione( $event_id, $notifica );
		} catch ( Throwable $error ) {
			return self::redirect_result( 'Evento pubblicato. Verifica le notifiche in coda.' . $warning, false, $event_id, true );
		}
		if ( is_wp_error( $notifica ) ) return self::redirect_result( 'Evento pubblicato e foglio Google collegato; non è stato possibile preparare la comunicazione di attivazione: ' . $notifica->get_error_message(), true, $event_id, true );
		$publication_message = 'Evento pubblicato. Foglio Google collegato e comunicazione di attivazione preparata ai destinatari previsti in modalità ' . esc_html( $notifica['mode'] ?? 'ANTEPRIMA' ) . '.';
		if ( $payment_mode_normalized ) $publication_message .= ' Non sono previsti importi: l’iscrizione è stata impostata come gratuita.';
		return self::redirect_result( $publication_message . $warning, false, $event_id, true );
	}

	private static function handle_event_management_action( $action ) {
		if ( ! is_user_logged_in() || ( ! current_user_can( 'mi_manage_events' ) && ! current_user_can( 'manage_options' ) ) ) wp_die( 'Accesso non consentito.', 403 );
		$event_id = absint( $_POST['event_id'] ?? 0 );
		if ( ! $event_id || ! MI_Access::can_access_event( $event_id ) ) wp_die( 'Evento non accessibile.', 403 );
		check_admin_referer( 'mi_portal_manage_event_' . $event_id, 'mi_portal_nonce' );
		if ( 'duplicate_event' === $action ) {
			$result = MI_Event_Duplicator::duplicate( $event_id, sanitize_text_field( wp_unslash( $_POST['duplicate_request'] ?? '' ) ) );
			if ( is_wp_error( $result ) ) return self::redirect_result( $result->get_error_message(), true, $event_id );
			return self::redirect_result( 'Bozza creata: ' . get_the_title( $result ) . '. Impostazioni mantenute: inserisci le nuove date e, se attivi, il termine dei passaggi.', false, $result );
		}
		if ( class_exists( 'MI_Event_Deletion' ) ) { $lease = MI_Event_Deletion::enter( absint( $_POST['event_id'] ?? 0 ) ); if ( is_wp_error( $lease ) ) wp_die( esc_html( $lease->get_error_message() ), '', array( 'response' => 409 ) ); }
		if ( 'archive_event' === $action ) {
			if ( ! get_post_meta( $event_id, '_mi_event_cancelled_at', true ) ) return self::redirect_result( 'Soltanto un evento annullato può essere archiviato.', true, $event_id );
			update_post_meta( $event_id, '_mi_event_archived_at', current_time( 'mysql', true ) );
			MI_Portal_Event_Save::refresh( $event_id );
			if ( ! get_post_meta( $event_id, '_mi_event_archived_at', true ) ) {
				return self::redirect_result( 'Evento annullato, ma lo spostamento nello storico non è riuscito. Riprova ad archiviarlo.', true, $event_id );
			}
			return self::redirect_result( 'Evento annullato spostato nello storico.', false );
		}
		if ( 'trash_event' === $action ) {
			$event = get_post( $event_id );
			if ( ! $event || 'draft' !== $event->post_status ) return self::redirect_result( 'Soltanto una bozza può essere spostata nel cestino.', true, $event_id );
			$repo = MI_Portal_Repository::current();
			$registration_count = $repo->registration_count( $event_id );
			if ( $repo->failed() || ! is_numeric( $registration_count ) ) return self::redirect_result( 'Verifica delle iscrizioni non disponibile. Bozza conservata.', true, $event_id );
			if ( $registration_count > 0 ) return self::redirect_result( 'La bozza possiede iscrizioni e non può essere eliminata. Puoi conservarla nello storico.', true, $event_id );
			if ( ! wp_trash_post( $event_id ) ) return self::redirect_result( 'Non è stato possibile spostare la bozza nel cestino.', true, $event_id );
			if ( ! absint( get_post_meta( $event_id, '_mi_published_revision_id', true ) ) && class_exists( 'MI_Shortcode' ) ) MI_Shortcode::release_unpublished_slug( $event_id );
			return self::redirect_result( 'Bozza spostata nel cestino. Puoi ripristinarla oppure eliminarla definitivamente con la procedura «Elimina evento e dati».', false );
		}
		if ( 'update_event' === $action ) {
			MI_Portal_Event_Save::refresh( $event_id );
			$status = get_post_status( $event_id );
			if ( ! in_array( $status, array( 'draft', 'publish', 'private' ), true ) || ! MI_Access::can_access_event( $event_id ) ) return self::redirect_result( 'Evento non modificabile.', true, $event_id );
			$submitted_edit_version = isset( $_POST['event_edit_version'] ) && is_scalar( $_POST['event_edit_version'] ) ? absint( $_POST['event_edit_version'] ) : null;
			$current_edit_version = absint( get_post_meta( $event_id, '_mi_portal_edit_version', true ) );
			if ( null === $submitted_edit_version || $submitted_edit_version !== $current_edit_version ) return self::redirect_result( 'Un altro operatore ha modificato questo evento. Ricarica la scheda, verifica le modifiche e ripeti il salvataggio.', true, $event_id );
			$title = sanitize_text_field( wp_unslash( $_POST['title'] ?? '' ) );
			if ( ! $title ) return self::redirect_result( 'Il titolo è obbligatorio.', true, $event_id );
			$starts_at = sanitize_text_field( wp_unslash( $_POST['starts_at'] ?? '' ) );
			$opens_at = sanitize_text_field( wp_unslash( $_POST['opens_at'] ?? get_post_meta( $event_id, '_mi_registration_opens_at', true ) ) );
			$closes_at = sanitize_text_field( wp_unslash( $_POST['closes_at'] ?? '' ) );
			$closes_auto = '' === $closes_at;
			$saved_closing = (string) get_post_meta( $event_id, '_mi_registration_closes_at', true );
			$stored_auto_close = '1' === (string) get_post_meta( $event_id, '_mi_registration_closes_auto', true );
			$first_deadline = self::stored_first_payment_deadline( $event_id );
			if ( $closes_auto ) $closes_at = self::automatic_closing( $starts_at, $first_deadline );
			else $closes_at = self::normalize_portal_date( $closes_at );
			$unchanged_auto_closing = $closes_auto && $stored_auto_close && $starts_at === (string) get_post_meta( $event_id, '_mi_event_starts_at', true );
			$ends_input = sanitize_text_field( wp_unslash( $_POST['ends_at'] ?? get_post_meta( $event_id, '_mi_event_ends_at', true ) ) );
			$ends_at = '' === $ends_input ? '' : self::normalize_portal_date( $ends_input );
			if ( $ends_input && ! $ends_at ) return self::redirect_result( 'La data di conclusione non è valida.', true, $event_id );
			$dates = MI_Registration_Service::validate_event_dates( array(
				'opens_at' => $opens_at,
				'closes_at' => $closes_at,
				'event_starts_at' => $starts_at,
				'event_ends_at' => $ends_at,
				'economic_mode' => (string) get_post_meta( $event_id, '_mi_economic_mode', true ),
				'payment_deadline_at' => (string) ( get_post_meta( $event_id, '_mi_payment_deadline_at', true ) ?: get_post_meta( $event_id, '_mi_full_payment_deadline_at', true ) ?: get_post_meta( $event_id, '_mi_deposit_deadline_at', true ) ),
				'payment_deadline_full_at' => (string) ( get_post_meta( $event_id, '_mi_full_payment_deadline_at', true ) ?: get_post_meta( $event_id, '_mi_payment_deadline_at', true ) ),
				'payment_deadline_deposit_at' => (string) ( get_post_meta( $event_id, '_mi_deposit_deadline_at', true ) ?: get_post_meta( $event_id, '_mi_payment_deadline_at', true ) ),
				'payment_deadline_balance_at' => (string) get_post_meta( $event_id, '_mi_balance_deadline_at', true ),
			), $unchanged_auto_closing ? $closes_at : $saved_closing, false );
			if ( is_wp_error( $dates ) ) return self::redirect_result( $dates->get_error_message(), true, $event_id );
			if ( ! $closes_auto && $first_deadline && $closes_at > $first_deadline && ( $closes_at !== $saved_closing || $stored_auto_close ) ) return self::redirect_result( sprintf( 'La chiusura delle iscrizioni non può superare la scadenza di pagamento (%s). Lascia il campo vuoto per adattarla in automatico.', self::format_date( $first_deadline ) ), true, $event_id );
			$travel_dates = class_exists( 'MI_Travel' ) ? MI_Travel::validate_event_start( $event_id, $starts_at ) : true;
			if ( is_wp_error( $travel_dates ) ) return self::redirect_result( $travel_dates->get_error_message(), true, $event_id );
			$previous_capacity = max( 1, absint( get_post_meta( $event_id, '_mi_capacity', true ) ) );
			$event_capacity = min( 10000, max( 1, isset( $_POST['capacity'] ) ? absint( $_POST['capacity'] ) : $previous_capacity ) );
			$capacity_validation = self::validate_capacity_change( $event_id, $event_capacity, null, $previous_capacity );
			if ( is_wp_error( $capacity_validation ) ) return self::redirect_result( $capacity_validation->get_error_message(), true, $event_id );
			$save = new MI_Portal_Event_Save();
			try {
				$save->begin( $event_id, $current_edit_version, $status );
				self::$portal_event_save = true;
				try {
					$updated = wp_update_post( array( 'ID' => $event_id, 'post_title' => $title ), true );
				} finally {
					self::$portal_event_save = false;
				}
				if ( is_wp_error( $updated ) || (int) $updated !== $event_id ) throw new MI_Event_Save_Rejected( 'Non è stato possibile aggiornare l’evento.' );
				update_post_meta( $event_id, '_mi_portal_edit_version', $current_edit_version + 1 );
				update_post_meta( $event_id, '_mi_event_location', mb_substr( sanitize_text_field( wp_unslash( $_POST['location'] ?? '' ) ), 0, 180 ) );
				update_post_meta( $event_id, '_mi_capacity', $event_capacity );
				self::save_date( $event_id, '_mi_event_starts_at', $starts_at );
				self::save_date( $event_id, '_mi_event_ends_at', $ends_at );
				self::save_date( $event_id, '_mi_registration_opens_at', $opens_at );
				self::save_date( $event_id, '_mi_registration_closes_at', $closes_at );
				update_post_meta( $event_id, '_mi_registration_closes_auto', $closes_auto ? '1' : '0' );
				if ( 'publish' === $status ) $save->revision();
				$save->commit( $status );
			} catch ( Throwable $error ) {
				return self::redirect_result( $save->failure( $error ), true, $event_id );
			}
			return self::redirect_result( 'Dettagli dell’evento aggiornati.' . $save->after(), false, $event_id );
		}
		if ( empty( $_POST['confirm_cancellation'] ) ) return self::redirect_result( 'Conferma esplicitamente l’annullamento dell’evento.', true, $event_id );
		$reason = mb_substr( sanitize_textarea_field( wp_unslash( $_POST['cancellation_reason'] ?? '' ) ), 0, 2000 );
		$repo = MI_Portal_Repository::current();
		$rows = $repo->cancellation_recipients( $event_id );
		if ( $repo->failed() || ! is_array( $rows ) ) return self::redirect_result( 'Iscrizioni non disponibili. Annullamento non eseguito.', true, $event_id );
		$recipients = array();
		try { $positions = MI_Payment_Ledger::positions( $rows ); }
		catch ( Throwable $error ) { return self::redirect_result( 'Saldo non disponibile. Annullamento non eseguito.', true, $event_id ); }
		foreach ( $rows as $row ) { $position = $positions[$row['id']]; $recipients[] = array( 'order_code' => $row['order_code'], 'paid_cents' => $position['effective_paid'], 'balance_cents' => $position['managed'] ? $position['effective_balance'] : 0 ); }

		// Il lock evento protegge l'elenco persistente dei destinatari e i relativi tentativi di invio.
		$job = get_post_meta( $event_id, '_mi_event_cancellation_job', true );
		if ( ! is_array( $job ) ) {
			$job = array( 'recipients' => $recipients, 'reason' => $reason );
			if ( ! update_post_meta( $event_id, '_mi_event_cancellation_job', $job ) ) return self::redirect_result( 'Impossibile salvare l’annullamento. Riprova.', true, $event_id );
		}
		$reason = $job['reason'];
		foreach ( $rows as $row ) {
			$result = MI_Registration_Service::cancel_registration( (int) $row['id'], wp_get_current_user()->display_name, false, false );
			if ( is_wp_error( $result ) ) return self::redirect_result( 'Annullamento incompleto: controlla le iscrizioni prima di riprovare.', true, $event_id );
		}
		$email_result = array( 'count' => 0, 'mode' => MI_Spedizione_Email::modalita() );
		foreach ( array_chunk( $job['recipients'], 1000 ) as $batch_index => $batch ) {
			$queued = MI_Spedizione_Email::accoda_comunicazione_operativa( array( 'communication_id' => 'event-cancel-' . $event_id . '-' . $batch_index, 'event_id' => $event_id, 'template_type' => 'EVENT_CANCELLATION', 'message' => $reason, 'allow_operational' => true, 'recipients' => $batch ) );
			if ( is_wp_error( $queued ) ) return self::redirect_result( 'Iscrizioni annullate, ma avvisi non salvati. Ripeti l’annullamento per completarli.', true, $event_id );
			$email_result['count'] += $queued['count'];
			$email_result['mode'] = $queued['mode'];
		}
		$secretariat_result = MI_Spedizione_Email::accoda_avviso_annullamento_segreteria( $event_id, $reason );
		if ( is_wp_error( $secretariat_result ) ) return self::redirect_result( 'Iscrizioni annullate, ma gli avvisi interni non sono stati salvati. Ripeti l’annullamento per completarli.', true, $event_id );
		update_post_meta( $event_id, '_mi_event_cancelled_at', current_time( 'mysql', true ) );
		update_post_meta( $event_id, '_mi_event_cancellation_reason', $reason );
		$updated = wp_update_post( array( 'ID' => $event_id, 'post_status' => 'draft' ), true );
		MI_Portal_Event_Save::refresh( $event_id );
		if ( is_wp_error( $updated ) || (int) $updated !== $event_id || 'draft' !== get_post_status( $event_id ) ) {
			return self::redirect_result( 'Annullamento registrato e avvisi preparati, ma il passaggio a bozza non è riuscito. Ripeti l’annullamento per completarlo.', true, $event_id );
		}
		$count = (int) ( $email_result['count'] ?? 0 ) + (int) ( $secretariat_result['count'] ?? 0 );
		$mode = sanitize_text_field( (string) ( $email_result['mode'] ?? 'ANTEPRIMA' ) );
		return self::redirect_result( 'Evento annullato. Avvisi preparati: ' . $count . ' (modalità ' . $mode . ').', false );
	}

	private static function handle_group_action( $action ) {
		if ( ! is_user_logged_in() || ! self::can_manage_groups() ) wp_die( 'Solo un amministratore o un Gestore iscrizioni può gestire i gruppi.', 403 );
		check_admin_referer( 'mi_portal_manage_groups', 'mi_portal_nonce' );
		$group_id = absint( $_POST['group_id'] ?? 0 );
		if ( 'create_group' === $action ) $group_id = 0;
		if ( 'revoke_contact' === $action ) {
			if ( ! $group_id || MI_Event_Post_Type::GROUP_TYPE !== get_post_type( $group_id ) ) wp_die( 'Gruppo non valido.', 404 );
			try { $removed = MI_Group_Contacts::revoke( $group_id, absint( $_POST['contact_id'] ?? 0 ) ); }
			catch ( Throwable $error ) { return self::redirect_group_result( 'Revoca non riuscita. Riprova.', true, $group_id ); }
			return self::redirect_group_result( $removed ? 'Consenso revocato per questo gruppo.' : 'Numero contatto non presente nel gruppo.', ! $removed, $group_id );
		}
		$group_links = null;
		if ( 'delete_group' !== $action ) {
			$sender_email = trim( (string) wp_unslash( $_POST['group_email_sender'] ?? '' ) );
			if ( '' !== $sender_email && ! is_email( $sender_email ) ) return self::redirect_group_result( 'Indica un indirizzo mittente email valido.', true, $group_id );
			if ( $sender_email && 0 !== strcasecmp( $sender_email, MI_Modello_Email::EMAIL_SEGRETERIA ) ) {
				$previous_style = $group_id ? (array) get_post_meta( $group_id, '_mi_email_style', true ) : array();
				$changed = 0 !== strcasecmp( $sender_email, $previous_style['sender_email'] ?? '' );
				$check = MI_Workspace_Client::request( 'STATO_CANALE_EMAIL', array( 'indirizzo_mittente' => $sender_email ) );
				if ( is_wp_error( $check ) || ( $check['checked_sender'] ?? '' ) !== strtolower( $sender_email ) || ! is_bool( $check['authorized'] ?? null ) ) {
					$sender_warning = 'Verifica del mittente non disponibile. Controlla la connessione e la versione di MODULI AUTONOMO.';
				} elseif ( ! $check['authorized'] ) {
					$sender_warning = 'Google non autorizza questo mittente. Verificalo in Gmail, «Invia messaggio come», oppure svuota il campo per usare la segreteria.';
				}
				if ( $changed && isset( $sender_warning ) ) return self::redirect_group_result( 'Gruppo non salvato. ' . $sender_warning, true, $group_id );
			}
			try { $attendance_period = MI_Attendance_Report::submitted_period( $group_id, wp_unslash( $_POST ) ); }
			catch ( InvalidArgumentException $e ) { return self::redirect_group_result( $e->getMessage(), true, $group_id ); }
			if ( isset( $_POST['mi_group_links_present'] ) ) {
				$group_links = MI_Group_Links::validate( $group_id, wp_unslash( $_POST['group_links'] ?? array() ) );
				if ( is_wp_error( $group_links ) ) return self::redirect_group_result( $group_links->get_error_message(), true, $group_id );
			}
		}
		if ( 'create_group' === $action ) {
			$title = mb_substr( sanitize_text_field( wp_unslash( $_POST['group_title'] ?? '' ) ), 0, 120 );
			if ( ! $title ) return self::redirect_group_result( 'Indica il nome del gruppo.', true );
			if ( get_page_by_path( sanitize_title( $title ), OBJECT, MI_Event_Post_Type::GROUP_TYPE ) ) return self::redirect_group_result( 'Esiste già un gruppo con questo nome: aprilo e modificalo.', true );
			$group_id = wp_insert_post( array( 'post_type' => MI_Event_Post_Type::GROUP_TYPE, 'post_status' => 'publish', 'post_title' => $title, 'post_author' => get_current_user_id() ), true );
			if ( is_wp_error( $group_id ) ) return self::redirect_group_result( 'Non è stato possibile creare il gruppo.', true );
		} else {
			$group = get_post( $group_id );
			if ( ! $group || MI_Event_Post_Type::GROUP_TYPE !== $group->post_type ) wp_die( 'Gruppo non valido.', 404 );
		}
		if ( 'delete_group' === $action ) {
			$linked_events = get_posts( array( 'post_type' => MI_Event_Post_Type::EVENT_TYPE, 'post_status' => array( 'publish', 'draft', 'private', 'mi_archived' ), 'numberposts' => 1, 'fields' => 'ids', 'meta_key' => '_mi_activity_id', 'meta_value' => $group_id ) );
			if ( $linked_events ) return self::redirect_group_result( 'Il gruppo non può essere eliminato perché è assegnato ad almeno un evento.', true, $group_id );
			wp_trash_post( $group_id );
			return self::redirect_group_result( 'Gruppo spostato nel cestino.' );
		}
		$title = mb_substr( sanitize_text_field( wp_unslash( $_POST['group_title'] ?? '' ) ), 0, 120 );
		if ( ! $title ) return self::redirect_group_result( 'Indica il nome del gruppo.', true, $group_id );
		if ( null !== $group_links ) {
			foreach ( $group_links as &$group_link ) {
				if ( ! isset( $group_link['upload_index'] ) ) continue;
				$image_id = self::save_group_image_upload( 'group_link_image_' . $group_link['upload_index'], $group_id );
				if ( is_wp_error( $image_id ) ) return self::redirect_group_result( $image_id->get_error_message(), true, $group_id );
				if ( $image_id ) $group_link['image_id'] = $image_id;
			}
			unset( $group_link );
			$link_result = MI_Group_Links::save( $group_id, $group_links );
			if ( is_wp_error( $link_result ) ) return self::redirect_group_result( $link_result->get_error_message(), true, $group_id );
		}
		if ( 'update_group' === $action ) {
			$updated = wp_update_post( array( 'ID' => $group_id, 'post_title' => $title ), true );
			if ( is_wp_error( $updated ) ) return self::redirect_group_result( 'Non è stato possibile aggiornare il gruppo.', true, $group_id );
		}
		$primary = sanitize_hex_color( wp_unslash( $_POST['group_primary_color'] ?? '' ) ) ?: '#151b38';
		$secondary = sanitize_hex_color( wp_unslash( $_POST['group_secondary_color'] ?? '' ) ) ?: '#337ab7';
		$email_style = array();
		if ( ! empty( $_POST['group_email_identity_enabled'] ) ) $email_style = array( 'identity_name' => $_POST['group_email_identity_name'] ?? '', 'identity_detail' => $_POST['group_email_identity_detail'] ?? '', 'signature' => $_POST['group_email_signature'] ?? '' );
		$group_contact_email = sanitize_email( wp_unslash( $_POST['group_email_contact'] ?? '' ) );
		if ( $group_contact_email ) $email_style['contact_email'] = $group_contact_email;
		if ( $sender_email ) $email_style['sender_email'] = $sender_email;
		if ( ! empty( $_POST['group_email_logo_enabled'] ) ) $email_style['logo_enabled'] = true;
		$email_style = MI_Modello_Email::logo_override( $email_style, $_POST['group_email_logo_mode'] ?? null, get_post_meta( $group_id, '_mi_email_style', true ) );
		if ( ! empty( $_POST['group_email_colors_enabled'] ) ) $email_style = array_merge( $email_style, array( 'primary_color' => $_POST['group_email_primary_color'] ?? '', 'secondary_color' => $_POST['group_email_secondary_color'] ?? '' ) );
		$email_style = MI_Modello_Email::sanitizza_stile( wp_unslash( $email_style ) );
		if ( $email_style ) update_post_meta( $group_id, '_mi_email_style', wp_slash( $email_style ) ); else delete_post_meta( $group_id, '_mi_email_style' );
		$annual_attendance_report = isset( $_POST['mi_annual_attendance_report'] ) && '1' === wp_unslash( $_POST['mi_annual_attendance_report'] ) ? '1' : '0';
		$cash_payment_place = mb_substr( sanitize_text_field( wp_unslash( $_POST['group_cash_payment_place'] ?? '' ) ), 0, 180 );
		if ( isset( $_POST['group_cash_payment_hours'] ) ) update_post_meta( $group_id, '_mi_cash_payment_hours', mb_substr( sanitize_text_field( wp_unslash( $_POST['group_cash_payment_hours'] ) ), 0, 180 ) );
		update_post_meta( $group_id, '_mi_cash_payment_place', $cash_payment_place ?: MI_Organization::cash_place() );
		update_post_meta( $group_id, '_mi_primary_color', $primary );
		update_post_meta( $group_id, '_mi_secondary_color', $secondary );
		update_post_meta( $group_id, '_mi_accent_color', $primary );
		update_post_meta( $group_id, '_mi_annual_attendance_report', $annual_attendance_report );
		update_post_meta( $group_id, '_mi_attendance_from_month', $attendance_period[0] );
		update_post_meta( $group_id, '_mi_attendance_to_month', $attendance_period[1] );
		if ( ! empty( $_POST['remove_group_logo'] ) ) delete_post_thumbnail( $group_id );
		if ( ! empty( $_POST['remove_group_cover'] ) ) delete_post_meta( $group_id, '_mi_group_cover_image_id' );
		$logo_id = self::save_group_image_upload( 'group_logo', $group_id );
		if ( is_wp_error( $logo_id ) ) return self::redirect_group_result( $logo_id->get_error_message(), true, $group_id );
		if ( $logo_id ) set_post_thumbnail( $group_id, $logo_id );
		$cover_id = self::save_group_image_upload( 'group_cover', $group_id );
		if ( is_wp_error( $cover_id ) ) return self::redirect_group_result( $cover_id->get_error_message(), true, $group_id );
		if ( $cover_id ) update_post_meta( $group_id, '_mi_group_cover_image_id', $cover_id );
		$dependent_events = get_posts( array( 'post_type' => MI_Event_Post_Type::EVENT_TYPE, 'post_status' => array( 'publish', 'draft', 'private' ), 'numberposts' => -1, 'fields' => 'ids', 'meta_key' => '_mi_activity_id', 'meta_value' => $group_id ) );
		foreach ( $dependent_events as $event_id ) update_post_meta( $event_id, '_mi_needs_republish', '1' );
		if ( isset( $sender_warning ) ) return self::redirect_group_result( 'Gruppo salvato. ' . $sender_warning, true, $group_id );
		return self::redirect_group_result( 'create_group' === $action ? 'Gruppo creato. Ora è disponibile nella creazione degli eventi.' : 'Gruppo aggiornato.', false, $group_id );
	}

	private static function handle_operator_action( $action ) {
		if ( ! is_user_logged_in() || ! self::can_manage_module_users() ) wp_die( 'Solo un amministratore o un Gestore iscrizioni può gestire gli operatori.', 403 );
		check_admin_referer( 'mi_portal_manage_operators', 'mi_portal_nonce' );
		$roles = self::operator_roles();
		$role = sanitize_key( wp_unslash( $_POST['operator_role'] ?? '' ) );
		if ( ! isset( $roles[ $role ] ) ) return self::redirect_portal_result( 'Ruolo non valido.', true, 'operators' );
		$password = (string) wp_unslash( $_POST['operator_password'] ?? '' );
		$groups = isset( $_POST['operator_groups'] ) ? array_values( array_unique( array_filter( array_map( 'absint', (array) wp_unslash( $_POST['operator_groups'] ) ) ) ) ) : array();
		$events = isset( $_POST['operator_events'] ) ? array_values( array_unique( array_filter( array_map( 'absint', (array) wp_unslash( $_POST['operator_events'] ) ) ) ) ) : array();
		$groups = array_values( array_filter( $groups, static function ( $group_id ) { return MI_Event_Post_Type::GROUP_TYPE === get_post_type( $group_id ); } ) );
		$events = array_values( array_filter( $events, static function ( $event_id ) { return MI_Event_Post_Type::EVENT_TYPE === get_post_type( $event_id ); } ) );
		if ( 'mi_group_manager' === $role && ! $groups ) return self::redirect_portal_result( 'Assegna almeno un gruppo al Gestore gruppo.', true, 'operators' );
		if ( 'mi_assigned_event_manager' === $role && ! $events ) return self::redirect_portal_result( 'Assegna almeno un evento al Gestore evento.', true, 'operators' );
		if ( 'create_operator' === $action ) {
			$username = sanitize_user( wp_unslash( $_POST['operator_username'] ?? '' ), true );
			$email = sanitize_email( wp_unslash( $_POST['operator_email'] ?? '' ) );
			$name = mb_substr( sanitize_text_field( wp_unslash( $_POST['operator_name'] ?? '' ) ), 0, 120 );
			if ( ! $username || ! is_email( $email ) ) return self::redirect_portal_result( 'Indica un codice utente e un indirizzo email validi.', true, 'operators' );
			if ( strlen( $password ) < 12 ) return self::redirect_portal_result( 'La parola d’accesso deve contenere almeno 12 caratteri.', true, 'operators' );
			$user_id = wp_insert_user( array( 'user_login' => $username, 'user_email' => $email, 'display_name' => $name ?: $username, 'user_pass' => $password, 'role' => $role ) );
			if ( is_wp_error( $user_id ) ) return self::redirect_portal_result( $user_id->get_error_message(), true, 'operators' );
			self::save_operator_scope( $user_id, $role, $groups, $events );
			delete_user_meta( $user_id, '_mi_access_suspended' );
			return self::redirect_portal_result( 'Operatore creato. La parola d’accesso non viene mostrata né inviata per email.', false, 'operators' );
		}
		$user_id = absint( $_POST['operator_id'] ?? 0 );
		$user = get_user_by( 'id', $user_id );
		if ( ! self::editable_operator( $user, $roles ) ) return self::redirect_portal_result( 'Operatore non modificabile.', true, 'operators' );
		$update = array( 'ID' => $user_id, 'role' => $role );
		$email = sanitize_email( wp_unslash( $_POST['operator_email'] ?? '' ) );
		$name = mb_substr( sanitize_text_field( wp_unslash( $_POST['operator_name'] ?? '' ) ), 0, 120 );
		if ( ! is_email( $email ) ) return self::redirect_portal_result( 'Indirizzo email non valido.', true, 'operators' );
		$update['user_email'] = $email;
		$update['display_name'] = $name ?: $user->user_login;
		if ( '' !== $password ) {
			if ( strlen( $password ) < 12 ) return self::redirect_portal_result( 'La nuova parola d’accesso deve contenere almeno 12 caratteri.', true, 'operators' );
			$update['user_pass'] = $password;
		}
		$result = wp_update_user( $update );
		if ( is_wp_error( $result ) ) return self::redirect_portal_result( $result->get_error_message(), true, 'operators' );
		self::save_operator_scope( $user_id, $role, $groups, $events );
		if ( ! empty( $_POST['operator_suspended'] ) ) update_user_meta( $user_id, '_mi_access_suspended', '1' ); else delete_user_meta( $user_id, '_mi_access_suspended' );
		return self::redirect_portal_result( 'Operatore aggiornato.', false, 'operators' );
	}
}

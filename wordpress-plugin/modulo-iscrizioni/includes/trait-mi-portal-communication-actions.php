<?php

defined( 'ABSPATH' ) || exit;

/** Methods retain the scope of the hosting class. */
trait MI_Portal_Communication_Actions {
	private static function handle_communication_action() {
		if ( ! self::can_manage_communications() ) wp_die( 'Accesso non consentito.', 403 );
		check_admin_referer( 'mi_portal_prepare_communication', 'mi_portal_nonce' );
		$token = sanitize_key( $_POST['communication_token'] ?? '' );
		$draft = $token ? get_transient( 'mi_comm_' . get_current_user_id() . '_' . $token ) : false;
		if ( $token && ( ! is_array( $draft ) || $draft['mode'] !== MI_Spedizione_Email::modalita() ) ) return self::redirect_portal_result( 'Anteprima scaduta o modalità cambiata. Prepara nuovamente la comunicazione.', true, 'communications' );
		$input = $token ? $draft : wp_unslash( $_POST );
		$event_id = absint( $input['event_id'] ?? 0 );
		if ( ! $event_id || ! MI_Access::can_access_event( $event_id ) ) wp_die( 'Evento non accessibile.', 403 );
		$template = strtoupper( sanitize_key( $input['template_type'] ?? '' ) );
		$custom_types = self::custom_communication_types();
		$allowed_templates = array_merge( array( 'PRE_DEPARTURE_REMINDER', 'BALANCE_REMINDER', 'PARTICIPATION_CANCELLATION_REMINDER', 'SIMILAR_EVENTS_INVITE', 'TRAVEL_DRIVER_SUMMARY' ), array_keys( $custom_types ) );
		if ( ! in_array( $template, $allowed_templates, true ) ) return self::redirect_portal_result( 'Tipo di comunicazione non valido.', true, 'communications' );
		$message = mb_substr( sanitize_textarea_field( $input['message'] ?? '' ), 0, 4000 );
		if ( '' === trim( $message ) && ! in_array( $template, array( 'BALANCE_REMINDER', 'PARTICIPATION_CANCELLATION_REMINDER', 'TRAVEL_DRIVER_SUMMARY' ), true ) ) return self::redirect_portal_result( 'Inserisci il messaggio.', true, 'communications' );
		if ( '' === trim( $message ) ) $message = MI_Modello_Email::default_communication_message( $template );
		$driver_summary = 'TRAVEL_DRIVER_SUMMARY' === $template;
		if ( $driver_summary && empty( MI_Travel::config( $event_id )['enabled'] ) ) return self::redirect_portal_result( 'Questo evento non prevede passaggi condivisi.', true, 'communications' );
		try { $drivers = $driver_summary ? MI_Travel::driver_registrations( $event_id ) : array(); }
		catch ( Throwable $error ) { return self::redirect_portal_result( 'Riepiloghi dei passaggi non disponibili. Riprova.', true, 'communications' ); }
		global $wpdb;
		$communication_status = in_array( $template, array( 'BALANCE_REMINDER', 'PRE_DEPARTURE_REMINDER', 'SIMILAR_EVENTS_INVITE' ), true ) ? "status IN ('CONFIRMED','PENDING_PAYMENT')" : ( 'PARTICIPATION_CANCELLATION_REMINDER' === $template ? "status IN ('CONFIRMED','PENDING_PAYMENT','TRAVEL_PENDING','WAITLISTED','WAITLIST_OFFERED')" : "status IN ('CONFIRMED','PENDING_PAYMENT','TRAVEL_PENDING')" );
		$invite = 'SIMILAR_EVENTS_INVITE' === $template;
		$recipient_source = $invite && 'group' === (string) ( $input['recipient_source'] ?? $input['future_only'] ?? '' ) ? 'group' : 'event';
		if ( 'group' === (string) ( $input['recipient_source'] ?? $input['future_only'] ?? '' ) && ! $invite ) return self::redirect_portal_result( 'I contatti del gruppo possono ricevere soltanto inviti per eventi simili.', true, 'communications' );
		$future_only = ! $driver_summary && ( ( $invite && 'event' === $recipient_source ) || ( ! $invite && ! empty( $input['future_only'] ) ) );
		$subject = mb_substr( sanitize_text_field( $input['subject'] ?? '' ), 0, 180 );
		if ( $invite && '' === $subject ) $subject = 'Un nuovo appuntamento dopo ' . get_the_title( $event_id );
		if ( $future_only ) $communication_status .= ' AND ' . MI_Spedizione_Email::future_events_condition();
		if ( 'group' === $recipient_source ) {
			$group_id = absint( get_post_meta( $event_id, '_mi_activity_id', true ) );
			$group_contacts = MI_Group_Contacts::snapshot( $group_id );
			if ( is_wp_error( $group_contacts ) ) return self::redirect_portal_result( 'Contatti del gruppo non disponibili. Nessun invio preparato.', true, 'communications' );
			$rows = array_values( array_filter( $group_contacts['contacts'], static function ( $contact ) { return is_email( trim( (string) $contact['email'] ) ); } ) );
		} else {
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id,order_code,buyer_email,total_cents,economic_mode FROM {$wpdb->prefix}mi_registrations WHERE event_id=%d AND {$communication_status} AND capacity_released_at IS NULL ORDER BY id LIMIT 1001", $event_id ), ARRAY_A );
		}
		if ( $wpdb->last_error || ! is_array( $rows ) ) return self::redirect_portal_result( 'Destinatari non disponibili. Nessun invio preparato.', true, 'communications' );
		if ( count( $rows ) > 1000 ) return self::redirect_portal_result( 'Oltre 1000 destinatari: invio non disponibile da questa schermata.', true, 'communications' );
		if ( $driver_summary ) $rows = array_values( array_filter( $rows, static function ( $row ) use ( $drivers ) { return isset( $drivers[(int) $row['id']] ); } ) );
		$recipients = array(); $sample_recipients = array(); $excluded = 0;
		$invite_contacts = array();
		if ( $invite && 'event' === $recipient_source ) {
			$contacts = MI_Group_Contacts::snapshot( absint( get_post_meta( $event_id, '_mi_activity_id', true ) ) );
			if ( is_wp_error( $contacts ) ) return self::redirect_portal_result( 'Contatti del gruppo non disponibili.', true, 'communications' );
			foreach ( $contacts['contacts'] as $contact ) $invite_contacts[strtolower( trim( $contact['email'] ) )] = true;
		}
		try { $positions = ( $driver_summary || 'group' === $recipient_source ) ? array() : MI_Payment_Ledger::positions( $rows ); }
		catch ( Throwable $error ) { return self::redirect_portal_result( 'Saldo non disponibile. Nessuna comunicazione preparata.', true, 'communications' ); }
		foreach ( $rows as $row ) {
			if ( 'group' === $recipient_source ) {
				$recipient = array( 'group_contact_id' => absint( $row['id'] ) );
				$sample_recipients[] = $recipient;
				$recipients[] = $recipient;
				continue;
			}
			if ( $invite && 'event' === $recipient_source && ! isset( $invite_contacts[strtolower( trim( $row['buyer_email'] ) )] ) ) {
				$excluded++;
				continue;
			}
			$position = $driver_summary ? array( 'managed' => false, 'effective_paid' => 0, 'effective_balance' => 0 ) : $positions[$row['id']]; if ( 'BALANCE_REMINDER' === $template && ( ! $position['managed'] || $position['effective_balance'] < 1 ) ) continue;
			$recipient = array( 'order_code' => $row['order_code'], 'paid_cents' => $position['effective_paid'], 'balance_cents' => $position['managed'] ? $position['effective_balance'] : 0 );
			$sample_recipients[] = $recipient;
			if ( ! is_email( trim( (string) $row['buyer_email'] ) ) ) { $excluded++; continue; }
			$recipients[] = $recipient;
		}
		$recipient_codes = array_fill_keys( array_column( $recipients, 'order_code' ), true );
		$fingerprint = hash( 'sha256', wp_json_encode( array( get_post_status( $event_id ), $rows, $recipients, $drivers ) ) );
		if ( ! $token ) {
			if ( ! $sample_recipients ) return self::redirect_portal_result( $excluded ? 'Nessun contatto attivo. Iscrizioni escluse: ' . $excluded : 'Nessun destinatario corrisponde ai criteri.', true, 'communications' );
			if ( ! in_array( $template, array( 'BALANCE_REMINDER', 'PARTICIPATION_CANCELLATION_REMINDER', 'TRAVEL_DRIVER_SUMMARY' ), true ) && ! trim( $message ) ) return self::redirect_portal_result( 'Inserisci il messaggio.', true, 'communications' );
			$token = strtolower( wp_generate_password( 32, false, false ) );
			if ( 'group' === $recipient_source ) {
				$preview_emails = array_column( $rows, 'email' );
			} else {
				$matching_rows = array_filter( $rows, static function ( $row ) use ( $recipient_codes ) { return isset( $recipient_codes[$row['order_code']] ); } );
				$preview_emails = array_values( array_unique( array_column( $matching_rows, 'buyer_email' ) ) );
			}
			set_transient( 'mi_comm_' . get_current_user_id() . '_' . $token, array( 'event_id' => $event_id, 'template_type' => $template, 'message' => $message, 'future_only' => $future_only, 'recipient_source' => $recipient_source, 'subject' => $subject, 'mode' => MI_Spedizione_Email::modalita(), 'fingerprint' => $fingerprint, 'count' => $invite ? count( array_unique( array_map( 'strtolower', $preview_emails ) ) ) : count( $recipients ), 'driver_orders' => $driver_summary ? array_column( $sample_recipients, 'order_code' ) : array(), 'recipient_options' => $future_only ? array_column( array_filter( $rows, static function ( $row ) use ( $recipient_codes ) { return isset( $recipient_codes[$row['order_code']] ); } ), 'buyer_email', 'order_code' ) : array(), 'excluded' => $excluded, 'emails' => $preview_emails ), 30 * MINUTE_IN_SECONDS );
			wp_safe_redirect( add_query_arg( array( 'mi_portal_view' => 'communications', 'mi_comm_preview' => $token ), self::base_url() ) );
			exit;
		}
		if ( ! hash_equals( $draft['fingerprint'], $fingerprint ) ) return self::redirect_portal_result( 'Destinatari o saldi cambiati. Prepara una nuova anteprima prima di inviare.', true, 'communications' );
		if ( ! empty( $_POST['communication_test'] ) ) {
			$test_recipient = sanitize_email( wp_unslash( $_POST['communication_test_recipient'] ?? '' ) );
			if ( ! is_email( $test_recipient ) ) return self::redirect_communication_preview( $token, 'Inserisci un indirizzo valido per l’email di prova.', true );
			$test_request = sanitize_key( wp_unslash( $_POST['communication_test_request'] ?? '' ) );
			if ( ! preg_match( '/^[a-f0-9]{32}$/D', $test_request ) ) return self::redirect_communication_preview( $token, 'Aggiorna la pagina prima di ripetere la prova.', true );
			$draft['test_recipient'] = $test_recipient;
			set_transient( 'mi_comm_' . get_current_user_id() . '_' . $token, $draft, 30 * MINUTE_IN_SECONDS );
			$result = MI_Email_Jobs::enqueue( array(
				'communication_id' => 'portal-test-' . get_current_user_id() . '-' . $token . '-' . hash( 'sha256', $test_request . '|' . strtolower( $test_recipient ) ),
				'event_id' => $event_id, 'template_type' => $template, 'message' => $message, 'future_only' => $future_only, 'group_contacts' => 'group' === $recipient_source, 'invite_from_event' => $invite && 'event' === $recipient_source, 'group_id' => $invite || 'group' === $recipient_source ? absint( get_post_meta( $event_id, '_mi_activity_id', true ) ) : 0, 'subject' => $subject,
				'allow_operational' => false, 'test_only' => true, 'test_recipient' => $test_recipient,
				'recipients' => array_slice( $sample_recipients, 0, 1 ),
			) );
			if ( is_wp_error( $result ) ) return self::redirect_communication_preview( $token, $result->get_error_message(), true );
			$draft['test_job'] = $result['job_id'];
			set_transient( 'mi_comm_' . get_current_user_id() . '_' . $token, $draft, 30 * MINUTE_IN_SECONDS );
			return self::redirect_communication_preview( $token, 'Prova salvata. Preparazione e invio proseguono in background verso ' . $test_recipient . '.' );
		}
		if ( ! empty( $draft['recipient_options'] ) && empty( $_POST['selection_complete'] ) ) return self::redirect_communication_preview( $token, 'Selezione incompleta. Riduci il numero di esclusioni e riprova.', true );
		if ( $future_only && ! empty( $_POST['omit_orders'] ) ) {
			$omit = array_fill_keys( array_map( 'sanitize_text_field', (array) wp_unslash( $_POST['omit_orders'] ) ), true );
			$recipients = array_values( array_filter( $recipients, static function ( $row ) use ( $omit ) { return ! isset( $omit[$row['order_code']] ); } ) );
			if ( ! $recipients ) return self::redirect_communication_preview( $token, 'Tutte le iscrizioni sono state escluse. Seleziona almeno un destinatario.', true );
		}
		if ( ! $recipients ) return self::redirect_portal_result( 'Nessun recapito email valido. Puoi inviare una prova oppure completare i recapiti delle iscrizioni.', true, 'communications' );
		$start_at = 0;
		$schedule = sanitize_text_field( wp_unslash( $_POST['communication_start'] ?? '' ) );
		if ( '' !== $schedule ) {
			if ( ! preg_match( '/^[0-9]{4}-/', $schedule ) ) return self::redirect_communication_preview( $token, 'Inserisci un anno di quattro cifre.', true );
			$date = DateTimeImmutable::createFromFormat( '!Y-m-d\TH:i', $schedule, new DateTimeZone( 'Europe/Rome' ) );
			if ( ! $date || $date->format( 'Y-m-d\TH:i' ) !== $schedule || $date->getTimestamp() <= time() || 'OPERATIVO' !== $draft['mode'] || 'publish' !== get_post_status( $event_id ) ) return self::redirect_communication_preview( $token, 'Per programmare l’invio scegli una data e un’ora future in modalità operativa.', true );
			$start_at = $date->getTimestamp();
		}
		$result = MI_Email_Jobs::enqueue( array(
			'communication_id' => 'portal-' . get_current_user_id() . '-' . $token,
			'event_id' => $event_id, 'template_type' => $template, 'message' => $message, 'future_only' => $future_only, 'group_contacts' => 'group' === $recipient_source, 'invite_from_event' => $invite && 'event' === $recipient_source, 'group_id' => $invite || 'group' === $recipient_source ? absint( get_post_meta( $event_id, '_mi_activity_id', true ) ) : 0, 'subject' => $subject,
			'allow_operational' => true, 'recipients' => $recipients, 'start_at' => $start_at,
		) );
		if ( is_wp_error( $result ) ) return self::redirect_communication_preview( $token, $result->get_error_message(), true );
		delete_transient( 'mi_comm_' . get_current_user_id() . '_' . $token );
		if ( ! empty( $result['start_at'] ) ) return self::redirect_portal_result( 'Invio programmato per ' . wp_date( 'd/m/Y H:i', $result['start_at'], new DateTimeZone( 'Europe/Rome' ) ) . '.', false, 'communications' );
		$test_queued = 'PROVA' === ( $result['mode'] ?? '' ) && 'TEST_PENDING' === MI_Spedizione_Email::stato_nuova_email( array( 'attivo' => true ) );
		$delivery_notice = $test_queued ? ' Invio previsto esclusivamente all’indirizzo configurato per i test, non ai destinatari reali.' : ( 'OPERATIVO' === ( $result['mode'] ?? '' ) ? ' Invio ai destinatari reali inserito in coda.' : ' Comunicazioni preparate senza invio.' );
		wp_safe_redirect( add_query_arg( array( 'mi_portal_view' => 'communications', 'mi_comm_job' => $result['job_id'], 'mi_portal_message' => 'Richiesta salvata per ' . absint( $result['count'] ) . ' destinatari. Preparazione e invio proseguono in background.' . $delivery_notice ), self::base_url() ) );
		exit;
	}

	private static function handle_communication_type_action( $action ) {
		if ( ! is_user_logged_in() || MI_Access::is_suspended() || ( ! current_user_can( 'mi_manage_all_events' ) && ! current_user_can( 'manage_options' ) ) ) wp_die( 'Solo un Gestore iscrizioni può modificare i tipi di comunicazione.', 403 );
		check_admin_referer( 'mi_portal_manage_communication_types', 'mi_portal_nonce' );
		$types = self::custom_communication_types();
		if ( 'add_communication_type' === $action ) {
			$label = mb_substr( sanitize_text_field( wp_unslash( $_POST['communication_type_label'] ?? '' ) ), 0, 80 );
			if ( ! $label ) return self::redirect_portal_result( 'Indica il nome del nuovo tipo di comunicazione.', true, 'communications' );
			$base = strtoupper( str_replace( '-', '_', sanitize_title( $label ) ) );
			$base = preg_replace( '/[^A-Z0-9_]/', '', $base );
			$code = 'CUSTOM_' . substr( $base ?: 'MESSAGGIO', 0, 24 );
			foreach ( $types as $existing_label ) if ( mb_strtolower( $existing_label ) === mb_strtolower( $label ) ) return self::redirect_portal_result( 'Esiste già un tipo di comunicazione con questo nome.', true, 'communications' );
			for ( $suffix = 0; isset( $types[$code] ); $suffix++ ) $code = 'CUSTOM_' . substr( $base ?: 'MESSAGGIO', 0, 17 ) . '_' . substr( hash( 'sha256', $label . '|' . $suffix ), 0, 6 );
			$types[ $code ] = $label;
			update_option( self::CUSTOM_COMMUNICATION_TYPES_OPTION, $types, false );
			return self::redirect_portal_result( 'Nuovo tipo di comunicazione salvato.', false, 'communications' );
		}
		$code = strtoupper( sanitize_key( wp_unslash( $_POST['communication_type_code'] ?? '' ) ) );
		if ( ! isset( $types[ $code ] ) ) return self::redirect_portal_result( 'Il tipo personalizzato non esiste.', true, 'communications' );
		unset( $types[ $code ] );
		update_option( self::CUSTOM_COMMUNICATION_TYPES_OPTION, $types, false );
		return self::redirect_portal_result( 'Tipo di comunicazione eliminato. Le comunicazioni storiche restano conservate.', false, 'communications' );
	}

	private static function custom_communication_types() {
		$stored = get_option( self::CUSTOM_COMMUNICATION_TYPES_OPTION, array() );
		$types = array();
		foreach ( is_array( $stored ) ? $stored : array() as $code => $label ) {
			$code = strtoupper( sanitize_key( (string) $code ) );
			$label = mb_substr( sanitize_text_field( (string) $label ), 0, 80 );
			if ( preg_match( '/^CUSTOM_[A-Z0-9_]{1,24}$/', $code ) && $label ) $types[ $code ] = $label;
		}
		return $types;
	}

	private static function driver_summary_preview( array $draft ) {
		global $wpdb;
		$event_id = (int) $draft['event_id'];
		$drivers = MI_Travel::driver_registrations( $event_id );
		// Le bozze precedenti alla memorizzazione degli ordini includevano tutti i conducenti.
		$orders = $draft['driver_orders'] ?? array_map( static function ( $people ) { return $people[0]['order_code']; }, array_values( $drivers ) );
		if ( ! $orders || ! $drivers ) return array();
		$placeholders = implode( ',', array_fill( 0, count( $orders ), '%s' ) );
		$args = array_merge( array( $event_id ), array_values( $orders ) );
		$registrations = $wpdb->get_results( $wpdb->prepare( "SELECT id,order_code,buyer_first_name,buyer_last_name FROM {$wpdb->prefix}mi_registrations WHERE event_id=%d AND order_code IN ({$placeholders}) ORDER BY id LIMIT 1000", $args ), ARRAY_A );
		if ( $wpdb->last_error || ! is_array( $registrations ) ) throw new RuntimeException( 'Prenotazioni non disponibili.' );
		$cards = array();
		foreach ( $registrations as $registration ) {
			if ( ! isset( $drivers[(int) $registration['id']] ) ) continue;
			$values = array(
				'{{evento.titolo}}' => get_the_title( $event_id ),
				'{{sottoscrittore.nome_completo}}' => trim( ( $registration['buyer_first_name'] ?? '' ) . ' ' . ( $registration['buyer_last_name'] ?? '' ) ),
			);
			$snapshot = MI_Modello_Email::crea_istantanea_operativa( $event_id, $values, 'TRAVEL_DRIVER_SUMMARY', $draft['message'], '' );
			$snapshot = MI_Travel::booking_cards( $snapshot, array( 'id' => $event_id, 'travel' => MI_Travel::config( $event_id ) ), (int) $registration['id'], true, false, false );
			$cards[] = $snapshot['html'];
		}
		return $cards;
	}
}

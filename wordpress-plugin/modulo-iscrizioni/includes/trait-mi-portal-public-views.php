<?php

defined( 'ABSPATH' ) || exit;

/** Methods retain the scope of the hosting class. */
trait MI_Portal_Public_Views {
	private static function cancellation_result_view() {
		$success = 'success' === sanitize_key( wp_unslash( $_GET['mi_cancel_result'] ?? '' ) );
		$title = $success ? 'Partecipazione annullata' : 'Richiesta non completata';
		$message = $success
			? 'L’annullamento della partecipazione è stato registrato.'
			: 'Non è stato possibile annullare la partecipazione. Contatta la segreteria se hai bisogno di assistenza.';
		$class = $success ? 'mi-portal-notice mi-portal-success' : 'mi-portal-notice mi-portal-error';
		return require dirname( __DIR__ ) . '/templates/portal-cancellation-result.php';
	}

	private static function group_contact_unsubscribe_view() {
		$token = sanitize_text_field( wp_unslash( $_GET['mi_group_unsubscribe'] ?? '' ) );
		$contact = MI_Group_Contacts::revocation_preview( $token );
		return require dirname( __DIR__ ) . '/templates/portal-unsubscribe.php';
	}

	private static function group_contact_unsubscribe_result_view() {
		$result = sanitize_key( wp_unslash( $_GET['mi_group_unsubscribe_result'] ?? '' ) );
		$messages = array(
			'revoked' => array( 'success', 'Consenso revocato', 'La revoca è stata registrata per il gruppo e il foglio contatti è stato aggiornato. Non riceverai altri inviti a eventi simili da questo gruppo.' ),
			'revoked_pending' => array( 'success', 'Consenso revocato', 'La revoca è registrata nel database. L’aggiornamento del foglio contatti è in attesa e verrà ritentato automaticamente.' ),
			'inactive' => array( 'success', 'Nessun consenso attivo', 'Il link non è più attivo: il consenso risulta già revocato oppure il collegamento non è valido.' ),
			'error' => array( 'error', 'Richiesta non completata', 'Non è stato possibile completare la revoca. Riprova dal collegamento ricevuto o contatta il gruppo.' ),
		);
		$message = $messages[ $result ] ?? $messages['error'];
		return require dirname( __DIR__ ) . '/templates/portal-unsubscribe-result.php';
	}

	private static function public_status_view() {
		$balance_view = 'balance' === ( $_GET['mi_status'] ?? '' );
		$event_id = absint( $_GET['evento'] ?? 0 );
		$order_code = sanitize_text_field( wp_unslash( $_GET['ordine'] ?? '' ) );
		$token = sanitize_text_field( wp_unslash( $_GET['token'] ?? '' ) );
		$first_name = '';
		$last_name = '';
		$result = null;
		if ( $event_id && $order_code && $token ) {
			$result = MI_Registration_Service::public_status( $order_code, '', $token, $event_id );
		} elseif ( 'POST' === strtoupper( $_SERVER['REQUEST_METHOD'] ?? '' ) && 'public_status_lookup' === sanitize_key( wp_unslash( $_POST['mi_portal_action'] ?? '' ) ) ) {
			$nonce = sanitize_text_field( wp_unslash( $_POST['mi_status_nonce'] ?? '' ) );
			$address = MI_Registration_Service::client_ip();
			$rate_key = 'mi_status_rate_' . substr( hash_hmac( 'sha256', $address, wp_salt( 'nonce' ) ), 0, 32 );
			if ( ! wp_verify_nonce( $nonce, 'mi_public_status' ) || ! MI_Rate_Window::consume( $rate_key, 15 * MINUTE_IN_SECONDS, 10 ) ) {
				$result = new WP_Error( 'mi_status_unavailable', 'Non è stato possibile verificare l’iscrizione. Riprova più tardi.' );
			} else {
				$first_name = sanitize_text_field( wp_unslash( $_POST['first_name'] ?? '' ) );
				$last_name = sanitize_text_field( wp_unslash( $_POST['last_name'] ?? '' ) );
				$result = MI_Registration_Service::public_status_by_name( $event_id, $first_name, $last_name );
			}
		}
		if ( is_array( $result ) ) $event_id = (int) ( $result['event_id'] ?? $event_id );
		$hide_amounts = is_array( $result ) && $event_id && '1' === get_post_meta( $event_id, '_mi_balance_phone_check', true );
		$free_result = is_array( $result ) && ! empty( $result['is_free'] );
		$payment_config = is_array( $result ) && ! $free_result ? MI_Public_Balance::payment_config( (int) ( $result['event_id'] ?? $event_id ) ) : array();

		$payment_causale = is_array( $result ) ? MI_Payment_Reference::single( $result['order_code'] ?? '', $result['next_payment_stage'] ?? 'full' ) : '';
		$payment_methods = is_array( $result ) ? (array) ( $result['payment_methods'] ?? array() ) : array();
		$pending_amount = ! empty( $result['balance_pending'] ) || ! empty( $result['amount_unknown'] );
		$payment_due = is_array( $result ) && ! $pending_amount && ! $free_result && ! $hide_amounts && ! empty( $result['collectible'] ) && (int) ( $result['balance_cents'] ?? 0 ) > 0;
		$booking_status = is_array( $result ) ? (string) ( $result['status'] ?? '' ) : '';
		$primary_status = $booking_status;
		if ( $hide_amounts && is_array( $result ) && ! empty( $result['collectible'] ) ) $primary_status = 'Iscrizione trovata';
		elseif ( $pending_amount ) $primary_status = $result['payment_status'];
		elseif ( $payment_due ) $primary_status = 'Pagamento da completare';
		elseif ( is_array( $result ) && ! $free_result && ! $hide_amounts && ! empty( $result['collectible'] ) ) $primary_status = 'Pagamento completato';
		$primary_status_class = $payment_due ? 'is-warning' : ( in_array( $primary_status, array( 'Confermata', 'Pagamento completato' ), true ) ? 'is-success' : ( 'Iscrizione trovata' === $primary_status ? 'is-info' : 'is-neutral' ) );
		$show_booking_status = $payment_due && 'Confermata' === $booking_status;
		return require dirname( __DIR__ ) . '/templates/portal-status.php';
	}

	private static function waitlist_offer_view() {
		$registration_id = absint( $_GET['mi_waitlist_offer'] ?? 0 );
		$result_code = sanitize_key( wp_unslash( $_GET['mi_waitlist_result'] ?? '' ) );
		if ( $result_code ) {
			$messages = array(
				'accepted' => array( 'Posto accettato', 'L’iscrizione è stata aggiornata. Riceverai un’email con la conferma e, se previsti, i dati per il pagamento.' ),
				'together' => array( 'Attesa di due posti confermata', 'Entrambi restate in lista con la priorità originaria. Riceverete una nuova proposta quando saranno disponibili due posti compatibili.' ),
				'declined' => array( 'Rinuncia registrata', 'I posti sono stati liberati e proposti alla richiesta successiva.' ),
				'expired'  => array( 'Proposta scaduta', 'Il termine era trascorso e i posti sono stati proposti alla richiesta successiva.' ),
				'error'    => array( 'Scelta non registrata', 'Il collegamento non è valido, è scaduto oppure è già stato utilizzato.' ),
			);
			$message = $messages[ $result_code ] ?? $messages['error'];
			return require dirname( __DIR__ ) . '/templates/portal-waitlist-result.php';
		}
		$token = sanitize_text_field( wp_unslash( $_GET['mi_waitlist_token'] ?? '' ) );
		$offer = MI_Registration_Service::waitlist_offer_from_token( $registration_id, $token );
		return require dirname( __DIR__ ) . '/templates/portal-waitlist.php';
	}

	/** Percorso dimostrativo senza identificativi, token o scritture di prenotazioni. */
	private static function cancellation_demo_view() {
		$done = 'done' === sanitize_key( wp_unslash( $_GET['mi_cancel_demo'] ?? '' ) );
		return require dirname( __DIR__ ) . '/templates/portal-cancellation-demo.php';
	}

	private static function cancellation_view() {
		$participant_id = absint( $_GET['mi_cancel_participant'] ?? 0 );
		$token = sanitize_text_field( wp_unslash( $_GET['mi_cancel_token'] ?? '' ) );
		$participant = MI_Registration_Service::participant_from_token( $participant_id, $token );
		if ( ! is_wp_error( $participant ) && 'CANCELLED' !== $participant['status'] ) {
			$is_free = self::is_free_configuration( array( 'pricing_mode' => get_post_meta( (int) $participant['event_id'], '_mi_pricing_mode', true ) ) );
			$participant_name = trim( $participant['first_name'] . ' ' . $participant['last_name'] );
		}
		return require dirname( __DIR__ ) . '/templates/portal-cancellation.php';
	}

	private static function login_view() {
		$errore = ! empty( $_GET['mi_errore_accesso'] );
		$attesa = ! empty( $_GET['mi_accesso_in_attesa'] );
		ob_start(); require __DIR__ . '/../templates/portal-login.php'; return ob_get_clean();
	}

	/** Autentica esclusivamente nella pagina autonoma della Segreteria, senza passare da wp-login.php. */
	private static function gestisci_accesso_portale() {
		// Il nonce consente l'accesso anche da una pagina che contiene lo shortcode del portale.
		if ( is_user_logged_in() ) {
			wp_safe_redirect( self::base_url() );
			exit;
		}
		check_admin_referer( 'mi_accesso_portale', 'mi_portal_nonce' );
		$nome_utente = sanitize_user( wp_unslash( $_POST['mi_nome_utente'] ?? '' ), true );
		$parola_accesso = (string) wp_unslash( $_POST['mi_parola_accesso'] ?? '' );
		$ricordami = ! empty( $_POST['mi_ricordami'] );
		$chiave_limite = self::chiave_limite_accesso( $nome_utente );
		$limiti = array( $chiave_limite => 5 );
		$ip_key = self::login_window_key( 'ip|' . MI_Registration_Service::client_ip() );
		$account_key = self::login_window_key( 'utente|' . strtolower( $nome_utente ) );
		$limiti[ $ip_key ] = 60;
		$limiti[ $account_key ] = 20;
		// La pressione sull'account riduce i tentativi consentiti alla singola coppia.
		$pair_limit = (int) get_transient( $account_key ) >= $limiti[ $account_key ] ? 1 : $limiti[ $chiave_limite ];
		if ( (int) get_transient( $chiave_limite ) >= $pair_limit || (int) get_transient( $ip_key ) >= $limiti[ $ip_key ] ) return self::reindirizza_errore_accesso( true );
		if ( ! $nome_utente || '' === $parola_accesso ) return self::registra_errore_accesso( $limiti );

		$utente = wp_signon(
			array(
				'user_login'    => $nome_utente,
				'user_password' => $parola_accesso,
				'remember'      => $ricordami,
			),
			is_ssl()
		);
		$parola_accesso = '';
		if ( is_wp_error( $utente ) ) return self::registra_errore_accesso( $limiti );
		if ( ! user_can( $utente, 'mi_portal_access' ) && ! user_can( $utente, 'manage_options' ) ) {
			wp_clear_auth_cookie();
			return self::registra_errore_accesso( $limiti );
		}
		delete_transient( $chiave_limite );
		wp_safe_redirect( self::base_url() );
		exit;
	}

	private static function chiave_limite_accesso( $nome_utente ) {
		$indirizzo = MI_Registration_Service::client_ip();
		$impronta = hash_hmac( 'sha256', strtolower( (string) $nome_utente ) . '|' . $indirizzo, wp_salt( 'auth' ) );
		return 'mi_accesso_' . substr( $impronta, 0, 32 );
	}

	private static function login_window_key( $identity ) {
		$base = 'mi_login_' . substr( hash_hmac( 'sha256', $identity, wp_salt( 'auth' ) ), 0, 32 );
		return MI_Rate_Window::key( $base, 15 * MINUTE_IN_SECONDS );
	}

	private static function registra_errore_accesso( $limiti ) {
		global $wpdb;
		foreach ( $limiti as $key => $limit ) {
			$lock = 'mi_login_' . md5( $key );
			if ( 1 !== (int) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 2)', $lock ) ) ) continue;
			try {
				set_transient( $key, min( $limit, (int) get_transient( $key ) + 1 ), 15 * MINUTE_IN_SECONDS );
			} finally {
				$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
			}
		}
		return self::reindirizza_errore_accesso( false );
	}

	private static function reindirizza_errore_accesso( $attesa ) {
		$destinazione = add_query_arg(
			array(
				'mi_errore_accesso'    => '1',
				'mi_accesso_in_attesa' => $attesa ? '1' : false,
			),
			self::base_url()
		);
		wp_safe_redirect( $destinazione );
		exit;
	}
}

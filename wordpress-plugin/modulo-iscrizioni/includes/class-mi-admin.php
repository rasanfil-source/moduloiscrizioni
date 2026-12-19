<?php

defined( 'ABSPATH' ) || exit;
require_once __DIR__ . '/class-mi-organization.php';
require_once __DIR__ . '/class-mi-iban.php';
require_once __DIR__ . '/class-mi-booking-search.php';
require_once __DIR__ . '/class-mi-amount.php';
require_once __DIR__ . '/class-mi-event-limits.php';

final class MI_Admin {
	public static function boot() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_post_mi_archive_event', array( __CLASS__, 'archive_event' ) );
		add_action( 'admin_post_mi_export_registrations', array( __CLASS__, 'export_registrations' ) );
		add_action( 'admin_post_mi_retry_workspace', array( __CLASS__, 'riaccoda_workspace' ) );
		add_action( 'admin_post_mi_export_payments', array( __CLASS__, 'export_payments' ) );
		add_action( 'admin_post_mi_cancel_registration', array( __CLASS__, 'cancel_registration' ) );
		add_action( 'admin_post_mi_seed_demo_registrations', array( __CLASS__, 'seed_demo_registrations' ) );
		add_action( 'admin_post_mi_cancel_demo_registrations', array( __CLASS__, 'cancel_demo_registrations' ) );
		add_action( 'admin_post_mi_save_organization', array( __CLASS__, 'save_organization' ) );
        add_action( 'admin_post_mi_save_payment_settings', array( __CLASS__, 'save_payment_settings' ) );
		add_filter( 'post_row_actions', array( __CLASS__, 'event_row_actions' ), 10, 2 );
		add_filter( 'wp_insert_post_data', array( __CLASS__, 'guard_publication' ), 20, 2 );
		add_action( 'admin_notices', array( __CLASS__, 'publication_notice' ) );
		add_action( 'wp_dashboard_setup', array( __CLASS__, 'dashboard_widget' ) );
	}

	public static function dashboard_widget() {
		if ( ! current_user_can( 'mi_manage_events' ) ) return;
		wp_add_dashboard_widget( 'mi_dashboard_service', 'Servizio moduli iscrizioni', array( __CLASS__, 'render_dashboard_widget' ) );
	}

	public static function render_dashboard_widget() {
		$base = 'edit.php?post_type=' . MI_Event_Post_Type::EVENT_TYPE;
		?>
		<p>Gestisci gli eventi e consulta le iscrizioni dei gruppi che ti sono stati assegnati.</p>
		<p><a class="button button-primary" href="<?php echo esc_url( admin_url( $base ) ); ?>">Apri il servizio moduli</a>
		<?php if ( current_user_can( 'mi_view_registrations' ) ) : ?>
			<a class="button" href="<?php echo esc_url( admin_url( $base . '&page=mi-registrations' ) ); ?>">Vedi le iscrizioni</a>
		<?php endif; ?></p>
		<ul>
			<li><a href="<?php echo esc_url( admin_url( 'post-new.php?post_type=' . MI_Event_Post_Type::EVENT_TYPE ) ); ?>">Crea un nuovo evento</a></li>
			<?php if ( current_user_can( 'mi_view_registrations' ) ) : ?><li><a href="<?php echo esc_url( admin_url( $base . '&page=mi-email-outbox' ) ); ?>">Controlla la coda email</a></li><?php endif; ?>
			<?php if ( current_user_can( 'mi_manage_payments' ) ) : ?><li><a href="<?php echo esc_url( admin_url( $base . '&page=mi-payments' ) ); ?>">Consulta i pagamenti</a></li><?php endif; ?>
		</ul>
		<p><small>Ogni delegato vede esclusivamente i gruppi autorizzati dall’amministratore.</small></p>
		<?php
	}

	public static function menu() {
		add_submenu_page(
			'edit.php?post_type=' . MI_Event_Post_Type::EVENT_TYPE,
			'Iscrizioni',
			'Iscrizioni',
			'mi_view_registrations',
			'mi-registrations',
			array( __CLASS__, 'registrations_page' )
		);
		add_submenu_page(
			'edit.php?post_type=' . MI_Event_Post_Type::EVENT_TYPE,
			'Coda email',
			'Coda email',
			'mi_view_registrations',
			'mi-email-outbox',
			array( __CLASS__, 'outbox_page' )
		);
		add_submenu_page( 'edit.php?post_type=' . MI_Event_Post_Type::EVENT_TYPE, 'Pagamenti', 'Pagamenti', 'mi_view_registrations', 'mi-payments', array( __CLASS__, 'payments_page' ) );
		add_submenu_page( 'edit.php?post_type=' . MI_Event_Post_Type::EVENT_TYPE, 'Dati dimostrativi', 'Dati dimostrativi', 'manage_options', 'mi-demo-data', array( __CLASS__, 'demo_data_page' ) );
		add_submenu_page( 'edit.php?post_type=' . MI_Event_Post_Type::EVENT_TYPE, 'Dati per i pagamenti', 'Dati per i pagamenti', 'manage_options', 'mi-payment-settings', array( __CLASS__, 'payment_settings_page' ) );
	}

	public static function payment_settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) wp_die( esc_html__( 'Accesso non consentito.', 'modulo-iscrizioni' ) );
		$config = MI_Public_Balance::payment_config( 0 );
		$saved = ! empty( $_GET['mi_payment_settings_saved'] );
		$error = sanitize_text_field( wp_unslash( $_GET['mi_payment_settings_error'] ?? '' ) );
		?><div class="wrap"><h1>Organizzazione e pagamenti</h1><p>Questi dati vengono salvati nel database e utilizzati come impostazioni generali per gli eventi a pagamento. Non vengono richiesti né conservati dati delle carte.</p>
		<?php if ( $saved ) : ?><div class="notice notice-success is-dismissible"><p>Impostazioni salvate.</p></div><?php endif; ?>
		<?php if ( $error ) : ?><div class="notice notice-error"><p><?php echo esc_html( $error ); ?></p></div><?php endif; ?>
		<h2>Dati dell’organizzazione</h2>
        <p>Lascia vuoto per usare il valore indicato come esempio. Restano valide le personalizzazioni di gruppo, evento e modello. L’email di segreteria già impostata in Workspace ha precedenza sul contatto generale. Usa come mittente solo un indirizzo autorizzato in Workspace.</p>
        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
            <input type="hidden" name="action" value="mi_save_organization">
            <?php wp_nonce_field( 'mi_save_organization' ); $org = MI_Organization::settings(); ?>
            <table class="form-table" role="presentation">
            <?php foreach ( MI_Organization::fields() as $key => $field ) : ?>
                <tr><th><label for="mi_org_<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $field[0] ); ?></label></th>
                <td><input class="regular-text" id="mi_org_<?php echo esc_attr( $key ); ?>" name="organization[<?php echo esc_attr( $key ); ?>]" type="<?php echo in_array( $key, array( 'email','sender' ), true ) ? 'email' : 'text'; ?>" maxlength="250" placeholder="<?php echo esc_attr( $field[1] ); ?>" value="<?php echo esc_attr( $org[$key] ?? '' ); ?>"></td></tr>
            <?php endforeach; ?>
            </table>
            <?php submit_button( 'Salva dati organizzazione' ); ?>
        </form>
        <h2>Conto e pagamenti</h2>
        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"><input type="hidden" name="action" value="mi_save_payment_settings"><?php wp_nonce_field( 'mi_save_payment_settings' ); ?>
		<table class="form-table" role="presentation"><tr><th><label for="mi_payment_holder">Intestatario del conto</label></th><td><input class="regular-text" id="mi_payment_holder" name="holder" maxlength="160" value="<?php echo esc_attr( $config['holder'] ); ?>" required></td></tr>
		<tr><th><label for="mi_org_cash_place">Luogo predefinito per i contanti</label></th><td><input class="regular-text" id="mi_org_cash_place" name="organization_cash_place" maxlength="180" value="<?php echo esc_attr( MI_Organization::cash_place() ); ?>"><p class="description">Usato quando evento e gruppo non indicano un luogo.</p></td></tr>
        <tr><th><label for="mi_payment_iban">IBAN</label></th><td><input class="regular-text code" id="mi_payment_iban" name="iban" maxlength="34" value="<?php echo esc_attr( $config['iban'] ); ?>" autocomplete="off" required><p class="description">L’IBAN italiano viene salvato senza spazi e in lettere maiuscole.</p></td></tr>
		<tr><th><label for="mi_payment_card_url">Pagina per il pagamento con carta</label></th><td><input class="large-text" type="url" id="mi_payment_card_url" name="card_url" value="<?php echo esc_attr( $config['cardUrl'] ); ?>" placeholder="https://…" required><p class="description">Deve essere un indirizzo HTTPS della pagina esterna ufficiale. Il modulo non acquisisce i dati della carta.</p></td></tr></table>
		<?php submit_button( 'Salva impostazioni' ); ?></form></div><?php
	}

	private static function payment_movement_label( array $row ) {
		if ( 'STORNO' === ( $row['movement_kind'] ?? '' ) ) return 'Storno';
		return 'REFUND' === $row['transaction_kind'] ? 'Rimborso' : 'Versamento';
	}
	private static function payment_installment_label( $kind ) {
		return array( 'DEPOSIT' => 'Caparra', 'BALANCE' => 'Saldo', 'FULL' => 'Quota intera', 'OTHER' => 'Altro' )[$kind] ?? $kind;
	}
	public static function save_organization() {
        if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Accesso non consentito.' );
        check_admin_referer( 'mi_save_organization' );
        $clean = MI_Organization::sanitize( wp_unslash( $_POST['organization'] ?? null ) );
        $url = admin_url( 'edit.php?post_type=' . MI_Event_Post_Type::EVENT_TYPE . '&page=mi-payment-settings' );
        if ( is_wp_error( $clean ) ) {
            $url = add_query_arg( 'mi_payment_settings_error', $clean->get_error_message(), $url );
        } elseif ( $clean !== MI_Organization::settings() && ! update_option( 'mi_organization', $clean, false ) ) {
            $url = add_query_arg( 'mi_payment_settings_error', 'Salvataggio non riuscito.', $url );
        } else {
            $url = add_query_arg( 'mi_payment_settings_saved', '1', $url );
        }
        wp_safe_redirect( $url );
        exit;
    }

    public static function save_payment_settings() {
		if ( ! current_user_can( 'manage_options' ) ) wp_die( esc_html__( 'Accesso non consentito.', 'modulo-iscrizioni' ) );
		check_admin_referer( 'mi_save_payment_settings' );
		$holder = sanitize_text_field( wp_unslash( $_POST['holder'] ?? '' ) );
		$iban = strtoupper( preg_replace( '/\s+/', '', sanitize_text_field( wp_unslash( $_POST['iban'] ?? '' ) ) ) );
		$card_url = esc_url_raw( wp_unslash( $_POST['card_url'] ?? '' ), array( 'https' ) );
		$error = '';
		if ( ! $holder ) $error = 'Inserisci l’intestatario del conto.';
		elseif ( ! MI_IBAN::valid( $iban ) ) $error = 'Inserisci un IBAN italiano valido: controlla anche le cifre e la lettera di controllo.';
		elseif ( ! $card_url || 'https' !== wp_parse_url( $card_url, PHP_URL_SCHEME ) ) $error = 'Inserisci un collegamento HTTPS valido per il pagamento con carta.';
		$url = admin_url( 'edit.php?post_type=' . MI_Event_Post_Type::EVENT_TYPE . '&page=mi-payment-settings' );
		if ( $error ) wp_safe_redirect( add_query_arg( 'mi_payment_settings_error', $error, $url ) );
		else {
			$payment = array( 'holder' => $holder, 'iban' => $iban, 'cardUrl' => $card_url );
			if ( ! self::store_setting( 'mi_public_balance_payment', $payment ) ) {
				$error = 'Dati di pagamento non salvati. Verifica le impostazioni prima di riprovare.';
			} elseif ( isset( $_POST['organization_cash_place'] ) && is_string( $_POST['organization_cash_place'] )
				&& ! self::store_setting( 'mi_organization_cash_place', sanitize_text_field( wp_unslash( $_POST['organization_cash_place'] ) ) ) ) {
				$error = 'Dati bancari salvati, ma luogo del pagamento in contanti non aggiornato.';
			}
			wp_safe_redirect( $error ? add_query_arg( 'mi_payment_settings_error', $error, $url ) : add_query_arg( 'mi_payment_settings_saved', '1', $url ) );
		}
		exit;
	}

	private static function store_setting( $key, $value ) {
		if ( get_option( $key ) === $value ) return true;
		update_option( $key, $value, false );
		return get_option( $key ) === $value;
	}

	public static function demo_data_page() {
		if ( ! current_user_can( 'manage_options' ) ) wp_die( esc_html__( 'Accesso non consentito.', 'modulo-iscrizioni' ) );
		$events = get_posts( array( 'post_type' => MI_Event_Post_Type::EVENT_TYPE, 'post_status' => array( 'draft', 'private' ), 'numberposts' => -1, 'orderby' => 'title', 'order' => 'ASC' ) );
		$created = absint( $_GET['mi_demo_created'] ?? 0 );
		$cancelled = absint( $_GET['mi_demo_cancelled'] ?? 0 );
		$error = sanitize_text_field( wp_unslash( $_GET['mi_demo_error'] ?? '' ) );
		?><div class="wrap"><h1>Dati dimostrativi</h1>
		<p>Crea iscrizioni inventate per collaudare elenchi e schede senza pubblicare l’evento. Lo strumento funziona soltanto su eventi in bozza e con le email in modalità Anteprima.</p>
		<p>Le iscrizioni dimostrative occupano posti come le altre iscrizioni. Prima di pubblicare l’evento, annullale con il comando qui sotto. L’annullamento libera i posti; conserva lo storico e gli eventuali movimenti di prova.</p>
		<?php if ( $created ) : ?><div class="notice notice-success"><p><?php echo esc_html( $created ); ?> iscrizioni dimostrative create.</p></div><?php endif; ?>
		<?php if ( isset( $_GET['mi_demo_cancelled'] ) ) : ?><div class="notice notice-success"><p><?php echo esc_html( $cancelled ); ?> iscrizioni dimostrative annullate. Lo storico è conservato.</p></div><?php endif; ?>
		<?php if ( $error ) : ?><div class="notice notice-error"><p><?php echo esc_html( $error ); ?></p></div><?php endif; ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"><input type="hidden" name="action" value="mi_seed_demo_registrations"><?php wp_nonce_field( 'mi_seed_demo_registrations' ); ?>
		<table class="form-table"><tr><th><label for="mi_demo_event_id">Evento in bozza</label></th><td><select id="mi_demo_event_id" name="event_id" required><option value="">— Seleziona —</option><?php foreach ( $events as $event ) : ?><option value="<?php echo esc_attr( $event->ID ); ?>"><?php echo esc_html( $event->post_title . ' (ID ' . $event->ID . ')' ); ?></option><?php endforeach; ?></select></td></tr>
		<tr><th><label for="mi_demo_count">Numero di iscrizioni</label></th><td><input id="mi_demo_count" name="count" type="number" min="1" max="6" value="3"></td></tr></table>
		<?php submit_button( 'Crea iscrizioni dimostrative' ); ?></form>
		<h2>Annulla le iscrizioni dimostrative</h2><p>Agisce solo sulle iscrizioni create da questo strumento, nell’evento selezionato. Non invia email di annullamento e non ammette automaticamente persone dalla lista di attesa.</p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"><input type="hidden" name="action" value="mi_cancel_demo_registrations"><?php wp_nonce_field( 'mi_cancel_demo_registrations' ); ?>
		<label for="mi_demo_cancel_event">Evento in bozza</label> <select id="mi_demo_cancel_event" name="event_id" required><option value="">— Seleziona —</option><?php foreach ( $events as $event ) : ?><option value="<?php echo esc_attr( $event->ID ); ?>"><?php echo esc_html( $event->post_title . ' (ID ' . $event->ID . ')' ); ?></option><?php endforeach; ?></select>
		<?php submit_button( 'Annulla le iscrizioni dimostrative', 'secondary' ); ?></form></div><?php
	}
	public static function cancel_demo_registrations() {
		if ( ! current_user_can( 'manage_options' ) ) wp_die( esc_html__( 'Accesso non consentito.', 'modulo-iscrizioni' ) );
		check_admin_referer( 'mi_cancel_demo_registrations' );
		$result = self::cancel_demo_event( absint( $_POST['event_id'] ?? 0 ) );
		if ( is_wp_error( $result ) ) wp_die( esc_html( $result->get_error_message() ) );
		$url = add_query_arg( array( 'post_type' => MI_Event_Post_Type::EVENT_TYPE, 'page' => 'mi-demo-data', 'mi_demo_cancelled' => $result['cancelled'] ), admin_url( 'edit.php' ) );
		if ( $result['errors'] ) $url = add_query_arg( 'mi_demo_error', implode( ' ', array_unique( $result['errors'] ) ), $url );
		wp_safe_redirect( $url ); exit;
	}
	public static function cancel_demo_event( $event_id ) {
		if ( ! current_user_can( 'manage_options' ) ) return new WP_Error( 'mi_demo_forbidden', 'Accesso non consentito.' );
		if ( 'ANTEPRIMA' !== MI_Spedizione_Email::modalita() ) return new WP_Error( 'mi_demo_mode', 'Riporta prima le email in modalità Anteprima.' );
		$event = get_post( $event_id );
		if ( ! $event || MI_Event_Post_Type::EVENT_TYPE !== $event->post_type || ! in_array( $event->post_status, array( 'draft', 'private' ), true ) ) return new WP_Error( 'mi_demo_event', 'Seleziona un evento in bozza.' );
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT r.id,r.order_code FROM {$wpdb->prefix}mi_registrations r WHERE r.event_id=%d AND r.status IN ('PENDING_PAYMENT','CONFIRMED','TRAVEL_PENDING','WAITLISTED','WAITLIST_OFFERED') AND EXISTS (SELECT 1 FROM {$wpdb->prefix}mi_registration_events a WHERE a.registration_id=r.id AND a.event_type='CREATED' AND a.actor_label='admin_demo') ORDER BY r.id", $event_id ), ARRAY_A );
		if ( $wpdb->last_error ) return new WP_Error( 'mi_demo_read', 'Elenco delle iscrizioni dimostrative non disponibile. Riprova.' );
		$result = array( 'cancelled' => 0, 'errors' => array() );
		foreach ( $rows as $row ) {
			$cancelled = MI_Registration_Service::cancel_registration( (int) $row['id'], 'ADMIN_DEMO_CLEANUP', false, false );
			if ( is_wp_error( $cancelled ) ) $result['errors'][] = $row['order_code'] . ': ' . $cancelled->get_error_message();
			else ++$result['cancelled'];
		}
		return $result;
	}

	public static function seed_demo_registrations() {
		if ( ! current_user_can( 'manage_options' ) ) wp_die( esc_html__( 'Accesso non consentito.', 'modulo-iscrizioni' ) );
		check_admin_referer( 'mi_seed_demo_registrations' );
		if ( 'ANTEPRIMA' !== MI_Spedizione_Email::modalita() ) wp_die( esc_html__( 'Riporta prima le email in modalità Anteprima.', 'modulo-iscrizioni' ) );
		$event_id = absint( $_POST['event_id'] ?? 0 );
		$count = min( 6, max( 1, absint( $_POST['count'] ?? 3 ) ) );
		$event_post = get_post( $event_id );
		if ( ! $event_post || MI_Event_Post_Type::EVENT_TYPE !== $event_post->post_type || ! in_array( $event_post->post_status, array( 'draft', 'private' ), true ) ) wp_die( esc_html__( 'Seleziona un evento in bozza.', 'modulo-iscrizioni' ) );
		if ( ! MI_Registration_Service::privacy_policy_url() ) wp_die( esc_html__( 'Configura prima una pagina pubblica per l’informativa privacy.', 'modulo-iscrizioni' ) );
		if ( ! get_post_meta( $event_id, '_mi_privacy_policy_version', true ) ) update_post_meta( $event_id, '_mi_privacy_policy_version', wp_date( 'Y-m' ) );
		if ( ! get_post_meta( $event_id, '_mi_privacy_consent_id', true ) ) update_post_meta( $event_id, '_mi_privacy_consent_id', 'privacy-' . $event_id );
		if ( ! get_post_meta( $event_id, '_mi_marketing_consent_id', true ) ) update_post_meta( $event_id, '_mi_marketing_consent_id', 'marketing-' . $event_id );
		$event = MI_Registration_Service::public_event( $event_id, true );
		if ( is_wp_error( $event ) ) wp_die( esc_html( $event->get_error_message() ) );
		$names = array( array( 'Totuccio', 'Mangiafichi' ), array( 'Fiomena', 'Rossi' ), array( 'Gelsomina', 'Bianchi' ), array( 'Pasqualino', 'Verdi' ), array( 'Concetta', 'Blu' ), array( 'Arcibaldo', 'Girasole' ) );
		$ticket = reset( $event['ticket_types'] );
		$created = 0; $errors = array();
		for ( $index = 0; $index < $count; $index++ ) {
			$name = $names[ $index ];
			$email = strtolower( sanitize_title( $name[0] . '.' . $name[1] ) ) . '.' . $event_id . '@example.invalid';
			$phone = '+39 320 000 ' . str_pad( (string) $index, 4, '0', STR_PAD_LEFT );
			$fields = self::demo_participant_fields( (array) $event['participant_fields'], $index, $email, $phone );
			$payload = array( 'started_at' => time() - 5, 'tickets' => array( sanitize_key( $ticket['code'] ) => 1 ), 'order_options' => array(), 'participants' => array( array( 'ticket_type_code' => sanitize_key( $ticket['code'] ), 'ticket_index' => 1, 'first_name' => $name[0], 'last_name' => $name[1], 'fields' => $fields, 'options' => array() ) ), 'buyer' => array( 'first_name' => $name[0], 'last_name' => $name[1], 'email' => $email, 'phone' => $phone ), 'special_requests' => '', 'privacy_accepted' => true, 'marketing_accepted' => false );
			$payload = self::demo_services_payload( $event, $payload, $index );
			$key = 'admin-demo-' . $event_id . '-' . gmdate( 'YmdHis' ) . '-' . $index . '-' . wp_generate_password( 8, false, false );
			$result = MI_Registration_Service::create( $event_id, $payload, $key, true, 'ADMIN_DEMO' );
			if ( is_wp_error( $result ) ) $errors[] = $result->get_error_message(); else $created++;
		}
		$url = add_query_arg( array( 'post_type' => MI_Event_Post_Type::EVENT_TYPE, 'page' => 'mi-demo-data', 'mi_demo_created' => $created ), admin_url( 'edit.php' ) );
		if ( $errors ) $url = add_query_arg( 'mi_demo_error', implode( ' ', array_unique( $errors ) ), $url );
		wp_safe_redirect( $url ); exit;
	}

	public static function demo_services_payload( $event, $payload, $index ) {
		$rooms = array(); $services = array();
		foreach ( $event['options'] ?? array() as $option ) {
			if ( isset( MI_Management_Service::room_types()[$option['code']] ) && 'TICKET' === $option['scope'] ) $rooms[] = $option;
			else $services[] = $option;
		}
		$selected = $rooms ? $rooms[$index % count( $rooms )] : null;
		$type = $selected ? MI_Management_Service::room_types()[$selected['code']] : null;
		$ticket = reset( $event['ticket_types'] );
		$count = $type && empty( $type['individual'] ) ? (int) $type['capacity'] : 1;
		// Le iscrizioni separate consentono di assegnare manualmente le camere doppie e triple.
		if ( $selected && in_array( $selected['code'], array( 'alloggio-doppia-separati', 'alloggio-tripla' ), true ) && 0 === $index % 2 ) $count = 1;
		$count = min( $count, max( 1, (int) $ticket['max_per_order'] ) );
		$payload['tickets'][$ticket['code']] = $count;
		$base = $payload['participants'][0]; $payload['participants'] = array();
		for ( $i = 0; $i < $count; $i++ ) {
			$person = $base; $person['ticket_index'] = $i + 1;
			if ( $i ) { $person['first_name'] = 'Compagno ' . $i; $person['last_name'] = $base['last_name']; }
			$phone = '+39 320 000 ' . str_pad( (string) ( $index * 10 + $i ), 4, '0', STR_PAD_LEFT );
			$person['fields'] = self::demo_participant_fields( $event['participant_fields'], $index, 'demo-' . $index . '-' . $i . '@example.invalid', $phone );
			$person['options'] = $selected ? array( $selected['code'] => 1 ) : array();
			$groups = $selected ? array( 'alloggio' => true ) : array();
			foreach ( $services as $n => $service ) {
				$group = $service['choice_group'] ?? '';
				if ( 'TICKET' !== $service['scope'] || ( $n + $index ) % 2 || ( $group && isset( $groups[$group] ) ) ) continue;
				$person['options'][$service['code']] = 1; if ( $group ) $groups[$group] = true;
			}
			if ( $i && 'ALL' !== ( $event['participant_extra_scope'] ?? 'ONE' ) ) { $person['fields'] = array(); }
			$payload['participants'][] = $person;
		}
		$groups = array();
		foreach ( $services as $n => $service ) {
			$group = $service['choice_group'] ?? '';
			if ( 'ORDER' !== $service['scope'] || ( $n + $index ) % 2 || ( $group && isset( $groups[$group] ) ) ) continue;
			$payload['order_options'][$service['code']] = 1; if ( $group ) $groups[$group] = true;
		}
		$payload['buyer']['phone'] = '+39 320 000 ' . str_pad( (string) ( $index * 10 ), 4, '0', STR_PAD_LEFT );
		if ( ! empty( $event['travel']['enabled'] ) ) $payload['travel_booking'] = array( 'mode' => 'OWN' );
		return $payload;
	}
	private static function demo_participant_fields( $definitions, $index, $email, $phone ) {
		$result = array();
		foreach ( $definitions as $field ) {
			$key = sanitize_key( $field['key'] ?? '' ); $type = $field['type'] ?? 'text';
			if ( 'email' === $type ) $value = $email;
			elseif ( 'tel' === $type ) $value = $phone;
			elseif ( 'date' === $type ) $value = 'future' === ( $field['date_rule'] ?? '' ) ? '2030-12-31' : '198' . ( $index + 1 ) . '-0' . ( ( $index % 6 ) + 1 ) . '-15';
			elseif ( 'yesno' === $type ) $value = 'Sì';
			elseif ( 'select' === $type ) $value = (string) ( $field['options'][0] ?? '' );
			elseif ( 'nationality' === $key ) $value = 'Italiana';
			elseif ( 'document_number' === $key ) $value = 'DEMO-' . ( $index + 1 );
			elseif ( 'document_country' === $key ) $value = 'Italia';
			elseif ( 'postal_address' === $key ) $value = 'Via Dimostrativa ' . ( $index + 1 ) . ', 00100 Roma';
			else $value = 'Dato dimostrativo ' . ( $index + 1 );
			if ( ! empty( $field['required'] ) || in_array( $type, array( 'email', 'tel' ), true ) ) $result[ $key ] = $value;
		}
		return $result;
	}

	public static function cancel_registration() {
		if ( ! current_user_can( 'mi_manage_events' ) ) { wp_die( esc_html__( 'Accesso non consentito.', 'modulo-iscrizioni' ) ); }
		$registration_id = absint( $_POST['registration_id'] ?? 0 );
		check_admin_referer( 'mi_cancel_registration_' . $registration_id );
		global $wpdb;
		$event_id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT event_id FROM {$wpdb->prefix}mi_registrations WHERE id = %d", $registration_id ) );
		if ( ! $event_id || ! MI_Access::can_access_event( $event_id ) ) { wp_die( esc_html__( 'Iscrizione non accessibile.', 'modulo-iscrizioni' ) ); }
		$result = MI_Registration_Service::cancel_registration( $registration_id, wp_get_current_user()->display_name );
		if ( is_wp_error( $result ) ) { wp_die( esc_html( $result->get_error_message() ) ); }
		wp_safe_redirect( add_query_arg( array( 'post_type' => MI_Event_Post_Type::EVENT_TYPE, 'page' => 'mi-registrations', 'registration_id' => $registration_id, 'mi_cancelled' => '1' ), admin_url( 'edit.php' ) ) );
		exit;
	}

	public static function payments_page( $portal = false ) {
		if ( $portal && ! MI_Portal_Payments::report_allowed() ) { wp_die( esc_html__( 'Accesso non consentito.', 'modulo-iscrizioni' ) ); }
		if ( ! current_user_can( 'mi_view_registrations' ) ) { wp_die( esc_html__( 'Accesso non consentito.', 'modulo-iscrizioni' ) ); }
		global $wpdb;
		$filter_event = isset( $_GET['payment_event_id'] ) ? absint( $_GET['payment_event_id'] ) : 0;
		$filter_source = strtoupper( sanitize_key( wp_unslash( $_GET['payment_source'] ?? '' ) ) );
		$filter_transaction = strtoupper( sanitize_key( wp_unslash( $_GET['transaction_kind'] ?? '' ) ) );
		$filter_from = preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) ( $_GET['payment_from'] ?? '' ) ) ? sanitize_text_field( wp_unslash( $_GET['payment_from'] ) ) : '';
		$filter_to = preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) ( $_GET['payment_to'] ?? '' ) ) ? sanitize_text_field( wp_unslash( $_GET['payment_to'] ) ) : '';
		if ( $filter_from && $filter_to && $filter_from > $filter_to ) {
			echo '<p role="alert">La data iniziale deve precedere o coincidere con quella finale.</p>';
			return;
		}
		list( $payment_where, $payment_parameters ) = self::payment_where( $filter_event, $filter_source, $filter_transaction, $filter_from, $filter_to );
		$page = max( 1, absint( $_GET['paged'] ?? 1 ) );
		$per_page = 100;
		$offset = ( $page - 1 ) * $per_page;
		$query = "SELECT p.*, r.order_code, TRIM(CONCAT_WS(' ',r.buyer_first_name,r.buyer_last_name)) AS referente, r.event_id, event_post.post_title AS event_title FROM {$wpdb->prefix}mi_payments p INNER JOIN {$wpdb->prefix}mi_registrations r ON r.id = p.registration_id LEFT JOIN {$wpdb->posts} event_post ON event_post.ID=r.event_id {$payment_where} ORDER BY p.id DESC LIMIT %d OFFSET %d";
		$rows = $wpdb->get_results( $wpdb->prepare( $query, array_merge( $payment_parameters, array( $per_page, $offset ) ) ), ARRAY_A );
		$count_query = "SELECT COUNT(*) FROM {$wpdb->prefix}mi_payments p INNER JOIN {$wpdb->prefix}mi_registrations r ON r.id = p.registration_id {$payment_where}";
		$total_rows = (int) $wpdb->get_var( $payment_parameters ? $wpdb->prepare( $count_query, $payment_parameters ) : $count_query );
		$summary_query = "SELECT
			COALESCE(SUM(CASE WHEN p.transaction_kind='PAYMENT' THEN p.amount_cents ELSE 0 END),0) payments,
			COALESCE(SUM(CASE WHEN p.transaction_kind='REFUND' THEN p.amount_cents ELSE 0 END),0) refunds,
			COALESCE(SUM(CASE WHEN p.payment_source='BANK_TRANSFER' THEN CASE WHEN p.transaction_kind='REFUND' THEN -p.amount_cents ELSE p.amount_cents END ELSE 0 END),0) bank_transfers,
			COALESCE(SUM(CASE WHEN p.payment_source='CARD' THEN CASE WHEN p.transaction_kind='REFUND' THEN -p.amount_cents ELSE p.amount_cents END ELSE 0 END),0) cards,
			COALESCE(SUM(CASE WHEN p.payment_source='CASH' THEN CASE WHEN p.transaction_kind='REFUND' THEN -p.amount_cents ELSE p.amount_cents END ELSE 0 END),0) cash
			FROM {$wpdb->prefix}mi_payments p INNER JOIN {$wpdb->prefix}mi_registrations r ON r.id = p.registration_id {$payment_where}";
		$summary_row = $wpdb->get_row( $payment_parameters ? $wpdb->prepare( $summary_query, $payment_parameters ) : $summary_query, ARRAY_A );
		$labels = array( 'BANK_TRANSFER' => 'Bonifico', 'CARD' => 'Carta', 'CASH' => 'Contante' );
		$export_url = wp_nonce_url( add_query_arg( array( 'action' => 'mi_export_payments', 'payment_event_id' => $filter_event, 'payment_source' => $filter_source, 'transaction_kind' => $filter_transaction, 'payment_from' => $filter_from, 'payment_to' => $filter_to ), admin_url( 'admin-post.php' ) ), 'mi_export_payments' );
		$summary = array( 'PAYMENT' => (int) ( $summary_row['payments'] ?? 0 ), 'REFUND' => (int) ( $summary_row['refunds'] ?? 0 ), 'BANK_TRANSFER' => (int) ( $summary_row['bank_transfers'] ?? 0 ), 'CARD' => (int) ( $summary_row['cards'] ?? 0 ), 'CASH' => (int) ( $summary_row['cash'] ?? 0 ) );
		$summary['NET'] = $summary['PAYMENT'] - $summary['REFUND'];
		$residual_text = '';
		if ( $filter_event && MI_Access::can_access_event( $filter_event ) && ! empty( $_GET['mi_event_balance'] ) ) {
			$residual_text = self::event_balance_text( $filter_event );
		}
		$scope = MI_Access::event_ids();
		$event_args = array( 'post_type' => MI_Event_Post_Type::EVENT_TYPE, 'post_status' => array( 'publish', 'draft', 'private', 'future', 'pending', 'mi_archived' ), 'numberposts' => -1, 'orderby' => 'title', 'order' => 'ASC' );
		if ( 'ALL' !== $scope ) $event_args['post__in'] = $scope ?: array( 0 );
		$events = get_posts( $event_args );
		if ( $portal ) {
			// Stesse query, filtri, ambito, totali ed esportazione CSV del report amministrativo.
			require __DIR__ . '/../templates/portal-payment-report.php';
			return;
		}
		echo '<div class="wrap"><h1>Pagamenti registrati</h1>';
		if ( ! current_user_can( 'mi_manage_payments' ) ) { echo '<p class="notice notice-info"><strong>Consultazione soltanto:</strong> non disponi del permesso per registrare versamenti o rimborsi.</p>'; }
		echo '<a class="button" href="' . esc_url( admin_url( 'edit.php?post_type=' . MI_Event_Post_Type::EVENT_TYPE . '&page=mi-payments' ) ) . '">Azzera filtri</a>';
		echo '<form method="get"><input type="hidden" name="post_type" value="' . esc_attr( MI_Event_Post_Type::EVENT_TYPE ) . '"><input type="hidden" name="page" value="mi-payments"><input type="hidden" name="payment_event_id" value="' . esc_attr( $filter_event ) . '"><input type="hidden" name="payment_source" value="' . esc_attr( $filter_source ) . '"><input type="hidden" name="transaction_kind" value="' . esc_attr( $filter_transaction ) . '"><label>Dal <input type="date" name="payment_from" value="' . esc_attr( $filter_from ) . '"></label> <label>Al <input type="date" name="payment_to" value="' . esc_attr( $filter_to ) . '"></label> <button class="button">Applica intervallo</button></form>';
		echo '<p><strong>Movimenti:</strong> ' . esc_html( $total_rows ) . ' totali nel filtro · ' . esc_html( count( $rows ) ) . ' in questa pagina</p>';
		echo '<p><strong>Riepilogo filtro:</strong> versamenti ' . esc_html( self::formatta_importo( $summary['PAYMENT'] ) ) . ' · rimborsi ' . esc_html( self::formatta_importo( $summary['REFUND'] ) ) . ' · netto complessivo ' . esc_html( self::formatta_importo_firmato( $summary['NET'] ) ) . ' · bonifici ' . esc_html( self::formatta_importo_firmato( $summary['BANK_TRANSFER'] ) ) . ' · carte ' . esc_html( self::formatta_importo_firmato( $summary['CARD'] ) ) . ' · contanti ' . esc_html( self::formatta_importo_firmato( $summary['CASH'] ) ) . '</p>';
		?><?php if ( $filter_event && MI_Access::can_access_event( $filter_event ) ) : ?><p><?php if ( $residual_text ) : echo esc_html( $residual_text ); else : ?><a href="<?php echo esc_url( add_query_arg( array( 'mi_event_balance' => '1' ) ) ); ?>">Calcola il residuo attuale dell’intero evento</a><?php endif; ?></p><?php endif; ?><p>I movimenti vengono inseriti manualmente. Lo stato dell’iscrizione si aggiorna automaticamente quando la quota richiesta viene raggiunta o non risulta più raggiunta. <a class="button button-secondary" href="<?php echo esc_url( $export_url ); ?>">Esporta CSV</a></p><form method="get" class="mi-admin-filters"><input type="hidden" name="post_type" value="<?php echo esc_attr( MI_Event_Post_Type::EVENT_TYPE ); ?>"><input type="hidden" name="page" value="mi-payments"><input type="hidden" name="payment_from" value="<?php echo esc_attr( $filter_from ); ?>"><input type="hidden" name="payment_to" value="<?php echo esc_attr( $filter_to ); ?>"><label>Evento <select name="payment_event_id"><option value="0">Tutti</option><?php foreach ( $events as $event ) : ?><option value="<?php echo esc_attr( $event->ID ); ?>" <?php selected( $filter_event, $event->ID ); ?>><?php echo esc_html( $event->post_title . ( 'mi_archived' === ( $event->post_status ?? '' ) ? ' (archiviato)' : '' ) ); ?></option><?php endforeach; ?></select></label> <label>Fonte <select name="payment_source"><option value="">Tutte</option><option value="BANK_TRANSFER" <?php selected( $filter_source, 'BANK_TRANSFER' ); ?>>Bonifico</option><option value="CARD" <?php selected( $filter_source, 'CARD' ); ?>>Carta</option><option value="CASH" <?php selected( $filter_source, 'CASH' ); ?>>Contante</option></select></label> <label>Movimento <select name="transaction_kind"><option value="">Tutte</option><option value="PAYMENT" <?php selected( $filter_transaction, 'PAYMENT' ); ?>>Versamenti</option><option value="REFUND" <?php selected( $filter_transaction, 'REFUND' ); ?>>Rimborsi e storni</option></select></label> <button class="button">Filtra</button></form><table class="widefat striped"><thead><tr><th>Data</th><th>Codice iscrizione</th><th>Referente</th><th>Evento</th><th>Movimento</th><th>Rata</th><th>Importo</th><th>Fonte</th><th>Riferimento</th><th>Operatore</th></tr></thead><tbody><?php if ( ! $rows ) : ?><tr><td colspan="10">Nessun movimento registrato.</td></tr><?php endif; foreach ( $rows as $row ) : ?><tr><td><?php echo esc_html( self::formatta_data_locale( $row['effective_at'] ) ); ?></td><td><code><?php echo esc_html( $row['order_code'] ); ?></code></td><td><?php echo esc_html( $row['referente'] ); ?></td><td><?php echo esc_html( $row['event_title'] ); ?></td><td><?php echo esc_html( self::payment_movement_label( $row ) ); ?></td><td><?php echo esc_html( self::payment_installment_label( $row['installment_kind'] ) ); ?></td><td><?php echo esc_html( self::formatta_importo_firmato( self::movement_cents( $row ) ) ); ?></td><td><?php echo esc_html( $labels[ $row['payment_source'] ] ?? $row['payment_source'] ); ?></td><td><?php echo esc_html( $row['external_reference'] ?: '—' ); ?></td><td><?php echo esc_html( $row['operator_label'] ?: '—' ); ?></td></tr><?php endforeach; ?></tbody></table><?php self::render_pagination( $page, $per_page, $total_rows ); ?></div><?php
	}

	private static function registration_movements( array $payment_rows ) {
		$payment_labels = array( 'BANK_TRANSFER' => 'Bonifico', 'CARD' => 'Carta', 'CASH' => 'Contante' );
		?>
		<details class="mi-admin-details"><summary>Versamenti registrati</summary>
			<div class="mi-responsive-table">
			<?php if ( ! $payment_rows ) : ?>
				<p>Nessun versamento registrato.</p>
			<?php else : ?>
				<table class="widefat striped" style="max-width:900px">
					<thead><tr><th>Data</th><th>Movimento</th><th>Rata</th><th>Importo</th><th>Fonte</th><th>Riferimento</th><th>Nota</th></tr></thead>
					<tbody>
					<?php foreach ( $payment_rows as $payment ) : ?>
						<tr>
							<td><?php echo esc_html( self::formatta_data_locale( $payment['effective_at'] ) ); ?></td>
							<td><?php echo esc_html( self::payment_movement_label( $payment ) ); ?></td>
							<td><?php echo esc_html( self::payment_installment_label( $payment['installment_kind'] ) ); ?></td>
							<td><?php echo esc_html( self::formatta_importo_firmato( self::movement_cents( $payment ) ) ); ?></td>
							<td><?php echo esc_html( $payment_labels[ $payment['payment_source'] ] ?? $payment['payment_source'] ); ?></td>
							<td><?php echo esc_html( $payment['external_reference'] ?: '—' ); ?></td>
							<td><?php echo esc_html( $payment['administrative_note'] ?: '—' ); ?></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
			</div>
		</details>
		<?php
	}

	private static function movement_cents( $row ) {
		return ( 'REFUND' === $row['transaction_kind'] ? -1 : 1 ) * (int) $row['amount_cents'];
	}

	private static function event_balance_text( $event_id ) {
		global $wpdb;
		$cursor = 0;
		$total = 0;
		$unknown = 0;
		$definition = get_post_meta( $event_id, '_mi_balance_definition', true );
		$transaction = false;
		try {
			if ( false === $wpdb->query( 'SET TRANSACTION ISOLATION LEVEL REPEATABLE READ' ) || false === $wpdb->query( 'START TRANSACTION WITH CONSISTENT SNAPSHOT' ) ) {
				throw new RuntimeException( 'Lettura del residuo non disponibile.' );
			}
			$transaction = true;
			do {
				$rows = self::export_rows( $wpdb->prepare(
					"SELECT id,economic_mode FROM {$wpdb->prefix}mi_registrations WHERE event_id=%d AND id>%d AND status IN ('PENDING_PAYMENT','CONFIRMED') AND economic_mode IN ('FULL_PAYMENT','DEPOSIT_BALANCE') ORDER BY id LIMIT 200",
					$event_id, $cursor
				) );
				$positions = MI_Payment_Ledger::positions( $rows );
				foreach ( $rows as $row ) {
					$cursor = (int) $row['id'];
					$p = $positions[$cursor];
					if ( empty( $p['individual']['payments_known'] ) || empty( $p['individual']['quotes_known'] ) ) {
						$unknown++;
						continue;
					}
					if ( 'DEPOSIT_BALANCE' === $row['economic_mode'] && ( 'PENDING' === $definition || MI_Payment_Deadline::balance_awaits_definition( $row['economic_mode'], $definition, $p['effective_balance'], $p['individual_deposit_missing'] ) ) ) {
						$total += (int) $p['individual_deposit_missing'];
						$unknown++;
					} else {
						$total += $p['effective_balance'];
					}
				}
			} while ( 200 === count( $rows ) );
			if ( false === $wpdb->query( 'COMMIT' ) ) throw new RuntimeException( 'Lettura del residuo incompleta.' );
		} catch ( Throwable $error ) {
			if ( $transaction ) $wpdb->query( 'ROLLBACK' );
			return 'Residuo evento non disponibile. Riprova.';
		}
		return 'Residuo attuale dell’intero evento, importi definiti: ' . self::formatta_importo( $total ) . ( $unknown ? ' · Iscrizioni con importi ancora da definire o verificare: ' . $unknown : '' );
	}

	public static function export_payments() {
		if ( ! current_user_can( 'mi_view_registrations' ) ) { wp_die( esc_html__( 'Accesso non consentito.', 'modulo-iscrizioni' ) ); }
		check_admin_referer( 'mi_export_payments' );
		global $wpdb;
		$filter_event = isset( $_GET['payment_event_id'] ) ? absint( $_GET['payment_event_id'] ) : 0;
		$filter_source = strtoupper( sanitize_key( wp_unslash( $_GET['payment_source'] ?? '' ) ) );
		$filter_transaction = strtoupper( sanitize_key( wp_unslash( $_GET['transaction_kind'] ?? '' ) ) );
		$filter_from = preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) ( $_GET['payment_from'] ?? '' ) ) ? sanitize_text_field( wp_unslash( $_GET['payment_from'] ) ) : '';
		$filter_to = preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) ( $_GET['payment_to'] ?? '' ) ) ? sanitize_text_field( wp_unslash( $_GET['payment_to'] ) ) : '';
		if ( $filter_from && $filter_to && $filter_from > $filter_to ) {
			wp_die( 'La data iniziale deve precedere o coincidere con quella finale.', '', array( 'response' => 400 ) );
		}
		list( $payment_where, $payment_parameters ) = self::payment_where( $filter_event, $filter_source, $filter_transaction, $filter_from, $filter_to );
		$labels = array( 'BANK_TRANSFER' => 'Bonifico', 'CARD' => 'Carta', 'CASH' => 'Contante' );
		self::download_csv( 'pagamenti', static function ( $output ) use ( $payment_where, $payment_parameters, $labels ) {
			global $wpdb;
			self::export_csv_line( $output, array( 'Data UTC', 'Codice iscrizione', 'Evento', 'Tipo transazione', 'Rata', 'Importo centesimi', 'Fonte pagamento', 'Riferimento esterno', 'Operatore', 'Nota amministrativa', 'ID incasso di riferimento', 'Referente', 'Data locale', 'Importo netto EUR' ), ';' );
			$cursor = null;
			do {
				$where = $payment_where;
				$args = $payment_parameters;
				if ( $cursor ) {
					$where .= ( $where ? ' AND ' : 'WHERE ' ) . 'p.id < %d';
					$args[] = $cursor['id'];
				}
				$query = "SELECT p.*, r.order_code, TRIM(CONCAT_WS(' ',r.buyer_first_name,r.buyer_last_name)) AS referente, r.event_id, event_post.post_title AS event_title FROM {$wpdb->prefix}mi_payments p INNER JOIN {$wpdb->prefix}mi_registrations r ON r.id = p.registration_id LEFT JOIN {$wpdb->posts} event_post ON event_post.ID=r.event_id {$where} ORDER BY p.id DESC LIMIT 500";
				$rows = self::export_rows( $args ? $wpdb->prepare( $query, $args ) : $query );
				foreach ( $rows as $row ) { $line = array( $row['effective_at'], $row['order_code'], $row['event_title'], self::payment_movement_label( $row ), self::payment_installment_label( $row['installment_kind'] ), $row['amount_cents'], $labels[ $row['payment_source'] ] ?? $row['payment_source'], $row['external_reference'], $row['operator_label'], $row['administrative_note'], $row['reverses_payment_id'] ?? '', $row['referente'] );
					$line = array_map( array( __CLASS__, 'safe_csv_value' ), $line );
					$line[] = ( new DateTimeImmutable( $row['effective_at'], new DateTimeZone( 'UTC' ) ) )->setTimezone( wp_timezone() )->format( 'd/m/Y' );
					$line[] = number_format( self::movement_cents( $row ) / 100, 2, ',', '' );
					self::export_csv_line( $output, $line, ';' );
				}
				if ( $rows ) $cursor = end( $rows );
			} while ( count( $rows ) === 500 );
		} );
	}

	/** Riepilogo delle sole persone attive, con evidenza separata dei versamenti storici. */
	private static function registration_amounts( $row, $position ) {
		$mode = $row['economic_mode'];
		if ( ! in_array( $mode, array( 'FULL_PAYMENT', 'DEPOSIT_BALANCE' ), true ) ) {
			return array( (int) $row['total_cents'] ? 'Totale ' . self::formatta_importo( $row['total_cents'] ) : 'Evento gratuito' );
		}
		if ( ! $position ) return array( 'Importi non disponibili' );
		$net = 'Versato netto ' . self::formatta_importo_firmato( $position['paid'] );
		if ( in_array( $row['status'], array( 'CANCELLED', 'EXPIRED' ), true ) ) {
			return array( 'Nessun incasso richiesto', $net, 'Totale storico ' . self::formatta_importo( $row['total_cents'] ) );
		}
		if ( ! in_array( $row['status'], array( 'CONFIRMED', 'PENDING_PAYMENT' ), true ) ) {
			return array( 'Pagamento non richiesto', 'Totale ' . self::formatta_importo( $row['total_cents'] ), $net );
		}
		if ( empty( $position['individual']['payments_known'] ) || empty( $position['individual']['quotes_known'] ) || empty( $position['individual_active_count'] ) ) {
			return array( 'Importi da verificare', $net );
		}
		$split = 'DEPOSIT_BALANCE' === $mode;
		$missing = $position['individual_deposit_missing'];
		$definition = $split ? get_post_meta( $row['event_id'], '_mi_balance_definition', true ) : '';
		$pending = $split && ( 'PENDING' === $definition || MI_Payment_Deadline::balance_awaits_definition( $mode, $definition, $position['effective_balance'], $missing ) );
		$lines = array(
			$pending ? 'Totale da definire' : 'Totale ' . self::formatta_importo( $position['effective_total'] ),
			'Versato ' . self::formatta_importo( $position['effective_paid'] ),
			$pending ? 'Saldo da definire' : 'Residuo ' . self::formatta_importo( $position['effective_balance'] ),
		);
		if ( $split && null === $missing ) $lines[] = 'Caparra da verificare';
		elseif ( $split && $missing > 0 ) $lines[] = 'Caparra residua ' . self::formatta_importo( $missing );
		if ( $position['individual_credit'] > 0 ) $lines[] = 'Credito ' . self::formatta_importo( $position['individual_credit'] );
		$inactive = (int) $position['paid'] - (int) $position['effective_paid'];
		if ( $inactive ) $lines[] = 'Netto annullati ' . self::formatta_importo_firmato( $inactive );
		return $lines;
	}

	public static function registrations_page() {
		if ( ! current_user_can( 'mi_view_registrations' ) ) {
			wp_die( esc_html__( 'Accesso non consentito.', 'modulo-iscrizioni' ) );
		}
		global $wpdb;
		$table = $wpdb->prefix . 'mi_registrations';
		$event_id = isset( $_GET['event_id'] ) ? absint( $_GET['event_id'] ) : 0;
		$search = isset( $_GET['mi_search'] ) ? sanitize_text_field( wp_unslash( $_GET['mi_search'] ) ) : '';
		$workspace_filter = isset( $_GET['mi_workspace_status'] ) ? strtoupper( sanitize_key( wp_unslash( $_GET['mi_workspace_status'] ) ) ) : '';
		$workspace_filter = in_array( $workspace_filter, array( 'PENDING', 'SYNCED' ), true ) ? $workspace_filter : '';
		$detail_id = isset( $_GET['registration_id'] ) ? absint( $_GET['registration_id'] ) : 0;
		$page = max( 1, isset( $_GET['paged'] ) ? absint( $_GET['paged'] ) : 1 );
		$per_page = 50;
		$offset = ( $page - 1 ) * $per_page;
		$scope = MI_Access::event_ids();
		$allowed_events = 'ALL' === $scope ? array() : $scope;
		if ( $event_id && ! MI_Access::can_access_event( $event_id ) ) {
			wp_die( esc_html__( 'Accesso non consentito.', 'modulo-iscrizioni' ) );
		}
		$scope_conditions = array();
		$scope_parameters = array();
		if ( $event_id ) {
			$scope_conditions[] = 'event_id = %d';
			$scope_parameters[] = $event_id;
		} elseif ( 'ALL' !== $scope ) {
			$scope_conditions[] = 'event_id IN (' . implode( ',', array_map( 'absint', $allowed_events ?: array( 0 ) ) ) . ')';
		}
		$conditions = $scope_conditions;
		$parameters = $scope_parameters;

		if ( $workspace_filter ) {
			$conditions[] = 'workspace_status = %s';
			$parameters[] = $workspace_filter;
		}
		$where = $conditions ? 'WHERE ' . implode( ' AND ', $conditions ) : '';
		if ( $parameters ) {
			$where = $wpdb->prepare( $where, $parameters );
		}
		if ( '' !== $search ) $where .= ( $where ? ' AND ' : 'WHERE ' ) . MI_Booking_Search::sql( $search );
		$scope_where = $scope_conditions ? 'WHERE ' . implode( ' AND ', $scope_conditions ) : '';
		if ( $scope_parameters ) {
			$scope_where = $wpdb->prepare( $scope_where, $scope_parameters );
		}
		$workspace_counts = array( 'PENDING' => 0, 'SYNCED' => 0 );
		foreach ( $wpdb->get_results( "SELECT workspace_status, COUNT(*) AS totale FROM {$table} {$scope_where} GROUP BY workspace_status", ARRAY_A ) as $workspace_count ) {
			if ( isset( $workspace_counts[ $workspace_count['workspace_status'] ] ) ) {
				$workspace_counts[ $workspace_count['workspace_status'] ] = (int) $workspace_count['totale'];
			}
		}
		$rows = $wpdb->get_results( "SELECT id, order_code, event_id, status, workspace_status, workspace_attempts, buyer_first_name, buyer_last_name, buyer_email, total_qty, economic_mode, total_cents, initial_due_cents, balance_cents, created_at FROM {$table} r {$where} ORDER BY id DESC LIMIT {$per_page} OFFSET {$offset}", ARRAY_A );
		$list_positions = array();
		try {
			$list_positions = MI_Payment_Ledger::positions( array_filter( (array) $rows, static function ( $row ) {
				return in_array( $row['economic_mode'], array( 'FULL_PAYMENT', 'DEPOSIT_BALANCE' ), true );
			} ) );
		} catch ( Throwable $error ) {
			// Mantieni consultabili le iscrizioni senza mostrare importi presunti.
			error_log( 'MI_REGISTRATION_LIST_PAYMENTS_UNAVAILABLE' );
		}
		$active_counts = array();
		if ( $rows ) {
			$row_ids = implode( ',', array_map( 'intval', array_column( $rows, 'id' ) ) );
			foreach ( $wpdb->get_results( "SELECT registration_id,SUM(status='ACTIVE') active_count FROM {$wpdb->prefix}mi_participants WHERE registration_id IN ({$row_ids}) GROUP BY registration_id", ARRAY_A ) as $active_row ) $active_counts[(int) $active_row['registration_id']] = (int) $active_row['active_count'];
		}
		$total_rows = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} r {$where}" );
		$visible_events = 'ALL' === $scope ? get_posts( array( 'post_type' => MI_Event_Post_Type::EVENT_TYPE, 'post_status' => 'any', 'numberposts' => -1, 'orderby' => 'title', 'order' => 'ASC' ) ) : get_posts( array( 'post_type' => MI_Event_Post_Type::EVENT_TYPE, 'post_status' => 'any', 'numberposts' => -1, 'post__in' => $allowed_events ?: array( 0 ), 'orderby' => 'title', 'order' => 'ASC' ) );
		$detail = null;
		$participants = array();
		$registration_items = array();
		$registration_events = array();
		$payment_rows = array();
		$detail_field_labels = array();
		$detail_marketing_requested = false;
		$active_participant_count = 0;
		$inactive_participant_count = 0;
		$detail_position = null;
		if ( $detail_id ) {
			$detail = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $detail_id ), ARRAY_A );
			$detail_label = $detail && 'EXPIRED' === $detail['status'] ? MI_Registration_Service::expiry_label( $detail_id ) : self::etichetta_stato( $detail['status'] ?? '' );
			if ( ! $detail || ! MI_Access::can_access_event( (int) $detail['event_id'] ) ) {
				wp_die( esc_html__( 'Accesso non consentito.', 'modulo-iscrizioni' ) );
			}
			$participants_table = $wpdb->prefix . 'mi_participants';
			$participants = $wpdb->get_results( $wpdb->prepare( "SELECT id, ticket_type_code, ticket_index, first_name, last_name, extra_json, options_json, status FROM {$participants_table} WHERE registration_id = %d ORDER BY id", $detail_id ), ARRAY_A );
			$detail_closed = in_array( $detail['status'], array( 'CANCELLED', 'EXPIRED' ), true );
			$active_participant_count = $detail_closed ? 0 : count( array_filter( $participants, static function ( $participant ) { return 'ACTIVE' === ( $participant['status'] ?? '' ); } ) );
			$inactive_participant_count = count( $participants ) - $active_participant_count;
			$registration_items = $wpdb->get_results( $wpdb->prepare( "SELECT ticket_type_code, ticket_type_name, quantity, unit_price_cents, options_json FROM {$wpdb->prefix}mi_registration_items WHERE registration_id = %d ORDER BY id", $detail_id ), ARRAY_A );
			$registration_events = $wpdb->get_results( $wpdb->prepare( "SELECT event_type, from_status, to_status, actor_label, detail_json, created_at FROM {$wpdb->prefix}mi_registration_events WHERE registration_id = %d ORDER BY id", $detail_id ), ARRAY_A );
			$payment_rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}mi_payments WHERE registration_id = %d ORDER BY effective_at", $detail_id ), ARRAY_A );
			try { $detail_position = MI_Payment_Ledger::positions( array( $detail ) )[$detail_id]; }
			catch ( Throwable $error ) { $detail_position = MI_Payment_Ledger::position( $detail, MI_Payment_Ledger::net_paid( $detail_id ) ); $detail_position['effective_total'] = $detail_position['total']; $detail_position['effective_paid'] = $detail_position['paid']; $detail_position['effective_balance'] = $detail_position['balance']; $detail_position['individual_known'] = false; }
			$detail_snapshot = json_decode( (string) ( $detail['snapshot_json'] ?? '' ), true );
			if ( is_array( $detail_snapshot ) ) {
				foreach ( (array) ( $detail_snapshot['event']['participant_fields'] ?? array() ) as $field ) {
					$key = sanitize_key( $field['key'] ?? '' );
					$label = sanitize_text_field( $field['label'] ?? '' );
					if ( $key && $label ) $detail_field_labels[ $key ] = $label;
				}
				$detail_marketing_requested = ! empty( $detail_snapshot['event']['marketing_enabled'] );
			}
		}
		?>
		<div class="wrap"><h1>Iscrizioni</h1>
		<p>Registro locale autorevole con replica firmata sul registro Workspace. La spedizione segue la modalità email configurata dall’amministratore.</p>
		<ul class="subsubsub" aria-label="Riepilogo repliche Workspace"><li><strong><?php echo esc_html( 'Sincronizzate: ' . $workspace_counts['SYNCED'] ); ?></strong> | </li><li><strong><?php echo esc_html( 'In attesa: ' . $workspace_counts['PENDING'] ); ?></strong></li></ul><div class="clear"></div>
		<?php if ( isset( $_GET['mi_workspace_retry'] ) ) : ?>
		<?php $retry_result = sanitize_key( wp_unslash( $_GET['mi_workspace_retry'] ) ); ?>
		<?php $retry_messages = array( 'synced' => 'Replica Workspace sincronizzata.', 'started' => 'Richiesta di aggiornamento avviata. La proiezione aggregata dell’evento viene elaborata in background; il registro locale resta autorevole fino alla conferma.', 'queued' => 'Replica Workspace riaccodata. Il registro locale resta autorevole durante il nuovo tentativo.', 'pending' => 'Non è stato possibile avviare la replica Workspace. Consulta i dettagli tecnici dell’iscrizione.' ); ?>
		<?php $retry_class = in_array( $retry_result, array( 'started', 'queued' ), true ) ? 'notice-info' : ( 'pending' === $retry_result ? 'notice-warning' : 'notice-success' ); ?>
		<div class="notice <?php echo esc_attr( $retry_class ); ?>"><p><?php echo esc_html( $retry_messages[ $retry_result ] ?? $retry_messages['pending'] ); ?></p></div>
		<?php endif; ?>
		<form method="get" class="mi-admin-filters">
		<input type="hidden" name="post_type" value="<?php echo esc_attr( MI_Event_Post_Type::EVENT_TYPE ); ?>">
		<input type="hidden" name="page" value="mi-registrations">
		<label for="mi-event-filter">Evento</label>
		<select id="mi-event-filter" name="event_id"><option value="0">Tutti gli eventi</option><?php foreach ( $visible_events as $visible_event ) : ?><option value="<?php echo esc_attr( $visible_event->ID ); ?>" <?php selected( $event_id, $visible_event->ID ); ?>><?php echo esc_html( $visible_event->post_title ); ?></option><?php endforeach; ?></select>
		<label for="mi-search">Ricerca</label>
		<input id="mi-search" type="search" name="mi_search" value="<?php echo esc_attr( $search ); ?>" placeholder="Codice, referente, partecipante, email o telefono">
		<label for="mi-workspace-filter">Workspace</label>
		<select id="mi-workspace-filter" name="mi_workspace_status"><option value="">Tutti gli stati</option><option value="PENDING" <?php selected( $workspace_filter, 'PENDING' ); ?>>In attesa</option><option value="SYNCED" <?php selected( $workspace_filter, 'SYNCED' ); ?>>Sincronizzate</option></select>
		<button class="button">Filtra</button>
		<a class="button" href="<?php echo esc_url( admin_url( 'edit.php?post_type=' . MI_Event_Post_Type::EVENT_TYPE . '&page=mi-registrations' ) ); ?>">Azzera</a>
		<?php $export_url = wp_nonce_url( add_query_arg( array( 'action' => 'mi_export_registrations', 'event_id' => $event_id, 'mi_search' => $search, 'mi_workspace_status' => $workspace_filter ), admin_url( 'admin-post.php' ) ), 'mi_export_registrations' ); ?>
		<a class="button button-secondary" href="<?php echo esc_url( $export_url ); ?>">Esporta CSV filtrato</a>
		</form>
		<div class="mi-responsive-table"><table class="widefat mi-bookings-table"><thead><tr><th>Iscrizione</th><th>Evento</th><th>Referente</th><th>Stato</th><th>Data</th><th>Pagamenti</th><th><span class="screen-reader-text">Azioni</span></th></tr></thead><tbody>
		<?php if ( ! $rows ) : ?><tr><td colspan="7">Nessuna iscrizione.</td></tr><?php endif; ?>
		<?php foreach ( $rows as $row ) : ?>
		<?php $detail_url = add_query_arg( array( 'post_type' => MI_Event_Post_Type::EVENT_TYPE, 'page' => 'mi-registrations', 'event_id' => $event_id, 'mi_search' => $search, 'mi_workspace_status' => $workspace_filter, 'paged' => $page, 'registration_id' => (int) $row['id'] ), admin_url( 'edit.php' ) ); ?>
		<?php $event_start = get_post_meta( (int) $row['event_id'], '_mi_event_starts_at', true ); $row_participant_count = in_array( $row['status'], array( 'CANCELLED', 'EXPIRED' ), true ) ? 0 : ( array_key_exists( (int) $row['id'], $active_counts ) ? $active_counts[(int) $row['id']] : (int) $row['total_qty'] ); ?><tr><td><a class="mi-booking-code" data-mi-booking-open href="<?php echo esc_url( $detail_url ); ?>"><?php echo esc_html( $row['order_code'] ); ?></a><small><?php echo esc_html( $row_participant_count . ( 1 === $row_participant_count ? ' partecipante attivo' : ' partecipanti attivi' ) ); ?></small></td><td><strong><?php echo esc_html( get_the_title( (int) $row['event_id'] ) ); ?></strong><small><?php echo esc_html( $event_start ? self::formatta_data_locale( $event_start ) : 'Data da definire' ); ?></small></td><td><strong><?php echo esc_html( $row['buyer_first_name'] . ' ' . $row['buyer_last_name'] ); ?></strong><small><?php echo esc_html( $row['buyer_email'] ); ?></small></td><td><span class="mi-status-pill mi-status-<?php echo esc_attr( sanitize_html_class( strtolower( $row['status'] ) ) ); ?>"><?php echo esc_html( self::etichetta_stato( $row['status'] ) ); ?></span></td><td><?php echo esc_html( self::formatta_data_locale( $row['created_at'] ) ); ?></td><td><?php $amounts = self::registration_amounts( $row, $list_positions[(int) $row['id']] ?? null ); ?>
			<strong><?php echo esc_html( array_shift( $amounts ) ); ?></strong>
			<?php foreach ( $amounts as $line ) : ?><small><?php echo esc_html( $line ); ?></small><?php endforeach; ?></td><td><a class="button button-small" data-mi-booking-open href="<?php echo esc_url( $detail_url ); ?>">Apri</a></td></tr>
		<?php endforeach; ?>
		</tbody></table></div><?php self::render_pagination( $page, $per_page, $total_rows ); ?>
		<?php if ( $detail ) : ?>
		<?php $detail_event_id = (int) $detail['event_id']; $detail_image = get_the_post_thumbnail_url( $detail_event_id, 'medium_large' ); $detail_event_start = get_post_meta( $detail_event_id, '_mi_event_starts_at', true ); ?>
		<div id="mi-booking-detail" class="mi-booking-detail"><hr><div class="mi-booking-title"><div><span class="mi-booking-eyebrow">Iscrizione</span><h2><?php echo esc_html( $detail['order_code'] ); ?></h2></div><a class="button" data-mi-booking-close href="<?php echo esc_url( remove_query_arg( 'registration_id' ) ); ?>">Torna all’elenco</a></div>
		<section class="mi-booking-hero">
		<div class="mi-booking-event"><?php if ( $detail_image ) : ?><img src="<?php echo esc_url( $detail_image ); ?>" alt=""><?php endif; ?><div><h3><?php echo esc_html( get_the_title( $detail_event_id ) ); ?></h3><p><?php echo esc_html( $detail_event_start ? self::formatta_data_locale( $detail_event_start ) : 'Data da definire' ); ?></p></div></div>
		<div class="mi-booking-facts"><div><span>Referente</span><strong><?php echo esc_html( $detail['buyer_first_name'] . ' ' . $detail['buyer_last_name'] ); ?></strong><small><?php echo esc_html( $detail['buyer_email'] ); ?></small></div><div><span>Stato</span><strong><?php echo esc_html( $detail_label ); ?></strong></div><div><span>Partecipanti attivi</span><strong><?php echo esc_html( (string) $active_participant_count ); ?></strong><?php if ( $inactive_participant_count ) : ?><small><?php echo esc_html( $inactive_participant_count . ( 1 === $inactive_participant_count ? ' non attivo' : ' non attivi' ) ); ?></small><?php endif; ?></div><div><span><?php echo esc_html( $detail_closed ? 'Importo storico' : 'Importo attivo' ); ?></span><strong><?php echo 'REGISTRATION_ONLY' === ( $detail['economic_mode'] ?? '' ) && 0 === (int) $detail_position['effective_total'] ? 'Evento gratuito' : esc_html( self::formatta_importo( $detail_position['effective_total'] ) ); ?></strong></div><div><span>Creata il</span><strong><?php echo esc_html( self::formatta_data_locale( $detail['created_at'] ) ); ?></strong></div><div><span>Cellulare</span><strong><?php echo esc_html( $detail['buyer_phone'] ); ?></strong></div></div>
		</section>
		<section class="mi-participants-overview"><div class="mi-section-heading"><div><span class="mi-booking-eyebrow">Persone associate</span><h3>Partecipanti</h3></div><span><?php echo esc_html( $active_participant_count . ( 1 === $active_participant_count ? ' attivo' : ' attivi' ) . ( $inactive_participant_count ? ' · ' . $inactive_participant_count . ( 1 === $inactive_participant_count ? ' non attivo' : ' non attivi' ) : '' ) ); ?></span></div>
		<?php if ( ! $participants ) : ?><p>Nessun partecipante associato.</p><?php else : ?><div class="mi-responsive-table"><table class="widefat"><thead><tr><th>Partecipante</th><th>Quota</th><th>Stato</th><th>Dati raccolti</th></tr></thead><tbody><?php foreach ( $participants as $participant ) : ?><?php $participant_answers = json_decode( (string) $participant['extra_json'], true ); $participant_answers = is_array( $participant_answers ) ? $participant_answers : array(); $participant_status_label = 'CANCELLED' === ( $participant['status'] ?? '' ) ? 'Annullata individualmente' : ( 'EXPIRED' === ( $participant['status'] ?? '' ) ? 'Scaduta per mancato pagamento' : ( $detail_closed ? ( 'EXPIRED' === $detail['status'] ? 'Scaduta con l’iscrizione' : 'Annullata con l’iscrizione' ) : 'Attiva' ) ); ?><tr><td><strong><?php echo esc_html( $participant['first_name'] . ' ' . $participant['last_name'] ); ?></strong></td><td><?php echo esc_html( $participant['ticket_type_code'] ?: 'Quota storica' ); ?></td><td><?php echo esc_html( $participant_status_label ); ?></td><td><?php echo esc_html( $participant_answers ? count( $participant_answers ) . ' campi' : 'Solo nome e cognome' ); ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></section>
		<div class="mi-registration-workspace">
		<h3>Dati utili alla gestione</h3>
		<table class="widefat striped mi-registration-summary"><tbody>
		<tr><th scope="row">Evento</th><td><?php echo esc_html( get_the_title( (int) $detail['event_id'] ) ); ?></td></tr>
		<tr><th scope="row">Stato</th><td><?php echo esc_html( $detail_label ); ?></td></tr>
		<?php if ( $detail['expires_at'] ) : ?><tr><th scope="row">Scadenza iscrizione</th><td><?php echo esc_html( self::formatta_data_locale( $detail['expires_at'] ) ); ?></td></tr><?php endif; ?>
		<tr><th scope="row">Referente</th><td><?php echo esc_html( $detail['buyer_first_name'] . ' ' . $detail['buyer_last_name'] ); ?></td></tr>
		<tr><th scope="row">Email</th><td><?php echo esc_html( $detail['buyer_email'] ); ?></td></tr>
		<tr><th scope="row">Cellulare</th><td><?php echo esc_html( $detail['buyer_phone'] ); ?></td></tr>
		<?php if ( $detail['special_requests'] ) : ?><tr><th scope="row">Richieste particolari</th><td><?php echo nl2br( esc_html( $detail['special_requests'] ) ); ?></td></tr><?php endif; ?>
		<?php if ( $detail_marketing_requested ) : ?><tr><th scope="row">Future iniziative</th><td><?php echo esc_html( $detail['marketing_consent_id'] ? 'Consenso prestato' : 'Consenso non prestato' ); ?></td></tr><?php endif; ?>
		<?php if ( 'REGISTRATION_ONLY' !== $detail['economic_mode'] || (int) $detail['total_cents'] > 0 ) : ?>
		<tr><th scope="row">Modalità di pagamento richiesta</th><td><?php echo esc_html( self::etichetta_modalita_economica( $detail['economic_mode'] ) ); ?></td></tr>
		<tr><th scope="row"><?php echo esc_html( $detail_closed ? 'Totale storico attribuito alle persone' : 'Totale delle persone attive' ); ?></th><td><?php echo esc_html( self::formatta_importo( $detail_position['effective_total'] ) ); ?></td></tr>
		<?php if ( ! $detail_closed && (int) $detail_position['effective_total'] !== (int) $detail['total_cents'] ) : ?><tr><th scope="row">Totale storico dell’iscrizione</th><td><?php echo esc_html( self::formatta_importo( $detail['total_cents'] ) ); ?></td></tr><?php endif; ?>
		<?php $detail_initial_due = ! empty( $detail_position['individual_known'] ) ? (int) $detail_position['individual_deposit_due'] : (int) $detail['initial_due_cents']; ?>
		<?php if ( $detail_initial_due > 0 ) : ?><tr><th scope="row"><?php echo esc_html( $detail_closed ? 'Primo versamento storico' : 'Primo versamento attivo' ); ?></th><td><?php echo esc_html( self::formatta_importo( $detail_initial_due ) ); ?></td></tr><?php endif; ?>
		<?php $detail_second_installment = max( 0, (int) $detail_position['effective_total'] - $detail_initial_due ); ?>
		<?php if ( 'DEPOSIT_BALANCE' === $detail['economic_mode'] && $detail_second_installment > 0 ) : ?><tr><th scope="row"><?php echo esc_html( $detail_closed ? 'Seconda rata storica pianificata' : 'Seconda rata pianificata per le persone attive' ); ?></th><td><?php echo esc_html( self::formatta_importo( $detail_second_installment ) ); ?></td></tr><?php endif; ?>
		<tr><th scope="row"><?php echo esc_html( $detail_closed ? 'Versato netto storico attribuito alle persone' : 'Versato attribuito alle persone attive' ); ?></th><td><?php echo esc_html( self::formatta_importo( $detail_position['effective_paid'] ) ); ?></td></tr>
		<tr><th scope="row"><?php echo esc_html( $detail_closed ? 'Differenza contabile storica (non richiesta)' : 'Saldo residuo delle persone attive' ); ?></th><td><strong><?php echo esc_html( self::formatta_importo( $detail_position['effective_balance'] ) ); ?></strong></td></tr>
		<?php endif; ?>
		</tbody></table>
		</div>
		<?php if ( 'payment_expiry_review_required' === ( $detail['workspace_last_error'] ?? '' ) ) : ?><div class="notice notice-warning inline"><p><strong>Scadenza da verificare:</strong> i pagamenti non sono attribuibili con certezza ai singoli partecipanti. Nessuno è stato fatto decadere automaticamente; verifica le quote e i versamenti prima di decidere come procedere.</p></div><?php elseif ( 'payment_deadline_review_required' === ( $detail['workspace_last_error'] ?? '' ) ) : ?><div class="notice notice-warning inline"><p><strong>Scadenza da verificare:</strong> non è stato possibile confermare l’origine del termine di pagamento. Nessuno è stato fatto decadere automaticamente; verifica la scadenza prima di procedere.</p></div><?php endif; ?>
		<details class="mi-registration-technical">
		<summary>Dettagli tecnici</summary>
		<p>Informazioni utili per assistenza, controlli e sincronizzazione. Non servono per la gestione ordinaria.</p>
		<table class="widefat striped"><tbody>
		<tr><th scope="row">Codice iscrizione</th><td><code><?php echo esc_html( $detail['order_code'] ); ?></code></td></tr>
		<tr><th scope="row">Workspace</th><td><?php echo esc_html( $detail['workspace_status'] ); ?></td></tr>
		<tr><th scope="row">Tentativi Workspace</th><td><?php echo esc_html( (string) (int) $detail['workspace_attempts'] ); ?></td></tr>
		<tr><th scope="row">Ultimo errore Workspace</th><td><?php echo esc_html( $detail['workspace_last_error'] ?: 'Nessuno' ); ?></td></tr>
		<tr><th scope="row">Sincronizzata il</th><td><?php echo esc_html( $detail['workspace_synced_at'] ?: 'Non ancora sincronizzata' ); ?></td></tr>
		<tr><th scope="row">Revisione evento</th><td><?php echo esc_html( $detail['event_revision_id'] ?: 'Storica non disponibile' ); ?><?php if ( $detail['event_revision_hash'] ) : ?> · <code><?php echo esc_html( substr( $detail['event_revision_hash'], 0, 16 ) ); ?></code><?php endif; ?></td></tr>
		<tr><th scope="row">Consenso privacy</th><td><?php echo esc_html( $detail['privacy_consent_id'] ?: 'Storico non disponibile' ); ?> · versione <?php echo esc_html( $detail['privacy_policy_version'] ?: '—' ); ?> · <?php echo esc_html( $detail['privacy_accepted_at'] ?: '—' ); ?></td></tr>
		<tr><th scope="row">Consenso future iniziative</th><td><?php echo esc_html( $detail['marketing_consent_id'] ? $detail['marketing_consent_id'] . ' · ' . $detail['marketing_accepted_at'] : 'Non prestato' ); ?></td></tr>
		<tr><th scope="row">Posti liberati il</th><td><?php echo esc_html( $detail['capacity_released_at'] ?: 'Non liberati' ); ?></td></tr>
		</tbody></table>
		</details>
		<?php if ( $payment_rows || in_array( $detail['economic_mode'], array( 'FULL_PAYMENT', 'DEPOSIT_BALANCE' ), true ) ) self::registration_movements( $payment_rows ); ?>
		<p class="notice notice-info" style="max-width:900px;padding:12px"><strong>Gestione nel portale.</strong> Pagamenti, rimborsi, variazioni e ritiri si registrano dalla scheda dell’iscrizione. Nel foglio Google puoi correggere le celle azzurre e confermarle con Sincronizza.</p>
		<details class="mi-admin-details"><summary>Tipologie e opzioni dell’iscrizione</summary><div class="mi-responsive-table">
		<?php $detail_order_options = json_decode( (string) ( $detail['order_options_json'] ?? '' ), true ); if ( ! is_array( $detail_order_options ) && $registration_items ) { $detail_order_options = json_decode( (string) $registration_items[0]['options_json'], true ); } $detail_order_options = is_array( $detail_order_options ) ? $detail_order_options : array(); ?>
		<?php if ( $detail_order_options ) : ?><p><strong>Opzioni dell’iscrizione:</strong> <?php echo esc_html( implode( ', ', array_map( static function ( $option ) { return ( $option['name'] ?? $option['code'] ?? 'Opzione' ) . ' × ' . absint( $option['quantity'] ?? 0 ); }, $detail_order_options ) ) ); ?></p><?php else : ?><p>Nessuna opzione dell’iscrizione.</p><?php endif; ?>
		<?php if ( ! $registration_items ) : ?><p>Nessuna tipologia storica disponibile.</p><?php else : ?><table class="widefat striped" style="max-width:900px"><thead><tr><th>Codice</th><th>Nome</th><th>Quantità</th><th>Prezzo unitario</th></tr></thead><tbody><?php foreach ( $registration_items as $registration_item ) : ?><tr><td><code><?php echo esc_html( $registration_item['ticket_type_code'] ); ?></code></td><td><?php echo esc_html( $registration_item['ticket_type_name'] ?: 'Nome storico non disponibile' ); ?></td><td><?php echo esc_html( $registration_item['quantity'] ); ?></td><td><?php echo esc_html( self::formatta_importo( $registration_item['unit_price_cents'] ) ); ?></td></tr><?php endforeach; ?></tbody></table><?php endif; ?>
		</div></details><?php if ( 'SYNCED' !== $detail['workspace_status'] ) : ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin:16px 0">
		<input type="hidden" name="action" value="mi_retry_workspace">
		<input type="hidden" name="registration_id" value="<?php echo esc_attr( $detail_id ); ?>">
		<?php wp_nonce_field( 'mi_retry_workspace_' . $detail_id ); ?>
		<button class="button button-secondary">Riaccoda replica Workspace</button>
		<button class="button button-secondary" name="sync_now" value="1">Avvia aggiornamento Workspace</button>
		</form>
		<?php endif; ?>
		<details class="mi-admin-details"><summary>Storico stato</summary><div class="mi-responsive-table">
		<?php if ( ! $registration_events ) : ?><p>Nessun evento di audit disponibile per questa iscrizione storica.</p><?php else : ?><table class="widefat striped" style="max-width:900px"><thead><tr><th>Data UTC</th><th>Evento</th><th>Da</th><th>A</th><th>Attore</th></tr></thead><tbody><?php foreach ( $registration_events as $registration_event ) : ?><tr><td><?php echo esc_html( $registration_event['created_at'] ); ?></td><td><?php echo esc_html( strtoupper( $registration_event['event_type'] ) ); ?></td><td><?php echo esc_html( strtoupper( $registration_event['from_status'] ?: '—' ) ); ?></td><td><?php echo esc_html( strtoupper( $registration_event['to_status'] ?: '—' ) ); ?></td><td><?php echo esc_html( $registration_event['actor_label'] ?: '—' ); ?></td></tr><?php endforeach; ?></tbody></table><?php endif; ?>
		</div></details><h3>Dati dei partecipanti</h3>
		<?php if ( ! $participants ) : ?><p>Nessun partecipante associato.</p><?php endif; ?>
		<?php $catalog = MI_Field_Schema::catalog(); ?>
		<?php foreach ( $participants as $position => $participant ) : ?>
		<?php $answers = json_decode( (string) $participant['extra_json'], true ); $answers = is_array( $answers ) ? $answers : array(); $participant_options = json_decode( (string) $participant['options_json'], true ); $participant_options = is_array( $participant_options ) ? $participant_options : array(); ?>
		<h4><?php echo esc_html( ( $position + 1 ) . '. ' . $participant['first_name'] . ' ' . $participant['last_name'] . ' — ' . ( $participant['ticket_type_code'] ?: 'tipologia storica non disponibile' ) . ( $participant['ticket_index'] ? ' #' . $participant['ticket_index'] : '' ) ); ?></h4>
		<?php if ( $participant_options ) : ?><p><strong>Opzioni:</strong> <?php echo esc_html( implode( ', ', array_map( static function ( $option ) { return ( $option['name'] ?? $option['code'] ?? 'Opzione' ) . ' × ' . absint( $option['quantity'] ?? 0 ); }, $participant_options ) ) ); ?></p><?php endif; ?>
		<?php if ( ! $answers ) : ?><p>Nessun dato aggiuntivo raccolto.</p><?php else : ?>
		<table class="widefat striped" style="max-width:900px"><tbody>
		<?php foreach ( $answers as $key => $value ) : ?>
		<?php $label = $detail_field_labels[ $key ] ?? ( isset( $catalog[ $key ]['label'] ) ? $catalog[ $key ]['label'] : ucfirst( str_replace( '_', ' ', preg_replace( '/^custom_/', '', $key ) ) ) ); ?>
		<tr><th scope="row"><?php echo esc_html( $label ); ?></th><td><?php echo nl2br( esc_html( (string) $value ) ); ?></td></tr>
		<?php endforeach; ?>
		</tbody></table>
		<?php endif; ?>
		<?php endforeach; ?>
		</div>
		<?php endif; ?>
		</div>
		<?php
	}

	public static function riaccoda_workspace() {
		if ( ! current_user_can( 'mi_view_registrations' ) ) {
			wp_die( esc_html__( 'Accesso non consentito.', 'modulo-iscrizioni' ) );
		}
		$registration_id = isset( $_POST['registration_id'] ) ? absint( $_POST['registration_id'] ) : 0;
		check_admin_referer( 'mi_retry_workspace_' . $registration_id );
		global $wpdb;
		$table = $wpdb->prefix . 'mi_registrations';
		$registration = $wpdb->get_row( $wpdb->prepare( "SELECT event_id, workspace_status FROM {$table} WHERE id = %d", $registration_id ), ARRAY_A );
		if ( ! $registration || ! MI_Access::can_access_event( (int) $registration['event_id'] ) ) {
			wp_die( esc_html__( 'Iscrizione non accessibile.', 'modulo-iscrizioni' ) );
		}
		$immediata = isset( $_POST['sync_now'] ) && '1' === (string) wp_unslash( $_POST['sync_now'] );
		$result = $immediata
			? MI_Registration_Service::sincronizza_iscrizione_workspace( $registration_id )
			: MI_Registration_Service::accoda_iscrizione_workspace( $registration_id );
		$retry_status = 'SYNCED' === $result ? 'synced' : ( 'PENDING' === $result ? ( $immediata ? 'started' : 'queued' ) : 'pending' );
		$url = add_query_arg(
			array(
				'post_type'          => MI_Event_Post_Type::EVENT_TYPE,
				'page'               => 'mi-registrations',
				'registration_id'    => $registration_id,
				'mi_workspace_retry' => $retry_status,
			),
			admin_url( 'edit.php' )
		);
		wp_safe_redirect( $url );
		exit;
	}

	public static function export_registrations() {
		if ( ! current_user_can( 'mi_view_registrations' ) ) {
			wp_die( esc_html__( 'Accesso non consentito.', 'modulo-iscrizioni' ) );
		}
		check_admin_referer( 'mi_export_registrations' );
		global $wpdb;
		$event_id = isset( $_GET['event_id'] ) ? absint( $_GET['event_id'] ) : 0;
		$search = isset( $_GET['mi_search'] ) ? sanitize_text_field( wp_unslash( $_GET['mi_search'] ) ) : '';
		if ( $event_id && ! MI_Access::can_access_event( $event_id ) ) {
			wp_die( esc_html__( 'Accesso non consentito.', 'modulo-iscrizioni' ) );
		}
		$scope = MI_Access::event_ids();
		$allowed_events = 'ALL' === $scope ? array() : $scope;
		$conditions = array();
		$parameters = array();
		$workspace_filter = strtoupper( sanitize_key( wp_unslash( $_GET['mi_workspace_status'] ?? '' ) ) );
		if ( in_array( $workspace_filter, array( 'PENDING', 'SYNCED' ), true ) ) {
			$conditions[] = 'r.workspace_status = %s';
			$parameters[] = $workspace_filter;
		}
		if ( $event_id ) {
			$conditions[] = 'r.event_id = %d';
			$parameters[] = $event_id;
		} elseif ( 'ALL' !== $scope ) {
			$conditions[] = 'r.event_id IN (' . implode( ',', array_map( 'absint', $allowed_events ?: array( 0 ) ) ) . ')';
		}

		$where = $conditions ? 'WHERE ' . implode( ' AND ', $conditions ) : '';
		if ( $parameters ) {
			$where = $wpdb->prepare( $where, $parameters );
		}
		if ( '' !== $search ) $where .= ( $where ? ' AND ' : 'WHERE ' ) . MI_Booking_Search::sql( $search );
		$registrations = $wpdb->prefix . 'mi_registrations';
		$participants = $wpdb->prefix . 'mi_participants';
		self::download_csv( 'iscrizioni', static function ( $output ) use ( $where, $registrations, $participants ) {
			global $wpdb;
			$spool = tmpfile();
			if ( false === $spool ) throw new RuntimeException( 'File temporaneo non disponibile.' );
			try {
				$extra_keys = array(); $cursor = null;
				do {
					$page_where = $where;
					if ( $cursor ) $page_where .= ( $page_where ? ' AND ' : 'WHERE ' ) . $wpdb->prepare( '(r.id < %d OR (r.id = %d AND p.id > %d))', $cursor['id'], $cursor['id'], $cursor['participant_id'] );
					$rows = self::export_rows( "SELECT r.id, COALESCE(p.id,0) AS participant_id, r.order_code, r.event_id, r.status, r.workspace_status, r.buyer_first_name, r.buyer_last_name, r.buyer_email, r.buyer_phone, r.special_requests, r.economic_mode, r.total_cents, r.initial_due_cents, r.balance_cents, r.order_options_json, r.privacy_consent_id, r.privacy_policy_version, r.privacy_accepted_at, r.created_at, p.ticket_type_code, p.first_name, p.last_name, p.extra_json, p.options_json, p.status AS participant_status FROM {$registrations} r LEFT JOIN {$participants} p ON p.registration_id = r.id {$page_where} ORDER BY r.id DESC, p.id ASC LIMIT 500" );
					$positions = MI_Payment_Ledger::positions( $rows );
					foreach ( $rows as $row ) {
						$answers = json_decode( (string) $row['extra_json'], true );
						if ( is_array( $answers ) ) foreach ( array_keys( $answers ) as $key ) $extra_keys[$key] = true;
						$row['_position'] = $positions[$row['id']];
						$json = json_encode( $row, JSON_THROW_ON_ERROR );
						self::export_write( $spool, $json . "\n" );
					}
					if ( $rows ) $cursor = end( $rows );
				} while ( count( $rows ) === 500 );
				$extra_keys = array_keys( $extra_keys );
				$catalog = MI_Field_Schema::catalog();
				$headers = array( 'Codice iscrizione', 'Evento', 'Stato', 'Stato Workspace', 'Nome referente', 'Cognome referente', 'Email referente', 'Cellulare referente', 'Richieste particolari', 'Modalità di pagamento richiesta', 'Totale centesimi', 'Primo versamento centesimi', 'Versato centesimi', 'Saldo residuo attuale centesimi', 'Opzioni ordine JSON', 'ID consenso privacy', 'Versione informativa', 'Accettazione privacy UTC', 'Data UTC', 'Tipologia', 'Nome partecipante', 'Cognome partecipante', 'Opzioni partecipante JSON', 'Riepilogo economico prenotazione (1=sì)' );
				foreach ( $extra_keys as $key ) {
					$headers[] = isset( $catalog[ $key ]['label'] ) ? $catalog[ $key ]['label'] : 'Dato aggiuntivo (' . $key . ')';
				}
				$headers[] = 'Stato partecipante';
				$headers[] = 'Descrizione stato iscrizione';
				$headers[] = 'Descrizione sincronizzazione foglio evento';
				$headers[] = 'Descrizione stato partecipante';
				self::export_csv_line( $output, $headers, ';' );
				if ( ! rewind( $spool ) ) throw new RuntimeException( 'Lettura temporanea non disponibile.' );
				$previous_id = null;
				while ( false !== ( $json = fgets( $spool ) ) ) {
					$row = json_decode( $json, true, 512, JSON_THROW_ON_ERROR );
					$answers = json_decode( (string) $row['extra_json'], true );
					$answers = is_array( $answers ) ? $answers : array();
					$summary = $previous_id !== $row['id'];
					$previous_id = $row['id'];
					$line = array( $row['order_code'], get_the_title( (int) $row['event_id'] ), $row['status'], $row['workspace_status'], $row['buyer_first_name'], $row['buyer_last_name'], $row['buyer_email'], $row['buyer_phone'], $row['special_requests'], self::etichetta_modalita_economica( $row['economic_mode'] ), $summary ? $row['total_cents'] : '', $summary ? $row['initial_due_cents'] : '', $summary ? $row['_position']['paid'] : '', $summary ? $row['_position']['balance'] : '', $row['order_options_json'], $row['privacy_consent_id'], $row['privacy_policy_version'], $row['privacy_accepted_at'], $row['created_at'], $row['ticket_type_code'], $row['first_name'], $row['last_name'], $row['options_json'], $summary ? 1 : 0 );
					foreach ( $extra_keys as $key ) {
						$line[] = isset( $answers[ $key ] ) ? $answers[ $key ] : '';
					}
					$line[] = $row['participant_status'] ?? '';
					$line[] = self::etichetta_stato( $row['status'] );
					$line[] = array( 'PENDING' => 'In attesa di sincronizzazione', 'SYNCED' => 'Sincronizzata' )[ $row['workspace_status'] ] ?? $row['workspace_status'];
					$participant_status = $row['participant_status'] ?? '';
					$line[] = array( 'ACTIVE' => 'Partecipazione attiva', 'CANCELLED' => 'Partecipazione annullata', 'EXPIRED' => 'Partecipazione scaduta' )[ $participant_status ] ?? $participant_status;
					self::export_csv_line( $output, array_map( array( __CLASS__, 'safe_csv_value' ), $line ), ';' );
				}
				if ( ! feof( $spool ) ) throw new RuntimeException( 'Lettura temporanea incompleta.' );
			} finally { fclose( $spool ); }
		} );
	}

	/** Prepara una vista InnoDB coerente prima di inviare i dati della risposta. */
	private static function download_csv( $name, callable $build ) {
		global $wpdb;
		$output = tmpfile();
		if ( false === $output ) wp_die( 'File temporaneo non disponibile. Riprova.' );
		$transaction = false;
		try {
			if ( false === $wpdb->query( 'SET TRANSACTION ISOLATION LEVEL REPEATABLE READ' ) || false === $wpdb->query( 'START TRANSACTION WITH CONSISTENT SNAPSHOT, READ ONLY' ) ) throw new RuntimeException( 'Snapshot non disponibile.' );
			$transaction = true;
			self::export_write( $output, "\xEF\xBB\xBF" );
			$build( $output );
			if ( false === $wpdb->query( 'COMMIT' ) ) throw new RuntimeException( 'Snapshot incompleto.' );
			$transaction = false;
			if ( ! rewind( $output ) ) throw new RuntimeException( 'CSV non disponibile.' );
		} catch ( Throwable $error ) {
			if ( $transaction ) $wpdb->query( 'ROLLBACK' );
			fclose( $output );
			wp_die( 'Esportazione non completata. Riprova.' );
			return;
		}
		header( 'Content-Type: text/csv; charset=UTF-8' );
		header( 'Content-Disposition: attachment; filename="' . $name . '-' . gmdate( 'Y-m-d' ) . '.csv"' );
		try { fpassthru( $output ); } finally { fclose( $output ); }
		exit;
	}

	private static function export_rows( $query ) {
		global $wpdb;
		$rows = $wpdb->get_results( $query, ARRAY_A );
		if ( $wpdb->last_error || ! is_array( $rows ) ) throw new RuntimeException( 'Lettura export non disponibile.' );
		return $rows;
	}

	private static function export_write( $stream, $text ) {
		$length = strlen( $text ); $written = 0;
		while ( $written < $length ) {
			$bytes = fwrite( $stream, substr( $text, $written ) );
			if ( false === $bytes || 0 === $bytes ) throw new RuntimeException( 'Scrittura export incompleta.' );
			$written += $bytes;
		}
	}

	private static function export_csv_line( $stream, array $line, $separator ) {
		if ( false === fputcsv( $stream, $line, $separator ) ) throw new RuntimeException( 'Scrittura CSV incompleta.' );
	}

	private static function safe_csv_value( $value ) {
		$value = (string) $value;
		return preg_match( '/^[=+\-@\t\r\n]/', $value ) ? "'" . $value : $value;
	}

	private static function formatta_importo( $cents ) {
		return number_format_i18n( max( 0, (int) $cents ) / 100, 2 ) . ' €';
	}

	private static function formatta_importo_firmato( $cents ) {
		return number_format_i18n( (int) $cents / 100, 2 ) . ' €';
	}

	private static function formatta_data_locale( $value ) {
		$value = trim( (string) $value );
		if ( '' === $value ) return '—';
		$timezone = wp_timezone();
		$formats = false !== strpos( $value, 'T' )
			? array( 'Y-m-d\\TH:i:s', 'Y-m-d\\TH:i' )
			: array( 'Y-m-d H:i:s', 'Y-m-d H:i' );
		$source_timezone = false !== strpos( $value, 'T' ) ? $timezone : new DateTimeZone( 'UTC' );
		foreach ( $formats as $format ) {
			$date = DateTimeImmutable::createFromFormat( '!' . $format, $value, $source_timezone );
			if ( $date instanceof DateTimeImmutable ) return wp_date( 'd M Y, H:i', $date->getTimestamp(), $timezone );
		}
		return $value;
	}

	private static function render_pagination( $page, $per_page, $total_rows ) {
		$total_pages = (int) ceil( max( 0, (int) $total_rows ) / max( 1, (int) $per_page ) );
		if ( $total_pages < 2 ) return;
		$base = str_replace( '999999999', '%#%', esc_url_raw( add_query_arg( 'paged', 999999999, remove_query_arg( array( 'registration_id', 'paged' ) ) ) ) );
		echo '<nav class="tablenav-pages" aria-label="Navigazione pagine">' . wp_kses_post( paginate_links( array( 'base' => $base, 'format' => '', 'current' => max( 1, (int) $page ), 'total' => $total_pages, 'prev_text' => '‹ Precedente', 'next_text' => 'Successiva ›', 'type' => 'plain' ) ) ) . '</nav>';
	}

	private static function parse_importo_centesimi( $raw ) {
		$cents = MI_Amount::cents( $raw );
		return null !== $cents && $cents > 0 ? $cents : null;
	}

	private static function payment_where( $event_id, $source, $transaction, $from, $to ) {
		$scope = MI_Access::event_ids();
		$conditions = array();
		$parameters = array();
		if ( $event_id ) {
			if ( ! MI_Access::can_access_event( $event_id ) ) return array( 'WHERE 1 = 0', array() );
			$conditions[] = 'r.event_id = %d'; $parameters[] = $event_id;
		} elseif ( 'ALL' !== $scope ) {
			$allowed = $scope;
			$conditions[] = 'r.event_id IN (' . implode( ',', array_map( 'absint', $allowed ?: array( 0 ) ) ) . ')';
		}
		if ( $source ) { $conditions[] = 'p.payment_source = %s'; $parameters[] = $source; }
		if ( $transaction ) { $conditions[] = 'p.transaction_kind = %s'; $parameters[] = $transaction; }
		// Le date del modulo sono giorni di calendario locali; le registrazioni contabili usano UTC.
		foreach ( array( 'from' => $from, 'to' => $to ) as $boundary => $input ) {
			if ( ! $input ) continue;
			$date = DateTimeImmutable::createFromFormat( '!Y-m-d', $input, wp_timezone() );
			if ( ! $date || $date->format( 'Y-m-d' ) !== $input ) return array( 'WHERE 1 = 0', array() );
			if ( 'to' === $boundary ) $date = $date->modify( '+1 day' );
			$conditions[] = 'from' === $boundary ? 'p.effective_at >= %s' : 'p.effective_at < %s';
			$parameters[] = $date->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
		}
		return array( $conditions ? 'WHERE ' . implode( ' AND ', $conditions ) : '', $parameters );
	}

	private static function totale_pagamenti( $registration_id ) {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(SUM(CASE WHEN transaction_kind = 'REFUND' THEN -amount_cents ELSE amount_cents END), 0) FROM {$wpdb->prefix}mi_payments WHERE registration_id = %d", $registration_id ) );
	}

	private static function contiene_numero_carta( $value ) {
		preg_match_all( '/(?:\d[ -]?){13,19}/', (string) $value, $matches );
		foreach ( $matches[0] as $match ) {
			$digits = preg_replace( '/\D/', '', $match );
			$sum = 0; $alternate = false;
			for ( $index = strlen( $digits ) - 1; $index >= 0; $index-- ) { $digit = (int) $digits[ $index ]; if ( $alternate ) { $digit *= 2; if ( $digit > 9 ) { $digit -= 9; } } $sum += $digit; $alternate = ! $alternate; }
			if ( strlen( $digits ) >= 13 && strlen( $digits ) <= 19 && 0 === $sum % 10 ) { return true; }
		}
		return false;
	}

	private static function etichetta_modalita_economica( $mode ) {
		$labels = array( 'REGISTRATION_ONLY' => 'Nessun pagamento previsto', 'PRICE_ONLY' => 'Prezzo solamente informativo', 'FULL_PAYMENT' => 'Pagamento completo richiesto', 'DEPOSIT_BALANCE' => 'Caparra richiesta, saldo successivo' );
		return $labels[ $mode ] ?? 'Nessun pagamento previsto';
	}

	private static function etichetta_stato( $status ) {
		$labels = array( 'PENDING_PAYMENT' => 'Da pagare', 'CONFIRMED' => 'Confermata', 'TRAVEL_PENDING' => 'In attesa di passaggio', 'WAITLISTED' => 'Lista d’attesa', 'WAITLIST_OFFERED' => 'Posto proposto', 'CANCELLED' => 'Annullata', 'EXPIRED' => 'Scaduta' );
		return $labels[ $status ] ?? (string) $status;
	}

	public static function outbox_page() {
		if ( ! current_user_can( 'mi_view_registrations' ) ) {
			wp_die( esc_html__( 'Accesso non consentito.', 'modulo-iscrizioni' ) );
		}
		global $wpdb;
		$table = $wpdb->prefix . 'mi_email_outbox';
		$registrations = $wpdb->prefix . 'mi_registrations';
		$detail_id = isset( $_GET['email_id'] ) ? absint( $_GET['email_id'] ) : 0;
		// Gli avvisi evento hanno registration_id=0; l'ambito si ricava dall'istantanea salvata.
		$event_expression = "COALESCE(r.event_id, CASE WHEN JSON_VALID(o.payload_json) THEN CAST(JSON_UNQUOTE(JSON_EXTRACT(o.payload_json, '$.event_id')) AS UNSIGNED) ELSE 0 END)";
		$scope = MI_Access::event_ids();
		if ( 'ALL' === $scope ) {
			$where = '';
		} else {
			$allowed_events = $scope;
			$where = 'WHERE ' . $event_expression . ' IN (' . implode( ',', array_map( 'absint', $allowed_events ?: array( 0 ) ) ) . ')';
		}
		$rows = $wpdb->get_results( "SELECT o.id, o.registration_id, o.recipient, o.template_type, o.status, o.attempts, o.last_error, o.sent_at, o.created_at FROM {$table} o LEFT JOIN {$registrations} r ON r.id = o.registration_id {$where} ORDER BY o.id DESC LIMIT 100", ARRAY_A );
		$detail = null;
		if ( $detail_id ) {
			$detail = $wpdb->get_row( $wpdb->prepare( "SELECT o.*, {$event_expression} AS event_id FROM {$table} o LEFT JOIN {$registrations} r ON r.id = o.registration_id WHERE o.id = %d", $detail_id ), ARRAY_A );
			if ( ! $detail || ( 'ALL' !== $scope && ! MI_Access::can_access_event( (int) $detail['event_id'] ) ) ) {
				wp_die( esc_html__( 'Accesso non consentito.', 'modulo-iscrizioni' ) );
			}
		}
		?>
		<div class="wrap"><h1>Coda email</h1><p>Lo stato <code>TEST_SENT</code> indica una prova accettata da Google. Le vecchie righe <code>SENT</code> possono includere prove precedenti a questa distinzione; controllare il contenuto conservato. Lo stato <code>PREVIEW</code> non viene spedito; <code>TEST_PENDING</code> indica un’email destinata esclusivamente alla casella di prova; <code>PENDING</code> indica un invio operativo al destinatario reale.</p>
		<?php
		$retry_result = sanitize_key( wp_unslash( $_GET['mi_esito'] ?? '' ) );
		$retry_messages = array(
			'riaccodata' => 'Email rimessa in coda. La consegna verrà elaborata in background.',
			'riaccoda_non_disponibile' => 'Email non riaccodata: non è più in stato fallito oppure non è disponibile. Aggiorna la pagina per verificarne lo stato.',
			'riaccoda_errore' => 'Errore durante la riaccodatura. Nessuna riaccodatura confermata: riprova dopo aver verificato lo stato.',
		);
		if ( isset( $retry_messages[$retry_result] ) ) : ?>
		<div class="notice <?php echo 'riaccodata' === $retry_result ? 'notice-success' : 'notice-warning'; ?>"><p><?php echo esc_html( $retry_messages[$retry_result] ); ?></p></div>
		<?php endif; ?>
		<?php if ( current_user_can( 'manage_options' ) ) : ?>
		<?php $regeneration_message = get_transient( 'mi_rigenerazione_email_' . get_current_user_id() ); if ( $regeneration_message ) : ?><div class="notice notice-info"><p><?php echo esc_html( $regeneration_message ); ?></p></div><?php delete_transient( 'mi_rigenerazione_email_' . get_current_user_id() ); endif; ?>
		<?php $recovery_message = get_transient( 'mi_recupero_pubblicazione_' . get_current_user_id() ); if ( $recovery_message ) : ?><div class="notice notice-info"><p><?php echo esc_html( $recovery_message ); ?></p></div><?php delete_transient( 'mi_recupero_pubblicazione_' . get_current_user_id() ); endif; ?>
		<details><summary>Recupera notifica di pubblicazione</summary><p>Prepara l’email di congratulazioni al recapito del gruppo e alla segreteria per l’evento selezionato, con lo stile stabilito e la modalità email attuale. Le notifiche già presenti non vengono duplicate.</p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"><input type="hidden" name="action" value="mi_recupera_pubblicazione"><?php wp_nonce_field( 'mi_recupera_pubblicazione' ); ?><label for="mi-recovery-event">Evento pubblicato</label> <select id="mi-recovery-event" name="event_id" required><option value="">Seleziona evento</option>
		<?php foreach ( get_posts( array( 'post_type' => MI_Event_Post_Type::EVENT_TYPE, 'post_status' => 'publish', 'numberposts' => -1 ) ) as $recovery_event ) : if ( ! MI_Access::can_access_event( $recovery_event->ID ) ) continue; ?><option value="<?php echo esc_attr( $recovery_event->ID ); ?>"><?php echo esc_html( $recovery_event->post_title . ' (#' . $recovery_event->ID . ')' ); ?></option><?php endforeach; ?>
		</select> <button class="button">Prepara notifica evento</button></form></details>
		<?php endif; ?>
		<h2>Comunicazioni programmate</h2>
		<?php $scheduled = MI_Email_Jobs::scheduled_jobs(); if ( $scheduled ) : ?>
		<table class="widefat striped"><thead><tr><th>Invio previsto (ora italiana)</th><th>Evento</th><th>Comunicazione</th><th>Destinatari previsti</th></tr></thead><tbody>
		<?php foreach ( $scheduled as $job ) : ?>
		<tr><td><?php echo esc_html( wp_date( 'd/m/Y H:i', $job['start_at'], new DateTimeZone( 'Europe/Rome' ) ) ); ?></td>
		<td><?php echo esc_html( get_the_title( $job['event_id'] ) ); ?></td>
		<td><?php echo esc_html( $job['label'] ); ?></td>
		<td><?php echo esc_html( (int) $job['total'] ); ?></td></tr>
		<?php endforeach; ?></tbody></table>
		<?php else : ?><p>Nessuna comunicazione programmata.</p><?php endif; ?>
		<h2>Consegne individuali</h2>
		<div class="mi-responsive-table" tabindex="0" role="region" aria-label="Coda email"><table class="widefat striped"><thead><tr><th>ID</th><th>Iscrizione</th><th>Destinatario</th><th>Modello</th><th>Stato</th><th>Tentativi</th><th>Ultimo errore</th><th>Inviata il</th><th>Data UTC</th><th></th></tr></thead><tbody>
		<?php if ( ! $rows ) : ?><tr><td colspan="10">Coda vuota.</td></tr><?php endif; ?>
		<?php foreach ( $rows as $row ) : ?><?php $preview_url = add_query_arg( array( 'post_type' => MI_Event_Post_Type::EVENT_TYPE, 'page' => 'mi-email-outbox', 'email_id' => (int) $row['id'] ), admin_url( 'edit.php' ) ); ?><tr><td><?php echo esc_html( $row['id'] ); ?></td><td><?php echo esc_html( $row['registration_id'] ); ?></td><td><?php echo esc_html( $row['recipient'] ); ?></td><td><?php echo esc_html( $row['template_type'] ); ?></td><td><?php echo esc_html( $row['status'] ); ?></td><td><?php echo esc_html( $row['attempts'] ); ?></td><td><?php echo esc_html( $row['last_error'] ?: 'Nessuno' ); ?></td><td><?php echo esc_html( $row['sent_at'] ?: 'Non inviata' ); ?></td><td><?php echo esc_html( $row['created_at'] ); ?></td><td><a href="<?php echo esc_url( $preview_url ); ?>">Apri dettaglio</a><?php if ( current_user_can( 'manage_options' ) && in_array( $row['status'], array( 'FAILED', 'TEST_FAILED' ), true ) ) : ?><form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline;margin-left:8px"><input type="hidden" name="action" value="mi_riaccoda_email"><input type="hidden" name="email_id" value="<?php echo esc_attr( $row['id'] ); ?>"><?php wp_nonce_field( 'mi_riaccoda_email' ); ?><button class="button-link">Riaccoda</button></form><?php endif; ?></td></tr><?php endforeach; ?>
		</tbody></table></div>
		<?php if ( $detail ) : ?><?php $payload = json_decode( (string) $detail['payload_json'], true ); $preview = is_array( $payload ) && isset( $payload['email_preview'] ) && is_array( $payload['email_preview'] ) ? $payload['email_preview'] : array(); ?>
		<?php self::cancellation_diagnostics( $detail, is_array( $payload ) ? $payload : array() ); ?>
		<hr><h2>Anteprima email conservata</h2>
		<?php if ( current_user_can( 'manage_options' ) && in_array( $detail['status'], array( 'FAILED', 'TEST_FAILED' ), true ) ) : ?>
		<details><summary>Rigenera una consegna dopo verifica del mancato invio</summary>
		<p>Se Workspace segnala un esito incerto, verifica i messaggi inviati e il riscontro del destinatario. La normale riaccodatura mantiene la protezione dai duplicati; questa azione crea una nuova consegna e conserva quella precedente nel registro.</p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="mi_rigenera_email"><input type="hidden" name="email_id" value="<?php echo esc_attr( $detail['id'] ); ?>"><?php wp_nonce_field( 'mi_rigenera_email' ); ?>
		<p><label><input type="checkbox" name="verified_not_sent" value="1" required> Ho verificato che questa email non è stata consegnata.</label></p>
		<p><label>Esito della verifica e motivo<br><textarea name="reason" required maxlength="500" rows="3" cols="70"></textarea></label></p>
		<button class="button">Rigenera consegna</button></form></details>
		<?php endif; ?>
		<?php if ( ! empty( $payload['delivery_regeneration'] ) && is_array( $payload['delivery_regeneration'] ) ) : ?><p><strong>Verifica amministrativa:</strong> <?php echo esc_html( wp_json_encode( $payload['delivery_regeneration'], JSON_UNESCAPED_UNICODE ) ); ?></p><?php endif; ?>
		<?php $economic_summary = is_array( $payload ) && isset( $payload['economic_summary'] ) && is_array( $payload['economic_summary'] ) ? $payload['economic_summary'] : array(); ?>
		<?php if ( $economic_summary ) : ?><div class="card" style="max-width:900px"><h3>Riepilogo economico conservato</h3><p><strong>Totale:</strong> <?php echo esc_html( number_format_i18n( (int) $economic_summary['total_cents'] / 100, 2 ) ); ?> €</p><p><strong>Primo versamento:</strong> <?php echo esc_html( number_format_i18n( (int) $economic_summary['initial_due_cents'] / 100, 2 ) ); ?> €</p><p><strong>Saldo successivo:</strong> <?php echo esc_html( number_format_i18n( (int) $economic_summary['balance_cents'] / 100, 2 ) ); ?> €</p></div><?php endif; ?>
		<?php if ( ! $preview ) : ?><p>Questa voce precede l’introduzione delle anteprime complete.</p><?php else : ?>
		<?php if ( ! empty( $preview['identificativo'] ) && is_array( $preview['identificativo'] ) && 'NONE' !== ( $preview['identificativo']['modalita'] ?? 'NONE' ) ) : ?><p><strong>Identificativo <?php echo esc_html( $preview['identificativo']['modalita'] ); ?>:</strong> <code><?php echo esc_html( $preview['identificativo']['codice'] ?? '' ); ?></code></p><?php endif; ?>
		<p><strong>Oggetto:</strong> <?php echo esc_html( $preview['oggetto'] ?? '' ); ?></p>
		<p><strong>Preheader:</strong> <?php echo esc_html( $preview['preheader'] ?? '' ); ?></p>
		<iframe title="Anteprima email" sandbox="" referrerpolicy="no-referrer" style="width:100%;max-width:900px;height:650px;border:1px solid #ccc" srcdoc="<?php echo esc_attr( MI_Modello_Email::componi_html( $preview ) ); ?>"></iframe>
		<h3>Versione testo semplice</h3><pre style="white-space:pre-wrap;max-width:900px"><?php echo esc_html( $preview['testo'] ?? '' ); ?></pre>
		<p><small>Revisione: <code><?php echo esc_html( substr( (string) ( $preview['revisione'] ?? '' ), 0, 12 ) ); ?></code></small></p>
		<?php endif; ?><?php endif; ?>
		</div>
		<?php
	}

	/** Mostra soltanto i dati gia conservati nella notifica; non modifica la partecipazione. */
	private static function cancellation_diagnostics( array $detail, array $payload ) {
		if ( ! in_array( $detail['template_type'] ?? '', array( 'PARTICIPANT_CANCEL_SECRETARIAT', 'PARTICIPANT_CANCEL_CONFIRMATION' ), true ) ) return;
		$actor = is_string( $payload['cancellation_actor'] ?? null ) ? trim( $payload['cancellation_actor'] ) : '';
		$labels = array(
			'PARTICIPANT_LINK' => 'Conferma tramite collegamento personale di cancellazione',
			'TRAVEL_LINK' => 'Rinuncia tramite la pagina degli spostamenti',
			'TRAVEL_DEADLINE' => 'Annullamento automatico per mancata assegnazione del passaggio entro il termine',
			'ADMIN' => 'Operazione amministrativa',
		);
		$order_code = is_string( $payload['order_code'] ?? null ) ? $payload['order_code'] : '';
		$participant_id = absint( $payload['participant_id'] ?? 0 );
		echo '<section class="card" style="max-width:900px"><h2>Origine dell’annullamento</h2><p>Dati registrati al momento dell’annullamento.</p><dl><dt><strong>Origine registrata</strong></dt><dd>';
		if ( '' === $actor ) echo 'Non presente nei dati conservati.';
		else echo ( isset( $labels[$actor] ) ? esc_html( $labels[$actor] ) . ' — ' : '' ) . '<code>' . esc_html( $actor ) . '</code>';
		echo '</dd><dt><strong>Iscrizione</strong></dt><dd>' . ( $order_code ? esc_html( $order_code ) . ' — ' : '' ) . 'ID ' . esc_html( absint( $detail['registration_id'] ?? 0 ) ) . '</dd><dt><strong>ID partecipante</strong></dt><dd>' . ( $participant_id ? esc_html( $participant_id ) : 'Non presente nei dati conservati.' ) . '</dd></dl>';
		if ( 'PARTICIPANT_LINK' === $actor ) echo '<p>Il valore indica che è stato confermato un collegamento personale valido. Da solo non identifica chi abbia premuto il pulsante di conferma.</p>';
		echo '</section>';
	}

	public static function event_row_actions( $actions, $post ) {
		if ( MI_Event_Post_Type::EVENT_TYPE !== $post->post_type || 'mi_archived' === $post->post_status || ! current_user_can( 'mi_manage_events' ) ) {
			return $actions;
		}
		$url = wp_nonce_url( admin_url( 'admin-post.php?action=mi_archive_event&event_id=' . $post->ID ), 'mi_archive_event_' . $post->ID );
		$actions['mi_archive'] = '<a href="' . esc_url( $url ) . '">Archivia</a>';
		return $actions;
	}

	public static function archive_event() {
		$event_id = isset( $_GET['event_id'] ) ? absint( $_GET['event_id'] ) : 0;
		check_admin_referer( 'mi_archive_event_' . $event_id );
		if ( ! $event_id || ! current_user_can( 'mi_manage_events' ) || MI_Event_Post_Type::EVENT_TYPE !== get_post_type( $event_id ) || ! MI_Access::can_access_event( $event_id ) ) {
			wp_die( esc_html__( 'Operazione non consentita.', 'modulo-iscrizioni' ) );
		}
		wp_update_post( array( 'ID' => $event_id, 'post_status' => 'mi_archived' ) );
		wp_safe_redirect( admin_url( 'edit.php?post_type=' . MI_Event_Post_Type::EVENT_TYPE ) );
		exit;
	}

	private static function valid_deposit_configuration( $economic, $mode, $fixed, $percentage, $pricing, $price ) {
		if ( 'DEPOSIT_BALANCE' !== $economic ) return true;
		if ( 'FIXED' === $mode ) return 'FIXED' === $pricing ? MI_Event_Limits::valid_fixed_deposit( $fixed, $price ) : $fixed > 0;
		return 'PERCENTAGE' === $mode && $percentage > 0 && $percentage < 100;
	}
	public static function guard_publication( $data, $postarr ) {
		if ( MI_Event_Post_Type::EVENT_TYPE !== ( $data['post_type'] ?? '' ) || 'publish' !== ( $data['post_status'] ?? '' ) ) {
			return $data;
		}
		if ( ! isset( $_POST['mi_event_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['mi_event_nonce'] ) ), 'mi_save_event' ) ) {
			$id = absint( $postarr['ID'] ?? 0 );
			if ( $id && 'publish' === get_post_status( $id ) ) return $data;
			$config = $id ? MI_Registration_Service::public_event( $id, true ) : new WP_Error( 'mi_missing_event', 'Evento non configurato.' );
			$group = $id ? absint( get_post_meta( $id, '_mi_activity_id', true ) ) : 0;
			$valid = ! is_wp_error( $config ) && $group && MI_Event_Post_Type::ACTIVITY_TYPE === get_post_type( $group );
			if ( $valid ) {
				$valid = ! is_wp_error( MI_Registration_Service::validate_event_dates( $config ) ) && ! is_wp_error( MI_Event_Limits::validate_publication( $id, $config ) ) && ! empty( $config['privacy_url'] ) && ! empty( $config['ticket_types'] );
				$managed = in_array( $config['economic_mode'] ?? '', array( 'FULL_PAYMENT', 'DEPOSIT_BALANCE' ), true );
				if ( $managed && empty( $config['payment_methods'] ) ) $valid = false;
				if ( 'FIXED' === ( $config['pricing_mode'] ?? '' ) && empty( $config['fixed_price_cents'] ) ) $valid = false;
				$economic = $config['economic_mode'] ?? '';
				$pricing = $config['pricing_mode'] ?? '';
				$max_price = max( array_merge( array( 0 ), array_column( $config['ticket_types'], 'price_cents' ), array_column( $config['options'] ?? array(), 'price_cents' ) ) );
				$free = 'REGISTRATION_ONLY' === $economic && in_array( $pricing, array( 'NONE', 'ZERO' ), true ) && $max_price <= 0;
				$priced = in_array( $economic, array( 'PRICE_ONLY', 'FULL_PAYMENT', 'DEPOSIT_BALANCE' ), true ) && ( ( 'FIXED' === $pricing && ( $config['fixed_price_cents'] ?? 0 ) > 0 ) || ( 'CALCULATED' === $pricing && $max_price > 0 ) );
				if ( ! $free && ! $priced ) $valid = false;
				if ( 'DEPOSIT_BALANCE' === $economic && 'FIXED' === ( $config['deposit_mode'] ?? '' ) && 'CALCULATED' === $pricing && ! MI_Event_Limits::valid_fixed_deposit( $config['deposit_fixed_cents'] ?? 0, MI_Event_Limits::maximum_price( $config['ticket_types'], $config['options'] ?? array() ) ) ) $valid = false;
				if ( ! self::valid_deposit_configuration( $economic, $config['deposit_mode'] ?? 'PERCENTAGE', $config['deposit_fixed_cents'] ?? 0, $config['deposit_percentage'] ?? 0, $pricing, $config['fixed_price_cents'] ?? 0 ) ) $valid = false;
			}
			if ( ! $valid ) {
				$data['post_status'] = 'draft';
				set_transient( 'mi_publication_error_' . get_current_user_id(), 'Evento mantenuto in bozza: completa e verifica la configurazione prima di pubblicare.', MINUTE_IN_SECONDS );
			}
			return $data;
		}
		$activity_id = isset( $_POST['mi_activity_id'] ) ? absint( $_POST['mi_activity_id'] ) : 0;
		$post_id = absint( $postarr['ID'] ?? 0 );
		$end = sanitize_text_field( wp_unslash( $_POST['mi_event_ends_at'] ?? get_post_meta( $post_id, '_mi_event_ends_at', true ) ) );
		$end_valid = '' === $end ? true : MI_Registration_Service::validate_event_end( sanitize_text_field( wp_unslash( $_POST['mi_event_starts_at'] ?? '' ) ), $end );
		$limits_error = MI_Event_Limits::editor_error( $post_id, $_POST );
		$invalid = ! MI_Amount::valid_event_prices( $_POST ) || is_wp_error( $end_valid ) || is_wp_error( $limits_error );
		$check = $invalid ? true : MI_Event_Post_Type::validate_editor_schedule( $post_id );
		if ( ! $invalid && ! is_wp_error( $check ) && class_exists( 'MI_Place_Links' ) ) $check = MI_Place_Links::validate_request( $post_id, true );
		if ( $invalid || is_wp_error( $check ) ) {
			if ( is_wp_error( $check ) ) set_transient( 'mi_publication_error_' . get_current_user_id(), $check->get_error_message(), MINUTE_IN_SECONDS );
			MI_Event_Post_Type::reject_save( $post_id );
			$previous = $post_id ? get_post( $post_id ) : null;
			if ( $previous && 'publish' === $previous->post_status ) {
				$data['post_title'] = wp_slash( $previous->post_title );
				$data['post_content'] = wp_slash( $previous->post_content );
				$data['post_excerpt'] = wp_slash( $previous->post_excerpt );
			} else $data['post_status'] = 'draft';
			return $data;
		}
		$current_activity_id = $post_id ? absint( get_post_meta( $post_id, '_mi_activity_id', true ) ) : 0;
		if ( $post_id && $current_activity_id && $activity_id !== $current_activity_id ) {
			global $wpdb;
			$activity_stable = ! (bool) $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM {$wpdb->prefix}mi_registrations WHERE event_id = %d LIMIT 1", $post_id ) );
			// save_event conserva il gruppo selezionato; verifica la configurazione risultante.
			if ( ! $activity_stable ) { $activity_id = $current_activity_id; }
		}
		$opens = isset( $_POST['mi_registration_opens_at'] ) ? sanitize_text_field( wp_unslash( $_POST['mi_registration_opens_at'] ) ) : '';
		$closes = isset( $_POST['mi_registration_closes_at'] ) ? sanitize_text_field( wp_unslash( $_POST['mi_registration_closes_at'] ) ) : '';
		$existing_published = $post_id && function_exists( 'get_post_status' ) && 'publish' === get_post_status( $post_id );
		$date_states = $existing_published ? array( 'OPEN', 'NOT_OPEN', 'CLOSED' ) : array( 'OPEN', 'NOT_OPEN' );
		$valid_dates = in_array( MI_Registration_Service::registration_time_state( array( 'opens_at' => $opens, 'closes_at' => $closes ) ), $date_states, true );
		$has_ticket = ! empty( $_POST['mi_ticket_code'][0] ) && ! empty( $_POST['mi_ticket_name'][0] );
		$economic_mode = isset( $_POST['mi_economic_mode'] ) ? strtoupper( sanitize_key( wp_unslash( $_POST['mi_economic_mode'] ) ) ) : 'REGISTRATION_ONLY';
		$pricing_mode = isset( $_POST['mi_pricing_mode'] ) ? strtoupper( sanitize_key( wp_unslash( $_POST['mi_pricing_mode'] ) ) ) : 'NONE';
		$prices = isset( $_POST['mi_ticket_price'] ) ? array_map( array( __CLASS__, 'parse_importo_centesimi' ), (array) wp_unslash( $_POST['mi_ticket_price'] ) ) : array();
		$option_prices = isset( $_POST['mi_option_price'] ) ? array_map( array( __CLASS__, 'parse_importo_centesimi' ), (array) wp_unslash( $_POST['mi_option_price'] ) ) : array();
		$all_prices = array_merge( $prices, $option_prices );
		$valid_posted_amounts = true;
		foreach ( array( 'mi_ticket_price', 'mi_option_price' ) as $price_field ) foreach ( (array) wp_unslash( $_POST[ $price_field ] ?? array() ) as $raw_amount ) {
			if ( null === MI_Amount::cents( $raw_amount ) ) $valid_posted_amounts = false;
		}
		$payment_methods = isset( $_POST['mi_payment_methods'] ) ? (array) wp_unslash( $_POST['mi_payment_methods'] ) : array();
		$privacy_version = (string) ( get_post_meta( $post_id, '_mi_privacy_policy_version', true ) ?: wp_date( 'Y-m' ) );
		$privacy_consent_id = (string) ( get_post_meta( $post_id, '_mi_privacy_consent_id', true ) ?: 'privacy-' . $post_id );
		$privacy_valid = '' !== $privacy_version && '' !== $privacy_consent_id && (bool) MI_Registration_Service::privacy_policy_url();
		$marketing_valid = ! isset( $_POST['mi_marketing_enabled'] ) || '' !== (string) ( get_post_meta( $post_id, '_mi_marketing_consent_id', true ) ?: 'marketing-' . $post_id );
		$uses_price = in_array( $economic_mode, array( 'PRICE_ONLY', 'FULL_PAYMENT', 'DEPOSIT_BALANCE' ), true );
		$collects_payment = in_array( $economic_mode, array( 'FULL_PAYMENT', 'DEPOSIT_BALANCE' ), true );
		$registration_only_price = 'REGISTRATION_ONLY' === $economic_mode && in_array( $pricing_mode, array( 'NONE', 'ZERO' ), true ) && max( array_merge( array( 0 ), $all_prices ) ) <= 0;
		$calculated_price = $uses_price && 'CALCULATED' === $pricing_mode && max( array_merge( array( 0 ), $all_prices ) ) > 0;
		$fixed_price_cents = self::parse_importo_centesimi( wp_unslash( $_POST['mi_fixed_price'] ?? '' ) );
		$fixed_price_valid = $uses_price && 'FIXED' === $pricing_mode && null !== $fixed_price_cents && $fixed_price_cents > 0;
		$valid_economic = ( $registration_only_price || $calculated_price || $fixed_price_valid ) && ( ! $collects_payment || ! empty( $payment_methods ) );
		$valid_economic = $valid_economic && self::valid_deposit_configuration( $economic_mode, strtoupper( (string) ( $_POST['mi_deposit_mode'] ?? 'PERCENTAGE' ) ), self::parse_importo_centesimi( wp_unslash( $_POST['mi_deposit_fixed'] ?? '' ) ), (int) ( $_POST['mi_deposit_percentage'] ?? 0 ), $pricing_mode, $fixed_price_cents );
		if ( ! $activity_id || MI_Event_Post_Type::ACTIVITY_TYPE !== get_post_type( $activity_id ) || ! $valid_dates || ! $has_ticket || ! $valid_economic || ! $valid_posted_amounts || ! $privacy_valid || ! $marketing_valid ) {
			$data['post_status'] = 'draft';
			$message = 'Evento mantenuto in bozza: completa gruppo, date e tipologie.';
			if ( ! $valid_posted_amounts ) {
				$message = 'Evento mantenuto in bozza: correggi i prezzi vuoti o non validi prima di pubblicare.';
			} elseif ( ! $valid_economic ) {
				$message = 'Evento mantenuto in bozza: “Gratuito” richiede “Nessun pagamento previsto”; le altre modalità richiedono una quota positiva e, quando previsto, almeno una fonte di pagamento.';
			} elseif ( ! $privacy_valid ) {
				$message = 'Evento mantenuto in bozza: configura la pagina privacy di WordPress, la versione dell’informativa e l’ID del consenso.';
			} elseif ( ! $marketing_valid ) {
				$message = 'Evento mantenuto in bozza: il campo facoltativo “Comunicazioni su future iniziative” richiede un ID specifico.';
			}
			set_transient( 'mi_publication_error_' . get_current_user_id(), $message, MINUTE_IN_SECONDS );
		}
		return $data;
	}

	public static function publication_notice() {
		$key = 'mi_publication_error_' . get_current_user_id();
		$message = get_transient( $key );
		if ( $message ) {
			delete_transient( $key );
			echo '<div class="notice notice-error"><p>' . esc_html( $message ) . '</p></div>';
		}
		$screen = get_current_screen();
		if ( $screen && in_array( $screen->post_type, array( MI_Event_Post_Type::EVENT_TYPE, MI_Event_Post_Type::ACTIVITY_TYPE ), true ) ) {
			$mode = MI_Spedizione_Email::modalita();
			$description = 'PROVA' === $mode ? 'Prova — invio esclusivamente a ' . sanitize_email( get_option( MI_Spedizione_Email::OPZIONE_DESTINATARIO_PROVA, '' ) ) : ( 'OPERATIVO' === $mode ? 'Operativo — invio ai destinatari reali, subordinato al collaudo verificato.' : 'Anteprima — nessuna email viene spedita.' );
			echo '<div class="notice notice-info"><p><strong>Modalità email attuale:</strong> ' . esc_html( $description ) . '</p></div>';
		}
	}
}

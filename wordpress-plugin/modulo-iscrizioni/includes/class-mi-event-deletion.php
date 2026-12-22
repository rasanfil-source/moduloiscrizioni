<?php

defined( 'ABSPATH' ) || exit;

/** Un lock per evento coordina le scritture SQL e le operazioni collegate fino alla fine della richiesta. */
final class MI_Event_Deletion {
	private static $leases = array();
	private static $finalizing = 0;
	private const CHILDREN = array( 'mi_registration_items', 'mi_participants', 'mi_payments', 'mi_registration_events', 'mi_email_outbox' );
	private const DIRECT = array( 'mi_event_counters', 'mi_ticket_counters', 'mi_event_revisions', 'mi_rooms', 'mi_management_state', 'mi_management_requests', 'mi_booking_codes', 'mi_travel' );
	private const FINGERPRINT_ORDER = array(
		'mi_registrations'        => 'id',
		'mi_event_counters'       => 'event_id',
		'mi_ticket_counters'      => 'ticket_type_code',
		'mi_event_revisions'      => 'id',
		'mi_rooms'                => 'code',
		'mi_management_state'     => 'event_id',
		'mi_management_requests'  => 'request_id',
		'mi_booking_codes'        => 'event_id',
		'mi_travel'               => 'participant_id',
	);

	// Campi sostanziali del riepilogo: esclude sincronizzazione, trasporto e segreti dei link.
	private const FINGERPRINT_COLUMNS = array(
		'mi_registrations' => 'id,order_code,event_id,status,buyer_first_name,buyer_last_name,buyer_email,buyer_phone,special_requests,total_qty,economic_mode,total_cents,initial_due_cents,balance_cents,payment_methods_json,order_options_json,quote_adjustments_json,common_allocations_json,idempotency_key,event_revision_id,event_revision_hash,snapshot_json,privacy_consent_id,privacy_policy_version,privacy_accepted_at,marketing_consent_id,marketing_accepted_at,expires_at,payment_deadline_at,waitlist_offer_token_hash,waitlist_partial_type,waitlist_together,waitlist_offered_at,waitlist_offer_expires_at,capacity_released_at,created_at',
		'mi_registration_items' => 'id,registration_id,ticket_type_code,ticket_type_name,quantity,unit_price_cents,options_json',
		'mi_participants' => 'id,registration_id,ticket_type_code,ticket_index,first_name,last_name,extra_json,deposit_due_cents,room_code,options_json,status,cancellation_token_hash,cancelled_at,cancellation_actor',
		'mi_event_counters' => 'event_id,confirmed_count,waitlisted_count',
		'mi_email_outbox' => 'id,registration_id,recipient,template_type,origin_key,payload_json,created_at',
		'mi_payments' => 'id,registration_id,reverses_payment_id,transaction_kind,movement_kind,request_hash,installment_kind,participant_allocations_json,effective_at,amount_cents,payment_source,external_reference,operator_label,administrative_note,origin_channel,origin_id,created_at',
		'mi_ticket_counters' => 'event_id,ticket_type_code,confirmed_count,waitlisted_count',
		'mi_event_revisions' => 'id,event_id,revision_number,config_hash,config_json,created_at',
		'mi_registration_events' => 'id,registration_id,event_type,from_status,to_status,actor_label,detail_json,created_at',
		'mi_rooms' => 'event_id,code,name,capacity',
		'mi_management_state' => 'event_id,revision',
		'mi_management_requests' => 'request_id,event_id,registration_id,request_hash,actor_id,created_at',
		'mi_booking_codes' => 'event_id,prefix,sequence',
		'mi_travel' => 'participant_id,registration_id,event_id,mode,seats,price_cents,origin,departure_at,required_ride,state,driver_id,offer_expires_at,decision_deadline_at,created_at',
	);

	public static function boot() {
		add_filter( 'pre_delete_post', array( __CLASS__, 'guard_delete' ), 10, 3 );
		add_filter( 'pre_trash_post', array( __CLASS__, 'guard_trash' ), 10, 3 );
		add_filter( 'wp_insert_post_data', array( __CLASS__, 'guard_post' ), 10, 2 );
		add_action( 'save_post_' . MI_Event_Post_Type::EVENT_TYPE, array( __CLASS__, 'guard_saved_post' ), 0 );
		add_filter( 'post_row_actions', array( __CLASS__, 'row_actions' ), 20, 2 );
		add_action( 'admin_post_mi_delete_event', array( __CLASS__, 'handle' ) );
		add_action( 'wp_ajax_mi_delete_event', array( __CLASS__, 'ajax' ) );
		add_action( 'admin_menu', array( __CLASS__, 'admin_menu' ) );
	}
	public static function allowed() {
		return is_user_logged_in() && ! MI_Access::is_suspended() && MI_Access::is_global_manager() && ( current_user_can( 'mi_manage_events' ) || current_user_can( 'manage_options' ) );
	}
	public static function job( $id ) { return get_option( 'mi_delete_event_' . absint( $id ), array() ); }
	/** Rilascia dopo il commit o l'istantanea locale e prima della richiesta Google idempotente. */
	public static function release( $id ) {
		global $wpdb;
		$id = absint( $id );
		if ( ! isset( self::$leases[$id] ) ) return;
		$name = self::$leases[$id];
		$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $name ) );
		unset( self::$leases[$id] );
	}
	public static function has_lease( $id ) { return isset( self::$leases[ absint( $id ) ] ); }
	public static function delivery_lock( $id ) {
		global $wpdb;
		$name = 'mi_delivery_' . md5( $wpdb->prefix . ':' . absint( $id ) );
		return '1' === (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 0)', $name ) );
	}
	public static function release_delivery( $id ) {
		global $wpdb;
		$name = 'mi_delivery_' . md5( $wpdb->prefix . ':' . absint( $id ) );
		$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $name ) );
	}
	public static function enter( $id, $deleting = false, $new_registration = false, $allow_during_delivery = false ) {
		global $wpdb;
		$id = absint( $id );
		if ( ! $id ) return new WP_Error( 'mi_event_missing', 'Evento non disponibile.' );
		if ( ! isset( self::$leases[ $id ] ) ) {
			$name = 'mi_event_' . md5( $wpdb->prefix . ':' . $id );
			if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 5)', $name ) ) ) return new WP_Error( 'mi_event_busy', 'È in corso un’altra operazione sull’evento. Riprova tra poco.', array( 'status' => 409 ) );
			// L'invio può terminare mentre si ammettono nuovi iscritti. Le operazioni
			// che possono cambiare un messaggio già preparato attendono il prossimo tentativo.
			if ( ! $new_registration && ! $allow_during_delivery ) {
				if ( ! self::delivery_lock( $id ) ) {
					$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $name ) );
					return new WP_Error( 'mi_event_busy', 'Invio email in corso. Riprova tra poco.', array( 'status' => 409 ) );
				}
				self::release_delivery( $id );
			}
			self::$leases[ $id ] = $name;
			register_shutdown_function( static function () use ( $id ) { self::release( $id ); } );
		}
		// Aggiorna i dati dopo aver acquisito il lock: un'altra richiesta può aver avviato l'eliminazione.
		wp_cache_delete( 'mi_delete_event_' . $id, 'options' );
		if ( ! $deleting && self::job( $id ) ) return new WP_Error( 'mi_event_deleting', 'Evento in eliminazione: le modifiche sono bloccate.' );
		if ( ! $deleting && MI_Event_Post_Type::EVENT_TYPE !== get_post_type( $id ) ) return new WP_Error( 'mi_event_missing', 'Evento non disponibile.' );
		return true;
	}
	public static function registration_event( $id ) {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT event_id FROM {$wpdb->prefix}mi_registrations WHERE id=%d", $id ) );
	}
	public static function participant_event( $id ) {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT r.event_id FROM {$wpdb->prefix}mi_participants p JOIN {$wpdb->prefix}mi_registrations r ON r.id=p.registration_id WHERE p.id=%d", $id ) );
	}
	public static function url( $id ) { return add_query_arg( array( 'mi_portal' => 1, 'mi_portal_view' => 'delete', 'mi_portal_event' => absint( $id ) ), home_url( '/' ) ); }
	public static function row_actions( $actions, $post ) {
		if ( MI_Event_Post_Type::EVENT_TYPE === $post->post_type && self::allowed() ) $actions['delete'] = '<a href="' . esc_url( self::url( $post->ID ) ) . '">Elimina evento e dati…</a>';
		return $actions;
	}
	public static function guard_delete( $delete, $post, $force ) {
		if ( MI_Event_Post_Type::EVENT_TYPE !== $post->post_type || self::$finalizing === (int) $post->ID ) return $delete;
		if ( ! wp_doing_cron() && self::allowed() ) { wp_safe_redirect( self::url( $post->ID ) ); exit; }
		return false;
	}
	public static function guard_trash( $trash, $post, $previous_status ) {
		if ( MI_Event_Post_Type::EVENT_TYPE !== $post->post_type ) return $trash;
		if ( ! MI_Access::can_access_event( $post->ID ) ) return false;
		global $wpdb;
		$exists = $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM {$wpdb->prefix}mi_registrations WHERE event_id=%d LIMIT 1", $post->ID ) );
		return $wpdb->last_error || $exists || 'draft' !== $post->post_status ? false : $trash;
	}
	public static function guard_post( $data, $postarr ) {
		$id = absint( $postarr['ID'] ?? 0 );
		if ( $id && MI_Event_Post_Type::EVENT_TYPE === ( $data['post_type'] ?? '' ) && self::$finalizing !== $id ) {
			$result = self::enter( $id );
			if ( is_wp_error( $result ) ) wp_die( esc_html( $result->get_error_message() ), 'Evento non disponibile', array( 'response' => 409 ) );
		}
		return $data;
	}
	public static function guard_saved_post( $id ) {
		if ( self::$finalizing === (int) $id ) return;
		$result = self::enter( $id );
		if ( is_wp_error( $result ) ) wp_die( esc_html( $result->get_error_message() ), 'Evento non disponibile', array( 'response' => 409 ) );
	}
	private static function query( $sql ) {
		global $wpdb;
		$result = $wpdb->query( $sql );
		if ( false === $result ) throw new RuntimeException( 'Operazione sul database non riuscita. Riprova.' );
		return $result;
	}
	private static function save_job( $id, $job ) {
		$key = 'mi_delete_event_' . $id;
		update_option( $key, $job, false );
		wp_cache_delete( $key, 'options' );
		if ( get_option( $key ) !== $job ) throw new RuntimeException( 'Avanzamento non salvato. Riprova.' );
	}
	public static function preview( $id ) {
		global $wpdb;
		$post = get_post( $id );
		if ( ! $post || MI_Event_Post_Type::EVENT_TYPE !== $post->post_type ) throw new RuntimeException( 'Evento non trovato.' );
		$counts = array();
		$counts['Iscrizioni'] = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}mi_registrations WHERE event_id=%d", $id ) );
		if ( $wpdb->last_error ) throw new RuntimeException( 'Conteggi non disponibili.' );
		foreach ( array( 'mi_participants' => 'Partecipanti', 'mi_payments' => 'Movimenti di pagamento', 'mi_email_outbox' => 'Comunicazioni delle iscrizioni' ) as $table => $label ) {
			$counts[ $label ] = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}{$table} c JOIN {$wpdb->prefix}mi_registrations r ON r.id=c.registration_id WHERE r.event_id=%d", $id ) );
			if ( $wpdb->last_error ) throw new RuntimeException( 'Conteggi non disponibili.' );
		}
		$counts['Spostamenti e passaggi auto'] = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}mi_travel WHERE event_id=%d", $id ) );
		if ( $wpdb->last_error ) throw new RuntimeException( 'Conteggi non disponibili.' );
		$counts['Camere'] = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}mi_rooms WHERE event_id=%d", $id ) );
		if ( $wpdb->last_error ) throw new RuntimeException( 'Conteggi non disponibili.' );
		$event_emails = self::event_emails( $id );
		$counts['Comunicazioni dell’evento'] = count( $event_emails );
		$data = array( 'title' => $post->post_title, 'status' => $post->post_status, 'counts' => $counts, 'sheet_url' => (string) get_post_meta( $id, '_mi_operational_sheet_url', true ), 'sheet_id' => (string) get_post_meta( $id, '_mi_operational_sheet_id', true ), 'page_id' => absint( get_post_meta( $id, '_mi_registration_page_id', true ) ) );
		// Includi tutte le righe modificabili, oltre ai conteggi, per rendere visibili le variazioni da verificare.
		$event_meta = get_post_meta( $id );
		foreach ( array_keys( $event_meta ) as $meta_key ) if ( 0 !== strpos( $meta_key, '_mi_' ) || preg_match( '/^_mi_(projection_|sheet_|operational_sheet_)/', $meta_key ) ) unset( $event_meta[ $meta_key ] );
		$hash = hash_init( 'sha256' );
		hash_update( $hash, wp_json_encode( array( $data, $event_meta, $post->post_modified_gmt ) ) );
		foreach ( array_merge( array( 'mi_registrations' ), self::DIRECT ) as $table ) {
			$order_by = self::FINGERPRINT_ORDER[ $table ];
			$columns = self::FINGERPRINT_COLUMNS[ $table ];
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT {$columns} FROM {$wpdb->prefix}{$table} WHERE event_id=%d ORDER BY {$order_by}", $id ), ARRAY_A );
			if ( $wpdb->last_error ) throw new RuntimeException( 'Riepilogo non disponibile.' );
			hash_update( $hash, wp_json_encode( $rows ) );
		}
		foreach ( self::CHILDREN as $table ) {
			$columns = 'c.' . str_replace( ',', ',c.', self::FINGERPRINT_COLUMNS[ $table ] );
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT {$columns} FROM {$wpdb->prefix}{$table} c JOIN {$wpdb->prefix}mi_registrations r ON r.id=c.registration_id WHERE r.event_id=%d ORDER BY c.id", $id ), ARRAY_A );
			if ( $wpdb->last_error ) throw new RuntimeException( 'Riepilogo non disponibile.' );
			hash_update( $hash, wp_json_encode( $rows ) );
		}
		hash_update( $hash, wp_json_encode( $event_emails ) );
		$data['fingerprint'] = hash_final( $hash );
		return $data;
	}
	private static function event_emails( $id ) {
		global $wpdb;
		// Gli avvisi evento usano registration_id=0 e un contenuto strutturato.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id,payload_json FROM {$wpdb->prefix}mi_email_outbox WHERE registration_id=0 AND CASE WHEN JSON_VALID(payload_json) THEN CAST(JSON_UNQUOTE(JSON_EXTRACT(payload_json, '$.event_id')) AS UNSIGNED) ELSE 0 END=%d ORDER BY id", $id ), ARRAY_A );
		if ( $wpdb->last_error ) throw new RuntimeException( 'Comunicazioni non disponibili.' );
		return array_values( array_filter( $rows, static function ( $row ) use ( $id ) { $payload = json_decode( $row['payload_json'], true ); return (int) ( $payload['event_id'] ?? 0 ) === (int) $id; } ) );
	}
	public static function begin( $id, $fingerprint, $request, $mode, $title, $confirmed ) {
		if ( ! self::allowed() || ! in_array( $mode, array( 'trash', 'keep' ), true ) || ! preg_match( '/^[a-f0-9-]{36}$/D', $request ) || ! $confirmed ) return new WP_Error( 'mi_delete_request', 'Controlla la scelta sul foglio e conferma l’eliminazione.' );
		$lock = self::enter( $id, true );
		if ( is_wp_error( $lock ) ) return $lock;
		try {
			$job = self::job( $id );
			if ( $job ) {
				if ( $job['request'] !== $request || $job['mode'] !== $mode ) throw new RuntimeException( 'È già presente una procedura: usa Riprendi eliminazione.' );
				return $job;
			}
			$preview = self::preview( $id );
			if ( ! hash_equals( $preview['fingerprint'], $fingerprint ) ) throw new RuntimeException( 'I dati sono cambiati. Controlla il riepilogo aggiornato e conferma nuovamente.' );
			if ( $preview['counts']['Iscrizioni'] && html_entity_decode( (string) $title, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) !== html_entity_decode( (string) $preview['title'], ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) throw new RuntimeException( 'Riscrivi esattamente il titolo dell’evento.' );
			$job = array( 'request' => $request, 'mode' => $mode, 'stage' => 'google', 'title' => $preview['title'], 'sheet_url' => $preview['sheet_url'], 'sheet_id' => $preview['sheet_id'], 'page_id' => $preview['page_id'], 'actor' => get_current_user_id(), 'error' => '' );
			// Dopo la fase SQL non rimangono le revisioni per distinguere una bozza mai pubblicata.
			if ( 'draft' === $preview['status'] && ! get_post_meta( $id, '_mi_published_revision_id', true ) ) {
				$slug = (string) get_post_meta( $id, '_mi_public_slug', true );
				if ( preg_match( '/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $slug ) ) {
					global $wpdb;
					$revision = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}mi_event_revisions WHERE event_id=%d LIMIT 1", $id ) );
					if ( $wpdb->last_error ) throw new RuntimeException( 'Verifica delle revisioni non disponibile.' );
					if ( ! $revision ) $job['draft_slug'] = $slug;
				}
			}
			self::save_job( $id, $job );
			return $job;
		} catch ( Throwable $error ) { return new WP_Error( 'mi_delete_error', $error->getMessage() ); }
	}
	public static function preserve_file( $id, $request, $reason, $confirmed ) {
		if ( ! self::allowed() || ! current_user_can( 'manage_options' ) || ! $confirmed ) return new WP_Error( 'mi_delete_access', 'Solo un amministratore può confermare lo sblocco.' );
		$reason = trim( sanitize_textarea_field( $reason ) );
		if ( '' === $reason || strlen( $reason ) > 2000 ) return new WP_Error( 'mi_delete_reason', 'Indica una motivazione, massimo 2000 byte.' );
		$lease = self::enter( $id, true );
		if ( is_wp_error( $lease ) ) return $lease;
		try {
			$job = self::job( $id );
			if ( ! $job || ! hash_equals( $job['request'], $request ) || 'google' !== $job['stage'] ) throw new RuntimeException( 'La procedura è cambiata. Ricarica la pagina.' );
			if ( ! empty( $job['preserve_file'] ) ) return $job;
			if ( 'trash' !== $job['mode'] || empty( $job['error'] ) ) throw new RuntimeException( 'Lo sblocco è disponibile solo dopo un errore nella fase Google.' );
			$job['preserve_file'] = array( 'actor' => get_current_user_id(), 'at' => gmdate( 'c' ), 'reason' => $reason, 'previous_mode' => $job['mode'], 'previous_error' => $job['error'], 'sheet_id' => $job['sheet_id'], 'sheet_url' => $job['sheet_url'] );
			$job['mode'] = 'keep';
			self::save_job( $id, $job );
			return $job;
		} catch ( Throwable $error ) { return new WP_Error( 'mi_delete_override', $error->getMessage() ); }
	}
	public static function advance( $id ) {
		global $wpdb;
		if ( ! self::allowed() ) return new WP_Error( 'mi_delete_access', 'Accesso non consentito.' );
		$lease = self::enter( $id, true );
		if ( is_wp_error( $lease ) ) return $lease;
		$job = self::job( $id );
		if ( ! $job || 'done' === $job['stage'] ) return $job;
		try {
			if ( 'google' === $job['stage'] ) {
				$result = MI_Workspace_Client::request( 'ELIMINA_DATI_EVENTO', array( 'id_evento' => (string) $id, 'request_id' => $job['request'], 'mode' => $job['mode'], 'id_foglio' => $job['sheet_id'], 'direct_projection' => true, 'preserve_file' => ! empty( $job['preserve_file'] ) ) );
				if ( is_wp_error( $result ) ) throw new RuntimeException( 'Pulizia Google non completata: ' . $result->get_error_message() );
				if ( empty( $result['complete'] ) ) { $job['error'] = ''; self::save_job( $id, $job ); return $job; }
				$job['sheet_url'] = (string) ( $result['sheet_url'] ?? $job['sheet_url'] );
				$job['stage'] = 'sql'; self::save_job( $id, $job );
			}
			if ( 'sql' === $job['stage'] ) {
				self::query( 'START TRANSACTION' );
				try {
					MI_Spedizione_Email::accoda_avviso_eliminazione( $id );
					self::query( $wpdb->prepare( "DELETE t FROM {$wpdb->prefix}mi_cancellation_tokens t JOIN {$wpdb->prefix}mi_participants p ON p.id=t.participant_id JOIN {$wpdb->prefix}mi_registrations r ON r.id=p.registration_id WHERE r.event_id=%d", $id ) );
					foreach ( self::CHILDREN as $table ) self::query( $wpdb->prepare( "DELETE c FROM {$wpdb->prefix}{$table} c JOIN {$wpdb->prefix}mi_registrations r ON r.id=c.registration_id WHERE r.event_id=%d", $id ) );
					foreach ( self::event_emails( $id ) as $row ) self::query( $wpdb->prepare( "DELETE FROM {$wpdb->prefix}mi_email_outbox WHERE id=%d AND registration_id=0 AND template_type NOT IN ('EVENT_DELETED_NOTICE','EVENT_DELETED_SECRETARIAT')", $row['id'] ) );
					foreach ( self::DIRECT as $table ) self::query( $wpdb->prepare( "DELETE FROM {$wpdb->prefix}{$table} WHERE event_id=%d", $id ) );
					self::query( $wpdb->prepare( "DELETE FROM {$wpdb->prefix}mi_registrations WHERE event_id=%d", $id ) );
					self::query( 'COMMIT' );
				} catch ( Throwable $error ) { $wpdb->query( 'ROLLBACK' ); throw $error; }
				$job['stage'] = 'wordpress'; self::save_job( $id, $job );
			}
			if ( 'wordpress' === $job['stage'] ) {
				// Fase successiva al commit SQL, ripetibile anche dopo una interruzione.
				delete_transient( 'mi_read_267_' . absint( $id ) );
				$users = get_users( array( 'meta_key' => '_mi_event_scope', 'fields' => 'ID' ) );
				foreach ( $users as $user_id ) {
					$scope = array_map( 'absint', (array) get_user_meta( $user_id, '_mi_event_scope', true ) );
					if ( in_array( (int) $id, $scope, true ) ) {
						$new_scope = array_values( array_diff( $scope, array( (int) $id ) ) );
						update_user_meta( $user_id, '_mi_event_scope', $new_scope );
						if ( get_user_meta( $user_id, '_mi_event_scope', true ) !== $new_scope ) throw new RuntimeException( 'Assegnazioni operatori non aggiornate.' );
					}
				}
				$page = $job['page_id'] ? get_post( $job['page_id'] ) : null;
				if ( $page ) {
					$owned = 'page' === $page->post_type && trim( $page->post_content ) === '[modulo_iscrizioni event="' . (int) $id . '"]';
					$shared = $wpdb->get_var( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key='_mi_registration_page_id' AND meta_value=%s AND post_id<>%d LIMIT 1", (string) $page->ID, $id ) );
					if ( $wpdb->last_error ) throw new RuntimeException( 'Verifica pagina non riuscita.' );
					if ( $owned && ! $shared ) { if ( ! wp_delete_post( $page->ID, true ) ) throw new RuntimeException( 'Pagina non eliminata.' ); }
					else $job['page_warning'] = 'La pagina collegata è stata conservata perché contiene altri contenuti o è condivisa.';
				}
				$event = get_post( $id );
				if ( $event && isset( $job['draft_slug'] ) && ( 'draft' !== $event->post_status || get_post_meta( $id, '_mi_published_revision_id', true ) || $job['draft_slug'] !== get_post_meta( $id, '_mi_public_slug', true ) ) ) {
					unset( $job['draft_slug'] );
					self::save_job( $id, $job );
				}
				self::$finalizing = (int) $id;
				try { if ( get_post( $id ) && ! wp_delete_post( $id, true ) ) throw new RuntimeException( 'Evento non eliminato.' ); } finally { self::$finalizing = 0; }
				clean_post_cache( $id );
				if ( isset( $job['draft_slug'] ) ) {
					$key = 'mi_public_slug_' . $job['draft_slug'];
					if ( (int) get_option( $key, 0 ) === (int) $id && ! delete_option( $key ) && (int) get_option( $key, 0 ) === (int) $id ) {
						throw new RuntimeException( 'Rilascio dell’indirizzo breve non riuscito. Riprendi l’eliminazione.' );
					}
					unset( $job['draft_slug'] );
				}
				$job['stage'] = 'done'; $job['error'] = ''; unset( $job['title'] ); self::save_job( $id, $job );
				MI_Spedizione_Email::pianifica_spedizione();
			}
			return $job;
		} catch ( Throwable $error ) {
			$job['error'] = $error->getMessage(); self::save_job( $id, $job );
			return new WP_Error( 'mi_delete_retry', $job['error'] );
		}
	}
	private static function submitted_step() {
		if ( ! self::allowed() ) return new WP_Error( 'mi_delete_access', 'Accesso non consentito.' );
		$id = absint( $_POST['event_id'] ?? 0 );
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ?? '' ) ), 'mi_delete_event_' . $id ) ) return new WP_Error( 'mi_delete_nonce', 'Sessione scaduta. Ricarica la pagina prima di riprendere.' );
		$job = self::job( $id );
		if ( ! empty( $_POST['preserve_file'] ) ) {
			$result = self::preserve_file( $id, sanitize_text_field( wp_unslash( $_POST['request_id'] ?? '' ) ), wp_unslash( $_POST['preserve_reason'] ?? '' ), ! empty( $_POST['confirm_preserve'] ) );
			return is_wp_error( $result ) ? $result : self::advance( $id );
		}
		$result = $job ?: self::begin( $id, sanitize_text_field( wp_unslash( $_POST['fingerprint'] ?? '' ) ), sanitize_text_field( wp_unslash( $_POST['request_id'] ?? '' ) ), sanitize_key( $_POST['sheet_mode'] ?? '' ), sanitize_text_field( wp_unslash( $_POST['confirm_title'] ?? '' ) ), ! empty( $_POST['confirm_delete'] ) );
		if ( ! is_wp_error( $result ) ) $result = self::advance( $id );
		return $result;
	}
	public static function ajax() {
		$result = self::submitted_step();
		if ( is_wp_error( $result ) && 'mi_delete_nonce' === $result->get_error_code() ) wp_send_json_error( array( 'code' => 'mi_session_expired', 'message' => $result->get_error_message() ), 403 );
		if ( is_wp_error( $result ) ) wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		wp_send_json_success( array( 'complete' => 'done' === ( $result['stage'] ?? '' ), 'message' => 'google' === ( $result['stage'] ?? '' ) ? 'Pulizia Google in corso. Proseguo con il prossimo blocco.' : 'Pulizia WordPress in corso.', 'url' => self::url( absint( $_POST['event_id'] ?? 0 ) ) ) );
	}
	public static function handle() {
		$result = self::submitted_step();
		$id = absint( $_POST['event_id'] ?? 0 );
		$url = self::url( $id );
		if ( is_wp_error( $result ) ) $url = add_query_arg( 'mi_delete_error', $result->get_error_message(), $url );
		wp_safe_redirect( $url ); exit;
	}
	public static function admin_menu() { add_submenu_page( 'edit.php?post_type=mi_event', 'Eliminazioni', 'Eliminazioni', 'mi_manage_all_events', 'mi-event-deletions', array( __CLASS__, 'admin_page' ) ); }
	public static function admin_page() {
		if ( ! self::allowed() ) return;
		global $wpdb;
		echo '<div class="wrap"><h1>Eliminazioni eventi</h1><p>Le procedure interrotte restano bloccate alle modifiche. Aprile per riprendere la pulizia.</p><ul>';
		$rows = $wpdb->get_results( "SELECT option_name,option_value FROM {$wpdb->options} WHERE option_name LIKE 'mi_delete_event_%'", ARRAY_A );
		foreach ( $rows as $row ) { $job = maybe_unserialize( $row['option_value'] ); if ( ! is_array( $job ) || 'done' === ( $job['stage'] ?? '' ) ) continue; $id = (int) substr( $row['option_name'], strlen( 'mi_delete_event_' ) ); echo '<li><a href="' . esc_url( self::url( $id ) ) . '">' . esc_html( $job['title'] ?? $id ) . ' — Riprendi eliminazione</a></li>'; }
		echo '</ul></div>';
	}
	public static function render() {
		if ( ! self::allowed() ) { echo '<p>Accesso non consentito.</p>'; return; }
		$id = absint( $_GET['mi_portal_event'] ?? 0 );
		$job = self::job( $id );
		echo '<section class="mi-portal-card"><h2>Eliminazione evento</h2>';
		if ( 'done' === ( $job['stage'] ?? '' ) ) {
			echo '<p role="status">' . ( ! empty( $job['preserve_file'] ) ? 'Evento eliminato. Associazione Google scollegata per decisione amministrativa; lo stato del file Drive non è stato verificato e non sono stati effettuati ulteriori tentativi di cestinamento.' : 'Evento eliminato. La pulizia di WordPress e Google è completata.' ) . '</p>';
			if ( 'keep' === $job['mode'] && $job['sheet_url'] ) echo '<p><a target="_blank" rel="noopener" href="' . esc_url( $job['sheet_url'] ) . '">Apri il riferimento al foglio scollegato (se accessibile)</a></p>';
			if ( ! empty( $job['page_warning'] ) ) echo '<p>' . esc_html( $job['page_warning'] ) . '</p>';
		} else {
			$error = sanitize_text_field( wp_unslash( $_GET['mi_delete_error'] ?? ( $job['error'] ?? '' ) ) );
			if ( $error ) echo '<p role="alert">' . esc_html( $error ) . '</p>';
			if ( $job ) echo '<p class="mi-action-progress" role="status">' . esc_html( $job['title'] ) . ' — In eliminazione. ' . ( 'google' === $job['stage'] ? 'Pulizia Google da completare.' : 'Pulizia WordPress da completare.' ) . ' Le nuove operazioni sono bloccate.</p>';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" novalidate data-mi-delete-ajax="' . esc_url( admin_url( 'admin-ajax.php' ) ) . '" data-mi-delete-form' . ( $job && ! $error ? ' data-mi-delete-continue' : '' ) . '><input type="hidden" name="action" value="mi_delete_event"><input type="hidden" name="event_id" value="' . esc_attr( $id ) . '">';
			wp_nonce_field( 'mi_delete_event_' . $id );
			if ( ! $job ) {
				try {
					$data = self::preview( $id );
					global $wpdb;
					$active = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}mi_registrations WHERE event_id=%d AND status NOT IN ('CANCELLED','EXPIRED')", $id ) );
					if ( $wpdb->last_error ) throw new RuntimeException( 'Verifica delle iscrizioni attive non disponibile. Riprova.' );
					if ( $active ) {
						$communications = add_query_arg( array( 'mi_portal' => 1, 'mi_portal_view' => 'communications', 'mi_portal_event' => $id ), home_url( '/' ) );
						echo '<aside class="mi-portal-notice"><p><strong>Gli iscritti riceveranno automaticamente un avviso di eliminazione.</strong></p><p>L’avviso sarà inviato dopo il completamento, secondo la modalità email configurata; in prova sarà destinato solo all’indirizzo di test. Eventuali rimborsi restano da gestire separatamente. Se vuoi, prima di eliminare puoi inviare agli iscritti ulteriori spiegazioni.</p><p><a href="' . esc_url( $communications ) . '">Invia ulteriori spiegazioni (facoltativo)</a></p></aside>';
					}
					echo '<h3>' . esc_html( $data['title'] ) . '</h3><dl>';
					foreach ( $data['counts'] as $label => $count ) echo '<dt>' . esc_html( $label ) . '</dt><dd>' . esc_html( $count ) . '</dd>';
					echo '</dl><p>Questi dati saranno eliminati definitivamente, insieme a contatori, revisioni e repliche centrali. Gruppi, utenti e immagini condivise rimarranno.</p>';
					if ( $data['sheet_url'] ) echo '<p><a href="' . esc_url( $data['sheet_url'] ) . '" target="_blank" rel="noopener">Apri il foglio collegato</a></p>';
					echo '<fieldset><legend>Eventuale foglio Google</legend><label class="mi-check"><input type="radio" name="sheet_mode" value="trash"> Sposta anche il foglio Google nel cestino</label><label class="mi-check"><input type="radio" name="sheet_mode" value="keep"> Conserva il foglio come copia scollegata</label></fieldset>';
					echo '<input type="hidden" name="fingerprint" value="' . esc_attr( $data['fingerprint'] ) . '"><input type="hidden" name="request_id" value="' . esc_attr( wp_generate_uuid4() ) . '">';
					if ( $data['counts']['Iscrizioni'] ) echo '<label>Per confermare riscrivi il titolo dell’evento<input name="confirm_title" autocomplete="off"></label>';
					echo '<label class="mi-check"><input type="checkbox" name="confirm_delete" value="1"> Ho compreso che i dati dell’evento saranno eliminati</label><button type="submit" class="mi-danger">Elimina evento e dati</button>';
				} catch ( Throwable $error ) { echo '<p role="alert">' . esc_html( $error->getMessage() ) . '</p>'; }
			} else echo '<button type="submit">Riprendi eliminazione</button>';
			echo '</form>';
			if ( $job && 'google' === $job['stage'] && 'trash' === $job['mode'] && ! empty( $job['error'] ) && current_user_can( 'manage_options' ) ) {
				echo '<details><summary>Sblocco amministrativo: prosegui senza cestinare il file</summary><p>Il file potrebbe esistere ancora e contenere dati degli iscritti. Questa scelta non verifica né elimina il file: registra la decisione e completa l’eliminazione dell’evento.</p><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="mi_delete_event"><input type="hidden" name="event_id" value="' . esc_attr( $id ) . '"><input type="hidden" name="request_id" value="' . esc_attr( $job['request'] ) . '"><input type="hidden" name="preserve_file" value="1">';
				wp_nonce_field( 'mi_delete_event_' . $id );
				echo '<label>Motivazione<textarea name="preserve_reason" required maxlength="500"></textarea></label><label><input type="checkbox" name="confirm_preserve" value="1" required> Confermo di proseguire senza ulteriori tentativi di cestinamento del file Drive</label><button type="submit" class="mi-danger">Conferma sblocco e prosegui</button></form></details>';
			}
		}
		if ( ! empty( $job['preserve_file'] ) ) echo '<p>Decisione amministrativa registrata: utente ' . esc_html( $job['preserve_file']['actor'] ) . ', ' . esc_html( $job['preserve_file']['at'] ) . '. Motivazione: ' . esc_html( $job['preserve_file']['reason'] ) . '. Riferimento Drive: ' . esc_html( $job['preserve_file']['sheet_id'] ) . '.</p>';
		echo '<p><a href="' . esc_url( add_query_arg( array( 'mi_portal' => 1, 'mi_portal_view' => 'manage' ), home_url( '/' ) ) ) . '">Torna a Gestisci eventi</a></p></section>';
	}
}

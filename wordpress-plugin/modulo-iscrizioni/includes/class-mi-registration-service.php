<?php

defined( 'ABSPATH' ) || exit;
require_once __DIR__ . '/class-mi-rate-window.php';
require_once __DIR__ . '/class-mi-option-rules.php';
require_once __DIR__ . '/class-mi-payment-people.php';

final class MI_Registration_Service {
	/** Firma lato server l'istante di caricamento del modulo; il client non può dichiarare un'attesa inventata. */
	public static function create_registration_start_token( $event_id ) {
		$event_id = absint( $event_id );
		$issued_at = time();
		try { $nonce = bin2hex( random_bytes( 16 ) ); }
		catch ( Throwable $error ) { $nonce = substr( hash( 'sha256', wp_generate_password( 64, false, false ) . '|' . microtime( true ) ), 0, 32 ); }
		$message = $event_id . '|' . $issued_at . '|' . $nonce;
		return $issued_at . '.' . $nonce . '.' . hash_hmac( 'sha256', 'mi_registration_start|' . $message, wp_salt( 'auth' ) );
	}
	private static function valid_registration_start_token( $token, $event_id ) {
		if ( ! is_string( $token ) || ! preg_match( '/^([0-9]{10})\.([a-f0-9]{32})\.([a-f0-9]{64})$/D', $token, $match ) ) return false;
		$issued_at = (int) $match[1];
		$age = time() - $issued_at;
		if ( $age < 2 || $age > DAY_IN_SECONDS ) return false;
		$message = absint( $event_id ) . '|' . $issued_at . '|' . $match[2];
		$expected = hash_hmac( 'sha256', 'mi_registration_start|' . $message, wp_salt( 'auth' ) );
		return hash_equals( $expected, $match[3] );
	}
	/**
	 * Calcola una scadenza UTC quando una posizione torna in attesa di pagamento.
	 * La rettifica non crea una scadenza individuale se l'evento non ne aveva una
	 * comune. Quando la scadenza comune è trascorsa o troppo vicina, concede almeno
	 * la finestra configurata per la rettifica; le offerte della lista d'attesa restano separate.
	 */
	public static function reopened_payment_deadline( array $registration, $now = null ) {
		$now = null === $now ? time() : (int) $now;
		$deadline = trim( (string) ( $registration['payment_deadline_at'] ?? '' ) );
		$deadline_timestamp = '' === $deadline ? false : strtotime( $deadline . ' UTC' );
		$snapshot = json_decode( (string) ( $registration['snapshot_json'] ?? '' ), true );
		$event_snapshot = is_array( $snapshot ) ? (array) ( $snapshot['event'] ?? array() ) : array();
		$common_deadline = trim( (string) ( $event_snapshot['payment_deadline_at'] ?? '' ) );
		$reservation_minutes = min( 10080, absint( $event_snapshot['reservation_minutes'] ?? 0 ) );
		// Le versioni precedenti potevano trasformare un termine mancante in 48 ore.
		// Il riepilogo originario distingue quel timer artificiale da una scadenza comune.
		$deadline_source = self::has_payment_deadline_source( $registration );
		if ( null === $deadline_source ) return false !== $deadline_timestamp ? $deadline : null;
		if ( ! $deadline_source ) return null;
		if ( false === $deadline_timestamp && $common_deadline && preg_match( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $common_deadline ) && function_exists( 'wp_timezone' ) ) {
			$local_deadline = DateTimeImmutable::createFromFormat( 'Y-m-d\\TH:i', $common_deadline, wp_timezone() );
			if ( $local_deadline ) $deadline_timestamp = $local_deadline->getTimestamp();
		}
		if ( false === $deadline_timestamp && $reservation_minutes && ! empty( $registration['created_at'] ) ) {
			$created_timestamp = strtotime( (string) $registration['created_at'] . ' UTC' );
			if ( false !== $created_timestamp ) $deadline_timestamp = $created_timestamp + $reservation_minutes * 60;
		}
		if ( false === $deadline_timestamp ) return null;
		$snapshot_hours = is_array( $snapshot ) ? absint( $snapshot['event']['reopened_payment_hours'] ?? 0 ) : 0;
		$stored_hours = function_exists( 'get_post_meta' ) ? absint( get_post_meta( (int) ( $registration['event_id'] ?? 0 ), '_mi_reopened_payment_hours', true ) ) : 0;
		$hours = min( 168, max( 1, $snapshot_hours ?: ( $stored_hours ?: 48 ) ) );
		$minimum_deadline = $now + $hours * 3600;
		return gmdate( 'Y-m-d H:i:s', max( $deadline_timestamp, $minimum_deadline ) );
	}

	/** Una scadenza può derivare dall'evento, dal timer di prenotazione o dall'accettazione di un posto in lista d'attesa. Null indica che la verifica del registro eventi non è riuscita. */
	private static function has_payment_deadline_source( array $registration ) {
		$snapshot = json_decode( (string) ( $registration['snapshot_json'] ?? '' ), true );
		$event = is_array( $snapshot ) ? (array) ( $snapshot['event'] ?? array() ) : array();
		if ( trim( (string) ( $event['payment_deadline_at'] ?? '' ) ) || absint( $event['reservation_minutes'] ?? 0 ) > 0 ) return true;
		if ( empty( $registration['id'] ) ) return false;
		global $wpdb;
		$accepted = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}mi_registration_events WHERE registration_id=%d AND event_type='WAITLIST_ACCEPTED' LIMIT 1", (int) $registration['id'] ) );
		return $wpdb->last_error ? null : (bool) $accepted;
	}

	private static function payment_coverage( array $registration ) {
		global $wpdb;
		$payments = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}mi_payments WHERE registration_id=%d ORDER BY id", $registration['id'] ), ARRAY_A );
		if ( $wpdb->last_error ) throw new RuntimeException( 'Movimenti non disponibili.' );
		$paid = 0; foreach ( $payments as $payment ) $paid += ( 'REFUND' === $payment['transaction_kind'] ? -1 : 1 ) * (int) $payment['amount_cents'];
		$position = MI_Payment_People::read( $registration, $payments );
		$covered = MI_Payment_People::covered( $position, $registration['economic_mode'] ?? '' );
		if ( null === $covered ) $covered = $paid >= (int) ( $registration['initial_due_cents'] ?? 0 );
		return array( 'covered' => $covered, 'paid' => $paid, 'position' => $position );
	}
	public static function ensure_published_revision( $event_id, $force = false ) {
		if ( class_exists( 'MI_Event_Deletion' ) ) { $lease = MI_Event_Deletion::enter( $event_id ); if ( is_wp_error( $lease ) ) return $lease; }
		global $wpdb;
		$event_id = absint( $event_id );
		$event = get_post( $event_id );
		if ( ! $event || MI_Event_Post_Type::EVENT_TYPE !== $event->post_type || 'publish' !== $event->post_status ) {
			return null;
		}
		$table = $wpdb->prefix . 'mi_event_revisions';
		$config = self::public_event( $event_id, true );
		if ( is_wp_error( $config ) ) {
			return null;
		}
		unset( $config['availability'], $config['revision'] );
		$config['schema_version'] = MI_VERSION;
		$canonical = MI_Workspace_Client::stable_json( $config );
		$hash = hash( 'sha256', $canonical );
		$existing = $wpdb->get_row( $wpdb->prepare( "SELECT id, revision_number, config_hash, config_json FROM {$table} WHERE event_id = %d AND config_hash = %s", $event_id, $hash ), ARRAY_A );
		if ( $existing ) {
			self::publish_capacity_revision( $event_id, $config, (int) $existing['id'] );
			delete_post_meta( $event_id, '_mi_needs_republish' );
			return $existing;
		}
		if ( ! $force && get_post_meta( $event_id, '_mi_published_revision_id', true ) ) {
			return self::published_revision_row( $event_id );
		}
		$inserted = false;
		$revision_number = 0;
		for ( $attempt = 0; $attempt < 3 && false === $inserted; $attempt++ ) {
			$revision_number = 1 + (int) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(MAX(revision_number), 0) FROM {$table} WHERE event_id = %d", $event_id ) );
			$inserted = $wpdb->insert( $table, array( 'event_id' => $event_id, 'revision_number' => $revision_number, 'config_hash' => $hash, 'config_json' => $canonical, 'created_at' => current_time( 'mysql', true ) ), array( '%d', '%d', '%s', '%s', '%s' ) );
			if ( false === $inserted ) {
				// Un salvataggio concorrente può aver creato lo stesso hash o occupato il numero di revisione.
				$existing = $wpdb->get_row( $wpdb->prepare( "SELECT id, revision_number, config_hash, config_json FROM {$table} WHERE event_id = %d AND config_hash = %s", $event_id, $hash ), ARRAY_A );
				if ( $existing ) {
					self::publish_capacity_revision( $event_id, $config, (int) $existing['id'] );
					delete_post_meta( $event_id, '_mi_needs_republish' );
					return $existing;
				}
			}
		}
		if ( false === $inserted ) {
			return null;
		}
		$revision = array( 'id' => (int) $wpdb->insert_id, 'revision_number' => $revision_number, 'config_hash' => $hash, 'config_json' => $canonical );
		self::publish_capacity_revision( $event_id, $config, $revision['id'] );
		delete_post_meta( $event_id, '_mi_needs_republish' );
		return $revision;
	}

	private static function publish_capacity_revision( $event_id, $config, $revision_id ) {
		$old_id = (int) get_post_meta( $event_id, '_mi_published_revision_id', true );
		if ( $revision_id === $old_id ) return;
		$old = $old_id ? self::published_revision_row( $event_id ) : null;
		update_post_meta( $event_id, '_mi_published_revision_id', $revision_id );
		if ( ! $old || empty( $config['waitlist_enabled'] ) ) return;
		$previous = json_decode( $old['config_json'], true );
		$increased = $config['capacity'] > (int) ( $previous['capacity'] ?? 0 );
		$limits = array_column( $previous['ticket_types'] ?? array(), 'capacity', 'code' );
		foreach ( $config['ticket_types'] as $type ) {
			$before = (int) ( $limits[$type['code']] ?? 0 );
			$after = (int) ( $type['capacity'] ?? 0 );
			if ( $before && ( ! $after || $after > $before ) ) $increased = true;
		}
		if ( $increased ) {
			delete_option( 'mi_promote_failures_' . $event_id );
			delete_option( 'mi_promote_last_error_' . $event_id );
			update_option( 'mi_promote_reset_partial_attempts_' . $event_id, 1, false );
			if ( ! wp_next_scheduled( 'mi_promote_available_places', array( $event_id ) ) ) wp_schedule_single_event( time(), 'mi_promote_available_places', array( $event_id ) );
		}
	}

	private static function published_revision_row( $event_id ) {
		global $wpdb;
		$table = $wpdb->prefix . 'mi_event_revisions';
		$revision_id = absint( get_post_meta( $event_id, '_mi_published_revision_id', true ) );
		if ( $revision_id ) {
			$row = $wpdb->get_row( $wpdb->prepare( "SELECT id, revision_number, config_hash, config_json FROM {$table} WHERE id = %d AND event_id = %d", $revision_id, $event_id ), ARRAY_A );
			if ( $row ) {
				return $row;
			}
		}
		return $wpdb->get_row( $wpdb->prepare( "SELECT id, revision_number, config_hash, config_json FROM {$table} WHERE event_id = %d ORDER BY revision_number DESC LIMIT 1", $event_id ), ARRAY_A );
	}

	public static function public_event( $event_id, $allow_unpublished = false, $include_availability = true ) {
		if ( class_exists( 'MI_Event_Deletion' ) && MI_Event_Deletion::job( $event_id ) ) return new WP_Error( 'mi_event_deleting', 'Evento non disponibile: eliminazione in corso.', array( 'status' => 410 ) );
		$event = get_post( $event_id );
		$allowed_status = $allow_unpublished ? array( 'publish', 'draft', 'private' ) : array( 'publish' );
		if ( ! $event || MI_Event_Post_Type::EVENT_TYPE !== $event->post_type || ! in_array( $event->post_status, $allowed_status, true ) ) {
			return new WP_Error( 'mi_event_not_found', 'Evento non disponibile.', array( 'status' => 404 ) );
		}
		// Il percorso pubblico usa l'istantanea immutabile già pubblicata. Risolverla
		// prima dei metadati evita di ricostruire (e poi scartare) l'intero evento a
		// ogni pagina e GET REST. La modalità anteprima continua invece a leggere la
		// configurazione corrente.
		if ( ! $allow_unpublished ) {
			$revision = self::published_revision_row( $event_id );
			if ( ! $revision ) $revision = self::ensure_published_revision( $event_id, true );
			if ( ! $revision ) {
				return new WP_Error( 'mi_event_revision_unavailable', 'La revisione pubblicata non è disponibile. Riprova più tardi.', array( 'status' => 503 ) );
			}
			$revision_config = json_decode( (string) $revision['config_json'], true );
			if ( is_array( $revision_config ) && ( empty( $revision_config['privacy_url'] ) || empty( $revision_config['privacy_policy_version'] ) || empty( $revision_config['privacy_consent_id'] ) ) ) {
				$revision = self::ensure_published_revision( $event_id, true );
				$revision_config = $revision ? json_decode( (string) $revision['config_json'], true ) : null;
			}
			if ( ! is_array( $revision_config ) ) {
				return new WP_Error( 'mi_event_revision_unavailable', 'La revisione pubblicata non è disponibile. Riprova più tardi.', array( 'status' => 503 ) );
			}
			// Il gruppo attuale è la destinazione autorevole del nuovo consenso, anche
			// quando una revisione storica conteneva zero o un gruppo precedente.
			$revision_config['activity_id'] = absint( get_post_meta( $event_id, '_mi_activity_id', true ) );
			$revision_config['activity'] = $revision_config['activity_id'] ? get_the_title( $revision_config['activity_id'] ) : '';
			if ( ! empty( $revision_config['marketing_enabled'] ) ) {
				if ( ! $revision_config['activity_id'] || MI_Event_Post_Type::GROUP_TYPE !== get_post_type( $revision_config['activity_id'] ) ) {
					return new WP_Error( 'mi_marketing_group_misconfigured', 'La richiesta di consenso per eventi simili richiede un gruppo valido. Correggi o disattiva l’opzione nell’evento.', array( 'status' => 409 ) );
				}
				$marketing_consent_id = (string) get_post_meta( $event_id, '_mi_marketing_consent_id', true );
				if ( '' === $marketing_consent_id ) {
					$marketing_consent_id = 'marketing-' . absint( $event_id );
				}
				$revision_config['marketing_consent_id'] = $marketing_consent_id;
			}
			$revision_config['revision'] = array( 'id' => (int) $revision['id'], 'number' => (int) $revision['revision_number'], 'hash' => (string) $revision['config_hash'] );
			return $include_availability ? self::with_availability( $revision_config ) : $revision_config;
		}

		$ticket_types = get_post_meta( $event_id, '_mi_ticket_types', true );
		if ( ! is_array( $ticket_types ) || empty( $ticket_types ) ) {
			return new WP_Error( 'mi_event_invalid', 'Configurazione evento incompleta.', array( 'status' => 409 ) );
		}
		$privacy_url = self::privacy_policy_url();
		$privacy_policy_version = (string) get_post_meta( $event_id, '_mi_privacy_policy_version', true );
		$privacy_consent_id = (string) get_post_meta( $event_id, '_mi_privacy_consent_id', true );
		if ( '' === $privacy_policy_version ) {
			$privacy_policy_version = wp_date( 'Y-m' );
			update_post_meta( $event_id, '_mi_privacy_policy_version', $privacy_policy_version );
		}
		if ( '' === $privacy_consent_id ) {
			$privacy_consent_id = 'privacy-' . absint( $event_id );
			update_post_meta( $event_id, '_mi_privacy_consent_id', $privacy_consent_id );
		}

		$activity_id = absint( get_post_meta( $event_id, '_mi_activity_id', true ) );
		$activity = get_post( $activity_id );
		$marketing_enabled = '1' === get_post_meta( $event_id, '_mi_marketing_enabled', true );
		$marketing_consent_id = (string) get_post_meta( $event_id, '_mi_marketing_consent_id', true );
		if ( $marketing_enabled && ( ! $activity_id || ! $activity || MI_Event_Post_Type::GROUP_TYPE !== $activity->post_type || 'trash' === $activity->post_status ) ) {
			return new WP_Error( 'mi_marketing_group_misconfigured', 'La richiesta di consenso per eventi simili richiede un gruppo valido. Correggi o disattiva l’opzione nell’evento.', array( 'status' => 409 ) );
		}
		if ( $marketing_enabled && '' === $marketing_consent_id ) {
			$marketing_consent_id = 'marketing-' . absint( $event_id );
		}
		$field_configuration = MI_Field_Schema::event_configuration( $event_id );
		$activity_thumbnail_id = $activity ? get_post_thumbnail_id( $activity ) : 0;
		$event_thumbnail_id = get_post_thumbnail_id( $event_id );
		$group_cover_id = $activity ? absint( get_post_meta( $activity_id, '_mi_group_cover_image_id', true ) ) : 0;
		$resolved_cover_id = $event_thumbnail_id ?: ( $group_cover_id ?: $activity_thumbnail_id );
		$external_group_logo = $activity ? esc_url_raw( get_post_meta( $activity_id, '_mi_group_logo_url', true ), array( 'https' ) ) : '';
		$external_group_cover = $activity ? esc_url_raw( get_post_meta( $activity_id, '_mi_group_cover_image_url', true ), array( 'https' ) ) : '';
		$legacy_activity_color = $activity ? sanitize_hex_color( get_post_meta( $activity_id, '_mi_accent_color', true ) ) : '';
		$activity_primary_color = $activity ? sanitize_hex_color( get_post_meta( $activity_id, '_mi_primary_color', true ) ) : '';
		$activity_secondary_color = $activity ? sanitize_hex_color( get_post_meta( $activity_id, '_mi_secondary_color', true ) ) : '';
		$activity_primary_color = $activity_primary_color ?: ( $legacy_activity_color ?: '#151b38' );
		$activity_secondary_color = $activity_secondary_color ?: '#337ab7';
		$public_event = array(
			'id'               => $event_id,
			'title'            => wp_specialchars_decode( get_the_title( $event_id ), ENT_QUOTES ),
			'description'      => mb_substr( wp_strip_all_tags( $event->post_content ), 0, 5000 ),
			'activity_id'      => $activity_id,
			'activity'         => $activity ? $activity->post_title : '',
			'activity_logo'    => $activity ? ( get_the_post_thumbnail_url( $activity, 'medium' ) ?: $external_group_logo ) : '',
			'activity_logo_alt'=> $activity_thumbnail_id ? (string) get_post_meta( $activity_thumbnail_id, '_wp_attachment_image_alt', true ) : '',
			'accent_color'     => $activity_primary_color,
			'resolved_branding'=> array(
				'primary_color'   => $activity_primary_color,
				'secondary_color' => $activity_secondary_color,
			),
			'cover_image'      => $resolved_cover_id ? (string) wp_get_attachment_image_url( $resolved_cover_id, 'large' ) : ( $external_group_cover ?: $external_group_logo ),
			'cover_image_alt'  => $resolved_cover_id ? (string) get_post_meta( $resolved_cover_id, '_wp_attachment_image_alt', true ) : '',
			'event_starts_at'  => (string) get_post_meta( $event_id, '_mi_event_starts_at', true ),
			'event_ends_at'    => (string) get_post_meta( $event_id, '_mi_event_ends_at', true ),
			'event_location'   => (string) get_post_meta( $event_id, '_mi_event_location', true ),
			'capacity'         => max( 1, absint( get_post_meta( $event_id, '_mi_capacity', true ) ) ),
			'availability_count_visible' => '0' !== (string) get_post_meta( $event_id, '_mi_availability_count_visible', true ),
			'waitlist_enabled' => '1' === get_post_meta( $event_id, '_mi_waitlist_enabled', true ),
			'waitlist_capacity' => min( 10000, max( 1, absint( get_post_meta( $event_id, '_mi_waitlist_capacity', true ) ?: 20 ) ) ),
			'reopened_payment_hours' => min( 168, max( 1, absint( get_post_meta( $event_id, '_mi_reopened_payment_hours', true ) ?: 48 ) ) ),
			'waitlist_offer_hours' => min( 168, max( 1, absint( get_post_meta( $event_id, '_mi_waitlist_offer_hours', true ) ?: 48 ) ) ),
			'waitlist_fast' => '1' === (string) get_post_meta( $event_id, '_mi_waitlist_fast', true ),
			'opens_at'         => (string) get_post_meta( $event_id, '_mi_registration_opens_at', true ),
			'closes_at'        => (string) get_post_meta( $event_id, '_mi_registration_closes_at', true ),
			'travel'           => class_exists( 'MI_Travel' ) ? MI_Travel::config( $event_id ) : array( 'enabled' => false ),
			'pricing_mode'     => (string) get_post_meta( $event_id, '_mi_pricing_mode', true ),
			'fixed_price_cents'=> max( 0, (int) get_post_meta( $event_id, '_mi_fixed_price_cents', true ) ),
			'economic_mode'    => (string) ( get_post_meta( $event_id, '_mi_economic_mode', true ) ?: 'REGISTRATION_ONLY' ),
			'operational_profile' => MI_Field_Schema::resolved_operational_profile( $event_id ),
			'deposit_percentage' => min( 99, max( 1, absint( get_post_meta( $event_id, '_mi_deposit_percentage', true ) ?: 30 ) ) ),
			'deposit_mode'       => 'FIXED' === strtoupper( (string) get_post_meta( $event_id, '_mi_deposit_mode', true ) ) ? 'FIXED' : 'PERCENTAGE',
			'deposit_fixed_cents'=> max( 0, (int) get_post_meta( $event_id, '_mi_deposit_fixed_cents', true ) ),
			'payment_methods'  => (array) get_post_meta( $event_id, '_mi_payment_methods', true ),
			'identifier_display' => in_array( strtoupper( (string) get_post_meta( $event_id, '_mi_identifier_display', true ) ), array( 'NONE', 'TEXT', 'QR', 'BARCODE' ), true ) ? strtoupper( (string) get_post_meta( $event_id, '_mi_identifier_display', true ) ) : 'TEXT',
			'ticket_types'     => array_values( $ticket_types ),
			'options'          => array_values( array_filter( (array) get_post_meta( $event_id, '_mi_options', true ), 'is_array' ) ),
			'data_profile'     => $field_configuration['profile'],
			'participant_fields'=> array_merge( MI_Field_Schema::public_fields( $field_configuration ), MI_Field_Schema::sanitize_custom_fields( get_post_meta( $event_id, '_mi_custom_participant_fields', true ) ) ),
			'participant_extra_scope' => 'ALL' === strtoupper( (string) get_post_meta( $event_id, '_mi_participant_extra_scope', true ) ) ? 'ALL' : 'ONE',
			'special_requests_enabled' => '1' === get_post_meta( $event_id, '_mi_special_requests_enabled', true ),
			'completion_url' => esc_url_raw( (string) get_post_meta( $event_id, '_mi_completion_url', true ), array( 'http', 'https' ) ),
			'payment_deadline_at'=> (string) get_post_meta( $event_id, '_mi_payment_deadline_at', true ),
			'reservation_minutes'=> min( 10080, absint( get_post_meta( $event_id, '_mi_reservation_minutes', true ) ) ),
			'privacy_url'      => $privacy_url,
			'privacy_policy_version' => $privacy_policy_version,
			'privacy_consent_id' => $privacy_consent_id,
			'marketing_enabled' => $marketing_enabled,
			'marketing_consent_id' => $marketing_consent_id,
		);
		return self::with_availability( $public_event );
	}

	private static function with_availability( $event ) {
		$availability = self::availability( $event );
		if ( is_wp_error( $availability ) ) return $availability;
		$event['availability'] = $availability;
		return $event;
	}

	public static function privacy_policy_url() {
		$url = get_privacy_policy_url();
		if ( $url ) return $url;
		$page = get_page_by_path( 'privacy-policy' );
		return $page instanceof WP_Post && 'publish' === $page->post_status ? (string) get_permalink( $page ) : '';
	}

	public static function registration_state( $event ) {
		$time_state = self::registration_time_state( $event );
		if ( 'OPEN' !== $time_state ) {
			return $time_state;
		}
		$availability = isset( $event['availability'] ) && is_array( $event['availability'] ) ? $event['availability'] : self::availability( $event );
		if ( is_wp_error( $availability ) ) return 'UNAVAILABLE';
		return $availability['full'] && ( empty( $event['waitlist_enabled'] ) || $availability['waitlist_remaining'] < 1 ) ? 'SOLD_OUT' : 'OPEN';
	}

	public static function registration_time_state( $event ) {
		$now = new DateTimeImmutable( 'now', wp_timezone() );
		$opens_input = (string) ( $event['opens_at'] ?? '' );
		$opens = self::local_datetime( $opens_input );
		$closes = self::local_datetime( $event['closes_at'] ?? '' );
		// Se manca la data di apertura, le iscrizioni sono subito attive; una data non valida non le attiva.
		if ( ( '' !== $opens_input && ! $opens ) || ! $closes || ( $opens && $closes <= $opens ) ) {
			return 'MISCONFIGURED';
		}
		if ( $opens && $now < $opens ) {
			return 'NOT_OPEN';
		}
		if ( $now > $closes ) {
			return 'CLOSED';
		}
		return 'OPEN';
	}

	/** Verifica le date nel portale prima di pubblicare o aggiornare un evento utilizzabile. */
	public static function validate_event_dates( $event, $saved_closing = null ) {
		$state = self::registration_time_state( $event );
		if ( 'MISCONFIGURED' === $state ) return new WP_Error( 'mi_event_dates', 'Inserisci una chiusura valida e successiva all’apertura. L’apertura può restare vuota per aprire subito le iscrizioni.' );
		$starts = self::local_datetime( $event['event_starts_at'] ?? '' );
		$closes = self::local_datetime( $event['closes_at'] ?? '' );
		if ( ! $starts ) return new WP_Error( 'mi_event_dates', 'Inserisci una data di inizio valida.' );
		$end_valid = self::validate_event_end( $event['event_starts_at'] ?? '', $event['event_ends_at'] ?? '' );
		if ( true !== $end_valid ) return $end_valid;
		if ( 'CLOSED' === $state && $event['closes_at'] !== $saved_closing ) return new WP_Error( 'mi_event_dates', 'La chiusura delle iscrizioni è già trascorsa. Aggiorna le date prima di proseguire.' );
		return true;
	}

	public static function validate_event_end( $start, $end ) {
		if ( '' === (string) $end ) return true;
		$starts = self::local_datetime( $start );
		$ends = self::local_datetime( $end );
		if ( ! $starts || ! $ends || $ends < $starts ) return new WP_Error( 'mi_event_dates', 'La conclusione dell’evento deve essere una data valida, uguale o successiva all’inizio.' );
		return true;
	}

	public static function availability( $event ) {
		global $wpdb;
		$event_id = absint( $event['id'] ?? 0 );
		$capacity = max( 1, absint( $event['capacity'] ?? 1 ) );
		$confirmed = 0;
		$waitlisted = 0;
		if ( $event_id ) {
			$table = $wpdb->prefix . 'mi_event_counters';
			$counter = $wpdb->get_row( $wpdb->prepare( "SELECT confirmed_count, waitlisted_count FROM {$table} WHERE event_id = %d", $event_id ), ARRAY_A );
			if ( $wpdb->last_error ) return self::availability_error();
			$confirmed = max( 0, (int) ( $counter['confirmed_count'] ?? 0 ) );
			$waitlisted = max( 0, (int) ( $counter['waitlisted_count'] ?? 0 ) );
		}
		$remaining = max( 0, $capacity - $confirmed );
		$ticket_availability = array();
		$any_ticket_available = false;
		if ( $event_id ) {
			$ticket_table = $wpdb->prefix . 'mi_ticket_counters';
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT ticket_type_code, confirmed_count, waitlisted_count FROM {$ticket_table} WHERE event_id = %d", $event_id ), ARRAY_A );
			if ( $wpdb->last_error || ! is_array( $rows ) ) return self::availability_error();
			$indexed = array();
			foreach ( $rows as $row ) {
				$indexed[ $row['ticket_type_code'] ] = $row;
			}
			foreach ( (array) ( $event['ticket_types'] ?? array() ) as $ticket ) {
				$code = (string) $ticket['code'];
				$type_capacity = absint( $ticket['capacity'] ?? 0 );
				$type_confirmed = (int) ( $indexed[ $code ]['confirmed_count'] ?? 0 );
				$type_remaining = $type_capacity ? max( 0, $type_capacity - $type_confirmed ) : null;
				if ( null === $type_remaining || $type_remaining > 0 ) {
					$any_ticket_available = true;
				}
				$ticket_availability[ $code ] = array( 'capacity' => $type_capacity, 'confirmed' => $type_confirmed, 'waitlisted' => (int) ( $indexed[ $code ]['waitlisted_count'] ?? 0 ), 'remaining' => $type_remaining );
			}
		}
		$waitlist_capacity = min( 10000, max( 1, absint( $event['waitlist_capacity'] ?? 20 ) ) );
		$waitlist_remaining = max( 0, $waitlist_capacity - $waitlisted );
		return array( 'capacity' => $capacity, 'confirmed' => $confirmed, 'waitlisted' => $waitlisted, 'waitlist_capacity' => $waitlist_capacity, 'waitlist_remaining' => $waitlist_remaining, 'remaining' => $remaining, 'full' => 0 === $remaining || ( ! empty( $event['ticket_types'] ) && ! $any_ticket_available ), 'ticket_types' => $ticket_availability );
	}

	private static function availability_error() {
		return new WP_Error( 'mi_availability_unavailable', 'Disponibilità dei posti temporaneamente non verificabile. Riprova tra poco.', array( 'status' => 503 ) );
	}

	public static function create( $event_id, $payload, $idempotency_key, $allow_unpublished = false, $audit_actor = 'PUBLIC_FORM', $trusted_operator = false ) {
		if ( class_exists( 'MI_Event_Deletion' ) ) { $lease = MI_Event_Deletion::enter( $event_id, false, true ); if ( is_wp_error( $lease ) ) return $lease; }
		global $wpdb;
		$event_id = absint( $event_id );
		$idempotency_key = preg_replace( '/[^a-zA-Z0-9_-]/', '', (string) $idempotency_key );
		if ( strlen( $idempotency_key ) < 16 || strlen( $idempotency_key ) > 64 ) {
			return new WP_Error( 'mi_idempotency', 'Identificativo richiesta non valido.', array( 'status' => 400 ) );
		}
		$registrations_table = $wpdb->prefix . 'mi_registrations';
		$existing = $wpdb->get_row( $wpdb->prepare( "SELECT id, order_code, status, workspace_status, economic_mode, total_cents, initial_due_cents, balance_cents, payment_methods_json, snapshot_json FROM {$registrations_table} WHERE event_id = %d AND idempotency_key = %s", $event_id, $idempotency_key ), ARRAY_A );
		if ( $existing ) {
			$replay_error = self::check_replay_payload( $existing, $payload );
			if ( $replay_error ) return $replay_error;
			$workspace_status = self::accoda_sincronizzazione_workspace( (int) $existing['id'], $existing['workspace_status'] );
			return array( 'order_code' => $existing['order_code'], 'status' => $existing['status'], 'workspace_status' => $workspace_status, 'economic_summary' => self::riepilogo_salvato( $existing ), 'replayed' => true );
		}

		if ( get_post_meta( $event_id, '_mi_event_cancellation_job', true ) || get_post_meta( $event_id, '_mi_event_cancelled_at', true ) ) return new WP_Error( 'mi_event_cancelled', 'Evento in annullamento o annullato.', array( 'status' => 409 ) );
		$event = self::public_event( $event_id, (bool) $allow_unpublished );
		if ( is_wp_error( $event ) ) {
			return $event;
		}
		if ( ! $allow_unpublished && 'OPEN' !== self::registration_time_state( $event ) ) {
			return new WP_Error( 'mi_registration_closed', 'Le iscrizioni non sono aperte.', array( 'status' => 409 ) );
		}

		if ( ! $trusted_operator && ! empty( $payload['website'] ) ) {
			return new WP_Error( 'mi_spam', 'Richiesta non valida.', array( 'status' => 400 ) );
		}
		if ( ! $trusted_operator && ! self::valid_registration_start_token( $payload['form_start_token'] ?? '', $event_id ) ) {
			return new WP_Error( 'mi_form_timing', 'Aggiorna la pagina e riprova.', array( 'status' => 400 ) );
		}

		$selection = self::validate_selection( $event, $payload['tickets'] ?? array() );
		if ( is_wp_error( $selection ) ) {
			return $selection;
		}
		$order_options = self::validate_options( $payload['order_options'] ?? array(), $event['options'] ?? array(), 'ORDER' );
		if ( is_wp_error( $order_options ) ) {
			return $order_options;
		}
		$participants = self::validate_participants( $payload['participants'] ?? array(), $selection, $event['participant_fields'], $event['options'] ?? array(), $event['participant_extra_scope'] ?? 'ONE' );
		if ( is_wp_error( $participants ) ) {
			return $participants;
		}
		$buyer = self::validate_buyer( $payload['buyer'] ?? array() );
		if ( is_wp_error( $buyer ) ) {
			return $buyer;
		}
		if ( ! empty( $event['marketing_enabled'] ) && ! is_email( $buyer['email'] ) ) {
			return new WP_Error( 'mi_marketing_email_required', 'Per questo evento è necessario indicare l’indirizzo email del referente. La scelta di ricevere informazioni future resta facoltativa.', array( 'status' => 400 ) );
		}
		if ( class_exists( 'MI_Travel' ) ) {
			$participants = MI_Travel::validate_people( $event, $participants, $payload['participants'] ?? array(), $buyer['email'], $payload['travel_booking'] ?? null );
			if ( is_wp_error( $participants ) ) return $participants;
		}
		$special_requests = ! empty( $event['special_requests_enabled'] ) ? sanitize_textarea_field( $payload['special_requests'] ?? '' ) : '';
		if ( mb_strlen( $special_requests, 'UTF-8' ) > 2000 ) return new WP_Error( 'mi_special_requests_invalid', 'Le richieste particolari sono troppo lunghe.', array( 'status' => 400 ) );
		if ( true !== ( $payload['privacy_accepted'] ?? false ) ) {
			return new WP_Error( 'mi_privacy_required', 'È necessario accettare l’informativa privacy.', array( 'status' => 400 ) );
		}
		if ( empty( $event['privacy_url'] ) || empty( $event['privacy_policy_version'] ) || empty( $event['privacy_consent_id'] ) ) {
			return new WP_Error( 'mi_privacy_misconfigured', 'L’informativa privacy dell’evento non è configurata.', array( 'status' => 409 ) );
		}
		if ( ! empty( $event['marketing_enabled'] ) && empty( $event['marketing_consent_id'] ) ) {
			return new WP_Error( 'mi_marketing_misconfigured', 'Le comunicazioni su future iniziative non sono configurate correttamente. Salva nuovamente l’evento oppure disattiva questa opzione.', array( 'status' => 409 ) );
		}
		$marketing_accepted = ! empty( $event['marketing_enabled'] ) && true === ( $payload['marketing_accepted'] ?? false );
		$counters_table = $wpdb->prefix . 'mi_event_counters';
		$ticket_counters_table = $wpdb->prefix . 'mi_ticket_counters';
		$items_table = $wpdb->prefix . 'mi_registration_items';
		$participants_table = $wpdb->prefix . 'mi_participants';
		$payments_table = $wpdb->prefix . 'mi_payments';
		$outbox_table = $wpdb->prefix . 'mi_email_outbox';
		$now = current_time( 'mysql', true );
		$order_code = '';
		$options_total = 'ZERO' === ( $event['pricing_mode'] ?? '' ) ? 0 : self::options_total( $order_options, $participants );
		if ( $selection['total_cents'] + $options_total > 100000000 ) {
			return new WP_Error( 'mi_total_limit', 'Il totale dell’iscrizione supera il limite di 1.000.000 €. Riduci le quantità o contatta la segreteria.', array( 'status' => 400 ) );
		}

		$rate_limit_locks = array();
		// La preparazione del banner può scaricare un'immagine remota: anticipala
		// alla promozione lista d'attesa e alla transazione dell'iscrizione.
		if ( class_exists( 'MI_Modello_Email' ) ) {
			try { MI_Modello_Email::stile_risolto( $event_id ); }
			catch ( Throwable $error ) { error_log( 'MI_EMAIL_STYLE_PREWARM_FAILED' ); }
		}
		if ( ! empty( $event['waitlist_enabled'] ) ) {
			try {
				// La lista esistente ha precedenza: prima di accogliere nuovi iscritti
				// si offre la disponibilità ai componenti non ancora considerati.
				self::promote_available_places( $event_id, true );
			} catch ( Throwable $error ) {
				return new WP_Error( 'mi_waitlist_promotion_retry', 'La lista d’attesa è in aggiornamento. Riprova tra poco; la richiesta non è stata registrata.', array( 'status' => 503 ) );
			}
		}
		try {
			if ( false === $wpdb->query( 'START TRANSACTION' ) ) throw new RuntimeException( 'Transazione non disponibile.' );
			if ( class_exists( 'MI_Management_Service' ) ) MI_Management_Service::lock_room_event( $event_id );
			if ( false === $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$counters_table} (event_id, confirmed_count, waitlisted_count, updated_at) VALUES (%d, 0, 0, %s)", $event_id, $now ) ) ) throw new RuntimeException( 'Contatore evento non disponibile.' );
			$counter = $wpdb->get_row( $wpdb->prepare( "SELECT confirmed_count, waitlisted_count FROM {$counters_table} WHERE event_id = %d FOR UPDATE", $event_id ), ARRAY_A );
			if ( ! $counter ) {
				throw new RuntimeException( 'Contatore non disponibile.' );
			}
			// Un'altra richiesta con la stessa chiave può essersi conclusa durante l'attesa del lock evento.
			// Una lettura bloccante la rileva anche con REPEATABLE READ prima di verificare capienza e date.
			$existing = $wpdb->get_row( $wpdb->prepare( "SELECT id, order_code, status, workspace_status, economic_mode, total_cents, initial_due_cents, balance_cents, payment_methods_json, snapshot_json FROM {$registrations_table} WHERE event_id = %d AND idempotency_key = %s FOR UPDATE", $event_id, $idempotency_key ), ARRAY_A );
			if ( $wpdb->last_error ) throw new RuntimeException( 'Verifica richiesta non disponibile.' );
			if ( $existing ) {
				$wpdb->query( 'ROLLBACK' );
				$replay_error = self::check_replay_payload( $existing, $payload );
				if ( $replay_error ) return $replay_error;
				$workspace_status = self::accoda_sincronizzazione_workspace( (int) $existing['id'], $existing['workspace_status'] );
				return array( 'order_code' => $existing['order_code'], 'status' => $existing['status'], 'workspace_status' => $workspace_status, 'economic_summary' => self::riepilogo_salvato( $existing ), 'replayed' => true );
			}
			if ( ! $allow_unpublished && 'OPEN' !== self::registration_time_state( $event ) ) {
				$wpdb->query( 'ROLLBACK' );
				return new WP_Error( 'mi_registration_closed', 'Le iscrizioni sono state chiuse. Aggiorna la pagina.', array( 'status' => 409 ) );
			}
			$ticket_counts = array();
			foreach ( $selection['items'] as $item ) {
				if ( false === $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$ticket_counters_table} (event_id, ticket_type_code, confirmed_count, waitlisted_count, updated_at) VALUES (%d, %s, 0, 0, %s)", $event_id, $item['code'], $now ) ) ) throw new RuntimeException( 'Contatore tipologia non disponibile.' );
			}
			$ticket_codes = array_column( $selection['items'], 'code' );
			sort( $ticket_codes, SORT_STRING );
			foreach ( $ticket_codes as $ticket_code ) {
				$ticket_counts[ $ticket_code ] = $wpdb->get_row( $wpdb->prepare( "SELECT confirmed_count, waitlisted_count FROM {$ticket_counters_table} WHERE event_id = %d AND ticket_type_code = %s FOR UPDATE", $event_id, $ticket_code ), ARRAY_A );
				if ( $wpdb->last_error || ! $ticket_counts[ $ticket_code ] ) throw new RuntimeException( 'Contatore tipologia non disponibile.' );
			}
			$partial_priority_pending = (bool) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$registrations_table} WHERE event_id=%d AND status='WAITLIST_OFFERED' AND waitlist_partial_type IS NOT NULL AND capacity_released_at IS NULL LIMIT 1 FOR UPDATE", $event_id ) );
			if ( $wpdb->last_error ) throw new RuntimeException( 'Priorità della lista d’attesa non disponibile.' );
			$remaining = $partial_priority_pending ? 0 : max( 0, (int) $event['capacity'] - (int) $counter['confirmed_count'] );
			$waitlist_remaining = max( 0, (int) ( $event['waitlist_capacity'] ?? 20 ) - (int) $counter['waitlisted_count'] );
			$availability = (array) ( $event['availability'] ?? array() );
			$availability['remaining'] = $remaining;
			$availability['confirmed'] = (int) $counter['confirmed_count'];
			$availability['waitlisted'] = (int) $counter['waitlisted_count'];
			$availability['waitlist_remaining'] = $waitlist_remaining;
			$availability['full'] = 0 === $remaining;
			foreach ( $selection['items'] as $item ) {
				$type_capacity = absint( $item['capacity'] ?? 0 );
				$availability['ticket_types'][$item['code']]['remaining'] = $type_capacity ? max( 0, $type_capacity - (int) $ticket_counts[$item['code']]['confirmed_count'] ) : null;
			}
			$capacity_error_data = array( 'status' => 409, 'availability' => $availability, 'waitlist_enabled' => (bool) $event['waitlist_enabled'] );
			$type_capacity_available = ! $partial_priority_pending;
			foreach ( $selection['items'] as $item ) {
				$type_capacity = absint( $item['capacity'] ?? 0 );
				if ( $type_capacity && (int) ( $ticket_counts[ $item['code'] ]['confirmed_count'] ?? 0 ) + (int) $item['quantity'] > $type_capacity ) {
					$type_capacity_available = false;
					break;
				}
			}
			if ( $selection['quantity'] <= $remaining && $type_capacity_available ) {
				$status = in_array( $event['economic_mode'] ?? '', array( 'FULL_PAYMENT', 'DEPOSIT_BALANCE' ), true ) && ( $selection['total_cents'] + $options_total ) > 0 ? 'PENDING_PAYMENT' : 'CONFIRMED';
				$counter_field = 'confirmed_count';
			} elseif ( $event['waitlist_enabled'] ) {
				if ( $selection['quantity'] > $waitlist_remaining ) {
					$wpdb->query( 'ROLLBACK' );
					return new WP_Error( 'mi_waitlist_full', 0 === $waitlist_remaining ? 'La lista d’attesa è al completo e al momento non può accettare altre richieste.' : 'Nella lista d’attesa restano ' . $waitlist_remaining . ' posti: la richiesta non può essere inserita perché comprende più persone.' , $capacity_error_data );
				}
				if ( ! $allow_unpublished && ! $trusted_operator && true !== ( $payload['waitlist_accepted'] ?? false ) ) {
					$wpdb->query( 'ROLLBACK' );
					return new WP_Error( 'mi_waitlist_confirmation_required', 'I posti disponibili non bastano per tutta la prenotazione. Nessuna iscrizione è stata registrata: riduci il numero degli iscritti oppure accetta la lista d’attesa per tutto il gruppo.', $capacity_error_data );
				}
				$status = 'WAITLISTED';
				$counter_field = 'waitlisted_count';
				if ( empty( $buyer['email'] ) ) {
					$wpdb->query( 'ROLLBACK' );
					return new WP_Error( 'mi_waitlist_email_required', 'Per entrare in lista d’attesa è necessario indicare un indirizzo email.', array( 'status' => 400 ) );
				}
			} else {
				$wpdb->query( 'ROLLBACK' );
				return new WP_Error( 'mi_sold_out', 'I posti disponibili non bastano per tutta la prenotazione. Riduci il numero degli iscritti.', $capacity_error_data );
			}
			if ( 'WAITLISTED' !== $status && class_exists( 'MI_Travel' ) && MI_Travel::pending_people( $participants ) ) $status = 'TRAVEL_PENDING';
			$quote_people = array(); $quote_items = array();
			foreach ( $participants as $n => $person ) $quote_people[] = array( 'id' => $n + 1, 'ticket_type_code' => $person['ticket_type_code'], 'options_json' => wp_json_encode( $person['options'] ) );
			foreach ( $selection['items'] as $item ) $quote_items[] = array( 'ticket_type_code' => $item['code'], 'unit_price_cents' => $item['unit_price_cents'] );
			$quote_totals = MI_Payment_People::quote_totals( array( 'order_options_json' => wp_json_encode( $order_options ) ), $quote_people, $quote_items );
			$economic_summary = self::riepilogo_economico( $event, $selection['total_cents'] + $options_total, $status, count( $participants ), $quote_totals );
			// Una caparra nulla non deve creare un'attesa di pagamento impossibile da soddisfare.
			if ( 'PENDING_PAYMENT' === $status && (int) $economic_summary['initial_due_cents'] < 1 ) $status = 'CONFIRMED';
			// Consuma il limite solo dopo aver verificato capienza e lista d'attesa:
			// un conflitto di posti non deve impedire un successivo tentativo valido.
			if ( ! $allow_unpublished && ! $trusted_operator ) {
				$rate_limit = self::consume_registration_rate_limit( $event_id, $buyer['email'] ?: $buyer['phone'], $rate_limit_locks );
				if ( is_wp_error( $rate_limit ) ) { $wpdb->query( 'ROLLBACK' ); return $rate_limit; }
			}
			$order_code = self::generate_order_code( $event_id, $event['title'] );
			$expires_at = self::registration_expiry( $event, $status, $now );
			$revision = (array) ( $event['revision'] ?? array() );
			$accepted_at = current_time( 'mysql', true );
			$marketing_group_id = 0;
			$snapshot = self::build_order_snapshot( $event, $selection, $participants, $order_options, $buyer, $economic_summary, $status, $accepted_at, $marketing_accepted, $special_requests );
			$snapshot['request_hash'] = self::registration_request_hash( $payload );
			if ( 'WAITLISTED' === $status ) $snapshot['waitlist_accepted'] = true === ( $payload['waitlist_accepted'] ?? false );
			if ( ! empty( $event['marketing_enabled'] ) ) {
				$snapshot['consents']['marketing']['group_choice'] = $marketing_accepted ? 'YES' : 'UNSELECTED';
				if ( $marketing_accepted ) {
					$consent_text = MI_Group_Contacts::consent_text( $event['activity'] ?? '' );
					$snapshot['consents']['marketing']['text'] = $consent_text;
					$snapshot['consents']['marketing']['text_sha256'] = hash( 'sha256', $consent_text );
				}
				if ( $marketing_accepted ) $marketing_group_id = absint( $event['activity_id'] ) ?: absint( get_post_meta( $event_id, '_mi_activity_id', true ) );
			}
			$snapshot_json = wp_json_encode( $snapshot );
			if ( false === $snapshot_json ) {
				throw new RuntimeException( 'Istantanea ordine non serializzabile.' );
			}

			$inserted = $wpdb->insert(
				$registrations_table,
				array(
					'order_code'      => $order_code,
					'event_id'        => $event_id,
					'status'          => $status,
					'buyer_first_name'=> $buyer['first_name'],
					'buyer_last_name' => $buyer['last_name'],
					'buyer_email'     => $buyer['email'],
					'buyer_phone'     => $buyer['phone'],
					'special_requests'=> $special_requests,
					'total_qty'       => $selection['quantity'],
					'economic_mode'   => $economic_summary['mode'],
					'total_cents'     => $economic_summary['total_cents'],
					'initial_due_cents'=> $economic_summary['initial_due_cents'],
					'balance_cents'   => $economic_summary['balance_cents'],
					'payment_methods_json' => wp_json_encode( $economic_summary['payment_methods'] ),
					'order_options_json' => wp_json_encode( $order_options ),
					'event_revision_id' => absint( $revision['id'] ?? 0 ) ?: null,
					'event_revision_hash' => sanitize_text_field( $revision['hash'] ?? '' ),
					'snapshot_json'   => $snapshot_json,
					'privacy_consent_id' => sanitize_key( $event['privacy_consent_id'] ),
					'privacy_policy_version' => sanitize_text_field( $event['privacy_policy_version'] ),
					'privacy_accepted_at' => $accepted_at,
					'marketing_consent_id' => $marketing_accepted ? sanitize_key( $event['marketing_consent_id'] ) : null,
					'marketing_accepted_at' => $marketing_accepted ? $accepted_at : null,
					'expires_at'      => $expires_at,
					'payment_deadline_at' => $expires_at,
					'idempotency_key' => $idempotency_key,
					'created_at'      => $now,
				),
				null
			);
			if ( ! $inserted ) {
				$wpdb->query( 'ROLLBACK' );
				$existing = $wpdb->get_row( $wpdb->prepare( "SELECT id, order_code, status, workspace_status, economic_mode, total_cents, initial_due_cents, balance_cents, payment_methods_json, snapshot_json FROM {$registrations_table} WHERE event_id = %d AND idempotency_key = %s", $event_id, $idempotency_key ), ARRAY_A );
				if ( $existing ) {
					$replay_error = self::check_replay_payload( $existing, $payload );
					if ( $replay_error ) return $replay_error;
					$workspace_status = self::accoda_sincronizzazione_workspace( (int) $existing['id'], $existing['workspace_status'] );
					return array( 'order_code' => $existing['order_code'], 'status' => $existing['status'], 'workspace_status' => $workspace_status, 'economic_summary' => self::riepilogo_salvato( $existing ), 'replayed' => true );
				}
				throw new RuntimeException( 'Registrazione non salvata.' );
			}
			$registration_id = (int) $wpdb->insert_id;
			if ( $marketing_accepted ) {
				MI_Group_Contacts::enqueue_registration( $marketing_group_id, $registration_id, $event['title'], $accepted_at );
			}
			foreach ( $selection['items'] as $item ) {
				if ( false === $wpdb->insert( $items_table, array( 'registration_id' => $registration_id, 'ticket_type_code' => $item['code'], 'ticket_type_name' => $item['name'], 'quantity' => $item['quantity'], 'unit_price_cents' => $item['unit_price_cents'] ), array( '%d', '%s', '%s', '%d', '%d' ) ) ) {
					throw new RuntimeException( 'Quota non salvata.' );
				}
			}
			$participant_management = array();
			foreach ( $participants as $participant ) {
				$cancel_token = bin2hex( random_bytes( 32 ) );
				if ( false === $wpdb->insert( $participants_table, array( 'registration_id' => $registration_id, 'ticket_type_code' => $participant['ticket_type_code'], 'ticket_index' => $participant['ticket_index'], 'first_name' => $participant['first_name'], 'last_name' => $participant['last_name'], 'extra_json' => wp_json_encode( $participant['fields'] ), 'options_json' => wp_json_encode( $participant['options'] ), 'status' => 'ACTIVE', 'cancellation_token_hash' => hash( 'sha256', $cancel_token ) ), array( '%d', '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%s' ) ) ) {
					throw new RuntimeException( 'Partecipante non salvato.' );
				}
				$participant_management[] = array( 'participant_id' => (int) $wpdb->insert_id, 'name' => trim( $participant['first_name'] . ' ' . $participant['last_name'] ), 'url' => MI_Portal::participant_cancel_url( (int) $wpdb->insert_id, $cancel_token ) );
			}
			if ( class_exists( 'MI_Travel' ) ) MI_Travel::save_locked( $event, $registration_id, $participants );
			if ( class_exists( 'MI_Management_Service' ) ) {
				// Le opzioni sono già validate: senza alloggi selezionati non serve
				// rileggere prenotazione, partecipanti e inventario sotto transazione.
				$room_types = MI_Management_Service::room_types(); $needs_rooms = false;
				foreach ( $participants as $person ) foreach ( $person['options'] as $option ) {
					if ( isset( $room_types[ $option['code'] ?? '' ] ) && (int) ( $option['quantity'] ?? 0 ) > 0 ) { $needs_rooms = true; break 2; }
				}
				if ( $needs_rooms ) MI_Management_Service::auto_assign_rooms_locked( $registration_id );
			}
			$counter_updated = $wpdb->query( $wpdb->prepare( "UPDATE {$counters_table} SET {$counter_field} = {$counter_field} + %d, updated_at = %s WHERE event_id = %d", $selection['quantity'], $now, $event_id ) );
			if ( 1 !== $counter_updated ) {
				throw new RuntimeException( 'Contatore non aggiornato.' );
			}
			foreach ( $selection['items'] as $item ) {
				$ticket_updated = $wpdb->query( $wpdb->prepare( "UPDATE {$ticket_counters_table} SET {$counter_field} = {$counter_field} + %d, updated_at = %s WHERE event_id = %d AND ticket_type_code = %s", $item['quantity'], $now, $event_id, $item['code'] ) );
				if ( 1 !== $ticket_updated ) {
					throw new RuntimeException( 'Contatore tipologia non aggiornato.' );
				}
			}
			if ( class_exists( 'MI_Travel' ) && ! empty( $event['travel']['enabled'] ) && 'WAITLISTED' !== $status ) {
				// Riconcilia anche le nuove righe di viaggio prima di comporre conferme e notifiche.
				// Così un nuovo conducente o passeggero riceve un solo riepilogo aggiornato.
				MI_Travel::maintain_locked( $event_id, 0, 0, false, $registration_id );
				$current_registration = $wpdb->get_row( $wpdb->prepare( "SELECT status,economic_mode,total_cents,initial_due_cents,balance_cents,payment_methods_json,expires_at FROM {$registrations_table} WHERE id=%d FOR UPDATE", $registration_id ), ARRAY_A );
				if ( ! $current_registration || $wpdb->last_error ) throw new RuntimeException( 'Stato aggiornato della prenotazione non disponibile.' );
				$status = $current_registration['status'];
				$expires_at = $current_registration['expires_at'];
				$economic_summary = self::riepilogo_salvato( $current_registration );
				$snapshot['status'] = $status;
				$snapshot['economic_summary'] = $economic_summary;
				$snapshot_json = wp_json_encode( $snapshot );
				if ( false === $snapshot_json || false === $wpdb->update( $registrations_table, array( 'snapshot_json' => $snapshot_json ), array( 'id' => $registration_id ), array( '%s' ), array( '%d' ) ) ) throw new RuntimeException( 'Istantanea aggiornata non salvata.' );
			}
			if ( ! self::append_registration_event( $registration_id, 'CREATED', '', $status, sanitize_key( $audit_actor ), array( 'expires_at' => $expires_at ) ) ) {
				throw new RuntimeException( 'Evento di audit non salvato.' );
			}
			$email_items = array_merge( $selection['items'], $order_options );
			$email_values = MI_Modello_Email::valori_ordine( $event, $order_code, 'CONFIRMED' === $status ? 'Confermata' : ( 'PENDING_PAYMENT' === $status ? 'Da pagare' : ( 'TRAVEL_PENDING' === $status ? 'In attesa di passaggio' : 'Lista d’attesa' ) ), $selection['quantity'], $buyer['first_name'] . ' ' . $buyer['last_name'], $economic_summary, $email_items, $buyer['first_name'] );
			$email_values['_participant_management'] = $participant_management;
			$email_snapshot = 'WAITLISTED' === $status
				? MI_Modello_Email::crea_istantanea_lista_attesa( $event_id, $email_values )
				: MI_Modello_Email::crea_istantanea( $event_id, $email_values );
			if ( in_array( $status, array( 'CONFIRMED', 'PENDING_PAYMENT' ), true ) && in_array( $economic_summary['mode'], array( 'FULL_PAYMENT', 'DEPOSIT_BALANCE' ), true ) && (int) $economic_summary['total_cents'] > 0 ) {
				$email_snapshot['status_url'] = MI_Portal::status_url( $registration_id, $order_code, $buyer['email'] );
			}
			if ( 'TRAVEL_PENDING' === $status ) $email_snapshot = MI_Travel::pending_email( $event_id, $participant_management, $order_code, $economic_summary );
			if ( 'WAITLISTED' !== $status && class_exists( 'MI_Travel' ) ) $email_snapshot = MI_Travel::booking_cards( $email_snapshot, $event, $registration_id );
			// L'email può essere facoltativa: nessun invio partecipante da pianificare.
			$email_status = '';
			if ( $buyer['email'] ) {
				$email_status = MI_Spedizione_Email::stato_nuova_email( $email_snapshot );
				$payload_json = wp_json_encode( array( 'event_title' => $event['title'], 'order_code' => $order_code, 'status' => $status, 'quantity' => $selection['quantity'], 'total_cents' => $economic_summary['total_cents'], 'economic_summary' => $economic_summary, 'email_preview' => $email_snapshot ) );
				if ( false === $wpdb->insert( $outbox_table, array( 'registration_id' => $registration_id, 'recipient' => $buyer['email'], 'template_type' => 'REGISTRATION_CONFIRMATION', 'payload_json' => $payload_json, 'status' => $email_status, 'created_at' => $now ), array( '%d', '%s', '%s', '%s', '%s', '%s' ) ) ) {
					throw new RuntimeException( 'Outbox non salvata.' );
				}
			}
			$secretariat_recipient = MI_Spedizione_Email::destinatario_evento( $event_id );
			$secretariat_snapshot = MI_Modello_Email::crea_istantanea_nuova_iscrizione_segreteria( $event_id, $email_values, $registration_id );
			if ( class_exists( 'MI_Travel' ) ) $secretariat_snapshot = MI_Travel::confirmation_email( $secretariat_snapshot, $event, $registration_id );
			$secretariat_status = MI_Spedizione_Email::stato_nuova_email( $secretariat_snapshot );
			$secretariat_payload = wp_json_encode( array( 'event_title' => $event['title'], 'order_code' => $order_code, 'status' => $status, 'quantity' => $selection['quantity'], 'email_preview' => $secretariat_snapshot ) );
			if ( false === $secretariat_payload || false === $wpdb->insert( $outbox_table, array( 'registration_id' => $registration_id, 'recipient' => $secretariat_recipient, 'template_type' => 'REGISTRATION_SECRETARIAT_NOTIFICATION', 'payload_json' => $secretariat_payload, 'status' => $secretariat_status, 'created_at' => $now ), array( '%d', '%s', '%s', '%s', '%s', '%s' ) ) ) {
				throw new RuntimeException( 'Notifica alla segreteria non salvata.' );
			}
			if ( false === $wpdb->query( 'COMMIT' ) ) throw new RuntimeException( 'Conferma non ricevuta.' );
			foreach ( array_reverse( $rate_limit_locks ) as $rate_limit_lock ) $wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $rate_limit_lock ) );
			$rate_limit_locks = array();
			if ( $marketing_accepted ) {
				try { MI_Group_Contacts::process_pending( $registration_id, 1 ); }
				catch ( Throwable $error ) { error_log( 'MI_GROUP_CONTACT_QUEUE_DEFERRED' ); }
			}
			if ( class_exists( 'MI_Web_Push' ) ) {
				try { MI_Web_Push::schedule_registration( $registration_id, $event_id ); } catch ( Throwable $ignored ) {}
			}
			if ( MI_Spedizione_Email::email_da_spedire( $email_status ) || MI_Spedizione_Email::email_da_spedire( $secretariat_status ) ) {
				self::schedule_email_safely();
			}
			// Le assegnazioni sono già riconciliate nella transazione; qui avvia solo la coda persistente.
			if ( ! empty( $event['travel']['enabled'] ) ) {
				try { MI_Spedizione_Email::pianifica_spedizione(); } catch ( Throwable $ignored ) { error_log( 'MI_TRAVEL_EMAIL_SCHEDULE_FAILED' ); }
			}
			$workspace_status = self::accoda_sincronizzazione_workspace( $registration_id, 'PENDING' );
			return array( 'order_code' => $order_code, 'status' => $status, 'workspace_status' => $workspace_status, 'economic_summary' => $economic_summary, 'replayed' => false );
		} catch ( Throwable $error ) {
			$wpdb->query( 'ROLLBACK' );
			return new WP_Error( $error instanceof InvalidArgumentException ? 'mi_registration_conflict' : 'mi_storage_error', $error instanceof InvalidArgumentException ? $error->getMessage() : 'Non è stato possibile completare l’iscrizione.', array( 'status' => $error instanceof InvalidArgumentException ? 409 : 500 ) );
		} finally {
			foreach ( array_reverse( $rate_limit_locks ) as $rate_limit_lock ) $wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $rate_limit_lock ) );
		}
	}

	/**
	 * Incrementa i limiti sotto un named lock MySQL: get/set_transient da soli
	 * non sono atomici. Il limite per IP è volutamente più ampio per non
	 * penalizzare gruppi collegati dalla stessa rete; quello per email frena
	 * invece le ripetizioni sulla stessa identità.
	 */
	/** Restituisce l'IP del client; gli header proxy sono attendibili solo se REMOTE_ADDR è in una rete configurata. */
	public static function client_ip() {
		$remote = trim( (string) ( $_SERVER['REMOTE_ADDR'] ?? '' ) );
		if ( ! filter_var( $remote, FILTER_VALIDATE_IP ) ) return 'unknown';
		$trusted = defined( 'MI_TRUSTED_PROXY_CIDRS' ) ? MI_TRUSTED_PROXY_CIDRS : array();
		$trusted = apply_filters( 'mi_trusted_proxy_cidrs', $trusted );
		if ( is_string( $trusted ) ) $trusted = preg_split( '/[,\s]+/', $trusted, -1, PREG_SPLIT_NO_EMPTY );
		$trusted = array_values( array_filter( (array) $trusted, 'is_string' ) );
		if ( ! self::ip_in_cidrs( $remote, $trusted ) ) return $remote;
		$cloudflare_cidrs = defined( 'MI_CLOUDFLARE_PROXY_CIDRS' ) ? MI_CLOUDFLARE_PROXY_CIDRS : array();
		$cloudflare_cidrs = apply_filters( 'mi_cloudflare_proxy_cidrs', $cloudflare_cidrs );
		if ( is_string( $cloudflare_cidrs ) ) $cloudflare_cidrs = preg_split( '/[,\s]+/', $cloudflare_cidrs, -1, PREG_SPLIT_NO_EMPTY );
		$cloudflare_cidrs = array_values( array_filter( (array) $cloudflare_cidrs, 'is_string' ) );
		$cloudflare_ip = trim( (string) ( $_SERVER['HTTP_CF_CONNECTING_IP'] ?? '' ) );
		if ( filter_var( $cloudflare_ip, FILTER_VALIDATE_IP ) && self::ip_in_cidrs( $remote, $cloudflare_cidrs ) ) return $cloudflare_ip;
		$forwarded = array();
		foreach ( explode( ',', (string) ( $_SERVER['HTTP_X_FORWARDED_FOR'] ?? '' ) ) as $candidate ) {
			$candidate = trim( $candidate );
			if ( filter_var( $candidate, FILTER_VALIDATE_IP ) ) $forwarded[] = $candidate;
		}
		$client = $remote;
		foreach ( array_reverse( $forwarded ) as $candidate ) {
			if ( ! self::ip_in_cidrs( $client, $trusted ) ) break;
			$client = $candidate;
		}
		return $client;
	}

	private static function ip_in_cidrs( $ip, array $cidrs ) {
		$packed_ip = @inet_pton( (string) $ip );
		if ( false === $packed_ip ) return false;
		foreach ( $cidrs as $cidr ) {
			$parts = explode( '/', trim( (string) $cidr ), 2 );
			$packed_network = @inet_pton( $parts[0] );
			if ( false === $packed_network || strlen( $packed_network ) !== strlen( $packed_ip ) ) continue;
			$max_bits = strlen( $packed_ip ) * 8;
			$bits = isset( $parts[1] ) && preg_match( '/^\d+$/', $parts[1] ) ? (int) $parts[1] : $max_bits;
			if ( $bits < 0 || $bits > $max_bits ) continue;
			$matches = true;
			for ( $index = 0; $index < strlen( $packed_ip ); ++$index ) {
				$mask = $bits >= 8 ? 255 : ( $bits > 0 ? ( 255 << ( 8 - $bits ) ) & 255 : 0 );
				if ( ( ord( $packed_ip[$index] ) & $mask ) !== ( ord( $packed_network[$index] ) & $mask ) ) { $matches = false; break; }
				$bits = max( 0, $bits - 8 );
			}
			if ( $matches ) return true;
		}
		return false;
	}

	private static function consume_registration_rate_limit( $event_id, $email, &$held_locks = null ) {
		global $wpdb;
		if ( ! is_array( $held_locks ) ) $held_locks = array();
		$identities = array(
			array( 'ip|' . self::client_ip(), 60 ),
			array( 'email|' . strtolower( (string) $email ), 12 ),
		);
		foreach ( $identities as $identity ) {
			$hash = hash( 'sha256', $identity[0] . '|' . absint( $event_id ) );
			$transient_key = 'mi_rate_' . $hash;
			$transient_key = MI_Rate_Window::key( $transient_key, HOUR_IN_SECONDS );
			$lock_name = 'mi_rate_' . substr( $hash, 0, 48 );
			$locked = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 2)', $lock_name ) );
			if ( 1 !== $locked ) return new WP_Error( 'mi_rate_busy', 'Servizio momentaneamente occupato. Riprova.', array( 'status' => 503 ) );
			// Il transient può essere scritto nella stessa transazione della prenotazione.
			// Mantieni il lock fino al commit/rollback, altrimenti una seconda richiesta
			// può leggere il valore precedente prima che la prima transazione sia visibile.
			$held_locks[] = $lock_name;
			$attempts = absint( get_transient( $transient_key ) );
			if ( $attempts >= (int) $identity[1] ) return new WP_Error( 'mi_rate_limited', 'Troppi tentativi. Riprova più tardi.', array( 'status' => 429 ) );
			set_transient( $transient_key, $attempts + 1, HOUR_IN_SECONDS );
		}
		return true;
	}

	public static function riepilogo_economico( $event, $total_cents, $status, $participant_count = 1, $participant_totals = null ) {
		$total_cents = max( 0, (int) $total_cents );
		$mode = in_array( $event['economic_mode'] ?? '', array( 'REGISTRATION_ONLY', 'PRICE_ONLY', 'FULL_PAYMENT', 'DEPOSIT_BALANCE' ), true ) ? $event['economic_mode'] : 'REGISTRATION_ONLY';
		$initial_due = 0;
		$balance = 0;
		if ( in_array( $status, array( 'CONFIRMED', 'PENDING_PAYMENT' ), true ) && 'FULL_PAYMENT' === $mode ) {
			$initial_due = $total_cents;
		} elseif ( in_array( $status, array( 'CONFIRMED', 'PENDING_PAYMENT' ), true ) && 'DEPOSIT_BALANCE' === $mode ) {
			if ( 'FIXED' === strtoupper( (string) ( $event['deposit_mode'] ?? '' ) ) ) {
				$fixed = max( 0, (int) ( $event['deposit_fixed_cents'] ?? 0 ) );
				$initial_due = is_array( $participant_totals ) ? array_sum( array_map( static function ( $total ) use ( $fixed ) { return min( max( 0, (int) $total ), $fixed ); }, $participant_totals ) ) : min( $total_cents, $fixed * max( 0, (int) $participant_count ) );
			} else {
				$percentage = min( 99, max( 1, absint( $event['deposit_percentage'] ?? 30 ) ) );
				$initial_due = (int) round( $total_cents * $percentage / 100 );
			}
			$balance = max( 0, $total_cents - $initial_due );
		}
		return array( 'mode' => $mode, 'total_cents' => $total_cents, 'initial_due_cents' => $initial_due, 'balance_cents' => $balance, 'payment_methods' => in_array( $mode, array( 'FULL_PAYMENT', 'DEPOSIT_BALANCE' ), true ) ? array_values( (array) ( $event['payment_methods'] ?? array() ) ) : array() );
	}

	private static function riepilogo_salvato( $registration ) {
		$payment_methods = json_decode( (string) ( $registration['payment_methods_json'] ?? '' ), true );
		return array( 'mode' => (string) $registration['economic_mode'], 'total_cents' => (int) $registration['total_cents'], 'initial_due_cents' => (int) $registration['initial_due_cents'], 'balance_cents' => (int) $registration['balance_cents'], 'payment_methods' => is_array( $payment_methods ) ? $payment_methods : array() );
	}

	public static function sync_workspace( $registration_id, $force = false ) {
		if ( class_exists( 'MI_Event_Deletion' ) ) { $lease = MI_Event_Deletion::enter( MI_Event_Deletion::registration_event( $registration_id ) ); if ( is_wp_error( $lease ) ) return 'PENDING'; }
		global $wpdb;
		$registration_id = absint( $registration_id );
		$registrations_table = $wpdb->prefix . 'mi_registrations';
		$items_table = $wpdb->prefix . 'mi_registration_items';
		$participants_table = $wpdb->prefix . 'mi_participants';
		$payments_table = $wpdb->prefix . 'mi_payments';
		$registration = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$registrations_table} WHERE id = %d", $registration_id ), ARRAY_A );
		if ( ! $registration ) {
			return 'UNAVAILABLE';
		}
		if ( ! $force && 'SYNCED' === $registration['workspace_status'] ) {
			return 'SYNCED';
		}
		// Una sola istantanea aggregata per evento alimenta la proiezione, anziché scritture
		// separate per ciascuna iscrizione.
		if ( class_exists( 'MI_Event_Projection' ) && class_exists( 'MI_Sheet_Open' ) ) {
			MI_Sheet_Open::enqueue( (int) $registration['event_id'] );
			return 'PENDING';
		}
		// Inviare il payload completo include tutti i movimenti registrati nella proiezione.
		$items = $wpdb->get_results( $wpdb->prepare( "SELECT ticket_type_code, ticket_type_name, quantity, unit_price_cents, options_json FROM {$items_table} WHERE registration_id = %d ORDER BY id", $registration_id ), ARRAY_A );
		if ( $wpdb->last_error ) return 'PENDING';
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, ticket_type_code, ticket_index, first_name, last_name, extra_json, room_code, options_json, status, cancelled_at, deposit_due_cents FROM {$participants_table} WHERE registration_id = %d ORDER BY id", $registration_id ), ARRAY_A );
		if ( $wpdb->last_error ) return 'PENDING';
		$all_payments = $wpdb->get_results( $wpdb->prepare( "SELECT id AS payment_id, transaction_kind, movement_kind, installment_kind, effective_at, amount_cents, payment_source, external_reference, operator_label, administrative_note, participant_allocations_json, origin_channel FROM {$payments_table} WHERE registration_id = %d ORDER BY effective_at, id", $registration_id ), ARRAY_A );
		if ( $wpdb->last_error ) return 'PENDING';
		// I pagamenti locali alimentano il riepilogo; i movimenti già registrati in Workspace non vengono duplicati.
		$payments = array_values( array_map( static function ( $payment ) { unset( $payment['origin_channel'] ); return $payment; }, array_filter( $all_payments, static function ( $payment ) { return 'WORKSPACE' !== ( $payment['origin_channel'] ?? '' ); } ) ) );
		try {
			$position = MI_Payment_Ledger::position( $registration, MI_Payment_Ledger::net_paid( $registration_id ) );
			$individual = MI_Payment_People::calculate( $registration, $rows, $items, $all_payments );
			$individual_summary = MI_Payment_People::summary( $individual );
			$individual_by_id = array_column( $individual['people'], null, 'id' );
		} catch ( Throwable $error ) {
			return 'PENDING';
		}
		$attendance = array();
		$attendance_rows = $wpdb->get_results( $wpdb->prepare( "SELECT detail_json FROM {$wpdb->prefix}mi_registration_events WHERE registration_id=%d AND event_type='MANAGEMENT_attendance' ORDER BY id", $registration_id ), ARRAY_A );
		if ( $wpdb->last_error ) return 'PENDING';
		foreach ( $attendance_rows as $entry ) { $detail = json_decode( $entry['detail_json'], true ); if ( isset( $detail['participant_id'], $detail['attendance'] ) ) $attendance[(int) $detail['participant_id']] = $detail['attendance']; }
		// Una modifica durante la lettura combinerebbe revisioni diverse nello stesso contenuto.
		$read_revision = $wpdb->get_var( $wpdb->prepare( "SELECT workspace_revision FROM {$registrations_table} WHERE id=%d", $registration_id ) );
		if ( null === $read_revision || (string) $read_revision !== (string) $registration['workspace_revision'] ) return 'PENDING';
		$event_revision = $wpdb->get_var( $wpdb->prepare( "SELECT revision FROM {$wpdb->prefix}mi_management_state WHERE event_id=%d", $registration['event_id'] ) );
		if ( $wpdb->last_error ) return 'PENDING';
		$rooms = $wpdb->get_results( $wpdb->prepare( "SELECT code,name,capacity FROM {$wpdb->prefix}mi_rooms WHERE event_id=%d ORDER BY code", $registration['event_id'] ), ARRAY_A );
		if ( $wpdb->last_error ) return 'PENDING';
		$current_event_revision = $wpdb->get_var( $wpdb->prepare( "SELECT revision FROM {$wpdb->prefix}mi_management_state WHERE event_id=%d", $registration['event_id'] ) );
		if ( $wpdb->last_error || (string) $current_event_revision !== (string) $event_revision ) return 'PENDING';
		$participants = array_map(
			static function ( $row ) use ( $individual_by_id, $individual_summary, $attendance, $registration ) {
				$fields = json_decode( (string) $row['extra_json'], true );
				$options = json_decode( (string) $row['options_json'], true );
				$economic = $individual_by_id[(int) $row['id']] ?? array();
				return array(
					'ticket_type_code' => $row['ticket_type_code'],
					'ticket_index' => (int) $row['ticket_index'],
					'first_name' => $row['first_name'],
					'last_name'  => $row['last_name'],
					'fields'     => array_merge( is_array( $fields ) ? $fields : array(), array_merge( array( 'room' => (string) $row['room_code'] ), class_exists( 'MI_Travel' ) ? MI_Travel::projection_fields( $row['id'], $registration['event_id'] ) : array() ), isset( $attendance[(int) $row['id']] ) ? array( 'attendance' => $attendance[(int) $row['id']] ) : array() ),
					'options'    => is_array( $options ) ? $options : array(),
					'status'     => $row['status'] ?: 'ACTIVE',
					'cancelled_at' => $row['cancelled_at'],
					'total_cents' => $individual_summary['known'] ? max( 0, (int) ( $economic['total'] ?? 0 ) ) : null,
					'paid_cents' => $individual_summary['known'] ? max( 0, (int) ( $economic['paid'] ?? 0 ) ) : null,
					'balance_cents' => $individual_summary['known'] ? max( 0, (int) ( $economic['balance'] ?? 0 ) ) : null,
					'deposit_due_cents' => $individual_summary['known'] ? max( 0, (int) ( $economic['deposit'] ?? 0 ) ) : null,
					'deposit_missing_cents' => $individual_summary['known'] ? max( 0, (int) ( $economic['deposit_missing'] ?? 0 ) ) : null,
				);
			},
			$rows
		);
		$ticket_slots = array();
		foreach ( $items as $item ) {
			for ( $ticket_index = 1; $ticket_index <= (int) $item['quantity']; $ticket_index++ ) {
				$ticket_slots[] = array( 'ticket_type_code' => $item['ticket_type_code'], 'ticket_index' => $ticket_index );
			}
		}
		$mapping_valid = count( $ticket_slots ) === count( $participants );
		$seen_slots = array();
		foreach ( $participants as $participant ) {
			$slot_key = $participant['ticket_type_code'] . ':' . $participant['ticket_index'];
			if ( ! $participant['ticket_type_code'] || $participant['ticket_index'] < 1 || isset( $seen_slots[ $slot_key ] ) || ! in_array( array( 'ticket_type_code' => $participant['ticket_type_code'], 'ticket_index' => $participant['ticket_index'] ), $ticket_slots, true ) ) {
				$mapping_valid = false;
				break;
			}
			$seen_slots[ $slot_key ] = true;
		}
		if ( ! $mapping_valid && count( $ticket_slots ) === count( $participants ) ) {
			foreach ( $participants as $index => &$participant ) {
				$participant['ticket_type_code'] = $ticket_slots[ $index ]['ticket_type_code'];
				$participant['ticket_index'] = $ticket_slots[ $index ]['ticket_index'];
			}
			unset( $participant );
		}
		$order_options = json_decode( (string) ( $registration['order_options_json'] ?? '' ), true );
		$order_options = is_array( $order_options ) ? $order_options : array();
		$snapshot_json = (string) ( $registration['snapshot_json'] ?? '' );
		$revision_id = (string) ( $registration['event_revision_id'] ?? '' );
		$revision_hash = (string) ( $registration['event_revision_hash'] ?? '' );
		$privacy_consent_id = (string) ( $registration['privacy_consent_id'] ?? '' );
		$privacy_policy_version = (string) ( $registration['privacy_policy_version'] ?? '' );
		$privacy_accepted_at = (string) ( $registration['privacy_accepted_at'] ?? '' );
		if ( ! $snapshot_json || ! $revision_id || ! preg_match( '/^[a-f0-9]{64}$/i', $revision_hash ) ) {
			$legacy_snapshot = array( 'schema_version' => MI_VERSION, 'legacy_record' => true, 'order_code' => $registration['order_code'], 'event_id' => (int) $registration['event_id'], 'status' => $registration['status'], 'buyer' => array( 'first_name' => $registration['buyer_first_name'], 'last_name' => $registration['buyer_last_name'], 'email' => $registration['buyer_email'], 'phone' => $registration['buyer_phone'] ), 'tickets' => $items, 'participants' => $participants, 'order_options' => $order_options, 'economic_summary' => self::riepilogo_salvato( $registration ), 'created_at' => $registration['created_at'] );
			$snapshot_json = MI_Workspace_Client::stable_json( $legacy_snapshot );
			$revision_id = '0';
			$revision_hash = hash( 'sha256', $snapshot_json );
			$privacy_consent_id = $privacy_consent_id ?: 'legacy-unavailable';
			$privacy_policy_version = $privacy_policy_version ?: 'legacy-unavailable';
			$privacy_accepted_at = $privacy_accepted_at ?: (string) $registration['created_at'];
		}
		$result = MI_Workspace_Client::request(
			'APPEND_REGISTRATION',
			array(
				'workspace_revision' => (string) $registration['workspace_revision'],
				'workspace_event_revision' => (string) ( $event_revision ?? '0' ),
				'canonical_source' => 'MYSQL',
				'rooms' => $rooms,
				'order_code'     => $registration['order_code'],
				'event_id'       => (string) $registration['event_id'],
				'idempotency_key'=> $registration['idempotency_key'],
				// Workspace mantiene la richiesta in lista fino all'accettazione della proposta.
				'status'         => 'WAITLIST_OFFERED' === $registration['status'] ? 'WAITLISTED' : $registration['status'],
				'buyer'          => array(
					'first_name' => $registration['buyer_first_name'],
					'last_name'  => $registration['buyer_last_name'],
					'email'      => $registration['buyer_email'],
					'phone'      => $registration['buyer_phone'],
				),
				'special_requests'=> (string) ( $registration['special_requests'] ?? '' ),
				'participants'   => $participants,
				'tickets'        => $items,
				'order_options'  => $order_options,
				'total_cents'    => $individual_summary['known'] ? $individual_summary['total'] : (int) $registration['total_cents'],
				'economic_mode'  => (string) $registration['economic_mode'],
				'initial_due_cents' => $individual_summary['known'] ? $individual_summary['deposit_due'] : (int) $registration['initial_due_cents'],
				// La replica espone le somme delle posizioni attive senza compensare persone diverse.
				'balance_cents'  => $individual_summary['known'] ? $individual_summary['balance'] : $position['balance'],
				'paid_cents'     => $individual_summary['known'] ? $individual_summary['paid'] : $position['paid'],
				'payment_methods'=> (array) json_decode( (string) $registration['payment_methods_json'], true ),
				'event_revision_id' => $revision_id,
				'event_revision_hash' => $revision_hash,
				'snapshot_json' => $snapshot_json,
				'privacy_consent_id' => $privacy_consent_id,
				'privacy_policy_version' => $privacy_policy_version,
				'privacy_accepted_at' => $privacy_accepted_at,
				'marketing_consent_id' => (string) $registration['marketing_consent_id'],
				'marketing_accepted_at' => (string) $registration['marketing_accepted_at'],
				'payments'       => array_map( static function ( $payment ) {
					$allocations = json_decode( (string) ( $payment['participant_allocations_json'] ?? '' ), true );
					$payment = array_map( 'sanitize_text_field', $payment );
					$payment['participant_allocations_json'] = is_array( $allocations ) && $allocations ? wp_json_encode( $allocations ) : '';
					return $payment;
				}, $payments ),
			)
		);
		if ( is_wp_error( $result ) || empty( $result['complete'] ) || (string) ( $result['workspace_revision'] ?? '' ) !== (string) $registration['workspace_revision'] ) {
			$error_code = is_wp_error( $result ) ? $result->get_error_code() : 'incomplete_replica';
			if ( is_wp_error( $result ) ) {
				$error_data = $result->get_error_data();
				if ( is_array( $error_data ) && ! empty( $error_data['remote_code'] ) ) $error_code .= '_' . sanitize_key( $error_data['remote_code'] );
				if ( ! empty( $error_data['diagnostic'] ) ) $error_code = substr( sanitize_text_field( $error_data['diagnostic'] ), 0, 80 );
			}
			$delay = min( 3600, 30 * ( 2 ** min( (int) $registration['workspace_attempts'], 7 ) ) );
			$next_attempt = gmdate( 'Y-m-d H:i:s', time() + $delay );
			$wpdb->query( $wpdb->prepare( "UPDATE {$registrations_table} SET workspace_status = 'PENDING', workspace_attempts = workspace_attempts + 1, workspace_next_attempt_at = %s, workspace_last_error = %s WHERE id = %d AND workspace_revision = %d", $next_attempt, sanitize_text_field( $error_code ), $registration_id, $registration['workspace_revision'] ) );
			return 'PENDING';
		}
		if ( class_exists( 'MI_Event_Deletion' ) && is_wp_error( MI_Event_Deletion::enter( (int) $registration['event_id'] ) ) ) return 'PENDING';
		$marked = $wpdb->query( $wpdb->prepare( "UPDATE {$registrations_table} SET workspace_status = 'SYNCED', workspace_attempts = workspace_attempts + 1, workspace_next_attempt_at = NULL, workspace_last_error = IF(workspace_last_error IN ('payment_expiry_review_required','payment_deadline_review_required'),workspace_last_error,NULL), workspace_synced_at = %s WHERE id = %d AND workspace_revision = %d", current_time( 'mysql', true ), $registration_id, $registration['workspace_revision'] ) );
		if ( 1 !== $marked ) return 'PENDING';
		if ( class_exists( 'MI_Sheet_Open' ) ) MI_Sheet_Open::enqueue( (int) $registration['event_id'] );
		return 'SYNCED';
	}

	public static function sync_pending_workspace() {
		global $wpdb;
		$table = $wpdb->prefix . 'mi_registrations';
		$now = current_time( 'mysql', true );
		if ( class_exists( 'MI_Event_Projection' ) && class_exists( 'MI_Sheet_Open' ) ) {
		// L'aggiornamento dell'evento comprende tutte le iscrizioni e le relative operazioni pendenti.
			$cursor = absint( get_option( 'mi_workspace_pending_event_cursor', 0 ) );
			$events = (array) $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT event_id FROM {$table} WHERE workspace_status = 'PENDING' AND (workspace_next_attempt_at IS NULL OR workspace_next_attempt_at <= %s) AND event_id > %d ORDER BY event_id LIMIT 10", $now, $cursor ) );
			if ( count( $events ) < 10 ) {
				$remaining = 10 - count( $events );
				$events = array_merge( $events, (array) $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT event_id FROM {$table} WHERE workspace_status = 'PENDING' AND (workspace_next_attempt_at IS NULL OR workspace_next_attempt_at <= %s) AND event_id <= %d ORDER BY event_id LIMIT %d", $now, $cursor, $remaining ) ) );
			}
			foreach ( $events as $event_id ) MI_Sheet_Open::enqueue( (int) $event_id );
			// Ruota tra gli eventi pendenti: un gruppo bloccato non occupa sempre i primi posti.
			if ( $events ) update_option( 'mi_workspace_pending_event_cursor', (int) end( $events ), false );
			return;
		}
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$table} WHERE workspace_status = 'PENDING' AND (workspace_next_attempt_at IS NULL OR workspace_next_attempt_at <= %s) ORDER BY workspace_attempts,id LIMIT 10", $now ) );
		$started = microtime( true );
		foreach ( $ids as $registration_id ) {
			if ( microtime( true ) - $started > 20 ) break;
			try { self::sync_workspace_safely( (int) $registration_id ); }
			finally { if ( class_exists( 'MI_Event_Deletion' ) ) MI_Event_Deletion::release( MI_Event_Deletion::registration_event( $registration_id ) ); }
		}
	}

	public static function expire_due_registrations() {
		global $wpdb;
		$registrations = $wpdb->prefix . 'mi_registrations';
		$now = current_time( 'mysql', true );
		$cursor = absint( get_option( 'mi_payment_expiry_cursor', 0 ) );
		// La riconciliazione migliora la coerenza con Workspace, ma un endpoint GAS
		// temporaneamente non aggiornato non deve sospendere le scadenze WordPress.
		// I pagamenti autorevoli sono locali: Google non interviene nelle scadenze.
		$ids = $wpdb->get_col( $wpdb->prepare(
			"SELECT id FROM {$registrations}
			 WHERE status = 'PENDING_PAYMENT' AND capacity_released_at IS NULL AND expires_at IS NOT NULL AND expires_at <= %s AND id > %d
			 ORDER BY id LIMIT 50",
			$now,
			$cursor
		) );
		if ( $wpdb->last_error ) return;
		if ( count( $ids ) < 50 ) {
			$wrapped = $wpdb->get_col( $wpdb->prepare(
				"SELECT id FROM {$registrations}
				 WHERE status = 'PENDING_PAYMENT' AND capacity_released_at IS NULL AND expires_at IS NOT NULL AND expires_at <= %s AND id <= %d
				 ORDER BY id LIMIT %d",
				$now,
				$cursor,
				50 - count( $ids )
			) );
			if ( $wpdb->last_error ) return;
			$ids = array_merge( (array) $ids, (array) $wrapped );
		}
		foreach ( $ids as $registration_id ) {
			try { self::transition_registration_status( (int) $registration_id, 'EXPIRED', 'SYSTEM_CRON' ); }
			finally { if ( class_exists( 'MI_Event_Deletion' ) ) MI_Event_Deletion::release( MI_Event_Deletion::registration_event( $registration_id ) ); }
		}
		update_option( 'mi_payment_expiry_cursor', count( $ids ) === 50 ? (int) end( $ids ) : 0, false );
		self::process_waitlist_deadlines();
	}

	/** Invia il promemoria a T-8h e chiude le posizioni rimaste all’inizio evento. */
	private static function process_waitlist_deadlines() {
		global $wpdb;
		$events = $wpdb->get_col( "SELECT DISTINCT event_id FROM {$wpdb->prefix}mi_registrations WHERE status IN ('WAITLISTED','WAITLIST_OFFERED') AND capacity_released_at IS NULL ORDER BY event_id" );
		if ( $wpdb->last_error ) return;
		foreach ( (array) $events as $event_id ) {
			$event_id = absint( $event_id );
			$start = self::event_start_timestamp( $event_id );
			if ( ! $start ) continue;
			if ( $start <= time() ) self::process_waitlist_deadline_batch( $event_id, true, 200 );
			elseif ( $start - time() <= 8 * HOUR_IN_SECONDS ) self::process_waitlist_deadline_batch( $event_id, false, 200 );
		}
	}

	/** Elabora una porzione sotto lock; il timestamp di promemoria rende l’invio idempotente. */
	private static function process_waitlist_deadline_batch( $event_id, $close, $limit = 200 ) {
		global $wpdb;
		$event_id = absint( $event_id );
		if ( ! $event_id || get_post_meta( $event_id, '_mi_event_cancellation_job', true ) || get_post_meta( $event_id, '_mi_event_cancelled_at', true ) ) return;
		$lease = class_exists( 'MI_Event_Deletion' ) ? MI_Event_Deletion::enter( $event_id ) : true;
		if ( is_wp_error( $lease ) ) return;
		$registrations = $wpdb->prefix . 'mi_registrations';
		$participants = $wpdb->prefix . 'mi_participants';
		$outbox = $wpdb->prefix . 'mi_email_outbox';
		$now = current_time( 'mysql', true );
		$start_utc = '';
		$changed_ids = array();
		$queued = false;
		try {
			if ( false === $wpdb->query( 'START TRANSACTION' ) ) throw new RuntimeException( 'Transazione lista d’attesa non disponibile.' );
			if ( class_exists( 'MI_Management_Service' ) ) MI_Management_Service::lock_room_event( $event_id );
			$start = self::event_start_timestamp( $event_id );
			if ( ! $start || ( $close && $start > time() ) || ( ! $close && ( $start <= time() || $start - time() > 8 * HOUR_IN_SECONDS ) ) ) {
				$wpdb->query( 'ROLLBACK' );
				return;
			}
			$start_utc = gmdate( 'Y-m-d H:i:s', $start );
			if ( $close ) {
				$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$registrations} WHERE event_id=%d AND status IN ('WAITLISTED','WAITLIST_OFFERED') AND capacity_released_at IS NULL ORDER BY id LIMIT %d FOR UPDATE", $event_id, $limit ), ARRAY_A );
			} else {
				$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$registrations} WHERE event_id=%d AND status='WAITLISTED' AND capacity_released_at IS NULL AND buyer_email<>'' AND (waitlist_reminder_for_start_at IS NULL OR waitlist_reminder_for_start_at<>%s) ORDER BY id LIMIT %d FOR UPDATE", $event_id, $start_utc, $limit ), ARRAY_A );
			}
			if ( $wpdb->last_error ) throw new RuntimeException( 'Posizioni in lista d’attesa non disponibili.' );
			if ( ! $rows ) { $wpdb->query( 'COMMIT' ); return; }
			$event = self::public_event( $event_id, 'publish' !== get_post_status( $event_id ) );
			if ( is_wp_error( $event ) ) throw new RuntimeException( 'Evento non disponibile.' );
			if ( $close ) {
				$counters = $wpdb->prefix . 'mi_event_counters';
				$ticket_counters = $wpdb->prefix . 'mi_ticket_counters';
				$counter = $wpdb->get_row( $wpdb->prepare( "SELECT confirmed_count,waitlisted_count FROM {$counters} WHERE event_id=%d FOR UPDATE", $event_id ), ARRAY_A );
				if ( $wpdb->last_error || ! $counter ) throw new RuntimeException( 'Contatore evento non disponibile.' );
				$wpdb->get_results( $wpdb->prepare( "SELECT ticket_type_code FROM {$ticket_counters} WHERE event_id=%d ORDER BY ticket_type_code FOR UPDATE", $event_id ), ARRAY_A );
				if ( $wpdb->last_error ) throw new RuntimeException( 'Contatori tipologia non disponibili.' );
				$confirmed_release = 0;
				$waitlisted_release = 0;
				$type_release = array();
				foreach ( $rows as $row ) {
					$people = $wpdb->get_results( $wpdb->prepare( "SELECT id,ticket_type_code FROM {$participants} WHERE registration_id=%d AND status='ACTIVE' ORDER BY id FOR UPDATE", $row['id'] ), ARRAY_A );
					if ( $wpdb->last_error ) throw new RuntimeException( 'Partecipanti in lista non disponibili.' );
					$partial_type = 'WAITLIST_OFFERED' === $row['status'] ? (string) ( $row['waitlist_partial_type'] ?? '' ) : '';
					$partial_reserved = 0;
					if ( $partial_type ) {
						foreach ( $people as $person ) if ( $person['ticket_type_code'] === $partial_type && ( empty( $row['waitlist_partial_participant_id'] ) || (int) $row['waitlist_partial_participant_id'] === (int) $person['id'] ) ) { $partial_reserved = (int) $person['id']; break; }
					}
					foreach ( $people as $person ) {
						$type = (string) $person['ticket_type_code'];
						if ( ! isset( $type_release[$type] ) ) $type_release[$type] = array( 'confirmed' => 0, 'waitlisted' => 0 );
						if ( 'WAITLISTED' === $row['status'] ) {
							++$waitlisted_release;
							++$type_release[$type]['waitlisted'];
						} elseif ( $partial_reserved && (int) $person['id'] === $partial_reserved ) {
							++$confirmed_release;
							++$type_release[$type]['confirmed'];
						} elseif ( $partial_type ) {
							++$waitlisted_release;
							++$type_release[$type]['waitlisted'];
						} else {
							++$confirmed_release;
							++$type_release[$type]['confirmed'];
						}
					}
					self::close_registration_participants_locked( (int) $row['id'], 'WAITLIST_CLOSED', 'SYSTEM_CRON', $now );
					$updated = $wpdb->update( $registrations, array( 'status' => 'WAITLIST_CLOSED', 'total_qty' => 0, 'capacity_released_at' => $now, 'waitlist_partial_type' => null, 'waitlist_partial_participant_id' => null, 'waitlist_offer_token_hash' => null, 'waitlist_offer_expires_at' => null, 'expires_at' => null, 'workspace_status' => 'PENDING', 'workspace_last_error' => 'waitlist_closed_at_start' ), array( 'id' => (int) $row['id'], 'status' => $row['status'] ), array( '%s', '%d', '%s', '%s', '%d', '%s', '%s', '%s', '%s', '%s' ), array( '%d', '%s' ) );
					if ( 1 !== $updated || ! self::append_registration_event( (int) $row['id'], 'WAITLIST_POSITION_CLOSED', $row['status'], 'WAITLIST_CLOSED', 'SYSTEM_CRON', array( 'event_started_at' => $start_utc ) ) ) throw new RuntimeException( 'Chiusura della posizione non registrata.' );
					self::mark_workspace_changed_locked( (int) $row['id'] );
					$subject = 'Lista d’attesa chiusa – ' . $event['title'];
					$message = 'L’evento è iniziato e non si è liberata una disponibilità sufficiente per la tua prenotazione. La posizione in lista d’attesa è stata chiusa. Ci dispiace di non averti potuto accogliere questa volta.';
					$html = '<p>' . esc_html( $message ) . '</p>';
					$snapshot = MI_Modello_Email::crea_istantanea_istituzionale( $event_id, $subject, '', $html, $message, array(), true );
					$payload = wp_json_encode( array( 'event_id' => $event_id, 'order_code' => $row['order_code'], 'email_preview' => $snapshot ) );
					if ( false === $payload || false === $wpdb->insert( $outbox, array( 'registration_id' => $row['id'], 'recipient' => $row['buyer_email'], 'template_type' => 'WAITLIST_FINAL', 'payload_json' => $payload, 'status' => MI_Spedizione_Email::stato_nuova_email( $snapshot ), 'created_at' => $now ) ) ) throw new RuntimeException( 'Avviso di chiusura lista non accodato.' );
					$changed_ids[] = (int) $row['id'];
					$queued = true;
				}
				if ( $confirmed_release || $waitlisted_release ) {
					if ( false === $wpdb->query( $wpdb->prepare( "UPDATE {$counters} SET confirmed_count=IF(confirmed_count>=%d,confirmed_count-%d,0),waitlisted_count=IF(waitlisted_count>=%d,waitlisted_count-%d,0),updated_at=%s WHERE event_id=%d", $confirmed_release, $confirmed_release, $waitlisted_release, $waitlisted_release, $now, $event_id ) ) ) throw new RuntimeException( 'Contatori evento non aggiornati.' );
					foreach ( $type_release as $type => $counts ) if ( false === $wpdb->query( $wpdb->prepare( "UPDATE {$ticket_counters} SET confirmed_count=IF(confirmed_count>=%d,confirmed_count-%d,0),waitlisted_count=IF(waitlisted_count>=%d,waitlisted_count-%d,0),updated_at=%s WHERE event_id=%d AND ticket_type_code=%s", $counts['confirmed'], $counts['confirmed'], $counts['waitlisted'], $counts['waitlisted'], $now, $event_id, $type ) ) ) throw new RuntimeException( 'Contatori tipologia non aggiornati.' );
				}
				if ( class_exists( 'MI_Travel' ) ) MI_Travel::maintain_locked( $event_id );
			} else {
				foreach ( $rows as $row ) {
					$subject = 'Aggiornamento lista d’attesa – ' . $event['title'];
					$message = 'Ci dispiace, ma al momento non si sono liberati abbastanza posti per la tua prenotazione. Mancano circa otto ore all’inizio dell’evento: salvo cambiamenti dell’ultimo momento, è improbabile che si liberi in tempo una disponibilità sufficiente. La tua posizione resta attiva fino all’inizio; se si liberano posti compatibili, potremmo ancora contattarti.';
					$html = '<p>' . esc_html( $message ) . '</p>';
					$snapshot = MI_Modello_Email::crea_istantanea_istituzionale( $event_id, $subject, '', $html, $message, array(), true );
					$payload = wp_json_encode( array( 'event_id' => $event_id, 'order_code' => $row['order_code'], 'email_preview' => $snapshot ) );
					if ( false === $payload || false === $wpdb->insert( $outbox, array( 'registration_id' => $row['id'], 'recipient' => $row['buyer_email'], 'template_type' => 'WAITLIST_EIGHT_HOUR', 'payload_json' => $payload, 'status' => MI_Spedizione_Email::stato_nuova_email( $snapshot ), 'created_at' => $now ) ) ) throw new RuntimeException( 'Promemoria lista d’attesa non accodato.' );
					if ( false === $wpdb->update( $registrations, array( 'waitlist_reminder_for_start_at' => $start_utc ), array( 'id' => (int) $row['id'], 'status' => 'WAITLISTED' ), array( '%s' ), array( '%d', '%s' ) ) ) throw new RuntimeException( 'Promemoria lista d’attesa non registrato.' );
					$queued = true;
				}
			}
			if ( false === $wpdb->query( 'COMMIT' ) ) throw new RuntimeException( 'Aggiornamento lista d’attesa non confermato.' );
		} catch ( Throwable $error ) {
			$wpdb->query( 'ROLLBACK' );
			error_log( 'MI_WAITLIST_DEADLINE_FAILED event=' . $event_id . ' close=' . ( $close ? '1' : '0' ) );
		} finally {
			if ( class_exists( 'MI_Event_Deletion' ) ) MI_Event_Deletion::release( $event_id );
		}
		foreach ( $changed_ids as $id ) self::accoda_sincronizzazione_workspace( $id, 'PENDING' );
		if ( $queued ) self::schedule_email_safely();
	}

	/** Restituisce i movimenti del registro MySQL senza importazioni da Google. */
	public static function reconcile_workspace_payments( $requested_order_codes = array() ) { return 0; }

	public static function public_status_token( $registration_id, $order_code, $email ) {
		$message = absint( $registration_id ) . '|' . sanitize_text_field( (string) $order_code ) . '|' . strtolower( sanitize_email( (string) $email ) );
		return hash_hmac( 'sha256', $message, wp_salt( 'auth' ) );
	}

	public static function public_status_by_name( $event_id, $first_name, $last_name ) {
		global $wpdb;
		$event_id = absint( $event_id );
		$first_name = trim( sanitize_text_field( (string) $first_name ) );
		$last_name = trim( sanitize_text_field( (string) $last_name ) );
		if ( ! $event_id || 'publish' !== get_post_status( $event_id ) || ! $last_name ) return new WP_Error( 'mi_status_not_found', 'Indica il cognome nella pagina dell’evento.' );
		$sql = "SELECT p.id,r.id registration_id,r.order_code,r.buyer_email FROM {$wpdb->prefix}mi_participants p JOIN {$wpdb->prefix}mi_registrations r ON r.id=p.registration_id WHERE r.event_id=%d AND p.last_name=%s AND p.status='ACTIVE' AND r.status NOT IN ('CANCELLED','EXPIRED')";
		$args = array( $event_id, $last_name );
		if ( $first_name ) { $sql .= ' AND p.first_name=%s'; $args[] = $first_name; }
		$matches = $wpdb->get_results( $wpdb->prepare( $sql . ' LIMIT 2', $args ), ARRAY_A );
		if ( $wpdb->last_error ) return new WP_Error( 'mi_status_unavailable', 'Consultazione momentaneamente non disponibile. Riprova più tardi.' );
		if ( ! $matches ) return new WP_Error( 'mi_status_not_found', 'Nessuna iscrizione trovata per questo evento. Controlla cognome e nome.' );
		if ( count( $matches ) > 1 ) return new WP_Error( 'mi_status_ambiguous', $first_name ? 'Sono presenti più persone con questo nome e cognome. Contatta la segreteria.' : 'Sono presenti più persone con questo cognome. Inserisci anche il nome.' );
		$row = $matches[0];
		return self::public_status( $row['order_code'], '', self::public_status_token( $row['registration_id'], $row['order_code'], $row['buyer_email'] ), $event_id );
	}

	public static function public_status( $order_code, $email = '', $token = '', $event_id = 0 ) {
		global $wpdb;
		$order_code = strtoupper( substr( sanitize_text_field( (string) $order_code ), 0, 32 ) );
		$email = strtolower( sanitize_email( (string) $email ) );
		$token = strtolower( sanitize_text_field( (string) $token ) );
		if ( ! $order_code || ( ! $email && ! preg_match( '/^[a-f0-9]{64}$/', $token ) ) ) return new WP_Error( 'mi_status_not_found', 'Non è stato possibile verificare la prenotazione.' );
		$registration = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}mi_registrations WHERE order_code=%s LIMIT 1", $order_code ), ARRAY_A );
		if ( ! $registration ) return new WP_Error( 'mi_status_not_found', 'Non è stato possibile verificare la prenotazione.' );
		if ( $event_id && absint( $registration['event_id'] ) !== absint( $event_id ) ) return new WP_Error( 'mi_status_not_found', 'Non è stato possibile verificare la prenotazione per questo evento.' );
		$valid = $email
			? hash_equals( strtolower( (string) $registration['buyer_email'] ), $email )
			: hash_equals( self::public_status_token( $registration['id'], $registration['order_code'], $registration['buyer_email'] ), $token );
		if ( ! $valid ) return new WP_Error( 'mi_status_not_found', 'Non è stato possibile verificare la prenotazione.' );
		try { $coverage = self::payment_coverage( $registration ); }
		catch ( Throwable $error ) { return new WP_Error( 'mi_status_unavailable', 'Saldo momentaneamente non disponibile. Riprova più tardi.' ); }
		$individual = MI_Payment_People::summary( $coverage['position'] );
		$paid = $individual['totals_known'] ? $individual['paid'] : (int) $coverage['paid'];
		$total = $individual['quotes_known'] ? $individual['quoted_total'] : max( 0, (int) $registration['total_cents'] );
		$balance = $individual['totals_known'] ? $individual['balance'] : max( 0, $total - $paid );
		$deposit_due = $individual['deposit_due'];
		$deposit_missing = $individual['deposit_missing'];
		$managed = in_array( $registration['economic_mode'], array( 'FULL_PAYMENT', 'DEPOSIT_BALANCE' ), true );
		$collectible = $managed && in_array( $registration['status'], array( 'CONFIRMED', 'PENDING_PAYMENT' ), true );
		$status_labels = array( 'CONFIRMED' => 'Confermata', 'PENDING_PAYMENT' => 'Da pagare', 'TRAVEL_PENDING' => 'In attesa di passaggio', 'WAITLISTED' => 'Lista d’attesa', 'WAITLIST_OFFERED' => 'Posto proposto', 'WAITLIST_CLOSED' => 'Lista d’attesa chiusa', 'CANCELLED' => 'Annullata', 'EXPIRED' => 'Scaduta per mancato pagamento' );
		if ( 'TRAVEL_PENDING' === $registration['status'] ) $payment_label = 'Nessun pagamento richiesto durante l’attesa del passaggio';
		elseif ( 'WAITLISTED' === $registration['status'] ) $payment_label = 'Nessun pagamento richiesto durante la lista d’attesa';
		elseif ( 'WAITLIST_OFFERED' === $registration['status'] ) $payment_label = 'Nessun pagamento richiesto prima dell’accettazione';
		elseif ( in_array( $registration['status'], array( 'CANCELLED', 'EXPIRED', 'WAITLIST_CLOSED' ), true ) ) $payment_label = 'Prenotazione chiusa: contatta l’organizzazione per eventuali rimborsi';
		elseif ( ! $managed ) $payment_label = 'Pagamento non gestito da questo portale';
		elseif ( 0 === $total ) $payment_label = 'Nessun pagamento previsto';
		elseif ( 0 === $balance ) $payment_label = 'Saldo completato';
		elseif ( 'DEPOSIT_BALANCE' === $registration['economic_mode'] && ! $individual['deposits_known'] ) $payment_label = 'Caparra da verificare con la segreteria';
		elseif ( 'DEPOSIT_BALANCE' === $registration['economic_mode'] && $deposit_due > 0 && 0 === $deposit_missing ) $payment_label = 'Caparra ricevuta, saldo ancora dovuto';
		elseif ( $paid > 0 ) $payment_label = 'Versamento parziale ricevuto';
		else $payment_label = 'DEPOSIT_BALANCE' === $registration['economic_mode'] && $deposit_due > 0 ? 'Caparra ancora da versare' : 'Pagamento ancora da completare';
		return array(
			'order_code'       => (string) $registration['order_code'],
			'event_title'      => get_the_title( (int) $registration['event_id'] ),
			'status'           => $status_labels[ $registration['status'] ] ?? sanitize_text_field( (string) $registration['status'] ),
			'payment_status'   => $payment_label,
			'paid_cents'       => max( 0, $paid ),
			'balance_cents'    => $balance,
			'total_cents'      => $total,
			'collectible'      => $collectible,
			'is_free'          => 0 === $total,
			'payment_methods'  => $collectible ? array_values( array_intersect( array( 'BANK_TRANSFER', 'CARD', 'CASH' ), (array) json_decode( (string) $registration['payment_methods_json'], true ) ) ) : array(),
			'payment_deadline' => $collectible ? (string) $registration['payment_deadline_at'] : '',
		);
	}

	private static function reconcile_payment_status( $registration_id, $actor_label ) {
		global $wpdb;
		$registrations = $wpdb->prefix . 'mi_registrations';
		try {
			if ( false === $wpdb->query( 'START TRANSACTION' ) ) throw new RuntimeException( 'Transazione non disponibile.' );
			$registration = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$registrations} WHERE id = %d FOR UPDATE", $registration_id ), ARRAY_A );
			if ( ! $registration || ! in_array( $registration['status'], array( 'PENDING_PAYMENT', 'CONFIRMED' ), true ) ) { if ( false === $wpdb->query( 'COMMIT' ) ) throw new RuntimeException( 'Conferma non ricevuta.' ); return; }
			$coverage = self::payment_coverage( $registration );
			$paid = (int) $coverage['paid'];
			$new_status = $coverage['covered'] ? 'CONFIRMED' : 'PENDING_PAYMENT';
			if ( $new_status === $registration['status'] ) { if ( false === $wpdb->query( 'COMMIT' ) ) throw new RuntimeException( 'Conferma non ricevuta.' ); return; }
			$expires_at = 'CONFIRMED' === $new_status ? null : self::reopened_payment_deadline( $registration );
			$deadline_at = 'CONFIRMED' === $new_status ? $registration['payment_deadline_at'] : $expires_at;
			if ( false === $wpdb->update( $registrations, array( 'status' => $new_status, 'expires_at' => $expires_at, 'payment_deadline_at' => $deadline_at, 'workspace_status' => 'PENDING', 'workspace_last_error' => 'payment_status_changed' ), array( 'id' => $registration_id ), array( '%s', '%s', '%s', '%s', '%s' ), array( '%d' ) ) || ! self::append_registration_event( $registration_id, 'PAYMENT_STATUS_CHANGED', $registration['status'], $new_status, $actor_label, array( 'net_paid_cents' => $paid, 'initial_due_cents' => (int) $registration['initial_due_cents'], 'payment_deadline_at' => $expires_at ) ) ) throw new RuntimeException( 'Stato pagamento non aggiornato.' );
			self::mark_workspace_changed_locked( $registration_id );
			if ( false === $wpdb->query( 'COMMIT' ) ) throw new RuntimeException( 'Conferma non ricevuta.' );
		} catch ( Throwable $error ) {
			$wpdb->query( 'ROLLBACK' );
		}
	}

	public static function cancel_registration( $registration_id, $actor_label = 'ADMIN', $promote_waitlist = true, $notify = true ) {
		return self::transition_registration_status( absint( $registration_id ), 'CANCELLED', $actor_label, (bool) $promote_waitlist, (bool) $notify );
	}

	/** Registra entrambi gli avvisi insieme all'annullamento; l'email viene inviata dopo il rilascio del lock. */
	private static function queue_cancellation_email_locked( array $row ) {
		global $wpdb;
		$registration_id = (int) $row['id'];
		$snapshot = MI_Modello_Email::crea_istantanea_annullamento_iscrizione_iscritto( (int) $row['event_id'], trim( $row['buyer_first_name'] . ' ' . $row['buyer_last_name'] ), $row['order_code'] );
		$travel_note = class_exists( 'MI_Travel' ) && ! empty( MI_Travel::config( (int) $row['event_id'] )['enabled'] ) ? 'Eventuali richieste, proposte e assegnazioni di passaggi collegate alla prenotazione sono state aggiornate insieme all’annullamento. I posti liberati possono essere riassegnati.' : '';
		$status = MI_Spedizione_Email::stato_nuova_email( $snapshot );
		$payload = wp_json_encode( array( 'event_title' => get_the_title( (int) $row['event_id'] ), 'order_code' => $row['order_code'], 'status' => 'CANCELLED', 'email_preview' => $snapshot ) );
		if ( is_email( $row['buyer_email'] ) ) {
			if ( false === $payload || false === $wpdb->insert( $wpdb->prefix . 'mi_email_outbox', array( 'registration_id' => $registration_id, 'recipient' => $row['buyer_email'], 'template_type' => 'REGISTRATION_CANCELLATION', 'payload_json' => $payload, 'status' => $status, 'created_at' => current_time( 'mysql', true ) ), array( '%d', '%s', '%s', '%s', '%s', '%s' ) ) ) throw new RuntimeException( 'Notifica di annullamento non salvata.' );
		}
		$recipient = MI_Spedizione_Email::destinatario_evento( (int) $row['event_id'] );
		$internal = MI_Modello_Email::crea_istantanea_istituzionale( (int) $row['event_id'], 'Iscrizione annullata — ' . get_the_title( (int) $row['event_id'] ), 'Una prenotazione è stata annullata.', '<p>È stata annullata la prenotazione a nome di <strong>' . esc_html( trim( $row['buyer_first_name'] . ' ' . $row['buyer_last_name'] ) ) . '</strong>.</p>', 'È stata annullata la prenotazione a nome di ' . trim( $row['buyer_first_name'] . ' ' . $row['buyer_last_name'] ) . '.' );
		if ( $travel_note ) { $internal['html'] .= '<p>' . esc_html( $travel_note ) . '</p>'; $internal['testo'] .= "\n\n" . $travel_note; }
		$internal_status = MI_Spedizione_Email::stato_nuova_email( $internal );
		$internal_payload = wp_json_encode( array( 'event_title' => get_the_title( (int) $row['event_id'] ), 'order_code' => $row['order_code'], 'status' => 'CANCELLED', 'email_preview' => $internal ) );
		if ( false === $internal_payload || false === $wpdb->insert( $wpdb->prefix . 'mi_email_outbox', array( 'registration_id' => $registration_id, 'recipient' => $recipient, 'template_type' => 'REGISTRATION_CANCELLATION_ORGANIZER', 'payload_json' => $internal_payload, 'status' => $internal_status, 'created_at' => current_time( 'mysql', true ) ), array( '%d', '%s', '%s', '%s', '%s', '%s' ) ) ) throw new RuntimeException( 'Notifica agli organizzatori non salvata.' );
	}

	public static function participant_from_token( $participant_id, $token ) {
		global $wpdb;
		$participant_id = absint( $participant_id );
		$token = (string) $token;
		if ( ! $participant_id || ! preg_match( '/^[a-f0-9]{64}$/', $token ) ) return new WP_Error( 'mi_cancel_token_invalid', 'Collegamento non valido.' );
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT p.id,p.registration_id,p.first_name,p.last_name,p.status,p.cancellation_token_hash,r.event_id,r.order_code,r.status registration_status FROM {$wpdb->prefix}mi_participants p JOIN {$wpdb->prefix}mi_registrations r ON r.id=p.registration_id WHERE p.id=%d", $participant_id ), ARRAY_A );
		$token_hash = hash( 'sha256', $token );
		$valid = $row && ! empty( $row['cancellation_token_hash'] ) && hash_equals( (string) $row['cancellation_token_hash'], $token_hash );
		if ( $row && ! $valid ) {
			$token_table = $wpdb->prefix . 'mi_cancellation_tokens';
			$valid = (bool) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$token_table} WHERE participant_id=%d AND token_hash=%s LIMIT 1", $participant_id, $token_hash ) );
		}
		if ( ! $valid ) return new WP_Error( 'mi_cancel_token_invalid', 'Collegamento non valido o non più utilizzabile.' );
		if ( in_array( $row['registration_status'], array( 'CANCELLED', 'EXPIRED' ), true ) ) return new WP_Error( 'mi_booking_closed', 'Questa prenotazione è già chiusa. Nessuna altra operazione è necessaria.' );
		unset( $row['cancellation_token_hash'] );
		return $row;
	}

	/** Crea credenziali aggiuntive senza invalidare i collegamenti già inviati. */
	public static function create_participant_cancellation_links( $registration_id ) {
		global $wpdb;
		$participants = $wpdb->prefix . 'mi_participants';
		$token_table = $wpdb->prefix . 'mi_cancellation_tokens';
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id,first_name,last_name FROM {$participants} WHERE registration_id=%d AND status='ACTIVE' ORDER BY id", absint( $registration_id ) ), ARRAY_A );
		if ( $wpdb->last_error ) throw new RuntimeException( 'Collegamenti per i partecipanti non disponibili.' );
		$links = array();
		foreach ( $rows as $row ) {
			$token = bin2hex( random_bytes( 32 ) );
			if ( false === $wpdb->insert( $token_table, array( 'participant_id' => (int) $row['id'], 'token_hash' => hash( 'sha256', $token ), 'created_at' => current_time( 'mysql', true ) ), array( '%d', '%s', '%s' ) ) ) throw new RuntimeException( 'Collegamento individuale non salvato.' );
			$links[] = array( 'name' => trim( $row['first_name'] . ' ' . $row['last_name'] ), 'url' => MI_Portal::participant_cancel_url( (int) $row['id'], $token ) );
		}
		return $links;
	}

	public static function cancel_participant_with_token( $participant_id, $token ) {
		$participant = self::participant_from_token( $participant_id, $token );
		if ( is_wp_error( $participant ) ) return $participant;
		return self::cancel_participant( $participant_id, 'PARTICIPANT_LINK' );
	}

	public static function cancel_participant( $participant_id, $actor_label = 'ADMIN' ) {
		global $wpdb;
		$participants = $wpdb->prefix . 'mi_participants';
		$registrations = $wpdb->prefix . 'mi_registrations';
		$counters = $wpdb->prefix . 'mi_event_counters';
		$ticket_counters = $wpdb->prefix . 'mi_ticket_counters';
		$outbox = $wpdb->prefix . 'mi_email_outbox';
		$participant_id = absint( $participant_id );
		$event_id_for_lock = (int) $wpdb->get_var( $wpdb->prepare( "SELECT r.event_id FROM {$participants} p JOIN {$registrations} r ON r.id=p.registration_id WHERE p.id=%d", $participant_id ) );
		if ( $wpdb->last_error || ! $participant_id || ! $event_id_for_lock ) return new WP_Error( 'mi_participant_cancel_failed', 'Non è stato possibile individuare l’evento della partecipazione.' );
		if ( class_exists( 'MI_Event_Deletion' ) ) { $lease = MI_Event_Deletion::enter( $event_id_for_lock ); if ( is_wp_error( $lease ) ) return $lease; }
		$secretariat_email_status = '';
		$participant_email_status = '';
		try {
			if ( false === $wpdb->query( 'START TRANSACTION' ) ) throw new RuntimeException( 'Transazione non disponibile.' );
			if ( class_exists( 'MI_Management_Service' ) ) MI_Management_Service::lock_room_event( $event_id_for_lock );
			$participant = $wpdb->get_row( $wpdb->prepare( "SELECT id,registration_id,ticket_type_code,first_name,last_name,status,extra_json FROM {$participants} WHERE id=%d FOR UPDATE", $participant_id ), ARRAY_A );
			if ( ! $participant ) throw new RuntimeException( 'Partecipante non trovato.' );
			if ( 'CANCELLED' === $participant['status'] ) { if ( false === $wpdb->query( 'COMMIT' ) ) throw new RuntimeException( 'Conferma non ricevuta.' ); return 'CANCELLED'; }
			$registration = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$registrations} WHERE id=%d FOR UPDATE", $participant['registration_id'] ), ARRAY_A );
			if ( ! $registration || (int) $registration['event_id'] !== $event_id_for_lock || ! in_array( $registration['status'], array( 'CONFIRMED', 'PENDING_PAYMENT', 'TRAVEL_PENDING', 'WAITLISTED', 'WAITLIST_OFFERED' ), true ) || $registration['capacity_released_at'] ) throw new RuntimeException( 'Partecipazione non annullabile.' );
			$event_id = (int) $registration['event_id'];
			$travel = array();
			if ( class_exists( 'MI_Travel' ) ) {
				$travel = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}mi_travel WHERE participant_id=%d FOR UPDATE", $participant_id ), ARRAY_A );
				if ( $wpdb->last_error ) throw new RuntimeException( 'Verifica passaggio non disponibile.' );
			}
			$payment_coverage_before = null;
			if ( in_array( $registration['economic_mode'] ?? '', array( 'FULL_PAYMENT', 'DEPOSIT_BALANCE' ), true ) ) $payment_coverage_before = self::payment_coverage( $registration );
			$expired_after_start = false;
			if ( in_array( $actor_label, array( 'TRAVEL_DEADLINE', 'TRAVEL_LINK' ), true ) ) {
				$start = MI_Travel::local_timestamp( (string) get_post_meta( $event_id, '_mi_event_starts_at', true ) );
				if ( $start && $start <= time() ) {
					if ( 'TRAVEL_LINK' === $actor_label ) throw new RuntimeException( 'L’evento è iniziato: la partecipazione non è più annullabile da questo collegamento.' );
					$expired_after_start = true;
				}
			}
			if ( 'TRAVEL_DEADLINE' === $actor_label ) {
				if ( 'OFFERED' === ( $travel['state'] ?? '' ) && ! empty( $travel['offer_expires_at'] ) && strtotime( $travel['offer_expires_at'] . ' UTC' ) > time() ) { $wpdb->query( 'ROLLBACK' ); return 'SKIPPED'; }
				$config = MI_Travel::config( $event_id );
				$deadline = MI_Travel::local_timestamp( $config['deadline'] );
				if ( ! $config['enabled'] || ! $deadline || $deadline > time() || 'TRAVEL_PENDING' !== $registration['status'] || empty( $travel['required_ride'] ) || 'ASSIGNED' === $travel['state'] || ( $travel['decision_deadline_at'] && strtotime( $travel['decision_deadline_at'] . ' UTC' ) > time() ) ) {
					$wpdb->query( 'ROLLBACK' );
					return 'SKIPPED';
				}
			}
			// Riconcilia i passaggi prima che l'annullamento azzeri la scadenza del conducente.
			if ( 'PENDING_PAYMENT' === $registration['status'] && ! empty( $registration['expires_at'] ) && $registration['expires_at'] <= current_time( 'mysql', true ) && class_exists( 'MI_Travel' ) ) MI_Travel::maintain_locked( $event_id );
			$reference_id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT MIN(id) FROM {$participants} WHERE registration_id=%d", $registration['id'] ) );
			if ( ! $reference_id ) throw new RuntimeException( 'Referente della prenotazione non disponibile.' );
			$seat_driver = 0;
			if ( $reference_id !== $participant_id && class_exists( 'MI_Travel' ) && MI_Travel::config( $event_id )['enabled'] ) {
				$seat_driver = MI_Travel::cancellation_seat_driver_locked( $event_id, $participant_id, $reference_id );
			}
			$status_before_cancellation = $registration['status'];
			if ( ! empty( $registration['waitlist_partial_type'] ) ) self::release_partial_before_cancellation( $registration );
			$counter_field = in_array( $registration['status'], array( 'CONFIRMED', 'PENDING_PAYMENT', 'TRAVEL_PENDING', 'WAITLIST_OFFERED' ), true ) ? 'confirmed_count' : 'waitlisted_count';
			if ( ! $wpdb->get_row( $wpdb->prepare( "SELECT event_id FROM {$counters} WHERE event_id=%d FOR UPDATE", $event_id ), ARRAY_A ) ) throw new RuntimeException( 'Contatore evento non disponibile.' );
			if ( ! $wpdb->get_row( $wpdb->prepare( "SELECT event_id FROM {$ticket_counters} WHERE event_id=%d AND ticket_type_code=%s FOR UPDATE", $event_id, $participant['ticket_type_code'] ), ARRAY_A ) ) throw new RuntimeException( 'Contatore tipologia non disponibile.' );
			$now = current_time( 'mysql', true );
			if ( false === $wpdb->query( $wpdb->prepare( "UPDATE {$counters} SET {$counter_field}=IF({$counter_field}>=1,{$counter_field}-1,0),updated_at=%s WHERE event_id=%d", $now, $event_id ) ) ) throw new RuntimeException( 'Contatore evento non aggiornato.' );
			if ( false === $wpdb->query( $wpdb->prepare( "UPDATE {$ticket_counters} SET {$counter_field}=IF({$counter_field}>=1,{$counter_field}-1,0),updated_at=%s WHERE event_id=%d AND ticket_type_code=%s", $now, $event_id, $participant['ticket_type_code'] ) ) ) throw new RuntimeException( 'Contatore quota non aggiornato.' );
			$actor_label = substr( sanitize_text_field( $actor_label ), 0, 120 );
			$participant_updated = $wpdb->query( $wpdb->prepare( "UPDATE {$participants} SET status='CANCELLED',deposit_due_cents=0,cancelled_at=%s,cancellation_actor=%s,cancellation_token_hash=NULL WHERE id=%d AND status='ACTIVE'", $now, $actor_label, $participant_id ) );
			if ( 1 !== $participant_updated ) throw new RuntimeException( 'Partecipante non aggiornato.' );
			$token_table = $wpdb->prefix . 'mi_cancellation_tokens';
			if ( false === $wpdb->delete( $token_table, array( 'participant_id' => $participant_id ), array( '%d' ) ) ) throw new RuntimeException( 'Collegamenti di annullamento non aggiornati.' );
			$remaining = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$participants} WHERE registration_id=%d AND status='ACTIVE'", $registration['id'] ) );
			if ( $wpdb->last_error ) throw new RuntimeException( 'Conteggio partecipanti non disponibile.' );
			// total_qty rappresenta le persone ancora attive; le righe annullate restano
			// nello storico dei partecipanti e nella replica Workspace.
			$registration_update = array( 'total_qty' => $remaining, 'workspace_status' => 'PENDING', 'workspace_last_error' => 'participant_cancelled' );
			$formats = array( '%d', '%s', '%s' );
			$removed_quote_cents = 0;
			$financial_review_required = false;
			if ( 0 === $remaining ) {
				$registration_update['status'] = 'CANCELLED';
				$registration_update['capacity_released_at'] = $now;
				$registration_update['waitlist_offer_token_hash'] = null;
				$registration_update['waitlist_offer_expires_at'] = null;
				$registration_update['expires_at'] = null;
				$registration_update['payment_deadline_at'] = null;
				$formats = array_merge( $formats, array( '%s', '%s', '%s', '%s', '%s', '%s' ) );
			} elseif ( in_array( $registration['economic_mode'] ?? '', array( 'FULL_PAYMENT', 'DEPOSIT_BALANCE' ), true ) && is_array( $payment_coverage_before ) ) {
				$position_before = $payment_coverage_before['position'] ?? array();
				$people_before = (array) ( $position_before['people'] ?? array() );
				$cancelled_quote = null;
				$new_total = 0;
				$new_initial_due = 0;
				$active_deposits = 0;
				foreach ( $people_before as $person_position ) {
					if ( (int) ( $person_position['id'] ?? 0 ) === $participant_id ) { $cancelled_quote = $person_position; continue; }
					if ( ! empty( $person_position['active'] ) ) {
						$new_total += max( 0, (int) ( $person_position['total'] ?? 0 ) );
						$active_deposits += max( 0, (int) ( $person_position['deposit'] ?? 0 ) );
					}
				}
			if ( ! empty( $position_before['quotes_known'] ) && is_array( $cancelled_quote ) ) {
				$removed_quote_cents = max( 0, (int) $cancelled_quote['total'] );
				$adjustments = json_decode( (string) ( $registration['quote_adjustments_json'] ?? '{}' ), true );
				if ( ! is_array( $adjustments ) ) $adjustments = array();
				$adjustments[$participant_id] = (int) ( $adjustments[$participant_id] ?? 0 ) - $removed_quote_cents;
				$adjustments_json = wp_json_encode( $adjustments );
				if ( false === $adjustments_json ) throw new RuntimeException( 'Rettifica quote non codificabile.' );
				$new_initial_due = 'FULL_PAYMENT' === $registration['economic_mode'] ? $new_total : max( 0, (int) $registration['initial_due_cents'] - max( 0, (int) ( $cancelled_quote['deposit'] ?? 0 ) ) );
				if ( 'DEPOSIT_BALANCE' === $registration['economic_mode'] && ! empty( $position_before['deposits_known'] ) ) $new_initial_due = $active_deposits;
				if ( ! in_array( $registration['status'], array( 'CONFIRMED', 'PENDING_PAYMENT' ), true ) ) $new_initial_due = 0;
				$new_initial_due = min( $new_total, $new_initial_due );
				$registration_update['total_cents'] = $new_total;
				$registration_update['initial_due_cents'] = $new_initial_due;
				$registration_update['balance_cents'] = max( 0, $new_total - $new_initial_due );
				$registration_update['quote_adjustments_json'] = $adjustments_json;
				$formats = array_merge( $formats, array( '%d', '%d', '%d', '%s' ) );
				$financial_review_required = ( 'DEPOSIT_BALANCE' === $registration['economic_mode'] && empty( $position_before['deposits_known'] ) ) || empty( $position_before['payments_known'] );
				if ( $financial_review_required ) $registration_update['workspace_last_error'] = 'payment_expiry_review_required';
			}
			}
			if ( 0 < $remaining && in_array( $registration['status'], array( 'CONFIRMED', 'PENDING_PAYMENT' ), true ) && in_array( $registration['economic_mode'] ?? '', array( 'FULL_PAYMENT', 'DEPOSIT_BALANCE' ), true ) ) {
				$coverage = self::payment_coverage( array_merge( $registration, $registration_update ) );
				$position = $coverage['position'] ?? array();
				$known = ! $financial_review_required && ! empty( $position['quotes_known'] ) && ! empty( $position['payments_known'] );
				if ( 'DEPOSIT_BALANCE' === ( $registration['economic_mode'] ?? '' ) ) $known = $known && ! empty( $position['deposits_known'] );
				if ( ! $known ) {
					$registration_update['status'] = 'PENDING_PAYMENT';
					$registration_update['expires_at'] = self::reopened_payment_deadline( $registration );
					$registration_update['payment_deadline_at'] = $registration_update['expires_at'];
					$registration_update['workspace_last_error'] = 'payment_expiry_review_required';
				} else {
					$registration_update['status'] = $coverage['covered'] ? 'CONFIRMED' : 'PENDING_PAYMENT';
					$registration_update['expires_at'] = $coverage['covered'] ? null : self::reopened_payment_deadline( $registration );
					$registration_update['payment_deadline_at'] = $coverage['covered'] ? $registration['payment_deadline_at'] : $registration_update['expires_at'];
				}
				$formats = array_merge( $formats, array( '%s', '%s', '%s' ) );
			}
			if ( false === $wpdb->update( $registrations, $registration_update, array( 'id' => $registration['id'] ), $formats, array( '%d' ) ) ) throw new RuntimeException( 'Prenotazione non aggiornata.' );
			self::mark_workspace_changed_locked( (int) $registration['id'] );
			$new_registration_status = $registration_update['status'] ?? $registration['status'];
			if ( ! self::append_registration_event( (int) $registration['id'], 'PARTICIPANT_CANCELLED', $status_before_cancellation, $new_registration_status, $actor_label, array( 'participant_id' => $participant_id, 'remaining_participants' => $remaining, 'removed_quote_cents' => $removed_quote_cents, 'total_cents' => $registration_update['total_cents'] ?? (int) $registration['total_cents'], 'financial_review_required' => $financial_review_required, 'seat_driver' => $seat_driver ), $cancellation_id ) ) throw new RuntimeException( 'Audit non aggiornato.' );
			{
				$secretariat_recipient = MI_Spedizione_Email::destinatario_evento( $event_id );
				$assigned_ride = false;
				$driver_name = '';
				$lost_passengers = array();
				if ( class_exists( 'MI_Travel' ) ) {
					$ride = $wpdb->get_row( $wpdb->prepare( "SELECT d.id driver_id,d.first_name,d.last_name FROM {$wpdb->prefix}mi_travel t LEFT JOIN {$participants} d ON d.id=t.driver_id WHERE t.participant_id=%d AND t.mode='NEED' AND t.state='ASSIGNED' FOR UPDATE", $participant_id ), ARRAY_A );
					if ( $wpdb->last_error ) throw new RuntimeException( 'Verifica passaggio non disponibile.' );
					$assigned_ride = (bool) $ride;
					$driver_name = trim( ( $ride['first_name'] ?? '' ) . ' ' . ( $ride['last_name'] ?? '' ) );
					$previous_travel = $wpdb->get_results( $wpdb->prepare( "SELECT participant_id,state,companion_of FROM {$wpdb->prefix}mi_travel WHERE event_id=%d AND ((driver_id=%d AND state IN ('ASSIGNED','OFFERED')) OR companion_of=%d) FOR UPDATE", $event_id, $participant_id, $participant_id ), ARRAY_A );
					$previous_travel = array_column( (array) $previous_travel, null, 'participant_id' );
					$passenger_ids = array_keys( $previous_travel );
					if ( $wpdb->last_error ) throw new RuntimeException( 'Verifica passeggeri non disponibile.' );
					if ( $expired_after_start ) MI_Travel::close_elapsed_decision_locked( $travel );
					else MI_Travel::maintain_locked( $event_id, 0, 0, false, 0, $participant_id );
					if ( $driver_name && ! $expired_after_start && MI_Travel::available_seats_locked( $event_id, absint( $ride['driver_id'] ?? 0 ) ) < 1 ) $driver_name = '';
					if ( $passenger_ids ) {
						$ids = implode( ',', array_map( 'intval', $passenger_ids ) );
						$lost_passengers = $wpdb->get_results( $wpdb->prepare( "SELECT t.participant_id,p.first_name,p.last_name,t.state,t.decision_deadline_at FROM {$wpdb->prefix}mi_travel t JOIN {$participants} p ON p.id=t.participant_id WHERE t.participant_id IN ({$ids}) AND p.status='ACTIVE' AND (t.driver_id IS NULL OR t.driver_id<>%d) ORDER BY t.participant_id", $participant_id ), ARRAY_A );
						foreach ( (array) $lost_passengers as $index => $person ) {
							$before = $previous_travel[$person['participant_id']];
							$lost_passengers[$index]['previous'] = $before['companion_of'] ? 'COMPANION' : $before['state'];
						}
						if ( $wpdb->last_error ) throw new RuntimeException( 'Verifica delle nuove assegnazioni non disponibile.' );
					}
				}
			$payment_expected = false;
			$payment_allocation_unknown = false;
			if ( is_array( $payment_coverage_before ) ) {
				$position_before = (array) ( $payment_coverage_before['position'] ?? array() );
				foreach ( (array) ( $position_before['people'] ?? array() ) as $person_position ) {
					if ( (int) ( $person_position['id'] ?? 0 ) !== $participant_id ) continue;
					$payment_expected = (int) ( $person_position['paid'] ?? 0 ) > 0;
					$payment_allocation_unknown = ! $payment_expected && empty( $position_before['payments_known'] ) && (int) ( $payment_coverage_before['paid'] ?? 0 ) > 0;
					break;
				}
			}
			$secretariat_snapshot = MI_Modello_Email::crea_istantanea_annullamento_partecipazione_segreteria( $event_id, trim( $participant['first_name'] . ' ' . $participant['last_name'] ), $registration['order_code'], $actor_label, $driver_name, $lost_passengers, $travel, $payment_expected, $payment_allocation_unknown );
				$secretariat_email_status = MI_Spedizione_Email::stato_nuova_email( $secretariat_snapshot );
				$secretariat_payload = wp_json_encode( array( 'event_title' => get_the_title( $event_id ), 'order_code' => $registration['order_code'], 'status' => 'CANCELLED', 'participant_id' => $participant_id, 'cancellation_actor' => $actor_label, 'email_preview' => $secretariat_snapshot ) );
				if ( false === $secretariat_payload || false === $wpdb->insert( $outbox, array( 'registration_id' => $registration['id'], 'recipient' => $secretariat_recipient, 'template_type' => 'PARTICIPANT_CANCEL_SECRETARIAT', 'payload_json' => $secretariat_payload, 'status' => $secretariat_email_status, 'created_at' => $now ), array( '%d', '%s', '%s', '%s', '%s', '%s' ) ) ) throw new RuntimeException( 'Notifica di annullamento alla segreteria non salvata.' );
			}
			// La conferma personale e la cancellazione devono essere salvate insieme.
			$participant_recipient = sanitize_email( $registration['buyer_email'] );
			$personal_email = '';
			if ( $reference_id !== $participant_id ) {
				$extra = json_decode( (string) ( $participant['extra_json'] ?? '' ), true );
				foreach ( array( 'participant_email', 'email' ) as $key ) {
					if ( is_string( $extra[$key] ?? null ) && is_email( $extra[$key] ) ) { $personal_email = sanitize_email( $extra[$key] ); break; }
				}
			}
			$destinations = array();
			if ( is_email( $participant_recipient ) ) $destinations['reference'] = $participant_recipient;
			if ( $personal_email && strcasecmp( $personal_email, $participant_recipient ) !== 0 ) $destinations['personal'] = $personal_email;
			foreach ( $destinations as $role => $recipient ) {
				// Le righe storiche distinguono anche l’ultima cancellazione di una prenotazione multipla.
				$other_participants = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$participants} WHERE registration_id=%d AND id<>%d", $registration['id'], $participant_id ) );
				if ( $wpdb->last_error ) throw new RuntimeException( 'Composizione della prenotazione non disponibile.' );
				$name = trim( $participant['first_name'] . ' ' . $participant['last_name'] );
				$addressee = 'personal' === $role ? $name : trim( ( $registration['buyer_first_name'] ?? '' ) . ' ' . ( $registration['buyer_last_name'] ?? '' ) );
				$seat_url = 'reference' === $role && $seat_driver ? add_query_arg( 'mi_cancellation_seat', $cancellation_id, MI_Travel::url( $seat_driver ) ) : '';
				$participant_snapshot = MI_Modello_Email::crea_istantanea_annullamento_partecipazione_iscritto( $event_id, $name, $actor_label, $other_participants, $addressee, $payment_expected, $assigned_ride, $seat_url, $participant['first_name'], $travel, $payment_allocation_unknown );
				if ( $lost_passengers ) {
					$note = 'Le assegnazioni di viaggio sono state aggiornate. Eventuali comunicazioni saranno inviate direttamente alle persone interessate.';
					$participant_snapshot['html'] = ( $participant_snapshot['html'] ?? '' ) . '<p>' . esc_html( $note ) . '</p>';
					$participant_snapshot['testo'] = ( $participant_snapshot['testo'] ?? '' ) . "\n\n" . $note;
				}
				$participant_email_status = MI_Spedizione_Email::stato_nuova_email( $participant_snapshot );
				$participant_payload = wp_json_encode( array( 'event_title' => get_the_title( $event_id ), 'order_code' => $registration['order_code'], 'status' => 'CANCELLED', 'participant_id' => $participant_id, 'cancellation_actor' => $actor_label, 'email_preview' => $participant_snapshot ) );
				if ( false === $participant_payload || false === $wpdb->insert( $outbox, array( 'registration_id' => $registration['id'], 'recipient' => $recipient, 'template_type' => 'PARTICIPANT_CANCEL_CONFIRMATION', 'payload_json' => $participant_payload, 'status' => $participant_email_status, 'created_at' => $now ), array( '%d', '%s', '%s', '%s', '%s', '%s' ) ) ) throw new RuntimeException( 'Conferma di annullamento all’iscritto non salvata.' );
			}
			$promote_after_commit = ! $expired_after_start && in_array( $status_before_cancellation, array( 'CONFIRMED', 'PENDING_PAYMENT', 'TRAVEL_PENDING', 'WAITLIST_OFFERED' ), true );
			if ( false === $wpdb->query( 'COMMIT' ) ) throw new RuntimeException( 'Conferma non ricevuta.' );
			self::accoda_sincronizzazione_workspace( (int) $registration['id'], 'PENDING' );
			if ( MI_Spedizione_Email::email_da_spedire( $secretariat_email_status ) || MI_Spedizione_Email::email_da_spedire( $participant_email_status ) ) self::schedule_email_safely();
			if ( $promote_after_commit ) self::promote_waitlisted_after_commit( $event_id );
			return 'CANCELLED';
		} catch ( Throwable $error ) {
			$wpdb->query( 'ROLLBACK' );
			return new WP_Error( 'mi_participant_cancel_failed', 'Non è stato possibile annullare la partecipazione.' );
		}
	}

	private static function transition_registration_status( $registration_id, $target_status, $actor_label, $promote_waitlist = true, $notify = false ) {
		global $wpdb;
		$registrations = $wpdb->prefix . 'mi_registrations';
		$items_table = $wpdb->prefix . 'mi_registration_items';
		$participants = $wpdb->prefix . 'mi_participants';
		$counters = $wpdb->prefix . 'mi_event_counters';
		$ticket_counters = $wpdb->prefix . 'mi_ticket_counters';
		$event_id_for_lock = (int) $wpdb->get_var( $wpdb->prepare( "SELECT event_id FROM {$registrations} WHERE id=%d", $registration_id ) );
		if ( $wpdb->last_error || ! $event_id_for_lock ) return new WP_Error( 'mi_status_transition_failed', 'Impossibile individuare l’evento dell’iscrizione.' );
		if ( class_exists( 'MI_Event_Deletion' ) ) { $lease = MI_Event_Deletion::enter( $event_id_for_lock ); if ( is_wp_error( $lease ) ) return $lease; }
		$target_status = strtoupper( sanitize_key( $target_status ) );
		if ( ! in_array( $target_status, array( 'CANCELLED', 'EXPIRED' ), true ) ) {
			return new WP_Error( 'mi_status_invalid', 'Stato non valido.' );
		}
		try {
			if ( false === $wpdb->query( 'START TRANSACTION' ) ) throw new RuntimeException( 'Transazione non disponibile.' );
			if ( class_exists( 'MI_Management_Service' ) ) MI_Management_Service::lock_room_event( $event_id_for_lock );
			$registration = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$registrations} WHERE id = %d FOR UPDATE", $registration_id ), ARRAY_A );
			if ( ! $registration || (int) $registration['event_id'] !== $event_id_for_lock ) {
				throw new RuntimeException( 'Iscrizione non trovata.' );
			}
			if ( in_array( $registration['status'], array( 'CANCELLED', 'EXPIRED' ), true ) ) {
				if ( false === $wpdb->query( 'COMMIT' ) ) throw new RuntimeException( 'Conferma non ricevuta.' );
				return $registration['status'];
			}
			if ( ! in_array( $registration['status'], array( 'CONFIRMED', 'PENDING_PAYMENT', 'TRAVEL_PENDING', 'WAITLISTED', 'WAITLIST_OFFERED' ), true ) || $registration['capacity_released_at'] ) {
				throw new RuntimeException( 'Iscrizione non annullabile.' );
			}
			if ( 'EXPIRED' === $target_status ) {
				if ( get_post_meta( (int) $registration['event_id'], '_mi_event_cancellation_job', true ) ) throw new RuntimeException( 'Annullamento evento in corso.' );
				// La scadenza può essere cambiata mentre il processo cron attendeva il lock.
				$deadline = empty( $registration['expires_at'] ) ? false : strtotime( $registration['expires_at'] . ' UTC' );
				if ( 'PENDING_PAYMENT' !== $registration['status'] || ! $deadline || $deadline > time() ) {
					if ( false === $wpdb->query( 'COMMIT' ) ) throw new RuntimeException( 'Conferma non ricevuta.' );
					return $registration['status'];
				}
				$deadline_source = self::has_payment_deadline_source( $registration );
				if ( null === $deadline_source ) {
					$updated = $wpdb->update( $registrations, array( 'expires_at' => null, 'workspace_status' => 'PENDING', 'workspace_last_error' => 'payment_deadline_review_required' ), array( 'id' => $registration_id, 'status' => 'PENDING_PAYMENT' ), array( '%s', '%s', '%s' ), array( '%d', '%s' ) );
					if ( false === $updated || ! self::append_registration_event( $registration_id, 'PAYMENT_DEADLINE_REVIEW_REQUIRED', 'PENDING_PAYMENT', 'PENDING_PAYMENT', $actor_label, array( 'reason' => 'DEADLINE_SOURCE_UNAVAILABLE' ) ) ) throw new RuntimeException( 'Verifica della scadenza non registrata.' );
					self::mark_workspace_changed_locked( $registration_id );
					if ( false === $wpdb->query( 'COMMIT' ) ) throw new RuntimeException( 'Conferma non ricevuta.' );
					self::accoda_sincronizzazione_workspace( $registration_id, 'PENDING' );
					return 'PENDING_PAYMENT';
				}
				if ( ! $deadline_source ) {
					$updated = $wpdb->update( $registrations, array( 'expires_at' => null, 'payment_deadline_at' => null, 'workspace_status' => 'PENDING', 'workspace_last_error' => 'payment_deadline_removed_no_common_term' ), array( 'id' => $registration_id, 'status' => 'PENDING_PAYMENT' ), array( '%s', '%s', '%s', '%s' ), array( '%d', '%s' ) );
					if ( false === $updated || ! self::append_registration_event( $registration_id, 'PAYMENT_DEADLINE_CLEARED', 'PENDING_PAYMENT', 'PENDING_PAYMENT', $actor_label, array( 'reason' => 'NO_COMMON_DEADLINE' ) ) ) throw new RuntimeException( 'Rimozione della scadenza non registrata.' );
					self::mark_workspace_changed_locked( $registration_id );
					if ( false === $wpdb->query( 'COMMIT' ) ) throw new RuntimeException( 'Conferma non ricevuta.' );
					self::accoda_sincronizzazione_workspace( $registration_id, 'PENDING' );
					return 'PENDING_PAYMENT';
				}
				$coverage = self::payment_coverage( $registration );
				$position = $coverage['position'] ?? array();
				$individual_coverage_known = ! empty( $position['quotes_known'] ) && ! empty( $position['payments_known'] );
				if ( 'DEPOSIT_BALANCE' === ( $registration['economic_mode'] ?? '' ) ) $individual_coverage_known = $individual_coverage_known && ! empty( $position['deposits_known'] );
				if ( $individual_coverage_known && $coverage['covered'] ) {
					if ( false === $wpdb->update( $registrations, array( 'status' => 'CONFIRMED', 'expires_at' => null, 'workspace_status' => 'PENDING', 'workspace_last_error' => 'payment_status_changed' ), array( 'id' => $registration_id ), array( '%s', '%s', '%s', '%s' ), array( '%d' ) ) ) throw new RuntimeException( 'Stato pagamento non aggiornato.' );
					self::mark_workspace_changed_locked( $registration_id );
					if ( 'CONFIRMED' !== $registration['status'] && ! self::append_registration_event( $registration_id, 'PAYMENT_STATUS_CHANGED', $registration['status'], 'CONFIRMED', $actor_label, array( 'net_paid_cents' => (int) $coverage['paid'], 'initial_due_cents' => (int) $registration['initial_due_cents'] ) ) ) throw new RuntimeException( 'Audit pagamento non aggiornato.' );
					if ( false === $wpdb->query( 'COMMIT' ) ) throw new RuntimeException( 'Conferma non ricevuta.' );
					return 'CONFIRMED';
				}
				return self::expire_unpaid_participants_locked( $registration, $coverage, $actor_label, $promote_waitlist );
			}
			$event_id = (int) $registration['event_id'];
			// Riconcilia i passaggi prima che l'annullamento azzeri la scadenza del conducente.
			if ( 'PENDING_PAYMENT' === $registration['status'] && ! empty( $registration['expires_at'] ) && $registration['expires_at'] <= current_time( 'mysql', true ) && class_exists( 'MI_Travel' ) ) MI_Travel::maintain_locked( $event_id );
			$status_before_cancellation = $registration['status'];
			if ( ! empty( $registration['waitlist_partial_type'] ) ) self::release_partial_before_cancellation( $registration );
			$counter_field = in_array( $registration['status'], array( 'CONFIRMED', 'PENDING_PAYMENT', 'TRAVEL_PENDING', 'WAITLIST_OFFERED' ), true ) ? 'confirmed_count' : 'waitlisted_count';
			if ( ! $wpdb->get_row( $wpdb->prepare( "SELECT event_id FROM {$counters} WHERE event_id = %d FOR UPDATE", $event_id ), ARRAY_A ) ) throw new RuntimeException( 'Contatore evento non disponibile.' );
			$items = $wpdb->get_results( $wpdb->prepare( "SELECT ticket_type_code, COUNT(*) quantity FROM {$participants} WHERE registration_id = %d AND status = 'ACTIVE' GROUP BY ticket_type_code ORDER BY ticket_type_code", $registration_id ), ARRAY_A );
			if ( $wpdb->last_error ) throw new RuntimeException( 'Partecipanti non disponibili.' );
			$remaining_qty = array_sum( array_map( 'intval', wp_list_pluck( $items, 'quantity' ) ) );
			foreach ( $items as $item ) {
				if ( ! $wpdb->get_row( $wpdb->prepare( "SELECT event_id FROM {$ticket_counters} WHERE event_id = %d AND ticket_type_code = %s FOR UPDATE", $event_id, $item['ticket_type_code'] ), ARRAY_A ) ) throw new RuntimeException( 'Contatore tipologia non disponibile.' );
			}
			$now = current_time( 'mysql', true );
			if ( false === $wpdb->query( $wpdb->prepare( "UPDATE {$counters} SET {$counter_field} = IF({$counter_field} >= %d, {$counter_field} - %d, 0), updated_at = %s WHERE event_id = %d", $remaining_qty, $remaining_qty, $now, $event_id ) ) ) throw new RuntimeException( 'Contatore evento non aggiornato.' );
			foreach ( $items as $item ) {
				if ( false === $wpdb->query( $wpdb->prepare( "UPDATE {$ticket_counters} SET {$counter_field} = IF({$counter_field} >= %d, {$counter_field} - %d, 0), updated_at = %s WHERE event_id = %d AND ticket_type_code = %s", $item['quantity'], $item['quantity'], $now, $event_id, $item['ticket_type_code'] ) ) ) throw new RuntimeException( 'Contatore quota non aggiornato.' );
			}
			self::close_registration_participants_locked( $registration_id, $target_status, $actor_label, $now );
			$updated = $wpdb->update( $registrations, array( 'status' => $target_status, 'total_qty' => 0, 'capacity_released_at' => $now, 'waitlist_offer_token_hash' => null, 'waitlist_offer_expires_at' => null, 'expires_at' => null, 'workspace_status' => 'PENDING', 'workspace_last_error' => 'status_changed' ), array( 'id' => $registration_id ), array( '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%s' ), array( '%d' ) );
			if ( false === $updated || ! self::append_registration_event( $registration_id, $target_status, $registration['status'], $target_status, $actor_label ) ) {
				throw new RuntimeException( 'Stato non aggiornato.' );
			}
			self::mark_workspace_changed_locked( $registration_id );
			if ( class_exists( 'MI_Travel' ) ) MI_Travel::maintain_locked( $event_id );
			$promote_after_commit = $promote_waitlist && in_array( $status_before_cancellation, array( 'CONFIRMED', 'PENDING_PAYMENT', 'TRAVEL_PENDING', 'WAITLIST_OFFERED' ), true );
			if ( $notify && 'CANCELLED' === $target_status ) self::queue_cancellation_email_locked( $registration );
			if ( false === $wpdb->query( 'COMMIT' ) ) throw new RuntimeException( 'Conferma non ricevuta.' );
			if ( class_exists( 'MI_Travel' ) ) {
				try { MI_Travel::maintain( $event_id ); } catch ( Throwable $error ) { error_log( 'MI_TRAVEL_POST_COMMIT_RETRY' ); }
			}
			self::accoda_sincronizzazione_workspace( $registration_id, 'PENDING' );
			if ( $notify ) self::schedule_email_safely();
			if ( $promote_after_commit ) self::promote_waitlisted_after_commit( $event_id );
			return $target_status;
		} catch ( Throwable $error ) {
			$wpdb->query( 'ROLLBACK' );
			return new WP_Error( 'mi_status_transition_failed', 'Impossibile aggiornare lo stato dell’iscrizione.' );
		}
	}

	/** Chiude le persone ancora attive e invalida tutti i relativi collegamenti di cancellazione. */
	private static function close_registration_participants_locked( $registration_id, $target_status, $actor_label = 'SYSTEM', $now = '' ) {
		global $wpdb;
		if ( ! in_array( $target_status, array( 'CANCELLED', 'EXPIRED', 'WAITLIST_CLOSED' ), true ) ) throw new InvalidArgumentException( 'Stato partecipante non valido.' );
		$participants = $wpdb->prefix . 'mi_participants';
		$now = $now ?: current_time( 'mysql', true );
		$actor_label = substr( sanitize_text_field( (string) $actor_label ), 0, 120 );
		$changed = $wpdb->query( $wpdb->prepare( "UPDATE {$participants} SET status=%s,cancellation_token_hash=NULL,cancelled_at=IF(%s='CANCELLED',%s,cancelled_at),cancellation_actor=IF(%s='CANCELLED',%s,cancellation_actor) WHERE registration_id=%d AND status='ACTIVE'", $target_status, $target_status, $now, $target_status, $actor_label, $registration_id ) );
		if ( false === $changed
			|| false === $wpdb->query( $wpdb->prepare( "DELETE t FROM {$wpdb->prefix}mi_cancellation_tokens t JOIN {$participants} p ON p.id=t.participant_id WHERE p.registration_id=%d", $registration_id ) ) ) throw new RuntimeException( 'Partecipanti o collegamenti di cancellazione non aggiornati.' );
	}

	/** Scade soltanto le persone con pagamento individuale attribuibile; in caso contrario sospende la scadenza per verifica. Va chiamata con la transazione e il lock della prenotazione già aperti. */
	private static function expire_unpaid_participants_locked( array $registration, array $coverage, $actor_label, $promote_waitlist ) {
		global $wpdb;
		$registration_id = (int) $registration['id'];
		$event_id = (int) $registration['event_id'];
		$mode = (string) ( $registration['economic_mode'] ?? '' );
		$position = $coverage['position'] ?? array();
		$known = ! empty( $position['quotes_known'] ) && ! empty( $position['payments_known'] );
		if ( 'DEPOSIT_BALANCE' === $mode ) $known = $known && ! empty( $position['deposits_known'] );
		$has_active_person = count( array_filter( (array) ( $position['people'] ?? array() ), static function ( $person ) { return ! empty( $person['active'] ); } ) ) > 0;
		if ( ! $known || ! $has_active_person || ! in_array( $mode, array( 'FULL_PAYMENT', 'DEPOSIT_BALANCE' ), true ) ) {
			$updated = $wpdb->update( $wpdb->prefix . 'mi_registrations', array( 'expires_at' => null, 'workspace_status' => 'PENDING', 'workspace_last_error' => 'payment_expiry_review_required' ), array( 'id' => $registration_id, 'status' => 'PENDING_PAYMENT' ), array( '%s', '%s', '%s' ), array( '%d', '%s' ) );
			if ( false === $updated || ! self::append_registration_event( $registration_id, 'PAYMENT_EXPIRY_REVIEW_REQUIRED', 'PENDING_PAYMENT', 'PENDING_PAYMENT', $actor_label, array( 'reason' => 'INDIVIDUAL_PAYMENT_ATTRIBUTION_UNAVAILABLE' ) ) ) throw new RuntimeException( 'Verifica delle quote individuali non registrata.' );
			self::mark_workspace_changed_locked( $registration_id );
			if ( false === $wpdb->query( 'COMMIT' ) ) throw new RuntimeException( 'Conferma non ricevuta.' );
			self::accoda_sincronizzazione_workspace( $registration_id, 'PENDING' );
			return 'PENDING_PAYMENT';
		}

		$required_field = 'DEPOSIT_BALANCE' === $mode ? 'deposit' : 'total';
		$unpaid = array();
		foreach ( (array) ( $position['people'] ?? array() ) as $person ) {
			if ( empty( $person['active'] ) ) continue;
			$required = max( 0, (int) ( $person[$required_field] ?? 0 ) );
			if ( (int) ( $person['paid'] ?? 0 ) < $required ) $unpaid[(int) $person['id']] = array( 'name' => $person['name'], 'total' => max( 0, (int) ( $person['total'] ?? 0 ) ), 'deposit' => max( 0, (int) ( $person['deposit'] ?? 0 ) ), 'paid' => (int) ( $person['paid'] ?? 0 ) );
		}
		if ( ! $unpaid ) {
			$updated = $wpdb->update( $wpdb->prefix . 'mi_registrations', array( 'status' => 'CONFIRMED', 'expires_at' => null, 'workspace_status' => 'PENDING', 'workspace_last_error' => 'payment_status_changed' ), array( 'id' => $registration_id, 'status' => 'PENDING_PAYMENT' ), array( '%s', '%s', '%s', '%s' ), array( '%d', '%s' ) );
			if ( false === $updated ) throw new RuntimeException( 'Stato pagamento non aggiornato.' );
			self::mark_workspace_changed_locked( $registration_id );
			if ( ! self::append_registration_event( $registration_id, 'PAYMENT_STATUS_CHANGED', 'PENDING_PAYMENT', 'CONFIRMED', $actor_label, array( 'net_paid_cents' => (int) $coverage['paid'], 'initial_due_cents' => (int) $registration['initial_due_cents'] ) ) ) throw new RuntimeException( 'Audit pagamento non aggiornato.' );
			if ( false === $wpdb->query( 'COMMIT' ) ) throw new RuntimeException( 'Conferma non ricevuta.' );
			self::accoda_sincronizzazione_workspace( $registration_id, 'PENDING' );
			return 'CONFIRMED';
		}

		$participants_table = $wpdb->prefix . 'mi_participants';
		$active_rows = $wpdb->get_results( $wpdb->prepare( "SELECT id,ticket_type_code FROM {$participants_table} WHERE registration_id=%d AND status='ACTIVE' ORDER BY id FOR UPDATE", $registration_id ), ARRAY_A );
		if ( $wpdb->last_error || count( $active_rows ) !== count( array_filter( (array) $position['people'], static function ( $person ) { return ! empty( $person['active'] ); } ) ) ) throw new RuntimeException( 'Partecipanti cambiati durante la scadenza.' );
		$active_ids = array_map( 'intval', wp_list_pluck( $active_rows, 'id' ) );
		if ( array_diff( array_keys( $unpaid ), $active_ids ) ) throw new RuntimeException( 'Stato dei partecipanti cambiato durante la scadenza.' );
		$expired_by_ticket = array();
		foreach ( $active_rows as $row ) if ( isset( $unpaid[(int) $row['id']] ) ) $expired_by_ticket[$row['ticket_type_code']] = (int) ( $expired_by_ticket[$row['ticket_type_code']] ?? 0 ) + 1;
		$expired_rows = array_filter( $active_rows, static function ( $row ) use ( $unpaid ) { return isset( $unpaid[(int) $row['id']] ); } );
		if ( count( $expired_rows ) !== count( $unpaid ) ) throw new RuntimeException( 'Tipologie dei partecipanti non disponibili.' );

		$counters = $wpdb->prefix . 'mi_event_counters';
		$ticket_counters = $wpdb->prefix . 'mi_ticket_counters';
		if ( ! $wpdb->get_row( $wpdb->prepare( "SELECT event_id FROM {$counters} WHERE event_id=%d FOR UPDATE", $event_id ), ARRAY_A ) ) throw new RuntimeException( 'Contatore evento non disponibile.' );
		foreach ( array_keys( $expired_by_ticket ) as $ticket_code ) if ( ! $wpdb->get_row( $wpdb->prepare( "SELECT event_id FROM {$ticket_counters} WHERE event_id=%d AND ticket_type_code=%s FOR UPDATE", $event_id, $ticket_code ), ARRAY_A ) ) throw new RuntimeException( 'Contatore tipologia non disponibile.' );

		$now = current_time( 'mysql', true );
		foreach ( array_keys( $unpaid ) as $participant_id ) {
			$changed = $wpdb->update( $participants_table, array( 'status' => 'EXPIRED', 'deposit_due_cents' => 0, 'cancellation_token_hash' => null ), array( 'id' => $participant_id, 'registration_id' => $registration_id, 'status' => 'ACTIVE' ), array( '%s', '%d', '%s' ), array( '%d', '%d', '%s' ) );
			if ( 1 !== $changed ) throw new RuntimeException( 'Partecipante non scaduto.' );
			if ( false === $wpdb->delete( $wpdb->prefix . 'mi_cancellation_tokens', array( 'participant_id' => (int) $participant_id ), array( '%d' ) ) ) throw new RuntimeException( 'Collegamento di cancellazione non revocato.' );
		}

		$adjustments = json_decode( (string) ( $registration['quote_adjustments_json'] ?? '{}' ), true );
		if ( ! is_array( $adjustments ) ) $adjustments = array();
		$removed_total = 0;
		$removed_initial = 0;
		foreach ( $unpaid as $participant_id => $amounts ) {
			$adjustments[$participant_id] = (int) ( $adjustments[$participant_id] ?? 0 ) - $amounts['total'];
			$removed_total += $amounts['total'];
			$removed_initial += 'FULL_PAYMENT' === $mode ? $amounts['total'] : $amounts['deposit'];
		}
		$new_total = max( 0, (int) $registration['total_cents'] - $removed_total );
		$new_initial = min( $new_total, max( 0, (int) $registration['initial_due_cents'] - $removed_initial ) );
		$new_balance = $new_total - $new_initial;
		$remaining_qty = count( $active_rows ) - count( $unpaid );
		$next_status = $remaining_qty > 0 ? 'CONFIRMED' : 'EXPIRED';
		$released_at = $remaining_qty > 0 ? null : $now;
		$adjustments_json = wp_json_encode( $adjustments );
		if ( false === $adjustments_json ) throw new RuntimeException( 'Rettifica quote non codificabile.' );
		$updated = $wpdb->update(
			$wpdb->prefix . 'mi_registrations',
			array( 'status' => $next_status, 'total_qty' => $remaining_qty, 'total_cents' => $new_total, 'initial_due_cents' => $new_initial, 'balance_cents' => $new_balance, 'quote_adjustments_json' => $adjustments_json, 'capacity_released_at' => $released_at, 'waitlist_offer_token_hash' => null, 'waitlist_offer_expires_at' => null, 'expires_at' => null, 'workspace_status' => 'PENDING', 'workspace_last_error' => 'payment_deadline_expired' ),
			array( 'id' => $registration_id, 'status' => 'PENDING_PAYMENT' ),
			array( '%s', '%d', '%d', '%d', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s' ),
			array( '%d', '%s' )
		);
		if ( 1 !== $updated ) throw new RuntimeException( 'Scadenza della prenotazione non registrata.' );
		if ( false === $wpdb->query( $wpdb->prepare( "UPDATE {$counters} SET confirmed_count=IF(confirmed_count>=%d,confirmed_count-%d,0),updated_at=%s WHERE event_id=%d", count( $unpaid ), count( $unpaid ), $now, $event_id ) ) ) throw new RuntimeException( 'Contatore evento non aggiornato.' );
		foreach ( $expired_by_ticket as $ticket_code => $quantity ) if ( false === $wpdb->query( $wpdb->prepare( "UPDATE {$ticket_counters} SET confirmed_count=IF(confirmed_count>=%d,confirmed_count-%d,0),updated_at=%s WHERE event_id=%d AND ticket_type_code=%s", $quantity, $quantity, $now, $event_id, $ticket_code ) ) ) throw new RuntimeException( 'Contatore tipologia non aggiornato.' );
		$event_type = $remaining_qty > 0 ? 'PAYMENT_PARTICIPANTS_EXPIRED' : 'EXPIRED';
		self::queue_expiry_notices( $registration, $unpaid, $now );
		$detail = array( 'expired_participants' => array_keys( $unpaid ), 'released_places' => count( $unpaid ), 'removed_quote_cents' => $removed_total, 'removed_initial_due_cents' => $removed_initial );
		if ( ! self::append_registration_event( $registration_id, $event_type, 'PENDING_PAYMENT', $next_status, $actor_label, $detail ) ) throw new RuntimeException( 'Audit scadenza non aggiornato.' );
		self::mark_workspace_changed_locked( $registration_id );
		if ( class_exists( 'MI_Travel' ) ) MI_Travel::maintain_locked( $event_id );
		$promote_after_commit = (bool) $promote_waitlist;
		if ( false === $wpdb->query( 'COMMIT' ) ) throw new RuntimeException( 'Conferma non ricevuta.' );
		self::accoda_sincronizzazione_workspace( $registration_id, 'PENDING' );
		self::schedule_email_safely();
		if ( $promote_after_commit ) self::promote_waitlisted_after_commit( $event_id );
		return $next_status;
	}

	private static function queue_expiry_notices( $registration, $unpaid, $now ) {
		global $wpdb;
		$event_id = (int) $registration['event_id'];
		$lines = array();
		foreach ( $unpaid as $person ) {
			$line = $person['name'];
			if ( $person['paid'] > 0 ) $line .= ' — versamento da verificare: ' . number_format( $person['paid'] / 100, 2, ',', '.' ) . ' €';
			$lines[] = $line;
		}
		$subject = 'Scadenza del pagamento — ' . get_the_title( $event_id );
		$message = 'Prenotazione ' . $registration['order_code'] . '. Il termine per completare il pagamento è trascorso. Il posto è stato liberato per ' . implode( ', ', $lines ) . '.';
		if ( class_exists( 'MI_Travel' ) && ! empty( MI_Travel::config( $event_id )['enabled'] ) ) $message .= ' Le richieste, le proposte e le assegnazioni di passaggio collegate alla prenotazione sono state aggiornate; gli eventuali posti liberati possono essere riassegnati.';
		$destinations = array( 'PAYMENT_EXPIRY_BUYER' => $registration['buyer_email'], 'PAYMENT_EXPIRY_OFFICE' => MI_Spedizione_Email::destinatario_evento( $event_id ) );
		foreach ( $destinations as $type => $recipient ) {
			if ( ! is_email( $recipient ) ) continue;
			$snapshot = MI_Modello_Email::crea_istantanea_istituzionale( $event_id, $subject, '', '<p>' . esc_html( $message ) . '</p>', $message, array(), 'PAYMENT_EXPIRY_BUYER' === $type );
			$payload = wp_json_encode( array( 'event_id' => $event_id, 'order_code' => $registration['order_code'], 'email_preview' => $snapshot ) );
			if ( false === $payload || false === $wpdb->insert( $wpdb->prefix . 'mi_email_outbox', array( 'registration_id' => $registration['id'], 'template_type' => $type, 'recipient' => $recipient, 'payload_json' => $payload, 'status' => MI_Spedizione_Email::stato_nuova_email( $snapshot ), 'created_at' => $now ) ) ) throw new RuntimeException( 'Avviso di scadenza non registrato.' );
		}
	}

	public static function waitlist_offer_from_token( $registration_id, $token ) {
		global $wpdb;
		$registration_id = absint( $registration_id );
		$token = (string) $token;
		if ( ! $registration_id || ! preg_match( '/^[a-f0-9]{64}$/', $token ) ) return new WP_Error( 'mi_waitlist_offer_invalid', 'Collegamento non valido.' );
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT id,event_id,status,economic_mode,buyer_first_name,buyer_last_name,total_qty,waitlist_partial_type,waitlist_partial_participant_id,waitlist_offer_token_hash,waitlist_offer_expires_at FROM {$wpdb->prefix}mi_registrations WHERE id=%d", $registration_id ), ARRAY_A );
		if ( ! $row || empty( $row['waitlist_offer_token_hash'] ) || ! hash_equals( (string) $row['waitlist_offer_token_hash'], hash( 'sha256', $token ) ) ) return new WP_Error( 'mi_waitlist_offer_invalid', 'Collegamento non valido o non più utilizzabile.' );
		if ( 'WAITLIST_OFFERED' !== $row['status'] ) return new WP_Error( 'mi_waitlist_offer_closed', 'Questa proposta è già stata conclusa.' );
		$expires = strtotime( (string) $row['waitlist_offer_expires_at'] . ' UTC' );
		$common_deadline_timestamp = self::common_payment_deadline_timestamp( array( 'payment_deadline_at' => get_post_meta( (int) $row['event_id'], '_mi_payment_deadline_at', true ) ) );
		if ( false === $common_deadline_timestamp && ! in_array( $row['economic_mode'], array( 'FULL_PAYMENT', 'DEPOSIT_BALANCE' ), true ) ) $common_deadline_timestamp = null;
		if ( false === $common_deadline_timestamp ) return new WP_Error( 'mi_waitlist_offer_invalid_deadline', 'La scadenza comune dell’evento non è valida.' );
		if ( null !== $common_deadline_timestamp ) $expires = $expires ? min( $expires, $common_deadline_timestamp ) : $common_deadline_timestamp;
		$start = self::event_start_timestamp( $row['event_id'] );
		if ( $start ) $expires = min( $start, $expires );
		if ( ! $expires || $expires <= time() ) return new WP_Error( 'mi_waitlist_offer_expired', 'Il tempo per rispondere è scaduto.' );
		unset( $row['waitlist_offer_token_hash'] );
		if ( ! empty( $row['waitlist_partial_type'] ) ) {
			if ( ! empty( $row['waitlist_partial_participant_id'] ) ) {
				$row['eligible_person'] = $wpdb->get_row( $wpdb->prepare( "SELECT id,first_name,last_name FROM {$wpdb->prefix}mi_participants WHERE id=%d AND registration_id=%d AND status='ACTIVE' AND ticket_type_code=%s", $row['waitlist_partial_participant_id'], $registration_id, $row['waitlist_partial_type'] ), ARRAY_A );
				if ( $wpdb->last_error || ! $row['eligible_person'] ) return new WP_Error( 'mi_waitlist_read', 'La persona a cui è destinata la proposta non è disponibile.' );
			} else {
				$row['eligible_people'] = $wpdb->get_results( $wpdb->prepare( "SELECT id,first_name,last_name FROM {$wpdb->prefix}mi_participants WHERE registration_id=%d AND status='ACTIVE' AND ticket_type_code=%s ORDER BY id", $registration_id, $row['waitlist_partial_type'] ), ARRAY_A );
				if ( $wpdb->last_error ) return new WP_Error( 'mi_waitlist_read', 'Impossibile leggere i partecipanti.' );
			}
		}
		$row['event_title'] = get_the_title( (int) $row['event_id'] );
		$row['expires_label'] = wp_date( 'j F Y, \\o\\r\\e H:i', $expires, wp_timezone() );
		return $row;
	}

	public static function respond_waitlist_offer( $registration_id, $token, $decision, $system_expiry = false, $participant_id = 0 ) {
		if ( class_exists( 'MI_Event_Deletion' ) ) { $lease = MI_Event_Deletion::enter( MI_Event_Deletion::registration_event( $registration_id ) ); if ( is_wp_error( $lease ) ) return $lease; }
		global $wpdb;
		$registrations = $wpdb->prefix . 'mi_registrations';
		$participants = $wpdb->prefix . 'mi_participants';
		$counters = $wpdb->prefix . 'mi_event_counters';
		$ticket_counters = $wpdb->prefix . 'mi_ticket_counters';
		$outbox = $wpdb->prefix . 'mi_email_outbox';
		$registration_id = absint( $registration_id );
		$decision = strtoupper( sanitize_key( $decision ) );
		if ( ! in_array( $decision, array( 'ACCEPT', 'DECLINE', 'EXPIRE', 'TOGETHER' ), true ) ) return new WP_Error( 'mi_waitlist_decision_invalid', 'Scelta non valida.' );
		$room_event_id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT event_id FROM {$registrations} WHERE id=%d", $registration_id ) );
		try {
			if ( false === $wpdb->query( 'START TRANSACTION' ) ) throw new RuntimeException( 'Transazione non disponibile.' );
			if ( class_exists( 'MI_Management_Service' ) ) MI_Management_Service::lock_room_event( $room_event_id );
			$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$registrations} WHERE id=%d FOR UPDATE", $registration_id ), ARRAY_A );
			if ( ! $row || 'WAITLIST_OFFERED' !== $row['status'] ) throw new RuntimeException( 'Proposta non disponibile.' );
			if ( get_post_meta( (int) $row['event_id'], '_mi_event_cancellation_job', true ) ) throw new RuntimeException( 'Annullamento evento in corso.' );
			if ( ! $system_expiry && ( ! preg_match( '/^[a-f0-9]{64}$/', (string) $token ) || ! hash_equals( (string) $row['waitlist_offer_token_hash'], hash( 'sha256', (string) $token ) ) ) ) throw new RuntimeException( 'Collegamento non valido.' );
			$expires_at = ! empty( $row['waitlist_offer_expires_at'] ) ? strtotime( $row['waitlist_offer_expires_at'] . ' UTC' ) : false;
			$event_id = (int) $row['event_id'];
			$common_deadline_timestamp = self::common_payment_deadline_timestamp( array( 'payment_deadline_at' => get_post_meta( $event_id, '_mi_payment_deadline_at', true ) ) );
			if ( false === $common_deadline_timestamp && ! in_array( $row['economic_mode'], array( 'FULL_PAYMENT', 'DEPOSIT_BALANCE' ), true ) ) $common_deadline_timestamp = null;
			if ( false === $common_deadline_timestamp ) {
				$wpdb->query( 'ROLLBACK' );
				return new WP_Error( 'mi_waitlist_invalid_deadline', 'La scadenza comune dell’evento non è valida. Contatta l’organizzazione.' );
			}
			if ( null !== $common_deadline_timestamp && $common_deadline_timestamp <= time() ) $system_expiry = true;
			if ( null !== $common_deadline_timestamp && false !== $common_deadline_timestamp ) $expires_at = $expires_at ? min( $expires_at, $common_deadline_timestamp ) : $common_deadline_timestamp;
			$start = self::event_start_timestamp( $event_id );
			if ( $start ) $expires_at = min( $start, $expires_at );
			if ( 'EXPIRE' === $decision && $expires_at && $expires_at > time() && ! $system_expiry ) throw new RuntimeException( 'Proposta non ancora scaduta.' );
			if ( ! $expires_at || $expires_at <= time() || $system_expiry ) $decision = 'EXPIRE';
			$now = current_time( 'mysql', true );
			$items = $wpdb->get_results( $wpdb->prepare( "SELECT ticket_type_code,COUNT(*) quantity FROM {$participants} WHERE registration_id=%d AND status='ACTIVE' GROUP BY ticket_type_code ORDER BY ticket_type_code", $registration_id ), ARRAY_A );
			if ( $wpdb->last_error ) throw new RuntimeException( 'Partecipanti non disponibili.' );
			$active_qty = array_sum( array_map( 'intval', wp_list_pluck( $items, 'quantity' ) ) );
			$partial_type = $row['waitlist_partial_type'] ?? null;
			$partial_offer = (bool) $partial_type;
			$offered_participant_id = absint( $row['waitlist_partial_participant_id'] ?? 0 );
			if ( 'TOGETHER' === $decision && ! $partial_type ) throw new RuntimeException( 'Proposta non parziale.' );
			$waiting_parent = 0;
			$promote_after_commit = false;
			if ( $partial_type && 'ACCEPT' === $decision ) {
				$waiting_parent = $registration_id;
				if ( $offered_participant_id && $participant_id && $offered_participant_id !== absint( $participant_id ) ) throw new RuntimeException( 'La persona selezionata non corrisponde alla proposta.' );
				$participant_id = $offered_participant_id ?: absint( $participant_id );
				$row = self::split_waitlist_participant_locked( $row, $participant_id, $now );
				$registration_id = (int) $row['id'];
				$items = array( array( 'ticket_type_code' => $partial_type, 'quantity' => 1 ) );
				$active_qty = 1;
				$promote_after_commit = true;
				$partial_type = null;
			}
			if ( $partial_type ) {
				// Rifiuto e timeout restituiscono il singolo posto alla lista, senza
				// cancellare la prenotazione; la promozione proverà il componente seguente.
				$keep_group = true;
				$waiting_delta = 1;
				if ( 1 !== $wpdb->query( $wpdb->prepare( "UPDATE {$counters} SET confirmed_count=confirmed_count-1,waitlisted_count=waitlisted_count+%d,updated_at=%s WHERE event_id=%d AND confirmed_count>=1 AND waitlisted_count>=%d", $waiting_delta, $now, $event_id, max( 0, -$waiting_delta ) ) ) ) throw new RuntimeException( 'Contatore della proposta non aggiornato.' );
				foreach ( $items as $item ) {
					$reserved = $item['ticket_type_code'] === $partial_type ? 1 : 0;
					$delta = $keep_group ? $reserved : $reserved - (int) $item['quantity'];
					if ( ! $reserved && ! $delta ) continue;
					if ( 1 !== $wpdb->query( $wpdb->prepare( "UPDATE {$ticket_counters} SET confirmed_count=confirmed_count-%d,waitlisted_count=waitlisted_count+%d,updated_at=%s WHERE event_id=%d AND ticket_type_code=%s AND confirmed_count>=%d AND waitlisted_count>=%d", $reserved, $delta, $now, $event_id, $item['ticket_type_code'], $reserved, max( 0, -$delta ) ) ) ) throw new RuntimeException( 'Tipologia della proposta non aggiornata.' );
				}
				$target = 'WAITLISTED';
				$changes = array( 'status' => $target, 'total_qty' => $active_qty, 'waitlist_together' => 'TOGETHER' === $decision ? 1 : (int) $row['waitlist_together'], 'waitlist_partial_type' => null, 'waitlist_partial_participant_id' => null, 'waitlist_offer_token_hash' => null, 'waitlist_offer_expires_at' => null, 'expires_at' => null, 'capacity_released_at' => null );
				if ( 1 !== $wpdb->update( $registrations, $changes, array( 'id' => $registration_id, 'status' => 'WAITLIST_OFFERED' ) ) ) throw new RuntimeException( 'Scelta della coppia non salvata.' );
				if ( ! self::append_registration_event( $registration_id, 'WAITLIST_' . $decision, 'WAITLIST_OFFERED', $target, $system_expiry ? 'SYSTEM_CRON' : 'PUBLIC_LINK' ) ) throw new RuntimeException( 'Scelta non registrata nello storico.' );
				self::mark_workspace_changed_locked( $registration_id );
				$promote_after_commit = true;
			} elseif ( 'ACCEPT' === $decision ) {
				$event = self::public_event( $event_id, 'publish' !== get_post_status( $event_id ) );
				if ( is_wp_error( $event ) ) throw new RuntimeException( 'Evento non disponibile.' );
				if ( class_exists( 'MI_Travel' ) && MI_Travel::needs_ride_locked( $registration_id ) && ! MI_Travel::accepting_requests( $event_id ) ) {
					$wpdb->query( 'ROLLBACK' );
					return new WP_Error( 'mi_waitlist_travel_closed', 'Il termine per cercare un passaggio è trascorso. Prima di accettare il posto, contatta la segreteria per concordare il trasferimento. La proposta evento non è stata modificata.' );
				}
				// L'accettazione conserva le condizioni economiche dell'iscrizione originale.
				$snapshot = json_decode( (string) $row['snapshot_json'], true );
				$original = (array) ( $snapshot['event'] ?? array() );
				foreach ( array( 'deposit_mode', 'deposit_fixed_cents', 'deposit_percentage', 'payment_methods', 'payment_instructions' ) as $key ) {
					if ( array_key_exists( $key, $original ) ) $event[$key] = $original[$key];
				}
				$event['economic_mode'] = $row['economic_mode'];
				$position = MI_Payment_People::read( $row, array() );
				if ( empty( $position['quotes_known'] ) ) throw new RuntimeException( 'Quote individuali non disponibili.' );
				$active_people = array_values( array_filter( $position['people'], static function ( $person ) { return ! empty( $person['active'] ); } ) );
				$active_totals = array_map( 'intval', array_column( $active_people, 'total' ) );
				$active_total = array_sum( $active_totals );
				$adjustments = json_decode( $row['quote_adjustments_json'] ?? '{}', true ) ?: array();
				foreach ( $position['people'] as $person ) {
					if ( empty( $person['active'] ) && $person['total'] ) $adjustments[$person['id']] = (int) ( $adjustments[$person['id']] ?? 0 ) - $person['total'];
				}
				$target = in_array( $event['economic_mode'] ?? '', array( 'FULL_PAYMENT', 'DEPOSIT_BALANCE' ), true ) && $active_total > 0 ? 'PENDING_PAYMENT' : 'CONFIRMED';
				if ( class_exists( 'MI_Travel' ) && MI_Travel::needs_ride_locked( $registration_id ) ) $target = 'TRAVEL_PENDING';
				$economic = self::riepilogo_economico( $event, $active_total, $target, $active_qty, $active_totals );
				if ( 'PENDING_PAYMENT' === $target && (int) $economic['initial_due_cents'] < 1 ) $target = 'CONFIRMED';
				$payment_deadline = self::registration_expiry( $event, $target, $now );
				if ( 'PENDING_PAYMENT' === $target && ( ! $payment_deadline || strtotime( $payment_deadline . ' UTC' ) <= time() ) ) {
					$hours = min( 168, max( 1, absint( $event['waitlist_offer_hours'] ?? 48 ) ) );
					$fallback_deadline = time() + $hours * HOUR_IN_SECONDS;
					if ( null !== $common_deadline_timestamp ) $fallback_deadline = min( $fallback_deadline, $common_deadline_timestamp );
					if ( $start ) $fallback_deadline = min( $fallback_deadline, $start );
					if ( $fallback_deadline <= time() ) {
						$wpdb->query( 'ROLLBACK' );
						return new WP_Error( 'mi_waitlist_deadline_expired', 'Il termine per completare il pagamento è trascorso. La proposta non è stata accettata.' );
					}
					$payment_deadline = gmdate( 'Y-m-d H:i:s', $fallback_deadline );
				}
				$updated = $wpdb->update( $registrations, array( 'status' => $target, 'total_cents' => $active_total, 'quote_adjustments_json' => wp_json_encode( $adjustments ), 'initial_due_cents' => $economic['initial_due_cents'], 'balance_cents' => $economic['balance_cents'], 'expires_at' => $payment_deadline, 'payment_deadline_at' => $payment_deadline, 'waitlist_offer_token_hash' => null, 'waitlist_offer_expires_at' => null, 'workspace_status' => 'PENDING', 'workspace_last_error' => 'waitlist_offer_accepted' ), array( 'id' => $registration_id, 'status' => 'WAITLIST_OFFERED' ), array( '%s', '%d', '%s', '%d', '%d', '%s', '%s', '%s', '%s', '%s', '%s' ), array( '%d', '%s' ) );
				if ( 1 !== $updated || ! self::append_registration_event( $registration_id, 'WAITLIST_ACCEPTED', 'WAITLIST_OFFERED', $target, 'PUBLIC_LINK', array( 'payment_deadline_at' => $payment_deadline ) ) ) throw new RuntimeException( 'Accettazione non salvata.' );
				if ( $waiting_parent ) self::refresh_split_registration_snapshot_locked( $registration_id, $target, $economic );
				if ( class_exists( 'MI_Management_Service' ) ) MI_Management_Service::auto_assign_rooms_locked( $registration_id );
				self::mark_workspace_changed_locked( $registration_id );
				$event['payment_deadline_at'] = $payment_deadline ? wp_date( 'Y-m-d\TH:i', strtotime( $payment_deadline . ' UTC' ), wp_timezone() ) : '';
				// La conferma include le proposte appena emesse, senza un secondo avviso di attesa.
				if ( class_exists( 'MI_Travel' ) ) MI_Travel::maintain_locked( $event_id, 0, 0, false, $registration_id );
				self::queue_waitlist_acceptance_email_locked( $row, $event, $economic, $target, $items, $outbox, $participants, $now );
			} else {
				if ( ! $wpdb->get_row( $wpdb->prepare( "SELECT event_id FROM {$counters} WHERE event_id=%d FOR UPDATE", $event_id ), ARRAY_A ) ) throw new RuntimeException( 'Contatore evento non disponibile.' );
				foreach ( $items as $item ) if ( ! $wpdb->get_row( $wpdb->prepare( "SELECT event_id FROM {$ticket_counters} WHERE event_id=%d AND ticket_type_code=%s FOR UPDATE", $event_id, $item['ticket_type_code'] ), ARRAY_A ) ) throw new RuntimeException( 'Contatore tipologia non disponibile.' );
				if ( false === $wpdb->query( $wpdb->prepare( "UPDATE {$counters} SET confirmed_count=IF(confirmed_count>=%d,confirmed_count-%d,0),updated_at=%s WHERE event_id=%d", $active_qty, $active_qty, $now, $event_id ) ) ) throw new RuntimeException( 'Contatore evento non aggiornato.' );
				foreach ( $items as $item ) if ( false === $wpdb->query( $wpdb->prepare( "UPDATE {$ticket_counters} SET confirmed_count=IF(confirmed_count>=%d,confirmed_count-%d,0),updated_at=%s WHERE event_id=%d AND ticket_type_code=%s", $item['quantity'], $item['quantity'], $now, $event_id, $item['ticket_type_code'] ) ) ) throw new RuntimeException( 'Contatore tipologia non aggiornato.' );
				$target = 'DECLINE' === $decision ? 'CANCELLED' : 'EXPIRED';
				self::close_registration_participants_locked( $registration_id, $target, $system_expiry ? 'SYSTEM_CRON' : 'PUBLIC_LINK', $now );
				$closed = $wpdb->update( $registrations, array( 'status' => $target, 'total_qty' => 0, 'capacity_released_at' => $now, 'waitlist_offer_token_hash' => null, 'waitlist_offer_expires_at' => null, 'expires_at' => null, 'workspace_status' => 'PENDING', 'workspace_last_error' => 'waitlist_offer_closed' ), array( 'id' => $registration_id, 'status' => 'WAITLIST_OFFERED' ), array( '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%s' ), array( '%d', '%s' ) );
				if ( 1 !== $closed || ! self::append_registration_event( $registration_id, 'DECLINE' === $decision ? 'WAITLIST_DECLINED' : 'WAITLIST_OFFER_EXPIRED', 'WAITLIST_OFFERED', $target, $system_expiry ? 'SYSTEM_CRON' : 'PUBLIC_LINK' ) ) throw new RuntimeException( 'Chiusura proposta non salvata.' );
				self::mark_workspace_changed_locked( $registration_id );
				$promote_after_commit = true;
			}
			if ( class_exists( 'MI_Travel' ) ) MI_Travel::maintain_locked( $event_id );
			if ( false === $wpdb->query( 'COMMIT' ) ) throw new RuntimeException( 'Conferma non ricevuta.' );
			self::accoda_sincronizzazione_workspace( $registration_id, 'PENDING' );
			if ( $waiting_parent ) self::accoda_sincronizzazione_workspace( $waiting_parent, 'PENDING' );
			self::schedule_email_safely();
			if ( $promote_after_commit ) self::promote_waitlisted_after_commit( $event_id, ! $partial_offer );
			if ( 'TOGETHER' === $decision ) return 'TOGETHER';
			if ( 'ACCEPT' === $decision ) return 'ACCEPTED';
			if ( $row['waitlist_partial_type'] ?? false ) return 'DECLINE' === $decision ? 'PARTIAL_DECLINED' : ( 'EXPIRE' === $decision ? 'PARTIAL_EXPIRED' : 'PARTIAL_DECLINED' );
			return 'DECLINE' === $decision ? 'DECLINED' : 'EXPIRED';
		} catch ( Throwable $error ) {
			$wpdb->query( 'ROLLBACK' );
			return new WP_Error( 'mi_waitlist_offer_failed', 'Non è stato possibile registrare la scelta. Riprova tra poco.' );
		}
	}

	private static function release_partial_before_cancellation( &$registration ) {
		global $wpdb;
		$event_id = (int) $registration['event_id'];
		$change = 'SET confirmed_count=confirmed_count-1,waitlisted_count=waitlisted_count+1 WHERE confirmed_count>=1 AND event_id=%d';
		if ( 1 !== $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->prefix}mi_event_counters {$change}", $event_id ) ) ||
			1 !== $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->prefix}mi_ticket_counters {$change} AND ticket_type_code=%s", $event_id, $registration['waitlist_partial_type'] ) ) ) throw new RuntimeException( 'Riserva non liberata.' );
		$changes = array( 'status' => 'WAITLISTED', 'waitlist_partial_type' => null, 'waitlist_offer_token_hash' => null, 'waitlist_offer_expires_at' => null, 'expires_at' => null );
		if ( 1 !== $wpdb->update( $wpdb->prefix . 'mi_registrations', $changes, array( 'id' => $registration['id'], 'status' => 'WAITLIST_OFFERED' ) ) ) throw new RuntimeException( 'Proposta non revocata.' );
		$registration = array_replace( $registration, $changes );
	}

	private static function split_waitlist_participant_locked( $row, $participant_id, $now ) {
		global $wpdb;
		$registrations = $wpdb->prefix . 'mi_registrations';
		$participants = $wpdb->prefix . 'mi_participants';
		$items_table = $wpdb->prefix . 'mi_registration_items';
		$parent_id = (int) $row['id'];
		$people = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$participants} WHERE registration_id=%d ORDER BY id FOR UPDATE", $parent_id ), ARRAY_A );
		$active = array_values( array_filter( $people, static function ( $person ) { return 'ACTIVE' === $person['status']; } ) );
		$by_id = array_column( $active, null, 'id' );
		if ( count( $active ) < 2 || ! isset( $by_id[$participant_id] ) || $by_id[$participant_id]['ticket_type_code'] !== $row['waitlist_partial_type'] ) throw new RuntimeException( 'Partecipante non compatibile con la proposta.' );
		$items = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$items_table} WHERE registration_id=%d ORDER BY id FOR UPDATE", $parent_id ), ARRAY_A );
		if ( $wpdb->last_error ) throw new RuntimeException( 'Quote della coppia non disponibili.' );
		$by_type = array_column( $items, null, 'ticket_type_code' );
		$ticket = $by_type[$row['waitlist_partial_type']] ?? null;
		if ( ! $ticket || (int) $ticket['quantity'] < 1 ) throw new RuntimeException( 'Tipologia non disponibile.' );
		$totals = MI_Payment_People::quote_totals( $row, $people, $items );
		if ( array_sum( $totals ) !== (int) $row['total_cents'] ) throw new RuntimeException( 'Quote della prenotazione incoerenti.' );
		$shares = MI_Payment_People::common_shares( $row, $people );
		$adjustments = json_decode( $row['quote_adjustments_json'] ?? '{}', true ) ?: array();
		// I servizi di prenotazione restano una sola volta sul documento originario.
		// Due rettifiche opposte mantengono la quota concordata per ciascuna persona.
		$share = $shares[$participant_id];
		$child = $row;
		unset( $child['id'] );
		$child['order_code'] = self::generate_order_code( $row['event_id'], get_the_title( $row['event_id'] ) );
		$child['idempotency_key'] = bin2hex( random_bytes( 16 ) );
		$child['total_qty'] = 1;
		$child['total_cents'] = $totals[$participant_id];
		$child['order_options_json'] = '[]';
		$child['common_allocations_json'] = null;
		$child['quote_adjustments_json'] = wp_json_encode( array( $participant_id => $share + ( $adjustments[$participant_id] ?? 0 ) ) );
		$child['waitlist_partial_type'] = null;
		$child['waitlist_partial_participant_id'] = null;
		$child['waitlist_partial_attempts_json'] = null;
		$child['waitlist_offer_token_hash'] = null;
		$child['waitlist_offer_expires_at'] = null;
		$child['expires_at'] = null;
		$child['capacity_released_at'] = null;
		$child['workspace_revision'] = 0;
		$child['workspace_status'] = 'PENDING';
		$child['created_at'] = $now;
		if ( false === $wpdb->insert( $registrations, $child ) ) throw new RuntimeException( 'Iscrizione individuale non creata.' );
		$child['id'] = (int) $wpdb->insert_id;
		$child_ticket = $ticket;
		unset( $child_ticket['id'] );
		$child_ticket['quantity'] = 1;
		$child_ticket['registration_id'] = $child['id'];
		if ( false === $wpdb->insert( $items_table, $child_ticket ) ) throw new RuntimeException( 'Quota individuale non creata.' );
		$parent_active_by_type = array();
		foreach ( $people as $person ) {
			if ( (int) $person['id'] === $participant_id || 'ACTIVE' !== $person['status'] ) continue;
			$type = (string) $person['ticket_type_code'];
			$parent_active_by_type[$type] = (int) ( $parent_active_by_type[$type] ?? 0 ) + 1;
		}
		foreach ( $items as $parent_item ) {
			$remaining_quantity = (int) ( $parent_active_by_type[$parent_item['ticket_type_code']] ?? 0 );
			if ( false === $wpdb->update( $items_table, array( 'quantity' => $remaining_quantity ), array( 'id' => (int) $parent_item['id'] ) ) ) throw new RuntimeException( 'Quantità della posizione residua non aggiornata.' );
		}
		if ( 1 !== $wpdb->update( $participants, array( 'registration_id' => $child['id'], 'ticket_index' => 1 ), array( 'id' => $participant_id, 'registration_id' => $parent_id ) ) ) throw new RuntimeException( 'Partecipazione individuale non trasferita.' );
		if ( false === $wpdb->update( $wpdb->prefix . 'mi_travel', array( 'registration_id' => $child['id'] ), array( 'participant_id' => $participant_id, 'registration_id' => $parent_id ) ) ) throw new RuntimeException( 'Passaggio non aggiornato.' );
		// Le quote degli annullati restano sul documento originario. Redistribuisce il
		// costo comune tra le righe rimaste e compensa le differenze con rettifiche.
		$parent_people = array_values( array_filter( $people, static function ( $person ) use ( $participant_id ) { return (int) $person['id'] !== (int) $participant_id; } ) );
		$parent_registration = $row;
		$parent_registration['common_allocations_json'] = null;
		$parent_shares = MI_Payment_People::common_shares( $parent_registration, $parent_people );
		$parent_adjustments = array();
		foreach ( $parent_people as $person ) {
			$id = (int) $person['id'];
			$parent_adjustments[$id] = (int) ( $adjustments[$id] ?? 0 ) + (int) ( $shares[$id] ?? 0 ) - (int) ( $parent_shares[$id] ?? 0 );
		}
		$parent_active_qty = count( array_filter( $parent_people, static function ( $person ) { return 'ACTIVE' === ( $person['status'] ?? '' ); } ) );
		if ( $parent_active_qty < 1 ) throw new RuntimeException( 'La prenotazione residua non contiene partecipanti attivi.' );
		$parent = array(
			'status' => 'WAITLISTED', 'total_qty' => $parent_active_qty, 'total_cents' => array_sum( array_diff_key( $totals, array( $participant_id => true ) ) ),
			'initial_due_cents' => 0, 'balance_cents' => 0, 'waitlist_partial_type' => null, 'waitlist_partial_participant_id' => null, 'waitlist_offer_token_hash' => null,
			'waitlist_offer_expires_at' => null, 'expires_at' => null, 'common_allocations_json' => wp_json_encode( $parent_shares ),
			'quote_adjustments_json' => wp_json_encode( $parent_adjustments ),
		);
		if ( 1 !== $wpdb->update( $registrations, $parent, array( 'id' => $parent_id, 'status' => 'WAITLIST_OFFERED' ) ) ) throw new RuntimeException( 'Posizione in lista non conservata.' );
		self::refresh_split_registration_snapshot_locked( $parent_id, 'WAITLISTED' );
		if ( ! self::append_registration_event( $parent_id, 'WAITLIST_SPLIT', 'WAITLIST_OFFERED', 'WAITLISTED', 'PUBLIC_LINK', array( 'participant_id' => $participant_id, 'accepted_registration_id' => $child['id'] ) ) ) throw new RuntimeException( 'Separazione non registrata.' );
		self::mark_workspace_changed_locked( $parent_id );
		return $child;
	}

	/** Ricostruisce l'istantanea autorevole dopo che una proposta ha separato una coppia. */
	private static function refresh_split_registration_snapshot_locked( $registration_id, $status = null, $economic = null ) {
		global $wpdb;
		$registrations = $wpdb->prefix . 'mi_registrations';
		$registration = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$registrations} WHERE id=%d FOR UPDATE", absint( $registration_id ) ), ARRAY_A );
		if ( ! $registration || $wpdb->last_error ) throw new RuntimeException( 'Prenotazione separata non disponibile.' );
		$original = json_decode( (string) $registration['snapshot_json'], true );
		if ( ! is_array( $original ) || ! is_array( $original['event'] ?? null ) ) throw new RuntimeException( 'Istantanea della prenotazione separata non valida.' );
		$people = $wpdb->get_results( $wpdb->prepare( "SELECT id,ticket_type_code,ticket_index,first_name,last_name,extra_json,options_json,status FROM {$wpdb->prefix}mi_participants WHERE registration_id=%d ORDER BY id FOR UPDATE", $registration_id ), ARRAY_A );
		$items = $wpdb->get_results( $wpdb->prepare( "SELECT ticket_type_code,ticket_type_name,quantity,unit_price_cents FROM {$wpdb->prefix}mi_registration_items WHERE registration_id=%d ORDER BY id FOR UPDATE", $registration_id ), ARRAY_A );
		$active_people = array_values( array_filter( (array) $people, static function ( $person ) { return 'ACTIVE' === ( $person['status'] ?? '' ); } ) );
		if ( $wpdb->last_error || ! is_array( $people ) || ! is_array( $items ) || ! $active_people || ! $items ) throw new RuntimeException( 'Partecipanti o quote della prenotazione separata non disponibili.' );
		$participant_snapshot = array_map( static function ( $person ) {
			$fields = json_decode( (string) $person['extra_json'], true );
			$options = json_decode( (string) $person['options_json'], true );
			return array( 'ticket_type_code' => $person['ticket_type_code'], 'ticket_index' => (int) $person['ticket_index'], 'first_name' => $person['first_name'], 'last_name' => $person['last_name'], 'fields' => is_array( $fields ) ? $fields : array(), 'options' => is_array( $options ) ? $options : array() );
		}, $active_people );
		$selection_items = array_values( array_filter( array_map( static function ( $item ) {
			return array( 'code' => $item['ticket_type_code'], 'name' => $item['ticket_type_name'], 'quantity' => (int) $item['quantity'], 'unit_price_cents' => (int) $item['unit_price_cents'] );
		}, $items ), static function ( $item ) { return $item['quantity'] > 0; } ) );
		$quantity = array_sum( array_column( $selection_items, 'quantity' ) );
		if ( $quantity !== count( $participant_snapshot ) ) throw new RuntimeException( 'Quantità e partecipanti della prenotazione separata non coincidono.' );
		$totals = MI_Payment_People::quote_totals( $registration, $people, $items );
		$total_cents = array_sum( $totals );
		$status = $status ?: $registration['status'];
		$event = $original['event'];
		$economic = is_array( $economic ) ? $economic : self::riepilogo_economico( $event, $total_cents, $status, $quantity, array_values( $totals ) );
		$buyer = array( 'first_name' => $registration['buyer_first_name'], 'last_name' => $registration['buyer_last_name'], 'email' => $registration['buyer_email'], 'phone' => $registration['buyer_phone'] );
		$privacy = (array) ( $original['consents']['privacy'] ?? array() );
		$marketing = (array) ( $original['consents']['marketing'] ?? array() );
		$accepted_at = $registration['privacy_accepted_at'] ?: ( $privacy['accepted_at'] ?? $registration['created_at'] );
		$marketing_accepted = ! empty( $registration['marketing_accepted_at'] ) || ! empty( $marketing['accepted'] );
		$snapshot = self::build_order_snapshot( $event, array( 'items' => $selection_items, 'quantity' => $quantity ), $participant_snapshot, json_decode( (string) $registration['order_options_json'], true ) ?: array(), $buyer, $economic, $status, $accepted_at, $marketing_accepted, (string) $registration['special_requests'] );
		if ( ! empty( $original['request_hash'] ) ) $snapshot['request_hash'] = $original['request_hash'];
		if ( array_key_exists( 'waitlist_accepted', $original ) ) $snapshot['waitlist_accepted'] = $original['waitlist_accepted'];
		if ( array_key_exists( 'group_choice', $marketing ) ) $snapshot['consents']['marketing']['group_choice'] = $marketing['group_choice'];
		foreach ( array( 'text', 'text_sha256' ) as $consent_key ) if ( array_key_exists( $consent_key, $marketing ) ) $snapshot['consents']['marketing'][ $consent_key ] = $marketing[ $consent_key ];
		$snapshot_json = wp_json_encode( $snapshot );
		if ( false === $snapshot_json ) throw new RuntimeException( 'Istantanea aggiornata non serializzabile.' );
		if ( false === $wpdb->update( $registrations, array( 'snapshot_json' => $snapshot_json ), array( 'id' => $registration_id ), array( '%s' ), array( '%d' ) ) ) throw new RuntimeException( 'Istantanea aggiornata non salvata.' );
	}

	private static function queue_waitlist_acceptance_email_locked( $row, $event, $economic, $target, $items, $outbox, $participants, $now ) {
		global $wpdb;
		$email_items = array();
		foreach ( $items as $item ) foreach ( $event['ticket_types'] as $ticket ) if ( $ticket['code'] === $item['ticket_type_code'] ) { $email_items[] = array( 'name' => $ticket['name'], 'quantity' => $item['quantity'] ); break; }
		$values = MI_Modello_Email::valori_ordine( $event, $row['order_code'], 'PENDING_PAYMENT' === $target ? 'Da pagare' : ( 'TRAVEL_PENDING' === $target ? 'In attesa di passaggio' : 'Confermata' ), array_sum( array_map( 'intval', wp_list_pluck( $items, 'quantity' ) ) ), trim( $row['buyer_first_name'] . ' ' . $row['buyer_last_name'] ), $economic, $email_items, $row['buyer_first_name'] );
		$management = array();
		foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT id,first_name,last_name FROM {$participants} WHERE registration_id=%d AND status='ACTIVE' ORDER BY id", $row['id'] ), ARRAY_A ) as $participant ) {
			$cancel_token = bin2hex( random_bytes( 32 ) );
			if ( false === $wpdb->update( $participants, array( 'cancellation_token_hash' => hash( 'sha256', $cancel_token ) ), array( 'id' => (int) $participant['id'] ), array( '%s' ), array( '%d' ) ) ) throw new RuntimeException( 'Gestione partecipante non preparata.' );
			$management[] = array( 'participant_id' => (int) $participant['id'], 'name' => trim( $participant['first_name'] . ' ' . $participant['last_name'] ), 'url' => MI_Portal::participant_cancel_url( (int) $participant['id'], $cancel_token ) );
		}
		$values['_participant_management'] = $management;
		$snapshot = 'TRAVEL_PENDING' === $target ? MI_Travel::pending_email( (int) $row['event_id'], $management, $row['order_code'], $economic ) : MI_Modello_Email::crea_istantanea( (int) $row['event_id'], $values );
		if ( class_exists( 'MI_Travel' ) ) $snapshot = MI_Travel::booking_cards( $snapshot, $event, (int) $row['id'] );
		if ( 'TRAVEL_PENDING' !== $target && in_array( $economic['mode'] ?? '', array( 'FULL_PAYMENT', 'DEPOSIT_BALANCE' ), true ) && (int) ( $economic['total_cents'] ?? 0 ) > 0 ) {
			$snapshot['status_url'] = MI_Portal::status_url( (int) $row['id'], $row['order_code'], $row['buyer_email'] );
		}
		$status = MI_Spedizione_Email::stato_nuova_email( $snapshot );
		$payload_json = wp_json_encode( array( 'event_title' => $event['title'], 'order_code' => $row['order_code'], 'status' => $target, 'email_preview' => $snapshot ) );
		if ( false === $payload_json || false === $wpdb->insert( $outbox, array( 'registration_id' => $row['id'], 'recipient' => $row['buyer_email'], 'template_type' => 'WAITLIST_ACCEPTED', 'payload_json' => $payload_json, 'status' => $status, 'created_at' => $now ), array( '%d', '%s', '%s', '%s', '%s', '%s' ) ) ) throw new RuntimeException( 'Email di conferma non accodata.' );
	}

	public static function expire_due_waitlist_offers() {
		global $wpdb;
		$now = current_time( 'mysql', true );
		$now_timestamp = strtotime( $now . ' UTC' );
		// La scadenza comune può anticipare quella individuale: visita anche le pagine successive.
		$cursor = absint( get_option( 'mi_waitlist_expiry_cursor', 0 ) );
		$offers = $wpdb->get_results( $wpdb->prepare( "SELECT id,event_id,economic_mode,waitlist_offer_expires_at FROM {$wpdb->prefix}mi_registrations WHERE status='WAITLIST_OFFERED' AND id>%d ORDER BY id LIMIT 200", $cursor ), ARRAY_A );
		if ( $wpdb->last_error ) return;
		foreach ( $offers as $offer ) {
			$offer_expires = ! empty( $offer['waitlist_offer_expires_at'] ) ? strtotime( $offer['waitlist_offer_expires_at'] . ' UTC' ) : false;
			$common_deadline = self::common_payment_deadline_timestamp( array( 'payment_deadline_at' => get_post_meta( (int) $offer['event_id'], '_mi_payment_deadline_at', true ) ) );
			if ( false === $common_deadline && ! in_array( $offer['economic_mode'], array( 'FULL_PAYMENT', 'DEPOSIT_BALANCE' ), true ) ) $common_deadline = null;
			if ( false === $common_deadline ) continue;
			elseif ( null !== $common_deadline && ( false === $offer_expires || $common_deadline < $offer_expires ) ) $offer_expires = $common_deadline;
			elseif ( false === $offer_expires ) $offer_expires = $now_timestamp;
			$start = self::event_start_timestamp( $offer['event_id'] );
			if ( $start ) $offer_expires = min( $start, $offer_expires );
			if ( $offer_expires && $now_timestamp && $offer_expires <= $now_timestamp ) {
				try { self::respond_waitlist_offer( (int) $offer['id'], '', 'EXPIRE', true ); }
				finally { if ( class_exists( 'MI_Event_Deletion' ) ) MI_Event_Deletion::release( (int) $offer['event_id'] ); }
			}
		}
		update_option( 'mi_waitlist_expiry_cursor', count( $offers ) === 200 ? (int) end( $offers )['id'] : 0, false );
	}

	public static function promote_available_places( $event_id, $allow_partial = true, $reset_partial_attempts = false ) {
		global $wpdb;
		$waiting = $wpdb->get_var( $wpdb->prepare( "SELECT waitlisted_count FROM {$wpdb->prefix}mi_event_counters WHERE event_id=%d", $event_id ) );
		if ( $wpdb->last_error ) throw new RuntimeException( 'Lista di attesa non disponibile.' );
		if ( ! $waiting ) return;
		if ( false === $wpdb->query( 'START TRANSACTION' ) ) throw new RuntimeException( 'Transazione non disponibile.' );
		try {
			if ( class_exists( 'MI_Management_Service' ) ) MI_Management_Service::lock_room_event( $event_id );
			$promoted = self::promote_waitlisted_locked( $event_id, current_time( 'mysql', true ), $allow_partial, $reset_partial_attempts );
			if ( false === $wpdb->query( $promoted || $reset_partial_attempts ? 'COMMIT' : 'ROLLBACK' ) ) throw new RuntimeException( 'Proposte non confermate.' );
		} catch ( Throwable $error ) {
			$wpdb->query( 'ROLLBACK' );
			throw $error;
		}
		foreach ( $promoted as $id ) self::accoda_sincronizzazione_workspace( $id, 'PENDING' );
		if ( $promoted ) self::schedule_email_safely();
	}

	/** Una promozione fallita non annulla una cancellazione o una scadenza già confermata. */
	private static function promote_waitlisted_after_commit( $event_id, $reset_partial_attempts = true ) {
		$event_id = absint( $event_id );
		if ( ! $event_id ) return;
		$reset_option = 'mi_promote_reset_partial_attempts_' . $event_id;
		if ( $reset_partial_attempts ) update_option( $reset_option, 1, false );
		$reset_partial_attempts = $reset_partial_attempts || (bool) get_option( $reset_option, false );
		try {
			self::promote_available_places( $event_id, true, $reset_partial_attempts );
			delete_option( $reset_option );
			delete_option( 'mi_promote_failures_' . $event_id );
			delete_option( 'mi_promote_last_error_' . $event_id );
		} catch ( Throwable $error ) {
			update_option( 'mi_promote_last_error_' . $event_id, sanitize_text_field( $error->getMessage() ), false );
			try {
				if ( ! wp_next_scheduled( 'mi_promote_available_places', array( $event_id ) ) ) {
					wp_schedule_single_event( time() + MINUTE_IN_SECONDS, 'mi_promote_available_places', array( $event_id ) );
				}
			} catch ( Throwable $retry_error ) {
				error_log( 'MODULO ISCRIZIONI: promozione lista d’attesa non pianificata per l’evento ' . $event_id . '.' );
			}
		}
	}

	private static function event_start_timestamp( $event_id ) {
		$start = get_post_meta( $event_id, '_mi_event_starts_at', true );
		return $start ? MI_Travel::local_timestamp( $start ) : null;
	}

	private static function promote_waitlisted_locked( $event_id, $now, $allow_partial = true, $reset_partial_attempts = false ) {
		if ( get_post_meta( $event_id, '_mi_event_cancellation_job', true ) || get_post_meta( $event_id, '_mi_event_cancelled_at', true ) ) return array();
		global $wpdb;
		$registrations = $wpdb->prefix . 'mi_registrations';
		$participants = $wpdb->prefix . 'mi_participants';
		$counters = $wpdb->prefix . 'mi_event_counters';
		$ticket_counters = $wpdb->prefix . 'mi_ticket_counters';
		$outbox = $wpdb->prefix . 'mi_email_outbox';
		$event = self::public_event( $event_id, 'publish' !== get_post_status( $event_id ) );
		if ( is_wp_error( $event ) || empty( $event['waitlist_enabled'] ) ) return array();
		$start = self::event_start_timestamp( $event_id );
		if ( $start && $start <= time() ) return array();
		$common_deadline_timestamp = self::common_payment_deadline_timestamp( $event );
		if ( false === $common_deadline_timestamp && ! in_array( $event['economic_mode'] ?? '', array( 'FULL_PAYMENT', 'DEPOSIT_BALANCE' ), true ) ) $common_deadline_timestamp = null;
		if ( false === $common_deadline_timestamp ) throw new RuntimeException( 'Scadenza comune del pagamento non valida.' );
		$now_timestamp = strtotime( $now . ' UTC' );
		if ( null !== $common_deadline_timestamp && ( false === $now_timestamp || $common_deadline_timestamp <= $now_timestamp ) ) return array();
		$counter = $wpdb->get_row( $wpdb->prepare( "SELECT confirmed_count, waitlisted_count FROM {$counters} WHERE event_id = %d FOR UPDATE", $event_id ), ARRAY_A );
		if ( $wpdb->last_error ) throw new RuntimeException( 'Contatore evento non disponibile.' );
		if ( ! $counter ) return array();
		if ( $reset_partial_attempts && false === $wpdb->query( $wpdb->prepare( "UPDATE {$registrations} SET waitlist_partial_attempts_json=NULL WHERE event_id=%d AND status='WAITLISTED' AND waitlist_partial_attempts_json IS NOT NULL", $event_id ) ) ) throw new RuntimeException( 'Nuova tornata della lista d’attesa non registrata.' );
		$type_limits = array();
		foreach ( $event['ticket_types'] as $ticket ) $type_limits[ $ticket['code'] ] = absint( $ticket['capacity'] ?? 0 );
		$type_counts = array();
		foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT ticket_type_code, confirmed_count, waitlisted_count FROM {$ticket_counters} WHERE event_id = %d ORDER BY ticket_type_code FOR UPDATE", $event_id ), ARRAY_A ) as $row ) $type_counts[ $row['ticket_type_code'] ] = $row;
		if ( $wpdb->last_error ) throw new RuntimeException( 'Contatori tipologia non disponibili.' );
		$candidates = $wpdb->get_results( $wpdb->prepare( "SELECT id, total_qty, total_cents, buyer_first_name, buyer_last_name, buyer_email, order_code, waitlist_together, waitlist_partial_attempts_json FROM {$registrations} WHERE event_id = %d AND status = 'WAITLISTED' AND buyer_email <> '' AND capacity_released_at IS NULL ORDER BY created_at, id FOR UPDATE", $event_id ), ARRAY_A );
		if ( $wpdb->last_error ) throw new RuntimeException( 'Lista d’attesa non disponibile.' );
		$promoted = array();
		foreach ( $candidates as $candidate ) {
			$items = $wpdb->get_results( $wpdb->prepare( "SELECT ticket_type_code, COUNT(*) quantity FROM {$participants} WHERE registration_id = %d AND status = 'ACTIVE' GROUP BY ticket_type_code ORDER BY ticket_type_code", $candidate['id'] ), ARRAY_A );
			if ( $wpdb->last_error ) throw new RuntimeException( 'Partecipanti in attesa non disponibili.' );
			$active_qty = array_sum( array_map( 'intval', wp_list_pluck( $items, 'quantity' ) ) );
			$remaining = (int) $event['capacity'] - (int) $counter['confirmed_count'];
			if ( $remaining <= 0 ) break;
			if ( ! $active_qty ) continue;
			$fits = $active_qty <= $remaining;
			$available_types = array();
			foreach ( $items as $item ) {
				$limit = (int) ( $type_limits[ $item['ticket_type_code'] ] ?? 0 );
				$current = (int) ( $type_counts[ $item['ticket_type_code'] ]['confirmed_count'] ?? 0 );
				if ( ! $limit || $current < $limit ) $available_types[] = $item['ticket_type_code'];
				if ( $limit && $current + (int) $item['quantity'] > $limit ) $fits = false;
			}
			$partial_type = null;
			$partial_participant_id = 0;
			$requested_qty = $active_qty;
			$partial_attempts = json_decode( (string) ( $candidate['waitlist_partial_attempts_json'] ?? '' ), true );
			$partial_attempts = array_values( array_unique( array_map( 'absint', is_array( $partial_attempts ) ? $partial_attempts : array() ) ) );
			if ( ! $fits ) {
				if ( ! $allow_partial || $active_qty < 2 || ! empty( $candidate['waitlist_together'] ) || ! $available_types ) continue;
				$offerable_types = array_fill_keys( $available_types, true );
				$people = $wpdb->get_results( $wpdb->prepare( "SELECT id,first_name,last_name,ticket_type_code FROM {$participants} WHERE registration_id=%d AND status='ACTIVE' ORDER BY id FOR UPDATE", $candidate['id'] ), ARRAY_A );
				if ( $wpdb->last_error ) throw new RuntimeException( 'Persone della prenotazione in attesa non disponibili.' );
				foreach ( $people as $person ) {
					if ( isset( $offerable_types[ $person['ticket_type_code'] ] ) && ! in_array( (int) $person['id'], $partial_attempts, true ) ) {
						$partial_type = (string) $person['ticket_type_code'];
						$partial_participant_id = (int) $person['id'];
						$partial_attempts[] = $partial_participant_id;
						break;
					}
				}
				if ( ! $partial_participant_id ) continue;
				$active_qty = 1;
				$items = array( array( 'ticket_type_code' => $partial_type, 'quantity' => 1 ) );
			}
			$offer_token = bin2hex( random_bytes( 32 ) );
			$base = DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', $now, new DateTimeZone( 'UTC' ) );
			if ( ! $base ) throw new RuntimeException( 'Scadenza proposta non calcolabile.' );
			$offer_hours = self::waitlist_offer_hours( $event, $base->getTimestamp() );
			$offer_expires_timestamp = $base->getTimestamp() + $offer_hours * HOUR_IN_SECONDS;
			if ( $start ) $offer_expires_timestamp = min( $start, $offer_expires_timestamp );
			if ( null !== $common_deadline_timestamp ) $offer_expires_timestamp = min( $offer_expires_timestamp, $common_deadline_timestamp );
			if ( $offer_expires_timestamp <= $base->getTimestamp() ) continue;
			$offer_expires = gmdate( 'Y-m-d H:i:s', $offer_expires_timestamp );
			$offer_changes = array( 'status' => 'WAITLIST_OFFERED', 'waitlist_offer_token_hash' => hash( 'sha256', $offer_token ), 'waitlist_offered_at' => $now, 'waitlist_offer_expires_at' => $offer_expires, 'expires_at' => $offer_expires, 'payment_deadline_at' => null, 'workspace_status' => 'PENDING', 'workspace_last_error' => 'waitlist_offer_created', 'waitlist_partial_type' => $partial_type, 'waitlist_partial_participant_id' => $partial_participant_id ?: null );
			if ( $partial_participant_id ) $offer_changes['waitlist_partial_attempts_json'] = wp_json_encode( $partial_attempts );
			$updated_offer = $wpdb->update( $registrations, $offer_changes, array( 'id' => $candidate['id'], 'status' => 'WAITLISTED' ) );
			if ( 1 !== $updated_offer ) throw new RuntimeException( 'Proposta lista d’attesa non salvata.' );
			self::mark_workspace_changed_locked( (int) $candidate['id'] );
			if ( false === $wpdb->query( $wpdb->prepare( "UPDATE {$counters} SET waitlisted_count = IF(waitlisted_count >= %d, waitlisted_count - %d, 0), confirmed_count = confirmed_count + %d, updated_at = %s WHERE event_id = %d", $active_qty, $active_qty, $active_qty, $now, $event_id ) ) ) throw new RuntimeException( 'Contatore evento non aggiornato.' );
			$counter['confirmed_count'] += $active_qty;
			foreach ( $items as $item ) {
				if ( false === $wpdb->query( $wpdb->prepare( "UPDATE {$ticket_counters} SET waitlisted_count = IF(waitlisted_count >= %d, waitlisted_count - %d, 0), confirmed_count = confirmed_count + %d, updated_at = %s WHERE event_id = %d AND ticket_type_code = %s", $item['quantity'], $item['quantity'], $item['quantity'], $now, $event_id, $item['ticket_type_code'] ) ) ) throw new RuntimeException( 'Contatore tipologia non aggiornato.' );
				$type_counts[ $item['ticket_type_code'] ]['confirmed_count'] = (int) ( $type_counts[ $item['ticket_type_code'] ]['confirmed_count'] ?? 0 ) + (int) $item['quantity'];
			}
			if ( ! self::append_registration_event( (int) $candidate['id'], 'WAITLIST_OFFERED', 'WAITLISTED', 'WAITLIST_OFFERED', 'SYSTEM', array( 'expires_at' => $offer_expires ) ) ) throw new RuntimeException( 'Audit proposta non aggiornato.' );
			$email_items = array();
			foreach ( $items as $item ) {
				foreach ( $event['ticket_types'] as $ticket ) {
					if ( $ticket['code'] === $item['ticket_type_code'] ) {
						$email_items[] = array( 'name' => $ticket['name'], 'quantity' => $item['quantity'] );
						break;
					}
				}
			}
			$economic = self::riepilogo_economico( $event, (int) $candidate['total_cents'], 'WAITLISTED', $active_qty );
			$email_values = MI_Modello_Email::valori_ordine( $event, $candidate['order_code'], 'Posto disponibile: risposta richiesta', $active_qty, $candidate['buyer_first_name'] . ' ' . $candidate['buyer_last_name'], $economic, $email_items, $candidate['buyer_first_name'] );
			$offer_url = MI_Portal::waitlist_offer_url( (int) $candidate['id'], $offer_token );
			$expires_timestamp = DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', $offer_expires, new DateTimeZone( 'UTC' ) )->getTimestamp();
			$expires_label = wp_date( 'j F Y, \\o\\r\\e H:i', $expires_timestamp, wp_timezone() );
			$expires_label = self::waitlist_deadline_label( $expires_label, ( $expires_timestamp - $base->getTimestamp() ) / HOUR_IN_SECONDS );
			$partial_person = null;
			if ( $partial_participant_id ) foreach ( $people as $person ) if ( (int) $person['id'] === $partial_participant_id ) { $partial_person = $person; break; }
			$email_snapshot = $partial_type
				? MI_Modello_Email::crea_offerta_parziale( $event_id, $email_values, $offer_url, $expires_label, $partial_person ? trim( $partial_person['first_name'] . ' ' . $partial_person['last_name'] ) : '', $requested_qty )
				: MI_Modello_Email::crea_istantanea_offerta_lista_attesa( $event_id, $email_values, $offer_url, $expires_label );
			$effective_offer_hours = ( $offer_expires_timestamp - $base->getTimestamp() ) / HOUR_IN_SECONDS;
			$configured_offer_hours = min( 168, max( 1, absint( $event['waitlist_offer_hours'] ?? 48 ) ) );
			if ( $offer_hours < $configured_offer_hours || $effective_offer_hours + ( 1 / 60 ) < $offer_hours ) {
				$remaining_hours = ( $offer_expires_timestamp - $base->getTimestamp() ) / HOUR_IN_SECONDS;
				$email_snapshot = MI_Modello_Email::avviso_coda_rapida( $email_snapshot, $remaining_hours );
			}
			$email_status = MI_Spedizione_Email::stato_nuova_email( $email_snapshot );
			$payload_json = wp_json_encode( array( 'event_title' => $event['title'], 'order_code' => $candidate['order_code'], 'status' => 'WAITLIST_OFFERED', 'email_preview' => $email_snapshot ) );
			if ( false === $payload_json || false === $wpdb->insert( $outbox, array( 'registration_id' => $candidate['id'], 'recipient' => $candidate['buyer_email'], 'template_type' => 'WAITLIST_OFFER', 'payload_json' => $payload_json, 'status' => $email_status, 'created_at' => $now ), array( '%d', '%s', '%s', '%s', '%s', '%s' ) ) ) throw new RuntimeException( 'Email proposta non accodata.' );
			$promoted[] = (int) $candidate['id'];
			// Una sola proposta parziale per tornata: alla risposta o alla scadenza
			// si proverà il componente seguente prima di passare ad altri in lista.
			if ( $partial_participant_id ) break;
		}
		return $promoted;
	}

	public static function sincronizza_iscrizione_workspace( $registration_id ) {
		return self::sync_workspace_safely( absint( $registration_id ) );
	}

	public static function accoda_iscrizione_workspace( $registration_id ) {
		if ( class_exists( 'MI_Event_Deletion' ) ) { $lease = MI_Event_Deletion::enter( MI_Event_Deletion::registration_event( $registration_id ) ); if ( is_wp_error( $lease ) ) return $lease; }
		global $wpdb;
		$registration_id = absint( $registration_id );
		$table = $wpdb->prefix . 'mi_registrations';
		$current_status = $wpdb->get_var( $wpdb->prepare( "SELECT workspace_status FROM {$table} WHERE id = %d", $registration_id ) );
		if ( ! $current_status ) {
			return 'UNAVAILABLE';
		}
		return self::accoda_sincronizzazione_workspace( $registration_id, $current_status );
	}

	/** La coda persistente è autorevole; il cron serve ad avviare l'elaborazione. */
	private static function schedule_email_safely() {
		try {
			MI_Spedizione_Email::tenta_spedizione_immediata();
			MI_Spedizione_Email::pianifica_spedizione();
		} catch ( Throwable $error ) { /* Periodic outbox recovery retries. */ }
	}

	private static function accoda_sincronizzazione_workspace( $registration_id, $current_status ) {
		if ( 'SYNCED' === $current_status ) {
			return 'SYNCED';
		}
		try {
		$registration_id = absint( $registration_id );
		if ( class_exists( 'MI_Event_Projection' ) && class_exists( 'MI_Sheet_Open' ) ) {
			global $wpdb;
			MI_Sheet_Open::enqueue( (int) $wpdb->get_var( $wpdb->prepare( "SELECT event_id FROM {$wpdb->prefix}mi_registrations WHERE id=%d", $registration_id ) ) );
			return 'PENDING';
		}
		if ( $registration_id ) self::schedule_workspace_registration( $registration_id, time() );
		if ( class_exists( 'MI_Sheet_Open' ) ) {
			global $wpdb;
			MI_Sheet_Open::enqueue( (int) $wpdb->get_var( $wpdb->prepare( "SELECT event_id FROM {$wpdb->prefix}mi_registrations WHERE id=%d", $registration_id ) ) );
		}
		} catch ( Throwable $error ) { /* The registration remains PENDING for periodic recovery. */ }
		return 'PENDING';
	}

	/** Mantiene un solo processo per iscrizione e anticipa l'attesa quando cambiano i dati. */
	private static function schedule_workspace_registration( $registration_id, $when ) {
		$args = array( absint( $registration_id ) );
		$when = max( time(), (int) $when );
		$scheduled = wp_next_scheduled( 'mi_sync_workspace_registration', $args );
		if ( $scheduled && $scheduled <= $when + 1 ) return;
		if ( $scheduled ) wp_unschedule_event( $scheduled, 'mi_sync_workspace_registration', $args );
		wp_schedule_single_event( $when, 'mi_sync_workspace_registration', $args );
	}

	private static function sync_workspace_safely( $registration_id ) {
		if ( class_exists( 'MI_Event_Projection' ) && class_exists( 'MI_Sheet_Open' ) ) {
			// Le attività cron già pianificate vengono completate senza reinserirle nella coda.
			return self::sync_workspace( $registration_id );
		}
		static $started = null;
		if ( null === $started ) $started = microtime( true );
		// Un cron può contenere molte richieste arretrate: non concatenare chiamate
		// Google oltre il budget del singolo processo PHP sull'hosting condiviso.
		if ( microtime( true ) - $started > 20 ) {
			self::accoda_sincronizzazione_workspace( $registration_id, 'PENDING' );
			return 'PENDING';
		}
		try {
			$result = self::sync_workspace( $registration_id );
		} catch ( Throwable $sync_error ) {
			$result = 'PENDING';
		}
		if ( 'PENDING' === $result ) {
			global $wpdb;
			$next_attempt = $wpdb->get_var( $wpdb->prepare( "SELECT workspace_next_attempt_at FROM {$wpdb->prefix}mi_registrations WHERE id = %d", $registration_id ) );
			$delay = $next_attempt ? max( 1, strtotime( $next_attempt . ' UTC' ) - time() ) : 30;
			self::schedule_workspace_registration( $registration_id, time() + $delay );
		}
		return $result;
	}

	private static function validate_selection( $event, $raw_tickets ) {
		$allowed = array();
		foreach ( $event['ticket_types'] as $ticket ) {
			$allowed[ $ticket['code'] ] = $ticket;
		}
		$items = array();
		$quantity = 0;
		$total = 0;
		foreach ( (array) $raw_tickets as $code => $raw_quantity ) {
			$code = sanitize_key( $code );
			if ( ! isset( $allowed[ $code ] ) ) {
				return new WP_Error( 'mi_ticket_invalid', 'Tipologia di iscrizione non valida.', array( 'status' => 400 ) );
			}
			if ( ( is_int( $raw_quantity ) && $raw_quantity < 0 ) || ( ! is_int( $raw_quantity ) && ! ( is_string( $raw_quantity ) && preg_match( '/^\d+$/', $raw_quantity ) ) ) ) {
				return new WP_Error( 'mi_ticket_quantity_invalid', 'La quantità deve essere un numero intero.', array( 'status' => 400 ) );
			}
			$item_quantity = absint( $raw_quantity );
			if ( $item_quantity > (int) $allowed[ $code ]['max_per_order'] ) {
				return new WP_Error( 'mi_ticket_limit', 'Quantità superiore al limite per ordine.', array( 'status' => 400 ) );
			}
			if ( $item_quantity > 0 ) {
				$unit_price = 'FIXED' === $event['pricing_mode'] ? max( 0, (int) ( $event['fixed_price_cents'] ?? 0 ) ) : ( 'CALCULATED' === $event['pricing_mode'] ? (int) $allowed[ $code ]['price_cents'] : 0 );
				$items[] = array( 'code' => $code, 'name' => sanitize_text_field( $allowed[ $code ]['name'] ), 'quantity' => $item_quantity, 'unit_price_cents' => $unit_price, 'capacity' => absint( $allowed[ $code ]['capacity'] ?? 0 ) );
				$quantity += $item_quantity;
				$total += $item_quantity * $unit_price;
			}
		}
		if ( $quantity < 1 || $quantity > 20 ) {
			return new WP_Error( 'mi_quantity', 'Seleziona da 1 a 20 partecipanti.', array( 'status' => 400 ) );
		}
		return array( 'items' => $items, 'quantity' => $quantity, 'total_cents' => $total );
	}

	private static function validate_participants( $raw_participants, $selection, $fields, $option_definitions, $extra_scope = 'ONE' ) {
		$expected = (int) $selection['quantity'];
		$extra_scope = 'ALL' === strtoupper( (string) $extra_scope ) ? 'ALL' : 'ONE';
		if ( ! is_array( $raw_participants ) || count( $raw_participants ) !== $expected ) {
			return new WP_Error( 'mi_participants', 'Inserisci nome e cognome di ogni partecipante.', array( 'status' => 400 ) );
		}
		$participants = array();
		$remaining = array();
		$seen_indexes = array();
		foreach ( $selection['items'] as $item ) {
			$remaining[ $item['code'] ] = (int) $item['quantity'];
			$seen_indexes[ $item['code'] ] = array();
		}
		foreach ( array_values( $raw_participants ) as $participant_position => $raw ) {
			if ( ! is_array( $raw ) ) {
				return new WP_Error( 'mi_participant_invalid', 'Controlla i dati dei partecipanti.', array( 'status' => 400 ) );
			}
			$ticket_type_code = sanitize_key( $raw['ticket_type_code'] ?? '' );
			$ticket_index = absint( $raw['ticket_index'] ?? 0 );
			$selected_quantity = isset( $seen_indexes[ $ticket_type_code ] ) ? (int) $remaining[ $ticket_type_code ] + count( $seen_indexes[ $ticket_type_code ] ) : 0;
			if ( empty( $remaining[ $ticket_type_code ] ) || $ticket_index < 1 || $ticket_index > $selected_quantity || isset( $seen_indexes[ $ticket_type_code ][ $ticket_index ] ) ) {
				return new WP_Error( 'mi_participant_ticket_invalid', 'Associazione tra partecipante e tipologia non valida.', array( 'status' => 400 ) );
			}
			$seen_indexes[ $ticket_type_code ][ $ticket_index ] = true;
			$remaining[ $ticket_type_code ]--;
			$first_name = sanitize_text_field( $raw['first_name'] ?? '' );
			$last_name = sanitize_text_field( $raw['last_name'] ?? '' );
			$raw_fields = is_array( $raw['fields'] ?? null ) ? $raw['fields'] : array();
			$raw_options = is_array( $raw['options'] ?? null ) ? $raw['options'] : array();
			$has_extra_data = array_filter( $raw_fields, static function ( $value ) { return '' !== trim( (string) $value ); } ) || array_filter( $raw_options, static function ( $value ) { return (int) $value > 0; } );
			if ( ! $first_name || ! $last_name || mb_strlen( $first_name, 'UTF-8' ) > 80 || mb_strlen( $last_name, 'UTF-8' ) > 80 ) {
				return new WP_Error( 'mi_participant_invalid', 'Controlla i dati dei partecipanti.', array( 'status' => 400 ) );
			}
			$requires_extra_data = 'ALL' === $extra_scope || 0 === $participant_position;
			$validation_fields = array_map( static function ( $field ) use ( $requires_extra_data ) {
				$field['required'] = $requires_extra_data && ! empty( $field['required'] );
				return $field;
			}, $fields );
			$answers = $requires_extra_data || $has_extra_data ? MI_Field_Schema::validate_answers( $raw_fields, $validation_fields ) : array();
			if ( is_wp_error( $answers ) ) {
				return $answers;
			}
			$options = self::validate_options( $raw_options, $option_definitions, 'TICKET' );
			if ( is_wp_error( $options ) ) {
				return $options;
			}
			$accommodation_count = count( array_filter( $options, static function ( $option ) {
				return 0 === strpos( (string) ( $option['code'] ?? '' ), 'alloggio-' ) && ! empty( $option['quantity'] );
			} ) );
			if ( $accommodation_count > 1 ) {
				return new WP_Error( 'mi_accommodation_multiple', 'Scegli un solo tipo di alloggio per partecipante.', array( 'status' => 400 ) );
			}
			$participants[] = array( 'ticket_type_code' => $ticket_type_code, 'ticket_index' => $ticket_index, 'first_name' => $first_name, 'last_name' => $last_name, 'fields' => $answers, 'options' => $options );
		}
		if ( array_sum( $remaining ) !== 0 ) {
			return new WP_Error( 'mi_participant_ticket_invalid', 'Associazione tra partecipanti e tipologie incompleta.', array( 'status' => 400 ) );
		}
		return $participants;
	}

	/** Verifica condivisa per le nuove iscrizioni e le modifiche ai servizi confermate. */
	public static function validate_options( $raw, $definitions, $scope ) {
		$allowed = array();
		foreach ( (array) $definitions as $definition ) {
			if ( strtoupper( (string) ( $definition['scope'] ?? '' ) ) === $scope ) {
				$allowed[ sanitize_key( $definition['code'] ?? '' ) ] = $definition;
			}
		}
		$result = array();
		$choice_groups = array();
		$seen_codes = array();
		foreach ( (array) $raw as $raw_code => $raw_quantity ) {
			$code = sanitize_key( $raw_code );
			if ( isset( $seen_codes[$code] ) ) return new WP_Error( 'mi_option_duplicate', 'Servizio ripetuto nella richiesta.', array( 'status' => 400 ) );
			$seen_codes[$code] = true;
			if ( ! isset( $allowed[ $code ] ) ) {
				return new WP_Error( 'mi_option_invalid', 'Opzione non valida.', array( 'status' => 400 ) );
			}
			if ( ( is_int( $raw_quantity ) && $raw_quantity < 0 ) || ( ! is_int( $raw_quantity ) && ! ( is_string( $raw_quantity ) && preg_match( '/^\d+$/', $raw_quantity ) ) ) ) {
				return new WP_Error( 'mi_option_quantity_invalid', 'Quantità opzione non valida.', array( 'status' => 400 ) );
			}
			$quantity = absint( $raw_quantity );
			if ( $quantity > absint( $allowed[ $code ]['max_quantity'] ?? 1 ) ) {
				return new WP_Error( 'mi_option_limit', 'Quantità opzione superiore al limite.', array( 'status' => 400 ) );
			}
			if ( $quantity ) {
				$group = MI_Option_Rules::choice_group( $allowed[$code] );
				if ( $group && isset( $choice_groups[$group] ) ) return new WP_Error( 'mi_option_alternative', 'Scegli una sola voce per il gruppo ' . $group . '.', array( 'status' => 400 ) );
				if ( $group ) $choice_groups[$group] = true;
				$result[] = array( 'code' => $code, 'name' => sanitize_text_field( $allowed[ $code ]['name'] ), 'quantity' => $quantity, 'unit_price_cents' => max( 0, (int) $allowed[ $code ]['price_cents'] ) );
			}
		}
		return $result;
	}

	private static function options_total( $order_options, $participants ) {
		$total = 0;
		foreach ( (array) $order_options as $option ) {
			$total += (int) $option['quantity'] * (int) $option['unit_price_cents'];
		}
		foreach ( (array) $participants as $participant ) {
			foreach ( (array) $participant['options'] as $option ) {
				$total += (int) $option['quantity'] * (int) $option['unit_price_cents'];
			}
		}
		return max( 0, $total );
	}

	private static function registration_expiry( $event, $status, $now ) {
		if ( 'PENDING_PAYMENT' !== $status || ! in_array( $event['economic_mode'] ?? '', array( 'FULL_PAYMENT', 'DEPOSIT_BALANCE' ), true ) ) {
			return null;
		}
		$deadline = (string) ( $event['payment_deadline_at'] ?? '' );
		if ( $deadline && preg_match( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $deadline ) ) {
			$local = DateTimeImmutable::createFromFormat( 'Y-m-d\TH:i', $deadline, wp_timezone() );
			return $local ? $local->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' ) : null;
		}
		// Se manca una scadenza esplicita, usa il tempo di prenotazione configurato nell'evento.
		$minutes = absint( $event['reservation_minutes'] ?? 0 );
		if ( ! $minutes ) return null;
		$base = DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', $now, new DateTimeZone( 'UTC' ) );
		return $base ? $base->modify( '+' . $minutes . ' minutes' )->format( 'Y-m-d H:i:s' ) : null;
	}

	/** Scadenza comune dei pagamenti dell’evento, convertita dal fuso locale a UTC. Null indica che non è impostata; false che è malformata. */
	private static function common_payment_deadline_timestamp( $event ) {
		$deadline = trim( (string) ( $event['payment_deadline_at'] ?? '' ) );
		if ( '' === $deadline ) return null;
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $deadline ) ) return false;
		$timezone = function_exists( 'wp_timezone' ) ? wp_timezone() : new DateTimeZone( 'UTC' );
		$local = DateTimeImmutable::createFromFormat( 'Y-m-d\\TH:i', $deadline, $timezone );
		$errors = DateTimeImmutable::getLastErrors();
		if ( ! $local || ( is_array( $errors ) && ( $errors['warning_count'] || $errors['error_count'] ) ) ) return false;
		return $local->setTimezone( new DateTimeZone( 'UTC' ) )->getTimestamp();
	}

	private static function registration_request_hash( $payload ) {
		$canonical = static function ( $value ) use ( &$canonical ) {
			if ( ! is_array( $value ) ) return $value;
			if ( $value && array_keys( $value ) !== range( 0, count( $value ) - 1 ) ) ksort( $value, SORT_STRING );
			return array_map( $canonical, $value );
		};
		$data = array();
		foreach ( array( 'tickets', 'participants', 'travel_booking', 'buyer', 'order_options', 'special_requests', 'privacy_accepted', 'marketing_accepted' ) as $key ) {
			$data[$key] = $payload[$key] ?? ( in_array( $key, array( 'privacy_accepted', 'marketing_accepted' ), true ) ? false : ( 'special_requests' === $key ? '' : array() ) );
		}
		return hash( 'sha256', wp_json_encode( $canonical( $data ) ) );
	}
	private static function check_replay_payload( $existing, $payload ) {
		$snapshot = json_decode( (string) ( $existing['snapshot_json'] ?? '' ), true );
		$hash = (string) ( $snapshot['request_hash'] ?? '' );
		if ( '' === $hash ) return new WP_Error( 'mi_idempotency_legacy', 'Questa richiesta risulta già registrata, ma non è possibile verificare automaticamente i dati originari. Contatta la segreteria prima di creare un\'altra iscrizione.', array( 'status' => 409 ) );
		if ( $hash && hash_equals( $hash, self::registration_request_hash( $payload ) ) ) return null;
		return new WP_Error( 'mi_idempotency_conflict', 'Questa richiesta ha già registrato un\'iscrizione. I dati modificati non sono stati salvati: contatta la segreteria per verificare o correggere l\'iscrizione esistente, senza crearne un\'altra.', array( 'status' => 409 ) );
	}

	private static function build_order_snapshot( $event, $selection, $participants, $order_options, $buyer, $economic_summary, $status, $accepted_at, $marketing_accepted, $special_requests = '' ) {
		$relay_keys = MI_Field_Schema::relay_only_keys( $event['participant_fields'] ?? array() );
		$snapshot_participants = array_map( static function ( $participant ) use ( $relay_keys ) {
			$participant['fields'] = array_diff_key( (array) ( $participant['fields'] ?? array() ), array_flip( $relay_keys ) );
			return $participant;
		}, $participants );
		return array(
			'schema_version' => MI_VERSION,
			'event' => $event,
			'status' => $status,
			'buyer' => $buyer,
			'special_requests' => $special_requests,
			'tickets' => $selection['items'],
			'participants' => $snapshot_participants,
			'order_options' => $order_options,
			'economic_summary' => $economic_summary,
			'consents' => array(
				'privacy' => array( 'id' => $event['privacy_consent_id'], 'policy_version' => $event['privacy_policy_version'], 'accepted_at' => $accepted_at ),
				'marketing' => array( 'id' => $event['marketing_consent_id'] ?? '', 'accepted' => (bool) $marketing_accepted, 'accepted_at' => $marketing_accepted ? $accepted_at : null ),
			),
		);
	}

	/** Da chiamare nella transazione che modifica l'iscrizione o i relativi partecipanti. */
	public static function mark_workspace_changed_locked( $registration_id ) {
		global $wpdb;
		$changed = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->prefix}mi_registrations SET workspace_revision=workspace_revision+1,workspace_status='PENDING',workspace_attempts=0,workspace_next_attempt_at=NULL WHERE id=%d", $registration_id ) );
		if ( 1 !== $changed ) throw new RuntimeException( 'Revisione della prenotazione non aggiornata.' );
	}

	public static function append_registration_event( $registration_id, $event_type, $from_status, $to_status, $actor_label, $detail = array(), &$event_record_id = null ) {
		global $wpdb;
		$saved = false !== $wpdb->insert( $wpdb->prefix . 'mi_registration_events', array( 'registration_id' => absint( $registration_id ), 'event_type' => sanitize_key( $event_type ), 'from_status' => sanitize_key( $from_status ), 'to_status' => sanitize_key( $to_status ), 'actor_label' => sanitize_text_field( $actor_label ), 'detail_json' => wp_json_encode( $detail ), 'created_at' => current_time( 'mysql', true ) ), array( '%d', '%s', '%s', '%s', '%s', '%s', '%s' ) );
		$event_record_id = $saved ? (int) $wpdb->insert_id : 0;
		if ( $saved && class_exists( 'MI_Booking_Update_Email' ) ) MI_Booking_Update_Email::enqueue( (int) $registration_id, $event_type, (int) $wpdb->insert_id );
		return $saved;
	}

	private static function validate_buyer( $raw ) {
		if ( ! is_array( $raw ) ) return new WP_Error( 'mi_buyer_invalid', 'Controlla le informazioni di contatto.', array( 'status' => 400 ) );
		$email = trim( (string) ( $raw['email'] ?? '' ) );
		if ( $email && ( ! is_email( $email ) || sanitize_email( $email ) !== $email ) ) return new WP_Error( 'mi_buyer_invalid', 'Controlla le informazioni di contatto.', array( 'status' => 400 ) );
		$buyer = array(
			'first_name' => sanitize_text_field( $raw['first_name'] ?? '' ),
			'last_name'  => sanitize_text_field( $raw['last_name'] ?? '' ),
			'email'      => strtolower( $email ),
			'phone'      => MI_Field_Schema::normalize_phone( $raw['phone'] ?? '' ),
		);
		$phone_digits = preg_replace( '/\D+/', '', $buyer['phone'] );
		if ( ! $buyer['first_name'] || ! $buyer['last_name'] || mb_strlen( $buyer['first_name'] ) > 80 || mb_strlen( $buyer['last_name'] ) > 80 || ( $buyer['email'] && ! is_email( $buyer['email'] ) ) || ! preg_match( '/^\+[1-9][0-9().\s-]{6,30}$/', $buyer['phone'] ) || strlen( $phone_digits ) < 7 || strlen( $phone_digits ) > 15 ) {
			return new WP_Error( 'mi_buyer_invalid', 'Controlla le informazioni di contatto.', array( 'status' => 400 ) );
		}
		return $buyer;
	}

	/** Durata delle nuove proposte: metà a sette giorni, un quarto a tre giorni. */
	/** Durata effettiva fissata quando nasce la proposta, inclusi eventuali limiti comuni. */
	public static function waitlist_deadline_label( $date, $hours ) {
		$date = preg_replace_callback( '/^(\d+\s+)(\p{L})/u', static function ( $match ) { return $match[1] . mb_strtoupper( $match[2] ); }, $date );
		$label = str_replace( '.', ',', (string) max( 0.01, round( $hours, 2 ) ) );
		return $date . ' (' . $label . ( '1' === $label ? ' ora)' : ' ore)' );
	}
	public static function waitlist_offer_hours( $event, $now ) {
		$hours = min( 168, max( 1, absint( $event['waitlist_offer_hours'] ?? 48 ) ) );
		$starts = self::local_datetime( $event['event_starts_at'] ?? '' );
		if ( empty( $event['waitlist_fast'] ) || ! $starts ) return $hours;
		$remaining = $starts->getTimestamp() - $now;
		return $hours / ( $remaining <= 3 * DAY_IN_SECONDS ? 4 : ( $remaining <= 7 * DAY_IN_SECONDS ? 2 : 1 ) );
	}

	private static function local_datetime( $value ) {
		try {
			$date = DateTimeImmutable::createFromFormat( '!Y-m-d\TH:i', (string) $value, wp_timezone() );
			return $date && $date->format( 'Y-m-d\TH:i' ) === (string) $value ? $date : null;
		} catch ( Throwable $error ) {
			return null;
		}
	}

	private static function generate_order_code( $event_id, $title ) {
		global $wpdb;
		$table = $wpdb->prefix . 'mi_booking_codes';
		// Viene chiamata nella transazione di iscrizione dopo aver acquisito il lock dell'evento.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT prefix,sequence FROM {$table} WHERE event_id=%d FOR UPDATE", $event_id ), ARRAY_A );
		if ( $wpdb->last_error ) throw new RuntimeException( 'Codice prenotazione non disponibile.' );
		if ( ! $row ) {
			$words = preg_split( '/[^A-Z]+/', strtoupper( remove_accents( wp_strip_all_tags( $title ) ) ), -1, PREG_SPLIT_NO_EMPTY );
			$base = substr( implode( '', array_map( static function( $word ) { return $word[0]; }, $words ) ), 0, 5 );
			$base = $base ?: 'EV';
			if ( strlen( $base ) === 1 ) $base .= 'E';
			for ( $attempt=0; $attempt<80; $attempt++ ) {
				$prefix = $base;
				if ( $attempt ) for ( $i=0; $i<1+intdiv( $attempt, 26 ); $i++ ) $prefix .= chr( random_int( 65, 90 ) );
				$inserted = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$table} (event_id,prefix,sequence) VALUES (%d,%s,0)", $event_id, $prefix ) );
				if ( false === $inserted ) throw new RuntimeException( 'Sigla evento non disponibile.' );
				if ( $inserted ) { $row = array( 'prefix'=>$prefix, 'sequence'=>0 ); break; }
			}
			if ( ! $row ) throw new RuntimeException( 'Impossibile assegnare una sigla libera.' );
		}
		$next = (int) $row['sequence'] + 1;
		if ( false === $wpdb->query( $wpdb->prepare( "UPDATE {$table} SET sequence=%d WHERE event_id=%d", $next, $event_id ) ) ) throw new RuntimeException( 'Progressivo non disponibile.' );
		return $row['prefix'] . $next;
	}
}

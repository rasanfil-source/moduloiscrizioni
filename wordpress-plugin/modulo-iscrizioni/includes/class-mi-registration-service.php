<?php

defined( 'ABSPATH' ) || exit;
require_once __DIR__ . '/class-mi-payment-history.php';
require_once __DIR__ . '/class-mi-payment-deadline.php';
require_once __DIR__ . '/class-mi-rate-window.php';
require_once __DIR__ . '/class-mi-option-rules.php';
require_once __DIR__ . '/class-mi-payment-people.php';

require_once __DIR__ . '/trait-mi-registration-creation.php';
require_once __DIR__ . '/trait-mi-registration-lifecycle.php';

require_once __DIR__ . '/trait-mi-registration-workspace.php';

final class MI_Registration_Service {
	use MI_Registration_Workspace;
	use MI_Registration_Creation;
	use MI_Registration_Lifecycle;
	/**
	 * Calcola una scadenza UTC quando una posizione torna in attesa di pagamento.
	 * La rettifica non crea una scadenza individuale se l'evento non ne aveva una
	 * comune. Quando la scadenza comune è trascorsa o troppo vicina, concede almeno
	 * la finestra configurata per la rettifica; le offerte della lista d'attesa restano separate.
	 */
	public static function reopened_payment_deadline( array $registration, $now = null ) {
		$now = null === $now ? time() : (int) $now;
		$deadline = self::trim_datetime_input( $registration['payment_deadline_at'] ?? '' );
		$deadline_timestamp = '' === $deadline ? false : strtotime( $deadline . ' UTC' );
		$snapshot = json_decode( (string) ( $registration['snapshot_json'] ?? '' ), true );
		$event_snapshot = is_array( $snapshot ) ? (array) ( $snapshot['event'] ?? array() ) : array();
		$common_deadline = self::trim_datetime_input( $event_snapshot['payment_deadline_at'] ?? '' );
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
	public static function has_payment_deadline_source( array $registration ) {
		$snapshot = json_decode( (string) ( $registration['snapshot_json'] ?? '' ), true );
		$event = is_array( $snapshot ) ? (array) ( $snapshot['event'] ?? array() ) : array();
		if ( self::trim_datetime_input( $event['payment_deadline_at'] ?? '' ) || absint( $event['reservation_minutes'] ?? 0 ) > 0 ) return true;
		if ( empty( $registration['id'] ) ) return false;
		global $wpdb;
		$accepted = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}mi_registration_events WHERE registration_id=%d AND event_type='WAITLIST_ACCEPTED' LIMIT 1", (int) $registration['id'] ) );
		return $wpdb->last_error ? null : (bool) $accepted;
	}

	private static function payment_coverage( array $registration ) {
		global $wpdb;
		$payments = MI_Payment_History::for_registration( $registration['id'] );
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
		if ( $increased && ! wp_next_scheduled( 'mi_promote_available_places', array( $event_id ) ) ) wp_schedule_single_event( time(), 'mi_promote_available_places', array( $event_id ) );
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
			$needs_republish = '1' === (string) get_post_meta( $event_id, '_mi_needs_republish', true );
			if ( ! $revision || $needs_republish ) {
				$revision = self::ensure_published_revision( $event_id, true );
				if ( is_wp_error( $revision ) ) return self::published_revision_unavailable();
			}
			if ( ! $revision ) {
				return self::published_revision_unavailable();
			}
			$revision_config = json_decode( (string) $revision['config_json'], true );
			if ( is_array( $revision_config ) && ( empty( $revision_config['privacy_url'] ) || empty( $revision_config['privacy_policy_version'] ) || empty( $revision_config['privacy_consent_id'] ) ) ) {
				$revision = self::ensure_published_revision( $event_id, true );
				if ( is_wp_error( $revision ) ) return self::published_revision_unavailable();
				$revision_config = $revision ? json_decode( (string) $revision['config_json'], true ) : null;
			}
			if ( ! is_array( $revision_config ) ) {
				return self::published_revision_unavailable();
			}
			if ( ! empty( $revision_config['marketing_enabled'] ) && ! isset( $revision_config['activity_id'] ) ) {
				$revision_config['activity_id'] = absint( get_post_meta( $event_id, '_mi_activity_id', true ) );
				$revision_config['activity'] = get_the_title( $revision_config['activity_id'] );
			}
			$revision_config['options'] = self::visible_options( $revision_config['options'] ?? array(), $revision_config['pricing_mode'] ?? '' );
			$revision_config['revision'] = array( 'id' => (int) $revision['id'], 'number' => (int) $revision['revision_number'], 'hash' => (string) $revision['config_hash'] );
			// I contatori e le modifiche editoriali non cambiano il preventivo.
			$term_keys = array( 'pricing_mode', 'fixed_price_cents', 'economic_mode', 'deposit_mode', 'deposit_percentage', 'deposit_fixed_cents', 'payment_methods', 'payment_deadline_at', 'payment_deadline_full_at', 'payment_deadline_deposit_at', 'payment_deadline_balance_at', 'reservation_minutes', 'ticket_types', 'options' );
			$revision_config['economic_terms'] = hash( 'sha256', wp_json_encode( array_intersect_key( $revision_config, array_flip( $term_keys ) ) ) );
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
			'title'            => get_the_title( $event_id ),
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
			'payment_deadline_full_at' => (string) ( get_post_meta( $event_id, '_mi_full_payment_deadline_at', true ) ?: get_post_meta( $event_id, '_mi_payment_deadline_at', true ) ),
			'payment_deadline_deposit_at' => (string) ( get_post_meta( $event_id, '_mi_deposit_deadline_at', true ) ?: get_post_meta( $event_id, '_mi_payment_deadline_at', true ) ),
			'payment_deadline_balance_at' => (string) get_post_meta( $event_id, '_mi_balance_deadline_at', true ),
			'balance_definition' => (string) get_post_meta( $event_id, '_mi_balance_definition', true ),
			'identifier_display' => in_array( strtoupper( (string) get_post_meta( $event_id, '_mi_identifier_display', true ) ), array( 'NONE', 'TEXT', 'QR', 'BARCODE' ), true ) ? strtoupper( (string) get_post_meta( $event_id, '_mi_identifier_display', true ) ) : 'TEXT',
			'ticket_types'     => array_values( $ticket_types ),
			'options'          => self::visible_options( get_post_meta( $event_id, '_mi_options', true ), get_post_meta( $event_id, '_mi_pricing_mode', true ) ),
			'data_profile'     => $field_configuration['profile'],
			'participant_fields'=> array_merge( MI_Field_Schema::public_fields( $field_configuration ), MI_Field_Schema::sanitize_custom_fields( get_post_meta( $event_id, '_mi_custom_participant_fields', true ) ) ),
			'participant_extra_scope' => 'ALL' === strtoupper( (string) get_post_meta( $event_id, '_mi_participant_extra_scope', true ) ) ? 'ALL' : 'ONE',
			'special_requests_enabled' => '1' === get_post_meta( $event_id, '_mi_special_requests_enabled', true ),
			'completion_url' => esc_url_raw( (string) get_post_meta( $event_id, '_mi_completion_url', true ), array( 'http', 'https' ) ),
			'payment_deadline_at'=> (string) ( get_post_meta( $event_id, '_mi_payment_deadline_at', true ) ?: get_post_meta( $event_id, '_mi_full_payment_deadline_at', true ) ?: get_post_meta( $event_id, '_mi_deposit_deadline_at', true ) ),
			'reservation_minutes'=> min( 10080, absint( get_post_meta( $event_id, '_mi_reservation_minutes', true ) ) ),
			'privacy_url'      => $privacy_url,
			'privacy_policy_version' => $privacy_policy_version,
			'privacy_consent_id' => $privacy_consent_id,
			'marketing_enabled' => '1' === get_post_meta( $event_id, '_mi_marketing_enabled', true ),
			'marketing_consent_id' => (string) get_post_meta( $event_id, '_mi_marketing_consent_id', true ),
		);
		return self::with_availability( $public_event );
	}

	/** In ZERO/FIXED le voci extra-* e le tratte pullman non sono esposte né conteggiate. */
	private static function visible_options( $options, $pricing_mode ) {
		$options = array_values( array_filter( (array) $options, 'is_array' ) );
		if ( ! in_array( strtoupper( (string) $pricing_mode ), array( 'ZERO', 'FIXED' ), true ) ) return $options;
		return array_values( array_filter( $options, static function ( $option ) {
			$code = sanitize_key( $option['code'] ?? '' );
			$is_bus_route = 'pullman' === $code || 0 === strpos( $code, 'pullman-' ) || 'pullman' === sanitize_key( $option['category'] ?? '' );
			return ! $is_bus_route && 0 !== strpos( $code, 'extra-' );
		} ) );
	}

	private static function published_revision_unavailable() {
		return new WP_Error( 'mi_event_revision_unavailable', 'Le iscrizioni sono temporaneamente non disponibili. Riprova tra poco.', array( 'status' => 503 ) );
	}

	private static function with_availability( $event ) {
		$availability = self::availability( $event );
		if ( is_wp_error( $availability ) ) return $availability;
		$event['availability'] = $availability;
		if ( class_exists( 'MI_Room_Availability' ) ) {
			$event['room_availability'] = MI_Room_Availability::public_summary( $event['id'], $event['options'] ?? array() );
		}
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
		$closes = self::local_datetime( self::effective_registration_closing( $event ) );
		$economic_mode = strtoupper( (string) ( $event['economic_mode'] ?? '' ) );
		$payment_deadline_input = self::trim_datetime_input( $event['payment_deadline_at'] ?? '' );
		if ( $payment_deadline_input && in_array( $economic_mode, array( 'FULL_PAYMENT', 'DEPOSIT_BALANCE' ), true ) ) {
			$payment_closes = self::local_datetime( $payment_deadline_input );
			if ( ! $payment_closes ) return 'MISCONFIGURED';
			// Dopo il termine comune non accettiamo nuove iscrizioni. Se la chiusura
			// ordinaria è precedente, resta valida quella più vicina.
			if ( ! $closes || $payment_closes < $closes ) $closes = $payment_closes;
		}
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

	/** Restituisce la chiusura effettiva: quella impostata oppure il termine comune, se precedente. */
	public static function effective_registration_closing( $event ) {
		$closing_input = self::trim_datetime_input( $event['closes_at'] ?? '' );
		$economic_mode = strtoupper( (string) ( $event['economic_mode'] ?? '' ) );
		$payment_deadline_input = self::trim_datetime_input( $event['payment_deadline_at'] ?? '' );
		if ( ! $payment_deadline_input || ! in_array( $economic_mode, array( 'FULL_PAYMENT', 'DEPOSIT_BALANCE' ), true ) ) return $closing_input;
		$closing = self::local_datetime( $closing_input );
		$payment_closes = self::local_datetime( $payment_deadline_input );
		if ( $payment_closes && ( ! $closing || $payment_closes < $closing ) ) return $payment_deadline_input;
		return $closing_input;
	}

	/** Verifica le date nel portale prima di pubblicare o aggiornare un evento utilizzabile. */
	public static function validate_event_dates( $event, $saved_closing = null, $require_payment_deadlines = true ) {
		$state = self::registration_time_state( $event );
		if ( 'MISCONFIGURED' === $state ) return new WP_Error( 'mi_event_dates', 'Inserisci una chiusura valida e successiva all’apertura. L’apertura può restare vuota per aprire subito le iscrizioni.' );
		$starts = self::local_datetime( $event['event_starts_at'] ?? '' );
		if ( ! $starts ) return new WP_Error( 'mi_event_dates', 'Inserisci una data di inizio valida.' );
		$end_valid = self::validate_event_end( $event['event_starts_at'] ?? '', $event['event_ends_at'] ?? '' );
		if ( true !== $end_valid ) return $end_valid;
		$payment_deadlines = self::validate_payment_deadlines( $event, $require_payment_deadlines );
		if ( is_wp_error( $payment_deadlines ) ) return $payment_deadlines;
		if ( 'CLOSED' === $state && $event['closes_at'] !== $saved_closing ) return new WP_Error( 'mi_event_dates', 'La chiusura delle iscrizioni è già trascorsa. Aggiorna le date prima di proseguire.' );
		return true;
	}

	/** Verifica che le scadenze comuni di un evento a pagamento siano valide e non superino l'inizio dell'evento. */
	public static function validate_payment_deadlines( $event, $require_all = true, $previous_dates = null ) {
		$mode = strtoupper( (string) ( $event['economic_mode'] ?? '' ) );
		if ( ! in_array( $mode, array( 'FULL_PAYMENT', 'DEPOSIT_BALANCE' ), true ) ) return true;
		$starts = self::local_datetime( $event['event_starts_at'] ?? '' );
		if ( ! $starts ) return new WP_Error( 'mi_payment_deadline_start', 'Inserisci una data di inizio valida prima di impostare le scadenze di pagamento.' );
		$opens_input = self::trim_datetime_input( $event['opens_at'] ?? '' );
		$opens = '' !== $opens_input ? self::local_datetime( $opens_input ) : null;
		$full_input = self::trim_datetime_input( $event['payment_deadline_full_at'] ?? $event['payment_deadline_at'] ?? '' );
		$deposit_input = self::trim_datetime_input( $event['payment_deadline_deposit_at'] ?? $event['payment_deadline_at'] ?? '' );
		$balance_input = self::trim_datetime_input( $event['payment_deadline_balance_at'] ?? '' );
		$deadlines = array();
		if ( 'FULL_PAYMENT' === $mode ) {
			if ( ! $require_all && '' === $full_input ) return true;
			$full = self::local_datetime( $full_input );
			if ( ! $full ) return new WP_Error( 'mi_payment_deadline_full', 'Indica una scadenza valida per il pagamento dell’intera quota.', 'full_payment_deadline_at' );
			$deadlines['intera quota'] = $full;
		} else {
			if ( ! $require_all && ( '' === $deposit_input || '' === $balance_input ) ) return true;
			$deposit = self::local_datetime( $deposit_input );
			$balance = self::local_datetime( $balance_input );
			if ( ! $deposit || ! $balance ) return new WP_Error( 'mi_payment_deadline_split', 'Indica una scadenza valida per la caparra e una per il saldo.', ! $deposit ? 'deposit_payment_deadline_at' : 'balance_payment_deadline_at' );
			if ( $balance <= $deposit ) return new WP_Error( 'mi_payment_deadline_order', 'La scadenza del saldo deve essere successiva a quella della caparra.', 'balance_payment_deadline_at' );
			$deadlines['caparra'] = $deposit;
			$deadlines['saldo'] = $balance;
		}
		// La pubblicazione da configurazione salvata verifica la finestra, anche per date storiche.
		// In modifica, solo una data già accettata per questo evento può precedere il minuto corrente.
		$keys = array( 'intera quota' => 'full', 'caparra' => 'deposit', 'saldo' => 'balance' );
		$now = null !== $previous_dates ? current_time( 'Y-m-d\TH:i' ) : null;
		foreach ( $deadlines as $label => $deadline ) {
			$key = $keys[ $label ];
			$field = $key . '_payment_deadline_at';
			$value = $deadline->format( 'Y-m-d\TH:i' );
			if ( null !== $now && $value < $now && $value !== $previous_dates[ $key ] ) {
				$messages = array( 'full' => 'La scadenza del pagamento deve essere futura.', 'deposit' => 'La scadenza della caparra deve essere futura.', 'balance' => 'La scadenza del saldo deve essere futura.' );
				return new WP_Error( 'mi_editor_deadline', $messages[ $key ], $field );
			}
			if ( $deadline > $starts ) return new WP_Error( 'mi_payment_deadline_after_event', 'La scadenza per il pagamento della ' . $label . ' deve essere uguale o precedente all’inizio dell’evento.', $field );
			if ( $opens && $deadline <= $opens ) return new WP_Error( 'mi_payment_deadline_before_opening', 'La scadenza di pagamento deve essere successiva all’apertura delle iscrizioni.', $field );
		}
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
		$cloudflare_ip = trim( (string) ( $_SERVER['HTTP_CF_CONNECTING_IP'] ?? '' ) );
		if ( filter_var( $cloudflare_ip, FILTER_VALIDATE_IP ) ) return $cloudflare_ip;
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

	private static function consume_registration_rate_limit( $event_id, $email ) {
		global $wpdb;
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
			try {
				$attempts = absint( get_transient( $transient_key ) );
				if ( $attempts >= (int) $identity[1] ) return new WP_Error( 'mi_rate_limited', 'Troppi tentativi. Riprova più tardi.', array( 'status' => 429 ) );
				set_transient( $transient_key, $attempts + 1, HOUR_IN_SECONDS );
			} finally {
				$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock_name ) );
			}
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

	public static function balance_awaits_definition( $mode, $definition, $balance, $deposit_missing ) {
		return MI_Payment_Deadline::balance_awaits_definition( $mode, $definition, $balance, $deposit_missing );
	}

	public static function expiry_label( $registration_id ) {
		global $wpdb;
		$type = $wpdb->get_var( $wpdb->prepare( "SELECT event_type FROM {$wpdb->prefix}mi_registration_events WHERE registration_id=%d AND to_status='EXPIRED' ORDER BY id DESC LIMIT 1", $registration_id ) );
		$labels = array( 'WAITLIST_OFFER_EXPIRED' => 'Offerta di posto scaduta', 'WAITLIST_EXPIRE' => 'Offerta di posto scaduta', 'EXPIRED' => 'Scaduta per mancato pagamento' );
		return $labels[ strtoupper( (string) $type ) ] ?? 'Scaduta';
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
		$total = $individual['totals_known'] ? $individual['total'] : max( 0, (int) $registration['total_cents'] );
		$balance = $individual['totals_known'] ? $individual['balance'] : max( 0, $total - $paid );
		$deposit_due = $individual['deposit_due'];
		$deposit_missing = $individual['deposit_missing'];
		$managed = in_array( $registration['economic_mode'], array( 'FULL_PAYMENT', 'DEPOSIT_BALANCE' ), true );
		$collectible = $managed && in_array( $registration['status'], array( 'CONFIRMED', 'PENDING_PAYMENT' ), true );
		$split = 'DEPOSIT_BALANCE' === $registration['economic_mode'];
		$definition = $split ? (string) get_post_meta( $registration['event_id'], '_mi_balance_definition', true ) : '';
		$balance_pending = $collectible && self::balance_awaits_definition( $registration['economic_mode'], $definition, $balance, $deposit_missing );
		$amount_unknown = $collectible && $split && null === $deposit_missing;
		$status_labels = array( 'CONFIRMED' => 'Confermata', 'PENDING_PAYMENT' => 'Da pagare', 'TRAVEL_PENDING' => 'In attesa di passaggio', 'WAITLISTED' => 'Lista d’attesa', 'WAITLIST_OFFERED' => 'Posto proposto', 'CANCELLED' => 'Annullata', 'EXPIRED' => 'Scaduta' );
		if ( 'EXPIRED' === $registration['status'] ) $status_labels['EXPIRED'] = self::expiry_label( $registration['id'] );
		if ( 'TRAVEL_PENDING' === $registration['status'] ) $payment_label = 'Nessun pagamento richiesto durante l’attesa del passaggio';
		elseif ( 'WAITLISTED' === $registration['status'] ) $payment_label = 'Nessun pagamento richiesto durante la lista d’attesa';
		elseif ( 'WAITLIST_OFFERED' === $registration['status'] ) $payment_label = 'Nessun pagamento richiesto prima dell’accettazione';
		elseif ( in_array( $registration['status'], array( 'CANCELLED', 'EXPIRED' ), true ) ) $payment_label = 'Prenotazione chiusa: contatta l’organizzazione per eventuali rimborsi';
		elseif ( ! $managed ) $payment_label = 'Pagamento non gestito da questo portale';
		elseif ( $balance_pending ) $payment_label = 'Saldo ancora da determinare';
		elseif ( $amount_unknown ) $payment_label = 'Caparra da verificare con la segreteria';
		elseif ( 0 === $total ) $payment_label = 'Nessun pagamento previsto';
		elseif ( 0 === $balance ) $payment_label = 'Saldo completato';
		elseif ( 'DEPOSIT_BALANCE' === $registration['economic_mode'] && $deposit_due > 0 && 0 === $deposit_missing ) $payment_label = 'Caparra ricevuta, saldo ancora dovuto';
		elseif ( $paid > 0 ) $payment_label = 'Versamento parziale ricevuto';
		else $payment_label = 'DEPOSIT_BALANCE' === $registration['economic_mode'] && $deposit_due > 0 ? 'Caparra ancora da versare' : 'Pagamento ancora da completare';
		return array(
			'event_id'         => (int) $registration['event_id'],
			'buyer_first_name' => (string) $registration['buyer_first_name'],
			'buyer_last_name'  => (string) $registration['buyer_last_name'],
			'order_code'       => (string) $registration['order_code'],
			'event_title'      => get_the_title( (int) $registration['event_id'] ),
			'status'           => $status_labels[ $registration['status'] ] ?? sanitize_text_field( (string) $registration['status'] ),
			'payment_status'   => $payment_label,
			'paid_cents'       => max( 0, $paid ),
			'balance_cents'    => $balance,
			'total_cents'      => $total,
			'collectible'      => $collectible,
			'is_free'          => 0 === $total && ! $balance_pending && ! $amount_unknown,
			'balance_pending'  => $balance_pending,
			'final_balance'    => 'DEFINED' === $definition,
			'amount_unknown'   => $amount_unknown,
			'payment_methods'  => $collectible ? array_values( array_intersect( array( 'BANK_TRANSFER', 'CARD', 'CASH' ), (array) json_decode( (string) $registration['payment_methods_json'], true ) ) ) : array(),
			'payment_deadline' => $balance_pending || $amount_unknown ? '' : MI_Payment_Deadline::next_utc( $registration, $balance, $deposit_missing ),
			'next_payment_cents' => ! $collectible || $balance_pending || $amount_unknown ? 0 : ( $split ? min( $balance, $deposit_missing ?: $balance ) : $balance ),
			'next_payment_stage' => 'DEPOSIT_BALANCE' === $registration['economic_mode'] ? ( $deposit_missing ? 'deposit' : 'balance' ) : 'full',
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

	/** Durata delle nuove proposte: metà a sette giorni, un quarto a tre giorni. */

	private static function trim_datetime_input( $value ) {
		// Trim whitespace without consuming NUL/control bytes that strict parsing must reject.
		return trim( (string) $value, " \t\n\r" );
	}

	private static function local_datetime( $value ) {
		try {
			$date = DateTimeImmutable::createFromFormat( '!Y-m-d\TH:i', (string) $value, wp_timezone() );
			return $date && $date->format( 'Y-m-d\TH:i' ) === (string) $value ? $date : null;
		} catch ( Throwable $error ) {
			return null;
		}
	}


}

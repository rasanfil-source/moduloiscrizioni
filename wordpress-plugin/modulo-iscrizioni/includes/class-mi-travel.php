<?php
defined( 'ABSPATH' ) || exit;
require_once __DIR__ . '/class-mi-email-date.php';


/** Passaggi privati: inventario distinto dai servizi e dal registro degli incassi. */
class MI_Travel {
	const OFFER_SECONDS = 86400;
	const LOST_RIDE_DECISION_SECONDS = 86400;
	public static function offer_seconds( $event_start, $now = null ) {
		$now = null === $now ? time() : (int) $now;
		$start = self::local_timestamp( (string) $event_start );
		return $start && $start > $now && $start - $now <= 3 * DAY_IN_SECONDS ? 12 * HOUR_IN_SECONDS : self::OFFER_SECONDS;
	}
	protected static function event_offer_seconds( $event_id ) {
		return self::offer_seconds( get_post_meta( $event_id, '_mi_event_starts_at', true ) );
	}
	private static $projection = array();
	private static $batched_notices = null;
	public static function boot() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( 'template_redirect', array( __CLASS__, 'route' ), -120 );
		add_action( 'mi_expire_registrations', array( __CLASS__, 'tick' ), 30 );
	}
	public static function create_table() {
		global $wpdb;
		$charset = $wpdb->get_charset_collate();
		dbDelta( "CREATE TABLE {$wpdb->prefix}mi_travel (
			participant_id bigint(20) unsigned NOT NULL,
			registration_id bigint(20) unsigned NOT NULL,
			event_id bigint(20) unsigned NOT NULL,
			mode varchar(16) NOT NULL,
			seats smallint(5) unsigned NOT NULL DEFAULT 0,
			price_cents int(10) unsigned NOT NULL DEFAULT 0,
			origin varchar(180) NOT NULL DEFAULT '',
			departure_at datetime NULL,
			required_ride tinyint(1) NOT NULL DEFAULT 0,
			state varchar(24) NOT NULL DEFAULT 'NONE',
			driver_id bigint(20) unsigned NULL,
			companion_of bigint(20) unsigned NULL,
			offer_expires_at datetime NULL,
			offer_revision bigint(20) unsigned NOT NULL DEFAULT 0,
			decision_deadline_at datetime NULL,
			access_token char(64) NULL,
			legacy_token_allowed tinyint(1) unsigned NOT NULL DEFAULT 1,
			created_at datetime NOT NULL,
			PRIMARY KEY  (participant_id),
			KEY registration_id (registration_id),
			KEY event_queue (event_id,state,created_at),
			KEY driver_seats (driver_id,state,offer_expires_at)
		) ENGINE=InnoDB {$charset};" );
		$columns = $wpdb->get_col( "SHOW COLUMNS FROM {$wpdb->prefix}mi_travel" );
		if ( $wpdb->last_error || array_diff( array( 'access_token', 'legacy_token_allowed', 'companion_of', 'offer_revision' ), (array) $columns ) ) return false;
		// Un'unica finestra di transizione, mai prorogata dagli aggiornamenti successivi.
		add_option( 'mi_travel_legacy_tokens_until', time() + 30 * DAY_IN_SECONDS, '', false );
		return true;
	}
	public static function config( $event_id ) {
		$config = (array) get_post_meta( $event_id, '_mi_travel', true );
		return array( 'enabled' => ! empty( $config['enabled'] ), 'instructions' => (string) ( $config['instructions'] ?? '' ), 'price_mode' => 'DRIVER' === ( $config['price_mode'] ?? '' ) ? 'DRIVER' : 'FIXED', 'price_cents' => max( 0, (int) ( $config['price_cents'] ?? 0 ) ), 'deadline' => (string) ( $config['deadline'] ?? '' ) );
	}
	/** Quattro soli contatori, letti senza caricare nominativi o avviare assegnazioni. */
	/** Istante UTC della prima causa nota di indisponibilità del conducente. */
	private static function unavailable_at_sql( $person, $booking ) {
		$dates = array(
			"CASE WHEN $person.status='CANCELLED' THEN $person.cancelled_at END",
			"$booking.capacity_released_at",
			"CASE WHEN $booking.status='PENDING_PAYMENT' THEN $booking.expires_at WHEN $person.status='EXPIRED' OR $booking.status='EXPIRED' THEN $booking.payment_deadline_at END",
		);
		$latest = "'9999-12-31 23:59:59'";
		$dates = array_map( static function ( $date ) use ( $latest ) { return "COALESCE($date,$latest)"; }, $dates );
		return "NULLIF(LEAST(" . implode( ',', $dates ) . "),$latest)";
	}
	private static function historical_driver( array $row ) {
		return 'DRIVER' === $row['mode'] && self::departed( $row ) && ! empty( $row['unavailable_at'] ) && $row['unavailable_at'] >= $row['departure_at'];
	}
	private static function crew_driver( $row ) {
		return $row && 'DRIVER' === $row['mode'] && ( ( self::admitted( $row ) && ! self::booking_expired( $row ) ) || self::historical_driver( $row ) );
	}
	public static function management_overview( $event_id ) {
		global $wpdb;
		$driver_active = "d.mode='DRIVER' AND d.seats>0 AND dp.status='ACTIVE' AND dr.capacity_released_at IS NULL AND dr.status IN ('CONFIRMED','PENDING_PAYMENT','TRAVEL_PENDING') AND (dr.status<>'PENDING_PAYMENT' OR dr.expires_at IS NULL OR dr.expires_at>%s)";
		$unavailable = self::unavailable_at_sql( 'dp', 'dr' );
		$now = gmdate( 'Y-m-d H:i:s' );
		$row = $wpdb->get_row( $wpdb->prepare(
			"SELECT
				 COALESCE(SUM(CASE WHEN t.mode='NEED' AND (t.state='WAITING' OR (t.state='OFFERED' AND t.offer_expires_at<=%s)) THEN 1 ELSE 0 END),0) waiting,
			 COALESCE(SUM(CASE WHEN t.mode='NEED' AND t.state='ASSIGNED' AND (({$driver_active}) OR (d.mode='DRIVER' AND d.departure_at<=%s AND {$unavailable}>=d.departure_at)) THEN 1 ELSE 0 END),0) assigned,
			 COALESCE(SUM(CASE WHEN t.mode='NEED' AND t.state='OFFERED' AND t.offer_expires_at>%s AND {$driver_active} THEN 1 ELSE 0 END),0) reserved,
				 COALESCE(SUM(CASE WHEN t.mode='DRIVER' AND t.seats>0 AND (r.status<>'PENDING_PAYMENT' OR r.expires_at IS NULL OR r.expires_at>%s) AND t.departure_at>%s THEN GREATEST(0,CAST(t.seats AS SIGNED)-(
			  SELECT COUNT(*) FROM {$wpdb->prefix}mi_travel used
			  JOIN {$wpdb->prefix}mi_participants up ON up.id=used.participant_id AND up.registration_id=used.registration_id
			  JOIN {$wpdb->prefix}mi_registrations ur ON ur.id=used.registration_id AND ur.event_id=used.event_id
			  WHERE used.driver_id=t.participant_id AND used.event_id=t.event_id AND up.status='ACTIVE' AND ur.capacity_released_at IS NULL
				  AND ur.status IN ('CONFIRMED','PENDING_PAYMENT','TRAVEL_PENDING') AND (used.state='ASSIGNED' OR (used.state='OFFERED' AND used.offer_expires_at>%s))
			 )) ELSE 0 END),0) available
			 FROM {$wpdb->prefix}mi_travel t
			 JOIN {$wpdb->prefix}mi_participants p ON p.id=t.participant_id AND p.registration_id=t.registration_id
			 JOIN {$wpdb->prefix}mi_registrations r ON r.id=t.registration_id AND r.event_id=t.event_id
			 LEFT JOIN {$wpdb->prefix}mi_travel d ON d.participant_id=t.driver_id AND d.event_id=t.event_id
			 LEFT JOIN {$wpdb->prefix}mi_participants dp ON dp.id=d.participant_id AND dp.registration_id=d.registration_id
			 LEFT JOIN {$wpdb->prefix}mi_registrations dr ON dr.id=d.registration_id AND dr.event_id=d.event_id
			 WHERE t.event_id=%d AND p.status='ACTIVE' AND r.capacity_released_at IS NULL AND r.status IN ('CONFIRMED','PENDING_PAYMENT','TRAVEL_PENDING')",
				$now, $now, $now, $now, $now, $now, $now, $now, $event_id
		), ARRAY_A );
		self::check();
		if ( ! is_array( $row ) ) throw new RuntimeException( 'Riepilogo passaggi non disponibile.' );
		return array_map( 'intval', $row );
	}

	public static function has_records( $event_id ) {
		global $wpdb;
		$result = $wpdb->get_var( $wpdb->prepare( "SELECT participant_id FROM {$wpdb->prefix}mi_travel WHERE event_id=%d LIMIT 1", $event_id ) ); self::check();
		return (bool) $result;
	}
	public static function projection_fields( $participant_id, $event_id ) {
		global $wpdb;
		if ( ! self::config( $event_id )['enabled'] ) return array();
		if ( ! isset( self::$projection[$event_id] ) ) {
			self::$projection[$event_id] = array_column( self::rows( $event_id ), null, 'participant_id' );
		}
		$row = self::$projection[$event_id][$participant_id] ?? null;
		if ( ! $row || ! self::admitted( $row ) ) return array();
		$driver = self::$projection[$event_id][$row['driver_id'] ?: ( $row['companion_of'] ?? 0 )] ?? array();
		if ( $driver && ! self::crew_driver( $driver ) ) $driver = array();
		if ( ! empty( $row['companion_of'] ) && $driver ) { $row['origin'] = $driver['origin']; $row['departure_at'] = $driver['departure_at']; }
		if ( 'OWN' === $row['mode'] && ! $driver ) {
			$row['origin'] = '';
			$row['departure_at'] = null;
		}
		return array( 'travel_mode' => array( 'OWN' => 'Autonomo', 'DRIVER' => 'Conducente', 'NEED' => 'Cerca passaggio' )[$row['mode']] ?? '', 'travel_seats' => (string) $row['seats'], 'travel_origin' => $row['origin'], 'travel_departure' => $row['departure_at'] ? wp_date( 'd/m/Y H:i', strtotime( $row['departure_at'] . ' UTC' ), wp_timezone() ) : '', 'travel_state' => self::state_label( $row['state'] ), 'travel_driver' => trim( ( $driver['first_name'] ?? '' ) . ' ' . ( $driver['last_name'] ?? '' ) ), 'travel_required' => $row['required_ride'] ? 'Sì' : 'No', 'travel_contribution' => in_array( $row['mode'], array( 'DRIVER', 'NEED' ), true ) ? number_format( $row['price_cents'] / 100, 2, ',', '' ) . ' € al conducente (A/R)' : '', 'travel_offer_expiry' => $row['offer_expires_at'] ? wp_date( 'd/m/Y H:i', strtotime( $row['offer_expires_at'] . ' UTC' ), wp_timezone() ) : '' );
	}
	public static function validate_config( $raw, $starts_at, $previous_deadline = '' ) {
		if ( empty( $raw['travel_enabled'] ) ) return array( 'enabled' => false );
		$mode = (string) ( $raw['travel_price_mode'] ?? 'FIXED' );
		$price = MI_Amount::cents( $raw['travel_price'] ?? '' );
		$deadline = self::local_timestamp( $raw['travel_deadline'] ?? '' );
		$start = self::local_timestamp( $starts_at );
		if ( ! in_array( $mode, array( 'FIXED', 'DRIVER' ), true ) || ( 'FIXED' === $mode && ( null === $price || $price > 100000000 ) ) ) return new WP_Error( 'mi_travel_price', 'Indichi un contributo valido per il passaggio, anche zero.' );
		if ( ! $deadline || ! $start || $deadline >= $start || ( $deadline <= time() && $deadline !== self::local_timestamp( $previous_deadline ) ) ) return new WP_Error( 'mi_travel_deadline', 'Il termine di assegnazione dei passaggi deve essere futuro e precedente all’inizio dell’evento.' );
		return array( 'enabled' => true, 'instructions' => mb_substr( sanitize_textarea_field( $raw['travel_instructions'] ?? '' ), 0, 3000 ), 'price_mode' => $mode, 'price_cents' => 'FIXED' === $mode ? $price : 0, 'deadline' => wp_date( 'Y-m-d\TH:i', $deadline, wp_timezone() ) );
	}
	public static function local_timestamp( $value ) {
		if ( ! is_string( $value ) ) return false;
		$format = false !== strpos( $value, '/' ) ? 'd/m/Y H:i' : 'Y-m-d\TH:i';
		$date = DateTimeImmutable::createFromFormat( '!' . $format, $value, wp_timezone() );
		return $date && $date->format( $format ) === $value ? $date->getTimestamp() : false;
	}
	protected static function check( $result = true ) {
		global $wpdb;
		if ( false === $result || $wpdb->last_error ) throw new RuntimeException( 'Gestione passaggi momentaneamente non disponibile.' );
		return $result;
	}
	private static function state_label( $state ) {
		return array( 'WAITING' => 'In attesa di passaggio', 'OFFERED' => 'Passaggio proposto', 'ASSIGNED' => 'Passaggio assegnato', 'DECLINED' => 'Proposta rifiutata', 'EXPIRED' => 'Proposta scaduta', 'CLOSED' => 'Viaggio chiuso', 'NONE' => 'Nessun passaggio richiesto' )[$state] ?? '';
	}
	protected static function write( $id, array $data ) {
		global $wpdb;
		self::$projection = array();
		self::check( $wpdb->update( $wpdb->prefix . 'mi_travel', $data, array( 'participant_id' => $id ) ) );
	}
	public static function validate_people( array $event, array $people, $raw, $email, $booking_choice = null ) {
		if ( empty( $event['travel']['enabled'] ) ) return $people;
		if ( null !== $booking_choice ) {
			if ( ! is_array( $booking_choice ) || ! $people ) return new WP_Error( 'mi_travel_choice', 'Indichi il viaggio della prenotazione.', array( 'status' => 400 ) );
			$raw = array(); $assignments = array_values( (array) ( $booking_choice['assignments'] ?? array() ) ); $assignment_index = 0; $assignment_remaining = 0;
			foreach ( $assignments as $assignment ) if ( ! is_array( $assignment ) || absint( $assignment['driver_id'] ?? 0 ) < 1 || (int) ( $assignment['seats'] ?? 0 ) < 1 || (int) ( $assignment['seats'] ?? 0 ) > 8 ) return new WP_Error( 'mi_travel_choice', 'Selezione dei passaggi non valida.', array( 'status' => 400 ) );
			foreach ( $people as $index => $person ) {
				$choice = $booking_choice; unset( $choice['assignments'] );
				if ( 'DRIVER' === ( $booking_choice['mode'] ?? '' ) && 0 !== $index ) $choice = array( 'mode' => 'OWN' );
				if ( 'NEED' === ( $booking_choice['mode'] ?? '' ) ) {
					while ( $assignment_index < count( $assignments ) && $assignment_remaining < 1 ) { $assignment_remaining = (int) $assignments[$assignment_index]['seats']; if ( $assignment_remaining < 1 ) ++$assignment_index; }
					$choice['driver_id'] = $assignment_index < count( $assignments ) && $assignment_remaining > 0 ? absint( $assignments[$assignment_index]['driver_id'] ) : 0;
					$choice['route_key'] = $assignments[$assignment_index]['route_key'] ?? '';
					$choice['price_cents'] = $assignment_index < count( $assignments ) ? max( 0, (int) ( $assignments[$assignment_index]['price_cents'] ?? 0 ) ) : 0;
					if ( $assignment_index < count( $assignments ) && $assignment_remaining > 0 && 0 === --$assignment_remaining ) ++$assignment_index;
				}
				$raw[] = array( 'ticket_type_code' => $person['ticket_type_code'], 'ticket_index' => $person['ticket_index'], 'travel' => $choice );
			}
		}
		$config = $event['travel'];
		$choices = array();
		foreach ( (array) $raw as $person ) {
			if ( ! is_array( $person ) ) continue;
			$choices[ ( $person['ticket_type_code'] ?? '' ) . ':' . ( $person['ticket_index'] ?? '' ) ] = $person['travel'] ?? null;
		}
		foreach ( $people as &$person ) {
			$choice = $choices[ $person['ticket_type_code'] . ':' . $person['ticket_index'] ] ?? null;
			if ( ! is_array( $choice ) ) return new WP_Error( 'mi_travel_choice', 'Indichi come raggiungerà l’evento ogni partecipante.', array( 'status' => 400 ) );
			foreach ( $choice as $value ) if ( ! is_scalar( $value ) && null !== $value ) return new WP_Error( 'mi_travel_choice', 'Dati del viaggio non validi.', array( 'status' => 400 ) );
			$mode = (string) ( $choice['mode'] ?? '' );
			if ( ! in_array( $mode, array( 'OWN', 'DRIVER', 'NEED' ), true ) ) return new WP_Error( 'mi_travel_choice', 'Scelga una modalità di spostamento valida.', array( 'status' => 400 ) );
			$deadline = self::local_timestamp( $config['deadline'] ?? '' );
			$requests_closed = false === $deadline || time() >= $deadline - self::event_offer_window_seconds( $event );
			if ( $requests_closed && ( 'NEED' === $mode || ( 'DRIVER' === $mode && ! empty( $choice['seats'] ) ) ) ) return new WP_Error( 'mi_travel_closed', 'Non resta il tempo necessario prima del termine dei passaggi: ogni proposta concede 24 ore per rispondere, ridotte a 12 negli ultimi 3 giorni prima dell’evento. Può partecipare organizzandosi autonomamente.', array( 'status' => 409 ) );
			$travel = array( 'mode' => $mode, 'seats' => 0, 'price_cents' => 0, 'origin' => '', 'departure_at' => null, 'required_ride' => 0, 'driver_id' => null, 'state' => 'NONE' );
			if ( ( 'NEED' === $mode || ( 'DRIVER' === $mode && ! empty( $choice['seats'] ) ) ) && ! is_email( $email ) ) return new WP_Error( 'mi_travel_email', 'Per offrire o richiedere passaggi occorre l’email del referente.', array( 'status' => 400 ) );
			if ( 'DRIVER' === $mode ) {
				$seats = filter_var( $choice['seats'] ?? null, FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 0, 'max_range' => 8 ) ) );
				if ( false === $seats ) return new WP_Error( 'mi_travel_seats', 'Indichi da 0 a 8 posti disponibili per altre persone.', array( 'status' => 400 ) );
				$travel['seats'] = $seats;
				$group_driver = null !== $booking_choice && 'DRIVER' === ( $booking_choice['mode'] ?? '' ) && count( $people ) > 1;
				if ( $seats || $group_driver ) {
					$origin = mb_substr( sanitize_text_field( $choice['origin'] ?? '' ), 0, 180 );
					$input = trim( (string) ( $choice['departure'] ?? '' ) );
					$event_start = self::local_timestamp( $event['event_starts_at'] ?? '' );
					$departure = self::local_timestamp( $input );
					$price = 0;
					if ( $seats ) $price = 'FIXED' === $config['price_mode'] ? $config['price_cents'] : MI_Amount::cents( $choice['price'] ?? '' );
					if ( ! $origin || ! $event_start || ! $departure || $departure <= self::local_timestamp( $config['deadline'] ) || $departure > $event_start || ( $seats && ( null === $price || $price > 100000000 ) ) ) return new WP_Error( 'mi_travel_driver', 'Indichi il luogo e l’orario effettivi di partenza, successivi al termine dei passaggi e non oltre l’inizio dell’evento. Se offre posti, indichi anche un contributo valido.', array( 'status' => 400 ) );
					$travel = array_merge( $travel, array( 'origin' => $origin, 'departure_at' => gmdate( 'Y-m-d H:i:s', $departure ), 'price_cents' => $price ) );
				}
			}
			if ( 'NEED' === $mode ) {
				$driver_id = absint( $choice['driver_id'] ?? 0 );
				$fallback = (string) ( $choice['fallback'] ?? '' );
				if ( ! in_array( $fallback, array( 'REQUIRED', 'ANYWAY' ), true ) ) return new WP_Error( 'mi_travel_fallback', 'Indichi cosa fare se il passaggio assegnato non è più disponibile.', array( 'status' => 400 ) );
				$travel['required_ride'] = 'REQUIRED' === $fallback ? 1 : 0;
				$travel['driver_id'] = $driver_id ?: null;
				if ( $driver_id ) $travel['route_key'] = (string) ( $choice['route_key'] ?? '' );
				$travel['price_cents'] = $travel['driver_id'] ? max( 0, (int) ( $choice['price_cents'] ?? 0 ) ) : ( 'FIXED' === $config['price_mode'] ? (int) $config['price_cents'] : 0 );
				$travel['origin'] = mb_substr( sanitize_text_field( $choice['origin'] ?? '' ), 0, 180 );
				$travel['state'] = $travel['driver_id'] ? 'ASSIGNED' : 'WAITING';
				if ( ! $travel['driver_id'] && true !== ( $choice['waitlist'] ?? false ) ) return new WP_Error( 'mi_travel_waitlist', 'Scelga un passaggio oppure richieda l’ingresso nella lista d’attesa auto.', array( 'status' => 400 ) );
			}
			$person['travel'] = $travel;
		}
		unset( $person );
		if ( is_array( $booking_choice ) && 'DRIVER' === ( $booking_choice['mode'] ?? '' ) ) {
			foreach ( $people as $index => &$person ) if ( 0 !== $index ) $person['travel']['companion_key'] = $people[0]['ticket_type_code'] . ':' . $people[0]['ticket_index'];
			unset( $person );
		}
		return $people;
	}
	public static function pending_people( array $people ) {
		foreach ( $people as $person ) if ( ! empty( $person['travel']['required_ride'] ) && empty( $person['travel']['driver_id'] ) ) return true;
		return false;
	}
	protected static function rows( $event_id, $lock = false, $availability_only = false ) {
		global $wpdb;
		$columns = $availability_only
			? 't.participant_id,t.driver_id,t.mode,t.seats,t.state,t.offer_expires_at,t.origin,t.departure_at,t.price_cents,p.status person_status,r.status booking_status,r.expires_at booking_expires_at,r.capacity_released_at'
			: self::unavailable_at_sql( 'p', 'r' ) . ' unavailable_at,t.*,p.first_name,p.last_name,p.extra_json,p.ticket_type_code,p.ticket_index,p.status person_status,p.cancellation_actor,r.status booking_status,r.expires_at booking_expires_at,r.buyer_first_name,r.buyer_last_name,r.buyer_email,r.buyer_phone,r.order_code,r.economic_mode,r.capacity_released_at,r.snapshot_json' . ( $lock ? '' : ',r.total_cents booking_total_cents,r.total_qty booking_quantity' );
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT {$columns} FROM {$wpdb->prefix}mi_travel t JOIN {$wpdb->prefix}mi_participants p ON p.id=t.participant_id JOIN {$wpdb->prefix}mi_registrations r ON r.id=t.registration_id WHERE t.event_id=%d ORDER BY t.created_at,t.participant_id" . ( $lock ? ' FOR UPDATE' : '' ), $event_id ), ARRAY_A );
		self::check();
		return ! $availability_only ? self::restore_companions( $rows ) : $rows;
	}
	/** Ricostruisce in lettura i legami omessi dal vecchio modulo comune alla prenotazione. */
	private static function restore_companions( array $rows ) {
		$groups = array();
		foreach ( $rows as $index => $row ) $groups[$row['registration_id']][] = $index;
		foreach ( $groups as $indexes ) {
			$snapshot = json_decode( (string) ( $rows[$indexes[0]]['snapshot_json'] ?? '' ), true );
			$people = $snapshot['participants'] ?? array();
			if ( ! is_array( $people ) || count( $people ) < 2 ) continue;
			$people = array_values( $people );
			$version = (string) ( $snapshot['schema_version'] ?? '' );
			// Dalla 3.27.9 il modulo pubblico sceglie il mezzo per l'intera prenotazione.
			$legacy = version_compare( $version, '3.27.9', '>=' ) && version_compare( $version, '3.27.89', '<' );
			$first = $people[0];
			if ( 'DRIVER' !== ( $first['travel']['mode'] ?? '' ) ) continue;
			$driver_key = ( $first['ticket_type_code'] ?? '' ) . ':' . ( $first['ticket_index'] ?? '' );
			$original = array(); $valid = true;
			foreach ( $people as $n => $person ) {
				$key = ( $person['ticket_type_code'] ?? '' ) . ':' . ( $person['ticket_index'] ?? '' );
				if ( isset( $original[$key] ) || ( $n && 'OWN' !== ( $person['travel']['mode'] ?? '' ) ) ) { $valid = false; break; }
				$original[$key] = $person['travel'];
			}
			if ( ! $valid ) continue;
			$driver = null;
			foreach ( $indexes as $index ) {
				$row = $rows[$index];
				if ( ( $row['ticket_type_code'] ?? '' ) . ':' . ( $row['ticket_index'] ?? '' ) === $driver_key && 'DRIVER' === $row['mode'] ) $driver = $row;
			}
			if ( ! self::crew_driver( $driver ) ) continue;
			foreach ( $indexes as $index ) {
				$row = $rows[$index];
				$key = ( $row['ticket_type_code'] ?? '' ) . ':' . ( $row['ticket_index'] ?? '' );
				$choice = $original[$key] ?? null;
				if ( ! $choice || ! empty( $row['companion_of'] ) || ! empty( $row['driver_id'] ) || 'OWN' !== $row['mode'] || 'NONE' !== $row['state'] || ! self::admitted( $row ) ) continue;
				// Zero indica un distacco esplicito dal viaggio originario della prenotazione.
				if ( isset( $row['companion_of'] ) ) continue;
				if ( ( $choice['companion_key'] ?? '' ) === $driver_key || ( $legacy && 'OWN' === $choice['mode'] ) ) $rows[$index]['companion_of'] = (int) $driver['participant_id'];
			}
		}
		foreach ( $rows as &$row ) unset( $row['snapshot_json'] );
		unset( $row );
		return $rows;
	}
	// Il legame va letto prima che la disiscrizione sganci l’accompagnatore.
	public static function cancellation_seat_driver_locked( $event_id, $participant_id, $reference_id ) {
		$rows = array_column( self::rows( $event_id, true ), null, 'participant_id' );
		$person = $rows[$participant_id] ?? null;
		$driver = $rows[$reference_id] ?? null;
		if ( ! $person || ! $driver || (int) ( $person['companion_of'] ?? 0 ) !== $reference_id || 'OWN' !== $person['mode'] || ! empty( $person['driver_id'] ) || $person['registration_id'] !== $driver['registration_id'] ) return 0;
		return self::can_offer_cancellation_seat( $driver ) ? $reference_id : 0;
	}

	private static function can_offer_cancellation_seat( $driver ) {
		$event_id = $driver['event_id'];
		$config = self::config( $event_id );
		$deadline = self::local_timestamp( $config['deadline'] );
		return $config['enabled'] && 'DRIVER' === $driver['mode'] && self::admitted( $driver ) && ! self::booking_expired( $driver )
			&& ! empty( $driver['origin'] ) && ! empty( $driver['departure_at'] ) && ! self::departed( $driver ) && (int) $driver['seats'] < 8
			&& $deadline && time() + self::event_offer_window_for( $event_id ) <= $deadline
			&& ! get_post_meta( $event_id, '_mi_event_archived_at', true )
			&& ! get_post_meta( $event_id, '_mi_event_cancelled_at', true )
			&& ! get_post_meta( $event_id, '_mi_event_cancellation_job', true );
	}

	private static function cancellation_invitation( $id, $cancellation_id, $lock = false ) {
		global $wpdb;
		$table = $wpdb->prefix . 'mi_registration_events';
		$invite = $wpdb->get_row( $wpdb->prepare( "SELECT e.registration_id,e.detail_json FROM {$table} e JOIN {$wpdb->prefix}mi_travel d ON d.registration_id=e.registration_id WHERE e.id=%d AND e.event_type='participant_cancelled' AND d.participant_id=%d" . ( $lock ? ' FOR UPDATE' : '' ), $cancellation_id, $id ), ARRAY_A );
		self::check();
		$detail = json_decode( (string) ( $invite['detail_json'] ?? '' ), true );
		if ( (int) ( $detail['seat_driver'] ?? 0 ) !== (int) $id ) return null;
		$invite['participant_id'] = (int) ( $detail['participant_id'] ?? 0 );
		$invite['confirmed'] = (bool) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE source_cancellation_id=%d" . ( $lock ? ' FOR UPDATE' : '' ), $cancellation_id ) );
		self::check();
		return $invite;
	}

	protected static function admitted( array $row ) {
		return 'ACTIVE' === $row['person_status'] && empty( $row['capacity_released_at'] ) && in_array( $row['booking_status'], array( 'CONFIRMED', 'PENDING_PAYMENT', 'TRAVEL_PENDING' ), true );
	}
	protected static function driver_active( array $row ) {
		// Un altro partecipante della prenotazione può essere in attesa di un passaggio.
		return self::admitted( $row ) && ! self::booking_expired( $row ) && 'DRIVER' === $row['mode'] && (int) $row['seats'] > 0;
	}
	private static function has_active_companions( $driver_id, array $rows ) {
		foreach ( $rows as $person ) if ( (int) ( $person['companion_of'] ?? 0 ) === (int) $driver_id && self::admitted( $person ) && ! self::booking_expired( $person ) ) return true;
		return false;
	}
	/** La partenza chiude le nuove assegnazioni, senza invalidare i viaggi già svolti. */
	protected static function departed( array $row ) {
		return ! empty( $row['departure_at'] ) && strtotime( $row['departure_at'] . ' UTC' ) <= time();
	}
	protected static function driver_bookable( array $row ) {
		return self::driver_active( $row ) && ! empty( $row['departure_at'] ) && ! self::departed( $row );
	}
	public static function validate_event_start( $event_id, $starts_at ) {
		$config = self::config( $event_id );
		if ( ! $config['enabled'] ) return true;
		$start = self::local_timestamp( $starts_at );
		if ( ! $start || self::local_timestamp( $config['deadline'] ) >= $start ) return new WP_Error( 'mi_travel_dates', 'L’inizio dell’evento deve essere successivo al termine dei passaggi.' );
		foreach ( self::rows( $event_id ) as $row ) {
			if ( self::admitted( $row ) && 'DRIVER' === $row['mode'] && ! empty( $row['departure_at'] ) && strtotime( $row['departure_at'] . ' UTC' ) > $start ) return new WP_Error( 'mi_travel_departure', 'L’inizio proposto precede una partenza auto già registrata. Correggi prima le partenze interessate.' );
		}
		return true;
	}
	/** Durata di risposta condivisa: 12 ore negli ultimi tre giorni prima dell'evento, 24 ore prima. */
	protected static function event_offer_window_seconds( array $event ) {
		return self::offer_seconds( (string) ( $event['event_starts_at'] ?? '' ) );
	}
	protected static function event_offer_window_for( $event_id ) {
		return self::event_offer_window_seconds( array( 'event_starts_at' => get_post_meta( $event_id, '_mi_event_starts_at', true ), 'travel' => self::config( $event_id ) ) );
	}
	public static function accepting_requests( $event_id ) {
		$config = self::config( $event_id );
		return $config['enabled'] && time() < self::local_timestamp( $config['deadline'] ) - self::event_offer_window_for( $event_id );
	}
	private static function route_key( array $driver ) {
		return hash( 'sha256', wp_json_encode( array( $driver['origin'], $driver['departure_at'], (int) $driver['price_cents'] ) ) );
	}
	private static function free_seats( array $driver, array $rows ) {
		$used = 0;
		foreach ( $rows as $row ) if ( (int) $row['driver_id'] === (int) $driver['participant_id'] && self::admitted( $row ) && ( 'ASSIGNED' === $row['state'] || ( 'OFFERED' === $row['state'] && strtotime( $row['offer_expires_at'] . ' UTC' ) > time() ) ) ) ++$used;
		return max( 0, (int) $driver['seats'] - $used );
	}
	protected static function seat_counts( array $rows ) {
		$used = array();
		foreach ( $rows as $row ) if ( ! empty( $row['driver_id'] ) && self::admitted( $row ) && ( 'ASSIGNED' === $row['state'] || ( 'OFFERED' === $row['state'] && strtotime( $row['offer_expires_at'] . ' UTC' ) > time() ) ) ) $used[$row['driver_id']] = ( $used[$row['driver_id']] ?? 0 ) + 1;
		return $used;
	}
	public static function save_locked( $event, $registration_id, array $people ) {
		if ( empty( $event['travel']['enabled'] ) ) return;
		self::$projection = array();
		global $wpdb;
		$stored = $wpdb->get_results( $wpdb->prepare( "SELECT id,ticket_type_code,ticket_index FROM {$wpdb->prefix}mi_participants WHERE registration_id=%d", $registration_id ), ARRAY_A ); self::check();
		$ids = array(); foreach ( $stored as $row ) $ids[$row['ticket_type_code'] . ':' . $row['ticket_index']] = $row['id'];
		$booking = $wpdb->get_var( $wpdb->prepare( "SELECT status FROM {$wpdb->prefix}mi_registrations WHERE id=%d", $registration_id ) ); self::check();
		if ( 'WAITLISTED' !== $booking ) self::maintain_locked( $event['id'] );
		$driver_notices = array();
		foreach ( $people as $person ) {
			$data = $person['travel'];
			if ( isset( $data['companion_key'] ) ) {
				$data['companion_of'] = $ids[$data['companion_key']];
				unset( $data['companion_key'] );
			}
			$id = $ids[$person['ticket_type_code'] . ':' . $person['ticket_index']];
			if ( ! empty( $data['driver_id'] ) && 'WAITLISTED' !== $booking ) {
				$rows = self::rows( $event['id'], true ); $driver = null;
				foreach ( $rows as $row ) if ( (int) $row['participant_id'] === (int) $data['driver_id'] ) $driver = $row;
				if ( ! $driver || ! self::driver_bookable( $driver ) || self::route_key( $driver ) !== $data['route_key'] || self::free_seats( $driver, $rows ) < 1 || (int) $data['price_cents'] !== (int) $driver['price_cents'] ) throw new InvalidArgumentException( 'Il passaggio scelto non è più disponibile alle condizioni mostrate. Aggiorni le disponibilità.' );
				unset( $data['route_key'] );
				$data['origin'] = $driver['origin']; $data['departure_at'] = $driver['departure_at'];
			}
			if ( 'WAITLISTED' === $booking ) { $data['driver_id'] = null; unset( $data['route_key'] ); if ( 'NEED' === $data['mode'] ) $data['state'] = 'WAITING'; }
			if ( ! empty( $data['driver_id'] ) && ! in_array( $booking, array( 'WAITLISTED', 'WAITLIST_OFFERED' ), true ) ) {
				if ( ! isset( $driver_notices[$driver['participant_id']] ) ) $driver_notices[$driver['participant_id']] = array( 'driver' => $driver, 'passengers' => array() );
				$driver_notices[$driver['participant_id']]['passengers'][] = trim( $person['first_name'] . ' ' . $person['last_name'] );
			}
			self::check( $wpdb->insert( $wpdb->prefix . 'mi_travel', array_merge( $data, array( 'participant_id' => $id, 'registration_id' => $registration_id, 'event_id' => $event['id'], 'access_token' => bin2hex( random_bytes( 32 ) ), 'legacy_token_allowed' => 0, 'created_at' => current_time( 'mysql', true ) ) ) ) );
			$audit_row = array_merge( $data, array( 'participant_id' => (int) $id, 'registration_id' => (int) $registration_id, 'event_id' => (int) $event['id'], 'offer_expires_at' => null ) );
			self::audit_locked( $audit_row, 'TRAVEL_REGISTERED', array(), 'PUBLIC_REGISTRATION' );
		}
		foreach ( $driver_notices as $notice ) {
			$passengers = $notice['passengers'];
			$message = 1 === count( $passengers )
				? 'Uno dei posti offerti è stato assegnato ' . ( preg_match( '/^a/iu', $passengers[0] ) ? 'ad ' : 'a ' ) . $passengers[0]
				: 'Sono stati assegnati ' . count( $passengers ) . ' dei posti offerti alle seguenti persone: ' . implode( ', ', $passengers );
			self::notify_locked( $notice['driver'], 'Nuovi passeggeri per il viaggio', $message . '. Il riepilogo del viaggio riporta i contatti e la lista dei passeggeri.' );
		}

	}
	private static function token( $id ) {
		global $wpdb;
		$table = $wpdb->prefix . 'mi_travel';
		$token = $wpdb->get_var( $wpdb->prepare( "SELECT access_token FROM {$table} WHERE participant_id=%d", $id ) ); self::check();
		if ( null === $token || '' === $token ) {
			// La scrittura condizionale rende stabile il link anche con due richieste simultanee.
			self::check( $wpdb->query( $wpdb->prepare( "UPDATE {$table} SET access_token=%s WHERE participant_id=%d AND (access_token IS NULL OR access_token='')", bin2hex( random_bytes( 32 ) ), $id ) ) );
			$token = $wpdb->get_var( $wpdb->prepare( "SELECT access_token FROM {$table} WHERE participant_id=%d", $id ) ); self::check();
		}
		if ( ! is_string( $token ) || ! preg_match( '/^[a-f0-9]{64}$/D', $token ) ) throw new RuntimeException( 'Collegamento del viaggio non disponibile.' );
		return $token;
	}
	private static function valid_token( $id, $token ) {
		if ( ! is_string( $token ) || ! preg_match( '/^[a-f0-9]{64}$/D', $token ) ) return false;
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT access_token,legacy_token_allowed FROM {$wpdb->prefix}mi_travel WHERE participant_id=%d", $id ), ARRAY_A ); self::check();
		if ( ! $row ) return false;
		if ( ! empty( $row['access_token'] ) && hash_equals( $row['access_token'], $token ) ) return true;
		return ! empty( $row['legacy_token_allowed'] ) && (int) get_option( 'mi_travel_legacy_tokens_until', 0 ) > time() && hash_equals( hash_hmac( 'sha256', 'mi-travel|' . (int) $id, wp_salt( 'auth' ) ), $token );
	}
	/** Revoca individuale: gli altri partecipanti e le loro assegnazioni restano invariati. */
	public static function replace_link( $id ) {
		if ( ! MI_Portal_Management::allowed() ) return new WP_Error( 'mi_travel_access', 'Accesso non consentito.' );
		global $wpdb;
		$event_id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT event_id FROM {$wpdb->prefix}mi_travel WHERE participant_id=%d", $id ) );
		if ( $wpdb->last_error || ! $event_id || ! MI_Access::can_access_event( $event_id ) ) return new WP_Error( 'mi_travel_access', 'Viaggio non accessibile.' );
		try {
			$lease = MI_Event_Deletion::enter( $event_id );
			if ( is_wp_error( $lease ) ) return $lease;
			self::check( $wpdb->query( 'START TRANSACTION' ) );
			MI_Management_Service::lock_room_event( $event_id );
			$row = array_column( self::rows( $event_id, true ), null, 'participant_id' )[$id] ?? null;
			if ( ! $row ) throw new RuntimeException( 'Viaggio non disponibile.' );
			if ( ! is_email( $row['buyer_email'] ) ) {
				self::check( $wpdb->query( 'ROLLBACK' ) );
				return new WP_Error( 'mi_travel_link_email', 'Inserisca un indirizzo email valido per il referente prima di sostituire il collegamento. Il collegamento attuale resta valido.' );
			}
			self::write( $id, array( 'access_token' => bin2hex( random_bytes( 32 ) ), 'legacy_token_allowed' => 0 ) );
			self::audit_locked( $row, 'TRAVEL_LINK_REPLACED', array(), 'WP#' . get_current_user_id() );
			self::notify_locked( $row, 'Nuovo collegamento per gli spostamenti', 'Il collegamento personale precedente è stato revocato. Può usare il nuovo collegamento per consultare e gestire gli spostamenti.' );
			$url = self::url( $id );
			self::check( $wpdb->query( 'COMMIT' ) );
		} catch ( Throwable $error ) { $wpdb->query( 'ROLLBACK' ); return new WP_Error( 'mi_travel_link', 'Sostituzione del collegamento non riuscita. Riprovi.' ); }
		finally { MI_Event_Deletion::release( $event_id ); }
		try { MI_Spedizione_Email::pianifica_spedizione(); } catch ( Throwable $ignored ) {}
		return $url;
	}
	public static function url( $id ) { return add_query_arg( array( 'mi_travel' => (int) $id, 'travel_token' => self::token( $id ) ), home_url( '/' ) ); }
	public static function pending_email( $event_id, array $participant_management = array(), $order_code = '', array $economic = array() ) {
		$message = 'Il posto all’evento resta riservato in attesa della conferma del passaggio richiesto. Durante l’attesa non è richiesto alcun pagamento.';
		if ( $order_code ) $message .= ' Prenotazione ' . sanitize_text_field( $order_code ) . '.';
		if ( isset( $economic['total_cents'] ) ) $message .= ' Quota prevista per la prenotazione: ' . number_format( (int) $economic['total_cents'] / 100, 2, ',', '.' ) . ' €.';
		$html = '<p>' . esc_html( $message ) . '</p>';
		$actions = array( array( 'label' => 'Pagina dell’evento', 'url' => MI_Shortcode::url_iscrizione( $event_id ) ) );
		$single_participant = 1 === count( $participant_management );
		foreach ( $participant_management as $person ) {
			$participant_id = absint( $person['participant_id'] ?? 0 );
			$cancel_url = esc_url_raw( (string) ( $person['url'] ?? '' ), array( 'https' ) );
			if ( ! $participant_id || ! $cancel_url ) continue;
			$name = sanitize_text_field( (string) ( $person['name'] ?? '' ) );
			$label = ! $single_participant && $name ? ' di ' . $name : '';
			$actions[] = array( 'label' => 'Annullare la partecipazione' . $label, 'url' => $cancel_url );
		}
		// La scheda personale viene aggiunta da booking_cards, come nelle altre conferme.
		$snapshot = MI_Modello_Email::crea_istantanea_istituzionale( $event_id, 'Partecipazione in attesa di passaggio — ' . get_the_title( $event_id ), $message, $html, $message, $actions, true );
		$snapshot['travel_confirmation_buttons'] = true;
		return $snapshot;
	}
	/** Riepilogo nella conferma, letto dai viaggi effettivamente registrati. */
	public static function participant_summary( array $person, array $people ) {
		$by_id = array_column( $people, null, 'participant_id' );
		$companion = $by_id[$person['companion_of'] ?? 0] ?? null;
		if ( 'OWN' === $person['mode'] && $companion && ( ! isset( $companion['person_status'] ) || self::admitted( $companion ) ) ) return 'Viaggio in auto con ' . trim( $companion['first_name'] . ' ' . $companion['last_name'] );
		if ( 'DRIVER' === $person['mode'] ) return 'Viaggio con auto propria' . ( $person['seats'] > 0 ? ' · Posti offerti: ' . (int) $person['seats'] : ' · Nessun posto offerto' );
		if ( 'OWN' === $person['mode'] ) return 'Trasferimento autonomo';
		$line = self::state_label( $person['state'] );
		$driver = $by_id[$person['driver_id'] ?? 0] ?? null;
		if ( $driver ) $line .= ' · Con ' . trim( $driver['first_name'] . ' ' . $driver['last_name'] );
		return $line . ( ! empty( $person['required_ride'] ) ? ' · Partecipa solo con passaggio' : ' · Partecipa anche senza passaggio' );
	}
	/** Equipaggi letti solo nel contesto gestionale autorizzato. */
	public static function management_crews( $event_id ) {
		if ( ! MI_Portal_Management::allowed() || ! MI_Access::can_access_event( $event_id ) ) return array();
		$rows = self::rows( $event_id ); $crews = array(); $needs_attention = array();
		$by_id = array_column( $rows, null, 'participant_id' );
		$without_seats = array();
		$independent = array();
		$waiting = array();
		foreach ( $rows as $driver ) {
			if ( ! self::admitted( $driver ) && ! self::historical_driver( $driver ) ) continue;
			if ( 'NEED' === $driver['mode'] && 'WAITING' === $driver['state'] ) {
				$waiting[ (int) $driver['required_ride'] ][] = trim( $driver['first_name'] . ' ' . $driver['last_name'] );
				continue;
			}
			$offer_elapsed = 'OFFERED' === $driver['state'] && ! empty( $driver['offer_expires_at'] ) && strtotime( $driver['offer_expires_at'] . ' UTC' ) <= time();
			if ( 'NEED' === $driver['mode'] && ( in_array( $driver['state'], array( 'DECLINED', 'EXPIRED' ), true ) || $offer_elapsed ) ) {
				$needs_attention[] = array( 'participant_id' => (int) $driver['participant_id'], 'registration_id' => (int) $driver['registration_id'], 'driver_id' => 0, 'source_driver_id' => (int) ( $driver['driver_id'] ?? 0 ), 'offer_expires_at' => $driver['offer_expires_at'] ?? '', 'mode' => $driver['mode'], 'state' => $driver['state'], 'economic_mode' => $driver['economic_mode'] ?? '', 'name' => trim( $driver['first_name'] . ' ' . $driver['last_name'] ), 'status' => 'DECLINED' === $driver['state'] ? 'Proposta rifiutata' : 'Proposta scaduta' );
				continue;
			}
			if ( 'OWN' === $driver['mode'] && empty( $driver['companion_of'] ) ) {
				$id = $driver['registration_id'];
				$independent[$id]['multiple'] = (int) ( $driver['booking_quantity'] ?? 0 ) > 1;
				$independent[$id]['names'][] = trim( $driver['first_name'] . ' ' . $driver['last_name'] );
				$independent[$id]['people'][] = array( 'participant_id' => (int) $driver['participant_id'], 'registration_id' => (int) $id, 'economic_mode' => $driver['economic_mode'] ?? '', 'name' => trim( $driver['first_name'] . ' ' . $driver['last_name'] ), 'mode' => 'OWN', 'state' => 'NONE', 'movable' => ! self::booking_expired( $driver ) && is_email( $driver['buyer_email'] ) );
			}
			if ( 'OWN' === $driver['mode'] && ! empty( $driver['companion_of'] ) ) {
				$linked_driver = $by_id[$driver['companion_of']] ?? null;
				if ( ! self::crew_driver( $linked_driver ) ) $needs_attention[] = array( 'participant_id' => (int) $driver['participant_id'], 'registration_id' => (int) $driver['registration_id'], 'mode' => $driver['mode'], 'state' => $driver['state'], 'economic_mode' => $driver['economic_mode'] ?? '', 'companion_of' => (int) $driver['companion_of'], 'name' => trim( $driver['first_name'] . ' ' . $driver['last_name'] ), 'status' => 'Accompagnatore senza auto assegnata' );
			}
			if ( 'DRIVER' !== $driver['mode'] ) continue;
			$members = array(); $reserved = 0; $assigned = 0;
			foreach ( $rows as $person ) {
				if ( ! self::admitted( $person ) ) continue;
				$kind = '';
				if ( (int) ( $person['companion_of'] ?? 0 ) === (int) $driver['participant_id'] ) $kind = 'Accompagnatore già a bordo';
				elseif ( (int) $person['driver_id'] === (int) $driver['participant_id'] && 'ASSIGNED' === $person['state'] ) { $kind = 'Passaggio confermato'; ++$assigned; }
				elseif ( (int) $person['driver_id'] === (int) $driver['participant_id'] && 'OFFERED' === $person['state'] && strtotime( $person['offer_expires_at'] . ' UTC' ) > time() ) { $kind = 'In attesa di risposta'; ++$reserved; }
				if ( $kind ) $members[] = array( 'participant_id' => (int) $person['participant_id'], 'registration_id' => (int) $person['registration_id'], 'driver_id' => (int) ( $person['driver_id'] ?? 0 ), 'mode' => $person['mode'], 'state' => $person['state'], 'economic_mode' => $person['economic_mode'] ?? '', 'offer_expires_at' => $person['offer_expires_at'] ?? '', 'name' => trim( $person['first_name'] . ' ' . $person['last_name'] ), 'status' => $kind );
			}
			if ( ! self::admitted( $driver ) && ! $members ) continue;
			$crews[] = array( 'driver' => trim( $driver['first_name'] . ' ' . $driver['last_name'] ), 'booking_quantity' => (int) $driver['booking_quantity'], 'origin' => $driver['origin'], 'departure' => $driver['departure_at'] ? wp_date( 'd/m/Y H:i', strtotime( $driver['departure_at'] . ' UTC' ), wp_timezone() ) : 'Da definire', 'phone' => (string) $driver['buyer_phone'], 'email' => (string) $driver['buyer_email'], 'price_cents' => (int) $driver['price_cents'], 'seats' => (int) $driver['seats'], 'available' => self::driver_bookable( $driver ) ? self::free_seats( $driver, $rows ) : 0, 'assigned' => $assigned, 'reserved' => $reserved, 'members' => $members );
			$crews[count( $crews ) - 1]['driver_id'] = (int) $driver['participant_id'];
			if ( (int) $driver['seats'] <= 0 ) $without_seats[] = array_pop( $crews );
		}
		$result = array_merge( $crews, $without_seats );
		foreach ( $waiting as $required => $names ) $result[] = array( 'waiting' => $names, 'required' => (bool) $required );
		if ( $independent ) $result[] = array( 'independent' => array_values( $independent ) );
		if ( $needs_attention ) $result[] = array( 'needs_attention' => $needs_attention );
		return $result;
	}
	public static function management_details( $event_id, $registration_id, &$forms = null ) {
		$config = is_array( $forms ) ? self::config( $event_id ) : array();
		$rows = self::rows( $event_id ); $result = array();
		$rides = is_array( $forms ) ? self::available_rides( $rows ) : array();
		foreach ( $rows as $row ) {
			if ( (int) $row['registration_id'] !== (int) $registration_id ) continue;
			if ( is_array( $forms ) ) $forms[$row['participant_id']] = self::mode_form( $row, $config, false, $rides, $rows );
			$lines = array( self::participant_summary( $row, $rows ) );
			if ( 'DRIVER' === $row['mode'] ) foreach ( $rows as $passenger ) {
				if ( ! self::admitted( $passenger ) ) continue;
				$name = trim( $passenger['first_name'] . ' ' . $passenger['last_name'] );
				if ( (int) ( $passenger['companion_of'] ?? 0 ) === (int) $row['participant_id'] ) $lines[] = 'Accompagnatore: ' . $name;
				elseif ( (int) $passenger['driver_id'] === (int) $row['participant_id'] && 'ASSIGNED' === $passenger['state'] ) $lines[] = $name . ': ' . self::state_label( $passenger['state'] );
				elseif ( (int) $passenger['driver_id'] === (int) $row['participant_id'] && 'OFFERED' === $passenger['state'] && ! empty( $passenger['offer_expires_at'] ) && strtotime( $passenger['offer_expires_at'] . ' UTC' ) > time() ) $lines[] = $name . ': ' . self::state_label( $passenger['state'] );
			}
			$driver = array_column( $rows, null, 'participant_id' )[$row['driver_id'] ?? $row['companion_of'] ?? 0] ?? $row;
			if ( isset( $driver['person_status'] ) && ! self::admitted( $driver ) && ! self::historical_driver( $driver ) ) $driver = array();
			if ( ! empty( $driver['origin'] ) ) $lines[] = 'Partenza: ' . $driver['origin'];
			if ( ! empty( $driver['departure_at'] ) ) $lines[] = 'Orario: ' . MI_Email_Date::utc( $driver['departure_at'] );
			if ( 'OWN' !== $row['mode'] ) $lines[] = 'Contributo A/R: ' . number_format( $row['price_cents'] / 100, 2, ',', '.' ) . ' €';
			if ( 'OFFERED' === $row['state'] && ! empty( $row['offer_expires_at'] ) ) $lines[] = 'Risposta entro: ' . wp_date( 'd/m/Y H:i', strtotime( $row['offer_expires_at'] . ' UTC' ), wp_timezone() );
			$result[(int) $row['participant_id']] = $lines;
		}
		return $result;
	}
	public static function confirmation_email( array $snapshot, array $event, $registration_id ) {
		if ( empty( $event['travel']['enabled'] ) ) return $snapshot;
		global $wpdb;
		$people = $wpdb->get_results( $wpdb->prepare( "SELECT t.*,p.first_name,p.last_name FROM {$wpdb->prefix}mi_travel t JOIN {$wpdb->prefix}mi_participants p ON p.id=t.participant_id WHERE t.registration_id=%d AND t.event_id=%d AND p.status='ACTIVE' ORDER BY t.participant_id", $registration_id, $event['id'] ), ARRAY_A );
		self::check();
		$lines = array();
		foreach ( $people as $person ) {
			if ( 'DRIVER' === $person['mode'] ) {
				$seats = (int) $person['seats'];
				$line = 'Trasferimento con auto propria' . ( $seats > 0 ? ' e offerta di ' . $seats . ( 1 === $seats ? ' posto' : ' posti' ) : '' );
			} elseif ( 'OWN' === $person['mode'] ) {
				$line = 'Trasferimento autonomo';
			} elseif ( 'NEED' === $person['mode'] ) {
				if ( 'WAITING' === $person['state'] ) $line = ! empty( $person['required_ride'] ) ? 'In attesa di passaggio necessario per partecipare' : 'In attesa di passaggio';
				else $line = self::state_label( $person['state'] );
			} else continue;
			if ( ! empty( $person['companion_of'] ) ) $line = self::participant_summary( $person, $people );
			if ( '' === $line ) continue;
			$lines[] = ( count( $people ) > 1 ? trim( $person['first_name'] . ' ' . $person['last_name'] ) . ': ' : '' ) . $line;
		}
		if ( ! $lines ) return $snapshot;
		$snapshot['html'] .= '<p><strong>Spostamenti:</strong><br>' . implode( '<br>', array_map( 'esc_html', $lines ) ) . '</p>';
		$snapshot['testo'] .= "\n\nSpostamenti:\n" . implode( "\n", $lines );
		return $snapshot;
	}


	/** Recapiti personali correnti, con ripiego sui recapiti della prenotazione. */
	private static function person_contacts( array $person ) {
		$extra = json_decode( (string) ( $person['extra_json'] ?? '' ), true );
		$extra = is_array( $extra ) ? $extra : array();
		$email = ''; $phone = '';
		foreach ( array( 'participant_email', 'email' ) as $key ) {
			$value = $extra[$key] ?? '';
			if ( is_string( $value ) && is_email( $value ) ) { $email = sanitize_email( $value ); break; }
		}
		foreach ( array( 'participant_phone', 'phone' ) as $key ) {
			$value = $extra[$key] ?? '';
			if ( is_string( $value ) && strlen( preg_replace( '/\D/', '', $value ) ) >= 6 ) { $phone = MI_Field_Schema::normalize_phone( $value ); break; }
		}
		$personal_email = '' !== $email;
		$personal_phone = '' !== $phone;
		if ( ! $email ) {
			$fallback = sanitize_email( $person['buyer_email'] ?? '' );
			$email = is_email( $fallback ) ? $fallback : '';
		}
		if ( ! $phone ) $phone = MI_Field_Schema::normalize_phone( (string) ( $person['buyer_phone'] ?? '' ) );
		return array( 'email' => $email, 'phone' => $phone, 'personal_email' => $personal_email, 'personal_phone' => $personal_phone );
	}

	/** Prenotazioni con almeno un conducente attivo che offre posti. */
	public static function driver_registrations( $event_id ) {
		if ( empty( self::config( $event_id )['enabled'] ) ) return array();
		$registrations = array();
		foreach ( self::rows( $event_id ) as $person ) {
			if ( self::driver_active( $person ) ) $registrations[(int) $person['registration_id']][] = $person;
		}
		return $registrations;
	}

	public static function booking_cards( array $snapshot, array $event, $registration_id, $drivers_only = false, $demo = false, $include_links = true ) {
		if ( empty( $event['travel']['enabled'] ) ) return $snapshot;
		$rows = self::rows( $event['id'] );
		$config = self::config( $event['id'] );
		if ( $demo ) {
			$registration_id = 1;
			$driver = array( 'participant_id' => 1, 'registration_id' => 1, 'event_id' => $event['id'], 'first_name' => 'Conducente', 'last_name' => 'di prova', 'mode' => 'DRIVER', 'state' => 'NONE', 'seats' => 2, 'price_cents' => 0, 'origin' => 'Punto di ritrovo dimostrativo', 'departure_at' => null, 'required_ride' => 0, 'driver_id' => 0, 'companion_of' => 0, 'decision_deadline_at' => null, 'person_status' => 'ACTIVE', 'booking_status' => 'CONFIRMED', 'booking_expires_at' => null, 'capacity_released_at' => null, 'booking_total_cents' => 0, 'buyer_email' => 'conducente@example.invalid', 'buyer_phone' => '060000000' );
			$passenger = array_replace( $driver, array( 'participant_id' => 2, 'registration_id' => 2, 'first_name' => 'Passeggero', 'mode' => 'NEED', 'state' => 'ASSIGNED', 'driver_id' => 1, 'buyer_email' => 'passeggero@example.invalid' ) );
			$rows = array( $driver, $passenger );
			$config['instructions'] = '';
			$config['deadline'] = '';
		}
		$html = '';
		$text = '';
		$participants = array_filter( $rows, static function ( $person ) use ( $registration_id, $drivers_only ) {
			return (int) $person['registration_id'] === (int) $registration_id && 'ACTIVE' === $person['person_status'] && ( ! $drivers_only || self::driver_active( $person ) );
		} );
		if ( ! $drivers_only && count( $participants ) > 1 ) {
			$drivers = array_filter( $participants, array( self::class, 'crew_driver' ) );
			if ( count( $drivers ) === 1 ) {
				$driver = reset( $drivers );
				$companions = array_filter( $participants, static function ( $person ) use ( $driver ) {
					return (int) ( $person['companion_of'] ?? 0 ) === (int) $driver['participant_id'];
				} );
				if ( count( $companions ) === count( $participants ) - 1 ) {
					return self::shared_car_confirmation( $snapshot, $event, $driver, $participants, $config, $include_links, $rows );
				}
			}
		}
		foreach ( $participants as $person ) {
			$name = trim( $person['first_name'] . ' ' . $person['last_name'] );
			$url = '';
			if ( $include_links ) $url = $demo ? MI_Shortcode::url_iscrizione( $event['id'] ) . '#riepilogo-dimostrativo' : self::url( $person['participant_id'] );
			if ( 'OWN' === $person['mode'] && empty( $person['companion_of'] ) ) {
				$label = 'Gestione degli spostamenti di ' . $name;
				$html .= '<p><a href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a></p>';
				$text .= $label . ': ' . $url . "\n";
				continue;
			}
			$driver_offer = 'DRIVER' === $person['mode'] && (int) $person['seats'] > 0 && self::driver_active( $person );
			if ( $driver_offer || 'NEED' === $person['mode'] ) $snapshot['travel_confirmation_buttons'] = true;
			$intro_html = '';
			$intro_text = '';
			if ( $driver_offer && ! $drivers_only ) {
				$offered = (int) $person['seats'];
				$free = self::free_seats( $person, $rows );
				$occupied = max( 0, $offered - $free );
				$thanks = 1 === $offered ? 'Siamo grati per il posto messo a disposizione in auto.' : 'Siamo grati per i ' . $offered . ' posti messi a disposizione in auto.';
				if ( self::departed( $person ) ) {
					$availability = 'La partenza dell’auto è già avvenuta. Non sono disponibili nuovi posti per questo viaggio.';
				} elseif ( $free === $offered ) {
					$availability = 1 === $offered ? 'Al momento è ancora libero l’unico posto offerto.' : 'Al momento sono ancora liberi tutti e ' . $offered . ' i posti offerti.';
				} elseif ( 0 === $free ) {
					$availability = 1 === $offered ? 'Il posto offerto è già assegnato o impegnato in una proposta.' : 'Tutti i ' . $offered . ' posti offerti sono già assegnati o impegnati in una proposta.';
				} else {
					$free_label = 1 === $free ? 'È ancora libero 1 posto su ' . $offered : 'Sono ancora liberi ' . $free . ' posti su ' . $offered;
					$occupied_label = 1 === $occupied ? 'l’altro è già assegnato o impegnato in una proposta.' : 'gli altri ' . $occupied . ' sono già assegnati o impegnati in una proposta.';
					$availability = $free_label . '; ' . $occupied_label;
				}
				$intro_html = '<p>' . esc_html( $thanks ) . '</p><p>' . esc_html( $availability ) . '</p>';
				$intro_text = $thanks . "\n\n" . $availability . "\n\n";
			}
			$travel = $person;
			$external = false;
			ob_start();
			$heading = $drivers_only || count( $participants ) > 1 ? 'Viaggio di ' . $name : ( $driver_offer ? 'Ecco il riepilogo del viaggio' : 'Riepilogo del viaggio' );
			self::render_summary( $travel, $rows, $config, $external, false, $heading, $driver_offer );
			$card = str_replace( array( '<h2>', '<h3>' ), array( '<h2 style="font-family:Arial,Helvetica,sans-serif;font-size:18px;line-height:1.35;margin:0 0 16px;">', '<h3 style="font-family:Arial,Helvetica,sans-serif;font-size:17px;margin:20px 0 10px;">' ), ob_get_clean() );
			$html .= '<div style="border-top:1px solid #dbe1e7;margin-top:24px;padding-top:20px">' . $intro_html . $card
				. ( $driver_offer && ! $drivers_only ? '<p>Per maggiori dettagli può consultare la scheda di viaggio.</p>' : '' )
				. ( $url ? MI_Modello_Email::pulsante_email( count( $participants ) > 1 ? 'Aprire la scheda di viaggio di ' . $name : 'Aprire la scheda di viaggio', $url, $snapshot['identita']['secondary_color'] ?? '' ) : '' ) . '</div>';
			$text .= $intro_text . wp_strip_all_tags( str_replace( array( '</p>', '</li>', '</h2>', '</h3>', '<br>' ), "\n", $card ) ) . "\n";
			if ( $driver_offer && ! $drivers_only ) $text .= "Per maggiori dettagli può consultare la scheda di viaggio.\n";
			if ( $url ) $text .= 'Aprire la scheda di viaggio: ' . $url . "\n";
		}
		$snapshot['html'] .= $html;
		$snapshot['testo'] .= "\n\n" . $text;
		return $snapshot;
	}
	private static function shared_car_confirmation( $snapshot, $event, $driver, $participants, $config, $include_links, $rows = array() ) {
		$standard = ! empty( $snapshot['conferma_iscrizione'] );
		$custom_html = $custom_text = $standard;
		if ( ! $standard ) {
			$count = count( $participants );
			$names = array_map( static function ( $person ) { return trim( $person['first_name'] . ' ' . $person['last_name'] ); }, $participants );
			$list = '<ul><li>' . implode( '</li><li>', array_map( 'esc_html', $names ) ) . '</li></ul>';
			$text_list = "\n- " . implode( "\n- ", $names );
			$title = $event['title'] ?? get_the_title( $event['id'] );
			// I modelli salvati dal wizard conservano integralmente introduzione e dettagli.
			$saved = get_post_meta( $event['id'], '_mi_email_template', true );
			$custom_html = ! empty( $saved['html'] );
			$custom_text = ! empty( $saved['text'] );
			$html = preg_replace( '~(<p\b[^>]*>Buongiorno [^<>]+)\.</p>~u', '$1,</p>', $snapshot['html'], 1 );
			$text = preg_replace( '~^(Buongiorno [^\r\n]+)\.(?=\s|$)~u', '$1,', $snapshot['testo'], 1 );
			$html = preg_replace_callback( '~(?:[Ll]’iscrizione a|la sua iscrizione al|la sua iscrizione all’evento) <strong>' . preg_quote( esc_html( $title ), '~' ) . '</strong> è stata registrata\.(?: Siamo felici che abbia scelto di partecipare\.)?</p>~u', static function () use ( $title, $count, $list ) {
				return 'la sua iscrizione all’evento <strong>' . esc_html( $title ) . '</strong> è stata registrata. Siamo felici che abbia scelto di partecipare. Sono incluse <strong>' . $count . ' persone</strong>:</p>' . $list;
			}, $html, 1, $html_matches );
			$text = preg_replace_callback( '~(?:[Ll]’iscrizione a|la sua iscrizione al|la sua iscrizione all’evento) ' . preg_quote( $title, '~' ) . ' è stata registrata\.(?: Siamo felici che abbia scelto di partecipare\.)?(?=\r?\n|$)~u', static function () use ( $title, $count, $text_list ) {
				return 'la sua iscrizione all’evento ' . $title . ' è stata registrata. Siamo felici che abbia scelto di partecipare. Sono incluse ' . $count . ' persone:' . $text_list;
			}, $text, 1, $text_matches );
			if ( ! $html_matches ) $html .= '<p><strong>Persone che viaggiano nella stessa auto</strong></p>' . $list;
			if ( ! $text_matches ) $text .= "\n\nPersone che viaggiano nella stessa auto:" . $text_list;
			$html = preg_replace( '~<br\s*/?>\s*<strong>Partecipazione:</strong>\s*' . $count . ' partecipanti(?: — Iscrizione)?(?=</p>|<br)~u', '', $html );
			$text = preg_replace( '~\r?\nPartecipazione: ' . $count . ' partecipanti(?: — Iscrizione)?(?=\r?\n|$)~u', '', $text );
			$html = str_replace( '<strong>Dove:</strong>', '<strong>Destinazione:</strong>', $html );
			$text = str_replace( "\nDove: ", "\nDestinazione: ", $text );
		}
		$departure = empty( $driver['departure_at'] ) ? false : strtotime( $driver['departure_at'] . ' UTC' );
		$instructions = trim( $config['instructions'] );
		$origin = $driver['origin'];
		// In alcune prenotazioni storiche il ritrovo compare solo nelle istruzioni.
		if ( ! $departure && preg_match( '/^Appuntamento (?:a|alla|presso) ([^\r\n]+?) alle (?:ore )?(\d{1,2})[.:](\d{2})(?: in punto)?\.?$/iu', $instructions, $match ) ) {
			$start = self::local_timestamp( $event['event_starts_at'] ?? '' );
			if ( $start && wp_date( 'H:i', $start, wp_timezone() ) === sprintf( '%02d:%02d', $match[2], $match[3] ) ) {
				$departure = $start;
				if ( '' === $origin ) $origin = $match[1];
			}
		}
		if ( ! $standard && $custom_html ) $html = $snapshot['html'] . '<p><strong>Persone che viaggiano nella stessa auto</strong></p>' . $list;
		if ( ! $standard && $custom_text ) $text = $snapshot['testo'] . "\n\nPersone che viaggiano nella stessa auto:" . $text_list;
		$details = array();
		if ( $departure ) {
			$short_date = array( self::travel_date( $departure ), wp_date( 'd/m/Y, H:i', $departure, wp_timezone() ) );
			foreach ( $short_date as $date ) {
				if ( ! $custom_html ) $html = str_replace( '<strong>Quando:</strong> ' . $date . '<br>', '', $html );
				if ( ! $custom_text ) $text = str_replace( "\nQuando: " . $date . "\n", "\n", $text );
			}
			$remaining = self::additional_departure_instructions( $instructions, $origin, wp_date( 'H:i', $departure, wp_timezone() ) );
			$precise = $remaining !== $instructions && preg_match( '/in punto/iu', $instructions );
			$meeting = trim( $origin . ', ' . self::travel_date( $departure ), ', ' );
			$details[] = '<strong>Appuntamento:</strong> ' . esc_html( $meeting ) . ( $precise ? ' in punto' : '' );
			$instructions = $remaining;
		}
		if ( $instructions !== '' ) $details[] = nl2br( esc_html( $instructions ) );
		$details[] = '<strong>Trasferimento:</strong> in auto con ' . esc_html( trim( $driver['first_name'] . ' ' . $driver['last_name'] ) );
		if ( (int) $driver['seats'] > 0 ) {
			$details[] = 'Posti offerti ad altri iscritti: ' . (int) $driver['seats'] . '.';
			foreach ( $rows as $passenger ) {
				if ( (int) ( $passenger['driver_id'] ?? 0 ) !== (int) $driver['participant_id'] || ! self::admitted( $passenger ) ) continue;
				$assigned = 'ASSIGNED' === $passenger['state'];
				if ( ! $assigned && ( 'OFFERED' !== $passenger['state'] || strtotime( $passenger['offer_expires_at'] . ' UTC' ) <= time() ) ) continue;
				$details[] = ( $assigned ? 'Posto confermato per ' : 'Posto riservato in attesa di risposta per ' ) . esc_html( trim( $passenger['first_name'] . ' ' . $passenger['last_name'] ) ) . '.';
			}
			$details[] = 'Posti ancora liberi: ' . self::free_seats( $driver, $rows ) . '.';
		}
		if ( (int) $driver['seats'] > 0 && (int) $driver['price_cents'] > 0 ) $details[] = 'Rimborso previsto per ogni posto offerto: ' . number_format( $driver['price_cents'] / 100, 2, ',', '.' ) . ' € per l’intero viaggio di andata e ritorno.';
		if ( $standard ) {
			$snapshot['viaggio_auto'] = array(
				'righe' => array_map( static function ( $line ) {
					return html_entity_decode( strip_tags( $line ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
				}, $details ),
				'url' => $include_links ? self::url( $driver['participant_id'] ) : '',
			);
			return $snapshot;
		}
		$html .= '<p>' . implode( '<br>', $details ) . '</p>';
		$text .= "\n\n" . html_entity_decode( strip_tags( implode( "\n", $details ) ), ENT_QUOTES, 'UTF-8' );
		if ( $include_links ) {
			$url = self::url( $driver['participant_id'] );
			$html .= MI_Modello_Email::pulsante_email( 'Aprire la scheda di viaggio', $url, $snapshot['identita']['secondary_color'] ?? '' );
			$text .= "\n\nAprire la scheda di viaggio: " . $url;
		}
		$snapshot['html'] = $html;
		$snapshot['testo'] = $text;
		$snapshot['shared_car_confirmation'] = true;
		$snapshot['cancellation_before_event'] = true;
		return $snapshot;
	}
	protected static function notice_paragraphs( $message ) {
		return implode( '', array_map( static function ( $paragraph ) {
			$html = preg_replace( '~\b(?:\d{2}/\d{2}/\d{4} |\d{1,2}º? \p{L}+ \d{4}(?: alle ore |, ore ))\d{2}:\d{2}\b~u', '<strong>$0</strong>', esc_html( $paragraph ) );
			return '<p>' . nl2br( $html, false ) . '</p>';
		}, preg_split( '/\n\s*\n/', trim( (string) $message ) ) ) );
	}
	protected static function notify_locked( array $row, $subject, $message, array $management = array(), $secretariat = false, $html = null ) {
		if ( ! $secretariat && empty( $row['buyer_email'] ) ) return;
		global $wpdb;
		if ( ! $management && ! $secretariat ) $management = array( array( 'participant_id' => (int) $row['participant_id'], 'name' => '' ) );
		$html = $html ?? self::notice_paragraphs( $message );
		$text = $message;
		$actions = array();
		foreach ( $management as $person ) {
			$name = trim( (string) ( $person['name'] ?? '' ) );
			$label = trim( (string) ( $person['label'] ?? '' ) );
			if ( ( isset( $person['offer'] ) && '' === $label ) || 'Passaggio disponibile' === $subject || 'È disponibile un nuovo passaggio' === $subject ) {
				$label = 'Rispondere alla proposta per ' . ( $name ?: trim( ( $row['first_name'] ?? '' ) . ' ' . ( $row['last_name'] ?? '' ) ) );
			}
			$actions[] = array( 'label' => $label ? $label : ( $name ? $name . ' – gestione degli spostamenti' : 'Gestione degli spostamenti' ), 'url' => self::url( $person['participant_id'] ) );
		}
		$event_id = ! empty( $row['event_id'] ) ? (int) $row['event_id'] : (int) $wpdb->get_var( $wpdb->prepare( "SELECT event_id FROM {$wpdb->prefix}mi_registrations WHERE id=%d", $row['registration_id'] ) ); self::check();
		$snapshot = MI_Modello_Email::crea_istantanea_istituzionale( $event_id, $subject, $subject, $html, $text, $actions, ! $secretariat );
		foreach ( $management as $person ) {
			if ( isset( $person['offer'] ) ) $snapshot['travel_offers'][] = $person['offer'];
			if ( isset( $person['assignment'] ) ) $snapshot['travel_assignments'][] = array_merge( $person['assignment'], array( 'url' => self::url( $person['participant_id'] ) ) );
		}
		if ( empty( $snapshot['travel_offers'] ) && 'Passaggio disponibile' === $subject && 'OFFERED' === ( $row['state'] ?? '' ) )
			$snapshot['travel_offers'][] = self::offer_block( $row, $message, $html );
		if ( 'ASSIGNED' === ( $row['state'] ?? '' ) && ! empty( $row['driver_id'] ) && ( in_array( $subject, array( 'Passaggio assegnato', 'Posto in auto assegnato' ), true ) || 0 === strpos( $subject, 'Richiesta di passaggio – ' ) ) ) {
			$snapshot['travel_assignments'][] = self::offer_block( $row, $message, $html );
		}
		self::enqueue_notice_locked( $row, $event_id, $snapshot, $secretariat );
	}
	private static function enqueue_notice_locked( $row, $event_id, $snapshot, $secretariat ) {
		global $wpdb;
		if ( get_post_meta( $event_id, '_mi_event_cancellation_job', true ) || get_post_meta( $event_id, '_mi_event_cancelled_at', true ) ) return;
		$status = MI_Spedizione_Email::stato_nuova_email( $snapshot );
		$recipient = $secretariat ? MI_Spedizione_Email::destinatario_evento( $event_id ) : $row['buyer_email'];
		if ( null !== self::$batched_notices ) {
			$key = ( $secretariat ? 'office|' : 'participant|' ) . strtolower( trim( $recipient ) );
			if ( isset( self::$batched_notices[$key] ) ) {
				$combined = &self::$batched_notices[$key]['snapshot'];
				if ( ! isset( $combined['travel_notices'] ) ) $combined['travel_notices'] = array( self::notice_content( $combined ) );
				$combined['travel_notices'][] = self::notice_content( $snapshot );
				$combined['travel_offers'] = array_merge( $combined['travel_offers'] ?? array(), $snapshot['travel_offers'] ?? array() );
				$combined['travel_assignments'] = array_merge( $combined['travel_assignments'] ?? array(), $snapshot['travel_assignments'] ?? array() );
				$combined['html'] .= '<hr>' . $snapshot['html'];
				$combined['testo'] .= "\n\n" . $snapshot['testo'];
				$combined['azioni'] = array_values( array_column( array_merge( $combined['azioni'] ?? array(), $snapshot['azioni'] ?? array() ), null, 'url' ) );
				$combined['oggetto'] = $combined['titolo'] = $combined['preheader'] = 'Aggiornamento dei passaggi';
			} else {
				self::$batched_notices[$key] = compact( 'row', 'snapshot', 'secretariat' );
			}
			return;
		}
		self::check( $wpdb->insert( $wpdb->prefix . 'mi_email_outbox', array( 'registration_id' => $row['registration_id'], 'recipient' => $recipient, 'template_type' => 'TRAVEL_UPDATE', 'payload_json' => wp_json_encode( array( 'email_preview' => $snapshot ) ), 'status' => $status, 'created_at' => current_time( 'mysql', true ) ) ) );
	}
	private static function notify_ride_request_locked( $event_id, $id, $requested_origin, $pause_reason, $withdrawn_driver_id = 0 ) {
		$rows = self::rows( $event_id, true );
		$people = array_column( $rows, null, 'participant_id' );
		$row = $people[$id];
		$title = sanitize_text_field( get_the_title( $event_id ) );
		$trip = 0 === strpos( $title, 'Gita ' );
		$origin = str_replace( "'", '’', $requested_origin );
		$departure = $origin ? ' con partenza da <strong>' . esc_html( $origin ) . '</strong>' : '';
		$intro = '<strong>' . esc_html( trim( $row['first_name'] . ' ' . $row['last_name'] ) ) . '</strong> ha richiesto un passaggio' . $departure
			. ( $trip ? ' per la ' : ' per l’evento ' ) . '<strong>' . esc_html( $trip ? lcfirst( $title ) : $title ) . '</strong>.';
		$name = esc_html( $row['first_name'] );
		if ( 'OFFERED' === $row['state'] ) {
			$outcome = 'È stato proposto un passaggio ' . ( preg_match( '/^a/iu', $row['first_name'] ) ? 'ad ' : 'a ' ) . $name . '.';
		} elseif ( 'ASSIGNED' === $row['state'] ) {
			$driver = $people[$row['driver_id']];
			$outcome = ( preg_match( '/^a/iu', $row['first_name'] ) ? 'Ad ' : 'A ' ) . $name . ' è stato assegnato un posto offerto da <strong>' . esc_html( trim( $driver['first_name'] . ' ' . $driver['last_name'] ) ) . '</strong> (prenotazione <strong>' . esc_html( $driver['order_code'] ) . '</strong>).';
		} elseif ( in_array( $row['booking_status'], array( 'WAITLISTED', 'WAITLIST_OFFERED' ), true ) ) {
			$outcome = 'Per proporre un passaggio occorre prima confermare il posto in lista d’attesa per l’evento.';
		} elseif ( $pause_reason ) {
			$outcome = $pause_reason;
		} elseif ( ! self::admitted( $row ) ) {
			$outcome = 'La partecipazione all’evento non è attiva e non consente di proporre un passaggio.';
		} else {
			$from = $origin ? ' con partenza da ' . esc_html( $origin ) : '';
			$outcome = 'Al momento nessuno ha offerto un passaggio' . $from . '.';
			foreach ( $rows as $driver ) {
				if ( self::driver_bookable( $driver ) && ( ! $origin || 0 === strcasecmp( $requested_origin, $driver['origin'] ) ) ) {
					$outcome = 'I posti offerti' . $from . ' sono già tutti assegnati o riservati.';
					break;
				}
			}
		}
		$subject = 'Richiesta di passaggio – ' . $title;
		if ( $withdrawn_driver_id ) {
			$message = 'Richiesta di ' . trim( $row['first_name'] . ' ' . $row['last_name'] ) . '.';
		} else {
			$message = 'L’iscrizione di ' . trim( $row['first_name'] . ' ' . $row['last_name'] ) . ' prevedeva il viaggio con mezzi propri. Ora include una richiesta di passaggio' . ( $origin ? ' con partenza da ' . $origin : '' ) . '.';
		}
		if ( in_array( $row['state'], array( 'OFFERED', 'ASSIGNED' ), true ) ) {
			$driver = $people[$row['driver_id']];
			$message .= "\n\n" . ( 'OFFERED' === $row['state'] ? 'È disponibile un posto' : 'Il posto è assegnato' ) . ' in auto con ' . trim( $driver['first_name'] . ' ' . $driver['last_name'] ) . '. ' . self::describe( $row ) . '.' . self::driver_contact_text( $driver );
			if ( 'OFFERED' === $row['state'] ) $message .= ' Apra la scheda di viaggio per accettare o rifiutare entro il ' . MI_Email_Date::utc( $row['offer_expires_at'] ) . '.';
		} elseif ( 'WAITING' === $row['state'] ) {
			$message .= "\n\nLa richiesta è in attesa. " . html_entity_decode( strip_tags( $outcome ), ENT_QUOTES, 'UTF-8' );
		} else {
			$message .= "\n\n" . html_entity_decode( strip_tags( $outcome ), ENT_QUOTES, 'UTF-8' );
		}
		$message .= ! empty( $row['required_ride'] )
			? "\n\nIl passaggio è necessario per partecipare." . ( 'WAITING' === $row['state'] || 'OFFERED' === $row['state'] ? ' Se entro il termine non viene assegnato un posto, la partecipazione viene annullata.' : '' )
			: "\n\nIl passaggio è facoltativo. È possibile partecipare anche raggiungendo l’evento con mezzi propri.";
		if ( 'WAITING' === $row['state'] ) {
			$config = self::config( $event_id );
			$deadline = self::local_timestamp( $config['deadline'] );
			if ( $deadline ) $message .= "\n\nTermine delle assegnazioni: " . self::travel_date( $deadline ) . '.';
		}

		$html = null;
		if ( 'OFFERED' === $row['state'] ) list( $message, $html ) = self::offer_message( $row, $people[$row['driver_id']] );
		if ( 'PENDING_PAYMENT' === $row['booking_status'] ) self::append_payment_details( $row, $message, $html );
		self::notify_locked( $row, 'OFFERED' === $row['state'] ? 'Passaggio disponibile' : $subject, $message, array(), false, $html );
		$text = html_entity_decode( strip_tags( $intro . "\n\n" . $outcome ), ENT_QUOTES, 'UTF-8' );
		if ( $withdrawn_driver_id ) {
			$intro = '<strong>' . esc_html( trim( $row['first_name'] . ' ' . $row['last_name'] ) ) . '</strong>';
			$text = wp_strip_all_tags( $intro . ': ' . $outcome );
		}
		$snapshot = MI_Modello_Email::crea_istantanea_istituzionale( $event_id, $subject, '', '<p>' . $intro . '</p><p>' . $outcome . '</p>', $text );
		self::enqueue_notice_locked( $row, $event_id, $snapshot, true );
	}
	private static function queue_update( array &$queue, array $row, $subject, $message, $html = null ) {
		$key = (int) $row['registration_id'];
		if ( ! isset( $queue[$key] ) ) $queue[$key] = array( 'row' => $row, 'subject' => $subject, 'messages' => array(), 'management' => array() );
		elseif ( $queue[$key]['subject'] !== $subject ) $queue[$key]['subject'] = 'Aggiornamento dei passaggi';
		$name = trim( (string) ( $row['first_name'] ?? '' ) . ' ' . (string) ( $row['last_name'] ?? '' ) );
		if ( null !== $html ) $queue[$key]['html'][$message] = $html;
		$queue[$key]['messages'][] = ( $name && 'Passaggio disponibile' !== $subject && null === $html ? $name . ': ' : '' ) . $message;
		$queue[$key]['management'][(int) $row['participant_id']] = array( 'participant_id' => (int) $row['participant_id'], 'name' => $name );
		if ( 'OFFERED' === ( $row['state'] ?? '' ) && $html ) $queue[$key]['management'][(int) $row['participant_id']]['offer'] = self::offer_block( $row, $message, $html );
	}
	protected static function offer_block( $row, $text, $html ) {
		return array_intersect_key( $row, array_flip( array( 'participant_id', 'driver_id', 'offer_revision', 'offer_expires_at' ) ) ) + array( 'text' => sanitize_textarea_field( $text ), 'html' => MI_Modello_Email::sanitizza_html_email( $html ), 'url' => self::url( $row['participant_id'] ) );
	}
	private static function notice_content( $snapshot ) {
		return array_intersect_key( $snapshot, array_flip( array( 'html', 'testo', 'azioni', 'travel_offers', 'travel_assignments' ) ) );
	}
	private static function shared_offer_details( &$notices ) {
		if ( count( $notices ) < 2 ) return;
		foreach ( $notices as $notice ) {
			if ( 1 !== substr_count( $notice['html'], 'è disponibile un passaggio per ' ) ) return;
		}
		preg_match_all( '~<p>(?:Buongiorno|Partenza da |Per concordare i dettagli del viaggio|Il posto è riservato fino alla scadenza).*?</p>~su', $notices[0]['html'], $matches );
		$shared_html = array();
		$shared_text = array();
		foreach ( $matches[0] as $paragraph ) {
			$text = html_entity_decode( strip_tags( str_replace( '<br>', "\n", $paragraph ) ), ENT_QUOTES, 'UTF-8' );
			foreach ( $notices as $notice ) {
				if ( 1 !== substr_count( $notice['html'], $paragraph ) || 1 !== substr_count( $notice['testo'], $text ) ) continue 2;
			}
			$greeting = 0 === strpos( $paragraph, '<p>Buongiorno' );
			foreach ( $notices as $index => &$notice ) {
				if ( $greeting && 0 === $index ) continue;
				$notice['html'] = str_replace( $paragraph, '', $notice['html'] );
				$notice['testo'] = trim( preg_replace( "/\n{3,}/", "\n\n", str_replace( $text, '', $notice['testo'] ) ) );
			}
			unset( $notice );
			if ( ! $greeting ) {
				$shared_html[] = $paragraph;
				$shared_text[] = $text;
			}
		}
		if ( $shared_html ) {
			$notices[] = array( 'html' => '<p><strong>Per tutte le proposte</strong></p>' . implode( '', $shared_html ), 'testo' => "Per tutte le proposte\n\n" . implode( "\n\n", $shared_text ) );
		}
	}
	public static function refresh_offer_blocks( &$snapshot, $event_id, $people = null ) {
		if ( ! empty( $snapshot['travel_notices'] ) ) {
			$people = array_column( self::rows( $event_id ), null, 'participant_id' );
			$remaining = array();
			$actions = array();
			foreach ( $snapshot['travel_notices'] as $notice ) {
				if ( ! self::refresh_offer_blocks( $notice, $event_id, $people ) ) continue;
				$remaining[] = $notice;
				foreach ( $notice['azioni'] ?? array() as $action ) $actions[$action['url']] = $action;
			}
			self::shared_offer_details( $remaining );
			$snapshot['html'] = implode( '<hr>', array_column( $remaining, 'html' ) );
			$snapshot['testo'] = implode( "\n\n", array_column( $remaining, 'testo' ) );
			$snapshot['azioni'] = array_values( $actions );
			unset( $snapshot['travel_notices'], $snapshot['travel_assignments'], $snapshot['travel_offers'] );
			return (bool) $remaining;
		}
		if ( empty( $snapshot['travel_offers'] ) && empty( $snapshot['travel_assignments'] ) ) return true;
		$people = $people ?? array_column( self::rows( $event_id ), null, 'participant_id' );
		$blocks = $snapshot['travel_offers'] ?? array();
		foreach ( $snapshot['travel_assignments'] ?? array() as $assignment ) $blocks[] = $assignment + array( 'assigned' => true );
		foreach ( $blocks as $block ) {
			$row = $people[$block['participant_id']] ?? null;
			$driver = $people[$block['driver_id']] ?? null;
			if ( ! empty( $block['assigned'] ) && $row && $driver && self::admitted( $row ) && self::crew_driver( $driver ) && 'ASSIGNED' === $row['state'] && (int) $row['driver_id'] === (int) $block['driver_id'] && (int) $row['offer_revision'] === (int) $block['offer_revision'] ) continue;
			if ( empty( $block['assigned'] ) && $row && $driver && self::admitted( $row ) && self::driver_bookable( $driver ) && 'OFFERED' === $row['state'] && (int) $row['driver_id'] === (int) $block['driver_id'] && (int) $row['offer_revision'] === (int) $block['offer_revision'] && $row['offer_expires_at'] === $block['offer_expires_at'] && strtotime( $row['offer_expires_at'] . ' UTC' ) > time() ) continue;
			if ( false === strpos( $snapshot['html'], $block['html'] ) || false === strpos( $snapshot['testo'], $block['text'] ) ) return false;
			$snapshot['html'] = str_replace( $block['html'], '', $snapshot['html'] );
			$snapshot['testo'] = str_replace( $block['text'], '', $snapshot['testo'] );
			$snapshot['azioni'] = array_values( array_filter( $snapshot['azioni'] ?? array(), static function ( $action ) use ( $block ) { return $action['url'] !== $block['url']; } ) );
		}
		unset( $snapshot['travel_offers'], $snapshot['travel_assignments'] );
		return '' !== trim( $snapshot['testo'] );
	}
	private static function flush_updates( array $queue, array $lost_rides = array() ) {
		foreach ( $lost_rides as $loss ) {
			$row = $loss['row'];
			$required = ! empty( $row['required_ride'] );
			$status = $required ? 'La sua partecipazione all’evento resta riservata' : 'La sua iscrizione all’evento resta attiva';
			if ( self::event_requires_payment( $row ) ) $status .= $required ? ' e il pagamento rimane sospeso' : ' e le scadenze di pagamento restano invariate';
			$previous = $loss['assigned'] ? 'ASSIGNED' : 'OFFERED';
			$ride = $loss['assigned'] ? 'il passaggio che lei aveva accettato' : self::lost_ride_description( $previous );
			$notice = empty( $loss['unavailable_driver'] ) ? 'il conducente ha ritirato ' . $ride : 'Il passaggio di ' . esc_html( trim( $row['first_name'] . ' ' . $row['last_name'] ) ) . ' con ' . esc_html( $loss['unavailable_driver'] ) . ' non è più disponibile';
			$html = '<p>Buongiorno ' . esc_html( trim( $row['first_name'] . ' ' . $row['last_name'] ) ) . ',</p><p>' . $notice . ' per <strong>' . esc_html( get_the_title( $row['event_id'] ) ) . '</strong>.';
			if ( ! empty( $row['decision_deadline_at'] ) ) {
				$html .= ' Non c’è più tempo per proporle un altro passaggio.</p>' . self::loss_decision_html( $row, false );
				if ( self::event_requires_payment( $row ) ) $html .= '<p>' . ( $required ? 'Il pagamento rimane sospeso in attesa della sua scelta.' : 'Le scadenze di pagamento restano invariate.' ) . '</p>';
			} else {
				$html .= '</p><p>' . esc_html( $status ) . '.</p><p>Al momento non ci sono altri posti disponibili. Continueremo a cercare fino al termine delle assegnazioni' . ( ( $term = self::local_timestamp( self::config( $row['event_id'] )['deadline'] ) ) ? ' del <strong>' . esc_html( self::travel_date( $term ) ) . '</strong>' : '' ) . '. ' . ( $required ? 'Senza un passaggio assegnato entro quel termine la partecipazione sarà annullata.' : 'Senza un passaggio potrà partecipare con mezzi propri.' ) . ' Se troveremo un posto per lei, riceverà una nuova proposta.</p>';
			}
			$message = trim( html_entity_decode( strip_tags( str_replace( '</p>', "\n\n", $html ) ), ENT_QUOTES, 'UTF-8' ) );
			$buyer = trim( ( $row['buyer_first_name'] ?? '' ) . ' ' . ( $row['buyer_last_name'] ?? '' ) );
			$name = trim( $row['first_name'] . ' ' . $row['last_name'] );
			if ( $buyer && $buyer !== $name ) {
				$html = strtr( $html, array(
					'che le avevamo proposto' => 'precedentemente proposto',
					'che arriverà con mezzi propri' => 'che ' . esc_html( $name ) . ' arriverà con mezzi propri',
					'Può raggiungere il luogo' => esc_html( $name ) . ' può raggiungere il luogo',
					'proporle un altro passaggio' => 'proporre un altro passaggio a ' . esc_html( $name ),
					'Senza un passaggio potrà' => 'Senza un passaggio ' . esc_html( $name ) . ' potrà',
				) );
				$html = str_replace( array( 'Buongiorno ' . esc_html( $name ) . ',', 'il conducente ha ritirato', 'che lei aveva accettato', 'per lei' ), array( 'Buongiorno ' . esc_html( $buyer ) . ',', 'per ' . esc_html( $name ) . ' il conducente ha ritirato', 'precedentemente accettato', 'per ' . esc_html( $name ) ), $html );
				$html = strtr( $html, array( 'La sua partecipazione' => 'La partecipazione di ' . esc_html( $name ), 'la sua partecipazione' => 'la partecipazione di ' . esc_html( $name ), 'La sua iscrizione' => 'L’iscrizione di ' . esc_html( $name ), 'il suo posto' => 'il posto di ' . esc_html( $name ), 'della sua scelta' => 'della risposta' ) );
				$message = trim( html_entity_decode( strip_tags( str_replace( '</p>', "\n\n", $html ) ), ENT_QUOTES, 'UTF-8' ) );
			}
			self::queue_update( $queue, $row, self::lost_ride_subject( $previous ), $message, $html );
		}
		foreach ( $queue as $notice ) {
			$management = array_values( $notice['management'] );
			$messages = array_unique( $notice['messages'] );
			$name = 1 === count( $management ) ? $management[0]['name'] : '';
			if ( 'Posto auto liberato' === $notice['subject'] && '' !== $name ) {
				$prefix = $name . ': ';
				$messages = array_map( static function ( $message ) use ( $prefix ) {
					return 0 === strpos( $message, $prefix ) ? substr( $message, strlen( $prefix ) ) : $message;
				}, $messages );
				array_unshift( $messages, 'Buongiorno ' . $name . ',' );
			}
			$html = null;
			if ( ! empty( $notice['html'] ) ) {
				$html = '';
				foreach ( $messages as $message ) $html .= $notice['html'][$message] ?? self::notice_paragraphs( $message );
			}
			self::notify_locked( $notice['row'], $notice['subject'], implode( "\n", $messages ), $management, false, $html );
		}
	}
	public static function needs_ride_locked( $registration_id ) {
		global $wpdb;
		$value = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}mi_travel t JOIN {$wpdb->prefix}mi_participants p ON p.id=t.participant_id WHERE t.registration_id=%d AND p.status='ACTIVE' AND t.required_ride=1 AND t.state<>'ASSIGNED'", $registration_id ) ); self::check();
		return (int) $value > 0;
	}
	private static function additional_departure_instructions( $instructions, $origin, $departure ) {
		$instructions = trim( $instructions );
		if ( ! $origin || ! $departure ) return $instructions;

		// Ometti solo una riga che ripete luogo e ora. Conserva indirizzi, eccezioni e altre indicazioni.
		$normalize_place = static function ( $place ) {
			$place = preg_replace( '/[’‘]/u', "'", trim( $place ) );
			return strtolower( preg_replace( '/^parrocchia\s+/iu', '', $place ) );
		};
		$lines = preg_split( '/\R/u', $instructions );
		foreach ( $lines as $key => $line ) {
			if ( ! preg_match( '/^\s*(?:appuntamento|ritrovo|partenza)\s+(?:a|alla|presso)\s+(.+?)\s+alle\s+(?:ore\s+)?(\d{1,2})[.:](\d{2})(?:\s+in punto)?\s*\.?\s*$/iu', $line, $matches ) ) continue;
			$time = sprintf( '%02d:%02d', (int) $matches[2], (int) $matches[3] );
			if ( $time === substr( $departure, -5 ) && $normalize_place( $matches[1] ) === $normalize_place( $origin ) ) unset( $lines[$key] );
		}
		return trim( implode( "\n", $lines ) );
	}
	protected static function describe( array $row ) {
		return $row['origin'] . ' · ' . MI_Email_Date::utc( $row['departure_at'] ) . ( (int) $row['price_cents'] > 0 ? ' · ' . number_format( (int) $row['price_cents'] / 100, 2, ',', '.' ) . ' € per persona, andata e ritorno, direttamente al conducente' : '' );
	}
	protected static function late_offer_warning( $row, $deadline ) {
		if ( ! $deadline || $deadline > time() || empty( $row['required_ride'] ) || 'OFFERED' !== $row['state'] || 'TRAVEL_PENDING' !== $row['booking_status'] ) return '';
		$name = trim( $row['first_name'] . ' ' . $row['last_name'] );
		return 'Per mantenere la partecipazione di ' . $name . ', accetti il passaggio entro il ' . self::travel_date( strtotime( $row['offer_expires_at'] . ' UTC' ) ) . '. Se rifiuta o non risponde entro la scadenza, la partecipazione di ' . $name . ' sarà annullata automaticamente.';
	}
	protected static function travel_date( $timestamp ) {
		return MI_Email_Date::utc( gmdate( 'Y-m-d H:i:s', $timestamp ) );
	}
	private static function offer_message( array $row, array $driver ) {
		$departure = self::travel_date( strtotime( $row['departure_at'] . ' UTC' ) );
		$expires = self::travel_date( strtotime( $row['offer_expires_at'] . ' UTC' ) );
		$name = trim( $row['first_name'] . ' ' . $row['last_name'] );
		$buyer = trim( ( $row['buyer_first_name'] ?? '' ) . ' ' . ( $row['buyer_last_name'] ?? '' ) );
		$html = '<p>Buongiorno' . ( $buyer ? ' ' . esc_html( $buyer ) : '' ) . ',</p>'
			. '<p>Per <strong>' . esc_html( $name ) . '</strong> è disponibile un passaggio per ' . esc_html( get_the_title( $row['event_id'] ) ) . ( trim( ( $driver['first_name'] ?? '' ) . ' ' . ( $driver['last_name'] ?? '' ) ) ? ' con ' . esc_html( trim( $driver['first_name'] . ' ' . $driver['last_name'] ) ) : '' ) . '.</p>'
			. '<p><strong>Può accettare o rifiutare il passaggio entro il ' . esc_html( $expires ) . '</strong>.</p>'
			. '<p>Partenza da <strong>' . esc_html( $row['origin'] . ', il ' . $departure ) . '</strong>.</p>'
			. '<p>' . self::ride_reimbursement_html( $row['price_cents'] ) . '</p>';
		$contacts = array();
		$email = sanitize_email( $driver['buyer_email'] ?? '' );
		if ( $email ) $contacts[] = '<strong>Email:</strong> <a href="' . esc_url( 'mailto:' . $email ) . '">' . esc_html( $email ) . '</a>';
		if ( ! empty( $driver['buyer_phone'] ) ) $contacts[] = '<strong>Telefono:</strong> ' . self::phone_link( $driver['buyer_phone'] );
		if ( $contacts ) $html .= '<p>Per concordare i dettagli del viaggio, può contattare il referente della prenotazione:<br>' . implode( '<br>', $contacts ) . '</p>';
		$html .= '<p>Il posto è riservato fino alla scadenza. Senza risposta tornerà disponibile.</p>';
		$config = self::config( $row['event_id'] );
		$html .= self::participation_outcome( $row, self::local_timestamp( $config['deadline'] ), $buyer && $buyer !== $name ? $name : '' );
		$text = trim( html_entity_decode( strip_tags( str_replace( array( '</p>', '<br>' ), array( "\n\n", "\n" ), $html ) ), ENT_QUOTES, 'UTF-8' ) );
		return array( $text, $html );
	}
	private static function participation_outcome( array $row, $deadline, $participant = '' ) {
		if ( ! empty( $row['required_ride'] ) ) {
			$intro = 'Poiché ha indicato che il passaggio è necessario per partecipare, <strong>il suo posto all’evento resta riservato in attesa della conferma del passaggio</strong>.';
			$outcome = 'la sua partecipazione all’evento sarà annullata';
		} else {
			$intro = 'Poiché ha indicato di poter partecipare anche senza un passaggio, <strong>la sua iscrizione all’evento resta attiva</strong>.';
			$outcome = 'dovrà raggiungere il luogo dell’evento con mezzi propri';
		}
		if ( '' !== $participant ) {
			$person = esc_html( $participant );
			$intro = ! empty( $row['required_ride'] ) ? 'Per ' . $person . ' il passaggio è necessario. <strong>Il posto all’evento resta riservato in attesa della conferma del passaggio</strong>.' : '<strong>L’iscrizione di ' . $person . ' resta attiva</strong> anche senza passaggio.';
			$outcome = ! empty( $row['required_ride'] ) ? 'la partecipazione di ' . $person . ' all’evento sarà annullata' : $person . ' dovrà raggiungere il luogo dell’evento con mezzi propri';
		}
		$when = $deadline ? 'entro il <strong>' . esc_html( self::travel_date( $deadline ) ) . '</strong>, termine delle assegnazioni,' : 'al termine delle assegnazioni';
		return '<p>' . $intro . '</p><p>Se ' . $when . ' non avrà un passaggio confermato, <strong>' . $outcome . '</strong>.</p>';
	}
	private static function ride_reimbursement_html( $cents ) {
		return (int) $cents > 0
			? 'È previsto un rimborso spese di <strong>' . number_format( $cents / 100, 2, ',', '.' ) . ' € a persona per l’intero viaggio di andata e ritorno</strong>, da versare direttamente al conducente.'
			: 'Per questo passaggio non è previsto alcun rimborso spese.';
	}
	private static function append_payment_details( $row, &$message, &$html ) {
		global $wpdb;
		$id = (int) $row['registration_id'];
		$registration = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}mi_registrations WHERE id=%d FOR UPDATE", $id ), ARRAY_A );
		self::check();
		if ( ! $registration || 'PENDING_PAYMENT' !== $registration['status'] ) return;
		$payments = self::check( $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}mi_payments WHERE registration_id=%d ORDER BY id", $id ), ARRAY_A ) );
		$position = MI_Payment_People::read( $registration, $payments );
		$note = 'Il pagamento della prenotazione è aperto.';
		if ( ! empty( $position['ready'] ) ) {
			$active = array_filter( $position['people'], static function ( $person ) { return $person['active']; } );
			$due = array_sum( array_column( $active, 'DEPOSIT_BALANCE' === $registration['economic_mode'] ? 'deposit_missing' : 'balance' ) );
			$note .= ' Importo ancora da versare: ' . number_format( $due / 100, 2, ',', '.' ) . ' €.';
		}
		if ( ! empty( $registration['payment_deadline_at'] ) ) $note .= ' Pagamento entro il ' . self::travel_date( strtotime( $registration['payment_deadline_at'] . ' UTC' ) ) . '.';
		$url = MI_Portal::status_url( $id, $registration['order_code'], $registration['buyer_email'] );
		$html = ( $html ?? self::notice_paragraphs( $message ) ) . '<p>' . esc_html( $note ) . ' <a href="' . esc_url( $url ) . '">Riepilogo e pagamento</a></p>';
		$message .= "\n\n" . $note . ' Riepilogo e pagamento: ' . $url;
	}
	private static function buyer_name( $row ) {
		$name = trim( ( $row['buyer_first_name'] ?? '' ) . ' ' . ( $row['buyer_last_name'] ?? '' ) );
		return $name ?: trim( $row['first_name'] . ' ' . $row['last_name'] );
	}
	private static function notify_accepted_ride_locked( array $row, $status ) {
		$departure = MI_Email_Date::utc( $row['departure_at'] );
		$outcome = 'CONFIRMED' === $status ? 'Il suo posto in auto e la sua partecipazione all’evento sono confermati.' : 'Il suo posto in auto è confermato.';
		$paragraphs = array(
			'Buongiorno ' . esc_html( trim( $row['first_name'] . ' ' . $row['last_name'] ) ) . ',',
			'abbiamo registrato la sua accettazione del passaggio per <strong>' . esc_html( get_the_title( $row['event_id'] ) ) . '</strong>. <strong>' . $outcome . '</strong>',
			'La partenza è prevista da <strong>' . esc_html( $row['origin'] . ' il ' . $departure ) . '</strong>.',
			self::ride_reimbursement_html( $row['price_cents'] ),
		);
		$person = trim( $row['first_name'] . ' ' . $row['last_name'] );
		$buyer = trim( ( $row['buyer_first_name'] ?? '' ) . ' ' . ( $row['buyer_last_name'] ?? '' ) );
		if ( $buyer && $buyer !== $person ) {
			$paragraphs[0] = 'Buongiorno ' . esc_html( $buyer ) . ',';
			$paragraphs[1] = 'Il passaggio per ' . esc_html( $person ) . ' è confermato per ' . esc_html( get_the_title( $row['event_id'] ) ) . '.' . ( 'CONFIRMED' === $status ? ' Anche la partecipazione all’evento è confermata.' : '' );
		}
		if ( 'TRAVEL_PENDING' === $status ) {
			global $wpdb;
			$waiting = $wpdb->get_col( $wpdb->prepare( "SELECT CONCAT_WS(' ',p.first_name,p.last_name) FROM {$wpdb->prefix}mi_travel t JOIN {$wpdb->prefix}mi_participants p ON p.id=t.participant_id WHERE t.registration_id=%d AND p.status='ACTIVE' AND t.required_ride=1 AND t.state<>'ASSIGNED' ORDER BY p.id", $row['registration_id'] ) );
			self::check();
			if ( $waiting ) $paragraphs[] = 'Si attende ancora la conferma del passaggio per ' . esc_html( implode( ', ', $waiting ) ) . '.';
		}
		$drivers = array_column( self::rows( $row['event_id'] ), null, 'participant_id' );
		if ( isset( $drivers[$row['driver_id']] ) ) $paragraphs[] = self::driver_contact_html( $drivers[$row['driver_id']] );
		$paragraphs[] = 'Può consultare il riepilogo del viaggio e i contatti del conducente nella pagina <strong>Gestione degli spostamenti</strong>.';
		$html = '<p>' . implode( '</p><p>', $paragraphs ) . '</p>';
		$text = html_entity_decode( strip_tags( implode( "\n\n", $paragraphs ) ), ENT_QUOTES, 'UTF-8' );
		if ( 'PENDING_PAYMENT' === $status ) self::append_payment_details( $row, $text, $html );
		self::notify_locked( $row, 'Passaggio assegnato', $text, array(), false, $html );
	}
	protected static function event_requires_payment( array $row ) {
		return in_array( $row['economic_mode'] ?? '', array( 'FULL_PAYMENT', 'DEPOSIT_BALANCE' ), true )
			&& ! in_array( get_post_meta( $row['event_id'], '_mi_pricing_mode', true ), array( 'ZERO', 'NONE' ), true );
	}
	private static function queue_replacement_offer( array &$queue, array $row, array $driver, $assigned ) {
		$departure = MI_Email_Date::utc( $row['departure_at'] );
		$expiry = strtotime( $row['offer_expires_at'] . ' UTC' );
		$name = trim( $row['first_name'] . ' ' . $row['last_name'] );
		$paragraphs = array(
			'Buongiorno ' . esc_html( $name ) . ',',
			self::lost_ride_description( $assigned ? 'ASSIGNED' : 'OFFERED' ) . ' per <strong>' . esc_html( get_the_title( $row['event_id'] ) ) . '</strong> non è più disponibile.',
			'<strong>Abbiamo trovato un altro passaggio per lei</strong>, con partenza da <strong>' . esc_html( $row['origin'] . ' il ' . $departure ) . '</strong>.',
			self::ride_reimbursement_html( $row['price_cents'] ),
		);
		$contacts = array();
		$email = sanitize_email( $driver['buyer_email'] ?? '' );
		if ( $email ) $contacts[] = 'email <a href="' . esc_url( 'mailto:' . $email ) . '">' . esc_html( $email ) . '</a>';
		if ( ! empty( $driver['buyer_phone'] ) ) $contacts[] = 'telefono ' . self::phone_link( $driver['buyer_phone'] );
		if ( $contacts ) $paragraphs[] = 'Per concordare i dettagli del viaggio, può contattare il referente della prenotazione: ' . implode( ' · ', $contacts ) . '.';
		$paragraphs[] = '<strong>Risposta entro il ' . esc_html( self::travel_date( $expiry ) ) . '.</strong> Può accettare o rifiutare nella pagina Gestione degli spostamenti. Il posto nella nuova auto è riservato per lei fino a quella scadenza.';
		$paid_event = self::event_requires_payment( $row );
		if ( empty( $row['required_ride'] ) ) {
			$paragraphs[] = $paid_event
				? 'La sua iscrizione all’evento resta attiva e le scadenze di pagamento restano invariate.'
				: 'La sua iscrizione all’evento resta attiva.';
		} else {
			$paragraphs[] = $paid_event
				? 'La sua partecipazione all’evento resta riservata e il pagamento rimane sospeso in attesa della sua decisione sul nuovo passaggio.'
				: 'La sua partecipazione all’evento resta riservata in attesa della sua decisione sul nuovo passaggio.';
		}
		$buyer = trim( ( $row['buyer_first_name'] ?? '' ) . ' ' . ( $row['buyer_last_name'] ?? '' ) );
		if ( $buyer && $buyer !== $name ) {
			$paragraphs[0] = 'Buongiorno ' . esc_html( $buyer ) . ',';
			$paragraphs[1] = 'Il precedente passaggio di ' . esc_html( $name ) . ' non è più disponibile.';
			foreach ( $paragraphs as &$paragraph ) $paragraph = strtr( $paragraph, array( 'per lei' => 'per ' . esc_html( $name ), 'La sua iscrizione' => 'L’iscrizione di ' . esc_html( $name ), 'La sua partecipazione' => 'La partecipazione di ' . esc_html( $name ), 'della sua decisione' => 'della risposta' ) );
			unset( $paragraph );
		}

		$html = '<p>' . implode( '</p><p>', $paragraphs ) . '</p>';
		$text = html_entity_decode( strip_tags( implode( "\n\n", $paragraphs ) ), ENT_QUOTES, 'UTF-8' );
		self::queue_update( $queue, $row, 'È disponibile un nuovo passaggio', $text, $html );
	}
	private static function driver_contact_html( $driver ) {
		return 'Conducente: ' . esc_html( $driver['first_name'] . ' ' . $driver['last_name'] ) . ( ! empty( $driver['buyer_email'] ) || ! empty( $driver['buyer_phone'] ) ? ' · Contatto del referente: ' . implode( ' · ', array_filter( array( ! empty( $driver['buyer_email'] ) ? '<a href="mailto:' . esc_attr( $driver['buyer_email'] ) . '">' . esc_html( $driver['buyer_email'] ) . '</a>' : '', ! empty( $driver['buyer_phone'] ) ? self::phone_link( $driver['buyer_phone'] ) : '' ) ) ) : '' );
	}
	private static function phone_link( $phone ) {
		return '<a href="tel:' . esc_attr( preg_replace( '/[^+0-9]/', '', $phone ) ) . '">' . esc_html( $phone ) . '</a>';
	}
	protected static function driver_contact_text( array $driver ) {
		$details = array();
		if ( ! empty( $driver['buyer_email'] ) ) $details[] = 'email ' . sanitize_email( $driver['buyer_email'] );
		if ( ! empty( $driver['buyer_phone'] ) ) $details[] = 'telefono ' . sanitize_text_field( $driver['buyer_phone'] );
		return $details ? ' Per concordare i dettagli del viaggio, può contattare il referente della prenotazione: ' . implode( ' · ', $details ) . '.' : '';
	}
	private static function close_optional_requests_locked( array $rows, $deadline, array &$notifications ) {
		foreach ( $rows as $row ) {
			if ( ! self::admitted( $row ) || 'NEED' !== $row['mode'] || ! empty( $row['required_ride'] ) ) continue;
			$expired_offer = 'OFFERED' === $row['state'] && strtotime( $row['offer_expires_at'] . ' UTC' ) <= time();
			if ( ! $expired_offer && ! in_array( $row['state'], array( 'WAITING', 'DECLINED', 'EXPIRED' ), true ) ) continue;
			$decision_deadline = ! empty( $row['decision_deadline_at'] ) ? strtotime( $row['decision_deadline_at'] . ' UTC' ) : false;
			$decision_expired = false !== $decision_deadline && $decision_deadline <= time();
			$travel_deadline_reached = $deadline && time() >= $deadline && false === $decision_deadline;
			if ( ! $decision_expired && ! $travel_deadline_reached ) continue;
			$previous_state = $row['state'];
			self::write( $row['participant_id'], array( 'mode' => 'OWN', 'state' => 'NONE', 'required_ride' => 0, 'driver_id' => null, 'offer_expires_at' => null, 'decision_deadline_at' => null, 'origin' => '', 'departure_at' => null, 'price_cents' => 0 ) );
			$closed_row = array_merge( $row, array( 'mode' => 'OWN', 'state' => 'NONE', 'required_ride' => 0, 'driver_id' => null, 'offer_expires_at' => null, 'decision_deadline_at' => null, 'origin' => '', 'departure_at' => null, 'price_cents' => 0 ) );
			self::audit_locked( $closed_row, 'TRAVEL_AUTONOMOUS', array( 'previous_state' => $previous_state, 'reason' => $decision_expired ? 'DECISION_WINDOW_EXPIRED' : 'TRAVEL_DEADLINE' ), 'SYSTEM' );
			self::queue_update( $notifications, $closed_row, 'Nessun passaggio assegnato', 'Non è stato assegnato un passaggio. L’iscrizione resta attiva. Il luogo dell’evento dovrà essere raggiunto con mezzi autonomi.' );
		}
	}
	private static function offer_windows( $deadline, $start, $now ) {
		$ordinary = $deadline - self::OFFER_SECONDS;
		if ( ! $start ) return array( $ordinary, 0, $ordinary );
		$short_start = $start - 3 * DAY_IN_SECONDS;
		$short_end = $deadline - 12 * HOUR_IN_SECONDS;
		if ( $short_start >= $short_end ) return array( $ordinary, 0, $ordinary );
		if ( $now >= $short_start || $short_start <= $ordinary ) return array( $short_end, 0, $short_end );
		return array( $ordinary, $short_start, $short_end );
	}
	private static function offer_followup_message( array $row, $deadline, $start, $now ) {
		$format = static function ( $timestamp ) {
			return MI_Email_Date::utc( gmdate( 'Y-m-d H:i:s', $timestamp ) );
		};
		list( $cutoff, $reopens, $last ) = self::offer_windows( $deadline, $start, $now );
		$later_window = $reopens ? "\n\nRiapertura della lista: dal " . $format( $reopens ) . ' fino alla chiusura del ' . $format( $last ) . '.' : '';
		$title = sanitize_text_field( get_the_title( $row['event_id'] ) );
		$person = trim( $row['first_name'] . ' ' . $row['last_name'] );
		$buyer = trim( ( $row['buyer_first_name'] ?? '' ) . ' ' . ( $row['buyer_last_name'] ?? '' ) );
		$other = $buyer && $buyer !== $person;
		$message = 'Buongiorno ' . ( $buyer ?: $person ) . ",\n\n";
		$message .= 'DECLINED' === ( $row['state'] ?? '' )
			? 'abbiamo registrato il rifiuto del passaggio proposto' . ( $other ? ' a ' . $person : '' ) . ' per ' . $title . '.'
			: 'il termine per accettare il passaggio proposto' . ( $other ? ' a ' . $person : '' ) . ' per ' . $title . ' è scaduto.';
		$message .= ' Il posto in auto è di nuovo disponibile per altre persone.';
		if ( ! $deadline ) return $message . ' Per le scadenze delle assegnazioni può rivolgersi alla segreteria.';
		if ( $now >= $deadline ) {
			$message .= ' Il termine delle assegnazioni è trascorso il ' . $format( $deadline ) . '. ';
			$participation = $other ? 'la partecipazione di ' . $person : 'la sua partecipazione';
			$registration = $other ? 'L’iscrizione di ' . $person : 'La sua iscrizione';
			return $message . ( ! empty( $row['required_ride'] ) ? 'Senza un passaggio assegnato, ' . $participation . ' sarà annullata automaticamente.' : $registration . ' resta attiva e dovrà raggiungere l’evento con mezzi propri.' );
		}
		if ( $now < $cutoff ) {
			$message .= "\n\nSe desidera ancora un passaggio, apra Gestione degli spostamenti e selezioni «Rientri in lista d’attesa auto» prima della chiusura del " . $format( $cutoff ) . '. Riceverà una nuova proposta se si renderà disponibile un posto.';
		} else {
			$message .= $later_window ? "\n\nAl momento la lista per un passaggio è chiusa." : "\n\nIl termine per rientrare nella lista dei passaggi è scaduto.";
		}
		$message .= $later_window . "\n\nIl termine delle assegnazioni è il " . $format( $deadline ) . ".\n\nPuò scegliere il viaggio autonomo prima di quel termine in Gestione degli spostamenti.";
		$message .= ! empty( $row['required_ride'] )
			? ' Se non fa nulla, al termine delle assegnazioni la sua partecipazione sarà annullata automaticamente perché ha indicato di poter partecipare solo con un passaggio.'
			: ' Se non fa nulla, la sua iscrizione resterà attiva e dovrà raggiungere l’evento con mezzi propri.';
		if ( $other ) $message = strtr( $message, array( 'la sua partecipazione' => 'la partecipazione di ' . $person, 'la sua iscrizione' => 'l’iscrizione di ' . $person ) );
		return $message;
	}
	/** Il chiamante mantiene il lock evento nella stessa transazione dell'iscrizione. */
	public static function maintain_locked( $event_id, $requester = 0, $selected_driver = 0, $request_notice = false, $confirmation_booking = 0, $cancelled_driver = 0 ) {
		$start = self::local_timestamp( (string) get_post_meta( $event_id, '_mi_event_starts_at', true ) );
		$config = self::config( $event_id );
		if ( empty( $config['enabled'] ) ) return 'Il servizio passaggi è disattivato per questo evento.';
		$deadline = self::local_timestamp( $config['deadline'] );
		$rows = self::rows( $event_id, true );
		if ( $requester && $selected_driver ) usort( $rows, static function ( $a, $b ) use ( $requester ) { return ( ( (int) $a['participant_id'] === (int) $requester ) ? 0 : 1 ) <=> ( ( (int) $b['participant_id'] === (int) $requester ) ? 0 : 1 ); } );
		$by_id = array_column( $rows, null, 'participant_id' );
		$changed = array();
		$notifications = array();
		$lost_rides = array();
		$expired_drivers = array();
		foreach ( $rows as &$row ) {
			if ( self::admitted( $row ) && 'OWN' === $row['mode'] && ! empty( $row['companion_of'] ) ) {
				$companion_driver = $by_id[$row['companion_of']] ?? null;
				if ( ! self::crew_driver( $companion_driver ) ) {
					$previous_companion = (int) $row['companion_of']; $row['companion_of'] = 0;
					self::write( $row['participant_id'], array( 'companion_of' => 0 ) );
					self::audit_locked( $row, 'TRAVEL_COMPANION_RELEASED', array( 'previous_companion_of' => $previous_companion ), 'SYSTEM' );
					if ( (int) $cancelled_driver !== $previous_companion ) self::queue_update( $notifications, $row, 'Organizzazione del viaggio da rivedere', 'Il conducente con cui era previsto il viaggio non è più disponibile. La sua iscrizione resta attiva e il trasferimento risulta autonomo. Se ha bisogno di un passaggio, può contattare la segreteria.' );
				}
			}
			if ( ! in_array( $row['state'], array( 'ASSIGNED', 'OFFERED', 'WAITING' ), true ) ) continue;
			$driver = $by_id[$row['driver_id']] ?? null;
			$audit_extra = array();
			if ( 'ACTIVE' === $row['person_status'] && in_array( $row['booking_status'], array( 'WAITLISTED', 'WAITLIST_OFFERED' ), true ) ) continue;
			if ( ! self::admitted( $row ) ) {
				if ( in_array( $row['state'], array( 'ASSIGNED', 'OFFERED' ), true ) && $driver && self::driver_bookable( $driver ) ) {
					$passenger_name = trim( $row['first_name'] . ' ' . $row['last_name'] );
					$change = 'CANCELLED' === $row['person_status'] ? ' ha annullato la partecipazione a ' : ' non partecipa più a ';
					self::queue_update( $notifications, $driver, 'Posto auto liberato', $passenger_name . $change . sanitize_text_field( get_the_title( $event_id ) ) . ".\n\nIl posto nella sua auto è di nuovo disponibile." );
				}
				$previous_state = $row['state']; $previous_driver_id = $row['driver_id'];
				$row = array_merge( $row, array( 'state' => 'CLOSED', 'driver_id' => null, 'offer_expires_at' => null, 'decision_deadline_at' => null, 'origin' => '', 'departure_at' => null, 'price_cents' => 0 ) );
				$audit_extra = array( 'previous_state' => $previous_state, 'previous_driver_id' => $previous_driver_id, 'reason' => 'PARTICIPATION_INACTIVE' );
			} elseif ( 'WAITING' === $row['state'] ) {
				continue;
			} elseif ( ! $driver || ! self::driver_active( $driver ) ) {
				if ( 'ASSIGNED' === $row['state'] && $driver && self::historical_driver( $driver ) ) continue;
				$previous_state = $row['state']; $previous_driver_id = $row['driver_id'];
				$decision_deadline = null;
				$event_cancelling = get_post_meta( $event_id, '_mi_event_cancellation_job', true ) || get_post_meta( $event_id, '_mi_event_cancelled_at', true );
				$event_start = self::local_timestamp( (string) get_post_meta( $event_id, '_mi_event_starts_at', true ) );
				list( , $reopens ) = self::offer_windows( $deadline, $event_start, time() );
				if ( ! $reopens && ! $event_cancelling && $deadline && time() + self::event_offer_window_for( $event_id ) > $deadline && ( ! $event_start || $event_start > time() ) ) {
					$decision_timestamp = time() + self::LOST_RIDE_DECISION_SECONDS;
					if ( $event_start ) $decision_timestamp = min( $decision_timestamp, $event_start );
					$decision_deadline = gmdate( 'Y-m-d H:i:s', $decision_timestamp );
				}
				$row = array_merge( $row, array( 'state' => 'WAITING', 'driver_id' => null, 'offer_expires_at' => null, 'decision_deadline_at' => $decision_deadline, 'origin' => '', 'departure_at' => null, 'price_cents' => 0 ) );
				if ( ( ! $start || $start > time() ) && ! self::booking_expired( $row ) ) $lost_rides[$row['participant_id']] = array( 'row' => $row, 'assigned' => 'ASSIGNED' === $previous_state, 'unavailable_driver' => $driver && ! self::admitted( $driver ) ? trim( $driver['first_name'] . ' ' . $driver['last_name'] ) : '' );
				$audit_extra = array( 'previous_state' => $previous_state, 'previous_driver_id' => $previous_driver_id, 'decision_deadline_at' => $decision_deadline, 'reason' => 'DRIVER_UNAVAILABLE' );
			} elseif ( 'OFFERED' === $row['state'] && strtotime( $row['offer_expires_at'] . ' UTC' ) <= time() ) {
				$previous_state = $row['state']; $previous_driver_id = $row['driver_id'];
				$row = array_merge( $row, array( 'state' => 'EXPIRED', 'driver_id' => null, 'offer_expires_at' => null, 'origin' => '', 'departure_at' => null, 'price_cents' => 0 ) );
				if ( ( ! $start || $start > time() ) && $deadline && time() < $deadline ) {
					$message = self::offer_followup_message( $row, $deadline, $start, time() );
					self::queue_update( $notifications, $row, 'Proposta di passaggio scaduta', $message, self::notice_paragraphs( $message ) );
				}
				if ( ! $start || $start > time() ) $expired_drivers[$previous_driver_id][] = trim( $row['first_name'] . ' ' . $row['last_name'] );
				$audit_extra = array( 'previous_state' => $previous_state, 'previous_driver_id' => $previous_driver_id, 'reason' => 'OFFER_EXPIRED' );
			} else continue;
			self::write( $row['participant_id'], array_intersect_key( $row, array_flip( array( 'state', 'driver_id', 'offer_expires_at', 'decision_deadline_at', 'origin', 'departure_at', 'price_cents' ) ) ) );
			self::audit_locked( $row, 'TRAVEL_' . $row['state'], $audit_extra, 'SYSTEM' );
			$changed[$row['registration_id']] = true;
		}
		unset( $row );
		// Un ritiro del conducente sospende nuovamente le partecipazioni subordinate al passaggio.
		foreach ( $rows as $row ) if ( self::admitted( $row ) && ( 'TRAVEL_PENDING' === $row['booking_status'] || ( ! empty( $row['required_ride'] ) && 'ASSIGNED' !== $row['state'] ) ) ) $changed[$row['registration_id']] = true;
		foreach ( array_keys( $changed ) as $id ) self::refresh_booking_locked( $id, ! $request_notice || (int) $id !== (int) $by_id[$requester]['registration_id'] );
		$rows = self::rows( $event_id, true );
		// La rilettura dopo gli aggiornamenti perde l'ordine applicato all'inizio.
		// Ripristinarlo qui riserva prima il posto scelto dalla persona che ha chiesto il passaggio.
		if ( $requester && $selected_driver ) usort( $rows, static function ( $a, $b ) use ( $requester ) { return ( ( (int) $a['participant_id'] === (int) $requester ) ? 0 : 1 ) <=> ( ( (int) $b['participant_id'] === (int) $requester ) ? 0 : 1 ); } );
		self::close_optional_requests_locked( $rows, $deadline, $notifications );
		foreach ( $expired_drivers as $driver_id => $names ) {
			self::queue_update( $notifications, $by_id[$driver_id], 'Prenotazione del posto scaduta', 'La prenotazione provvisoria del posto per ' . implode( ', ', $names ) . ' è scaduta. La scheda di viaggio mostra i posti disponibili e le eventuali nuove proposte.' );
		}
		// Una proposta concede 24 ore, o 12 negli ultimi 3 giorni, senza superare il termine finale.
		$now = time();
		$pause_reason = '';
		if ( $start && $start <= $now ) { self::flush_updates( $notifications, $lost_rides ); return 'L’evento è iniziato.'; }
		if ( get_post_meta( $event_id, '_mi_event_cancelled_at', true ) ) $pause_reason = 'L’evento è stato annullato.';
		elseif ( get_post_meta( $event_id, '_mi_event_cancellation_job', true ) ) $pause_reason = 'Le proposte di passaggio sono sospese perché è in corso l’annullamento dell’evento.';
		elseif ( ! $deadline ) $pause_reason = 'Per proporre un passaggio occorre impostare il termine delle assegnazioni.';
		elseif ( $now >= $deadline ) $pause_reason = 'Il termine per assegnare i passaggi è scaduto.';
		elseif ( $now + self::event_offer_window_for( $event_id ) > $deadline ) $pause_reason = 'Al momento le nuove proposte sono sospese: prima della scadenza devono restare 24 ore per rispondere, oppure 12 negli ultimi 3 giorni prima dell’evento.';
		if ( $pause_reason ) { self::flush_updates( $notifications, $lost_rides ); return $pause_reason; }
		$occupied = self::seat_counts( $rows );
		$drivers = array_filter( $rows, array( self::class, 'driver_bookable' ) );
		$selected = $selected_driver ? ( array_column( $drivers, null, 'participant_id' )[$selected_driver] ?? null ) : null;
		foreach ( $rows as &$row ) {
			if ( 'NEED' !== $row['mode'] || 'WAITING' !== $row['state'] || ! self::admitted( $row ) || self::booking_expired( $row ) ) continue;
			$candidates = $selected_driver && (int) $row['participant_id'] === (int) $requester ? ( $selected ? array( $selected ) : array() ) : $drivers;
			$driver = self::next_booking_driver( $row, $rows, $candidates, $occupied );
			if ( ! $driver ) continue;
			$data = array( 'state' => 'OFFERED', 'driver_id' => $driver['participant_id'], 'price_cents' => $driver['price_cents'], 'origin' => $driver['origin'], 'departure_at' => $driver['departure_at'], 'offer_expires_at' => gmdate( 'Y-m-d H:i:s', min( time() + self::event_offer_seconds( $event_id ), $deadline, strtotime( $driver['departure_at'] . ' UTC' ) ) ), 'offer_revision' => (int) $row['offer_revision'] + 1 );
			self::write( $row['participant_id'], $data ); $row = array_merge( $row, $data );
			if ( isset( $lost_rides[$row['participant_id']] ) ) {
				self::queue_replacement_offer( $notifications, $row, $driver, $lost_rides[$row['participant_id']]['assigned'] );
				unset( $lost_rides[$row['participant_id']] );
			} elseif ( (int) $row['registration_id'] !== (int) $confirmation_booking && ( ! $request_notice || (int) $row['participant_id'] !== (int) $requester ) ) {
				list( $message, $html ) = self::offer_message( $row, $driver );
				self::queue_update( $notifications, $row, 'Passaggio disponibile', $message, $html );
			}
			self::audit_locked( $row, 'TRAVEL_OFFERED' );
			$id = $driver['participant_id'];
			$occupied[$id] = ( $occupied[$id] ?? 0 ) + 1;
		}
		unset( $row );
		self::flush_updates( $notifications, $lost_rides );
	}
	private static function next_booking_driver( array $person, array $rows, array $drivers, array $occupied ) {
		$waiting = 0; $together = array();
		foreach ( $rows as $other ) {
			if ( (int) $other['registration_id'] !== (int) $person['registration_id'] || 'NEED' !== $other['mode'] || ! self::admitted( $other ) ) continue;
			if ( 'WAITING' === $other['state'] ) ++$waiting;
			elseif ( ! empty( $other['driver_id'] ) && ( 'ASSIGNED' === $other['state'] || ( 'OFFERED' === $other['state'] && strtotime( $other['offer_expires_at'] . ' UTC' ) > time() ) ) ) {
				$driver_id = (int) $other['driver_id'];
				$together[$driver_id] = ( $together[$driver_id] ?? 0 ) + 1;
			}
		}
		if ( $waiting <= 1 && ! $together ) return self::next_driver( $drivers, $occupied );
		$fits = array(); $available = array();
		foreach ( $drivers as $driver ) {
			$free = (int) $driver['seats'] - (int) ( $occupied[$driver['participant_id']] ?? 0 );
			if ( $free < 1 ) continue;
			$available[] = $driver;
			if ( $free >= $waiting ) $fits[] = $driver;
		}
		// Preferire un'auto che accolga tutto il gruppo ancora in attesa; a parità,
		// ricongiungerlo ai compagni già proposti o confermati nella stessa auto.
		$pool = $fits ? $fits : $available;
		$best = null; $best_companions = -1; $best_free = -1; $best_used = PHP_INT_MAX;
		foreach ( $pool as $driver ) {
			$count = $together[$driver['participant_id']] ?? 0;
			$free = (int) $driver['seats'] - (int) ( $occupied[$driver['participant_id']] ?? 0 );
			$used = (int) ( $occupied[$driver['participant_id']] ?? 0 );
			$better_distribution = $fits ? $used < $best_used : ( $free > $best_free || ( $free === $best_free && $used < $best_used ) );
			if ( null === $best || $count > $best_companions || ( $count === $best_companions && $better_distribution ) ) {
				$best = $driver; $best_companions = $count; $best_free = $free; $best_used = $used;
			}
		}
		return $best;
	}
	private static function next_driver( array $drivers, array $occupied ) {
		$selected = null;
		$lowest = PHP_INT_MAX;
		foreach ( $drivers as $driver ) {
			$used = $occupied[$driver['participant_id']] ?? 0;
			if ( $used >= (int) $driver['seats'] || $used >= $lowest ) continue;
			$selected = $driver;
			$lowest = $used;
			if ( 0 === $used ) break;
		}
		return $selected;
	}
	protected static function audit_locked( array $row, $type, array $extra = array(), $actor = 'TRAVEL' ) {
		$details = array_merge( array( 'participant_id' => (int) $row['participant_id'], 'mode' => $row['mode'], 'state' => $row['state'], 'driver_id' => $row['driver_id'], 'required_ride' => (int) $row['required_ride'], 'seats' => (int) $row['seats'], 'origin' => (string) $row['origin'], 'departure_at' => $row['departure_at'], 'price_cents' => (int) $row['price_cents'], 'offer_expires_at' => $row['offer_expires_at'], 'decision_deadline_at' => $row['decision_deadline_at'] ?? null ), $extra );
		if ( ! MI_Registration_Service::append_registration_event( $row['registration_id'], $type, '', '', $actor, $details ) ) throw new RuntimeException( 'Aggiornamento passaggio non registrato.' );
		MI_Registration_Service::mark_workspace_changed_locked( $row['registration_id'] );
	}
	protected static function refresh_booking_locked( $id, $notify = true ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}mi_registrations WHERE id=%d FOR UPDATE", $id ), ARRAY_A ); self::check();
		if ( ! $row || ! in_array( $row['status'], array( 'CONFIRMED', 'PENDING_PAYMENT', 'TRAVEL_PENDING' ), true ) ) return;
		if ( self::booking_expired( array( 'booking_status' => $row['status'], 'booking_expires_at' => $row['expires_at'] ) ) ) return;
		$pending = self::needs_ride_locked( $id );
		if ( $pending && 'TRAVEL_PENDING' !== $row['status'] ) {
			self::check( $wpdb->update( $wpdb->prefix . 'mi_registrations', array( 'status' => 'TRAVEL_PENDING', 'initial_due_cents' => 0, 'balance_cents' => $row['total_cents'], 'expires_at' => null, 'payment_deadline_at' => null ), array( 'id' => $id ) ) );
		} elseif ( ! $pending && 'TRAVEL_PENDING' === $row['status'] ) {
			$snapshot = json_decode( $row['snapshot_json'], true ); $event = (array) ( $snapshot['event'] ?? array() );
			$event['economic_mode'] = $row['economic_mode'];
			$payments = self::check( $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}mi_payments WHERE registration_id=%d ORDER BY id", $id ), ARRAY_A ) );
			$position = MI_Payment_People::read( $row, $payments );
			if ( empty( $position['quotes_known'] ) || empty( $position['payments_known'] ) ) throw new RuntimeException( 'Quote del partecipante non disponibili.' );
			$active_people = array_values( array_filter( $position['people'], static function ( $person ) { return ! empty( $person['active'] ); } ) );
			$active_totals = array_map( 'intval', array_column( $active_people, 'total' ) );
			$economic = MI_Registration_Service::riepilogo_economico( $event, array_sum( $active_totals ), 'PENDING_PAYMENT', count( $active_people ), $active_totals );
			if ( 'DEPOSIT_BALANCE' === $row['economic_mode'] ) {
				// Le caparre già attribuite non cambiano per un passaggio. Ripartisci solo quelle mancanti.
				$stored = self::check( $wpdb->get_results( $wpdb->prepare( "SELECT id,deposit_due_cents FROM {$wpdb->prefix}mi_participants WHERE registration_id=%d ORDER BY id FOR UPDATE", $id ), ARRAY_A ) );
				$deposits = array_column( $stored, 'deposit_due_cents', 'id' );
				$fixed = 'FIXED' === strtoupper( (string) ( $event['deposit_mode'] ?? '' ) );
				$projected = array();
				if ( ! $fixed ) {
					$event['deposit_mode'] = 'PERCENTAGE';
					$plan = array( 'economic_mode' => $row['economic_mode'], 'snapshot_json' => wp_json_encode( array( 'event' => $event ) ) );
					$projected = MI_Payment_People::projected_deposits( $plan, array( 'quotes_known' => true, 'people' => $active_people ), array(), array_sum( $active_totals ) );
					if ( null === $projected ) throw new RuntimeException( 'Caparre individuali non disponibili.' );
				}
				foreach ( $position['people'] as $person ) {
					$pid = (int) $person['id'];
					if ( isset( $deposits[$pid] ) ) continue;
					$amount = $fixed ? min( $person['total'], max( 0, (int) ( $event['deposit_fixed_cents'] ?? 0 ) ) ) : ( $projected[$pid] ?? 0 );
					$deposits[$pid] = $person['active'] ? $amount : 0;
					self::check( $wpdb->update( $wpdb->prefix . 'mi_participants', array( 'deposit_due_cents' => $deposits[$pid] ), array( 'id' => $pid, 'registration_id' => $id ) ) );
				}
				// Il totale storico comprende gli annullati. covered() verifica solo le persone attive.
				$economic['initial_due_cents'] = array_sum( $deposits );
				$economic['balance_cents'] = (int) $row['total_cents'] - $economic['initial_due_cents'];
			}
			// La copertura è individuale: il credito di una persona non paga la quota di un'altra.
			$repriced = MI_Payment_People::read( array_merge( $row, array( 'status' => 'PENDING_PAYMENT', 'initial_due_cents' => $economic['initial_due_cents'] ) ), $payments );
			$covered = MI_Payment_People::covered( $repriced, $row['economic_mode'] );
			if ( ! in_array( $row['economic_mode'], array( 'FULL_PAYMENT', 'DEPOSIT_BALANCE' ), true ) ) $covered = true;
			if ( null === $covered ) throw new RuntimeException( 'Copertura dei pagamenti non disponibile.' );
			$target = $covered ? 'CONFIRMED' : 'PENDING_PAYMENT';
			$deadline = null;
			if ( 'PENDING_PAYMENT' === $target ) {
				$common = self::local_timestamp( $event['payment_deadline_at'] ?? '' );
				if ( $common || ! empty( $event['reservation_minutes'] ) ) $deadline = gmdate( 'Y-m-d H:i:s', max( $common ?: 0, time() + max( 60, (int) ( $event['reservation_minutes'] ?? 0 ) * 60, (int) ( $event['reopened_payment_hours'] ?? 48 ) * 3600 ) ) );
				else {
					$accepted = self::check( $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}mi_registration_events WHERE registration_id=%d AND event_type='WAITLIST_ACCEPTED' LIMIT 1", $id ) ) );
					if ( $accepted ) $deadline = gmdate( 'Y-m-d H:i:s', time() + min( 168, max( 1, absint( $event['waitlist_offer_hours'] ?? 48 ) ) ) * HOUR_IN_SECONDS );
				}
			}
			self::check( $wpdb->update( $wpdb->prefix . 'mi_registrations', array( 'status' => $target, 'initial_due_cents' => $economic['initial_due_cents'], 'balance_cents' => $economic['balance_cents'], 'expires_at' => $deadline, 'payment_deadline_at' => $deadline ), array( 'id' => $id ) ) );
			if ( class_exists( 'MI_Management_Service' ) ) MI_Management_Service::auto_assign_rooms_locked( $id );
			$assigned_participant_id = 'CONFIRMED' === $target ? (int) $wpdb->get_var( $wpdb->prepare( "SELECT t.participant_id FROM {$wpdb->prefix}mi_travel t JOIN {$wpdb->prefix}mi_participants p ON p.id=t.participant_id AND p.registration_id=t.registration_id WHERE t.registration_id=%d AND p.status='ACTIVE' AND t.mode='NEED' AND t.required_ride=1 AND t.state='ASSIGNED' AND t.driver_id IS NOT NULL ORDER BY t.participant_id LIMIT 1", $id ) ) : 0;
			if ( 'CONFIRMED' === $target ) self::check();
			$travel_participant_id = $assigned_participant_id ?: (int) $wpdb->get_var( $wpdb->prepare( "SELECT t.participant_id FROM {$wpdb->prefix}mi_travel t JOIN {$wpdb->prefix}mi_participants p ON p.id=t.participant_id AND p.registration_id=t.registration_id WHERE t.registration_id=%d AND p.status='ACTIVE' ORDER BY t.participant_id LIMIT 1", $id ) ); self::check();
			$travel_row = array( 'participant_id' => $travel_participant_id, 'registration_id' => $id, 'buyer_email' => $row['buyer_email'] );
			$message = 'La partecipazione è confermata.';
			if ( $notify && $travel_participant_id ) {
				if ( $assigned_participant_id ) {
					$event_rows = array_column( self::rows( (int) $row['event_id'] ), null, 'participant_id' );
					$travel_row = ( $event_rows[$assigned_participant_id] ?? array() ) + $travel_row;
					$message = 'Come richiesto, è stato assegnato un posto in auto. La partecipazione è confermata. I dettagli del passaggio sono disponibili al link sottostante.';
					$actions = array( array( 'participant_id' => $assigned_participant_id, 'label' => 'Dettagli del passaggio' ) );
					self::notify_locked( $travel_row, 'Posto in auto assegnato', $message, $actions );
				} else {
					$html = null;
					if ( 'PENDING_PAYMENT' === $target ) {
						$message = 'La gestione dei passaggi per la prenotazione è stata aggiornata.';
						self::append_payment_details( $travel_row, $message, $html );
					}
					self::notify_locked( $travel_row, 'Partecipazione aggiornata', $message, array(), false, $html );
				}
			}
		} else return;
		MI_Registration_Service::mark_workspace_changed_locked( $id );
		if ( ! MI_Registration_Service::append_registration_event( $id, 'TRAVEL_PARTICIPATION_CHANGED', $row['status'], $pending ? 'TRAVEL_PENDING' : $target, 'TRAVEL' ) ) throw new RuntimeException( 'Stato partecipazione non registrato.' );
	}
	public static function routes() {
		register_rest_route( MI_REST_Controller::NAMESPACE, '/events/(?P<id>\d+)/travel', array( 'methods' => 'GET', 'permission_callback' => '__return_true', 'callback' => array( __CLASS__, 'availability' ) ) );
	}
	public static function availability( $request ) {
		$rate = self::availability_rate_limit();
		if ( is_wp_error( $rate ) ) return $rate;
		$event = MI_Registration_Service::public_event( absint( $request['id'] ) );
		if ( is_wp_error( $event ) ) return $event;
		$items = array(); $deadline = self::local_timestamp( $event['travel']['deadline'] ?? '' );
		$accepting_new_requests = ! empty( $event['travel']['enabled'] ) && $deadline && time() < $deadline - self::event_offer_window_seconds( $event ) && ! get_post_meta( $event['id'], '_mi_event_cancelled_at', true );
		try {
			if ( $accepting_new_requests ) {
				$items = self::available_rides( self::rows( $event['id'], false, true ) );
			}
			$response = new WP_REST_Response( array( 'rides' => $items, 'accepting_new_requests' => (bool) $accepting_new_requests ) ); $response->header( 'Cache-Control', 'no-store' ); return $response;
		} catch ( Throwable $error ) { return new WP_Error( 'mi_travel_unavailable', 'Disponibilità passaggi non disponibile. Riprovi.', array( 'status' => 503 ) ); }
	}
	private static function available_rides( array $rows ) {
		$occupied = self::seat_counts( $rows );
		$items = array();
		foreach ( $rows as $row ) {
			$free = (int) $row['seats'] - ( $occupied[$row['participant_id']] ?? 0 );
			if ( self::driver_bookable( $row ) && $free > 0 ) $items[] = array( 'route_key' => self::route_key( $row ), 'id' => (int) $row['participant_id'], 'origin' => $row['origin'], 'departure' => wp_date( 'd/m/Y H:i', strtotime( $row['departure_at'] . ' UTC' ), wp_timezone() ), 'seats' => $free, 'price_cents' => (int) $row['price_cents'] );
		}
		return $items;
	}
	private static function availability_rate_limit() {
		global $wpdb;
		$key = 'mi_travel_rate_' . hash_hmac( 'sha256', MI_Registration_Service::client_ip(), wp_salt( 'nonce' ) );
		$lock = substr( $key, 0, 64 );
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 0)', $lock ) ) ) return new WP_Error( 'mi_travel_busy', 'Disponibilità momentaneamente occupata. Riprovi.', array( 'status' => 503 ) );
		try {
			$now = time(); $window = get_transient( $key );
			if ( ! is_array( $window ) || (int) ( $window['until'] ?? 0 ) <= $now ) $window = array( 'until' => $now + 60, 'count' => 0 );
			if ( (int) $window['count'] >= 120 ) return new WP_Error( 'mi_travel_rate', 'Troppe richieste ravvicinate. Riprovi tra un minuto.', array( 'status' => 429 ) );
			++$window['count'];
			set_transient( $key, $window, max( 1, $window['until'] - $now ) );
			return true;
		} finally {
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
		}
	}
	public static function close_elapsed_decision_locked( array $row ) {
		$data = array( 'state' => 'CLOSED', 'driver_id' => null, 'offer_expires_at' => null, 'decision_deadline_at' => null, 'origin' => '', 'departure_at' => null, 'price_cents' => 0 );
		self::write( $row['participant_id'], $data );
		self::audit_locked( array_merge( $row, $data ), 'TRAVEL_CLOSED', array( 'previous_state' => $row['state'], 'previous_driver_id' => $row['driver_id'], 'reason' => 'TRAVEL_DEADLINE' ), 'SYSTEM' );
		self::refresh_booking_locked( $row['registration_id'] );
	}
	public static function tick() {
		global $wpdb;
		$events = $wpdb->get_col( "SELECT DISTINCT t.event_id FROM {$wpdb->prefix}mi_travel t JOIN {$wpdb->prefix}mi_registrations r ON r.id=t.registration_id WHERE t.state IN ('WAITING','OFFERED') OR (t.mode='NEED' AND t.state IN ('DECLINED','EXPIRED') AND r.capacity_released_at IS NULL AND r.status IN ('CONFIRMED','PENDING_PAYMENT','TRAVEL_PENDING')) OR r.status='TRAVEL_PENDING' ORDER BY t.event_id" );
		foreach ( (array) $events as $event ) {
			try {
				self::maintain( $event );
				$config = self::config( $event );
				if ( ! $config['enabled'] || ! self::local_timestamp( $config['deadline'] ) || self::local_timestamp( $config['deadline'] ) > time() ) continue;
				$pending = $wpdb->get_col( $wpdb->prepare( "SELECT t.participant_id FROM {$wpdb->prefix}mi_travel t JOIN {$wpdb->prefix}mi_registrations r ON r.id=t.registration_id JOIN {$wpdb->prefix}mi_participants p ON p.id=t.participant_id WHERE t.event_id=%d AND t.required_ride=1 AND t.state<>'ASSIGNED' AND (t.state<>'OFFERED' OR t.offer_expires_at<=UTC_TIMESTAMP()) AND r.status='TRAVEL_PENDING' AND p.status='ACTIVE' AND (t.decision_deadline_at IS NULL OR t.decision_deadline_at<=%s)", $event, current_time( 'mysql', true ) ) );
				foreach ( (array) $pending as $id ) MI_Registration_Service::cancel_participant( $id, 'TRAVEL_DEADLINE' );
			} finally {
				if ( class_exists( 'MI_Event_Deletion' ) ) MI_Event_Deletion::release( $event );
			}
		}
	}
	public static function maintain( $event_id ) {
		global $wpdb;
		$owns_event_lease = false;
		try {
			if ( class_exists( 'MI_Event_Deletion' ) ) {
				$already_held = MI_Event_Deletion::has_lease( $event_id );
				$lease = MI_Event_Deletion::enter( $event_id );
				$owns_event_lease = ! $already_held && MI_Event_Deletion::has_lease( $event_id );
				if ( is_wp_error( $lease ) ) return;
			}
			self::check( $wpdb->query( 'START TRANSACTION' ) );
			MI_Management_Service::lock_room_event( $event_id );
			self::maintain_locked( $event_id );
			self::check( $wpdb->query( 'COMMIT' ) );
			set_transient( 'mi_travel_maintained_' . absint( $event_id ), 1, 60 );
		} catch ( Throwable $error ) {
			$wpdb->query( 'ROLLBACK' );
			error_log( 'MI_TRAVEL_MAINTENANCE_FAILED event=' . absint( $event_id ) . ' type=' . get_class( $error ) );
			return new WP_Error( 'mi_travel_maintenance', 'Aggiornamento dei passaggi temporaneamente non disponibile. Riprovi tra poco.' );
		} finally {
			if ( $owns_event_lease && class_exists( 'MI_Event_Deletion' ) ) MI_Event_Deletion::release( $event_id );
		}
		try { MI_Spedizione_Email::pianifica_spedizione(); } catch ( Throwable $ignored ) { /* Il cron recupera la coda persistente. */ }
	}
	public static function decide( $id, $token, $action, $expected_driver = 0, $expected_expiry = '', $requested_seats = 0, array $requested_details = array() ) {
		if ( ! self::valid_token( $id, $token ) ) return new WP_Error( 'mi_travel_token', 'Collegamento non valido.' );
		return self::apply_decision( $id, $token, $action, $expected_driver, $expected_expiry, $requested_seats, $requested_details );
	}
	public static function management_mode( $id, $event_id, $registration_id, $action, array $details ) {
		if ( ! in_array( $action, array( 'need', 'own', 'driver' ), true ) ) return new WP_Error( 'mi_travel_choice', 'Modalità non valida.' );
		return self::apply_decision( $id, null, $action, absint( $details['driver_id'] ?? 0 ), $details['offer_expires_at'] ?? '', 0, $details, $event_id, $registration_id );
	}
	private static function apply_decision( $id, $token, $action, $expected_driver, $expected_expiry, $requested_seats, array $requested_details, $managed_event = 0, $managed_registration = 0 ) {
		global $wpdb;
		$event_id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT event_id FROM {$wpdb->prefix}mi_travel WHERE participant_id=%d", $id ) );
		$owns_event_lease = class_exists( 'MI_Event_Deletion' ) && ! MI_Event_Deletion::has_lease( $event_id );
		try {
			if ( class_exists( 'MI_Event_Deletion' ) && is_wp_error( MI_Event_Deletion::enter( $event_id ) ) ) throw new RuntimeException( 'Evento non disponibile.' );
			self::check( $wpdb->query( 'START TRANSACTION' ) ); MI_Management_Service::lock_room_event( $event_id );
			if ( $managed_event ? $event_id !== (int) $managed_event : ! self::valid_token( $id, $token ) ) throw new InvalidArgumentException( 'Accesso al viaggio non disponibile.' );
			if ( 'cancellation_seat' === $action ) {
				$cancellation_id = absint( $requested_details['cancellation_id'] ?? 0 );
				$invitation = self::cancellation_invitation( $id, $cancellation_id, true );
				if ( ! $invitation ) throw new InvalidArgumentException( 'Proposta non disponibile.' );
				if ( $invitation['confirmed'] ) {
					self::check( $wpdb->query( 'COMMIT' ) );
					return 'already_confirmed';
				}
			}
			$config = self::config( $event_id );
			$deadline = self::local_timestamp( $config['deadline'] );
			$after_deadline = false === $deadline || $deadline <= time();
			$event_start = self::local_timestamp( (string) get_post_meta( $event_id, '_mi_event_starts_at', true ) );
			if ( ! $managed_event && $event_start && $event_start <= time() ) throw new InvalidArgumentException( 'L’evento è iniziato: il collegamento personale non consente più modifiche al trasferimento.' );
			// Una proposta riemessa dalla segreteria conserva la propria scadenza anche dopo il termine pubblico.
			$allowed_after_deadline = in_array( $action, array( 'own', 'withdraw', 'reduce_seats', 'accept', 'decline' ), true );
			if ( ! $config['enabled'] || ( $after_deadline && ! $allowed_after_deadline ) || get_post_meta( $event_id, '_mi_event_cancellation_job', true ) || get_post_meta( $event_id, '_mi_event_cancelled_at', true ) ) throw new InvalidArgumentException( 'Le assegnazioni sono chiuse. Può ancora organizzarsi autonomamente, ritirare i posti offerti o annullare la partecipazione.' );
			$rows = self::rows( $event_id, true ); $row = null; $by_id = array_column( $rows, null, 'participant_id' ); $released_driver = null; $released_message = ''; $audit_context = array(); $request_notice_ids = array(); $request_origin = ''; $displaced_passenger_ids = array();
			foreach ( $rows as $entry ) if ( (int) $entry['participant_id'] === (int) $id ) $row = $entry;
			if ( ! $row || ! self::admitted( $row ) ) throw new InvalidArgumentException( 'La partecipazione non è attiva o è ancora nella lista d’attesa dell’evento.' );
			$offer_revisions_before = array();
			if ( $managed_event && (int) $row['registration_id'] !== (int) $managed_registration ) throw new InvalidArgumentException( 'Partecipante non accessibile.' );
			if ( in_array( $action, array( 'need', 'withdraw_request', 'own', 'driver', 'accept', 'rejoin' ), true ) && self::booking_expired( $row ) ) throw new InvalidArgumentException( 'La prenotazione è scaduta.' );
			if ( 'update_seats' === $action && self::route_key( $row ) !== ( $requested_details['expected_route'] ?? '' ) ) throw new InvalidArgumentException( 'I dettagli della partenza sono cambiati. Aggiorni il riepilogo.' );
			if ( in_array( $action, array( 'reduce_seats', 'update_seats' ), true ) && (int) ( $requested_details['expected_seats'] ?? -1 ) !== (int) $row['seats'] ) throw new InvalidArgumentException( 'Il numero dei posti offerti è cambiato. Aggiorni il riepilogo.' );
			if ( 'DRIVER' === $row['mode'] && in_array( $action, array( 'withdraw', 'withdraw_request', 'reduce_seats', 'update_seats' ), true ) && self::departed( $row ) ) throw new InvalidArgumentException( 'L’auto è già partita. I posti offerti non sono più modificabili.' );
			if ( in_array( $action, array( 'accept', 'decline' ), true ) ) {
				if ( 'OFFERED' !== $row['state'] || strtotime( $row['offer_expires_at'] . ' UTC' ) <= time() || (int) $row['driver_id'] !== (int) $expected_driver || $row['offer_expires_at'] !== $expected_expiry || ( ! $managed_event && (int) $row['offer_revision'] !== (int) ( $requested_details['offer_revision'] ?? 0 ) ) ) throw new InvalidArgumentException( 'La proposta è cambiata o è scaduta. Ricarichi la pagina.' );
				$driver = array_column( $rows, null, 'participant_id' )[$row['driver_id']] ?? null;
				if ( ! $driver || ! self::driver_active( $driver ) ) throw new InvalidArgumentException( 'Il passaggio non è più disponibile.' );
				if ( 'decline' === $action && self::late_offer_warning( $row, $deadline ) && empty( $requested_details['confirm_late_decline'] ) ) throw new InvalidArgumentException( 'Prima di rifiutare, confermi di aver letto la conseguenza per la partecipazione.' );
				$row['state'] = 'accept' === $action ? 'ASSIGNED' : 'DECLINED';
				if ( 'accept' === $action ) {
					$greeting = 'Buongiorno ' . self::buyer_name( $driver ) . ',';
					$accepted = trim( $row['first_name'] . ' ' . $row['last_name'] ) . ' ha accettato il passaggio da lei offerto per ' . sanitize_text_field( get_the_title( $event_id ) ) . '.';
					$paragraphs = array(
						esc_html( $greeting ),
						'<strong>' . esc_html( $accepted ) . '</strong> Il posto in auto è quindi confermato.',
						'Può consultare il riepilogo del viaggio e i contatti di ' . esc_html( $row['first_name'] ) . ' nella pagina <strong>Gestione degli spostamenti</strong>.',
					);
					if ( self::buyer_name( $driver ) !== trim( $driver['first_name'] . ' ' . $driver['last_name'] ) ) $paragraphs[1] = '<strong>' . esc_html( trim( $row['first_name'] . ' ' . $row['last_name'] ) . ' ha accettato il passaggio in auto con ' . trim( $driver['first_name'] . ' ' . $driver['last_name'] ) . ' per ' . get_the_title( $event_id ) ) . '.</strong> Il posto in auto è confermato.';
					$paragraphs[1] = 'le confermiamo che ' . $paragraphs[1];
					$html = '<p>' . implode( '</p><p>', $paragraphs ) . '</p>';
					$text = html_entity_decode( strip_tags( implode( "\n\n", $paragraphs ) ), ENT_QUOTES, 'UTF-8' );
					$management = array( array( 'participant_id' => $driver['participant_id'], 'assignment' => self::offer_block( $row, $text, $html ) ) );
					self::notify_locked( $driver, 'Passaggio accettato', $text, $management, false, $html );
				}
				if ( 'decline' === $action ) {
					$released_driver = $driver;
					$released_message = 'Buongiorno ' . self::buyer_name( $driver ) . ",\n\nle comunichiamo che "
						. trim( $row['first_name'] . ' ' . $row['last_name'] ) . ' ha rifiutato il passaggio da lei offerto per ' . sanitize_text_field( get_the_title( $event_id ) ) . ".\n\nIl posto nella sua auto è di nuovo disponibile.";
					$row['driver_id'] = null;
					$row['origin'] = '';
					$row['departure_at'] = null;
					$row['price_cents'] = 0;
				}
				$row['decision_deadline_at'] = null;
			} elseif ( 'rejoin' === $action && 'NEED' === $row['mode'] && in_array( $row['state'], array( 'DECLINED', 'EXPIRED' ), true ) ) {
				if ( time() >= $deadline - self::event_offer_window_for( $event_id ) ) throw new InvalidArgumentException( 'Il termine per nuove proposte è trascorso. Può organizzarsi autonomamente o contattare la segreteria.' );
				$row['state'] = 'WAITING'; $row['driver_id'] = null; $row['decision_deadline_at'] = null; $row['origin'] = ''; $row['departure_at'] = null; $row['price_cents'] = 0;
				self::write( $id, array( 'created_at' => current_time( 'mysql', true ) ) );
			} elseif ( 'cancellation_seat' === $action ) {
				if ( ! self::can_offer_cancellation_seat( $row ) ) throw new InvalidArgumentException( 'Non è più possibile offrire questo posto.' );
				self::check( $wpdb->insert( $wpdb->prefix . 'mi_registration_events', array(
					'registration_id' => $row['registration_id'], 'event_type' => 'cancellation_seat_confirmed',
					'source_cancellation_id' => $cancellation_id, 'actor_label' => 'PARTICIPANT_LINK',
					'detail_json' => wp_json_encode( array( 'driver_id' => $id ) ), 'created_at' => current_time( 'mysql', true ),
				) ) );
				$audit_context = array( 'previous_seats' => (int) $row['seats'], 'cancellation_id' => $cancellation_id );
				if ( 0 === (int) $row['seats'] ) {
					$price = 'FIXED' === $config['price_mode'] ? $config['price_cents'] : MI_Amount::cents( $requested_details['price'] ?? '' );
					if ( null === $price || $price < 0 || $price > 100000000 ) throw new InvalidArgumentException( 'Indichi un contributo valido.' );
					$row['price_cents'] = $price;
				}
				$row['seats'] = (int) $row['seats'] + 1;
				$action = 'update_seats';
			} elseif ( 'update_seats' === $action && 'DRIVER' === $row['mode'] ) {
				$requested_seats = (int) $requested_seats;
				if ( $requested_seats < 1 || $requested_seats > 8 ) throw new InvalidArgumentException( 'Indichi da 1 a 8 posti offerti.' );
				if ( $deadline && time() + self::event_offer_window_for( $event_id ) > $deadline && $requested_seats > (int) $row['seats'] ) throw new InvalidArgumentException( 'Non può aumentare i posti: prima del termine non resta il tempo completo per accettare nuove proposte.' );
				$used_seats = (int) ( self::seat_counts( $rows )[$id] ?? 0 );
				if ( $requested_seats < $used_seats ) throw new InvalidArgumentException( 'Non può offrire meno posti di quelli già assegnati o riservati da una proposta.' );
				$origin_input = trim( (string) ( $requested_details['origin'] ?? '' ) );
				$origin = '' === $origin_input ? (string) $row['origin'] : mb_substr( sanitize_text_field( $origin_input ), 0, 180 );
				$departure_input = trim( (string) ( $requested_details['departure'] ?? '' ) );
				if ( '' === $departure_input && ! empty( $row['departure_at'] ) ) $departure_input = wp_date( 'd/m/Y H:i', strtotime( $row['departure_at'] . ' UTC' ), wp_timezone() );
				$departure = self::local_timestamp( $departure_input );
				$event_start = self::local_timestamp( (string) get_post_meta( $event_id, '_mi_event_starts_at', true ) );
				$price_input = $requested_details['price'] ?? '';
				if ( 'FIXED' === $config['price_mode'] ) $price = (int) $config['price_cents'];
				elseif ( '' === trim( (string) $price_input ) ) $price = (int) $row['price_cents'];
				else $price = MI_Amount::cents( $price_input );
				if ( ! $origin || false === $departure || ! $event_start || $departure <= self::local_timestamp( $config['deadline'] ) || $departure > $event_start || null === $price || $price < 0 || $price > 100000000 ) throw new InvalidArgumentException( 'Per offrire posti indichi una località, un orario successivo al termine dei passaggi e non oltre l’inizio dell’evento, e un contributo valido.' );
				$departure_utc = gmdate( 'Y-m-d H:i:s', $departure );
				if ( $used_seats && ( $origin !== $row['origin'] || $departure_utc !== $row['departure_at'] || (int) $price !== (int) $row['price_cents'] ) ) throw new InvalidArgumentException( 'Non può modificare partenza, orario o contributo mentre ci sono posti assegnati o riservati.' );
				$audit_context = array( 'previous_seats' => (int) $row['seats'], 'previous_origin' => $row['origin'], 'previous_departure_at' => $row['departure_at'], 'previous_price_cents' => (int) $row['price_cents'] );
				$row['seats'] = $requested_seats;
				$row['origin'] = $origin; $row['departure_at'] = $departure_utc; $row['price_cents'] = (int) $price;
			} elseif ( 'reduce_seats' === $action && 'DRIVER' === $row['mode'] ) {
				$used_seats = (int) ( self::seat_counts( $rows )[$id] ?? 0 );
				if ( $requested_seats < $used_seats || $requested_seats < 0 || $requested_seats >= (int) $row['seats'] ) throw new InvalidArgumentException( 'La disponibilità è cambiata oppure il numero non è valido. Può ritirare solo posti ancora liberi: aggiorni il riepilogo.' );
				$audit_context = array( 'previous_seats' => (int) $row['seats'] );
				$row['seats'] = (int) $requested_seats;
				if ( 0 === $row['seats'] && ! self::has_active_companions( $id, $rows ) ) { $row['departure_at'] = null; $row['origin'] = ''; $row['price_cents'] = 0; }
			} elseif ( 'withdraw' === $action && 'DRIVER' === $row['mode'] ) {
				if ( (int) $row['seats'] === 0 ) throw new InvalidArgumentException( 'I posti offerti sono già stati ritirati.' );
				$audit_context = array( 'previous_seats' => (int) $row['seats'], 'previous_state' => $row['state'] );
				self::$batched_notices = array();
				$row['seats'] = 0;
				if ( ! self::has_active_companions( $id, $rows ) ) { $row['departure_at'] = null; $row['origin'] = ''; $row['price_cents'] = 0; }
			} elseif ( 'withdraw_request' === $action && 'DRIVER' === $row['mode'] ) {
				$fallback = $requested_details['fallback'] ?? '';
				if ( ! in_array( $fallback, array( 'REQUIRED', 'ANYWAY' ), true ) ) throw new InvalidArgumentException( 'Indichi se il passaggio è necessario o facoltativo per la prenotazione.' );
				if ( (int) $row['seats'] < 1 ) throw new InvalidArgumentException( 'Non ci sono posti offerti da ritirare. Aggiorni la scheda.' );
				if ( ! $deadline || time() >= $deadline - self::event_offer_window_for( $event_id ) ) throw new InvalidArgumentException( 'Non resta il tempo completo per ricevere e accettare una nuova proposta di passaggio.' );
				$companions = self::linked_driver_companions( $row, $rows );
				$request_origin = trim( (string) $row['origin'] );
				$request_notice_ids = array_merge( array( (int) $id ), array_map( 'intval', array_column( $companions, 'participant_id' ) ) );
				foreach ( $rows as $person ) {
					if ( (int) $person['driver_id'] === (int) $id && in_array( $person['state'], array( 'ASSIGNED', 'OFFERED' ), true ) && self::admitted( $person ) ) $displaced_passenger_ids[] = (int) $person['participant_id'];
				}
				$audit_context = array( 'previous_mode' => $row['mode'], 'previous_state' => $row['state'], 'previous_seats' => (int) $row['seats'], 'previous_origin' => $request_origin, 'requested_with_participants' => $request_notice_ids, 'fallback' => $fallback );
				self::$batched_notices = array();
				$request_required = 'REQUIRED' === $fallback ? 1 : 0;
				$row['mode'] = 'NEED'; $row['state'] = 'WAITING'; $row['required_ride'] = $request_required; $row['driver_id'] = null; $row['seats'] = 0;
				$row['offer_expires_at'] = null; $row['decision_deadline_at'] = null; $row['departure_at'] = null; $row['price_cents'] = 0; $row['companion_of'] = 0;
				self::write( $id, array( 'created_at' => current_time( 'mysql', true ) ) );
				foreach ( $companions as $companion ) {
					$companion_id = (int) $companion['participant_id'];
					$previous = array( 'previous_mode' => $companion['mode'], 'previous_state' => $companion['state'], 'previous_companion_of' => (int) $companion['companion_of'], 'previous_required_ride' => (int) $companion['required_ride'], 'withdrawn_driver_id' => (int) $id, 'fallback' => $fallback );
					$updated = array_merge( $companion, array( 'mode' => 'NEED', 'state' => 'WAITING', 'required_ride' => $request_required, 'driver_id' => null, 'offer_expires_at' => null, 'decision_deadline_at' => null, 'origin' => $request_origin, 'departure_at' => null, 'price_cents' => 0, 'companion_of' => 0 ) );
					self::write( $companion_id, array( 'mode' => 'NEED', 'state' => 'WAITING', 'required_ride' => $request_required, 'driver_id' => null, 'offer_expires_at' => null, 'decision_deadline_at' => null, 'origin' => $request_origin, 'departure_at' => null, 'price_cents' => 0, 'companion_of' => 0, 'created_at' => current_time( 'mysql', true ) ) );
					self::audit_locked( $updated, 'TRAVEL_WITHDRAW_REQUEST', $previous, $managed_event ? 'WP#' . get_current_user_id() : 'PARTICIPANT_LINK' );
				}
			} elseif ( 'driver' === $action && $managed_event && 'OWN' === $row['mode'] ) {
				$seats = filter_var( $requested_details['seats'] ?? null, FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 1, 'max_range' => 8 ) ) );
				if ( false === $seats ) throw new InvalidArgumentException( 'Indichi da 1 a 8 posti offerti.' );
				$choice = array( 'mode' => 'DRIVER', 'seats' => $seats, 'origin' => $requested_details['origin'] ?? '', 'departure' => $requested_details['departure'] ?? '', 'price' => $requested_details['price'] ?? '' );
				$event = array( 'travel' => $config, 'event_location' => get_post_meta( $event_id, '_mi_event_location', true ), 'event_starts_at' => get_post_meta( $event_id, '_mi_event_starts_at', true ) );
				$validated = self::validate_people( $event, array( $row ), array( array_merge( $row, array( 'travel' => $choice ) ) ), $row['buyer_email'] );
				if ( is_wp_error( $validated ) ) throw new InvalidArgumentException( $validated->get_error_message() );
				$audit_context = array( 'previous_mode' => $row['mode'] );
				$row = array_merge( $row, $validated[0]['travel'] );
				$row['decision_deadline_at'] = null;
				$row['companion_of'] = 0;
				$added_companions = array();
				if ( '1' === ( $requested_details['extend_booking'] ?? '' ) ) {
					$companions = self::driver_conversion_companions( $by_id[$id], $rows );
					if ( ! $companions ) throw new InvalidArgumentException( 'Non ci sono altre persone con viaggio autonomo da aggiungere alla stessa auto. Ricarichi la scheda.' );
					foreach ( $companions as $companion ) {
						self::write( $companion['participant_id'], array( 'companion_of' => (int) $id ) );
						self::audit_locked( $companion, 'TRAVEL_COMPANION', array( 'previous_companion_of' => $companion['companion_of'] ?? 0, 'companion_of' => (int) $id ), 'WP#' . get_current_user_id() );
						$added_companions[] = trim( $companion['first_name'] . ' ' . $companion['last_name'] );
					}
					$audit_context['companion_ids'] = array_map( 'intval', array_column( $companions, 'participant_id' ) );
				}
			} elseif ( 'need' === $action && 'OWN' === $row['mode'] ) {
				$choice = array( 'mode' => 'NEED', 'waitlist' => true, 'origin' => $requested_details['origin'] ?? '', 'fallback' => $requested_details['fallback'] ?? '' );
				$ride = $requested_details['ride'] ?? '';
				if ( '' !== $ride && 'queue' !== $ride ) {
					if ( ! is_string( $ride ) || ! preg_match( '/^([1-9][0-9]*):([a-f0-9]{64})$/D', $ride, $match ) ) throw new InvalidArgumentException( 'Selezioni una partenza disponibile.' );
					$selected_driver = (int) $match[1];
					if ( ! $managed_event ) {
						// Servi prima le richieste già in coda, sotto lo stesso blocco evento.
						self::maintain_locked( $event_id );
						$rows = self::rows( $event_id, true );
						$by_id = array_column( $rows, null, 'participant_id' );
					}
					$driver = $by_id[$selected_driver] ?? null;
					if ( ! $driver || ! self::driver_bookable( $driver ) || self::route_key( $driver ) !== $match[2] || ! self::free_seats( $driver, $rows ) ) throw new InvalidArgumentException( 'La partenza è cambiata o i posti sono esauriti. Ricarichi la scheda per scegliere di nuovo.' );
					$choice['origin'] = $driver['origin'];
					if ( ! $managed_event ) {
						$choice['driver_id'] = $selected_driver;
						$choice['price_cents'] = $driver['price_cents'];
						$choice['route_key'] = $match[2];
					}
				}
				$validated = self::validate_people( array( 'travel' => $config, 'event_starts_at' => get_post_meta( $event_id, '_mi_event_starts_at', true ) ), array( $row ), array( array_merge( $row, array( 'travel' => $choice ) ) ), $row['buyer_email'] );
				if ( is_wp_error( $validated ) ) throw new InvalidArgumentException( $validated->get_error_message() );
				if ( '' === $validated[0]['travel']['origin'] && 'queue' !== $ride ) throw new InvalidArgumentException( 'Selezioni una partenza o la lista d’attesa.' );
				$row = array_merge( $row, $validated[0]['travel'] );
				if ( 'ASSIGNED' === $row['state'] ) {
					$row['departure_at'] = $driver['departure_at'];
					self::notify_locked( $driver, 'Nuovo passeggero', $row['first_name'] . ' ' . $row['last_name'] . ' ha scelto il suo passaggio. Il posto è assegnato.' );
				}
				$row['companion_of'] = 0;
				self::write( $id, array( 'created_at' => current_time( 'mysql', true ) ) );
			} elseif ( 'own' === $action && 'NEED' === $row['mode'] ) {
				if ( ! empty( $row['driver_id'] ) && in_array( $row['state'], array( 'ASSIGNED', 'OFFERED' ), true ) ) {
					if ( '1' !== ( $requested_details['confirm_release'] ?? '' ) || $row['state'] !== ( $requested_details['expected_state'] ?? '' ) || (int) $row['driver_id'] !== (int) $expected_driver || (string) ( $row['offer_expires_at'] ?? '' ) !== (string) $expected_expiry || ( ! $managed_event && (int) $row['offer_revision'] !== (int) ( $requested_details['offer_revision'] ?? 0 ) ) ) throw new InvalidArgumentException( 'Verifichi il passaggio attuale e confermi la liberazione del posto.' );
					$released_driver = $by_id[$row['driver_id']] ?? null;
					if ( 'ASSIGNED' === $row['state'] && self::departed( $released_driver ?: $row ) ) throw new InvalidArgumentException( 'L’auto è già partita. Il passaggio resta confermato.' );
					$released_message = $row['first_name'] . ' ' . $row['last_name'] . ' ha rinunciato al passaggio e si organizzerà autonomamente; il posto è di nuovo disponibile.';
					if ( 'ASSIGNED' === $row['state'] ) {
						$title = sanitize_text_field( get_the_title( $event_id ) );
						$name = trim( $row['first_name'] . ' ' . $row['last_name'] );
						$own_confirmation = 'Buongiorno ' . self::buyer_name( $row ) . ",\n\nle confermiamo che parteciperà a " . $title . " con mezzi propri. La sua iscrizione all’evento resta attiva.";
						if ( $released_driver ) {
							$released_message = 'Buongiorno ' . self::buyer_name( $released_driver ) . ",\n\n"
								. $name . ' ha rinunciato al passaggio per ' . $title . " e raggiungerà l’evento con mezzi propri.\n\nIl posto nella sua auto è di nuovo disponibile.";
						}
					}
				}
				if ( $managed_event ) {
					$own_confirmation = 'La segreteria ha impostato il viaggio con mezzi propri per ' . trim( $row['first_name'] . ' ' . $row['last_name'] ) . '.';
					$released_message = $own_confirmation . ' Il posto nella sua auto non è più riservato a questa persona.';
				}
				$audit_context = array( 'previous_state' => $row['state'], 'previous_driver_id' => $row['driver_id'], 'previous_required_ride' => (int) $row['required_ride'] );
				$row['state'] = 'NONE'; $row['driver_id'] = null; $row['mode'] = 'OWN'; $row['required_ride'] = 0; $row['decision_deadline_at'] = null;
				$row['origin'] = ''; $row['departure_at'] = null; $row['price_cents'] = 0;
			} elseif ( 'own' === $action && 'DRIVER' === $row['mode'] && 0 === (int) $row['seats'] ) {
				if ( self::departed( $row ) ) throw new InvalidArgumentException( 'L’auto è già partita. Gli accompagnatori restano nello stesso equipaggio.' );
				if ( ! empty( self::seat_counts( $rows )[$id] ) ) throw new InvalidArgumentException( 'Ritiri prima i passaggi ancora associati all’auto.' );
				$audit_context = array( 'previous_mode' => 'DRIVER' );
				$row['mode'] = 'OWN'; $row['origin'] = ''; $row['departure_at'] = null; $row['price_cents'] = 0;
				self::$batched_notices = array();
				foreach ( $rows as $companion ) if ( (int) ( $companion['companion_of'] ?? 0 ) === (int) $id ) {
					self::write( $companion['participant_id'], array( 'companion_of' => 0 ) );
					self::audit_locked( $companion, 'TRAVEL_AUTONOMOUS', array( 'previous_companion_of' => $id ), $managed_event ? 'WP#' . get_current_user_id() : 'PARTICIPANT_LINK' );
					if ( self::admitted( $companion ) ) self::notify_locked( $companion, 'Trasferimento aggiornato', trim( $companion['first_name'] . ' ' . $companion['last_name'] ) . ' viaggerà con mezzi propri. Per richiedere un passaggio può contattare la segreteria.' );
				}
			} elseif ( 'own' === $action && 'OWN' === $row['mode'] && $managed_event && ! empty( $row['companion_of'] ) ) {
				$linked_driver = $by_id[$row['companion_of']] ?? null;
				if ( (int) $row['companion_of'] !== (int) ( $requested_details['expected_companion_id'] ?? 0 ) || self::crew_driver( $linked_driver ) ) throw new InvalidArgumentException( 'Il collegamento all’auto è cambiato. Aggiorni gli equipaggi.' );
				$audit_context = array( 'previous_state' => $row['state'], 'previous_companion_of' => (int) $row['companion_of'] );
				$row['companion_of'] = 0;
			} else throw new InvalidArgumentException( 'Scelta non disponibile.' );
			$removed_free = in_array( $action, array( 'reduce_seats', 'update_seats' ), true ) ? (int) $by_id[$id]['seats'] - (int) $row['seats'] : 0;
			$added_seats = 'update_seats' === $action ? max( 0, (int) $row['seats'] - (int) $by_id[$id]['seats'] ) : 0;
			if ( $removed_free > 0 || $added_seats > 0 ) {
				self::$batched_notices = array();
				if ( $added_seats > 0 ) {
					foreach ( $rows as $person ) if ( 'NEED' === $person['mode'] && self::admitted( $person ) && ! self::booking_expired( $person ) ) $offer_revisions_before[(int) $person['participant_id']] = (int) ( $person['offer_revision'] ?? 0 );
				}
			}
			$row['offer_expires_at'] = null;
			self::write( $id, array_intersect_key( $row, array_flip( array( 'state', 'driver_id', 'mode', 'required_ride', 'offer_expires_at', 'decision_deadline_at', 'seats', 'origin', 'departure_at', 'price_cents', 'companion_of' ) ) ) );
			if ( 'driver' === $action ) {
				$message = 'L’organizzatore ha aggiornato il trasferimento di ' . trim( $row['first_name'] . ' ' . $row['last_name'] ) . ': Vado in auto e offro posti.'
					. "\n\nPosti offerti per altri iscritti: " . (int) $row['seats'] . ' (esclusi conducente e accompagnatori già previsti).'
					. "\nPartenza da: " . $row['origin']
					. "\nData e ora di partenza: " . wp_date( 'd/m/Y H:i', strtotime( $row['departure_at'] . ' UTC' ), wp_timezone() )
					. "\nContributo per persona, andata e ritorno: " . ( $row['price_cents'] ? number_format( $row['price_cents'] / 100, 2, ',', '.' ) . ' € da versare direttamente al conducente.' : 'nessun rimborso previsto.' )
					. "\n\nPuò aprire la scheda di viaggio per consultare i dettagli e i passeggeri. I posti disponibili vengono proposti automaticamente alle persone in attesa secondo le regole dei passaggi; il posto viene assegnato quando la proposta è accettata.";
				if ( $added_companions ) $message .= "\n\nAccompagnatori già a bordo: " . implode( ', ', $added_companions ) . '. Non occupano i posti offerti per altri iscritti.';
				self::notify_locked( $row, 'Conferma posti offerti in auto', $message );
			}
			if ( $released_driver && self::driver_active( $released_driver ) ) self::notify_locked( $released_driver, 'Posto auto liberato', $released_message );
			if ( 'decline' === $action ) self::notify_locked( $row, 'Proposta di passaggio rifiutata', self::offer_followup_message( $row, $deadline, $event_start, time() ) );
			if ( in_array( $action, array( 'need', 'own' ), true ) ) {
				$audit_context['previous_mode'] = $by_id[$id]['mode'];
				if ( 'own' === $action ) {
					$message = $row['first_name'] . ' ' . $row['last_name'] . ' partecipa con viaggio autonomo.';
					self::notify_locked( $row, 'Trasferimento aggiornato', $own_confirmation ?? $message );
					self::notify_locked( $row, 'Trasferimento aggiornato', $message, array(), true );
				}
			}
			self::audit_locked( $row, 'TRAVEL_' . strtoupper( $action ), array_merge( $audit_context, array( 'previous_driver_id' => $audit_context['previous_driver_id'] ?? ( $by_id[$id]['driver_id'] ?? null ) ) ), $managed_event ? 'WP#' . get_current_user_id() : 'PARTICIPANT_LINK' );
			self::refresh_booking_locked( $row['registration_id'], ! in_array( $action, array( 'need', 'accept', 'withdraw_request' ), true ) );
			$pause_reason = self::maintain_locked( $event_id, $id, $managed_event ? ( $selected_driver ?? 0 ) : 0, 'need' === $action || 'withdraw_request' === $action, 'withdraw_request' === $action ? (int) $row['registration_id'] : 0 );
			if ( 'rejoin' === $action ) {
				$current = array_column( self::rows( $event_id, true ), null, 'participant_id' );
				if ( 'WAITING' === $current[$id]['state'] ) {
					$message = trim( $row['first_name'] . ' ' . $row['last_name'] ) . ' è di nuovo in lista per un passaggio. Riceverà una proposta se si libera un posto entro il ' . self::travel_date( $deadline ) . '.';
					self::notify_locked( $row, 'Rientro in lista per un passaggio', $message );
					self::notify_locked( $row, 'Rientro in lista per un passaggio', $message, array(), true );
				}
			} elseif ( 'update_seats' === $action && ! $added_seats && ! $removed_free && ( $by_id[$id]['origin'] !== $row['origin'] || $by_id[$id]['departure_at'] !== $row['departure_at'] || (int) $by_id[$id]['price_cents'] !== (int) $row['price_cents'] ) ) {
				$message = 'Partenza aggiornata per l’auto di ' . trim( $row['first_name'] . ' ' . $row['last_name'] ) . ': ' . self::describe( $row ) . '.' . ( empty( $row['price_cents'] ) ? ' Nessun rimborso previsto.' : '' );
				self::notify_locked( $row, 'Dettagli della partenza aggiornati', $message );
				self::notify_locked( $row, 'Dettagli della partenza aggiornati', $message, array(), true );
			} elseif ( 'withdraw' === $action ) {
				$name = trim( $row['first_name'] . ' ' . $row['last_name'] );
				$title = sanitize_text_field( get_the_title( $event_id ) );
				self::notify_locked( $row, 'Ritiro dei posti offerti', 'Buongiorno ' . self::buyer_name( $row ) . ",\n\nle confermiamo il ritiro dei posti offerti nella sua auto per " . $title . '. La sua iscrizione all’evento resta attiva.' );
				$summary = $name . ' ha ritirato i posti offerti nella sua auto per ' . $title . '. La sua iscrizione all’evento resta attiva.';
				$current = array_column( self::rows( $event_id, true ), null, 'participant_id' );
				foreach ( $rows as $person ) {
					if ( (int) $person['driver_id'] !== (int) $id || ! in_array( $person['state'], array( 'ASSIGNED', 'OFFERED' ), true ) || ! self::admitted( $person ) ) continue;
					$after = $current[$person['participant_id']];
					$summary .= "\n\n" . trim( $person['first_name'] . ' ' . $person['last_name'] ) . ( 'ASSIGNED' === $person['state'] ? ' ha perso il passaggio assegnato.' : ' ha perso il passaggio proposto.' );
					if ( 'OFFERED' === $after['state'] ) $summary .= ' È già disponibile una nuova proposta, in attesa di risposta.';
					elseif ( 'WAITING' === $after['state'] && empty( $after['decision_deadline_at'] ) && ! $pause_reason ) $summary .= ' È ancora in attesa di un altro passaggio.';
					elseif ( ! empty( $after['decision_deadline_at'] ) ) $summary .= ' Si attende la scelta sul viaggio autonomo.';
					else $summary .= ' Al momento non risultano nuove proposte.';
				}
				self::notify_locked( $row, 'Ritiro dei posti offerti', $summary, array(), true );
			} elseif ( 'withdraw_request' === $action ) {
				$current = array_column( self::rows( $event_id, true ), null, 'participant_id' );
				$primary = $current[$id] ?? $row;
				$companions = array();
				foreach ( array_slice( $request_notice_ids, 1 ) as $companion_id ) if ( isset( $current[$companion_id] ) ) $companions[] = trim( $current[$companion_id]['first_name'] . ' ' . $current[$companion_id]['last_name'] );
				$actor_name = trim( $primary['first_name'] . ' ' . $primary['last_name'] );
				$title = sanitize_text_field( get_the_title( $event_id ) );
				$participant_list = $companions ? 'per lei e per gli accompagnatori che viaggiavano con lei: ' . implode( ', ', $companions ) : 'per lei';
				$necessity = ! empty( $primary['required_ride'] ) ? 'necessario' : 'facoltativo';
				$passenger_message = 'Buongiorno ' . self::buyer_name( $primary ) . ",\n\nle confermiamo che l’offerta di posti nella sua auto per " . $title . ' è stata ritirata. La richiesta di passaggio è stata avviata ' . $participant_list . '.';
				if ( $displaced_passenger_ids ) $passenger_message .= "\n\nIl sistema sta cercando un’altra auto anche per i passeggeri che avevano accolto il suo passaggio.";
				$passenger_message .= "\n\nPer tutti i partecipanti indicati, il passaggio è stato registrato come " . $necessity . '.';
				$passenger_message .= ! empty( $primary['required_ride'] )
					? ' Se per una persona non viene assegnato un posto entro il termine, la sua partecipazione sarà annullata.'
					: ' Se non si trova un posto, le iscrizioni restano attive e ciascuno potrà raggiungere l’evento con mezzi propri.';
				$secretariat_message = $actor_name . ' ha ritirato l’offerta di posti nella sua auto per ' . $title . ' e ha richiesto un passaggio ' . $necessity . ' per ' . ( $companions ? $actor_name . ' e gli accompagnatori ' . implode( ', ', $companions ) : $actor_name ) . '.';
				if ( $displaced_passenger_ids ) $secretariat_message .= ' La ricerca di un’altra auto è stata riavviata anche per i passeggeri che avevano accolto il suo passaggio.';
				self::notify_locked( $primary, 'Richiesta di passaggio aggiornata – ' . $title, $passenger_message );
				self::notify_locked( $primary, 'Richiesta di passaggio aggiornata – ' . $title, $secretariat_message, array(), true );
				foreach ( $request_notice_ids as $request_id ) self::notify_ride_request_locked( $event_id, $request_id, $request_origin, $pause_reason, $id );
			} elseif ( $removed_free > 0 ) {
				$name = trim( $row['first_name'] . ' ' . $row['last_name'] );
				$title = sanitize_text_field( get_the_title( $event_id ) );
				$free = self::free_seats( $row, self::rows( $event_id, true ) );
				$removed = 1 === $removed_free ? '1 posto libero' : $removed_free . ' posti liberi';
				$remaining = 0 === $free ? 'Non restano posti liberi.' : ( 1 === $free ? 'Resta 1 posto libero.' : 'Restano ' . $free . ' posti liberi.' );
				$subject = 'Riduzione dei posti liberi – ' . $title;
				self::notify_locked( $row, $subject, 'Buongiorno ' . self::buyer_name( $row ) . ",\n\nle confermiamo il ritiro di " . $removed . ' nella sua auto per ' . $title . '. ' . $remaining );
				self::notify_locked( $row, $subject, $name . ' ha ritirato ' . $removed . ' nella sua auto per ' . $title . '. ' . $remaining, array(), true );
			} elseif ( $added_seats > 0 ) {
				$name = trim( $row['first_name'] . ' ' . $row['last_name'] );
				$title = sanitize_text_field( get_the_title( $event_id ) );
				$current_rows = self::rows( $event_id, true );
				$current_by_id = array_column( $current_rows, null, 'participant_id' );
				$driver = $current_by_id[$id];
				$new_offers = array();
				foreach ( $offer_revisions_before as $waiting_id => $previous_revision ) {
					$person = $current_by_id[$waiting_id] ?? null;
					if ( $person && 'OFFERED' === $person['state'] && (int) $person['driver_id'] === (int) $id && (int) $person['offer_revision'] > $previous_revision ) $new_offers[] = trim( $person['first_name'] . ' ' . $person['last_name'] );
				}
				$free = self::free_seats( $driver, $current_rows );
				$added = 1 === $added_seats ? '1 posto' : $added_seats . ' posti';
				$offer_summary = $new_offers
					? ' La proposta di passaggio è stata inviata a: ' . implode( ', ', $new_offers ) . '.'
					: ' Al momento non è stato proposto alcun passaggio.';
				$free_summary = 0 === $free ? 'Non restano posti liberi.' : ( 1 === $free ? 'Resta 1 posto libero.' : 'Restano ' . $free . ' posti liberi.' );
				$subject = 'Aumento dei posti in auto – ' . $title;
				$driver_message = 'Buongiorno ' . self::buyer_name( $row ) . ",\n\nle confermiamo che ha aggiunto " . $added . ' alla disponibilità della sua auto per ' . $title . '.' . $offer_summary . ' ' . $free_summary;
				$secretariat_message = $name . ' ha aggiunto ' . $added . ' alla disponibilità della sua auto per ' . $title . '.' . $offer_summary . ' ' . $free_summary;
				self::notify_locked( $row, $subject, $driver_message );
				self::notify_locked( $row, $subject, $secretariat_message, array(), true );
			}
			if ( null !== self::$batched_notices ) {
				$notices = self::$batched_notices;
				self::$batched_notices = null;
				foreach ( $notices as $notice ) self::enqueue_notice_locked( $notice['row'], $event_id, $notice['snapshot'], $notice['secretariat'] );
			}
			if ( 'need' === $action ) self::notify_ride_request_locked( $event_id, $id, $row['origin'], $pause_reason );
			if ( 'accept' === $action ) {
				$status = $wpdb->get_var( $wpdb->prepare( "SELECT status FROM {$wpdb->prefix}mi_registrations WHERE id=%d", $row['registration_id'] ) ); self::check();
				self::notify_accepted_ride_locked( $row, $status );
			}
			if ( $managed_event && ! empty( $selected_driver ) ) {
				$offered = $wpdb->get_var( $wpdb->prepare( "SELECT driver_id FROM {$wpdb->prefix}mi_travel WHERE participant_id=%d AND state='OFFERED'", $id ) ); self::check();
				if ( (int) $offered !== $selected_driver ) throw new InvalidArgumentException( 'Il posto non è più disponibile. Ricarichi la scheda e scelga di nuovo.' );
			}
			self::check( $wpdb->query( 'COMMIT' ) );
		} catch ( Throwable $error ) { $wpdb->query( 'ROLLBACK' ); return new WP_Error( 'mi_travel_decision', $error instanceof InvalidArgumentException ? $error->getMessage() : 'Aggiornamento non riuscito. Riprovi.' ); }
		finally {
			self::$batched_notices = null;
			if ( $owns_event_lease ) MI_Event_Deletion::release( $event_id );
		}
		try { MI_Spedizione_Email::pianifica_spedizione(); } catch ( Throwable $ignored ) {}
		return true;
	}
	private static function lost_ride_description( $state ) {
		if ( 'ASSIGNED' === $state ) return 'il passaggio che lei aveva accettato';
		if ( 'OFFERED' === $state ) return 'il passaggio che le avevamo proposto';
		return 'il passaggio previsto';
	}
	private static function loss_decision_html( array $row, $personal ) {
		if ( empty( $row['required_ride'] ) ) {
			return '<p><strong>La sua iscrizione all’evento resta attiva anche senza risposta.</strong> Può raggiungere il luogo dell’evento con mezzi propri.</p>';
		}
		$expires = self::travel_date( strtotime( $row['decision_deadline_at'] . ' UTC' ) );
		$html = '<p>Per conservare il suo posto all’evento, confermi entro il <strong>' . esc_html( $expires ) . '</strong> che arriverà con mezzi propri.</p><p><strong>Se non conferma entro la scadenza, la sua partecipazione sarà annullata automaticamente.</strong></p>';
		if ( ! $personal ) $html .= '<p>Apra <strong>Gestione degli spostamenti</strong> e selezioni «Confermo che arriverò con mezzi propri».</p>';
		return $html;
	}
	private static function lost_ride_subject( $previous_state ) {
		if ( 'ASSIGNED' === $previous_state ) return 'Il passaggio confermato non è più disponibile';
		if ( 'OFFERED' === $previous_state ) return 'Il passaggio proposto non è più disponibile';
		return 'Il passaggio previsto non è più disponibile';
	}
	private static function previous_lost_ride_state( array $row ) {
		global $wpdb;
		$history = $wpdb->get_col( $wpdb->prepare( "SELECT detail_json FROM {$wpdb->prefix}mi_registration_events WHERE registration_id=%d AND event_type='TRAVEL_WAITING' ORDER BY id DESC", $row['registration_id'] ) );
		foreach ( (array) $history as $json ) {
			$details = json_decode( $json, true );
			if ( (int) ( $details['participant_id'] ?? 0 ) !== (int) $row['participant_id'] ) continue;
			if ( 'DRIVER_UNAVAILABLE' === ( $details['reason'] ?? '' ) && $row['decision_deadline_at'] === ( $details['decision_deadline_at'] ?? null ) ) return $details['previous_state'] ?? '';
			break;
		}
		return '';
	}
	private static function render_summary( $row, $rows, $config, &$has_external_passages, $show_booking = true, $heading = 'Riepilogo del viaggio', $driver_offer_email = false ) {
		$id = (int) $row['participant_id'];
		$deadline = self::local_timestamp( $config['deadline'] );
		$deadline_passed = ! $deadline || $deadline <= time();
		$decision_deadline = empty( $row['decision_deadline_at'] ) ? false : strtotime( $row['decision_deadline_at'] . ' UTC' );
		$assigned = array();
		echo '<section class="travel-summary" aria-label="Riepilogo del trasferimento"><h2>' . esc_html( $heading ) . '</h2>';
		if ( $show_booking && ! in_array( $row['booking_status'], array( 'CONFIRMED', 'TRAVEL_PENDING' ), true ) ) echo '<p><strong>Iscrizione: ' . esc_html( array( 'CONFIRMED' => 'Confermata', 'PENDING_PAYMENT' => 'Pagamento atteso', 'TRAVEL_PENDING' => 'In attesa di passaggio', 'CANCELLED' => 'Annullata', 'EXPIRED' => 'Scaduta', 'WAITLISTED' => 'In lista d’attesa', 'WAITLIST_OFFERED' => 'Posto proposto' )[$row['booking_status']] ?? $row['booking_status'] ) . '</strong></p>';
		if ( ! $decision_deadline && 'OFFERED' !== $row['state'] && 'DRIVER' !== $row['mode'] && trim( $config['instructions'] ) !== '' ) echo '<p>' . nl2br( esc_html( $config['instructions'] ) ) . '</p>';
		if ( ! $deadline_passed && in_array( $row['state'], array( 'WAITING', 'DECLINED', 'EXPIRED' ), true ) ) {
			$now = time();
			$start = self::local_timestamp( (string) get_post_meta( $row['event_id'], '_mi_event_starts_at', true ) );
			list( $cutoff, $reopens, $last ) = self::offer_windows( $deadline, $start, $now );
			if ( ! $decision_deadline && self::admitted( $row ) ) echo self::participation_outcome( $row, $deadline );
			if ( $now >= $cutoff && $reopens && ! $decision_deadline ) {
				echo '<p>La lista riaprirà dal <strong>' . esc_html( wp_date( 'd/m/Y H:i', $reopens, wp_timezone() ) ) . '</strong> fino al <strong>' . esc_html( wp_date( 'd/m/Y H:i', $last, wp_timezone() ) ) . '</strong>. ' . ( 'WAITING' === $row['state'] ? 'La richiesta resta in lista.' : 'Durante questo intervallo sarà possibile rientrare in lista.' ) . '</p>';
			} elseif ( $now >= $cutoff && 'WAITING' === $row['state'] && ! $decision_deadline ) {
				echo '<p>Il tempo per nuove proposte automatiche è terminato.</p>';
			}
		}
		if ( 'DRIVER' === $row['mode'] && ! $deadline_passed && $deadline - time() < self::event_offer_window_for( $row['event_id'] ) ) echo '<p>Al momento è possibile ridurre o ritirare i posti. Per aumentarli occorre una finestra completa di risposta.</p>';
		if ( 'WAITING' === $row['state'] && $decision_deadline > time() ) {
			echo '<p><strong>' . ucfirst( self::lost_ride_description( self::previous_lost_ride_state( $row ) ) ) . ' non è più disponibile.</strong> Non c’è più tempo per proporle un altro passaggio.</p>';
			echo self::loss_decision_html( $row, $show_booking );
		}
		elseif ( false !== $decision_deadline && $decision_deadline <= time() && ! empty( $row['required_ride'] ) && 'WAITING' === $row['state'] ) echo '<p>Il termine per scegliere è trascorso; la cancellazione automatica della partecipazione è in elaborazione. Può ancora annullare la partecipazione da questa pagina.</p>';
		$labels = array( 'WAITING' => 'In lista d’attesa per un passaggio', 'OFFERED' => 'Passaggio proposto: risponda entro la scadenza indicata', 'ASSIGNED' => 'Passaggio assegnato', 'DECLINED' => 'Proposta rifiutata', 'EXPIRED' => 'Proposta scaduta', 'CLOSED' => 'Passaggio chiuso', 'NONE' => 'Viaggio autonomo' );
		$companion_driver = empty( $row['companion_of'] ) ? null : ( array_column( $rows, null, 'participant_id' )[$row['companion_of']] ?? null );
		if ( $companion_driver && self::admitted( $row ) && self::crew_driver( $companion_driver ) ) {
			$driver_name = trim( $companion_driver['first_name'] . ' ' . $companion_driver['last_name'] );
			echo '<p><strong>In auto con ' . esc_html( $driver_name ) . '</strong></p>';
		} elseif ( 'OFFERED' !== $row['state'] && 'DRIVER' !== $row['mode'] && ! ( 'WAITING' === $row['state'] && $decision_deadline ) ) {
			echo '<p><strong>' . esc_html( $labels[$row['state']] ?? $row['state'] ) . '</strong></p>';
		}
		if ( $show_booking && 'TRAVEL_PENDING' === $row['booking_status'] && ( ! $row['required_ride'] || 'ASSIGNED' === $row['state'] ) ) echo '<p>La prenotazione resta in attesa della conferma di un passaggio per chi ne ha bisogno.</p>';
		if ( in_array( $row['booking_status'], array( 'WAITLISTED', 'WAITLIST_OFFERED' ), true ) ) echo '<p>Occorre prima completare l’ammissione all’evento; i passaggi saranno cercati successivamente.</p>';
		if ( in_array( $row['state'], array( 'ASSIGNED', 'OFFERED' ), true ) ) {
			if ( 'ASSIGNED' === $row['state'] ) echo '<p>' . esc_html( self::describe( $row ) ) . '</p>';
			if ( 'OFFERED' === $row['state'] ) {
				$departure = strtotime( $row['departure_at'] . ' UTC' );
				echo '<p><strong>Ritrovo:</strong> ' . esc_html( $row['origin'] ) . '.';
				if ( trim( $config['instructions'] ) !== '' ) echo '<br>' . nl2br( esc_html( trim( $config['instructions'] ) ) );
				echo '<br><strong>Partenza:</strong> ' . esc_html( wp_date( 'j F Y', $departure, wp_timezone() ) . ', ore ' . wp_date( 'H:i', $departure, wp_timezone() ) ) . '.';
				echo '<br><strong>Rimborso spese:</strong> ' . ( (int) $row['price_cents'] > 0 ? '€' . number_format( $row['price_cents'] / 100, 2, ',', '.' ) . ' a persona per l’intero viaggio di andata e ritorno, da versare direttamente al conducente.' : 'Non è previsto alcun rimborso.' ) . '</p>';
				$warning = self::late_offer_warning( $row, $deadline );
				if ( $warning ) echo '<p><strong>' . esc_html( $warning ) . '</strong></p>';
				else {
					$decision = 'Può accettare o rifiutare il passaggio entro il ';
					echo '<p><strong>' . $decision . esc_html( self::travel_date( strtotime( $row['offer_expires_at'] . ' UTC' ) ) ) . '.</strong></p><p>' . 'Il posto in auto è riservato per lei fino a quella scadenza. Se non risponde, tornerà disponibile.' . '</p>';
					if ( ! $deadline_passed && ! $decision_deadline ) echo self::participation_outcome( $row, $deadline );
				}
			}
			$driver = array_column( $rows, null, 'participant_id' )[$row['driver_id']] ?? null;
			if ( $driver ) echo '<p>' . self::driver_contact_html( $driver ) . '</p>';
		}
		if ( 'DRIVER' === $row['mode'] ) {
			if ( ! (int) $row['seats'] ) echo '<p>Viaggerà con la propria auto.</p>';
			$reserved = array(); $companions = array();
			foreach ( $rows as $passenger ) {
				if ( ! self::admitted( $passenger ) ) continue;
				$name = trim( $passenger['first_name'] . ' ' . $passenger['last_name'] );
				$contacts = self::person_contacts( $passenger );
				$contact_line = implode( ' · ', array_filter( array( esc_html( $name ), $contacts['phone'] ? ( $contacts['personal_phone'] ? '' : 'telefono del referente ' ) . self::phone_link( $contacts['phone'] ) : '', $contacts['email'] ? ( $contacts['personal_email'] ? '' : 'email del referente ' ) . '<a href="mailto:' . esc_attr( $contacts['email'] ) . '">' . esc_html( $contacts['email'] ) . '</a>' : '' ) ) );
				if ( (int) ( $passenger['companion_of'] ?? 0 ) === $id ) $companions[] = $contact_line;
				elseif ( (int) $passenger['driver_id'] === $id ) {
					if ( 'ASSIGNED' === $passenger['state'] ) {
						$assigned[] = $contact_line;
					} elseif ( 'OFFERED' === $passenger['state'] && strtotime( $passenger['offer_expires_at'] . ' UTC' ) > time() ) {
						$reserved[] = array( $name, wp_date( 'd/m/Y H:i', strtotime( $passenger['offer_expires_at'] . ' UTC' ), wp_timezone() ) );
					} else {
						continue;
					}
					if ( (int) $passenger['registration_id'] !== (int) $row['registration_id'] ) $has_external_passages = true;
				}
			}
			foreach ( array( 'Accompagnatori della prenotazione' => $companions, 'Passeggeri confermati' => $assigned, 'Proposte in attesa di risposta' => $reserved ) as $heading => $names ) {
				if ( ! $names ) continue;
				echo '<h3>' . esc_html( $heading ) . '</h3><ul>';
				foreach ( $names as $entry ) {
					if ( is_array( $entry ) ) echo '<li>' . esc_html( $entry[0] ) . ' · <strong>Risposta entro il ' . esc_html( $entry[1] ) . '</strong></li>';
					else echo '<li>' . $entry . '</li>';
				}
				echo '</ul>';
			}
			if ( self::driver_bookable( $row ) ) echo '<p><strong>Posti ancora liberi:</strong> ' . self::free_seats( $row, $rows ) . '</p>';
			$departure = $row['departure_at'] ? wp_date( 'd/m/Y H:i', strtotime( $row['departure_at'] . ' UTC' ), wp_timezone() ) : '';
			if ( $departure || $row['origin'] ) {
				echo '<p><strong>Partenza:</strong> ' . esc_html( implode( ' · ', array_filter( array( $row['origin'], $departure ) ) ) ) . '</p>';
			} elseif ( (int) $row['seats'] > 0 ) {
				echo '<p><strong>Partenza:</strong> Da definire</p>';
			}
			$instructions = self::additional_departure_instructions( $config['instructions'], $row['origin'], $departure );
			if ( '' !== $instructions ) echo '<p>' . nl2br( esc_html( $instructions ) ) . '</p>';
			if ( (int) $row['seats'] > 0 && (int) $row['price_cents'] > 0 ) {
				$amount = esc_html( number_format( $row['price_cents'] / 100, 2, ',', '.' ) ) . ' €';
				echo $driver_offer_email
					? '<p>È previsto che ogni persona accolta in auto versi direttamente al conducente un contributo totale di ' . $amount . ' (per andata e ritorno)'
					: '<p><strong>Contributo per persona, andata e ritorno:</strong> ' . $amount . ' da versare direttamente al conducente';
				if ( (int) $row['booking_total_cents'] > 0 ) echo ', separatamente dalle quote dell’evento';
				echo '.</p>';
			} elseif ( $driver_offer_email ) {
				echo '<p>Il passaggio non prevede contributi da parte delle persone accolte in auto.</p>';
			}
		}
		echo '</section>';
	}
	protected static function booking_expired( $row ) {
		return 'PENDING_PAYMENT' === $row['booking_status'] && ! empty( $row['booking_expires_at'] ) && strtotime( $row['booking_expires_at'] . ' UTC' ) <= time();
	}
	private static function driver_conversion_companions( $driver, array $rows ) {
		return array_values( array_filter( $rows, static function ( $person ) use ( $driver ) {
			return (int) $person['registration_id'] === (int) $driver['registration_id'] && (int) $person['event_id'] === (int) $driver['event_id'] && (int) $person['participant_id'] !== (int) $driver['participant_id'] && self::admitted( $person ) && ! self::booking_expired( $person ) && 'OWN' === $person['mode'] && 'NONE' === $person['state'] && empty( $person['driver_id'] ) && empty( $person['companion_of'] );
		} ) );
	}
	private static function linked_driver_companions( $driver, array $rows ) {
		return array_values( array_filter( $rows, static function ( $person ) use ( $driver ) {
			return (int) $person['registration_id'] === (int) $driver['registration_id'] && (int) $person['event_id'] === (int) $driver['event_id'] && (int) $person['participant_id'] !== (int) $driver['participant_id'] && (int) ( $person['companion_of'] ?? 0 ) === (int) $driver['participant_id'] && self::admitted( $person ) && ! self::booking_expired( $person ) && 'OWN' === $person['mode'] && 'NONE' === $person['state'] && empty( $person['driver_id'] );
		} ) );
	}
	private static function mode_form( $row, $config, $personal, array $rides, array $rows = array() ) {
		if ( self::booking_expired( $row ) ) return '';
		if ( 'ASSIGNED' === $row['state'] && self::departed( array_column( $rows, null, 'participant_id' )[$row['driver_id']] ?? $row ) ) return '';
		if ( ! empty( $row['companion_of'] ) ) return '<p>È già previsto come accompagnatore nella stessa prenotazione. Per modificare questa organizzazione, contatti la segreteria.</p>';
		if ( $config['enabled'] && self::admitted( $row ) && 'DRIVER' === $row['mode'] && 0 === (int) $row['seats'] && ! self::departed( $row ) && ! get_post_meta( $row['event_id'], '_mi_event_cancelled_at', true ) ) {
			return '<details class="travel-edit"><summary>Mi organizzo diversamente</summary><form method="post" data-travel-mode>' . ( $personal ? wp_nonce_field( 'mi_travel_' . $row['participant_id'], '_wpnonce', true, false ) : '' ) . '<input type="hidden" name="travel_action" value="own"><p>Anche gli accompagnatori della prenotazione risulteranno autonomi. Potrà poi richiedere un passaggio, se il termine è ancora aperto.</p><button type="submit">Confermi il trasferimento autonomo</button></form></details>';
		}
		if ( empty( $config['enabled'] ) || ! self::admitted( $row ) || ! in_array( $row['mode'], array( 'OWN', 'NEED' ), true ) || get_post_meta( $row['event_id'], '_mi_event_cancelled_at', true ) || get_post_meta( $row['event_id'], '_mi_event_cancellation_job', true ) ) return '';
		$need = 'OWN' === $row['mode'];
		$deadline = self::local_timestamp( $config['deadline'] );
		if ( $need && time() >= $deadline - self::event_offer_window_for( $row['event_id'] ) ) {
			$start = self::local_timestamp( (string) get_post_meta( $row['event_id'], '_mi_event_starts_at', true ) );
			list( , $reopens, $last ) = self::offer_windows( $deadline, $start, time() );
			if ( $reopens ) return '<p>Può richiedere un passaggio alla riapertura, dal <strong>' . esc_html( wp_date( 'd/m/Y H:i', $reopens, wp_timezone() ) ) . '</strong> fino al <strong>' . esc_html( wp_date( 'd/m/Y H:i', $last, wp_timezone() ) ) . '</strong>.</p>';
			return '<p>Il termine per richiedere un nuovo passaggio è trascorso.</p>';
		}
		if ( $personal && 'WAITING' === $row['state'] && ! empty( $row['decision_deadline_at'] ) && strtotime( $row['decision_deadline_at'] . ' UTC' ) > time() ) {
			$optional = empty( $row['required_ride'] );
			$intro = $optional ? '<p>Se lo desidera, può comunicarci che arriverà con mezzi propri.</p>' : '';
			$button_class = $optional ? ' class="travel-optional-action"' : '';
			return $intro . '<form method="post">' . wp_nonce_field( 'mi_travel_' . $row['participant_id'], '_wpnonce', true, false ) . '<input type="hidden" name="travel_action" value="own"><button type="submit"' . $button_class . '>Confermo che arriverò con mezzi propri</button></form>';
		}
		$edit_summary = $personal && 'NEED' === $row['mode'] && 'OFFERED' === $row['state'] ? 'Modifichi la richiesta di passaggio' : 'Modifichi il trasferimento';
		$html = '<details class="travel-edit"' . ( $personal && ! $need ? ' id="travel-own"' : '' ) . '><summary>' . esc_html( $edit_summary ) . '</summary><form method="post" data-travel-mode>';
		$driver_form = '';
		if ( ! $personal && $need ) {
			$driver_form = '<details class="travel-edit"><summary>Vado in auto e offro posti</summary><form method="post" data-travel-mode><input type="hidden" name="travel_action" value="driver"><label>Posti offerti per altri iscritti, esclusi conducente e accompagnatori già previsti<input type="number" name="seats" min="1" max="8" step="1" required></label><label>Località e punto di partenza<input name="origin" maxlength="180" required></label><label>Data e ora effettiva di partenza (gg/mm/aaaa hh:mm)<input name="departure" data-travel-departure placeholder="gg/mm/aaaa hh:mm" maxlength="16" required></label>';
			$driver_form .= '<p>Indichi il luogo e l’orario effettivi di partenza, dopo il termine dei passaggi e non oltre l’inizio dell’evento.</p>';
			$companions = self::driver_conversion_companions( $row, $rows );
			if ( $companions ) {
				$names = array_map( static function ( $person ) { return trim( $person['first_name'] . ' ' . $person['last_name'] ); }, $companions );
				$driver_form .= '<label><input type="checkbox" name="extend_booking" value="1">Estenda il cambio alle altre persone della prenotazione con viaggio autonomo: ' . esc_html( implode( ', ', $names ) ) . '.</label><p>Viaggeranno nella stessa auto come accompagnatori già a bordo. I posti offerti restano quelli disponibili per altri iscritti, esclusi questi accompagnatori.</p>';
			}
			if ( 'FIXED' === $config['price_mode'] ) $driver_form .= '<p>Contributo per persona, andata e ritorno: ' . esc_html( number_format( $config['price_cents'] / 100, 2, ',', '.' ) ) . ' € (stabilito per tutti dall’organizzatore).</p>';
			else $driver_form .= '<label>Contributo per persona, andata e ritorno (€)<input name="price" inputmode="decimal" value="0" required></label>';
			$driver_form .= '<p>La partenza deve essere successiva al termine dei passaggi e non oltre l’inizio dell’evento.</p><button type="submit">Confermi: Vado in auto e offro posti</button></form></details>';
		}
		if ( $personal ) $html .= wp_nonce_field( 'mi_travel_' . $row['participant_id'], '_wpnonce', true, false );
		$html .= '<input type="hidden" name="travel_action" value="' . ( $need ? 'need' : 'own' ) . '">';
		if ( $need ) {
			if ( $rides ) {
				$html .= '<label>Partenze disponibili<select name="ride" required><option value="">' . ( $personal ? 'Scelga il passaggio che desidera ricevere' : 'Scelga il passaggio per questa persona' ) . '</option>';
				foreach ( $rides as $ride ) {
					$label = $ride['origin'] . ' · ' . $ride['departure'] . ' · ' . $ride['seats'] . ( 1 === $ride['seats'] ? ' posto libero' : ' posti liberi' ) . ' · ' . ( $ride['price_cents'] ? number_format( $ride['price_cents'] / 100, 2, ',', '.' ) . ' € A/R' : 'gratuito' );
					$html .= '<option value="' . esc_attr( $ride['id'] . ':' . $ride['route_key'] ) . '">' . esc_html( $label ) . '</option>';
				}
				$html .= '<option value="queue">Qualsiasi partenza · proposta automatica</option></select></label>';
				if ( $personal ) $html .= '<p>Se sceglie una partenza, il posto viene assegnato quando conferma. Con «Qualsiasi partenza» riceverà una proposta da accettare.</p>';
			} else {
				$html .= '<p>Al momento non ci sono posti liberi. Può entrare in lista d’attesa per ricevere una proposta.</p><input type="hidden" name="ride" value="queue">';
			}
			$html .= '<label>Se manca il passaggio<select name="fallback" required><option value="">Scelga</option><option value="ANYWAY">Partecipo anche senza passaggio</option><option value="REQUIRED">Partecipo solo se trovo un passaggio</option></select></label>';
		} else {
			$html .= '<p>Con il viaggio autonomo uscirà dalla lista passaggi.</p>';
			if ( in_array( $row['state'], array( 'OFFERED', 'ASSIGNED' ), true ) ) {
				$html .= '<input type="hidden" name="driver_id" value="' . (int) $row['driver_id'] . '"><input type="hidden" name="expected_state" value="' . esc_attr( $row['state'] ) . '"><input type="hidden" name="offer_revision" value="' . (int) ( $row['offer_revision'] ?? 0 ) . '"><input type="hidden" name="offer_expires_at" value="' . esc_attr( $row['offer_expires_at'] ) . '"><label><input type="checkbox" name="confirm_release" value="1" required>Confermo di liberare il posto ' . ( 'OFFERED' === $row['state'] ? 'proposto' : 'assegnato' ) . ' e avvisare il conducente.</label>';
			}
		}
		return $html . '<button type="submit">Confermi: ' . ( $need ? 'Cerco un passaggio' : 'Viaggio autonomo' ) . '</button></form></details>' . $driver_form;
	}
	private static function cancellation_seat_page( $id, $token, $cancellation_id, $event_id ) {
		$message = '';
		$confirmed_notice = 'Ha già offerto un posto in più per questa disiscrizione.';
		if ( 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) && isset( $_POST['confirm_seat'] ) ) {
			check_admin_referer( 'mi_cancellation_seat_' . $id . '_' . $cancellation_id );
			$result = self::decide( $id, $token, 'cancellation_seat', 0, '', 0, array( 'cancellation_id' => $cancellation_id, 'price' => sanitize_text_field( wp_unslash( $_POST['price'] ?? '' ) ) ) );
			$message = is_wp_error( $result ) ? $result->get_error_message() : ( true === $result ? 'Grazie, ha offerto un posto in più.' : $confirmed_notice );
		}
		try {
			$invite = self::cancellation_invitation( $id, $cancellation_id );
			if ( ! $message && ! empty( $invite['confirmed'] ) ) $message = $confirmed_notice;
			if ( ! $message ) {
				$driver = array_column( self::rows( $event_id ), null, 'participant_id' )[$id] ?? null;
				if ( ! $invite || ! $driver || ! self::can_offer_cancellation_seat( $driver ) ) {
					$message = 'Non è più possibile offrire questo posto.';
				} else {
					global $wpdb;
					$name = $wpdb->get_var( $wpdb->prepare( "SELECT CONCAT_WS(' ', first_name, last_name) FROM {$wpdb->prefix}mi_participants WHERE id=%d AND registration_id=%d AND status='CANCELLED'", $invite['participant_id'], $invite['registration_id'] ) );
					self::check();
					if ( ! $name ) $message = 'Proposta non disponibile.';
				}
			}
		} catch ( Throwable $error ) { $message = 'Verifica temporaneamente non disponibile. Riprovi.'; }
		echo '<!doctype html><html lang="it"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Offerta di un posto in auto</title><style>';
		readfile( __DIR__ . '/../assets/ui-tokens.css' );
		readfile( __DIR__ . '/../assets/travel-page.css' );
		echo '</style></head><body><main class="mi-travel-page"><h1>' . esc_html( get_the_title( $event_id ) ) . '</h1>';
		if ( $message ) echo '<p role="status">' . esc_html( $message ) . '</p>';
		else {
			echo '<form method="post"><p>La partecipazione di <strong>' . esc_html( $name ) . '</strong> è stata annullata. Conferma di voler mettere a disposizione un posto in più nella sua auto?</p>';
			wp_nonce_field( 'mi_cancellation_seat_' . $id . '_' . $cancellation_id );
			if ( 0 === (int) $driver['seats'] ) {
				$config = self::config( $event_id );
				if ( 'FIXED' === $config['price_mode'] ) echo '<p>' . self::ride_reimbursement_html( $config['price_cents'] ) . '</p>';
				else echo '<label>Contributo per persona, andata e ritorno (€) <input name="price" type="number" step="0.01" min="0" max="1000000" required></label>';
			}
			echo '<button type="submit" name="confirm_seat" value="1">Conferma l’offerta</button> · <a href="' . esc_url( self::url( $id ) ) . '">Annulla</a></form>';
		}
		echo '</main></body></html>';
		exit;
	}

	public static function route() {
		$id = absint( $_GET['mi_travel'] ?? 0 ); if ( ! $id ) return;
		nocache_headers(); header( 'Referrer-Policy: no-referrer' ); header( 'X-Robots-Tag: noindex, nofollow, noarchive' );
		$token = sanitize_text_field( wp_unslash( $_GET['travel_token'] ?? '' ) );
		if ( ! self::valid_token( $id, $token ) ) wp_die( 'Collegamento non valido o revocato. Chieda un nuovo collegamento alla segreteria.', '', array( 'response' => 403 ) );
		global $wpdb;
		$event_id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT event_id FROM {$wpdb->prefix}mi_travel WHERE participant_id=%d", $id ) );
		if ( ! $event_id ) wp_die( 'Viaggio non disponibile.', '', array( 'response' => 404 ) );
		if ( isset( $_GET['mi_cancellation_seat'] ) ) self::cancellation_seat_page( $id, $token, absint( $_GET['mi_cancellation_seat'] ), $event_id );
		$message = '';
		if ( 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
			$lease = MI_Event_Deletion::enter( $event_id );
			if ( is_wp_error( $lease ) ) wp_die( 'Evento temporaneamente non disponibile. Riprovi.', '', array( 'response' => 409 ) );
			try {
			if ( ! self::valid_token( $id, $token ) ) wp_die( 'Collegamento revocato.', '', array( 'response' => 403 ) );
			check_admin_referer( 'mi_travel_' . $id );
			$action = sanitize_key( wp_unslash( $_POST['travel_action'] ?? '' ) );
			if ( 'replace_link' === $action ) {
				$result = self::replace_link( $id );
				if ( ! is_wp_error( $result ) ) { wp_safe_redirect( $result ); exit; }
				$message = $result->get_error_message();
			} elseif ( 'cancel_participation' === $action ) {
				$event_start = self::local_timestamp( (string) get_post_meta( $event_id, '_mi_event_starts_at', true ) );
				$result = $event_start && $event_start <= time()
					? new WP_Error( 'mi_travel_event_started', 'L’evento è iniziato: il collegamento personale non consente più annullamenti.' )
					: ( '1' === ( $_POST['confirm_cancel'] ?? '' ) ? MI_Registration_Service::cancel_participant( $id, 'TRAVEL_LINK' ) : new WP_Error( 'mi_travel_confirm', 'Confermi esplicitamente l’annullamento della partecipazione.' ) );
				$message = is_wp_error( $result ) ? $result->get_error_message() : 'Partecipazione annullata. La segreteria ha ricevuto la comunicazione.';
			} else {
				$details = array();
				foreach ( array( 'origin', 'departure', 'price' ) as $field ) if ( isset( $_POST[$field] ) ) $details[$field] = sanitize_text_field( wp_unslash( $_POST[$field] ) );
				if ( 'decline_confirmed' === $action ) {
					$action = 'decline';
					$details['confirm_late_decline'] = true;
				}
				$details += array_intersect_key( wp_unslash( $_POST ), array_flip( array( 'ride', 'fallback', 'expected_state', 'confirm_release', 'offer_revision', 'expected_seats', 'expected_route' ) ) );
				$result = self::decide( $id, $token, $action, absint( $_POST['driver_id'] ?? 0 ), sanitize_text_field( wp_unslash( $_POST['offer_expires_at'] ?? '' ) ), absint( $_POST['seats'] ?? 0 ), $details );
				$message = is_wp_error( $result ) ? $result->get_error_message() : ( 'reduce_seats' === $action ? 'Posti liberi ritirati. I passaggi già confermati o proposti restano invariati.' : ( 'update_seats' === $action ? 'Modifiche salvate. Il riepilogo qui sotto è aggiornato.' : ( 'withdraw_request' === $action ? 'Offerta ritirata. La ricerca di un passaggio è stata avviata per la prenotazione.' : 'Spostamento aggiornato.' ) ) );
			}
			} finally { MI_Event_Deletion::release( $event_id ); }
		}
		$maintenance = get_transient( 'mi_travel_maintained_' . $event_id ) ? null : self::maintain( $event_id );
		if ( is_wp_error( $maintenance ) ) $message = $maintenance->get_error_message();
		$rows = self::rows( $event_id ); $row = array_column( $rows, null, 'participant_id' )[$id] ?? null;
		if ( ! $row ) wp_die( 'Viaggio non disponibile.' );
		$config = self::config( $event_id );
		$deadline = self::local_timestamp( $config['deadline'] );
		$deadline_passed = false === $deadline || $deadline <= time();
		$event_cancelled = get_post_meta( $event_id, '_mi_event_cancellation_job', true ) || get_post_meta( $event_id, '_mi_event_cancelled_at', true );
		$closed = $deadline_passed || $event_cancelled;
		$collects_payments = in_array( get_post_meta( $event_id, '_mi_economic_mode', true ), array( 'FULL_PAYMENT', 'DEPOSIT_BALANCE' ), true );
		$decision_deadline = ! empty( $row['decision_deadline_at'] ) ? strtotime( $row['decision_deadline_at'] . ' UTC' ) : false;
		$assigned = array();
		$has_external_passages = false;
		$withdrawal_warning = 'Verranno revocati anche i passaggi confermati e le proposte in attesa. Le persone interessate saranno avvisate.';
		$name = trim( $row['first_name'] . ' ' . $row['last_name'] );
		$title_intro = $name;
		$title = 'Scheda di viaggio per ' . get_the_title( $event_id );
		if ( 'DRIVER' === $row['mode'] && self::admitted( $row ) && (int) $row['seats'] > 0 ) $title .= ' · Posti offerti in auto: ' . (int) $row['seats'];
		echo '<!doctype html><html lang="it"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>' . esc_html( $title_intro . ' ' . $title ) . '</title><style>';
		readfile( __DIR__ . '/../assets/ui-tokens.css' );
		readfile( __DIR__ . '/../assets/travel-page.css' );
		echo '</style></head><body><main class="mi-travel-page"><header><h1>' . esc_html( $title_intro ) . '<br><span class="travel-title-detail">' . esc_html( $title ) . '</span></h1></header>';

		if ( $message ) echo '<p role="status">' . esc_html( $message ) . '</p>';
		self::render_summary( $row, $rows, $config, $has_external_passages, true, 'OFFERED' === $row['state'] ? 'Proposta di passaggio' : 'Riepilogo del viaggio' );
		$start = self::local_timestamp( (string) get_post_meta( $event_id, '_mi_event_starts_at', true ) );
		$started = $start && $start <= time();
		$mode_form_html = ! $started ? self::mode_form( $row, $config, true, self::available_rides( $rows ), $rows ) : '';
		$offer_open = 'OFFERED' === $row['state'] && ! self::booking_expired( $row ) && strtotime( $row['offer_expires_at'] . ' UTC' ) > time();
		$mode_form_after_decision = ! $started && 'NEED' === $row['mode'] && $offer_open;
		if ( ! $mode_form_after_decision ) echo $mode_form_html;

		if ( ! $started && ! $event_cancelled && self::admitted( $row ) ) {
			$is_driver = 'DRIVER' === $row['mode'] && ! self::departed( $row );
			$offered = $is_driver ? (int) $row['seats'] : 0;
			$free = $is_driver ? self::free_seats( $row, $rows ) : 0;
			$committed = $offered > $free;
			if ( $is_driver ) echo '<div id="travel-seats"></div>';
			if ( $free > 0 ) {
				echo '<details class="travel-edit"><summary>Ritirare i posti liberi</summary><form method="post">'; wp_nonce_field( 'mi_travel_' . $id );
				echo '<input type="hidden" name="expected_seats" value="' . $offered . '"><label>Quanti posti liberi desidera ritirare?<select name="seats">';
				for ( $count = 1; $count <= $free; ++$count ) {
					$remaining = $offered - $count;
					$label = $remaining ? $count . ( 1 === $count ? ' posto' : ' posti' ) : 'Tutti i posti offerti (' . $count . ')';
					echo '<option value="' . $remaining . '">' . esc_html( $label ) . '</option>';
				}
				echo '</select></label><button name="travel_action" value="reduce_seats">Confermare il ritiro dei posti liberi</button></form></details>';
			}
			if ( $offer_open ) {
				echo '<form method="post">'; wp_nonce_field( 'mi_travel_' . $id );
				echo '<input type="hidden" name="driver_id" value="' . esc_attr( $row['driver_id'] ) . '"><input type="hidden" name="offer_revision" value="' . (int) ( $row['offer_revision'] ?? 0 ) . '"><input type="hidden" name="offer_expires_at" value="' . esc_attr( $row['offer_expires_at'] ) . '"><button class="mi-travel-primary" name="travel_action" value="accept">Accettare il passaggio</button>';
				$warning = self::late_offer_warning( $row, $deadline );
				if ( $warning ) {
					echo '<details class="travel-edit"><summary>Rifiutare il passaggio</summary><p>' . esc_html( $warning ) . '</p><button class="mi-travel-danger" name="travel_action" value="decline_confirmed">Confermare il rifiuto e l’annullamento della partecipazione di ' . esc_html( $name ) . '</button></details>';
				} else echo '<button class="mi-travel-secondary" name="travel_action" value="decline">Rifiutare il passaggio</button>';
				echo '</form>';
			}
			if ( $mode_form_after_decision ) echo $mode_form_html;
			if ( ! $closed && time() < $deadline - self::event_offer_window_for( $event_id ) && 'NEED' === $row['mode'] && in_array( $row['state'], array( 'DECLINED', 'EXPIRED' ), true ) ) {
				echo '<form method="post">'; wp_nonce_field( 'mi_travel_' . $id );
				echo '<button class="mi-travel-secondary" name="travel_action" value="rejoin">Rientrare in lista d’attesa auto</button></form>';
			}
			if ( $is_driver ) {
				$can_add = ! $deadline_passed && $deadline - time() >= self::event_offer_window_for( $row['event_id'] ) && $offered < 8;
				$can_edit_route = ! $deadline_passed && ! $committed && ( $offered > 0 || $can_add );
				if ( $can_add || $can_edit_route ) {
					$label = ! $offered ? 'Offrire posti in auto' : ( $can_add && $can_edit_route ? 'Aggiungere posti o modificare la partenza' : ( $can_add ? 'Aggiungere posti' : 'Modificare i dettagli della partenza' ) );
					echo '<details class="travel-edit"><summary>' . esc_html( $label ) . '</summary><form method="post">'; wp_nonce_field( 'mi_travel_' . $id );
					echo '<input type="hidden" name="driver_id" value="' . esc_attr( $row['driver_id'] ) . '"><input type="hidden" name="offer_revision" value="' . (int) ( $row['offer_revision'] ?? 0 ) . '"><input type="hidden" name="offer_expires_at" value="' . esc_attr( $row['offer_expires_at'] ) . '"><input type="hidden" name="expected_route" value="' . esc_attr( self::route_key( $row ) ) . '"><input type="hidden" name="expected_seats" value="' . $offered . '">';
					$default_departure = $row['departure_at'] ? wp_date( 'd/m/Y H:i', strtotime( $row['departure_at'] . ' UTC' ), wp_timezone() ) : '';
					$default_price = 'FIXED' === $config['price_mode'] ? number_format( $config['price_cents'] / 100, 2, ',', '' ) : number_format( (int) $row['price_cents'] / 100, 2, ',', '' );
					echo '<div class="travel-fields">';
					if ( $can_add ) {
						$minimum = max( 1, $offered + ( $can_edit_route ? 0 : 1 ) );
						echo '<label>Totale posti da offrire<input type="number" name="seats" min="' . $minimum . '" max="8" step="1" value="' . $minimum . '" required></label>';
					} else {
						echo '<input type="hidden" name="seats" value="' . $offered . '">';
					}
					if ( $can_edit_route ) {
						echo '<label>Località e punto di partenza<input name="origin" maxlength="180" value="' . esc_attr( $row['origin'] ) . '" required></label><label>Data e ora di partenza (gg/mm/aaaa hh:mm)<input name="departure" inputmode="numeric" placeholder="gg/mm/aaaa hh:mm" maxlength="16" pattern="[0-9]{2}/[0-9]{2}/[0-9]{4} [0-9]{2}:[0-9]{2}" value="' . esc_attr( $default_departure ) . '" required></label>';
						if ( 'DRIVER' === $config['price_mode'] ) echo '<label>Contributo per persona A/R (€)<input name="price" inputmode="decimal" value="' . esc_attr( $default_price ) . '" required></label>';
					}
					echo '<button class="mi-travel-primary" name="travel_action" value="update_seats">Salvare le modifiche</button></div></form></details>';
				}
				if ( $committed ) { echo '<details class="travel-edit"><summary>Ritirare tutta l’offerta</summary><form method="post">'; wp_nonce_field( 'mi_travel_' . $id ); echo '<input type="hidden" name="driver_id" value="' . esc_attr( $row['driver_id'] ) . '"><input type="hidden" name="offer_revision" value="' . (int) ( $row['offer_revision'] ?? 0 ) . '"><input type="hidden" name="offer_expires_at" value="' . esc_attr( $row['offer_expires_at'] ) . '"><p>' . esc_html( $withdrawal_warning ) . '</p><button class="mi-travel-danger" name="travel_action" value="withdraw" formnovalidate>Confermare il ritiro di tutta l’offerta</button></form></details>'; }
				if ( $is_driver && $offered > 0 && ! self::booking_expired( $row ) && $deadline && time() < $deadline - self::event_offer_window_for( $event_id ) ) {
					$group_companions = self::linked_driver_companions( $row, $rows );
					$companion_names = array_map( static function ( $person ) { return trim( $person['first_name'] . ' ' . $person['last_name'] ); }, $group_companions );
					echo '<details class="travel-edit"><summary>Ritirare l’offerta e richiedere un passaggio per sé e per gli accompagnatori</summary><form method="post">'; wp_nonce_field( 'mi_travel_' . $id ); echo '<input type="hidden" name="driver_id" value="' . esc_attr( $row['driver_id'] ) . '"><input type="hidden" name="offer_revision" value="' . (int) ( $row['offer_revision'] ?? 0 ) . '"><input type="hidden" name="offer_expires_at" value="' . esc_attr( $row['offer_expires_at'] ) . '"><input type="hidden" name="expected_route" value="' . esc_attr( self::route_key( $row ) ) . '"><input type="hidden" name="expected_seats" value="' . $offered . '">';
					if ( $companion_names ) echo '<p>La richiesta sarà avviata per lei e per gli accompagnatori iscritti con lei: <strong>' . esc_html( implode( ', ', $companion_names ) ) . '</strong>. I posti potrebbero essere proposti anche in auto diverse.</p>';
					else echo '<p>La richiesta di passaggio sarà avviata per lei.</p>';
					if ( $has_external_passages ) echo '<p>I passeggeri che avevano accolto il suo passaggio perderanno il posto nella sua auto; il sistema cercherà un’altra soluzione anche per loro.</p>';
					echo '<label>Per lei e gli accompagnatori indicati sopra, il passaggio è:<select name="fallback"><option value="">Scelga una risposta</option><option value="REQUIRED">Necessario: chi non trova posto entro la scadenza non potrà partecipare</option><option value="ANYWAY">Facoltativo: le iscrizioni restano attive anche senza passaggio</option></select></label><button class="mi-travel-primary" name="travel_action" value="withdraw_request" formnovalidate>Ritirare l’offerta e avviare la ricerca</button></form></details>';
				}
			}
			if ( 'WAITING' !== $row['state'] || $decision_deadline <= time() ) echo '<hr><p>Se desidera annullare la sua partecipazione all’evento, usi il pulsante qui sotto. La segreteria sarà avvisata automaticamente.</p>';
			if ( $collects_payments ) echo '<p>Eventuali importi già versati richiedono una verifica separata.</p>';
			if ( $has_external_passages && ! self::departed( $row ) ) echo '<p>' . esc_html( $withdrawal_warning ) . '</p>';
			echo '<details class="travel-cancellation"><summary>Annullare la partecipazione all’evento</summary><form method="post">'; wp_nonce_field( 'mi_travel_' . $id ); echo '<label><input type="checkbox" name="confirm_cancel" value="1"> Confermare l’annullamento della partecipazione</label><button class="mi-travel-danger" id="travel-cancel_participation" name="travel_action" value="cancel_participation" formnovalidate>Confermare l’annullamento</button></form></details>';
		}
		if ( $started ) echo '<p>L’evento è iniziato. Può consultare il riepilogo del viaggio.</p>';
		elseif ( 'DRIVER' === $row['mode'] && self::departed( $row ) && ! $event_cancelled ) echo '<p>L’auto è già partita. In caso di annullamento della sua partecipazione, i passeggeri confermati e gli accompagnatori restano nello stesso equipaggio.</p>';
		elseif ( $closed && ! $event_cancelled ) echo '<p>Il termine per le nuove proposte è trascorso.</p>';
		if ( $collects_payments && in_array( $row['booking_status'], array( 'CONFIRMED', 'PENDING_PAYMENT', 'TRAVEL_PENDING' ), true ) ) echo '<p><a href="' . esc_url( MI_Portal::balance_url( $row['registration_id'], $row['order_code'], $row['buyer_email'] ) ) . '">Consulti le quote e il saldo della prenotazione</a></p>';
		echo '</main></body></html>'; exit;
	}
	public static function render_config( $event_id, $copy = false ) {
		$c = self::config( $event_id );
		if ( $copy ) $c['deadline'] = '';
		echo '<div class="mi-travel-settings"><label class="mi-check"><input type="checkbox" name="travel_enabled" value="1" ' . checked( $c['enabled'], true, false ) . '> Attiva i passaggi condivisi in auto</label><div data-mi-travel-settings-details><p>I partecipanti potranno offrire o chiedere passaggi.</p><details class="mi-travel-waitlist-rules"><summary>Come funziona l’attesa di un passaggio?</summary><p>Dopo l’ammissione all’evento, il sistema propone automaticamente i passaggi disponibili alle persone in attesa. Il passaggio viene assegnato quando la persona accetta la proposta. Se una persona può partecipare solo trovando un passaggio, il posto all’evento resta riservato. Se il passaggio non si trova entro il termine, la partecipazione della persona viene annullata.</p></details><label>Indicazioni di viaggio e ritrovo<textarea name="travel_instructions" maxlength="3000" placeholder="Ritrovo a Sant’Eugenio alle ore ...">' . esc_textarea( $c['instructions'] ) . '</textarea></label><label>Contributo per il passaggio<select name="travel_price_mode"><option value="FIXED" ' . selected( $c['price_mode'], 'FIXED', false ) . '>Importo fisso stabilito per tutti dall’organizzatore</option><option value="DRIVER" ' . selected( $c['price_mode'], 'DRIVER', false ) . '>Importo stabilito dal conducente</option></select></label><label>Contributo per persona (€), andata e ritorno<input name="travel_price" inputmode="decimal" value="' . esc_attr( number_format( $c['price_cents'] / 100, 2, ',', '' ) ) . '"></label><p>Se non si vuol chiedere nulla, lasciare a zero. Il contributo viene versato direttamente al conducente e non entra negli eventuali pagamenti previsti per l’evento.</p><label>Entro quando si può sperare in un passaggio?<input name="travel_deadline" placeholder="gg/mm/aaaa hh:mm" value="' . esc_attr( $c['deadline'] ? wp_date( 'd/m/Y H:i', self::local_timestamp( $c['deadline'] ), wp_timezone() ) : '' ) . '"></label><p>Ogni proposta riserva un posto auto per 24 ore, ridotte a 12 quando mancano al massimo 3 giorni all’inizio dell’evento. L’ultima proposta deve lasciare tutto il tempo per rispondere prima del termine dei passaggi. Le proposte già inviate mantengono la scadenza comunicata.</p></div></div>';
	}
	public static function render_management( $event_id ) {
		if ( ! MI_Access::can_access_event( $event_id ) || ! self::config( $event_id )['enabled'] || get_post_meta( $event_id, '_mi_event_cancelled_at', true ) ) return;
		echo '<details class="mi-travel-management"><summary>Spostamenti e passaggi in auto</summary><p>Contributi versati direttamente ai conducenti. Per modifiche operative apra il viaggio del partecipante.</p><div style="overflow-x:auto"><table><thead><tr><th>Partecipante</th><th>Viaggio</th><th>Località</th><th>Posti offerti</th><th>Stato</th><th>Contributo A/R</th><th>Gestione</th></tr></thead><tbody>';
		foreach ( array_filter( self::rows( $event_id ), array( self::class, 'admitted' ) ) as $row ) echo '<tr><td>' . esc_html( $row['first_name'] . ' ' . $row['last_name'] ) . '</td><td>' . esc_html( array( 'OWN' => 'Autonomo', 'DRIVER' => 'Conducente', 'NEED' => 'Cerca passaggio' )[$row['mode']] ?? '' ) . '</td><td>' . esc_html( $row['origin'] ) . '</td><td>' . esc_html( $row['seats'] ) . '</td><td>' . esc_html( self::state_label( $row['state'] ) . ( $row['required_ride'] ? ' · partecipa solo con passaggio' : '' ) ) . '</td><td>' . esc_html( number_format( $row['price_cents'] / 100, 2, ',', '.' ) . ' €' ) . '</td><td>Bacheca equipaggi</td></tr>';
		echo '</tbody></table></div></details>';
	}
}

<?php
defined( 'ABSPATH' ) || exit;
require_once __DIR__ . '/class-mi-payment-history.php';
require_once __DIR__ . '/class-mi-email-date.php';


/** Passaggi privati: inventario distinto dai servizi e dal registro degli incassi. */
require_once __DIR__ . '/trait-mi-travel-presentation.php';
require_once __DIR__ . '/trait-mi-travel-notices.php';

require_once __DIR__ . '/trait-mi-travel-decisions.php';

class MI_Travel {
	use MI_Travel_Decisions;
	use MI_Travel_Presentation;
	use MI_Travel_Notices;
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
	public static function projection_fields( $participant_id, $event_id, &$projection = null ) {
		global $wpdb;
		if ( ! self::config( $event_id )['enabled'] ) return array();
		if ( ! isset( $projection[$event_id] ) ) {
			$projection[$event_id] = array_column( self::rows( $event_id ), null, 'participant_id' );
		}
		$row = $projection[$event_id][$participant_id] ?? null;
		if ( ! $row || ! self::admitted( $row ) ) return array();
		$driver = $projection[$event_id][$row['driver_id'] ?: ( $row['companion_of'] ?? 0 )] ?? array();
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

	/** Prenotazioni con almeno un conducente attivo che offre posti. */
	public static function driver_registrations( $event_id ) {
		if ( empty( self::config( $event_id )['enabled'] ) ) return array();
		$registrations = array();
		foreach ( self::rows( $event_id ) as $person ) {
			if ( self::driver_active( $person ) ) $registrations[(int) $person['registration_id']][] = $person;
		}
		return $registrations;
	}

	public static function needs_ride_locked( $registration_id ) {
		global $wpdb;
		$value = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}mi_travel t JOIN {$wpdb->prefix}mi_participants p ON p.id=t.participant_id WHERE t.registration_id=%d AND p.status='ACTIVE' AND t.required_ride=1 AND t.state<>'ASSIGNED'", $registration_id ) ); self::check();
		return (int) $value > 0;
	}

	protected static function event_requires_payment( array $row ) {
		return in_array( $row['economic_mode'] ?? '', array( 'FULL_PAYMENT', 'DEPOSIT_BALANCE' ), true )
			&& ! in_array( get_post_meta( $row['event_id'], '_mi_pricing_mode', true ), array( 'ZERO', 'NONE' ), true );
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
			$payments = self::check( MI_Payment_History::for_registration( $id ) );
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
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 2)', $lock ) ) ) return new WP_Error( 'mi_travel_busy', 'Disponibilità momentaneamente occupata. Riprovi.', array( 'status' => 503 ) );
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


}

<?php
defined( 'ABSPATH' ) || exit;

/** Salvataggio esplicito dell'assetto finale: nessuna scrittura durante il trascinamento. */
final class MI_Travel_Crews extends MI_Travel {
	private static function crews_event_open( $event_id ) {
		return self::config( $event_id )['enabled'] && ! get_post_meta( $event_id, '_mi_event_archived_at', true ) && ! get_post_meta( $event_id, '_mi_event_cancelled_at', true ) && ! get_post_meta( $event_id, '_mi_event_cancellation_job', true );
	}
	private static function crews_departure_open( array $driver ) {
		return self::driver_active( $driver ) && ! empty( $driver['departure_at'] ) && strtotime( $driver['departure_at'] . ' UTC' ) > time();
	}
	private static function crews_version( $event_id, array $rows ) {
		$keys = array_flip( array( 'participant_id','registration_id','mode','state','driver_id','seats','price_cents','origin','departure_at','offer_expires_at','decision_deadline_at','required_ride','person_status','booking_status','booking_expires_at','capacity_released_at','buyer_email','companion_of','offer_revision','first_name','last_name','created_at' ) );
		$state = array();
		foreach ( $rows as $row ) { $data = array_intersect_key( $row, $keys ); ksort( $data ); $state[(int) $row['participant_id']] = $data; }
		ksort( $state );
		return hash( 'sha256', wp_json_encode( array( $state, self::config( $event_id ), self::crews_event_open( $event_id ), get_post_meta( $event_id, '_mi_event_starts_at', true ) ) ) );
	}
	public static function management_board( $event_id ) {
		if ( ! MI_Portal_Management::allowed() || ! MI_Access::can_access_event( $event_id ) ) return new WP_Error( 'mi_travel_access', 'Accesso non consentito.', array( 'status' => 403 ) );
		global $wpdb;
		try {
			self::check( $wpdb->query( 'SET TRANSACTION ISOLATION LEVEL REPEATABLE READ' ) );
			self::check( $wpdb->query( 'START TRANSACTION WITH CONSISTENT SNAPSHOT' ) );
			$raw = self::rows( $event_id );
			$version = self::crews_version( $event_id, $raw );
			$crews = self::management_crews( $event_id );
			$by_id = array_column( $raw, null, 'participant_id' );
			$occupied = self::seat_counts( $raw );
			foreach ( $crews as &$crew ) {
				if ( isset( $crew['needs_attention'] ) ) foreach ( $crew['needs_attention'] as &$person ) {
					$row = $by_id[$person['participant_id']] ?? null;
					$expired_offer = $row && 'OFFERED' === $row['state'] && ! empty( $row['driver_id'] ) && ! empty( $row['offer_expires_at'] ) && strtotime( $row['offer_expires_at'] . ' UTC' ) <= time();
					$reofferable = $row && ( ( in_array( $row['state'], array( 'DECLINED', 'EXPIRED' ), true ) && empty( $row['driver_id'] ) ) || $expired_offer );
					$person['movable'] = self::crews_event_open( $event_id ) && $row && 'NEED' === $row['mode'] && empty( $row['companion_of'] ) && ! self::booking_expired( $row ) && is_email( $row['buyer_email'] ) && $reofferable;
				}
				unset( $person );
				if ( empty( $crew['driver_id'] ) ) continue;
				$driver = $by_id[$crew['driver_id']];
				$crew['registration_id'] = (int) $driver['registration_id'];
				$crew['can_correct_origin'] = self::origin_edit_open( $event_id, $driver, $occupied[$crew['driver_id']] ?? 0 );
				$crew['editable'] = self::crews_event_open( $event_id ) && self::crews_departure_open( $driver );
				foreach ( $crew['members'] as &$member ) {
					$row = $by_id[$member['participant_id']];
					$member['movable'] = $crew['editable'] && 'NEED' === $row['mode'] && empty( $row['companion_of'] ) && ! self::booking_expired( $row ) && ( 'ASSIGNED' === $row['state'] || ( 'OFFERED' === $row['state'] && strtotime( $row['offer_expires_at'] . ' UTC' ) > time() ) );
				}
				unset( $member );
			}
			unset( $crew );
			self::check( $wpdb->query( 'COMMIT' ) );
			return array( 'crews' => $crews, 'version' => $version );
		} catch ( Throwable $e ) { $wpdb->query( 'ROLLBACK' ); return new WP_Error( 'mi_travel_board', 'Equipaggi non disponibili. Riprova.', array( 'status' => 503 ) ); }
	}
	private static function origin_edit_open( $event_id, $driver, $occupied ) {
		$start = self::local_timestamp( (string) get_post_meta( $event_id, '_mi_event_starts_at', true ) );
		$deadline = self::local_timestamp( self::config( $event_id )['deadline'] );
		$departure = strtotime( $driver['departure_at'] . ' UTC' );
		return ! $occupied && self::crews_event_open( $event_id ) && self::crews_departure_open( $driver ) && time() < $deadline && $departure > $deadline && $departure <= $start;
	}
	public static function correct_origin( $event_id, $id, $registration_id, $version, $origin, $email_choice ) {
		global $wpdb;
		if ( ! MI_Portal_Management::allowed() || ! MI_Access::can_access_event( $event_id ) ) return new WP_Error( 'mi_travel_access', 'Accesso non consentito.' );
		$origin = trim( sanitize_text_field( $origin ) );
		if ( '' === $origin || mb_strlen( $origin ) > 180 || ! in_array( $email_choice, array( 'yes', 'no' ), true ) ) return new WP_Error( 'mi_travel_input', 'Indica un luogo valido e scegli se inviare l’email.' );
		$lease = false;
		try {
			if ( class_exists( 'MI_Event_Deletion' ) ) {
				$entered = MI_Event_Deletion::enter( $event_id );
				if ( is_wp_error( $entered ) ) return $entered;
				$lease = true;
			}
			self::check( $wpdb->query( 'START TRANSACTION' ) );
			MI_Management_Service::lock_room_event( $event_id );
			$rows = self::rows( $event_id, true );
			$driver = array_column( $rows, null, 'participant_id' )[$id] ?? null;
			if ( ! $driver || (int) $driver['registration_id'] !== $registration_id || ! self::origin_edit_open( $event_id, $driver, self::seat_counts( $rows )[$id] ?? 0 ) ) throw new InvalidArgumentException( 'Partenza non modificabile. Aggiorna gli equipaggi per verificare posti e scadenza.' );
			if ( ! hash_equals( self::crews_version( $event_id, $rows ), $version ) ) throw new InvalidArgumentException( 'Gli equipaggi sono cambiati. Aggiorna e ricontrolla la partenza.' );
			if ( $origin === $driver['origin'] ) throw new InvalidArgumentException( 'Il luogo indicato è già registrato.' );
			$notify = 'yes' === $email_choice;
			if ( $notify && ! is_email( $driver['buyer_email'] ) ) throw new InvalidArgumentException( 'Il recapito email del conducente non è disponibile.' );
			$previous = $driver['origin'];
			self::write( $id, array( 'origin' => $origin ) );
			$driver['origin'] = $origin;
			self::audit_locked( $driver, 'TRAVEL_ORIGIN_CORRECTED', array( 'previous_origin' => $previous, 'notify_driver' => $notify ), 'WP#' . get_current_user_id() );
			if ( $notify ) {
				$name = trim( $driver['first_name'] . ' ' . $driver['last_name'] );
				self::notify_locked( $driver, 'Luogo di partenza aggiornato', 'Su richiesta di ' . $name . ', la segreteria ha corretto il luogo di partenza della sua auto.' . "\n\nNuovo luogo di partenza: " . $origin . '.' );
			}
			self::check( $wpdb->query( 'COMMIT' ) );
		} catch ( Throwable $e ) {
			$wpdb->query( 'ROLLBACK' );
			return new WP_Error( 'mi_travel_origin', $e instanceof InvalidArgumentException ? $e->getMessage() : 'Correzione non completata. Aggiorna e riprova.' );
		} finally { if ( $lease ) MI_Event_Deletion::release( $event_id ); }
		if ( $notify ) {
			try { MI_Spedizione_Email::pianifica_spedizione(); } catch ( Throwable $ignored ) { /* Recupero dalla coda persistente. */ }
		}
		return array( 'message' => $notify ? 'Partenza corretta. Email registrata per il conducente.' : 'Partenza corretta senza inviare email.' );
	}
	/** Tutti i movimenti vengono validati prima di aggiornare una sola riga. */
	public static function save_crews( $event_id, $moves, $version, $request_id, $seat_increases = array() ) {
		if ( ! MI_Portal_Management::allowed() || ! MI_Access::can_access_event( $event_id ) ) return new WP_Error( 'mi_travel_access', 'Accesso non consentito.', array( 'status' => 403 ) );
		if ( ! MI_Travel::config( $event_id )['enabled'] ) return new WP_Error( 'mi_travel_disabled', 'I passaggi auto non sono attivi per questo evento.', array( 'status' => 409 ) );
		if ( ! is_array( $moves ) || count( $moves ) > 500 || ! is_array( $seat_increases ) || count( $seat_increases ) > 100 || ( ! $moves && ! $seat_increases ) || ! is_string( $version ) || ! preg_match( '/^[a-f0-9]{64}$/D', $version ) || ! is_string( $request_id ) || ! preg_match( '/^[a-zA-Z0-9_-]{8,60}$/D', $request_id ) ) return new WP_Error( 'mi_travel_input', 'Richiesta di spostamento non valida.', array( 'status' => 400 ) );
		$normalized = array();
		foreach ( $moves as $move ) {
			if ( ! is_array( $move ) || count( $move ) !== 3 ) return new WP_Error( 'mi_travel_input', 'Spostamento non valido.', array( 'status' => 400 ) );
			foreach ( array( 'participant_id','from_driver','to_driver' ) as $key ) if ( ! isset( $move[$key] ) || ! is_int( $move[$key] ) || $move[$key] < ( 'from_driver' === $key ? 0 : 1 ) ) return new WP_Error( 'mi_travel_input', 'Identificativo non valido.', array( 'status' => 400 ) );
			if ( isset( $normalized[$move['participant_id']] ) ) return new WP_Error( 'mi_travel_input', 'Partecipante ripetuto.', array( 'status' => 400 ) );
			$normalized[$move['participant_id']] = array( 'participant_id' => $move['participant_id'], 'from_driver' => $move['from_driver'], 'to_driver' => $move['to_driver'] );
		}
		ksort( $normalized );
		$increases = array();
		foreach ( $seat_increases as $increase ) {
			if ( ! is_array( $increase ) || count( $increase ) !== 2 || ! isset( $increase['driver_id'], $increase['seats'] ) || ! is_int( $increase['driver_id'] ) || ! is_int( $increase['seats'] ) || $increase['driver_id'] < 1 || $increase['seats'] < 1 || $increase['seats'] > 8 || isset( $increases[$increase['driver_id']] ) ) return new WP_Error( 'mi_travel_input', 'Aumento posti non valido.', array( 'status' => 400 ) );
			$increases[$increase['driver_id']] = $increase['seats'];
		}
		ksort( $increases );
		$request_id = 'travel_' . get_current_user_id() . '_' . $request_id;
		$hash = hash( 'sha256', wp_json_encode( array( $event_id, $version, $normalized, $increases ) ) );
		global $wpdb;
		$lease = false;
		try {
			if ( class_exists( 'MI_Event_Deletion' ) ) { $entered = MI_Event_Deletion::enter( $event_id ); if ( is_wp_error( $entered ) ) return $entered; $lease = true; }
			self::check( $wpdb->query( 'START TRANSACTION' ) );
			MI_Management_Service::lock_room_event( $event_id );
			$previous = $wpdb->get_row( $wpdb->prepare( "SELECT request_hash FROM {$wpdb->prefix}mi_management_requests WHERE request_id=%s", $request_id ), ARRAY_A ); self::check();
			if ( $previous ) {
				if ( ! hash_equals( $previous['request_hash'], $hash ) ) throw new InvalidArgumentException( 'Identificativo già usato con dati diversi.' );
				self::check( $wpdb->query( 'COMMIT' ) );
				return array( 'saved' => true, 'replayed' => true, 'message' => 'Questo salvataggio era già stato registrato. Nessuna email duplicata.' );
			}
			$rows = self::rows( $event_id, true );
			if ( ! hash_equals( self::crews_version( $event_id, $rows ), $version ) ) throw new InvalidArgumentException( 'Gli equipaggi sono cambiati. Aggiorni i dati e ricontrolli la bozza prima di salvare.' );
			if ( ! self::crews_event_open( $event_id ) ) throw new InvalidArgumentException( 'Le modifiche agli equipaggi non sono disponibili per questo evento.' );
			$by_id = array_column( $rows, null, 'participant_id' ); $occupied = self::seat_counts( $rows ); $plan = array();
			$automatic_matching_open = self::accepting_requests( $event_id );
			$event_start = self::local_timestamp( (string) get_post_meta( $event_id, '_mi_event_starts_at', true ) );
			if ( $event_start && $event_start <= time() ) $automatic_matching_open = false;
			$previous_seats = array();
			foreach ( $increases as $driver_id => $new_seats ) {
				$driver = $by_id[$driver_id] ?? null;
				if ( ! $driver || ! self::crews_departure_open( $driver ) || self::booking_expired( $driver ) || $new_seats <= (int) $driver['seats'] || $new_seats > 8 || $new_seats < (int) ( $occupied[$driver_id] ?? 0 ) ) throw new InvalidArgumentException( 'L’aumento dei posti non è più disponibile. Aggiorni gli equipaggi.' );
				$previous_seats[$driver_id] = (int) $driver['seats'];
			}
			foreach ( $normalized as $id => $move ) {
				$row = $by_id[$id] ?? null; $from = $by_id[$move['from_driver']] ?? null; $to = $by_id[$move['to_driver']] ?? null;
				$independent = 0 === $move['from_driver'] && $row && 'OWN' === $row['mode'] && 'NONE' === $row['state'] && empty( $row['driver_id'] ) && is_email( $row['buyer_email'] );
				$expired_offer = $row && 'NEED' === $row['mode'] && 'OFFERED' === $row['state'] && ! empty( $row['driver_id'] ) && ! empty( $row['offer_expires_at'] ) && strtotime( $row['offer_expires_at'] . ' UTC' ) <= time();
				$needs_reoffer = 0 === $move['from_driver'] && $row && 'NEED' === $row['mode'] && ( ( in_array( $row['state'], array( 'DECLINED', 'EXPIRED' ), true ) && empty( $row['driver_id'] ) ) || $expired_offer ) && is_email( $row['buyer_email'] );
				$driver_matches = $row && ( (int) $row['driver_id'] === $move['from_driver'] || ( $expired_offer && 0 === $move['from_driver'] ) );
				if ( ! $row || ( ! $from && ! $independent && ! $needs_reoffer ) || ! $to || ! self::admitted( $row ) || self::booking_expired( $row ) || ( ! $independent && 'NEED' !== $row['mode'] ) || ! empty( $row['companion_of'] ) || ! $driver_matches || ( ! $independent && ! $needs_reoffer && ! in_array( $row['state'], array( 'ASSIGNED','OFFERED' ), true ) ) ) throw new InvalidArgumentException( 'Un partecipante non può essere spostato dalla posizione indicata.' );
				if ( ( $from && ! self::crews_departure_open( $from ) ) || ! self::crews_departure_open( $to ) || self::booking_expired( $to ) ) throw new InvalidArgumentException( 'Una delle auto non è disponibile o è già partita.' );
				if ( 'OFFERED' === $row['state'] && strtotime( $row['offer_expires_at'] . ' UTC' ) <= time() && ! $needs_reoffer ) throw new InvalidArgumentException( 'Una proposta è scaduta. Aggiorni gli equipaggi.' );
				if ( $move['from_driver'] === $move['to_driver'] ) continue;
				if ( $from ) --$occupied[$move['from_driver']]; $occupied[$move['to_driver']] = ( $occupied[$move['to_driver']] ?? 0 ) + 1;
				$previous_driver = $expired_offer && ! $from ? ( $by_id[(int) $row['driver_id']] ?? null ) : null;
				$plan[] = array( $row, $from, $to, $previous_driver, $expired_offer && ! $from );
			}
			foreach ( $increases as $id => $new_seats ) $by_id[$id]['seats'] = $new_seats;
			foreach ( $occupied as $id => $count ) if ( $count > (int) $by_id[$id]['seats'] ) throw new InvalidArgumentException( 'L’assetto finale supera i posti offerti da un’auto. Completi lo scambio o scelga un’altra auto.' );
			$notices = array(); $affected = array(); $proposals = array();
			foreach ( $increases as $id => $new_seats ) {
				$driver = $by_id[$id];
				$old_seats = $previous_seats[$id];
				self::write( $id, array( 'seats' => $new_seats ) );
				$driver['seats'] = $new_seats;
				$added_count = $new_seats - $old_seats;
				$added_label = 1 === $added_count ? '1 posto' : $added_count . ' posti';
				$added_places = 1 === $added_count ? 'il nuovo posto' : 'i nuovi posti';
				$assignment_message = $automatic_matching_open
					? 'Se ci sono richieste in lista d’attesa, il sistema propone ' . $added_places . ' seguendo l’ordine delle richieste compatibili.'
					: 'Le assegnazioni automatiche sono chiuse: il sistema non proporrà ' . $added_places . ' alle persone in attesa.';
				$message = 'La segreteria ha aggiunto ' . $added_label . ' in auto. I posti offerti sono passati da ' . $old_seats . ' a ' . $new_seats . '. ' . $assignment_message;
				self::crew_notice( $notices, $driver, $message );
				$affected[(int) $driver['registration_id']] = true;
				self::audit_locked( $driver, 'TRAVEL_SEATS_INCREASED', array( 'previous_seats' => $old_seats, 'seats' => $new_seats, 'request_id' => $request_id ), 'WP#' . get_current_user_id() );
			}
			foreach ( $plan as $entry ) {
				list( $row, $from, $to, $previous_driver, $reissued_expired_offer ) = $entry;
				$before = $row; $offered = 'OFFERED' === $row['state'];
				$data = array( 'driver_id' => (int) $to['participant_id'], 'origin' => $to['origin'], 'departure_at' => $to['departure_at'], 'price_cents' => (int) $to['price_cents'] );
				$data['state'] = 'OFFERED';
				if ( ! $from ) { $data['mode'] = 'NEED'; if ( 'OWN' === $row['mode'] ) $data['required_ride'] = 0; }
				{
					$data['offer_expires_at'] = gmdate( 'Y-m-d H:i:s', min( time() + self::event_offer_seconds( $event_id ), strtotime( $to['departure_at'] . ' UTC' ) ) );
					$data['offer_revision'] = (int) $row['offer_revision'] + 1;
					$data['decision_deadline_at'] = 'TRAVEL_PENDING' === $row['booking_status'] && ! empty( $row['required_ride'] ) ? $data['offer_expires_at'] : null;
				}
				self::write( $row['participant_id'], $data ); $row = array_merge( $row, $data );
				$name = trim( $row['first_name'] . ' ' . $row['last_name'] );
				$old_name = $from ? trim( $from['first_name'] . ' ' . $from['last_name'] ) : ( $previous_driver ? trim( $previous_driver['first_name'] . ' ' . $previous_driver['last_name'] ) : '' ); $new_name = trim( $to['first_name'] . ' ' . $to['last_name'] );
				$message = $offered ? 'La precedente proposta di passaggio con ' . $old_name . ' è stata annullata. È stata riemessa la seguente proposta con ' . $new_name . ': ' : 'Il precedente passaggio confermato è stato annullato. La segreteria propone di cambiare dall’auto di ' . $old_name . ' all’auto di ' . $new_name . ': ';
				if ( ! $from ) $message = 'La segreteria le propone un passaggio con ' . $new_name . ': ';
				if ( $reissued_expired_offer ) $message = 'La proposta precedente è scaduta. La segreteria rinnova la proposta di passaggio con ' . $new_name . ': ';
				$message .= "\n\nConducente: " . $new_name . "\nRitrovo: " . $row['origin'] . "\nPartenza: " . self::travel_date( strtotime( $row['departure_at'] . ' UTC' ) ) . "\nRimborso spese: " . ( $row['price_cents'] ? number_format( $row['price_cents'] / 100, 2, ',', '.' ) . ' € a persona per andata e ritorno.' : 'non previsto.' );
				$old_price = (int) $before['price_cents'];
				$new_price = (int) $row['price_cents'];
				if ( $from && $old_price !== $new_price ) {
					$message .= "\n\n" . ( $new_price > $old_price ? 'Il contributo aumenta' : 'Il contributo diminuisce' ) . ' da ' . number_format( $old_price / 100, 2, ',', '.' ) . ' € a ' . number_format( $new_price / 100, 2, ',', '.' ) . ' € a persona, andata e ritorno.';
				} elseif ( $from ) $message .= ' Il contributo resta invariato.';
				$contact = trim( self::driver_contact_text( $to ) );
				if ( $contact ) $message .= "\n\n" . $contact;


				$proposals[] = array( $row, $name, $message );

				if ( $reissued_expired_offer && $previous_driver && (int) $previous_driver['participant_id'] !== (int) $to['participant_id'] ) self::crew_notice( $notices, $previous_driver, $name . ': la proposta precedente è scaduta e la segreteria ne ha emessa una nuova con ' . $new_name . '. Il posto non è più riservato sulla sua auto.' );
				if ( $from ) self::crew_notice( $notices, $from, $name . ( $offered ? ': la precedente proposta è stata annullata' : ' non viaggerà più nella sua auto' ) . '. Il posto è stato liberato.' );
				self::crew_notice( $notices, $to, $name . ': è stata emessa una nuova proposta sulla sua auto, in attesa di accettazione. ' . self::describe( $row ) . '. Può consultare l’equipaggio aggiornato.' );
				self::audit_locked( $row, 'TRAVEL_CREW_MOVE', array( 'request_id' => $request_id, 'previous_driver_id' => (int) ( $from['participant_id'] ?? $previous_driver['participant_id'] ?? 0 ), 'previous_state' => $before['state'], 'previous_origin' => $before['origin'], 'previous_departure_at' => $before['departure_at'], 'previous_price_cents' => (int) $before['price_cents'], 'previous_offer_expires_at' => $before['offer_expires_at'] ), 'WP#' . get_current_user_id() );
				foreach ( array_filter( array( $row, $from, $previous_driver, $to ) ) as $person ) $affected[(int) $person['registration_id']] = true;
			}
			foreach ( $plan as $entry ) self::refresh_booking_locked( $entry[0]['registration_id'] );
			foreach ( $proposals as $proposal ) {
				list( $row, $name, $message ) = $proposal;
				$warning = '';
				if ( ! empty( $row['required_ride'] ) ) {
					$row['booking_status'] = $wpdb->get_var( $wpdb->prepare( "SELECT status FROM {$wpdb->prefix}mi_registrations WHERE id=%d", $row['registration_id'] ) );
					self::check();
					$warning = self::late_offer_warning( $row, self::local_timestamp( self::config( $event_id )['deadline'] ) );
				}
				if ( $warning ) $message .= "\n\n" . $warning;
				else {
					$message .= "\n\nRisposta entro il " . self::travel_date( strtotime( $row['offer_expires_at'] . ' UTC' ) ) . '. Può accettare o rifiutare nella pagina Gestione degli spostamenti.';
					if ( ! empty( $row['required_ride'] ) ) $message .= "\n\nLa partecipazione resta riservata in attesa di un passaggio confermato.";
				}
				if ( ! empty( $row['required_ride'] ) && self::event_requires_payment( $row ) ) {
					$registration = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}mi_registrations WHERE id=%d FOR UPDATE", $row['registration_id'] ), ARRAY_A );
					self::check();
					if ( $registration && 'TRAVEL_PENDING' === $registration['status'] && (int) $registration['total_cents'] > 0 ) {
						$payments = self::check( $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}mi_payments WHERE registration_id=%d ORDER BY id", $row['registration_id'] ), ARRAY_A ) );
						$position = MI_Payment_People::read( $registration, $payments );
						$active = array_filter( $position['people'], static function ( $person ) { return $person['active']; } );
						if ( $position['payments_known'] && $position['quotes_known'] && array_sum( array_column( $active, 'balance' ) ) > 0 ) $message .= ' Il pagamento della prenotazione è sospeso.';
					}
				}
				$message = $name . ': ' . $message;
				$html = self::notice_paragraphs( $message );
				$action = array( 'participant_id' => $row['participant_id'], 'label' => 'Risponda alla proposta per ' . $name, 'offer' => self::offer_block( $row, $message, $html ) );
				self::notify_locked( $row, 'Equipaggi aggiornati', $message, array( $action ), false, $html );
			}
			if ( $increases || $plan ) self::maintain_locked( $event_id );
			foreach ( $notices as $notice ) self::notify_locked( $notice['row'], 'Equipaggi aggiornati', implode( "\n\n", $notice['messages'] ), array_values( $notice['management'] ) );
			foreach ( array_keys( $affected ) as $id ) MI_Registration_Service::mark_workspace_changed_locked( $id );
			self::check( $wpdb->insert( $wpdb->prefix . 'mi_management_requests', array( 'request_id' => $request_id, 'event_id' => $event_id, 'registration_id' => 0, 'request_hash' => $hash, 'actor_id' => get_current_user_id(), 'created_at' => current_time( 'mysql', true ) ) ) );
			self::check( $wpdb->query( 'COMMIT' ) );
		} catch ( Throwable $e ) {
			$wpdb->query( 'ROLLBACK' );
			return new WP_Error( 'mi_travel_move', $e instanceof InvalidArgumentException ? $e->getMessage() : 'Salvataggio non completato. Riprova la stessa richiesta.', array( 'status' => $e instanceof InvalidArgumentException ? 409 : 503 ) );
		} finally { if ( $lease ) MI_Event_Deletion::release( $event_id ); }
		try { MI_Spedizione_Email::pianifica_spedizione(); } catch ( Throwable $ignored ) { /* Recupero dalla coda persistente. */ }
		return array( 'saved' => true, 'message' => 'Spostamenti salvati. Notifiche registrate secondo la modalità email attiva.' );
	}
	private static function crew_notice( array &$notices, array $row, $message ) {
		$key = (int) $row['registration_id'] . ':' . strtolower( trim( (string) $row['buyer_email'] ) );
		if ( ! $key ) return;
		if ( ! isset( $notices[$key] ) ) $notices[$key] = array( 'row' => $row, 'messages' => array(), 'management' => array() );
		$notices[$key]['messages'][] = $message;
		$notices[$key]['management'][(int) $row['participant_id']] = array( 'participant_id' => (int) $row['participant_id'], 'name' => trim( $row['first_name'] . ' ' . $row['last_name'] ) );
	}
}

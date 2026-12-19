<?php

defined( 'ABSPATH' ) || exit;

/** Methods retain the scope of the hosting class. */
trait MI_Travel_Decisions {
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
}

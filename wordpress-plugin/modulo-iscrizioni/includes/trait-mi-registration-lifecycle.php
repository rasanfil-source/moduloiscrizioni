<?php

defined( 'ABSPATH' ) || exit;

/** Methods retain the scope of the hosting class. */
trait MI_Registration_Lifecycle {
	public static function expire_due_registrations() {
		global $wpdb;
		$registrations = $wpdb->prefix . 'mi_registrations';
		$now = current_time( 'mysql', true );
		// La riconciliazione migliora la coerenza con Workspace, ma un endpoint GAS
		// temporaneamente non aggiornato non deve sospendere le scadenze WordPress.
		// I pagamenti autorevoli sono locali: Google non interviene nelle scadenze.
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT id FROM {$registrations}
				 WHERE status = 'PENDING_PAYMENT' AND capacity_released_at IS NULL AND expires_at IS NOT NULL AND expires_at <= %s
				 ORDER BY id LIMIT 50",
				$now
			)
		);
		foreach ( $ids as $registration_id ) {
			try { self::transition_registration_status( (int) $registration_id, 'EXPIRED', 'SYSTEM_CRON' ); }
			finally { if ( class_exists( 'MI_Event_Deletion' ) ) MI_Event_Deletion::release( MI_Event_Deletion::registration_event( $registration_id ) ); }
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
		$status = MI_Spedizione_Email::stato_nuova_email( $snapshot );
		$payload = wp_json_encode( array( 'event_title' => get_the_title( (int) $row['event_id'] ), 'order_code' => $row['order_code'], 'status' => 'CANCELLED', 'email_preview' => $snapshot ) );
		if ( is_email( $row['buyer_email'] ) ) {
			if ( false === $payload || false === $wpdb->insert( $wpdb->prefix . 'mi_email_outbox', array( 'registration_id' => $registration_id, 'recipient' => $row['buyer_email'], 'template_type' => 'REGISTRATION_CANCELLATION', 'payload_json' => $payload, 'status' => $status, 'created_at' => current_time( 'mysql', true ) ), array( '%d', '%s', '%s', '%s', '%s', '%s' ) ) ) throw new RuntimeException( 'Notifica di annullamento non salvata.' );
		}
		$recipient = MI_Spedizione_Email::destinatario_evento( (int) $row['event_id'] );
		$internal = MI_Modello_Email::crea_istantanea_istituzionale( (int) $row['event_id'], 'Iscrizione annullata — ' . get_the_title( (int) $row['event_id'] ), 'Una prenotazione è stata annullata.', '<p>È stata annullata la prenotazione a nome di <strong>' . esc_html( trim( $row['buyer_first_name'] . ' ' . $row['buyer_last_name'] ) ) . '</strong>.</p>', 'È stata annullata la prenotazione a nome di ' . trim( $row['buyer_first_name'] . ' ' . $row['buyer_last_name'] ) . '.' );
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
		if ( class_exists( 'MI_Event_Deletion' ) ) { $lease = MI_Event_Deletion::enter( MI_Event_Deletion::participant_event( $participant_id ) ); if ( is_wp_error( $lease ) ) return $lease; }
		global $wpdb;
		$participants = $wpdb->prefix . 'mi_participants';
		$registrations = $wpdb->prefix . 'mi_registrations';
		$counters = $wpdb->prefix . 'mi_event_counters';
		$ticket_counters = $wpdb->prefix . 'mi_ticket_counters';
		$outbox = $wpdb->prefix . 'mi_email_outbox';
		$participant_id = absint( $participant_id );
		$secretariat_email_status = '';
		$participant_email_status = '';
		try {
			if ( false === $wpdb->query( 'START TRANSACTION' ) ) throw new RuntimeException( 'Transazione non disponibile.' );
			$participant = $wpdb->get_row( $wpdb->prepare( "SELECT id,registration_id,ticket_type_code,first_name,last_name,status,extra_json FROM {$participants} WHERE id=%d FOR UPDATE", $participant_id ), ARRAY_A );
			if ( ! $participant ) throw new RuntimeException( 'Partecipante non trovato.' );
			if ( 'CANCELLED' === $participant['status'] ) { if ( false === $wpdb->query( 'COMMIT' ) ) throw new RuntimeException( 'Conferma non ricevuta.' ); return 'CANCELLED'; }
			$registration = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$registrations} WHERE id=%d FOR UPDATE", $participant['registration_id'] ), ARRAY_A );
			if ( ! $registration || ! in_array( $registration['status'], array( 'CONFIRMED', 'PENDING_PAYMENT', 'TRAVEL_PENDING', 'WAITLISTED', 'WAITLIST_OFFERED' ), true ) || $registration['capacity_released_at'] ) throw new RuntimeException( 'Partecipazione non annullabile.' );
			$event_id = (int) $registration['event_id'];
			$expired_after_start = false;
			if ( in_array( $actor_label, array( 'TRAVEL_DEADLINE', 'TRAVEL_LINK' ), true ) ) {
				$start = MI_Travel::local_timestamp( (string) get_post_meta( $event_id, '_mi_event_starts_at', true ) );
				if ( $start && $start <= time() ) {
					if ( 'TRAVEL_LINK' === $actor_label ) throw new RuntimeException( 'L’evento è iniziato: la partecipazione non è più annullabile da questo collegamento.' );
					$expired_after_start = true;
				}
			}
			if ( 'TRAVEL_DEADLINE' === $actor_label ) {
				$travel = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}mi_travel WHERE participant_id=%d FOR UPDATE", $participant_id ), ARRAY_A );
				if ( $wpdb->last_error ) throw new RuntimeException( 'Verifica passaggio non disponibile.' );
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
			if ( false === $wpdb->query( $wpdb->prepare( "UPDATE {$counters} SET {$counter_field}=GREATEST(0,{$counter_field}-1),updated_at=%s WHERE event_id=%d", $now, $event_id ) ) ) throw new RuntimeException( 'Contatore evento non aggiornato.' );
			if ( false === $wpdb->query( $wpdb->prepare( "UPDATE {$ticket_counters} SET {$counter_field}=GREATEST(0,{$counter_field}-1),updated_at=%s WHERE event_id=%d AND ticket_type_code=%s", $now, $event_id, $participant['ticket_type_code'] ) ) ) throw new RuntimeException( 'Contatore quota non aggiornato.' );
			$actor_label = substr( sanitize_text_field( $actor_label ), 0, 120 );
			$participant_updated = $wpdb->query( $wpdb->prepare( "UPDATE {$participants} SET status='CANCELLED',cancelled_at=%s,cancellation_actor=%s,cancellation_token_hash=NULL WHERE id=%d AND status='ACTIVE'", $now, $actor_label, $participant_id ) );
			if ( 1 !== $participant_updated ) throw new RuntimeException( 'Partecipante non aggiornato.' );
			$token_table = $wpdb->prefix . 'mi_cancellation_tokens';
			if ( false === $wpdb->delete( $token_table, array( 'participant_id' => $participant_id ), array( '%d' ) ) ) throw new RuntimeException( 'Collegamenti di annullamento non aggiornati.' );
			$remaining = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$participants} WHERE registration_id=%d AND status='ACTIVE'", $registration['id'] ) );
			if ( $wpdb->last_error ) throw new RuntimeException( 'Conteggio partecipanti non disponibile.' );
			// total_qty rappresenta le persone ancora attive; le righe annullate restano
			// nello storico dei partecipanti e nella replica Workspace.
			$registration_update = array( 'total_qty' => $remaining, 'workspace_status' => 'PENDING', 'workspace_last_error' => 'participant_cancelled' );
			$formats = array( '%d', '%s', '%s' );
			if ( 0 === $remaining ) {
				$registration_update['status'] = 'CANCELLED';
				$registration_update['capacity_released_at'] = $now;
				$registration_update['waitlist_offer_token_hash'] = null;
				$registration_update['waitlist_offer_expires_at'] = null;
				$registration_update['expires_at'] = null;
				$formats = array_merge( $formats, array( '%s', '%s', '%s', '%s', '%s' ) );
			} elseif ( in_array( $registration['status'], array( 'CONFIRMED', 'PENDING_PAYMENT' ), true ) && in_array( $registration['economic_mode'] ?? '', array( 'FULL_PAYMENT', 'DEPOSIT_BALANCE' ), true ) ) {
				$coverage = self::payment_coverage( $registration );
				$position = $coverage['position'] ?? array();
				$known = ! empty( $position['quotes_known'] ) && ! empty( $position['payments_known'] );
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
			if ( ! self::append_registration_event( (int) $registration['id'], 'PARTICIPANT_CANCELLED', $status_before_cancellation, $new_registration_status, $actor_label, array( 'participant_id' => $participant_id, 'remaining_participants' => $remaining, 'seat_driver' => $seat_driver ), $cancellation_id ) ) throw new RuntimeException( 'Audit non aggiornato.' );
			{
				$secretariat_recipient = MI_Spedizione_Email::destinatario_evento( $event_id );
				$assigned_ride = false;
				$driver_name = '';
				$lost_passengers = array();
				if ( class_exists( 'MI_Travel' ) ) {
					$ride = $wpdb->get_row( $wpdb->prepare( "SELECT d.first_name,d.last_name FROM {$wpdb->prefix}mi_travel t LEFT JOIN {$participants} d ON d.id=t.driver_id WHERE t.participant_id=%d AND t.mode='NEED' AND t.state='ASSIGNED' FOR UPDATE", $participant_id ), ARRAY_A );
					if ( $wpdb->last_error ) throw new RuntimeException( 'Verifica passaggio non disponibile.' );
					$assigned_ride = (bool) $ride;
					$driver_name = trim( ( $ride['first_name'] ?? '' ) . ' ' . ( $ride['last_name'] ?? '' ) );
					$previous_travel = $wpdb->get_results( $wpdb->prepare( "SELECT participant_id,state,companion_of FROM {$wpdb->prefix}mi_travel WHERE event_id=%d AND ((driver_id=%d AND state IN ('ASSIGNED','OFFERED')) OR companion_of=%d) FOR UPDATE", $event_id, $participant_id, $participant_id ), ARRAY_A );
					$previous_travel = array_column( (array) $previous_travel, null, 'participant_id' );
					$passenger_ids = array_keys( $previous_travel );
					if ( $wpdb->last_error ) throw new RuntimeException( 'Verifica passeggeri non disponibile.' );
					if ( $expired_after_start ) MI_Travel::close_elapsed_decision_locked( $travel );
					else MI_Travel::maintain_locked( $event_id, 0, 0, false, 0, $participant_id );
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
				$secretariat_snapshot = MI_Modello_Email::crea_istantanea_annullamento_partecipazione_segreteria( $event_id, trim( $participant['first_name'] . ' ' . $participant['last_name'] ), $registration['order_code'], $actor_label, $driver_name, $lost_passengers, $travel ?? array() );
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
				$participant_snapshot = MI_Modello_Email::crea_istantanea_annullamento_partecipazione_iscritto( $event_id, $name, $actor_label, $other_participants, $addressee, in_array( $registration['economic_mode'] ?? '', array( 'FULL_PAYMENT', 'DEPOSIT_BALANCE' ), true ), $assigned_ride, $seat_url, $participant['first_name'], $travel ?? array() );
				if ( $lost_passengers ) {
					$effects = array();
					foreach ( $lost_passengers as $person ) {
						$name = trim( $person['first_name'] . ' ' . $person['last_name'] );
						if ( 'COMPANION' === $person['previous'] ) $effects[] = $name . ' risulta ora in viaggio autonomo.';
						elseif ( 'OFFERED' === $person['state'] ) $effects[] = 'Per ' . $name . ' è disponibile una nuova proposta.';
						elseif ( 'WAITING' === $person['state'] && empty( $person['decision_deadline_at'] ) ) $effects[] = $name . ' attende un altro passaggio.';
						else $effects[] = 'Il precedente passaggio di ' . $name . ' non è più disponibile.';
					}
					$note = implode( ' ', $effects );
					$participant_snapshot['html'] = ( $participant_snapshot['html'] ?? '' ) . '<p>' . esc_html( $note ) . '</p>';
					$participant_snapshot['testo'] = ( $participant_snapshot['testo'] ?? '' ) . "\n\n" . $note;
				}
				$participant_email_status = MI_Spedizione_Email::stato_nuova_email( $participant_snapshot );
				$participant_payload = wp_json_encode( array( 'event_title' => get_the_title( $event_id ), 'order_code' => $registration['order_code'], 'status' => 'CANCELLED', 'participant_id' => $participant_id, 'cancellation_actor' => $actor_label, 'email_preview' => $participant_snapshot ) );
				if ( false === $participant_payload || false === $wpdb->insert( $outbox, array( 'registration_id' => $registration['id'], 'recipient' => $recipient, 'template_type' => 'PARTICIPANT_CANCEL_CONFIRMATION', 'payload_json' => $participant_payload, 'status' => $participant_email_status, 'created_at' => $now ), array( '%d', '%s', '%s', '%s', '%s', '%s' ) ) ) throw new RuntimeException( 'Conferma di annullamento all’iscritto non salvata.' );
			}
			$promoted = ! $expired_after_start && in_array( $status_before_cancellation, array( 'CONFIRMED', 'PENDING_PAYMENT', 'TRAVEL_PENDING', 'WAITLIST_OFFERED' ), true ) ? self::promote_waitlisted_locked( $event_id, $now ) : array();
			if ( false === $wpdb->query( 'COMMIT' ) ) throw new RuntimeException( 'Conferma non ricevuta.' );
			self::accoda_sincronizzazione_workspace( (int) $registration['id'], 'PENDING' );
			foreach ( $promoted as $promoted_id ) self::accoda_sincronizzazione_workspace( $promoted_id, 'PENDING' );
			if ( $promoted || MI_Spedizione_Email::email_da_spedire( $secretariat_email_status ) || MI_Spedizione_Email::email_da_spedire( $participant_email_status ) ) self::schedule_email_safely();
			return 'CANCELLED';
		} catch ( Throwable $error ) {
			$wpdb->query( 'ROLLBACK' );
			return new WP_Error( 'mi_participant_cancel_failed', 'Non è stato possibile annullare la partecipazione.' );
		}
	}

	private static function transition_registration_status( $registration_id, $target_status, $actor_label, $promote_waitlist = true, $notify = false ) {
		if ( class_exists( 'MI_Event_Deletion' ) ) { $lease = MI_Event_Deletion::enter( MI_Event_Deletion::registration_event( $registration_id ) ); if ( is_wp_error( $lease ) ) return $lease; }
		global $wpdb;
		$registrations = $wpdb->prefix . 'mi_registrations';
		$items_table = $wpdb->prefix . 'mi_registration_items';
		$participants = $wpdb->prefix . 'mi_participants';
		$counters = $wpdb->prefix . 'mi_event_counters';
		$ticket_counters = $wpdb->prefix . 'mi_ticket_counters';
		$target_status = strtoupper( sanitize_key( $target_status ) );
		if ( ! in_array( $target_status, array( 'CANCELLED', 'EXPIRED' ), true ) ) {
			return new WP_Error( 'mi_status_invalid', 'Stato non valido.' );
		}
		try {
			if ( false === $wpdb->query( 'START TRANSACTION' ) ) throw new RuntimeException( 'Transazione non disponibile.' );
			$registration = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$registrations} WHERE id = %d FOR UPDATE", $registration_id ), ARRAY_A );
			if ( ! $registration ) {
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
			if ( false === $wpdb->query( $wpdb->prepare( "UPDATE {$counters} SET {$counter_field} = GREATEST(0, {$counter_field} - %d), updated_at = %s WHERE event_id = %d", $remaining_qty, $now, $event_id ) ) ) throw new RuntimeException( 'Contatore evento non aggiornato.' );
			foreach ( $items as $item ) {
				if ( false === $wpdb->query( $wpdb->prepare( "UPDATE {$ticket_counters} SET {$counter_field} = GREATEST(0, {$counter_field} - %d), updated_at = %s WHERE event_id = %d AND ticket_type_code = %s", $item['quantity'], $now, $event_id, $item['ticket_type_code'] ) ) ) throw new RuntimeException( 'Contatore quota non aggiornato.' );
			}
			if ( false === $wpdb->query( $wpdb->prepare( "UPDATE {$participants} SET cancellation_token_hash=NULL WHERE registration_id=%d AND cancellation_token_hash IS NOT NULL", $registration_id ) )
				|| false === $wpdb->query( $wpdb->prepare( "DELETE t FROM {$wpdb->prefix}mi_cancellation_tokens t JOIN {$participants} p ON p.id=t.participant_id WHERE p.registration_id=%d", $registration_id ) ) ) throw new RuntimeException( 'Collegamenti di cancellazione non revocati.' );
			$updated = $wpdb->update( $registrations, array( 'status' => $target_status, 'total_qty' => 0, 'capacity_released_at' => $now, 'waitlist_offer_token_hash' => null, 'waitlist_offer_expires_at' => null, 'expires_at' => null, 'workspace_status' => 'PENDING', 'workspace_last_error' => 'status_changed' ), array( 'id' => $registration_id ), array( '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%s' ), array( '%d' ) );
			if ( false === $updated || ! self::append_registration_event( $registration_id, $target_status, $registration['status'], $target_status, $actor_label ) ) {
				throw new RuntimeException( 'Stato non aggiornato.' );
			}
			self::mark_workspace_changed_locked( $registration_id );
			if ( class_exists( 'MI_Travel' ) ) MI_Travel::maintain_locked( $event_id );
			$promoted = $promote_waitlist && in_array( $status_before_cancellation, array( 'CONFIRMED', 'PENDING_PAYMENT', 'TRAVEL_PENDING', 'WAITLIST_OFFERED' ), true ) ? self::promote_waitlisted_locked( $event_id, $now ) : array();
			if ( $notify && 'CANCELLED' === $target_status ) self::queue_cancellation_email_locked( $registration );
			if ( false === $wpdb->query( 'COMMIT' ) ) throw new RuntimeException( 'Conferma non ricevuta.' );
			if ( class_exists( 'MI_Travel' ) ) {
				try { MI_Travel::maintain( $event_id ); } catch ( Throwable $error ) { error_log( 'MI_TRAVEL_POST_COMMIT_RETRY' ); }
			}
			self::accoda_sincronizzazione_workspace( $registration_id, 'PENDING' );
			foreach ( $promoted as $promoted_id ) self::accoda_sincronizzazione_workspace( $promoted_id, 'PENDING' );
			if ( $promoted || $notify ) self::schedule_email_safely();
			return $target_status;
		} catch ( Throwable $error ) {
			$wpdb->query( 'ROLLBACK' );
			return new WP_Error( 'mi_status_transition_failed', 'Impossibile aggiornare lo stato dell’iscrizione.' );
		}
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
		if ( false === $wpdb->query( $wpdb->prepare( "UPDATE {$counters} SET confirmed_count=GREATEST(0,confirmed_count-%d),updated_at=%s WHERE event_id=%d", count( $unpaid ), $now, $event_id ) ) ) throw new RuntimeException( 'Contatore evento non aggiornato.' );
		foreach ( $expired_by_ticket as $ticket_code => $quantity ) if ( false === $wpdb->query( $wpdb->prepare( "UPDATE {$ticket_counters} SET confirmed_count=GREATEST(0,confirmed_count-%d),updated_at=%s WHERE event_id=%d AND ticket_type_code=%s", $quantity, $now, $event_id, $ticket_code ) ) ) throw new RuntimeException( 'Contatore tipologia non aggiornato.' );
		$event_type = $remaining_qty > 0 ? 'PAYMENT_PARTICIPANTS_EXPIRED' : 'EXPIRED';
		self::queue_expiry_notices( $registration, $unpaid, $now );
		$detail = array( 'expired_participants' => array_keys( $unpaid ), 'released_places' => count( $unpaid ), 'removed_quote_cents' => $removed_total, 'removed_initial_due_cents' => $removed_initial );
		if ( ! self::append_registration_event( $registration_id, $event_type, 'PENDING_PAYMENT', $next_status, $actor_label, $detail ) ) throw new RuntimeException( 'Audit scadenza non aggiornato.' );
		self::mark_workspace_changed_locked( $registration_id );
		if ( class_exists( 'MI_Travel' ) ) MI_Travel::maintain_locked( $event_id );
		$promoted = $promote_waitlist ? self::promote_waitlisted_locked( $event_id, $now ) : array();
		if ( false === $wpdb->query( 'COMMIT' ) ) throw new RuntimeException( 'Conferma non ricevuta.' );
		self::accoda_sincronizzazione_workspace( $registration_id, 'PENDING' );
		foreach ( $promoted as $promoted_id ) self::accoda_sincronizzazione_workspace( $promoted_id, 'PENDING' );
		self::schedule_email_safely();
		return $next_status;
	}

	private static function queue_waitlist_expiry( $row, $released_places, $now, $decision = 'EXPIRE' ) {
		global $wpdb;
		if ( ! is_email( $row['buyer_email'] ) ) return;
		$title = get_the_title( (int) $row['event_id'] );
		$declined = 'DECLINE' === $decision;
		$heading = $declined ? 'Rinuncia al posto registrata' : 'Offerta di posto scaduta';
		$release = 1 === $released_places ? 'Il posto è stato liberato.' : 'I posti sono stati liberati.';
		if ( ! empty( $row['waitlist_partial_type'] ) ) $release .= ' Entrambe le persone sono uscite dalla lista d’attesa.';
		$greeting = 'Buongiorno' . ( ! empty( $row['buyer_first_name'] ) ? ' ' . $row['buyer_first_name'] : '' ) . ',';
		$body = $greeting . "\n\n" . $heading . ' per ' . $title . '. Codice prenotazione: ' . $row['order_code'] . '. ' . $release . ' Non occorre rispondere.';
		$mail = MI_Modello_Email::crea_istantanea_istituzionale( $row['event_id'], $heading . ' — ' . $title, $heading . '.', '<p>' . nl2br( esc_html( $body ) ) . '</p>', $body, array(), true );
		$payload = wp_json_encode( array( 'event_id' => $row['event_id'], 'order_code' => $row['order_code'], 'email_preview' => $mail ) );
		$notice = array( 'registration_id' => $row['id'], 'recipient' => $row['buyer_email'], 'template_type' => $declined ? 'WAITLIST_OFFER_DECLINED' : 'WAITLIST_OFFER_EXPIRED', 'payload_json' => $payload, 'status' => MI_Spedizione_Email::stato_nuova_email( $mail ), 'created_at' => $now );
		if ( false === $payload || false === $wpdb->insert( $wpdb->prefix . 'mi_email_outbox', $notice ) ) throw new RuntimeException( 'Avviso di chiusura proposta non salvato.' );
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
		$names = implode( ', ', array_column( $unpaid, 'name' ) );
		$released = count( $unpaid ) === 1 ? 'È stato liberato il posto per ' : 'Sono stati liberati i posti per ';
		$buyer_paragraphs = array(
			'Buongiorno' . ( ! empty( $registration['buyer_first_name'] ) ? ' ' . $registration['buyer_first_name'] : '' ) . ',',
			'Il termine per completare il pagamento per ' . get_the_title( $event_id ) . ' è trascorso. ' . $released . $names . '.',
		);
		foreach ( $unpaid as $person ) {
			if ( $person['paid'] > 0 ) $buyer_paragraphs[] = 'Per ' . $person['name'] . ' risulta già versato un importo di ' . number_format( $person['paid'] / 100, 2, ',', '.' ) . ' €.';
		}
		$buyer_paragraphs[] = 'Per chiarimenti sul posto o su un versamento già effettuato, può rispondere a questa email.';
		$message = 'Prenotazione ' . $registration['order_code'] . '. Il termine per completare il pagamento è trascorso. Il posto è stato liberato per ' . implode( ', ', $lines ) . '.';
		$destinations = array( 'PAYMENT_EXPIRY_BUYER' => $registration['buyer_email'], 'PAYMENT_EXPIRY_OFFICE' => MI_Spedizione_Email::destinatario_evento( $event_id ) );
		$seen = array();
		foreach ( $destinations as $type => $recipient ) {
			$key = strtolower( trim( (string) $recipient ) );
			if ( ! is_email( $recipient ) || isset( $seen[$key] ) ) continue;
			$seen[$key] = true;
			$is_buyer = 'PAYMENT_EXPIRY_BUYER' === $type;
			$paragraphs = $is_buyer ? $buyer_paragraphs : array( $message );
			$html = '<p>' . implode( '</p><p>', array_map( 'esc_html', $paragraphs ) ) . '</p>';
			$snapshot = MI_Modello_Email::crea_istantanea_istituzionale( $event_id, $subject, $released . $names . '.', $html, implode( "\n\n", $paragraphs ), array(), $is_buyer );
			$payload = wp_json_encode( array( 'event_id' => $event_id, 'order_code' => $registration['order_code'], 'email_preview' => $snapshot ) );
			if ( false === $payload || false === $wpdb->insert( $wpdb->prefix . 'mi_email_outbox', array( 'registration_id' => $registration['id'], 'template_type' => $type, 'recipient' => $recipient, 'payload_json' => $payload, 'status' => MI_Spedizione_Email::stato_nuova_email( $snapshot ), 'created_at' => $now ) ) ) throw new RuntimeException( 'Avviso di scadenza non registrato.' );
		}
	}

	public static function waitlist_offer_from_token( $registration_id, $token ) {
		global $wpdb;
		$registration_id = absint( $registration_id );
		$token = (string) $token;
		if ( ! $registration_id || ! preg_match( '/^[a-f0-9]{64}$/', $token ) ) return new WP_Error( 'mi_waitlist_offer_invalid', 'Collegamento non valido.' );
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT id,event_id,status,buyer_first_name,buyer_last_name,waitlist_partial_type,waitlist_offer_token_hash,waitlist_offer_expires_at FROM {$wpdb->prefix}mi_registrations WHERE id=%d", $registration_id ), ARRAY_A );
		if ( $wpdb->last_error ) return new WP_Error( 'mi_waitlist_read', 'Impossibile leggere la proposta.' );
		if ( ! $row || empty( $row['waitlist_offer_token_hash'] ) || ! hash_equals( (string) $row['waitlist_offer_token_hash'], hash( 'sha256', $token ) ) ) return new WP_Error( 'mi_waitlist_offer_invalid', 'Collegamento non valido o non più utilizzabile.' );
		if ( 'WAITLIST_OFFERED' !== $row['status'] ) return new WP_Error( 'mi_waitlist_offer_closed', 'Questa proposta è già stata conclusa.' );
		$expires = strtotime( (string) $row['waitlist_offer_expires_at'] . ' UTC' );
		$common_deadline_timestamp = self::common_payment_deadline_timestamp( array( 'payment_deadline_at' => get_post_meta( (int) $row['event_id'], '_mi_payment_deadline_at', true ) ) );
		if ( false === $common_deadline_timestamp ) return new WP_Error( 'mi_waitlist_offer_invalid_deadline', 'La scadenza comune dell’evento non è valida.' );
		if ( null !== $common_deadline_timestamp ) $expires = $expires ? min( $expires, $common_deadline_timestamp ) : $common_deadline_timestamp;
		$start = self::event_start_timestamp( $row['event_id'] );
		if ( $start ) $expires = min( $start, $expires );
		if ( ! $expires || $expires <= time() ) return new WP_Error( 'mi_waitlist_offer_expired', 'Il tempo per rispondere è scaduto.' );
		unset( $row['waitlist_offer_token_hash'] );
		if ( ! empty( $row['waitlist_partial_type'] ) ) {
			$row['eligible_people'] = $wpdb->get_results( $wpdb->prepare( "SELECT id,first_name,last_name FROM {$wpdb->prefix}mi_participants WHERE registration_id=%d AND status='ACTIVE' AND ticket_type_code=%s ORDER BY id", $registration_id, $row['waitlist_partial_type'] ), ARRAY_A );
			if ( $wpdb->last_error ) return new WP_Error( 'mi_waitlist_read', 'Impossibile leggere i partecipanti.' );
			if ( class_exists( 'MI_Room_Availability' ) ) {
				$offer_detail = MI_Room_Availability::partial_offer_details( array( $registration_id ) )[ $registration_id ] ?? array();
				if ( ! empty( $offer_detail['partial_eligible_map'] ) && is_array( $offer_detail['partial_eligible_map'] ) ) {
					$allowed_ids = array_map( 'intval', array_keys( $offer_detail['partial_eligible_map'] ) );
					$row['eligible_people'] = array_values( array_filter( $row['eligible_people'], static function ( $p ) use ( $allowed_ids ) {
						return in_array( (int) $p['id'], $allowed_ids, true );
					} ) );
					$reserved_opt = (string) ( $offer_detail['partial_reserved_option'] ?? '' );
					$row['reserved_accommodation']       = $reserved_opt;
					$row['reserved_accommodation_label'] = MI_Room_Availability::option_label( $reserved_opt );
				}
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
			if ( false === $common_deadline_timestamp || ( null !== $common_deadline_timestamp && $common_deadline_timestamp <= time() ) ) $system_expiry = true;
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
			if ( 'TOGETHER' === $decision && ! $partial_type ) throw new RuntimeException( 'Proposta non parziale.' );
			$waiting_parent = 0;
			if ( $partial_type && 'ACCEPT' === $decision ) {
				if ( class_exists( 'MI_Room_Availability' ) ) {
					$offer_detail = MI_Room_Availability::partial_offer_details( array( $registration_id ) )[ $registration_id ] ?? array();
					if ( ! empty( $offer_detail['partial_eligible_map'] ) && is_array( $offer_detail['partial_eligible_map'] ) ) {
						if ( ! array_key_exists( (string) $participant_id, $offer_detail['partial_eligible_map'] ) && ! array_key_exists( (int) $participant_id, $offer_detail['partial_eligible_map'] ) ) {
							$wpdb->query( 'ROLLBACK' );
							return new WP_Error( 'mi_waitlist_room_ineligible', 'La persona selezionata non è compresa in questa proposta.' );
						}
					}
					$chosen_opt_json = $wpdb->get_var( $wpdb->prepare( "SELECT options_json FROM {$participants} WHERE id=%d AND registration_id=%d AND status='ACTIVE'", $participant_id, $registration_id ) );
					$chosen_opt = MI_Room_Availability::extract_accommodation_code( $chosen_opt_json ?: '[]' );
					if ( array_key_exists( 'partial_reserved_option', $offer_detail ) && sanitize_key( (string) $offer_detail['partial_reserved_option'] ) !== $chosen_opt ) {
						$wpdb->query( 'ROLLBACK' );
						return new WP_Error( 'mi_waitlist_room_mismatch', 'La sistemazione della persona selezionata non corrisponde al posto riservato.' );
					}
					if ( '' !== $chosen_opt ) {
						$check_partial = MI_Room_Availability::validate_request( MI_Room_Availability::snapshot( $event_id, true, $registration_id ), array( $chosen_opt ), false );
						if ( is_wp_error( $check_partial ) ) {
							$wpdb->query( 'ROLLBACK' );
							return $check_partial;
						}
					}
				}
				$waiting_parent = $registration_id;
				$row = self::split_waitlist_pair_locked( $row, $participant_id, $now );
				$registration_id = (int) $row['id'];
				$items = array( array( 'ticket_type_code' => $partial_type, 'quantity' => 1 ) );
				$active_qty = 1;
				$partial_type = null;
			}
			if ( $partial_type ) {
				// Un posto è riservato, il secondo è ancora conteggiato in attesa.
				$keep_group = 'TOGETHER' === $decision;
				$waiting_delta = $keep_group ? 1 : -( $active_qty - 1 );
				if ( 1 !== $wpdb->query( $wpdb->prepare( "UPDATE {$counters} SET confirmed_count=confirmed_count-1,waitlisted_count=waitlisted_count+%d,updated_at=%s WHERE event_id=%d AND confirmed_count>=1 AND waitlisted_count>=%d", $waiting_delta, $now, $event_id, max( 0, -$waiting_delta ) ) ) ) throw new RuntimeException( 'Contatore della proposta non aggiornato.' );
				foreach ( $items as $item ) {
					$reserved = $item['ticket_type_code'] === $partial_type ? 1 : 0;
					$delta = $keep_group ? $reserved : $reserved - (int) $item['quantity'];
					if ( ! $reserved && ! $delta ) continue;
					if ( 1 !== $wpdb->query( $wpdb->prepare( "UPDATE {$ticket_counters} SET confirmed_count=confirmed_count-%d,waitlisted_count=waitlisted_count+%d,updated_at=%s WHERE event_id=%d AND ticket_type_code=%s AND confirmed_count>=%d AND waitlisted_count>=%d", $reserved, $delta, $now, $event_id, $item['ticket_type_code'], $reserved, max( 0, -$delta ) ) ) ) throw new RuntimeException( 'Tipologia della proposta non aggiornata.' );
				}
				$target = $keep_group ? 'WAITLISTED' : ( 'EXPIRE' === $decision ? 'EXPIRED' : 'CANCELLED' );
				$changes = array( 'status' => $target, 'waitlist_together' => (int) $keep_group, 'waitlist_partial_type' => null, 'waitlist_offer_token_hash' => null, 'waitlist_offer_expires_at' => null, 'expires_at' => null, 'capacity_released_at' => $keep_group ? null : $now );
				if ( 1 !== $wpdb->update( $registrations, $changes, array( 'id' => $registration_id, 'status' => 'WAITLIST_OFFERED' ) ) ) throw new RuntimeException( 'Scelta della coppia non salvata.' );
				if ( ! self::append_registration_event( $registration_id, 'WAITLIST_' . $decision, 'WAITLIST_OFFERED', $target, $system_expiry ? 'SYSTEM_CRON' : 'PUBLIC_LINK' ) ) throw new RuntimeException( 'Scelta non registrata nello storico.' );
				if ( ! $keep_group ) self::queue_waitlist_expiry( $row, 1, $now, $decision );
				self::mark_workspace_changed_locked( $registration_id );
				$promoted = self::promote_waitlisted_locked( $event_id, $now );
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
					$payment_deadline = gmdate( 'Y-m-d H:i:s', time() + $hours * HOUR_IN_SECONDS );
				}
				$updated = $wpdb->update( $registrations, array( 'status' => $target, 'total_cents' => $active_total, 'quote_adjustments_json' => wp_json_encode( $adjustments ), 'initial_due_cents' => $economic['initial_due_cents'], 'balance_cents' => $economic['balance_cents'], 'expires_at' => $payment_deadline, 'payment_deadline_at' => $payment_deadline, 'waitlist_offer_token_hash' => null, 'waitlist_offer_expires_at' => null, 'workspace_status' => 'PENDING', 'workspace_last_error' => 'waitlist_offer_accepted' ), array( 'id' => $registration_id, 'status' => 'WAITLIST_OFFERED' ), array( '%s', '%d', '%s', '%d', '%d', '%s', '%s', '%s', '%s', '%s', '%s' ), array( '%d', '%s' ) );
				if ( 1 !== $updated || ! self::append_registration_event( $registration_id, 'WAITLIST_ACCEPTED', 'WAITLIST_OFFERED', $target, 'PUBLIC_LINK', array( 'payment_deadline_at' => $payment_deadline ) ) ) throw new RuntimeException( 'Accettazione non salvata.' );
				if ( class_exists( 'MI_Management_Service' ) ) MI_Management_Service::auto_assign_rooms_locked( $registration_id );
				self::mark_workspace_changed_locked( $registration_id );
				$event['payment_deadline_at'] = $payment_deadline ? wp_date( 'Y-m-d\TH:i', strtotime( $payment_deadline . ' UTC' ), wp_timezone() ) : '';
				// La conferma include le proposte appena emesse, senza un secondo avviso di attesa.
				if ( class_exists( 'MI_Travel' ) ) MI_Travel::maintain_locked( $event_id, 0, 0, false, $registration_id );
				if ( 'PENDING_PAYMENT' === $target ) {
					$event['next_payment_deadline'] = MI_Payment_Deadline::display( $payment_deadline );
					$event['confirmation_deadline_utc'] = $payment_deadline;
				}
				self::queue_waitlist_acceptance_email_locked( $row, $event, $economic, $target, $items, $outbox, $participants, $now );
				$promoted = array();
			} else {
				if ( ! $wpdb->get_row( $wpdb->prepare( "SELECT event_id FROM {$counters} WHERE event_id=%d FOR UPDATE", $event_id ), ARRAY_A ) ) throw new RuntimeException( 'Contatore evento non disponibile.' );
				foreach ( $items as $item ) if ( ! $wpdb->get_row( $wpdb->prepare( "SELECT event_id FROM {$ticket_counters} WHERE event_id=%d AND ticket_type_code=%s FOR UPDATE", $event_id, $item['ticket_type_code'] ), ARRAY_A ) ) throw new RuntimeException( 'Contatore tipologia non disponibile.' );
				if ( false === $wpdb->query( $wpdb->prepare( "UPDATE {$counters} SET confirmed_count=GREATEST(0,confirmed_count-%d),updated_at=%s WHERE event_id=%d", $active_qty, $now, $event_id ) ) ) throw new RuntimeException( 'Contatore evento non aggiornato.' );
				foreach ( $items as $item ) if ( false === $wpdb->query( $wpdb->prepare( "UPDATE {$ticket_counters} SET confirmed_count=GREATEST(0,confirmed_count-%d),updated_at=%s WHERE event_id=%d AND ticket_type_code=%s", $item['quantity'], $now, $event_id, $item['ticket_type_code'] ) ) ) throw new RuntimeException( 'Contatore tipologia non aggiornato.' );
				$target = 'DECLINE' === $decision ? 'CANCELLED' : 'EXPIRED';
				$closed = $wpdb->update( $registrations, array( 'status' => $target, 'capacity_released_at' => $now, 'waitlist_offer_token_hash' => null, 'waitlist_offer_expires_at' => null, 'expires_at' => null, 'workspace_status' => 'PENDING', 'workspace_last_error' => 'waitlist_offer_closed' ), array( 'id' => $registration_id, 'status' => 'WAITLIST_OFFERED' ), array( '%s', '%s', '%s', '%s', '%s', '%s', '%s' ), array( '%d', '%s' ) );
				if ( 1 !== $closed || ! self::append_registration_event( $registration_id, 'DECLINE' === $decision ? 'WAITLIST_DECLINED' : 'WAITLIST_OFFER_EXPIRED', 'WAITLIST_OFFERED', $target, $system_expiry ? 'SYSTEM_CRON' : 'PUBLIC_LINK' ) ) throw new RuntimeException( 'Chiusura proposta non salvata.' );
				self::queue_waitlist_expiry( $row, $active_qty, $now, $decision );
				self::mark_workspace_changed_locked( $registration_id );
				$promoted = self::promote_waitlisted_locked( $event_id, $now );
			}
			if ( class_exists( 'MI_Travel' ) ) MI_Travel::maintain_locked( $event_id );
			if ( false === $wpdb->query( 'COMMIT' ) ) throw new RuntimeException( 'Conferma non ricevuta.' );
			self::accoda_sincronizzazione_workspace( $registration_id, 'PENDING' );
			if ( $waiting_parent ) self::accoda_sincronizzazione_workspace( $waiting_parent, 'PENDING' );
			foreach ( $promoted as $promoted_id ) self::accoda_sincronizzazione_workspace( $promoted_id, 'PENDING' );
			self::schedule_email_safely();
			if ( 'TOGETHER' === $decision ) return 'TOGETHER';
			return 'ACCEPT' === $decision ? 'ACCEPTED' : ( 'DECLINE' === $decision ? 'DECLINED' : 'EXPIRED' );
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

	private static function split_waitlist_pair_locked( $row, $participant_id, $now ) {
		global $wpdb;
		$registrations = $wpdb->prefix . 'mi_registrations';
		$participants = $wpdb->prefix . 'mi_participants';
		$items_table = $wpdb->prefix . 'mi_registration_items';
		$parent_id = (int) $row['id'];
		$people = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$participants} WHERE registration_id=%d ORDER BY id FOR UPDATE", $parent_id ), ARRAY_A );
		$active = array_values( array_filter( $people, static function ( $person ) { return 'ACTIVE' === $person['status']; } ) );
		$by_id = array_column( $active, null, 'id' );
		if ( 2 !== count( $active ) || ! isset( $by_id[$participant_id] ) || $by_id[$participant_id]['ticket_type_code'] !== $row['waitlist_partial_type'] ) throw new RuntimeException( 'Partecipante non compatibile con la proposta.' );
		$items = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$items_table} WHERE registration_id=%d ORDER BY id FOR UPDATE", $parent_id ), ARRAY_A );
		if ( $wpdb->last_error ) throw new RuntimeException( 'Quote della coppia non disponibili.' );
		$by_type = array_column( $items, null, 'ticket_type_code' );
		$ticket = $by_type[$row['waitlist_partial_type']] ?? null;
		if ( ! $ticket || (int) $ticket['quantity'] < 1 ) throw new RuntimeException( 'Tipologia non disponibile.' );
		$totals = MI_Payment_People::quote_totals( $row, $people, $items );
		if ( array_sum( $totals ) !== (int) $row['total_cents'] ) throw new RuntimeException( 'Quote della prenotazione incoerenti.' );
		$shares = MI_Payment_People::common_shares( $row, $people );
		$adjustments = json_decode( $row['quote_adjustments_json'] ?? '{}', true ) ?: array();
		$remaining_id = (int) ( (int) $active[0]['id'] === $participant_id ? $active[1]['id'] : $active[0]['id'] );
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
		$changed = (int) $ticket['quantity'] === 1 ? $wpdb->delete( $items_table, array( 'id' => $ticket['id'] ) ) : $wpdb->update( $items_table, array( 'quantity' => (int) $ticket['quantity'] - 1 ), array( 'id' => $ticket['id'] ) );
		if ( 1 !== $changed || 1 !== $wpdb->update( $participants, array( 'registration_id' => $child['id'] ), array( 'id' => $participant_id, 'registration_id' => $parent_id ) ) ) throw new RuntimeException( 'Partecipazione individuale non trasferita.' );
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
		$parent = array(
			'status' => 'WAITLISTED', 'total_qty' => (int) $row['total_qty'] - 1, 'total_cents' => array_sum( array_diff_key( $totals, array( $participant_id => true ) ) ),
			'initial_due_cents' => 0, 'balance_cents' => 0, 'waitlist_partial_type' => null, 'waitlist_offer_token_hash' => null,
			'waitlist_offer_expires_at' => null, 'expires_at' => null, 'common_allocations_json' => wp_json_encode( $parent_shares ),
			'quote_adjustments_json' => wp_json_encode( $parent_adjustments ),
		);
		if ( 1 !== $wpdb->update( $registrations, $parent, array( 'id' => $parent_id, 'status' => 'WAITLIST_OFFERED' ) ) ) throw new RuntimeException( 'Posizione in lista non conservata.' );
		if ( ! self::append_registration_event( $parent_id, 'WAITLIST_SPLIT', 'WAITLIST_OFFERED', 'WAITLISTED', 'PUBLIC_LINK', array( 'participant_id' => $participant_id, 'accepted_registration_id' => $child['id'] ) ) ) throw new RuntimeException( 'Separazione non registrata.' );
		self::mark_workspace_changed_locked( $parent_id );
		return $child;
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
		if ( $management ) $values['_confirmation_names'] = implode( ', ', array_column( $management, 'name' ) );
		$values['_confirmation_requested'] = 'TRAVEL_PENDING' !== $target;
		$snapshot = 'TRAVEL_PENDING' === $target ? MI_Travel::pending_email( (int) $row['event_id'], $management, $row['order_code'], $economic ) : MI_Modello_Email::crea_istantanea( (int) $row['event_id'], $values );
		if ( ! empty( $snapshot['conferma_iscrizione'] ) ) $snapshot['dalla_lista'] = true;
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
		$offers = $wpdb->get_results( $wpdb->prepare( "SELECT id,event_id,waitlist_offer_expires_at FROM {$wpdb->prefix}mi_registrations WHERE status='WAITLIST_OFFERED' AND id>%d ORDER BY id LIMIT 200", $cursor ), ARRAY_A );
		if ( $wpdb->last_error ) return;
		foreach ( $offers as $offer ) {
			$offer_expires = ! empty( $offer['waitlist_offer_expires_at'] ) ? strtotime( $offer['waitlist_offer_expires_at'] . ' UTC' ) : false;
			$common_deadline = self::common_payment_deadline_timestamp( array( 'payment_deadline_at' => get_post_meta( (int) $offer['event_id'], '_mi_payment_deadline_at', true ) ) );
			if ( false === $common_deadline ) $offer_expires = $now_timestamp;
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

	public static function promote_available_places( $event_id, $allow_partial = true ) {
		global $wpdb;
		$waiting = $wpdb->get_var( $wpdb->prepare( "SELECT waitlisted_count FROM {$wpdb->prefix}mi_event_counters WHERE event_id=%d", $event_id ) );
		if ( $wpdb->last_error ) throw new RuntimeException( 'Lista di attesa non disponibile.' );
		if ( ! $waiting ) return;
		if ( false === $wpdb->query( 'START TRANSACTION' ) ) throw new RuntimeException( 'Transazione non disponibile.' );
		try {
			if ( class_exists( 'MI_Management_Service' ) ) MI_Management_Service::lock_room_event( $event_id );
			$promoted = self::promote_waitlisted_locked( $event_id, current_time( 'mysql', true ), $allow_partial );
			if ( false === $wpdb->query( $promoted ? 'COMMIT' : 'ROLLBACK' ) ) throw new RuntimeException( 'Proposte non confermate.' );
		} catch ( Throwable $error ) {
			$wpdb->query( 'ROLLBACK' );
			throw $error;
		}
		foreach ( $promoted as $id ) self::accoda_sincronizzazione_workspace( $id, 'PENDING' );
		if ( $promoted ) self::schedule_email_safely();
	}

	private static function event_start_timestamp( $event_id ) {
		$start = get_post_meta( $event_id, '_mi_event_starts_at', true );
		return $start ? MI_Travel::local_timestamp( $start ) : null;
	}

	private static function promote_waitlisted_locked( $event_id, $now, $allow_partial = true ) {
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
		if ( false === $common_deadline_timestamp ) throw new RuntimeException( 'Scadenza comune del pagamento non valida.' );
		$now_timestamp = strtotime( $now . ' UTC' );
		if ( null !== $common_deadline_timestamp && ( false === $now_timestamp || $common_deadline_timestamp <= $now_timestamp ) ) return array();
		$counter = $wpdb->get_row( $wpdb->prepare( "SELECT confirmed_count, waitlisted_count FROM {$counters} WHERE event_id = %d FOR UPDATE", $event_id ), ARRAY_A );
		if ( $wpdb->last_error ) throw new RuntimeException( 'Contatore evento non disponibile.' );
		if ( ! $counter ) return array();
		$type_limits = array();
		foreach ( $event['ticket_types'] as $ticket ) $type_limits[ $ticket['code'] ] = absint( $ticket['capacity'] ?? 0 );
		$type_counts = array();
		foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT ticket_type_code, confirmed_count, waitlisted_count FROM {$ticket_counters} WHERE event_id = %d ORDER BY ticket_type_code FOR UPDATE", $event_id ), ARRAY_A ) as $row ) $type_counts[ $row['ticket_type_code'] ] = $row;
		if ( $wpdb->last_error ) throw new RuntimeException( 'Contatori tipologia non disponibili.' );
		$candidates = $wpdb->get_results( $wpdb->prepare( "SELECT id, total_qty, total_cents, buyer_first_name, buyer_last_name, buyer_email, order_code, waitlist_together FROM {$registrations} WHERE event_id = %d AND status = 'WAITLISTED' AND buyer_email <> '' AND capacity_released_at IS NULL ORDER BY created_at, id FOR UPDATE", $event_id ), ARRAY_A );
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
			if ( ! $fits ) {
				if ( ! $allow_partial || 2 !== $active_qty || ! empty( $candidate['waitlist_together'] ) || ! $available_types ) continue;
				$partial_type = $available_types[0];
				$active_qty = 1;
				$items = array( array( 'ticket_type_code' => $partial_type, 'quantity' => 1 ) );
			}
			$partial_offer_meta = array();
			if ( class_exists( 'MI_Room_Availability' ) ) {
				$cand_rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, ticket_type_code, options_json FROM {$participants} WHERE registration_id = %d AND status = 'ACTIVE' ORDER BY id", $candidate['id'] ), ARRAY_A );
				$room_snap = MI_Room_Availability::snapshot( $event_id, true );
				if ( $partial_type ) {
					$eligible_by_opt = array();
					foreach ( (array) $cand_rows as $cand_row ) {
						if ( $cand_row['ticket_type_code'] !== $partial_type ) continue;
						$opt_code = MI_Room_Availability::extract_accommodation_code( $cand_row['options_json'] ?? '[]' );
						if ( '' === $opt_code || ! is_wp_error( MI_Room_Availability::validate_request( $room_snap, array( $opt_code ), false ) ) ) {
							$eligible_by_opt[ $opt_code ][] = (int) $cand_row['id'];
						}
					}
					if ( ! $eligible_by_opt ) continue;
					// Un'offerta parziale per 1 posto riserva un'unica sistemazione e consente la scelta solo tra le persone compatibili con quel posto.
					$reserved_option = array_key_first( $eligible_by_opt );
					$eligible_map    = array();
					foreach ( $eligible_by_opt[ $reserved_option ] as $elig_pid ) {
						$eligible_map[ $elig_pid ] = $reserved_option;
					}
					$partial_offer_meta = array(
						'partial_eligible_map'    => $eligible_map,
						'partial_reserved_option' => $reserved_option,
					);
				} else {
					$cand_accommodations = array();
					foreach ( (array) $cand_rows as $cand_row ) {
						$opt_code = MI_Room_Availability::extract_accommodation_code( $cand_row['options_json'] ?? '[]' );
						if ( '' !== $opt_code ) $cand_accommodations[] = $opt_code;
					}
					if ( $cand_accommodations && is_wp_error( MI_Room_Availability::validate_request( $room_snap, $cand_accommodations, false ) ) ) {
						continue;
					}
				}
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
			$updated_offer = $wpdb->update( $registrations, array( 'status' => 'WAITLIST_OFFERED', 'waitlist_offer_token_hash' => hash( 'sha256', $offer_token ), 'waitlist_offered_at' => $now, 'waitlist_offer_expires_at' => $offer_expires, 'expires_at' => $offer_expires, 'payment_deadline_at' => null, 'workspace_status' => 'PENDING', 'workspace_last_error' => 'waitlist_offer_created' ), array( 'id' => $candidate['id'], 'status' => 'WAITLISTED' ), array( '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s' ), array( '%d', '%s' ) );
			if ( 1 !== $updated_offer ) throw new RuntimeException( 'Proposta lista d’attesa non salvata.' );
			if ( $partial_type && false === $wpdb->update( $registrations, array( 'waitlist_partial_type' => $partial_type ), array( 'id' => $candidate['id'] ) ) ) throw new RuntimeException( 'Riserva del posto singolo non salvata.' );
			self::mark_workspace_changed_locked( (int) $candidate['id'] );
			if ( false === $wpdb->query( $wpdb->prepare( "UPDATE {$counters} SET waitlisted_count = GREATEST(0, waitlisted_count - %d), confirmed_count = confirmed_count + %d, updated_at = %s WHERE event_id = %d", $active_qty, $active_qty, $now, $event_id ) ) ) throw new RuntimeException( 'Contatore evento non aggiornato.' );
			$counter['confirmed_count'] += $active_qty;
			foreach ( $items as $item ) {
				if ( false === $wpdb->query( $wpdb->prepare( "UPDATE {$ticket_counters} SET waitlisted_count = GREATEST(0, waitlisted_count - %d), confirmed_count = confirmed_count + %d, updated_at = %s WHERE event_id = %d AND ticket_type_code = %s", $item['quantity'], $item['quantity'], $now, $event_id, $item['ticket_type_code'] ) ) ) throw new RuntimeException( 'Contatore tipologia non aggiornato.' );
				$type_counts[ $item['ticket_type_code'] ]['confirmed_count'] = (int) ( $type_counts[ $item['ticket_type_code'] ]['confirmed_count'] ?? 0 ) + (int) $item['quantity'];
			}
			if ( ! self::append_registration_event( (int) $candidate['id'], 'WAITLIST_OFFERED', 'WAITLISTED', 'WAITLIST_OFFERED', 'SYSTEM', array_merge( array( 'expires_at' => $offer_expires ), $partial_offer_meta ) ) ) throw new RuntimeException( 'Audit proposta non aggiornato.' );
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
			$email_snapshot = $partial_type
				? MI_Modello_Email::crea_offerta_un_posto_per_due( $event_id, $email_values, $offer_url, $expires_label )
				: MI_Modello_Email::crea_istantanea_offerta_lista_attesa( $event_id, $email_values, $offer_url, $expires_label );
			if ( $expires_timestamp - $base->getTimestamp() < min( 168, max( 1, absint( $event['waitlist_offer_hours'] ?? 48 ) ) ) * HOUR_IN_SECONDS ) {
				$email_snapshot = MI_Modello_Email::avviso_coda_rapida( $email_snapshot, $expires_label, $event['title'] );
			}
			$email_status = MI_Spedizione_Email::stato_nuova_email( $email_snapshot );
			$payload_json = wp_json_encode( array( 'event_title' => $event['title'], 'order_code' => $candidate['order_code'], 'status' => 'WAITLIST_OFFERED', 'email_preview' => $email_snapshot ) );
			if ( false === $payload_json || false === $wpdb->insert( $outbox, array( 'registration_id' => $candidate['id'], 'recipient' => $candidate['buyer_email'], 'template_type' => 'WAITLIST_OFFER', 'payload_json' => $payload_json, 'status' => $email_status, 'created_at' => $now ), array( '%d', '%s', '%s', '%s', '%s', '%s' ) ) ) throw new RuntimeException( 'Email proposta non accodata.' );
			$promoted[] = (int) $candidate['id'];
		}
		return $promoted;
	}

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
}

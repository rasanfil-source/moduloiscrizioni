<?php

defined( 'ABSPATH' ) || exit;

/** Methods retain the scope of the hosting class. */
trait MI_Registration_Creation {
	public static function create( $event_id, $payload, $idempotency_key, $allow_unpublished = false, $audit_actor = 'PUBLIC_FORM', $trusted_operator = false ) {
		$event_id = absint( $event_id );
		global $wpdb;
		if ( ! $event_id ) return new WP_Error( 'mi_event_missing', 'Evento non disponibile.', array( 'status' => 404 ) );
		$preflight_post = get_post( $event_id );
		if ( ! $preflight_post || MI_Event_Post_Type::EVENT_TYPE !== $preflight_post->post_type ) return new WP_Error( 'mi_event_missing', 'Evento non disponibile.', array( 'status' => 404 ) );
		$idempotency_key = preg_replace( '/[^a-zA-Z0-9_-]/', '', (string) $idempotency_key );
		if ( strlen( $idempotency_key ) < 16 || strlen( $idempotency_key ) > 64 ) {
			return new WP_Error( 'mi_idempotency', 'Identificativo richiesta non valido.', array( 'status' => 400 ) );
		}
		$registrations_table = $wpdb->prefix . 'mi_registrations';
		$replay_preflight = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$registrations_table} WHERE event_id=%d AND idempotency_key=%s LIMIT 1", $event_id, $idempotency_key ) );
		if ( ! $replay_preflight ) {
			if ( ! $trusted_operator && ! empty( $payload['website'] ) ) return new WP_Error( 'mi_spam', 'Richiesta non valida.', array( 'status' => 400 ) );
			$buyer = self::validate_buyer( $payload['buyer'] ?? array() );
			if ( is_wp_error( $buyer ) ) return $buyer;
			if ( ! $allow_unpublished && ! $trusted_operator ) {
				$rate_limit = self::consume_registration_rate_limit( $event_id, $buyer['email'] ?: $buyer['phone'] );
				if ( is_wp_error( $rate_limit ) ) return $rate_limit;
			}
		}
		$owns_event_lease = false;
		if ( class_exists( 'MI_Event_Deletion' ) ) {
			$already_held = MI_Event_Deletion::has_lease( $event_id );
			$lease = MI_Event_Deletion::enter( $event_id, false, true );
			$owns_event_lease = ! $already_held && MI_Event_Deletion::has_lease( $event_id );
			if ( is_wp_error( $lease ) ) {
				if ( $owns_event_lease ) MI_Event_Deletion::release( $event_id );
				return $lease;
			}
		}
		$transaction_started = false;
		try {
			$existing = $wpdb->get_row( $wpdb->prepare( "SELECT id, order_code, status, workspace_status, economic_mode, total_cents, initial_due_cents, balance_cents, payment_methods_json, snapshot_json FROM {$registrations_table} WHERE event_id = %d AND idempotency_key = %s", $event_id, $idempotency_key ), ARRAY_A );
			if ( $existing ) {
				$replay_error = self::check_replay_payload( $existing, $payload );
				if ( $replay_error ) {
					return $replay_error;
				}
				if ( $owns_event_lease ) {
					MI_Event_Deletion::release( $event_id );
					$owns_event_lease = false;
				}
				$workspace_status = $existing['workspace_status'];
				try { $workspace_status = self::accoda_sincronizzazione_workspace( (int) $existing['id'], $existing['workspace_status'] ); } catch ( Throwable $error ) { error_log( 'MI_REGISTRATION_POST_COMMIT_WORKSPACE_RETRY' ); }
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

			if ( array_key_exists( 'economic_terms', $payload ) && ( ! is_string( $payload['economic_terms'] ) || ! hash_equals( $event['economic_terms'] ?? '', $payload['economic_terms'] ) ) ) {
				return new WP_Error( 'mi_economic_terms_changed', 'Le condizioni economiche sono cambiate. Riapri il riepilogo aggiornato e conferma gli importi prima di inviare.', array( 'status' => 409 ) );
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
			if ( ( ! empty( $event['marketing_enabled'] ) || in_array( $event['economic_mode'] ?? '', array( 'FULL_PAYMENT', 'DEPOSIT_BALANCE' ), true ) ) && ! is_email( $buyer['email'] ) ) {
				return new WP_Error( 'mi_buyer_email_required', 'Per inviare la conferma con importi e modalità di pagamento è necessario indicare un indirizzo email valido del referente.', array( 'status' => 400, 'participant_index' => 0, 'field' => 'email' ) );
			}
			if ( class_exists( 'MI_Travel' ) ) {
				$participants = MI_Travel::validate_people( $event, $participants, $payload['participants'] ?? array(), $buyer['email'], $payload['travel_booking'] ?? null );
				if ( is_wp_error( $participants ) ) return $participants;
			}
			$special_requests = ! empty( $event['special_requests_enabled'] ) ? sanitize_textarea_field( $payload['special_requests'] ?? '' ) : '';
			if ( strlen( $special_requests ) > 2000 ) return new WP_Error( 'mi_special_requests_invalid', 'Le richieste particolari sono troppo lunghe.', array( 'status' => 400 ) );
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

			if ( ! empty( $event['waitlist_enabled'] ) ) self::promote_available_places( $event_id, false );
			if ( false === $wpdb->query( 'START TRANSACTION' ) ) throw new RuntimeException( 'Transazione non disponibile.' );
			$transaction_started = true;
			if ( class_exists( 'MI_Management_Service' ) ) MI_Management_Service::lock_room_event( $event_id );
			if ( false === $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$counters_table} (event_id, confirmed_count, waitlisted_count, updated_at) VALUES (%d, 0, 0, %s)", $event_id, $now ) ) ) throw new RuntimeException( 'Contatore evento non disponibile.' );
			$counter = $wpdb->get_row( $wpdb->prepare( "SELECT confirmed_count, waitlisted_count FROM {$counters_table} WHERE event_id = %d FOR UPDATE", $event_id ), ARRAY_A );
			if ( ! $counter ) {
				throw new RuntimeException( 'Contatore non disponibile.' );
			}
			$now = current_time( 'mysql', true );
			// Un'altra richiesta con la stessa chiave può essersi conclusa durante l'attesa del lock evento.
			// Una lettura bloccante la rileva anche con REPEATABLE READ prima di verificare capienza e date.
			$existing = $wpdb->get_row( $wpdb->prepare( "SELECT id, order_code, status, workspace_status, economic_mode, total_cents, initial_due_cents, balance_cents, payment_methods_json, snapshot_json FROM {$registrations_table} WHERE event_id = %d AND idempotency_key = %s FOR UPDATE", $event_id, $idempotency_key ), ARRAY_A );
			if ( $wpdb->last_error ) throw new RuntimeException( 'Verifica richiesta non disponibile.' );
			if ( $existing ) {
				$wpdb->query( 'ROLLBACK' );
				$replay_error = self::check_replay_payload( $existing, $payload );
				if ( $replay_error ) return $replay_error;
				$workspace_status = $existing['workspace_status'];
				try { $workspace_status = self::accoda_sincronizzazione_workspace( (int) $existing['id'], $existing['workspace_status'] ); } catch ( Throwable $error ) { error_log( 'MI_REGISTRATION_POST_COMMIT_WORKSPACE_RETRY' ); }
				return array( 'order_code' => $existing['order_code'], 'status' => $existing['status'], 'workspace_status' => $workspace_status, 'economic_summary' => self::riepilogo_salvato( $existing ), 'replayed' => true );
			}
			if ( ! $allow_unpublished && 'OPEN' !== self::registration_time_state( $event ) ) {
				$wpdb->query( 'ROLLBACK' );
				return new WP_Error( 'mi_registration_closed', 'Le iscrizioni sono state chiuse. Aggiorna la pagina.', array( 'status' => 409 ) );
			}
			if ( empty( $payload['confirm_duplicate'] ) ) {
				$seen = array();
				foreach ( $participants as $participant ) {
					$first = trim( (string) $participant['first_name'] );
					$last = trim( (string) $participant['last_name'] );
					$key = function_exists( 'mb_strtolower' ) ? mb_strtolower( $first . '|' . $last, 'UTF-8' ) : strtolower( $first . '|' . $last );
					$duplicate = isset( $seen[ $key ] );
					if ( ! $duplicate ) {
						$duplicate = (bool) $wpdb->get_var( $wpdb->prepare(
							"SELECT 1 FROM {$participants_table} p JOIN {$registrations_table} r ON r.id = p.registration_id
							 WHERE r.event_id = %d AND p.status = 'ACTIVE'
							   AND r.status IN ('PENDING_PAYMENT','CONFIRMED','WAITLISTED','WAITLIST_OFFERED','TRAVEL_PENDING')
							   AND p.first_name = %s AND p.last_name = %s LIMIT 1",
							$event_id, $first, $last
						) );
						if ( $wpdb->last_error ) throw new RuntimeException( 'Controllo duplicati non riuscito.' );
					}
					$seen[ $key ] = true;
					if ( $duplicate ) {
						$wpdb->query( 'ROLLBACK' );
						return new WP_Error( 'mi_duplicate_participant', sprintf( '%s %s risulta già iscritto/a a questo evento. Se è una persona diversa con lo stesso nome puoi confermare l’iscrizione.', $first, $last ), array( 'status' => 409 ) );
					}
				}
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
			$remaining = max( 0, (int) $event['capacity'] - (int) $counter['confirmed_count'] );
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
			$type_capacity_available = true;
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
					return new WP_Error( 'mi_waitlist_email_required', 'Per entrare in lista d’attesa è necessario indicare un indirizzo email.', array( 'status' => 400, 'participant_index' => 0, 'field' => 'email' ) );
				}
			} else {
				$wpdb->query( 'ROLLBACK' );
				return new WP_Error( 'mi_sold_out', 'I posti disponibili non bastano per tutta la prenotazione. Riduci il numero degli iscritti.', $capacity_error_data );
			}
			if ( 'WAITLISTED' !== $status && class_exists( 'MI_Travel' ) && MI_Travel::pending_people( $participants ) ) $status = 'TRAVEL_PENDING';
			if ( class_exists( 'MI_Room_Availability' ) ) {
				$has_room_options = (bool) array_filter( (array) ( $event['options'] ?? array() ), static function ( $opt ) {
					return isset( MI_Room_Availability::OPTION_TO_GROUP[ sanitize_key( $opt['code'] ?? '' ) ] );
				} );
				wp_cache_delete( $event_id, 'post_meta' );
                $room_cfg = MI_Room_Availability::config( $event_id );
				$snap = 'WAITLISTED' === $status
					? array( 'config' => array( 'enforced' => false, 'matrimonial_requires_pair' => ! empty( $room_cfg['enforced'] ) || ! empty( $room_cfg['deferred'] ) ) )
					: MI_Room_Availability::snapshot( $event_id, true );
				$requested_accommodations = array();
				foreach ( $participants as $participant_idx => $participant ) {
					$opt_code = MI_Room_Availability::extract_accommodation_code( $participant['options'] ?? array() );
					if ( ( $room_cfg['enforced'] || $room_cfg['deferred'] ) && ( ( $opt_code && ( ! empty( $participant['no_accommodation'] ) || ! in_array( $opt_code, array_column( $event['options'], 'code' ), true ) ) ) || ( ! $opt_code && ( $room_cfg['required'] || empty( $participant['no_accommodation'] ) ) ) ) ) {
                        $wpdb->query( 'ROLLBACK' );
                        return new WP_Error( 'mi_invalid_room_choice', 'Verifica la scelta della sistemazione per ogni partecipante.', array( 'status' => 400 ) );
                    }
                    if ( '' !== $opt_code ) {
                        $requested_accommodations[] = $opt_code;
					} elseif ( $has_room_options && ( ! empty( $room_cfg['enforced'] ) || ! empty( $room_cfg['deferred'] ) ) && ! $trusted_operator && ! $allow_unpublished && empty( $participant['no_accommodation'] ) ) {
						$wpdb->query( 'ROLLBACK' );
						return new WP_Error(
							'mi_accommodation_choice_required',
							'Seleziona una sistemazione disponibile oppure indica esplicitamente che non ti serve alloggio.',
							array( 'status' => 400, 'participant_index' => $participant_idx )
						);
					}
				}
				if ( $requested_accommodations ) {
					$room_check = MI_Room_Availability::validate_request( $snap, $requested_accommodations, (bool) $trusted_operator );
					if ( is_wp_error( $room_check ) ) {
						$wpdb->query( 'ROLLBACK' );
						$room_check->add_data( array_merge( $room_check->get_error_data(), array( 'room_availability' => MI_Room_Availability::public_summary( $event_id, $event['options'] ) ) ) );
                        return $room_check;
					}
				}
			}
			$quote_people = array(); $quote_items = array();
			foreach ( $participants as $n => $person ) $quote_people[] = array( 'id' => $n + 1, 'ticket_type_code' => $person['ticket_type_code'], 'options_json' => wp_json_encode( $person['options'] ) );
			foreach ( $selection['items'] as $item ) $quote_items[] = array( 'ticket_type_code' => $item['code'], 'unit_price_cents' => $item['unit_price_cents'] );
			$quote_totals = MI_Payment_People::quote_totals( array( 'order_options_json' => wp_json_encode( $order_options ) ), $quote_people, $quote_items );
			$economic_summary = self::riepilogo_economico( $event, $selection['total_cents'] + $options_total, $status, count( $participants ), $quote_totals );
			// Una caparra nulla non deve creare un'attesa di pagamento impossibile da soddisfare.
			if ( 'PENDING_PAYMENT' === $status && (int) $economic_summary['initial_due_cents'] < 1 ) $status = 'CONFIRMED';
			$now = current_time( 'mysql', true );
			if ( ! $allow_unpublished && 'OPEN' !== self::registration_time_state( $event ) ) {
				$wpdb->query( 'ROLLBACK' );
				return new WP_Error( 'mi_registration_closed', 'Le iscrizioni sono state chiuse. Aggiorna la pagina.', array( 'status' => 409 ) );
			}
			$expires_at = self::registration_expiry( $event, $status, $now );
			if ( $expires_at && $expires_at <= $now ) {
				$wpdb->query( 'ROLLBACK' );
				return new WP_Error( 'mi_payment_deadline_passed', 'Il termine per il pagamento è trascorso: non è più possibile iscriversi online a questo evento. Contatta la segreteria.', array( 'status' => 409 ) );
			}
			$order_code = self::generate_order_code( $event_id, $event['title'] );
			$revision = (array) ( $event['revision'] ?? array() );
			$accepted_at = current_time( 'mysql', true );
			$snapshot = self::build_order_snapshot( $event, $selection, $participants, $order_options, $buyer, $economic_summary, $status, $accepted_at, $marketing_accepted, $special_requests );
			$snapshot['request_hash'] = self::registration_request_hash( $payload );
			if ( 'WAITLISTED' === $status ) $snapshot['waitlist_accepted'] = true === ( $payload['waitlist_accepted'] ?? false );
			if ( ! empty( $event['marketing_enabled'] ) ) {
				$snapshot['consents']['marketing']['group_choice'] = $marketing_accepted ? 'YES' : 'UNSELECTED';
				if ( $marketing_accepted ) MI_Group_Contacts::record( absint( $event['activity_id'] ?? get_post_meta( $event_id, '_mi_activity_id', true ) ), $buyer, $event['title'], $accepted_at );
			}
			$snapshot_json = wp_json_encode( $snapshot );
			if ( false === $snapshot_json ) throw new RuntimeException( 'Istantanea ordine non serializzabile.' );
			if ( strlen( $snapshot_json ) > 45000 ) {
				if ( false === $wpdb->query( 'ROLLBACK' ) ) throw new RuntimeException( 'Annullamento non riuscito.' );
				return new WP_Error( 'mi_snapshot_too_large', 'I dati dell’iscrizione superano la dimensione consentita. Contatta la segreteria indicando il nome dell’evento.', array( 'status' => 422 ) );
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
			if ( ! self::append_registration_event( $registration_id, 'CREATED', '', $status, sanitize_key( $audit_actor ), array( 'expires_at' => $expires_at ) ) ) {
				throw new RuntimeException( 'Evento di audit non salvato.' );
			}
			$email_items = array_merge( $selection['items'], $order_options );
			if ( in_array( $status, array( 'CONFIRMED', 'PENDING_PAYMENT' ), true ) && $economic_summary['total_cents'] > 0 && in_array( $economic_summary['mode'], array( 'FULL_PAYMENT', 'DEPOSIT_BALANCE' ), true ) ) {
				$deadline_registration = array( 'event_id' => $event_id, 'economic_mode' => $economic_summary['mode'], 'status' => $status, 'payment_deadline_at' => $expires_at, 'snapshot_json' => $snapshot_json );
				$event['confirmation_deadline_utc'] = MI_Payment_Deadline::next_utc( $deadline_registration, $economic_summary['total_cents'], $economic_summary['initial_due_cents'] );
				$event['next_payment_deadline'] = MI_Payment_Deadline::display( $event['confirmation_deadline_utc'] );
			}
			$email_values = MI_Modello_Email::valori_ordine( $event, $order_code, 'CONFIRMED' === $status ? 'Confermata' : ( 'PENDING_PAYMENT' === $status ? 'Da pagare' : ( 'TRAVEL_PENDING' === $status ? 'In attesa di passaggio' : 'Lista d’attesa' ) ), $selection['quantity'], $buyer['first_name'] . ' ' . $buyer['last_name'], $economic_summary, $email_items, $buyer['first_name'] );
			$email_values['_participant_management'] = $participant_management;
			if ( $participant_management ) $email_values['_confirmation_names'] = implode( ', ', array_column( $participant_management, 'name' ) );
			$email_values['_confirmation_requested'] = in_array( $status, array( 'CONFIRMED', 'PENDING_PAYMENT' ), true );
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
		} catch ( Throwable $error ) {
			if ( $transaction_started ) $wpdb->query( 'ROLLBACK' );
			return new WP_Error( $error instanceof InvalidArgumentException ? 'mi_registration_conflict' : 'mi_storage_error', $error instanceof InvalidArgumentException ? $error->getMessage() : 'Non è stato possibile completare l’iscrizione.', array( 'status' => $error instanceof InvalidArgumentException ? 409 : 500 ) );
		} finally {
			if ( $owns_event_lease && class_exists( 'MI_Event_Deletion' ) ) MI_Event_Deletion::release( $event_id );
		}
		// Da qui la registrazione è già confermata: gli effetti esterni si recuperano
		// dalla coda persistente e non devono trasformare il commit in un errore per l'utente.
		if ( class_exists( 'MI_Web_Push' ) ) {
			try { MI_Web_Push::schedule_registration( $registration_id, $event_id ); } catch ( Throwable $ignored ) {}
		}
		try {
			if ( MI_Spedizione_Email::email_da_spedire( $email_status ) || MI_Spedizione_Email::email_da_spedire( $secretariat_status ) ) self::schedule_email_safely();
		} catch ( Throwable $error ) {
			error_log( 'MI_REGISTRATION_POST_COMMIT_EMAIL_RETRY' );
		}
		if ( ! empty( $event['travel']['enabled'] ) ) {
			try { MI_Travel::maintain( $event_id ); } catch ( Throwable $error ) { error_log( 'MI_TRAVEL_POST_COMMIT_RETRY' ); }
		}
		$workspace_status = 'PENDING';
		try { $workspace_status = self::accoda_sincronizzazione_workspace( $registration_id, 'PENDING' ); } catch ( Throwable $error ) { error_log( 'MI_REGISTRATION_POST_COMMIT_WORKSPACE_RETRY' ); }
		return array( 'order_code' => $order_code, 'status' => $status, 'workspace_status' => $workspace_status, 'economic_summary' => $economic_summary, 'replayed' => false );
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
			$invalid_first = ! $first_name || mb_strlen( $first_name ) > 80;
			if ( $invalid_first || ! $last_name || mb_strlen( $last_name ) > 80 ) {
				return new WP_Error( 'mi_participant_invalid', sprintf( 'Partecipante %d: inserisci il %s (massimo 80 caratteri).', $participant_position + 1, $invalid_first ? 'nome' : 'cognome' ), array( 'status' => 400, 'participant_index' => $participant_position, 'field' => $invalid_first ? 'first_name' : 'last_name' ) );
			}
			$requires_extra_data = 'ALL' === $extra_scope || 0 === $participant_position;
			$validation_fields = array_map( static function ( $field ) use ( $requires_extra_data ) {
				$field['required'] = $requires_extra_data && ! empty( $field['required'] );
				return $field;
			}, $fields );
			$answers = $requires_extra_data || $has_extra_data ? MI_Field_Schema::validate_answers( $raw_fields, $validation_fields, $participant_position ) : array();
			if ( is_wp_error( $answers ) ) {
				return $answers;
			}
			$options = self::validate_options( $raw_options, $option_definitions, 'TICKET', $participant_position );
			if ( is_wp_error( $options ) ) {
				return $options;
			}
			$accommodation_count = count( array_filter( $options, static function ( $option ) {
				return 0 === strpos( (string) ( $option['code'] ?? '' ), 'alloggio-' ) && ! empty( $option['quantity'] );
			} ) );
			if ( $accommodation_count > 1 ) {
				return new WP_Error( 'mi_accommodation_multiple', 'Scegli un solo tipo di alloggio per partecipante.', array( 'status' => 400 ) );
			}
			$no_accommodation = true === ( $raw['no_accommodation'] ?? false ) || '1' === (string) ( $raw['no_accommodation'] ?? '' );
			$participants[] = array( 'ticket_type_code' => $ticket_type_code, 'ticket_index' => $ticket_index, 'first_name' => $first_name, 'last_name' => $last_name, 'fields' => $answers, 'options' => $options, 'no_accommodation' => $no_accommodation );
		}
		if ( array_sum( $remaining ) !== 0 ) {
			return new WP_Error( 'mi_participant_ticket_invalid', 'Associazione tra partecipanti e tipologie incompleta.', array( 'status' => 400 ) );
		}
		return $participants;
	}

	/** Verifica condivisa per le nuove iscrizioni e le modifiche ai servizi confermate. */
	public static function validate_options( $raw, $definitions, $scope, $participant_position = null ) {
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
			$context = array( 'status' => 400 );
			$prefix = '';
			if ( null !== $participant_position ) {
				$context['participant_index'] = $participant_position;
				$context['option'] = $code;
				$prefix = sprintf( 'Partecipante %d, %s: ', $participant_position + 1, $allowed[$code]['name'] ?? 'servizi' );
			}
			if ( isset( $seen_codes[$code] ) ) return new WP_Error( 'mi_option_duplicate', $prefix . 'Servizio ripetuto nella richiesta.', $context );
			$seen_codes[$code] = true;
			if ( ! isset( $allowed[ $code ] ) ) {
				return new WP_Error( 'mi_option_invalid', $prefix . 'Opzione non valida.', $context );
			}
			if ( ( is_int( $raw_quantity ) && $raw_quantity < 0 ) || ( ! is_int( $raw_quantity ) && ! ( is_string( $raw_quantity ) && preg_match( '/^\d+$/', $raw_quantity ) ) ) ) {
				return new WP_Error( 'mi_option_quantity_invalid', $prefix . 'Quantità opzione non valida.', $context );
			}
			$quantity = absint( $raw_quantity );
			if ( $quantity > absint( $allowed[ $code ]['max_quantity'] ?? 1 ) ) {
				return new WP_Error( 'mi_option_limit', $prefix . 'Quantità opzione superiore al limite.', $context );
			}
			if ( $quantity ) {
				$group = MI_Option_Rules::choice_group( $allowed[$code] );
				if ( $group && isset( $choice_groups[$group] ) ) return new WP_Error( 'mi_option_alternative', $prefix . 'Scegli una sola voce per il gruppo ' . $group . '.', $context );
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
		$deadline = self::trim_datetime_input( $event['payment_deadline_at'] ?? '' );
		if ( '' === $deadline ) return null;
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $deadline ) ) return false;
		$timezone = function_exists( 'wp_timezone' ) ? wp_timezone() : new DateTimeZone( 'UTC' );
		$local = DateTimeImmutable::createFromFormat( 'Y-m-d\\TH:i', $deadline, $timezone );
		$errors = DateTimeImmutable::getLastErrors();
		if ( ! $local || ( is_array( $errors ) && ( $errors['warning_count'] || $errors['error_count'] ) ) ) return false;
		return $local->setTimezone( new DateTimeZone( 'UTC' ) )->getTimestamp();
	}

	private static function registration_request_hash( $payload, $include_payment_choice = false ) {
		$canonical = static function ( $value ) use ( &$canonical ) {
			if ( ! is_array( $value ) ) return $value;
			if ( $value && array_keys( $value ) !== range( 0, count( $value ) - 1 ) ) ksort( $value, SORT_STRING );
			return array_map( $canonical, $value );
		};
		$data = array();
		$keys = array( 'tickets', 'participants', 'travel_booking', 'buyer', 'order_options', 'special_requests', 'privacy_accepted', 'marketing_accepted' );
		// La scelta di pagamento è una preferenza del retry: non cambia i dati
		// dell’iscrizione e non deve produrre un ordine duplicato.
		if ( $include_payment_choice && array_key_exists( 'payment_choice', $payload ) ) $keys[] = 'payment_choice';
		foreach ( $keys as $key ) {
			$data[$key] = $payload[$key] ?? ( in_array( $key, array( 'privacy_accepted', 'marketing_accepted' ), true ) ? false : ( 'special_requests' === $key ? '' : array() ) );
		}
		return hash( 'sha256', wp_json_encode( $canonical( $data ) ) );
	}

	private static function check_replay_payload( $existing, $payload ) {
		$snapshot = json_decode( (string) ( $existing['snapshot_json'] ?? '' ), true );
		$hash = (string) ( $snapshot['request_hash'] ?? '' );
		if ( '' === $hash ) return new WP_Error( 'mi_idempotency_legacy', 'Questa richiesta risulta già registrata, ma non è possibile verificare automaticamente i dati originari. Contatta la segreteria prima di creare un\'altra iscrizione.', array( 'status' => 409 ) );
		$accepted_hashes = array( self::registration_request_hash( $payload ), self::registration_request_hash( $payload, true ) );
		$choice = strtoupper( sanitize_key( (string) ( $payload['payment_choice'] ?? '' ) ) );
		if ( in_array( $choice, array( 'PAY_NOW', 'PAY_LATER' ), true ) ) {
			$alternate_payload = $payload;
			$alternate_payload['payment_choice'] = 'PAY_NOW' === $choice ? 'PAY_LATER' : 'PAY_NOW';
			$accepted_hashes[] = self::registration_request_hash( $alternate_payload, true );
		}
		foreach ( array_unique( $accepted_hashes ) as $accepted_hash ) if ( hash_equals( $hash, $accepted_hash ) ) return null;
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

	private static function validate_buyer( $raw ) {
		if ( ! is_array( $raw ) ) return new WP_Error( 'mi_buyer_invalid', 'Controlla le informazioni di contatto.', array( 'status' => 400 ) );
		$buyer = array(
			'first_name' => sanitize_text_field( $raw['first_name'] ?? '' ),
			'last_name'  => sanitize_text_field( $raw['last_name'] ?? '' ),
			'email'      => sanitize_email( $raw['email'] ?? '' ),
			'phone'      => MI_Field_Schema::normalize_phone( $raw['phone'] ?? '' ),
		);
		$invalid = array(
			'first_name' => ! $buyer['first_name'] || mb_strlen( $buyer['first_name'] ) > 80,
			'last_name' => ! $buyer['last_name'] || mb_strlen( $buyer['last_name'] ) > 80,
			'email' => ! empty( $raw['email'] ) && ! is_email( $buyer['email'] ),
			'phone' => ! preg_match( '/^\+[1-9][0-9().\s-]{6,30}$/', $buyer['phone'] ),
		);
		$labels = array( 'first_name' => 'nome', 'last_name' => 'cognome', 'email' => 'email', 'phone' => 'telefono' );
		foreach ( $invalid as $key => $failed ) {
			if ( $failed ) return new WP_Error( 'mi_buyer_invalid', 'Partecipante 1 (referente): controlla il campo ' . $labels[$key] . '.', array( 'status' => 400, 'participant_index' => 0, 'field' => $key ) );
		}
		return $buyer;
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

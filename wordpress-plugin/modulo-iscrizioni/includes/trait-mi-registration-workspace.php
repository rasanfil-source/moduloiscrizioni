<?php

defined( 'ABSPATH' ) || exit;

/** Methods retain the scope of the hosting class. */
trait MI_Registration_Workspace {
	public static function sync_workspace( $registration_id, $force = false ) {
		if ( class_exists( 'MI_Event_Deletion' ) ) { $lease = MI_Event_Deletion::enter( MI_Event_Deletion::registration_event( $registration_id ) ); if ( is_wp_error( $lease ) ) return 'PENDING'; }
		global $wpdb;
		$registration_id = absint( $registration_id );
		$registrations_table = $wpdb->prefix . 'mi_registrations';
		$registration = self::repository()->registration( $registration_id );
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
		$items = self::repository()->workspace_items( $registration_id );
		if ( $wpdb->last_error ) return 'PENDING';
		$rows = self::repository()->workspace_people( $registration_id );
		if ( $wpdb->last_error ) return 'PENDING';
		$all_payments = self::repository()->workspace_payments( $registration_id );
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
		$attendance_rows = self::repository()->attendance_events( $registration_id );
		if ( $wpdb->last_error ) return 'PENDING';
		foreach ( $attendance_rows as $entry ) { $detail = json_decode( $entry['detail_json'], true ); if ( isset( $detail['participant_id'], $detail['attendance'] ) ) $attendance[(int) $detail['participant_id']] = $detail['attendance']; }
		// Una modifica durante la lettura combinerebbe revisioni diverse nello stesso contenuto.
		$read_revision = self::repository()->workspace_revision( $registration_id );
		if ( null === $read_revision || (string) $read_revision !== (string) $registration['workspace_revision'] ) return 'PENDING';
		$event_revision = self::repository()->management_revision( $registration['event_id'] );
		if ( $wpdb->last_error ) return 'PENDING';
		$rooms = self::repository()->rooms( $registration['event_id'] );
		if ( $wpdb->last_error ) return 'PENDING';
		$current_event_revision = self::repository()->management_revision( $registration['event_id'] );
		if ( $wpdb->last_error || (string) $current_event_revision !== (string) $event_revision ) return 'PENDING';
		$participants = array_map(
			static function ( $row ) use ( $individual_by_id, $individual_summary, $attendance, $registration, &$travel_rows ) {
				$fields = json_decode( (string) $row['extra_json'], true );
				$options = json_decode( (string) $row['options_json'], true );
				$economic = $individual_by_id[(int) $row['id']] ?? array();
				return array(
					'ticket_type_code' => $row['ticket_type_code'],
					'ticket_index' => (int) $row['ticket_index'],
					'first_name' => $row['first_name'],
					'last_name'  => $row['last_name'],
					'fields'     => array_merge( is_array( $fields ) ? $fields : array(), array_merge( array( 'room' => (string) $row['room_code'] ), class_exists( 'MI_Travel' ) ? MI_Travel::projection_fields( $row['id'], $registration['event_id'], $travel_rows ) : array() ), isset( $attendance[(int) $row['id']] ) ? array( 'attendance' => $attendance[(int) $row['id']] ) : array() ),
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
		if ( class_exists( 'MI_Event_Workspace_Sync' ) ) MI_Event_Workspace_Sync::recover_pending();
		$now = current_time( 'mysql', true );
		if ( class_exists( 'MI_Event_Projection' ) && class_exists( 'MI_Sheet_Open' ) ) {
		// L'aggiornamento dell'evento comprende tutte le iscrizioni e le relative operazioni pendenti.
			$cursor = absint( get_option( 'mi_workspace_pending_event_cursor', 0 ) );
			$events = (array) self::repository()->pending_events_after( $now, $cursor );
			if ( count( $events ) < 10 ) {
				$remaining = 10 - count( $events );
				$events = array_merge( $events, (array) self::repository()->pending_events_through( $now, $cursor, $remaining ) );
			}
			foreach ( $events as $event_id ) MI_Sheet_Open::enqueue( (int) $event_id );
			// Ruota tra gli eventi pendenti: un gruppo bloccato non occupa sempre i primi posti.
			if ( $events ) update_option( 'mi_workspace_pending_event_cursor', (int) end( $events ), false );
			return;
		}
		$ids = self::repository()->pending_registrations( $now );
		$started = microtime( true );
		foreach ( $ids as $registration_id ) {
			if ( microtime( true ) - $started > 20 ) break;
			try { self::sync_workspace_safely( (int) $registration_id ); }
			finally { if ( class_exists( 'MI_Event_Deletion' ) ) MI_Event_Deletion::release( MI_Event_Deletion::registration_event( $registration_id ) ); }
		}
	}

	public static function sincronizza_iscrizione_workspace( $registration_id ) {
		return self::sync_workspace_safely( absint( $registration_id ) );
	}

	public static function accoda_iscrizione_workspace( $registration_id ) {
		if ( class_exists( 'MI_Event_Deletion' ) ) { $lease = MI_Event_Deletion::enter( MI_Event_Deletion::registration_event( $registration_id ) ); if ( is_wp_error( $lease ) ) return $lease; }
		$registration_id = absint( $registration_id );
		$current_status = self::repository()->workspace_status( $registration_id );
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
			MI_Sheet_Open::enqueue( (int) self::repository()->event_id( $registration_id ) );
			return 'PENDING';
		}
		if ( $registration_id ) self::schedule_workspace_registration( $registration_id, time() );
		if ( class_exists( 'MI_Sheet_Open' ) ) {
			global $wpdb;
			MI_Sheet_Open::enqueue( (int) self::repository()->event_id( $registration_id ) );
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
		if ( ! wp_schedule_single_event( $when, 'mi_sync_workspace_registration', $args ) && ! wp_next_scheduled( 'mi_sync_workspace_registration', $args ) ) {
			error_log( 'MI_CRON_SCHEDULE_FAILED hook=mi_sync_workspace_registration' );
		}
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
				$next_attempt = self::repository()->next_attempt( $registration_id );
			$delay = $next_attempt ? max( 1, strtotime( $next_attempt . ' UTC' ) - time() ) : 30;
			self::schedule_workspace_registration( $registration_id, time() + $delay );
		}
		return $result;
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
		if ( $saved && class_exists( 'MI_Booking_Update_Email' ) ) MI_Booking_Update_Email::enqueue( (int) $registration_id, $event_type, (int) $wpdb->insert_id, $detail );
		return $saved;
	}
}

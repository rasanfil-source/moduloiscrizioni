<?php

defined( 'ABSPATH' ) || exit;

/** Workspace event projection and retry lifecycle, kept outside the portal router. */
final class MI_Event_Workspace_Sync {
	public static function queue( $event_id ) {
		$event_id = absint( $event_id );
		update_post_meta( $event_id, '_mi_workspace_event_pending', wp_generate_uuid4() );
		update_post_meta( $event_id, '_mi_workspace_event_attempts', 0 );
		delete_post_meta( $event_id, '_mi_workspace_event_error' );
		self::schedule( $event_id, 30 );
	}

	public static function schedule( $event_id, $delay ) {
		$args = array( absint( $event_id ) );
		if ( ! wp_next_scheduled( 'mi_sync_workspace_event', $args ) ) {
			if ( ! wp_schedule_single_event( time() + $delay, 'mi_sync_workspace_event', $args ) && ! wp_next_scheduled( 'mi_sync_workspace_event', $args ) ) {
				error_log( 'MI_CRON_SCHEDULE_FAILED hook=mi_sync_workspace_event' );
				return false;
			}
		}
	}

	/** Riprende anche eventi pubblicati senza iscrizioni dopo un richiamo consumato. */
	public static function recover_pending() {
		global $wpdb;
		$lock = 'mi_event_recovery_' . md5( DB_NAME . ':' . $wpdb->prefix );
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 0)', $lock ) ) ) return;
		try {
			$scan = get_option( 'mi_workspace_event_recovery', array() );
			$after = absint( $scan['after'] ?? 0 );
			$ceiling = absint( $scan['ceiling'] ?? 0 );
			$base = " FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON m.post_id=p.ID
			 WHERE p.post_type=%s AND p.post_status='publish' AND m.meta_key='_mi_workspace_event_pending' AND m.meta_value<>''";
			if ( ! $ceiling || $after >= $ceiling ) {
				$after = 0;
				$ceiling = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(p.ID)' . $base, MI_Event_Post_Type::EVENT_TYPE ) );
				if ( $wpdb->last_error ) { error_log( 'MI_CRON_EVENT_RECOVERY_READ_FAILED' ); return; }
			}
			if ( ! $ceiling ) return;
			$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT p.ID' . $base . ' AND p.ID>%d AND p.ID<=%d ORDER BY p.ID LIMIT 10', MI_Event_Post_Type::EVENT_TYPE, $after, $ceiling ) );
			if ( $wpdb->last_error ) { error_log( 'MI_CRON_EVENT_RECOVERY_READ_FAILED' ); return; }
			foreach ( $ids as $id ) {
				$id = (int) $id;
				if ( wp_next_scheduled( 'mi_sync_workspace_event', array( $id ) ) ) continue;
				$attempts = absint( get_post_meta( $id, '_mi_workspace_event_attempts', true ) );
				self::schedule( $id, min( 3600, 30 * ( 2 ** min( $attempts, 7 ) ) ) );
			}
			$next = count( $ids ) === 10 && (int) end( $ids ) < $ceiling
				? array( 'after' => (int) end( $ids ), 'ceiling' => $ceiling )
				: array( 'after' => 0, 'ceiling' => 0 );
			if ( $next !== $scan ) update_option( 'mi_workspace_event_recovery', $next, false );
		} finally {
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
		}
	}

	public static function sync_queued( $event_id ) {
		$event_id = absint( $event_id );
		$token = (string) get_post_meta( $event_id, '_mi_workspace_event_pending', true );
		if ( ! $token || 'publish' !== get_post_status( $event_id ) ) {
			return;
		}

		// Legge la configurazione corrente, accorpando i salvataggi ravvicinati.
		$result = self::prepare( $event_id, 'PUBBLICATO' );
		if ( $token !== (string) get_post_meta( $event_id, '_mi_workspace_event_pending', true ) ) {
			self::schedule( $event_id, 30 );
			return;
		}
		if ( ! is_wp_error( $result ) ) {
			delete_post_meta( $event_id, '_mi_workspace_event_pending', $token );
			delete_post_meta( $event_id, '_mi_workspace_event_error' );
			delete_post_meta( $event_id, '_mi_workspace_event_attempts' );
			MI_Sheet_Open::enqueue( $event_id );
			return;
		}

		$attempts = 1 + absint( get_post_meta( $event_id, '_mi_workspace_event_attempts', true ) );
		update_post_meta( $event_id, '_mi_workspace_event_attempts', $attempts );
		update_post_meta( $event_id, '_mi_workspace_event_error', sanitize_text_field( $result->get_error_message() ) );
		self::schedule( $event_id, min( 3600, 30 * ( 2 ** min( $attempts, 7 ) ) ) );
	}

	public static function prepare( $event_id, $state ) {
		$event_id = absint( $event_id );
		if ( class_exists( 'MI_Event_Deletion' ) && MI_Event_Deletion::has_lease( $event_id ) ) {
			return new WP_Error( 'mi_event_busy', 'Sincronizzazione da riprovare al termine della modifica.' );
		}
		try {
			if ( class_exists( 'MI_Event_Deletion' ) ) {
				$lease = MI_Event_Deletion::enter( $event_id );
				if ( is_wp_error( $lease ) ) {
					return $lease;
				}
			}

			$event = get_post( $event_id );
			if ( ! $event || MI_Event_Post_Type::EVENT_TYPE !== $event->post_type ) {
				return new WP_Error( 'mi_evento_non_valido', 'Evento non valido.' );
			}
			$manager = self::resolve_manager( $event_id, false );
			$registration_url = MI_Shortcode::url_iscrizione( $event_id );
			$has_balance = 'DEPOSIT_BALANCE' === get_post_meta( $event_id, '_mi_economic_mode', true );
			$balance_url = $has_balance ? add_query_arg( array( 'mi_status' => 'balance', 'evento' => $event_id ), home_url( '/' ) ) : '';

			// La preparazione del payload è protetta dal tombstone, senza mantenere
			// il blocco mentre si attende la risposta remota di Google.
			$request = MI_Event_Projection::request_payload( $event_id );
		} catch ( Throwable $error ) {
			return new WP_Error( 'mi_proiezione_evento', $error->getMessage() );
		} finally {
			if ( class_exists( 'MI_Event_Deletion' ) ) {
				MI_Event_Deletion::release( $event_id );
			}
		}

		$result = MI_Workspace_Client::request( 'PROIETTA_EVENTO', $request['payload'] );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$sheet_id = sanitize_text_field( (string) ( $result['id_foglio'] ?? '' ) );
		$owned = class_exists( 'MI_Event_Deletion' ) && ! MI_Event_Deletion::has_lease( $event_id );
		try {
			if ( class_exists( 'MI_Event_Deletion' ) ) {
				$lease = MI_Event_Deletion::enter( $event_id );
				if ( is_wp_error( $lease ) ) {
					return $lease;
				}
			}
			try {
				$after = MI_Event_Projection::snapshot( $event_id );
			} catch ( Throwable $error ) {
				return new WP_Error( 'mi_proiezione_evento', $error->getMessage() );
			}
			if ( $after['generation'] !== $request['snapshot']['generation'] || $after['fingerprint'] !== $request['snapshot']['fingerprint'] || (string) get_post_meta( $event_id, '_mi_operational_sheet_id', true ) !== $request['payload']['sheet_id'] ) {
				return new WP_Error( 'mi_projection_changed', 'Evento o foglio modificato durante la preparazione. Riprova.' );
			}

			$sheet_url = esc_url_raw( (string) ( $result['url_foglio'] ?? '' ) );
			if ( ! preg_match( '~^https://docs\.google\.com/spreadsheets/d/([A-Za-z0-9_-]{20,})(?:/|$)~D', $sheet_url, $sheet_match ) || ! hash_equals( $sheet_id, $sheet_match[1] ) ) {
				return new WP_Error( 'mi_foglio_non_valido', 'Workspace non ha restituito un collegamento al foglio valido.' );
			}
			if ( '' !== $request['payload']['sheet_id'] && $request['payload']['sheet_id'] !== $sheet_id ) {
				return new WP_Error( 'mi_foglio_non_valido', 'Workspace ha risposto per un altro foglio.' );
			}

			update_post_meta( $event_id, '_mi_operational_sheet_id', $sheet_id );
			update_post_meta( $event_id, '_mi_operational_sheet_url', $sheet_url );
			update_post_meta( $event_id, '_mi_registration_url', esc_url_raw( $registration_url ) );
			if ( $balance_url ) {
				update_post_meta( $event_id, '_mi_balance_url', esc_url_raw( $balance_url ) );
			} else {
				delete_post_meta( $event_id, '_mi_balance_url' );
			}
			update_post_meta( $event_id, '_mi_outputs_prepared_at', current_time( 'mysql', true ) );
			delete_post_meta( $event_id, '_mi_sheet_missing' );
			delete_post_meta( $event_id, '_mi_sheet_unavailable' );
			if ( $manager ) {
				update_post_meta( $event_id, '_mi_manager_user_id', $manager->ID );
			} else {
				delete_post_meta( $event_id, '_mi_manager_user_id' );
			}
			// Certifica la proiezione anche a zero iscrizioni, prima del primo Apri.
			MI_Sheet_Open::enqueue( $event_id );
			return $result;
		} finally {
			if ( $owned ) MI_Event_Deletion::release( $event_id );
		}
	}

	/** Individua un solo gestore responsabile senza ampliare l'accesso ai dati. */
	public static function resolve_manager( $event_id, $required ) {
		$event_id = absint( $event_id );
		$stored_id = absint( get_post_meta( $event_id, '_mi_manager_user_id', true ) );
		$candidates = array();
		if ( $stored_id ) {
			$candidates[] = $stored_id;
		}
		$author_id = absint( get_post_field( 'post_author', $event_id ) );
		if ( $author_id ) {
			$candidates[] = $author_id;
		}
		$manager_roles = array( 'mi_group_manager', 'mi_assigned_event_manager' );
		$users = get_users( array( 'role__in' => $manager_roles, 'fields' => array( 'ID', 'user_email', 'roles' ) ) );
		foreach ( $users as $user ) {
			if ( ! MI_Access::is_suspended( $user->ID ) && MI_Access::can_access_event( $event_id, $user->ID ) ) {
				$candidates[] = $user->ID;
			}
		}
		$candidates = array_values( array_unique( array_filter( array_map( 'absint', $candidates ) ) ) );
		$valid = array();
		foreach ( $candidates as $user_id ) {
			$user = get_user_by( 'id', $user_id );
			if ( ! $user || ! is_email( $user->user_email ) || MI_Access::is_suspended( $user_id ) || ! MI_Access::can_access_event( $event_id, $user_id ) ) {
				continue;
			}
			if ( ! array_intersect( $manager_roles, (array) $user->roles ) ) {
				continue;
			}
			$valid[ $user_id ] = $user;
		}
		if ( $stored_id && isset( $valid[ $stored_id ] ) ) {
			return $valid[ $stored_id ];
		}
		if ( $author_id && isset( $valid[ $author_id ] ) ) {
			return $valid[ $author_id ];
		}
		if ( 1 === count( $valid ) ) {
			return reset( $valid );
		}
		if ( ! $required ) {
			return null;
		}
		return new WP_Error( 'mi_gestore_evento_ambiguo', $valid ? 'Al gruppo risultano assegnati più gestori. Indica un solo responsabile prima di pubblicare.' : 'Assegna al gruppo un gestore con un indirizzo email valido prima di pubblicare.' );
	}
}

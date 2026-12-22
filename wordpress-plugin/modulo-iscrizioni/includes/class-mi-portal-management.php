<?php
defined( 'ABSPATH' ) || exit;
require_once __DIR__ . '/class-mi-portal-repository.php';

/** Unico accesso operativo: autorizzazioni WordPress, dati correnti MySQL. */
final class MI_Portal_Management {
	public static function boot() { add_action( 'wp_ajax_mi_portal_management', array( __CLASS__, 'ajax' ) ); }
	public static function allowed() { return is_user_logged_in() && ! MI_Access::is_suspended() && ( current_user_can( 'manage_options' ) || ( current_user_can( 'mi_portal_access' ) && current_user_can( 'mi_manage_events' ) ) ); }
	public static function url( $event_id = 0, $order = '' ) { return add_query_arg( array( 'mi_portal_view' => 'management', 'mi_portal_event' => absint( $event_id ), 'mi_order' => $order ), MI_Portal::url() ); }
	public static function ajax() {
		$repo = MI_Portal_Repository::current();
		nocache_headers();
		if ( ! self::allowed() ) wp_send_json_error( array( 'message' => 'Accesso non consentito alla gestione delle iscrizioni.' ), 403 );
		if ( ! check_ajax_referer( 'mi_portal_management', 'nonce', false ) ) wp_send_json_error( array( 'code' => 'mi_session_expired', 'message' => 'Sessione scaduta. Ricarica il portale.' ), 403 );
		$operation = sanitize_key( wp_unslash( $_POST['operation'] ?? '' ) );
		if ( 'all_people' === $operation ) {
			$period = 'past' === ( $_POST['period'] ?? '' ) ? 'past' : 'current'; $ids = array();
			foreach ( get_posts( array( 'post_type' => MI_Event_Post_Type::EVENT_TYPE, 'post_status' => array( 'publish', 'private' ), 'numberposts' => -1 ) ) as $candidate ) {
				if ( ! MI_Access::can_access_event( (int) $candidate->ID ) ) continue;
				$past = get_post_meta( $candidate->ID, '_mi_event_archived_at', true ) || MI_Portal::event_dates_past( $candidate->ID );
				if ( $past === ( 'past' === $period ) ) $ids[] = (int) $candidate->ID;
			}
			$result = MI_Management_Service::all_people( $ids, sanitize_text_field( wp_unslash( $_POST['query'] ?? '' ) ), absint( $_POST['offset'] ?? 0 ), '1' === ( $_POST['include_closed'] ?? '' ), strtoupper( sanitize_text_field( wp_unslash( $_POST['status'] ?? '' ) ) ), sanitize_key( wp_unslash( $_POST['sort'] ?? 'created_at' ) ) );
			if ( is_wp_error( $result ) ) wp_send_json_error( array( 'message' => $result->get_error_message() ), 400 );
			wp_send_json_success( $result );
		}
		if ( 'annual_report' === $operation ) {
			$report_group = absint( $_POST['group_id'] ?? 0 );
			if ( ! $report_group || ! MI_Access::can_access_activity( $report_group ) || '1' !== get_post_meta( $report_group, '_mi_annual_attendance_report', true ) ) wp_send_json_error( array( 'message' => 'Rapporto presenze non attivo o gruppo non accessibile.' ), 403 );
			try { list( $from, $to ) = MI_Attendance_Report::group_period( $report_group ); } catch ( InvalidArgumentException $e ) { wp_send_json_error( array( 'message' => $e->getMessage() ), 400 ); }
			$result = MI_Attendance_Report::read( $report_group, (int) substr( $from, 0, 4 ), absint( $_POST['minimum'] ?? 1 ), $from, $to );
			if ( is_wp_error( $result ) ) wp_send_json_error( array( 'message' => $result->get_error_message() ), 400 );
			wp_send_json_success( $result );
		}
		$event_id = absint( $_POST['event_id'] ?? 0 );
		if ( ! $event_id || ! MI_Access::can_access_event( $event_id ) ) wp_send_json_error( array( 'message' => 'Evento non accessibile.' ), 403 );
		if ( 'room_diagnostics' === $operation ) {
			require_once __DIR__ . '/class-mi-room-diagnostics.php';
			try { $report = MI_Room_Diagnostics::read( $event_id ); }
			catch ( Throwable $error ) { wp_send_json_error( array( 'message' => 'Verifica camere non disponibile. Riprova.' ), 503 ); }
			if ( is_wp_error( $report ) ) wp_send_json_error( array( 'message' => $report->get_error_message() ), 'mi_room_diagnostics_scope' === $report->get_error_code() ? 403 : 409 );
			wp_send_json_success( $report );
		}
		if ( 'travel_crews' === $operation ) {
			if ( ! class_exists( 'MI_Travel' ) || ! MI_Travel::config( $event_id )['enabled'] ) wp_send_json_error( array( 'message' => 'Passaggi auto non attivi per questo evento.' ), 400 );
			if ( ! class_exists( 'MI_Travel_Crews', false ) ) require_once __DIR__ . '/class-mi-travel-crews.php';
			try { $board = MI_Travel_Crews::management_board( $event_id ); }
			catch ( Throwable $error ) { wp_send_json_error( array( 'message' => 'Equipaggi non disponibili. Riprova tra poco.' ), 503 ); }
			if ( is_wp_error( $board ) ) wp_send_json_error( array( 'message' => $board->get_error_message() ), 503 );
			wp_send_json_success( $board );
		}
		if ( 'travel_move' === $operation ) {
			if ( ! class_exists( 'MI_Travel_Crews', false ) ) require_once __DIR__ . '/class-mi-travel-crews.php';
			$result = MI_Travel_Crews::save_crews( $event_id, json_decode( wp_unslash( $_POST['data'] ?? 'null' ), true ), sanitize_text_field( wp_unslash( $_POST['version'] ?? '' ) ), sanitize_text_field( wp_unslash( $_POST['request_id'] ?? '' ) ), json_decode( wp_unslash( $_POST['seat_increases'] ?? '[]' ), true ) );
			if ( is_wp_error( $result ) ) { $data = $result->get_error_data(); wp_send_json_error( array( 'message' => $result->get_error_message() ), (int) ( $data['status'] ?? 503 ) ); }
			wp_send_json_success( $result );
		}
		if ( 'travel_crew_action' === $operation ) {
			if ( ! class_exists( 'MI_Travel' ) || ! MI_Travel::config( $event_id )['enabled'] ) wp_send_json_error( array( 'message' => 'I passaggi auto non sono attivi per questo evento.' ), 409 );
			$id = absint( $_POST['participant_id'] ?? 0 );
			$registration_id = absint( $_POST['registration_id'] ?? 0 );
			$person = $repo->participant_status( $id, $registration_id, $event_id );
			if ( $repo->failed() || ! $person ) wp_send_json_error( array( 'message' => 'Partecipante non accessibile.' ), 403 );
			if ( 'cancel' === sanitize_key( $_POST['crew_action'] ?? '' ) ) {
				$result = MI_Registration_Service::cancel_participant( $id, 'WP#' . get_current_user_id() . ' · ' . wp_get_current_user()->display_name );
				if ( ! is_wp_error( $result ) ) {
					$message = 'Partecipazione annullata.';
					if ( in_array( $person['economic_mode'] ?? '', array( 'FULL_PAYMENT', 'DEPOSIT_BALANCE' ), true ) ) $message .= ' Controlla Pagamenti per eventuali rimborsi da registrare.';
					$result = array( 'message' => $message );
				}
			} elseif ( 'correct_origin' === sanitize_key( $_POST['crew_action'] ?? '' ) ) {
				if ( ! class_exists( 'MI_Travel_Crews', false ) ) require_once __DIR__ . '/class-mi-travel-crews.php';
				$result = MI_Travel_Crews::correct_origin( $event_id, $id, $registration_id, sanitize_text_field( wp_unslash( $_POST['version'] ?? '' ) ), sanitize_text_field( wp_unslash( $_POST['origin'] ?? '' ) ), sanitize_key( $_POST['email_choice'] ?? '' ) );
			} elseif ( 'own' === sanitize_key( $_POST['crew_action'] ?? '' ) ) {
				$details = array(
					'confirm_release' => '1' === ( $_POST['confirm_release'] ?? '' ) ? '1' : '',
					'expected_state' => strtoupper( sanitize_key( wp_unslash( $_POST['expected_state'] ?? '' ) ) ),
					'driver_id' => absint( $_POST['driver_id'] ?? 0 ),
					'expected_companion_id' => absint( $_POST['expected_companion_id'] ?? 0 ),
					'offer_expires_at' => sanitize_text_field( wp_unslash( $_POST['offer_expires_at'] ?? '' ) ),
				);
				$result = MI_Travel::management_mode( $id, $event_id, $registration_id, 'own', $details );
				if ( ! is_wp_error( $result ) ) $result = array( 'message' => 'Passaggio annullato. La partecipazione resta attiva.' );
			} else wp_send_json_error( array( 'message' => 'Azione non valida.' ), 400 );
			if ( is_wp_error( $result ) ) wp_send_json_error( array( 'message' => $result->get_error_message() ), 409 );
			wp_send_json_success( $result );
		}
		if ( 'open_sheet' === $operation ) {
			$result = MI_Sheet_Open::step( $event_id, sanitize_text_field( wp_unslash( $_POST['token'] ?? '' ) ) );
			if ( is_wp_error( $result ) ) wp_send_json_error( array( 'message' => $result->get_error_message() ), 400 );
			wp_send_json_success( $result );
		}
		if ( in_array( $operation, array( 'summary', 'list_page', 'summary_panel' ), true ) ) {
			$panel = sanitize_key( wp_unslash( $_POST['panel'] ?? '' ) );
			if ( 'summary_panel' === $operation && ! in_array( $panel, array( 'rooms', 'attendance', 'offers' ), true ) ) wp_send_json_error( array( 'message' => 'Pannello non disponibile.' ), 400 );
			$context = json_decode( wp_unslash( $_POST['context'] ?? '{}' ), true );
			$result = 'list_page' === $operation ? MI_Management_Service::page( $event_id, $context, absint( $_POST['offset'] ?? 0 ), absint( $_POST['limit'] ?? 30 ) ) : null;
			$read_token = null;
			if ( null === $result ) $result = MI_Management_Service::summary( $event_id, null, null, $read_token );
			if ( ! is_wp_error( $result ) && isset( $result['rooms'] ) ) $result['rooms_version'] = hash( 'sha256', wp_json_encode( $result['rooms'] ) );
			if ( ! is_wp_error( $result ) ) {
				if ( 'list_page' === $operation && ! isset( $result['rows'] ) ) $result = MI_Management_List::page( $result, $context, absint( $_POST['offset'] ?? 0 ), absint( $_POST['limit'] ?? 30 ) );
				elseif ( 'summary_panel' === $operation ) $result = MI_Management_List::panel( $result, $panel );
				elseif ( 'summary' === $operation ) {
					$model = $result;
					$result = MI_Management_List::overview( $model );
					if ( class_exists( 'MI_Travel' ) && MI_Travel::config( $event_id )['enabled'] ) {
						try { $result['travel_overview'] = MI_Travel::management_overview( $event_id ); }
						catch ( Throwable $error ) { $result['travel_overview'] = null; }
					}
					$result['attendance_availability'] = MI_Management_Service::attendance_availability( $event_id );
					$sort = $_POST['first_sort'] ?? '';
					if ( $read_token && in_array( $sort, array( 'name', 'created_at' ), true ) ) {
						if ( ! empty( $result['attendance_availability']['available'] ) ) $sort = 'name';
						$result = self::with_first_page( $event_id, $result, $model, $sort, $read_token );
					}
				}
			}
		} elseif ( in_array( $operation, array( 'accommodation_preview', 'change_accommodation' ), true ) ) {
			$result = MI_Management_Service::change_accommodation( $event_id, json_decode( wp_unslash( $_POST['data'] ?? 'null' ), true ), 'change_accommodation' === $operation ? sanitize_text_field( wp_unslash( $_POST['preview_version'] ?? '' ) ) : null, 'wp_' . get_current_user_id() . '_' . sanitize_text_field( wp_unslash( $_POST['request_id'] ?? '' ) ) );
		} elseif ( in_array( $operation, array( 'event_room_save', 'event_room_delete' ), true ) ) {
			$result = MI_Management_Service::save_event_room( $event_id, 'event_room_save' === $operation ? 'room_save' : 'room_delete', json_decode( wp_unslash( $_POST['data'] ?? 'null' ), true ), sanitize_text_field( wp_unslash( $_POST['version'] ?? '' ) ), 'wp_' . get_current_user_id() . '_' . sanitize_text_field( wp_unslash( $_POST['request_id'] ?? '' ) ) );
		} elseif ( 'attendance_bulk' === $operation ) {
			$result = MI_Management_Service::save_attendance_bulk( $event_id, json_decode( wp_unslash( $_POST['data'] ?? 'null' ), true ), 'wp_' . get_current_user_id() . '_' . sanitize_text_field( wp_unslash( $_POST['request_id'] ?? '' ) ) );
		} elseif ( 'identity_preview' === $operation ) {
			try { $result = MI_Attendance_Report::target( $event_id, sanitize_text_field( wp_unslash( $_POST['target_order'] ?? '' ) ), absint( $_POST['target_number'] ?? 0 ) ); }
			catch ( Throwable $error ) { wp_send_json_error( array( 'message' => $error->getMessage() ), 400 ); }
		} elseif ( 'sheet_changes' === $operation ) {
			$result = MI_Workspace_Client::request( 'LEGGI_MODIFICHE_FOGLIO', array( 'event_id' => (string) $event_id, 'sheet_id' => (string) get_post_meta( $event_id, '_mi_operational_sheet_id', true ), 'direct_projection' => true ) );
		} elseif ( in_array( $operation, array( 'sheet_save', 'room_swap', 'room_assign' ), true ) ) {
			$changes = json_decode( wp_unslash( $_POST['data'] ?? 'null' ), true );
			$request_id = 'wp_' . get_current_user_id() . '_' . sanitize_text_field( wp_unslash( $_POST['request_id'] ?? '' ) );
			$result = MI_Management_Service::save_sheet( $event_id, $changes, $request_id, 'room_assign' === $operation ? 'ROOM_ASSIGN' : ( 'room_swap' === $operation ? 'ROOM_SWAP' : 'SHEET_SYNC' ) );
			if ( ! is_wp_error( $result ) && ! empty( $result['saved'] ) && ! empty( $result['confirmations'] ) ) {
				$ack = MI_Workspace_Client::request( 'CONFERMA_MODIFICHE_FOGLIO', array( 'event_id' => (string) $event_id, 'sheet_id' => (string) get_post_meta( $event_id, '_mi_operational_sheet_id', true ), 'direct_projection' => true, 'confirmations' => $result['confirmations'] ) );
				if ( is_wp_error( $ack ) ) { $result['ack_pending'] = true; $result['message'] .= ' Dati salvati; conferma nel foglio non completata. Riprova la stessa sincronizzazione.'; }
			}
		} else {

			$code = sanitize_text_field( wp_unslash( $_POST['order_code'] ?? '' ) );
			$row = $repo->booking_by_order( $code, $event_id );
			if ( ! $row ) wp_send_json_error( array( 'message' => 'Iscrizione non accessibile.' ), 403 );
			$payload = array( 'event_id' => (string) $event_id, 'order_code' => $row['order_code'], 'operator_label' => mb_substr( 'WP#' . get_current_user_id() . ' · ' . wp_get_current_user()->display_name, 0, 100 ) );
			if ( 'options_preview' === $operation ) {
				$result = MI_Management_Service::options_preview( (int) $row['id'], json_decode( wp_unslash( $_POST['data'] ?? '{}' ), true ), sanitize_text_field( wp_unslash( $_POST['version'] ?? '' ) ) );
			} elseif ( 'detail' === $operation ) {
				$result = MI_Management_Service::detail( (int) $row['id'] );
				if ( ! is_wp_error( $result ) && class_exists( 'MI_Travel' ) && MI_Travel::config( $event_id )['enabled'] ) {
					$result['travel_forms'] = array();
					try { $result['travel_details'] = MI_Travel::management_details( $event_id, (int) $row['id'], $result['travel_forms'] ); }
					catch ( Throwable $error ) { wp_send_json_error( array( 'message' => 'Spostamenti non disponibili. Riprova.' ), 503 ); }
					$result['travel_participant_ids'] = $repo->travel_participants( $row['id'] );
					if ( $repo->failed() ) wp_send_json_error( array( 'message' => 'Viaggi non disponibili. Riprova.' ), 503 );
				}
			} elseif ( 'travel_mode' === $operation ) {
				$result = MI_Travel::management_mode( absint( $_POST['participant_id'] ?? 0 ), $event_id, $row['id'], sanitize_key( wp_unslash( $_POST['travel_action'] ?? '' ) ), wp_unslash( $_POST ) );
				if ( ! is_wp_error( $result ) ) $result = array( 'saved' => true, 'message' => 'Trasferimento aggiornato.' );
			} elseif ( 'travel_link_replace' === $operation ) {
				$participant_id = absint( $_POST['participant_id'] ?? 0 );
				$belongs = $repo->travel_membership( $participant_id, $row['id'], $event_id );
				if ( $repo->failed() || ! $belongs ) wp_send_json_error( array( 'message' => 'Partecipante non accessibile.' ), 403 );
				$result = MI_Travel::replace_link( $participant_id );
				if ( ! is_wp_error( $result ) ) $result = array( 'ok' => true, 'message' => 'Collegamento precedente revocato. Il nuovo invio al referente è stato accodato.' );
			} elseif ( 'cancel_registration' === $operation ) {
				$result = MI_Registration_Service::cancel_registration( (int) $row['id'], 'WP#' . get_current_user_id() . ' · ' . wp_get_current_user()->display_name );
				if ( ! is_wp_error( $result ) ) $result = array( 'ok' => true, 'saved' => true, 'message' => 'Iscrizione annullata. Controlla Pagamenti per eventuali rimborsi da registrare.' );
			} elseif ( 'cancel' === $operation ) {
				$participant_id = absint( $_POST['participant_id'] ?? 0 );
				$belongs = $repo->participant_membership( $participant_id, $row['id'] );
				if ( ! $belongs ) wp_send_json_error( array( 'message' => 'Partecipante non accessibile.' ), 403 );
				$result = MI_Registration_Service::cancel_participant( $participant_id, 'WP#' . get_current_user_id() . ' · ' . wp_get_current_user()->display_name );
				if ( ! is_wp_error( $result ) ) {
					$result = array( 'ok' => true, 'saved' => true, 'message' => 'Partecipazione annullata. Controlla Pagamenti per eventuali rimborsi da registrare.' );
				}
			} elseif ( in_array( $operation, array( 'participant', 'room_save', 'room_delete', 'request_review', 'attendance', 'adjust_due', 'identity_link', 'change_options' ), true ) ) {
				$request_id = sanitize_text_field( wp_unslash( $_POST['request_id'] ?? '' ) );
				if ( ! preg_match( '/^[a-f0-9-]{36}$/i', $request_id ) ) wp_send_json_error( array( 'message' => 'Richiesta non valida.' ), 400 );
				$data = json_decode( wp_unslash( $_POST['data'] ?? '{}' ), true );
				if ( ! is_array( $data ) ) wp_send_json_error( array( 'message' => 'Dati non validi.' ), 400 );
				$payload += array( 'operation' => $operation, 'data' => $data, 'version' => sanitize_text_field( wp_unslash( $_POST['version'] ?? '' ) ), 'request_id' => 'wp_' . get_current_user_id() . '_' . $request_id, 'operator_label' => mb_substr( 'WP#' . get_current_user_id() . ' · ' . wp_get_current_user()->display_name, 0, 100 ) );
				$result = MI_Management_Service::save( (int) $row['id'], $operation, $data, $payload['version'], $payload['request_id'] );
			} else { wp_send_json_error( array( 'message' => 'Operazione non valida.' ), 400 ); }
		}
		if ( is_wp_error( $result ) ) {
			$error_data = $result->get_error_data();
			$status = is_array( $error_data ) && isset( $error_data['status'] ) ? absint( $error_data['status'] ) : 500;
			if ( $status < 400 || $status > 599 ) $status = 500;
			wp_send_json_error( array( 'message' => $result->get_error_message(), 'conflict' => 'mi_booking_conflict' === $result->get_error_code() ), $status );
		}
		$result['sheet_url'] = get_post_meta( $event_id, '_mi_operational_sheet_url', true ) ? MI_Sheet_Open::url( $event_id ) : '';
		$result['report_url'] = current_user_can( 'mi_view_registrations' ) || current_user_can( 'manage_options' ) ? MI_Portal_Payments::report_url( $event_id ) : '';
		wp_send_json_success( $result );
	}
	// La prima pagina usa lo stesso modello del riepilogo anche oltre il limite del transient.
	private static function with_first_page( $event_id, $overview, $model, $sort, $token ) {
		$context = array( 'view' => 'people', 'sort' => $sort, 'direction' => 'name' === $sort ? 'asc' : 'desc' );
		try {
			$page = MI_Management_List::page( $model, $context, 0, 30, $token );
			if ( MI_Event_Read_Cache::state( $event_id )['token'] !== $token ) {
				return new WP_Error( 'mi_management_changed', 'I dati sono cambiati durante la lettura. Riprova.', array( 'status' => 409 ) );
			}
			$overview['first_page'] = $page + array( 'context' => $context, 'version' => $token );
			return $overview;
		} catch ( Throwable $error ) {
			return new WP_Error( 'mi_management_read', $error->getMessage() );
		}
	}

	public static function render( $registration_id = 0 ) {
		if ( ! self::allowed() ) { echo '<p>Non disponi del permesso per gestire le iscrizioni.</p>'; return; }
		$event_id = absint( $_GET['mi_portal_event'] ?? 0 );
		$order = sanitize_text_field( wp_unslash( $_GET['mi_order'] ?? '' ) );
		if ( $registration_id ) {
			$row = MI_Portal_Payments::registration( $registration_id );
			if ( ! $row ) return;
			$event_id = (int) $row['event_id']; $order = $row['order_code'];
		}
		if ( ! $event_id && $order ) { $repo = MI_Portal_Repository::current(); $event_id = $repo->order_event( $order ); }
		if ( $event_id && ! MI_Access::can_access_event( $event_id ) ) { echo '<p>Evento non accessibile.</p>'; return; }
		$scope = MI_Access::event_ids();
		$query = array( 'post_type' => MI_Event_Post_Type::EVENT_TYPE, 'post_status' => array( 'publish','private' ), 'numberposts' => -1, 'orderby' => array( 'date' => 'DESC', 'ID' => 'DESC' ) );
		if ( 'ALL' !== $scope ) $query['post__in'] = $scope ?: array( 0 );
		$events = get_posts( $query );
		$periods = array();
		foreach ( $events as $event ) {
			$periods[$event->ID] = get_post_meta( $event->ID, '_mi_event_archived_at', true ) || MI_Portal::event_dates_past( $event->ID ) ? 'past' : 'current';
		}
		$period = $periods[$event_id] ?? ( 'past' === ( $_GET['mi_portal_period'] ?? '' ) ? 'past' : 'current' );
		if ( ! isset( $_GET['mi_portal_event'] ) && ! $event_id && ! $order && ! $registration_id ) {
			foreach ( $events as $event ) {
				if ( $periods[$event->ID] === $period ) { $event_id = (int) $event->ID; break; }
			}
		}
		$compact = (bool) $registration_id;
		?>
		<section class="mi-management<?php echo $compact ? ' mi-management--compact' : ''; ?>" data-mi-management
            <?php if ( $compact && isset( $periods[$event_id] ) && self::allowed() ) : ?>data-management-url="<?php echo esc_url( self::url( $event_id ) ); ?>"<?php endif; ?>
			data-crew-js="<?php echo esc_attr( MI_Assets::crew_version( 'js' ) ); ?>"
			data-crew-css="<?php echo esc_attr( MI_Assets::crew_version( 'css' ) ); ?>"
			data-endpoint="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( 'mi_portal_management' ) ); ?>" data-event="<?php echo esc_attr( $event_id ); ?>" data-order="<?php echo esc_attr( $order ); ?>">
		<?php if ( ! $compact ) : ?><h2>Gestione iscrizioni</h2><?php endif; ?>
		<div class="mi-management-event-selectors"<?php echo $compact ? ' hidden' : ''; ?>><label><select data-period-select aria-label="Eventi attivi o passati"><option value="current" <?php selected( $period, 'current' ); ?>>Eventi attivi</option><option value="past" <?php selected( $period, 'past' ); ?>>Eventi passati</option></select></label>
		<label>Evento<select data-event-select aria-label="Evento"><option value="">Tutti gli eventi</option><?php foreach ( $events as $event ) : ?><option data-period="<?php echo esc_attr( $periods[$event->ID] ); ?>" value="<?php echo esc_attr( $event->ID ); ?>" <?php selected( $event_id, $event->ID ); ?>><?php echo esc_html( $event->post_title ); ?></option><?php endforeach; ?></select></label></div>
		<div data-event-actions data-sheet-auto="<?php echo empty( $_GET['mi_sheet_sync'] ) ? '0' : '1'; ?>" hidden><div class="mi-booking-detail__actions mi-event-toolbar"><button type="button" data-refresh aria-label="Aggiorna riepilogo"><span class="mi-refresh-icon" aria-hidden="true">↻</span><span class="mi-refresh-label">Aggiorna riepilogo</span></button><button type="button" data-print>Stampa riepilogo iscritti</button><details class="mi-sheet-menu" data-sheet-menu hidden><summary class="mi-sheet-button"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true" focusable="false"><path d="M6 2h8l5 5v15H6zM14 2v6h5"/><path d="M9 11h7v8H9zM9 15h7M12.5 11v8"/></svg><span>Foglio</span><span class="mi-sheet-chevron" aria-hidden="true">▾</span></summary><div class="mi-sheet-menu__panel"><a class="mi-sheet-button" data-open-sheet hidden target="_blank" rel="noopener"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true" focusable="false"><path d="M6 2h8l5 5v15H6zM14 2v6h5"/><path d="M9 11h7v8H9zM9 15h7M12.5 11v8"/></svg><span>Apri foglio</span><span aria-hidden="true">↗</span></a><button type="button" data-sheet-sync hidden>Importa modifiche dal foglio</button></div></details></div>
		<p data-management-status role="status" aria-live="polite"></p></div><div data-management-content></div>
		<?php require dirname( __DIR__ ) . '/templates/portal-management-panels.php'; ?>
		</section>
		<?php
	}
}

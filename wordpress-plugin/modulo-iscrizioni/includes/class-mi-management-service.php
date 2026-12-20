<?php
defined( 'ABSPATH' ) || exit;
require_once __DIR__ . '/class-mi-payment-history.php';
require_once __DIR__ . '/class-mi-option-rules.php';
require_once __DIR__ . '/class-mi-payment-people.php';
require_once __DIR__ . '/class-mi-booking-search.php';
require_once __DIR__ . '/class-mi-field-schema.php';
require_once __DIR__ . '/class-mi-registration-timestamps.php';

/** MySQL conserva i dati operativi; Google riceve la loro proiezione. */
final class MI_Management_Service {
	public static function all_people( $event_ids, $query, $offset = 0, $include_closed = false, $status = '', $sort = 'created_at' ) {
		global $wpdb;
		if ( ! MI_Portal_Management::allowed() ) return new WP_Error( 'mi_scope', 'Accesso non consentito.' );
		$event_ids = array_values( array_filter( array_map( 'intval', $event_ids ), array( 'MI_Access', 'can_access_event' ) ) );
		if ( ! $event_ids ) return array( 'items' => array(), 'more' => false );
		$where = 'r.event_id IN (' . implode( ',', $event_ids ) . ')';
		$allowed_statuses = array( 'CONFIRMED', 'PENDING_PAYMENT', 'TRAVEL_PENDING', 'WAITLISTED', 'WAITLIST_OFFERED', 'CANCELLED', 'EXPIRED' );
		if ( in_array( $status, $allowed_statuses, true ) ) {
			if ( 'CANCELLED' === $status ) $where .= " AND (p.status='CANCELLED' OR r.status='CANCELLED')";
			elseif ( 'EXPIRED' === $status ) $where .= " AND (p.status='EXPIRED' OR r.status='EXPIRED')";
			else $where .= $wpdb->prepare( ' AND r.status=%s', $status );
			if ( ! in_array( $status, array( 'CANCELLED', 'EXPIRED' ), true ) ) $where .= " AND p.status='ACTIVE'";
		} elseif ( ! $include_closed ) $where .= " AND p.status='ACTIVE' AND r.status NOT IN ('CANCELLED','EXPIRED')";
		foreach ( MI_Booking_Search::words( $query ) as $word ) $where .= $wpdb->prepare( " AND (CONCAT_WS(' ',p.first_name,p.last_name,r.buyer_first_name,r.buyer_last_name,r.order_code,r.buyer_email,r.buyer_phone,IF(JSON_VALID(p.extra_json),JSON_UNQUOTE(JSON_EXTRACT(p.extra_json,'$.email')),''),IF(JSON_VALID(p.extra_json),JSON_UNQUOTE(JSON_EXTRACT(p.extra_json,'$.phone')),''),IF(JSON_VALID(p.extra_json),JSON_UNQUOTE(JSON_EXTRACT(p.extra_json,'$.participant_email')),''),IF(JSON_VALID(p.extra_json),JSON_UNQUOTE(JSON_EXTRACT(p.extra_json,'$.participant_phone')),''),IF(JSON_VALID(p.extra_json),JSON_UNQUOTE(JSON_EXTRACT(p.extra_json,'$.mobile')),'')) LIKE %s", '%' . $wpdb->esc_like( $word ) . '%' ) . MI_Booking_Search::person_phone_match( $word ) . ')';
		$order = 'name' === $sort ? 'p.last_name ASC,p.first_name ASC,r.id DESC,p.id ASC' : 'r.created_at DESC,r.id DESC,p.id ASC';
		$offset = max( 0, (int) $offset );
		$rows = $wpdb->get_results( "SELECT p.id,p.first_name,p.last_name,p.status,r.status AS booking_status,r.order_code,r.event_id,r.created_at,(SELECT COUNT(*) FROM {$wpdb->prefix}mi_participants sibling WHERE sibling.registration_id=r.id AND sibling.id<=p.id) AS number FROM {$wpdb->prefix}mi_participants p JOIN {$wpdb->prefix}mi_registrations r ON r.id=p.registration_id WHERE $where ORDER BY $order LIMIT $offset,31", ARRAY_A );
		if ( $wpdb->last_error ) return new WP_Error( 'mi_search', 'Ricerca non disponibile.' );
		$more = count( $rows ) > 30; $rows = array_slice( $rows, 0, 30 );
		foreach ( $rows as &$row ) $row['event_title'] = self::event_title( $row['event_id'] );
		return array( 'items' => $rows, 'more' => $more );
	}
	/** Il JSON contiene testo semplice; il browser lo protegge quando genera HTML. */
	private static function event_title( $event_id ) {
		return html_entity_decode( get_the_title( $event_id ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	}
	private static function decode( $value ) {
		$result = json_decode( (string) $value, true );
		return is_array( $result ) ? $result : array();
	}
	private static function check_database() {
		global $wpdb;
		if ( $wpdb->last_error ) throw new RuntimeException( 'Lettura del registro non disponibile.' );
	}
	/** Ricalcola le caparre percentuali sui totali individuali, conservando la precisione al centesimo. */
	private static function percentage_deposits( array $registration, array $position, array $deltas, $new_total ) {
		return MI_Payment_People::projected_deposits( $registration, $position, $deltas, $new_total );
	}
	private static function covered_after_change( array $registration, array $position, array $deltas, array $deposits, $paid, $initial ) {
		$covered = MI_Payment_People::covered( $position, $registration['economic_mode'] ?? '', $deltas, $deposits );
		return null === $covered ? (int) $paid >= (int) $initial : $covered;
	}
	private static function visible_special_requests( $value ) {
		$value = trim( (string) $value );
		return 'Iscrizione dimostrativa generata dal pannello amministrativo.' === $value ? '' : $value;
	}
	private static function registration( $id ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}mi_registrations WHERE id=%d", $id ), ARRAY_A );
		self::check_database();
		if ( ! $row || ! MI_Portal_Management::allowed() || ! MI_Access::can_access_event( (int) $row['event_id'] ) ) throw new InvalidArgumentException( 'Prenotazione non accessibile.' );
		return $row;
	}
	private static function definitions( $registration ) {
		$snapshot = self::decode( $registration['snapshot_json'] );
		$fields = array();
		$historical = (array) ( $snapshot['event']['participant_fields'] ?? array() );
		$current = function_exists( 'sanitize_key' ) ? array_merge( MI_Field_Schema::public_fields( MI_Field_Schema::event_configuration( $registration['event_id'] ) ), MI_Field_Schema::sanitize_custom_fields( get_post_meta( $registration['event_id'], '_mi_custom_participant_fields', true ) ) ) : array();
		$known = array_column( $historical, null, 'key' );
		foreach ( $current as $field ) if ( ! isset( $known[$field['key']] ) ) { $field['required'] = false; $historical[] = $field; }
		foreach ( $historical as $field ) {
			$key = $field['key'] ?? '';
			if ( ! preg_match( '/^[a-z][a-z0-9_-]*$/', $key ) || in_array( $key, array( 'constructor','prototype','room','camera','alloggio','first_name','last_name' ), true ) ) continue;
			$fields[$key] = array( 'key' => $key, 'label' => $field['label'] ?? $key, 'type' => $field['type'] ?? 'text', 'required' => ! empty( $field['required'] ), 'options' => (array) ( $field['options'] ?? array() ) );
			if ( isset( $field['date_rule'] ) ) $fields[$key]['date_rule'] = $field['date_rule'];
		}
		if ( '1' === get_post_meta( $registration['event_id'], '_mi_bus_assignment_enabled', true ) ) {
			if ( ! isset( $fields['pullman'] ) ) $fields['pullman'] = array( 'key' => 'pullman', 'label' => 'Assegnato al Pullmann…', 'type' => 'text', 'required' => false );
		} else unset( $fields['pullman'] );
		return $fields;
	}
	private static function rooms( $event_id ) {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT code,name,capacity FROM {$wpdb->prefix}mi_rooms WHERE event_id=%d ORDER BY code", $event_id ), ARRAY_A );
		self::check_database();
		$counts = $wpdb->get_results( $wpdb->prepare( "SELECT p.room_code,COUNT(*) AS occupied FROM {$wpdb->prefix}mi_participants p JOIN {$wpdb->prefix}mi_registrations r ON r.id=p.registration_id WHERE r.event_id=%d AND r.status NOT IN ('CANCELLED','EXPIRED') AND p.status='ACTIVE' AND p.room_code<>'' GROUP BY p.room_code", $event_id ), ARRAY_A );
		self::check_database();
		$occupied = array_column( $counts, 'occupied', 'room_code' );
		$double_configs = class_exists( 'MI_Room_Availability' ) ? MI_Room_Availability::double_configs( $event_id ) : array();
		foreach ( $rows as &$row ) {
			$row['capacity'] = (int) $row['capacity'];
			$row['occupied'] = (int) ( $occupied[$row['code']] ?? 0 );
			$row['available'] = max( 0, $row['capacity'] - $row['occupied'] );
			if ( class_exists( 'MI_Room_Availability' ) ) $row['config'] = MI_Room_Availability::room_config( $event_id, $row['code'], $double_configs );
		}
		return $rows;
	}
	private static function booking( $registration ) {
		global $wpdb;
		$attendance_rows = $wpdb->get_results( $wpdb->prepare( "SELECT detail_json,actor_label,created_at FROM {$wpdb->prefix}mi_registration_events WHERE registration_id=%d AND event_type='MANAGEMENT_attendance' ORDER BY id", $registration['id'] ), ARRAY_A );
		self::check_database(); $attendance = self::attendance_map( $attendance_rows );
		$identity_rows = $wpdb->get_results( $wpdb->prepare( "SELECT detail_json FROM {$wpdb->prefix}mi_registration_events WHERE registration_id=%d AND event_type='MANAGEMENT_identity_link' ORDER BY id", $registration['id'] ), ARRAY_A ); self::check_database();
		$identities = array(); foreach ( $identity_rows as $identity_row ) { $link = self::decode( $identity_row['detail_json'] ); $identities[(int) ( $link['participant_id'] ?? 0 )] = (int) ( $link['target_id'] ?? 0 ); }
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id,first_name,last_name,extra_json,options_json,ticket_type_code,room_code,status FROM {$wpdb->prefix}mi_participants WHERE registration_id=%d ORDER BY id", $registration['id'] ), ARRAY_A );
		self::check_database();
		$participants = array();
		foreach ( $rows as $i => $row ) {
			$fields = self::decode( $row['extra_json'] );
			foreach ( array( 'room','camera','alloggio','first_name','last_name' ) as $key ) unset( $fields[$key] );
			$participants[] = array( 'id' => (int) $row['id'], 'number' => $i + 1, 'first_name' => $row['first_name'], 'last_name' => $row['last_name'], 'status' => $row['status'], 'fields' => $fields, 'room' => $row['room_code'], 'options' => self::decode( $row['options_json'] ?? '' ), 'ticket_type' => $row['ticket_type_code'] ?? '' );
			$participants[count( $participants ) - 1]['attendance'] = $attendance[$row['id']] ?? array( 'state' => 'UNRECORDED', 'actor' => '', 'at' => '' );
			$participants[count( $participants ) - 1]['identity_target'] = $identities[$row['id']] ?? 0;
		}
		$rooms = self::rooms( (int) $registration['event_id'] );
		$review = self::request_review( $registration );
		return array( 'ok' => true, 'registration_id' => (int) $registration['id'], 'event_id' => (int) $registration['event_id'], 'order_code' => $registration['order_code'], 'status' => $registration['status'], 'payment_expiry_review_required' => 'payment_expiry_review_required' === ( $registration['workspace_last_error'] ?? '' ), 'payment_deadline_review_required' => 'payment_deadline_review_required' === ( $registration['workspace_last_error'] ?? '' ), 'buyer' => array( 'first_name' => $registration['buyer_first_name'], 'last_name' => $registration['buyer_last_name'], 'email' => $registration['buyer_email'] ?? '', 'phone' => $registration['buyer_phone'] ?? '' ), 'special_requests' => self::visible_special_requests( $registration['special_requests'] ?? '' ), 'order_options' => self::decode( $registration['order_options_json'] ?? '' ), 'workspace_status' => $registration['workspace_status'] ?? '', 'workspace_synced_at' => $registration['workspace_synced_at'] ?? '', 'offer_expires_at' => $registration['waitlist_offer_expires_at'] ?? '', 'participants' => $participants, 'accommodations' => $rooms, 'features' => array( 'rooms' => '1' === get_post_meta( (int) $registration['event_id'], '_mi_overnight_enabled', true ) ), 'request_review' => $review, 'fields' => array_values( self::definitions( $registration ) ), 'version' => hash( 'sha256', wp_json_encode( array( $registration['status'], $participants, $rooms, $review, $registration['special_requests'] ?? '', $registration['total_cents'] ?? 0, $registration['initial_due_cents'] ?? 0, $registration['order_options_json'] ?? '', $registration['workspace_revision'] ?? 0 ) ) ) );
	}
	private static function attendance_map( $rows ) {
		$map = array();
		foreach ( $rows as $row ) { $detail = self::decode( $row['detail_json'] ); if ( isset( $detail['participant_id'], $detail['attendance'] ) ) $map[(int) $detail['participant_id']] = array( 'state' => $detail['attendance'], 'actor' => $row['actor_label'], 'at' => $row['created_at'] ); }
		return $map;
	}
	private static function request_review( $registration, $row = null ) {
		global $wpdb;
		if ( null === $row ) $row = $wpdb->get_row( $wpdb->prepare( "SELECT id,detail_json,actor_label,created_at FROM {$wpdb->prefix}mi_registration_events WHERE registration_id=%d AND event_type='MANAGEMENT_request_review' ORDER BY id DESC LIMIT 1", $registration['id'] ), ARRAY_A );
		self::check_database();
		$detail = self::decode( $row['detail_json'] ?? '' );
		return array( 'id' => (int) ( $row['id'] ?? 0 ), 'reviewed' => ! empty( $detail['reviewed'] ) && hash_equals( (string) ( $detail['text_hash'] ?? '' ), hash( 'sha256', (string) ( $registration['special_requests'] ?? '' ) ) ), 'actor' => $row['actor_label'] ?? '', 'at' => $row['created_at'] ?? '' );
	}
	public static function detail( $id ) {
		try {
			$saved_registration = self::registration( $id );
			$booking = self::booking( $saved_registration );
			$booking['bus_assignment_enabled'] = '1' === get_post_meta( $booking['event_id'], '_mi_bus_assignment_enabled', true );
			$booking['room_types'] = self::room_types();
			$economic = MI_Payment_Ledger::detail( $id );
			if ( is_wp_error( $economic ) ) return $economic;
			$booking['total_cents'] = $economic['saldo']['totale'];
			$booking['paid_cents'] = $economic['saldo']['versato'];
			$booking['balance_cents'] = $economic['saldo']['residuo'];
			$booking['movements'] = $economic['saldo']['movimenti'];
			$booking['individual'] = $economic['saldo']['individual'];
			foreach ( array( 'deposit_plan', 'deposit_due', 'deposit_missing', 'deposit_covered' ) as $key ) $booking[$key] = $economic['saldo'][$key];
            global $wpdb;
			$booking['can_adjust_due'] = MI_Portal_Payments::allowed() && in_array( $saved_registration['economic_mode'], array( 'FULL_PAYMENT', 'DEPOSIT_BALANCE' ), true );
			$saved_snapshot = self::decode( $saved_registration['snapshot_json'] );
			$booking['is_free_event'] = 'ZERO' === strtoupper( (string) ( $saved_snapshot['event']['pricing_mode'] ?? get_post_meta( $booking['event_id'], '_mi_pricing_mode', true ) ) );
			$booking['can_change_options'] = MI_Portal_Payments::allowed();
			if ( $booking['is_free_event'] ) $booking['can_adjust_due'] = false;
            $booking['option_definitions'] = $saved_snapshot['event']['options'] ?? array();
			$booking['option_scope'] = $saved_snapshot['event']['participant_extra_scope'] ?? 'ONE';
			$group_id = absint( get_post_meta( $booking['event_id'], '_mi_activity_id', true ) );
			$booking['attendance_enabled'] = $group_id && '1' === get_post_meta( $group_id, '_mi_annual_attendance_report', true );
            $booking['option_changes'] = $wpdb->get_results( $wpdb->prepare( "SELECT detail_json,actor_label,created_at FROM {$wpdb->prefix}mi_registration_events WHERE registration_id=%d AND event_type='MANAGEMENT_change_options' ORDER BY id DESC", $id ), ARRAY_A ); self::check_database();
            foreach ( $booking['option_changes'] as &$option_row ) $option_row['change'] = self::decode( $option_row['detail_json'] );
            $booking['event_title'] = self::event_title( $booking['event_id'] );
			$booking['payment_url'] = ! $booking['is_free_event'] && MI_Portal_Payments::allowed() ? add_query_arg( array( 'mi_portal_view' => 'payments', 'mi_order' => $booking['order_code'] ), MI_Portal::url() ) : '';
			return $booking;
		} catch ( Throwable $error ) { return new WP_Error( 'mi_management_read', $error->getMessage() ); }
	}

	/**
	 * L'ordine cronologico semplice legge solo la pagina richiesta. Filtri
	 * avanzati e ordinamenti testuali usano il selettore condiviso a blocchi,
	 * senza dipendere dalla collation SQL o dalla disponibilità della cache.
	 */
	public static function page( $event_id, $context, $offset = 0, $limit = 30 ) {
		if ( ! MI_Portal_Management::allowed() || ! MI_Access::can_access_event( $event_id ) ) return new WP_Error( 'mi_management_scope', 'Evento non accessibile.' );
		try {
			$version = class_exists( 'MI_Event_Read_Cache' ) ? MI_Event_Read_Cache::state( $event_id )['token'] : null;
			$page = self::read_page( $event_id, $context, $offset, $limit, $version );
			if ( is_wp_error( $page ) ) return $page;
			if ( null !== $version && MI_Event_Read_Cache::state( $event_id )['token'] !== $version ) return new WP_Error( 'mi_management_changed', 'I dati sono cambiati durante la lettura. Riprova.' );
			return $page;
		} catch ( Throwable $error ) { return new WP_Error( 'mi_management_read', $error->getMessage() ); }
	}

	private static function read_page( $event_id, $context, $offset, $limit, $version ) {
		global $wpdb;
		$source_version = null;
		if ( class_exists( 'MI_Event_Read_Cache' ) ) {
			try {
				$state = array( 'token' => $version );
				$source_version = $state['token'];
				$model = MI_Event_Read_Cache::get( $event_id, $state['token'] );
				if ( is_array( $model ) ) {
					$page = MI_Management_List::page( $model, $context, $offset, $limit, $state['token'] );
					return $page;
				}
			} catch ( Throwable $error ) { return new WP_Error( 'mi_management_read', $error->getMessage() ); }
		}
		$context = is_array( $context ) ? $context : array();
		$unsupported = array( 'filter', 'deposit', 'requests', 'deadline', 'room', 'service', 'orderService' );
		$advanced = false;
		foreach ( $unsupported as $key ) {
			$value = $context[$key] ?? '';
			if ( '' !== $value && 'all' !== $value ) $advanced = true;
		}
		$individual = 'orders' !== ( $context['view'] ?? 'people' );
		$offset = max( 0, (int) $offset );
		$limit = max( 1, min( 200, (int) $limit ) );
		$where = array( $wpdb->prepare( 'r.event_id=%d', $event_id ) );
		if ( empty( $context['includeClosed'] ) && ! in_array( strtoupper( (string) ( $context['state'] ?? '' ) ), array( 'CANCELLED', 'EXPIRED' ), true ) ) {
			$where[] = "r.status NOT IN ('CANCELLED','EXPIRED')";
			if ( $individual ) $where[] = "p.status='ACTIVE'";
		}
		$state = strtoupper( sanitize_key( (string) ( $context['state'] ?? '' ) ) );
		if ( in_array( $state, array( 'CONFIRMED', 'PENDING_PAYMENT', 'TRAVEL_PENDING', 'WAITLISTED', 'WAITLIST_OFFERED', 'CANCELLED', 'EXPIRED' ), true ) ) {
			if ( $individual && 'CANCELLED' === $state ) $where[] = "(p.status='CANCELLED' OR r.status='CANCELLED')";
			elseif ( $individual && 'EXPIRED' === $state ) $where[] = "(p.status='EXPIRED' OR r.status='EXPIRED')";
			else $where[] = $wpdb->prepare( 'r.status=%s', $state );
			if ( $individual && ! in_array( $state, array( 'CANCELLED', 'EXPIRED' ), true ) ) $where[] = "p.status='ACTIVE'";
		}
		$words = MI_Booking_Search::words( $context['query'] ?? '' );
		if ( $words ) $advanced = true;
		// Il selettore normalizza gli accenti e considera gli alias dei partecipanti. Il predicato SQL
		// LIKE non restituisce necessariamente tutte le corrispondenze con ogni collation;
		// esamina blocchi limitati per confrontare nomi, alias e conteggi.
		$where_sql = implode( ' AND ', $where );
		$sort = in_array( $context['sort'] ?? '', array( 'name', 'buyer', 'code', 'room', 'created_at' ), true ) ? $context['sort'] : 'created_at';
		$direction = 'desc' === ( $context['direction'] ?? ( 'created_at' === $sort ? 'desc' : 'asc' ) ) ? 'DESC' : 'ASC';
		// L'ordinamento alfabetico, inclusi i casi di parità, precede LIMIT/OFFSET.
		if ( 'created_at' !== $sort ) $advanced = true;
		if ( $individual ) {
			$from = "{$wpdb->prefix}mi_participants p JOIN {$wpdb->prefix}mi_registrations r ON r.id=p.registration_id";
			if ( $advanced ) return self::scan_filtered_page( $event_id, $context, $offset, $limit, true, $from, $where_sql, $source_version );
			$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$from} WHERE {$where_sql}" );
			self::check_database();
			$selected = $wpdb->get_results( "SELECT p.id,r.id registration_id FROM {$from} WHERE {$where_sql} ORDER BY r.created_at {$direction},r.id {$direction},p.id ASC LIMIT {$limit} OFFSET {$offset}", ARRAY_A );
		} else {
			$from = "{$wpdb->prefix}mi_registrations r";
			if ( $advanced ) return self::scan_filtered_page( $event_id, $context, $offset, $limit, false, $from, $where_sql, $source_version );
			$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$from} WHERE {$where_sql}" );
			self::check_database();
			$selected = $wpdb->get_results( "SELECT r.id registration_id,r.order_code FROM {$from} WHERE {$where_sql} ORDER BY r.created_at {$direction},r.id {$direction} LIMIT {$limit} OFFSET {$offset}", ARRAY_A );
		}
		self::check_database();
		$registration_ids = array_values( array_unique( array_map( 'intval', array_column( $selected, 'registration_id' ) ) ) );
		$summary = self::summary( $event_id, $registration_ids );
		if ( is_wp_error( $summary ) ) return $summary;
		if ( $individual ) {
			$by_id = array_column( $summary['people'], null, 'id' );
			$summary['people'] = array_values( array_filter( array_map( static function ( $row ) use ( $by_id ) { return $by_id[(int) $row['id']] ?? null; }, $selected ) ) );
		} else {
			$by_code = array_column( $summary['items'], null, 'code' );
			$summary['items'] = array_values( array_filter( array_map( static function ( $row ) use ( $by_code ) { return $by_code[$row['order_code']] ?? null; }, $selected ) ) );
		}
		$page = MI_Management_List::page( $summary, $context, 0, $limit );
		$page['total'] = $total;
		$page['offset'] = $offset;
		$page['fingerprint'] = self::page_fingerprint( $event_id, $context, $total, $source_version );
		return $page;
	}

	private static function page_fingerprint( $event_id, array $context, $total, $source_version, array $deadline_ids = array() ) {
		if ( null === $source_version ) {
			global $wpdb;
			$state_revision = $wpdb->get_var( $wpdb->prepare( "SELECT revision FROM {$wpdb->prefix}mi_management_state WHERE event_id=%d", $event_id ) );
			self::check_database();
			$version = $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(*) total,COALESCE(MAX(id),0) max_id,COALESCE(SUM(workspace_revision),0) revisions FROM {$wpdb->prefix}mi_registrations WHERE event_id=%d", $event_id ), ARRAY_A );
			self::check_database();
			$source_version = hash( 'sha256', wp_json_encode( array( $version, (string) $state_revision ) ) );
		}
		return MI_Management_List::fingerprint( $source_version, $context, $total, $deadline_ids );
	}

	/** Applica i filtri avanzati su blocchi SQL limitati, senza caricare l'intero evento. */
	private static function scan_filtered_page( $event_id, array $context, $offset, $limit, $individual, $from, $where_sql, $source_version ) {
		global $wpdb;
		$cursor = 0; $matched = 0; $rows = array(); $chunk_size = 200; $deadline_ids = array();
		$rooms = null;
		do {
			$selected = $individual
				? $wpdb->get_results( "SELECT p.id,r.id registration_id FROM {$from} WHERE {$where_sql} AND p.id>{$cursor} ORDER BY p.id LIMIT {$chunk_size}", ARRAY_A )
				: $wpdb->get_results( "SELECT r.id registration_id,r.order_code FROM {$from} WHERE {$where_sql} AND r.id>{$cursor} ORDER BY r.id LIMIT {$chunk_size}", ARRAY_A );
			self::check_database();
			if ( ! $selected ) break;
			$registration_ids = array_values( array_unique( array_map( 'intval', array_column( $selected, 'registration_id' ) ) ) );
			if ( null === $rooms ) $rooms = self::rooms( $event_id );
			$summary = self::summary( $event_id, $registration_ids, $rooms );
			if ( is_wp_error( $summary ) ) return $summary;
			if ( $individual ) {
				$wanted = array_fill_keys( array_map( 'intval', array_column( $selected, 'id' ) ), true );
				$summary['people'] = array_values( array_filter( $summary['people'], static function ( $person ) use ( $wanted ) { return isset( $wanted[(int) $person['id']] ); } ) );
			} else {
				$wanted = array_fill_keys( array_column( $selected, 'order_code' ), true );
				$summary['items'] = array_values( array_filter( $summary['items'], static function ( $item ) use ( $wanted ) { return isset( $wanted[$item['code']] ); } ) );
			}
			$filtered = MI_Management_List::page( $summary, $context, 0, 200 );
			$matched += (int) $filtered['total'];
			if ( ! empty( $context['deadline'] ) ) $deadline_ids = array_merge( $deadline_ids, array_column( $filtered['rows'], $individual ? 'id' : 'code' ) );
			$rows = MI_Management_List::sorted_prefix( $rows, $filtered['rows'], $context, $offset + $limit );
			$cursor = (int) ( $individual ? end( $selected )['id'] : end( $selected )['registration_id'] );
		} while ( count( $selected ) === $chunk_size );
		return array( 'rows' => array_slice( $rows, $offset, $limit ), 'total' => $matched, 'offset' => $offset, 'limit' => $limit, 'fingerprint' => self::page_fingerprint( $event_id, $context, $matched, $source_version, $deadline_ids ) );
	}
	public static function summary( $event_id, $registration_ids = null, $event_rooms = null, &$read_token = null ) {
		$read_token = null;
		global $wpdb;
		if ( ! MI_Portal_Management::allowed() || ! MI_Access::can_access_event( $event_id ) ) return new WP_Error( 'mi_management_scope', 'Evento non accessibile.' );
		try {
			$cache_state = null;
			if ( null === $registration_ids && class_exists( 'MI_Event_Read_Cache' ) ) {
				$cache_state = MI_Event_Read_Cache::state( $event_id );
				$read_token = $cache_state['token'];
				$cached = MI_Event_Read_Cache::get( $event_id, $cache_state['token'] );
				if ( is_array( $cached ) ) return $cached;
			}
			$scope = '';
			if ( is_array( $registration_ids ) ) {
				$registration_ids = array_values( array_filter( array_unique( array_map( 'absint', $registration_ids ) ) ) );
				if ( ! $registration_ids ) return array( 'ok' => true, 'features' => array(), 'room_types' => array(), 'option_definitions' => array(), 'items' => array(), 'people' => array(), 'field_labels' => array(), 'rooms' => array(), 'updated_at' => gmdate( 'c' ), 'registration_url' => MI_Shortcode::url_iscrizione( $event_id ) );
				$scope = ' AND r.id IN (' . implode( ',', $registration_ids ) . ')';
			}
			$show_timestamps = MI_Registration_Timestamps::enabled( $event_id );
			$orders = $wpdb->get_results( $wpdb->prepare( "SELECT r.* FROM {$wpdb->prefix}mi_registrations r WHERE r.event_id=%d{$scope} ORDER BY r.id", $event_id ), ARRAY_A );
			self::check_database();
			$people = $wpdb->get_results( $wpdb->prepare( "SELECT p.id,p.registration_id,p.ticket_type_code,p.first_name,p.last_name,p.extra_json,p.options_json,p.room_code,p.status,p.cancelled_at,p.deposit_due_cents,t.state AS travel_state FROM {$wpdb->prefix}mi_participants p JOIN {$wpdb->prefix}mi_registrations r ON r.id=p.registration_id LEFT JOIN {$wpdb->prefix}mi_travel t ON t.participant_id=p.id AND t.event_id=r.event_id WHERE r.event_id=%d{$scope} ORDER BY p.id", $event_id ), ARRAY_A );
			self::check_database();
			$payments = $wpdb->get_results( $wpdb->prepare( "SELECT p.* FROM {$wpdb->prefix}mi_payments p JOIN {$wpdb->prefix}mi_registrations r ON r.id=p.registration_id WHERE r.event_id=%d{$scope} ORDER BY p.registration_id,p.id", $event_id ), ARRAY_A );
			self::check_database();
			$registration_items = $wpdb->get_results( $wpdb->prepare( "SELECT i.* FROM {$wpdb->prefix}mi_registration_items i JOIN {$wpdb->prefix}mi_registrations r ON r.id=i.registration_id WHERE r.event_id=%d{$scope} ORDER BY i.registration_id,i.id", $event_id ), ARRAY_A );
			self::check_database();
			$paid = array(); $payments_by_registration = array(); $items_by_registration = array();
			foreach ( $payments as $payment ) { $rid = (int) $payment['registration_id']; $payments_by_registration[$rid][] = $payment; $paid[$rid] = ( $paid[$rid] ?? 0 ) + ( 'REFUND' === $payment['transaction_kind'] ? -1 : 1 ) * (int) $payment['amount_cents']; }
			foreach ( $registration_items as $item ) $items_by_registration[(int) $item['registration_id']][] = $item;
			$review_rows = $wpdb->get_results( $wpdb->prepare( "SELECT a.* FROM {$wpdb->prefix}mi_registration_events a JOIN {$wpdb->prefix}mi_registrations r ON r.id=a.registration_id WHERE r.event_id=%d{$scope} AND a.event_type='MANAGEMENT_request_review' AND a.id=(SELECT MAX(b.id) FROM {$wpdb->prefix}mi_registration_events b WHERE b.registration_id=a.registration_id AND b.event_type='MANAGEMENT_request_review')", $event_id ), ARRAY_A );
			self::check_database(); $reviews = array_column( $review_rows, null, 'registration_id' );
			$attendance_rows = $wpdb->get_results( $wpdb->prepare( "SELECT a.detail_json,a.actor_label,a.created_at FROM {$wpdb->prefix}mi_registration_events a JOIN {$wpdb->prefix}mi_registrations r ON r.id=a.registration_id WHERE r.event_id=%d{$scope} AND a.event_type='MANAGEMENT_attendance' ORDER BY a.id", $event_id ), ARRAY_A );
            self::check_database(); $attendance = self::attendance_map( $attendance_rows );
			$grouped = array();
			foreach ( $people as $person ) $grouped[$person['registration_id']][] = $person;
			$event_rooms = null === $event_rooms ? self::rooms( $event_id ) : $event_rooms;
			$has_rooms = count( $event_rooms ) > 0;
			$requested_rooms = array();
			foreach ( $people as $person ) foreach ( self::decode( $person['options_json'] ?? '' ) as $option ) if ( isset( self::room_types()[$option['code'] ?? ''] ) && (int) ( $option['quantity'] ?? 0 ) > 0 ) $requested_rooms[(int) $person['id']] = true;
			$needs_room = static function ( $person ) use ( $requested_rooms ) { return isset( $requested_rooms[(int) $person['id']] ); };
			$items = array(); $individuals = array(); $field_labels = array();
			foreach ( (array) get_post_meta( $event_id, '_mi_custom_participant_fields', true ) as $question ) {
				if ( is_array( $question ) && ! empty( $question['key'] ) && ! empty( $question['label'] ) ) $field_labels[$question['key']] = $question['label'];
			}
			foreach ( $orders as $order ) {
				$request_review = self::request_review( $order, $reviews[$order['id']] ?? array() );
				$all_participants = $grouped[$order['id']] ?? array(); $missing = 0; $unassigned = 0;
				$buyer_matches = array_values( array_filter( $all_participants, static function ( $person ) use ( $order ) { return mb_strtolower( trim( $person['first_name'] ) ) === mb_strtolower( trim( $order['buyer_first_name'] ) ) && mb_strtolower( trim( $person['last_name'] ) ) === mb_strtolower( trim( $order['buyer_last_name'] ) ); } ) );
				$buyer_participant_id = count( $all_participants ) > 1 && 1 === count( $buyer_matches ) ? (int) $buyer_matches[0]['id'] : 0;
				$participants = array_values( array_filter( $all_participants, static function ( $person ) { return 'ACTIVE' === $person['status']; } ) );
				$first_person_id = (int) ( $all_participants[0]['id'] ?? 0 );
				$definitions = self::definitions( $order ); $snapshot = self::decode( $order['snapshot_json'] );
				foreach ( $definitions as $definition ) $field_labels[$definition['key']] = $definition['label'];
				foreach ( $participants as $i => $person ) {
					$fields = self::decode( $person['extra_json'] );
					if ( (int) $person['id'] === $first_person_id || 'ALL' === ( $snapshot['event']['participant_extra_scope'] ?? '' ) ) foreach ( $definitions as $f ) if ( $f['required'] && '' === trim( (string) ( $fields[$f['key']] ?? '' ) ) ) { $missing++; break; }
					if ( in_array( $order['status'], array( 'CONFIRMED', 'PENDING_PAYMENT' ), true ) && $needs_room( $person ) && ! $person['room_code'] ) $unassigned++;
				}
				$sum = (int) ( $paid[$order['id']] ?? 0 );
				$position = MI_Payment_Ledger::position( $order, $sum );
				$individual_position = MI_Payment_People::calculate_for_display( $order, $all_participants, $items_by_registration[(int) $order['id']] ?? array(), $payments_by_registration[(int) $order['id']] ?? array() );
				$individual_summary = MI_Payment_People::summary( $individual_position );
				$individual_economics = array_column( $individual_position['people'], null, 'id' );
				$deposit = array_intersect_key( $position, array_flip( array( 'deposit_plan', 'deposit_due', 'deposit_missing', 'deposit_covered', 'balance' ) ) );
				if ( $individual_summary['deposits_known'] ) {
					$deposit['deposit_due'] = $individual_summary['deposit_due'];
					$deposit['deposit_missing'] = $individual_summary['deposit_missing'];
					$deposit['deposit_covered'] = $position['deposit_plan'] && $individual_summary['deposit_due'] > 0 && 0 === $individual_summary['deposit_missing'];
				}
				if ( $individual_summary['totals_known'] ) $deposit['balance'] = $individual_summary['balance'];
				$deposit['paid'] = $individual_summary['totals_known'] ? $individual_summary['paid'] : $sum;
				if ( false === $individual_position['deposits_known'] ) { $deposit['deposit_due'] = null; $deposit['deposit_missing'] = null; $deposit['deposit_covered'] = false; }
				$collectible = $position['managed'] && in_array( $order['status'], array( 'CONFIRMED', 'PENDING_PAYMENT' ), true );
				foreach ( $all_participants as $number => $person ) {
					$fields = self::decode( $person['extra_json'] ); $missing_fields = array();
					if ( (int) $person['id'] === $first_person_id || 'ALL' === ( $snapshot['event']['participant_extra_scope'] ?? '' ) ) foreach ( $definitions as $f ) if ( $f['required'] && '' === trim( (string) ( $fields[$f['key']] ?? '' ) ) ) $missing_fields[] = $f['label'];
					$economic = $individual_economics[(int) $person['id']] ?? array( 'total' => 0, 'deposit' => 0, 'paid' => 0, 'balance' => 0, 'deposit_missing' => 0 );
					$person_deposit = array( 'deposit_plan' => 'DEPOSIT_BALANCE' === ( $order['economic_mode'] ?? '' ), 'deposit_due' => (int) $economic['deposit'], 'deposit_missing' => (int) $economic['deposit_missing'], 'deposit_covered' => 'DEPOSIT_BALANCE' === ( $order['economic_mode'] ?? '' ) && (int) $economic['deposit'] > 0 && (int) $economic['deposit_missing'] <= 0, 'paid' => (int) $economic['paid'], 'total' => (int) $economic['total'], 'credit' => max( 0, (int) $economic['paid'] - (int) $economic['total'] ), 'balance' => (int) $economic['balance'] );
					$person_deposit['totals_known'] = ! empty( $individual_position['quotes_known'] ) && ! empty( $individual_position['payments_known'] );
					if ( false === $individual_position['deposits_known'] ) { $person_deposit['deposit_due'] = null; $person_deposit['deposit_missing'] = null; $person_deposit['deposit_covered'] = false; $person_deposit['economics_known'] = false; }
					$participant_status = in_array( $person['status'], array( 'CANCELLED', 'EXPIRED' ), true ) ? $person['status'] : $order['status'];
					$individuals[] = $person_deposit + array( 'created_at' => $order['created_at'] ?? '', 'registration_id' => (int) $order['id'], 'economics_known' => ! empty( $individual_position['quotes_known'] ) && ! empty( $individual_position['payments_known'] ), 'payments_known' => ! empty( $individual_position['payments_known'] ), 'future_events' => self::future_events_response( $order ), 'is_buyer' => (int) $person['id'] === $buyer_participant_id, 'id' => (int) $person['id'], 'number' => $number + 1, 'attendance' => $attendance[$person['id']]['state'] ?? 'UNRECORDED', 'code' => $order['order_code'], 'last_name' => $person['last_name'] ?? '', 'first_name' => $person['first_name'] ?? '', 'name' => trim( ( $person['last_name'] ?? '' ) . ' ' . ( $person['first_name'] ?? '' ) ), 'buyer' => trim( $order['buyer_last_name'] . ' ' . $order['buyer_first_name'] ), 'email' => self::participant_contact( $fields, $definitions, 'email', $order['buyer_email'] ?? '' ), 'phone' => self::participant_contact( $fields, $definitions, 'phone', $order['buyer_phone'] ?? '' ), 'status' => $participant_status, 'travel_state' => $person['travel_state'] ?? null, 'room' => $person['room_code'], 'fields' => $fields, 'missing' => $missing_fields, 'unassigned' => $needs_room( $person ) && ! $person['room_code'], 'collectible' => $collectible && (int) $economic['balance'] > 0, 'requests' => self::visible_special_requests( $order['special_requests'] ?? '' ), 'requests_reviewed' => $request_review['reviewed'], 'offer_expires_at' => $order['waitlist_offer_expires_at'] ?? '', 'options' => self::decode( $person['options_json'] ?? '' ) );
				}
				$items[] = $deposit + array( 'partial_offer' => ! empty( $order['waitlist_partial_type'] ), 'created_at' => $order['created_at'] ?? '', 'registration_id' => (int) $order['id'], 'code' => $order['order_code'], 'name' => trim( $order['buyer_last_name'] . ' ' . $order['buyer_first_name'] ), 'status' => $order['status'], 'active' => ! in_array( $order['status'], array( 'CANCELLED','EXPIRED' ), true ), 'participants' => count( $participants ), 'total' => $individual_summary['totals_known'] ? $individual_summary['total'] : (int) $order['total_cents'], 'paid' => $individual_summary['totals_known'] ? $individual_summary['paid'] : $sum, 'balance' => $individual_summary['totals_known'] ? $individual_summary['balance'] : $position['balance'], 'collectible' => $collectible, 'missing' => $missing, 'unassigned' => $unassigned, 'requests' => self::visible_special_requests( $order['special_requests'] ?? '' ), 'requests_reviewed' => $request_review['reviewed'], 'offer_expires_at' => $order['waitlist_offer_expires_at'] ?? '', 'order_options' => self::decode( $order['order_options_json'] ?? '' ) );
			}
			$options = function_exists( 'get_post_meta' ) ? (array) get_post_meta( $event_id, '_mi_options', true ) : array();
			$mode = function_exists( 'get_post_meta' ) ? get_post_meta( $event_id, '_mi_economic_mode', true ) : '';
			$features = array( 'rooms' => $has_rooms, 'room_inventory' => 'ON_DEMAND' !== get_post_meta( $event_id, '_mi_accommodation_management', true ), 'payments' => in_array( $mode, array( 'FULL_PAYMENT', 'DEPOSIT_BALANCE' ), true ), 'deposit' => 'DEPOSIT_BALANCE' === $mode );
			foreach ( $orders as $order ) {
				$snapshot = self::decode( $order['snapshot_json'] );
				foreach ( (array) ( $snapshot['event']['options'] ?? array() ) as $option ) $options[] = $option;
				$features['payments'] = $features['payments'] || in_array( $order['economic_mode'] ?? '', array( 'FULL_PAYMENT', 'DEPOSIT_BALANCE' ), true );
				$features['deposit'] = $features['deposit'] || 'DEPOSIT_BALANCE' === ( $order['economic_mode'] ?? '' );
			}
			foreach ( $options as $option ) if ( is_array( $option ) && 0 === strpos( (string) ( $option['code'] ?? '' ), 'alloggio-' ) ) $features['rooms'] = true;
			if ( $requested_rooms ) $features['rooms'] = true;
			$room_types = array(); $known_types = self::room_types();
			foreach ( $individuals as $person ) foreach ( $person['options'] as $option ) $options[] = $option;
			foreach ( $options as $option ) if ( isset( $known_types[$option['code'] ?? ''] ) ) $room_types[$option['code']] = $known_types[$option['code']];
			$unique_options = array();
			foreach ( $options as $option ) if ( is_array( $option ) ) $unique_options[$option['code'] ?? $option['name'] ?? wp_json_encode( $option )] = $option;
			if ( $show_timestamps ) {
				$features['registration_timestamps'] = true;
				$orders_by_id = array_column( $orders, null, 'id' );
				$people_by_id = array_column( $people, null, 'id' );
				foreach ( $individuals as &$individual ) $individual += MI_Registration_Timestamps::values( $orders_by_id[$individual['registration_id']], $people_by_id[$individual['id']] );
				unset( $individual );
				foreach ( $items as &$item ) $item += MI_Registration_Timestamps::values( $orders_by_id[$item['registration_id']] );
				unset( $item );
			}
			$result = array( 'ok' => true, 'features' => $features, 'room_types' => $room_types, 'option_definitions' => array_values( $unique_options ), 'items' => $items, 'people' => $individuals, 'field_labels' => $field_labels, 'rooms' => $event_rooms, 'updated_at' => gmdate( 'c' ), 'registration_url' => MI_Shortcode::url_iscrizione( $event_id ) );
			if ( class_exists( 'MI_Room_Availability' ) ) {
				$result['room_summary'] = MI_Room_Availability::admin_summary( $event_id );
			}
			$result['payment_counts'] = self::payment_counts( $individuals );
			if ( $cache_state ) {
				if ( MI_Event_Read_Cache::state( $event_id )['token'] !== $cache_state['token'] ) return new WP_Error( 'mi_management_changed', 'I dati sono cambiati durante la lettura. Riprova.' );
				MI_Event_Read_Cache::put( $event_id, $cache_state['token'], $result );
			}
			return $result;
		} catch ( Throwable $error ) { return new WP_Error( 'mi_management_read', $error->getMessage() ); }
	}
	/** Conta le posizioni individuali attive note senza dedurre il numero di persone dallo stato dell'ordine. */
	public static function payment_counts( array $people ) {
		$result = array( 'settled' => 0, 'deposit_covered' => 0, 'unknown' => 0, 'refund_due' => 0, 'refund_people' => 0, 'refund_unknown' => 0 );
		foreach ( $people as $person ) {
			$status = strtoupper( (string) ( $person['status'] ?? '' ) );
			if ( in_array( $status, array( 'CANCELLED', 'EXPIRED' ), true ) ) {
				$paid = max( 0, (int) ( $person['paid'] ?? 0 ) );
				if ( $paid > 0 && empty( $person['payments_known'] ) ) $result['refund_unknown']++;
				elseif ( $paid > 0 ) { $result['refund_due'] += $paid; $result['refund_people']++; }
				continue;
			}
			if ( ! in_array( $status, array( 'CONFIRMED', 'PENDING_PAYMENT' ), true ) ) continue;
			if ( empty( $person['economics_known'] ) ) { $result['unknown']++; continue; }
			if ( (int) $person['balance'] <= 0 ) $result['settled']++;
			if ( ! empty( $person['deposit_covered'] ) ) $result['deposit_covered']++;
			$credit = max( 0, (int) ( $person['credit'] ?? 0 ) );
			if ( $credit > 0 ) { $result['refund_due'] += $credit; $result['refund_people']++; }
		}
		return $result;
	}
	/** Usa il contatto personale quando il modulo lo prevede; altrimenti conserva il recapito del referente. */
	private static function participant_contact( $fields, $definitions, $kind, $fallback ) {
		$aliases = 'email' === $kind ? array( 'participant_email', 'email' ) : array( 'participant_phone', 'phone', 'mobile' );
		$type = 'email' === $kind ? 'email' : 'tel';
		$present = false;
		foreach ( $aliases as $key ) if ( array_key_exists( $key, $fields ) ) { $present = true; if ( '' !== trim( (string) $fields[$key] ) ) return trim( (string) $fields[$key] ); }
		if ( $present ) return '';
		foreach ( $definitions as $definition ) {
			$key = (string) ( $definition['key'] ?? '' );
			if ( $type !== ( $definition['type'] ?? '' ) && ! in_array( $key, $aliases, true ) ) continue;
			$value = trim( (string) ( $fields[$key] ?? '' ) );
			if ( '' !== $value ) return $value;
		}
		return (string) $fallback;
	}
	/** Codici canonici generati dal modulo di creazione dell'evento. */
	public static function room_types() {
		return array(
			'alloggio-singola' => array( 'prefix' => 'S', 'name' => 'Singola', 'capacity' => 1 ),
			'alloggio-doppia-matrimoniale' => array( 'prefix' => 'DM', 'name' => 'Doppia matrimoniale', 'capacity' => 2 ),
			'alloggio-doppia-separati' => array( 'prefix' => 'DS', 'name' => 'Doppia letti separati', 'capacity' => 2 ),
			'alloggio-tripla' => array( 'prefix' => 'T', 'name' => 'Tripla', 'capacity' => 3 ),
			'alloggio-multipla' => array( 'prefix' => 'M', 'name' => 'Multipla', 'capacity' => 1, 'individual' => true ),
		);
	}
	private static function room_compatible_with_type( $type, $room ) {
		if ( ! is_array( $type ) || ! is_array( $room ) ) return false;
		$prefix = (string) ( $type['prefix'] ?? '' );
		$code = (string) ( $room['code'] ?? '' );
		$capacity = (int) ( $room['capacity'] ?? 0 );
		if ( ! $prefix ) return false;
		if ( in_array( $prefix, array( 'DM', 'DS' ), true ) && preg_match( '/^(?:D|DM|DS)[1-9][0-9]*$/D', $code ) ) {
			$cfg = (string) ( $room['config'] ?? ( preg_match( '/^(DM|DS)[1-9][0-9]*$/D', $code, $m ) ? $m[1] : '' ) );
			return 2 === $capacity && $cfg === $prefix;
		}
		if ( ! $prefix || ! preg_match( '/^' . preg_quote( $prefix, '/' ) . '[1-9][0-9]*$/D', $code ) ) return false;
		if ( ! empty( $type['individual'] ) ) return $capacity >= 1 && $capacity <= 1000;
		return $capacity === (int) ( $type['capacity'] ?? 0 );
	}
	/** Anteprima e conferma usano lo stesso piano calcolato dal server, senza prezzi forniti dal client. */
	private static function accommodation_plan( $event_id, $data, $lock = false ) {
		global $wpdb;
		if ( ! is_array( $data ) || ! is_array( $data['people'] ?? null ) || ! count( $data['people'] ) || count( $data['people'] ) > 100 || ! is_string( $data['reason'] ?? '' ) || mb_strlen( $data['reason'] ?? '' ) > 500 ) throw new InvalidArgumentException( 'Seleziona le persone. Le annotazioni facoltative possono contenere al massimo 500 caratteri.' );
		$type = self::room_types()[$data['type'] ?? ''] ?? null;
		$number = $data['number'] ?? '';
		if ( ! $type || ! is_string( $number ) || ( '' !== $number && ! preg_match( '/^[1-9][0-9]{0,5}$/', $number ) ) ) throw new InvalidArgumentException( 'Sistemazione o numero non valido.' );
		if ( 1 === $type['capacity'] && empty( $type['individual'] ) && count( $data['people'] ) > 1 && '' !== $number ) throw new InvalidArgumentException( 'Per più singole lascia il numero automatico: ciascuna persona ha un codice distinto.' );
		$grouped = array(); $seen = array();
		foreach ( $data['people'] as $person ) {
			if ( ! is_array( $person ) || ! is_string( $person['code'] ?? null ) || ! is_int( $person['number'] ?? null ) || $person['number'] < 1 ) throw new InvalidArgumentException( 'Persona non valida.' );
			$key = $person['code'] . ':' . $person['number']; if ( isset( $seen[$key] ) ) throw new InvalidArgumentException( 'Persona selezionata due volte.' );
			$seen[$key] = true; $grouped[$person['code']][] = $person['number'];
		}
		ksort( $grouped ); $rooms = self::rooms( $event_id ); $inventory = array_column( $rooms, null, 'code' ); $next = 1;
		foreach ( $rooms as $room ) if ( preg_match( '/^' . $type['prefix'] . '([1-9][0-9]*)$/', $room['code'], $match ) ) $next = max( $next, (int) $match[1] + 1 );
		$shared = '' !== $number ? $type['prefix'] . $number : $type['prefix'] . $next;
		if ( ! empty( $type['individual'] ) && count( $data['people'] ) > 1 && '' !== $number && ( ! isset( $inventory[$shared] ) || (int) $inventory[$shared]['capacity'] < 2 ) ) throw new InvalidArgumentException( 'Per assegnare più persone indica una camera multipla condivisa già presente nell’inventario, con capienza superiore a uno.' );
		$automatic_index = 0;
		$plan = array( 'reason' => sanitize_textarea_field( $data['reason'] ?? '' ), 'people' => array(), 'orders' => array(), 'new_rooms' => array() );
		$fingerprint = array( $data, $rooms ); $occupancy = array_column( $rooms, 'occupied', 'code' );
		$room_config = class_exists( 'MI_Room_Availability' ) ? MI_Room_Availability::config( $event_id ) : array( 'enforced' => false );
		$enforced_inv = ! empty( $room_config['enforced'] );
		$planned_configs = array();
		$auto_shared_room = '';
		if ( '' === $number && $enforced_inv && count( $data['people'] ) > 1 && $type['capacity'] > 1 ) {
			$need = count( $data['people'] );
			// Per una coppia in tripla o doppia cerca prima una camera esistente compatibile (in tripla anche 1/3 -> 3/3).
			foreach ( $rooms as $cand ) {
				$free = (int) $cand['capacity'] - (int) ( $occupancy[ $cand['code'] ] ?? 0 );
				if ( ! self::room_compatible_with_type( $type, $cand ) || $free < $need ) continue;
				if ( 'DM' === $type['prefix'] && (int) ( $occupancy[ $cand['code'] ] ?? 0 ) > 0 ) continue;
				if ( 'T' === $type['prefix'] && 2 === $need && 1 === (int) ( $occupancy[ $cand['code'] ] ?? 0 ) ) { $auto_shared_room = $cand['code']; break; }
				if ( '' === $auto_shared_room && 0 === (int) ( $occupancy[ $cand['code'] ] ?? 0 ) ) $auto_shared_room = $cand['code'];
			}
			if ( '' === $auto_shared_room && in_array( $type['prefix'], array( 'DM', 'DS' ), true ) ) {
				foreach ( $rooms as $cand ) {
					if ( 0 === (int) ( $occupancy[ $cand['code'] ] ?? 0 ) && 2 === (int) $cand['capacity'] && preg_match( '/^(?:D|DM|DS)[1-9][0-9]*$/D', $cand['code'] ) ) {
						$auto_shared_room = $cand['code'];
						$planned_configs[ $cand['code'] ] = $type['prefix'];
						break;
					}
				}
			}
		}
		foreach ( $grouped as $code => $numbers ) {
			sort( $numbers );
			$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}mi_registrations WHERE event_id=%d AND order_code=%s" . ( $lock ? ' FOR UPDATE' : '' ), $event_id, $code ), ARRAY_A ); self::check_database();
			if ( ! $row || ! in_array( $row['status'], array( 'CONFIRMED', 'PENDING_PAYMENT' ), true ) ) throw new InvalidArgumentException( 'Iscrizione non ammessa o non accessibile: ' . $code );
			$booking = self::booking( $row ); $snapshot = self::decode( $row['snapshot_json'] );
			$definitions = array_column( $snapshot['event']['options'] ?? array(), null, 'code' );
			$target = $definitions[$data['type']] ?? null;
			if ( ! $target || ( $target['scope'] ?? '' ) !== 'TICKET' || ! isset( $target['price_cents'] ) || (int) $target['price_cents'] < 0 ) throw new InvalidArgumentException( 'La nuova sistemazione non ha una tariffa valida nell’iscrizione ' . $code . '.' );
			$movements = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}mi_payments WHERE registration_id=%d" . ( $lock ? ' FOR UPDATE' : '' ), $row['id'] ), ARRAY_A ); self::check_database();
			$paid = 0; foreach ( $movements as $movement ) $paid += ( 'REFUND' === $movement['transaction_kind'] ? -1 : 1 ) * (int) $movement['amount_cents'];
			$fingerprint[] = array( $row, $booking['version'], $paid ); $delta = 0;
			foreach ( $numbers as $n ) {
				$person = array_column( $booking['participants'], null, 'number' )[$n] ?? null;
				if ( ! $person || 'ACTIVE' !== $person['status'] ) throw new InvalidArgumentException( 'Persona non disponibile in ' . $code );
				$room_types = self::room_types();
				$old = array_values( array_filter( $person['options'], static function ( $option ) use ( $room_types ) { return isset( $room_types[$option['code'] ?? ''] ) && (int) ( $option['quantity'] ?? 0 ) > 0; } ) );
				if ( count( $old ) !== 1 || (int) $old[0]['quantity'] !== 1 || ! isset( $old[0]['unit_price_cents'] ) ) throw new InvalidArgumentException( 'Verifica la sistemazione e la quota precedente di ' . $person['last_name'] . ' ' . $person['first_name'] . '.' );
				if ( $old[0]['code'] === $data['type'] ) throw new InvalidArgumentException( 'La sistemazione è già quella scelta. Per cambiare solo il numero usa Salva assegnazioni.' );
				$options = array_values( array_filter( $person['options'], static function ( $option ) use ( $room_types ) { return ! isset( $room_types[$option['code'] ?? ''] ); } ) );
				$options[] = array( 'code' => $data['type'], 'name' => sanitize_text_field( $target['name'] ?? $type['name'] ), 'quantity' => 1, 'unit_price_cents' => (int) $target['price_cents'] );
				$groups = array();
				foreach ( $options as $option ) {
					$group = MI_Option_Rules::choice_group( $definitions[$option['code']] ?? $option );
					if ( empty( $option['quantity'] ) || ! $group ) continue;
					if ( isset( $groups[$group] ) ) throw new InvalidArgumentException( 'Scegli una sola voce per il gruppo ' . $group . '.' );
					$groups[$group] = true;
				}
				$pricing = $snapshot['event']['pricing_mode'] ?? '';
				if ( ! in_array( $pricing, array( 'FIXED', 'CALCULATED', 'ZERO', 'NONE' ), true ) ) throw new InvalidArgumentException( 'Modalità tariffaria non disponibile per ' . $code . '. Verifica l’iscrizione prima del cambio.' );
				$change = 'ZERO' === $pricing ? 0 : (int) $target['price_cents'] - (int) $old[0]['unit_price_cents']; $delta += $change;
				if ( '' !== $number ) {
                    $new_room = $enforced_inv && in_array( $type['prefix'], array( 'DM','DS' ), true ) && isset( $inventory['D'.$number] ) ? 'D'.$number : $shared;
				} elseif ( '' !== $auto_shared_room ) {
					$new_room = $auto_shared_room;
				} elseif ( $enforced_inv && empty( $type['individual'] ) ) {
					$new_room = '';
					foreach ( $rooms as $cand ) {
						$cur_occ = (int) ( $occupancy[ $cand['code'] ] ?? 0 );
						$free    = (int) $cand['capacity'] - $cur_occ;
						$cand_eff = $cand;
						if ( isset( $planned_configs[ $cand['code'] ] ) ) $cand_eff['config'] = $planned_configs[ $cand['code'] ];
						if ( self::room_compatible_with_type( $type, $cand_eff ) && $free >= 1 && ( 'DM' !== $type['prefix'] || 0 === $cur_occ ) ) {
							$new_room = $cand['code'];
							break;
						}
					}
					if ( '' === $new_room && in_array( $type['prefix'], array( 'DM', 'DS' ), true ) ) {
						foreach ( $rooms as $cand ) {
							if ( 0 === (int) ( $occupancy[ $cand['code'] ] ?? 0 ) && 2 === (int) $cand['capacity'] && preg_match( '/^(?:D|DM|DS)[1-9][0-9]*$/D', $cand['code'] ) ) {
								$new_room = $cand['code'];
								$planned_configs[ $cand['code'] ] = $type['prefix'];
								break;
							}
						}
					}
					if ( '' === $new_room ) throw new InvalidArgumentException( 'Nessuna camera disponibile nell’inventario per la sistemazione scelta.' );
				} else {
					$new_room = $type['prefix'] . ( $next + intdiv( $automatic_index++, $type['capacity'] ) );
				}
				$valid_new_pattern = in_array( $type['prefix'], array( 'DM', 'DS' ), true ) ? '/^(?:D|DM|DS)[1-9][0-9]{0,5}$/' : '/^' . $type['prefix'] . '[1-9][0-9]{0,5}$/';
				if ( ! preg_match( $valid_new_pattern, $new_room ) ) throw new InvalidArgumentException( 'Numerazione esaurita.' );
				$inv_check_room = $inventory[ $new_room ] ?? null;
				if ( $inv_check_room && isset( $planned_configs[ $new_room ] ) ) $inv_check_room['config'] = $planned_configs[ $new_room ];
				if ( $inv_check_room && ! self::room_compatible_with_type( $type, $inv_check_room ) ) throw new InvalidArgumentException( 'Capienza o configurazione incompatibile per ' . $new_room );
				if ( $enforced_inv && ! isset( $inventory[$new_room] ) ) throw new InvalidArgumentException( 'Camera non prenotata.' );
                if ( ! isset( $inventory[$new_room] ) ) $plan['new_rooms'][$new_room] = array( 'code' => $new_room, 'name' => $new_room, 'capacity' => $type['capacity'] );
				if ( $person['room'] ) $occupancy[$person['room']] = ( $occupancy[$person['room']] ?? 0 ) - 1;
				$occupancy[$new_room] = ( $occupancy[$new_room] ?? 0 ) + 1;
				$plan['people'][] = array( 'id' => $person['id'], 'registration_id' => (int) $row['id'], 'code' => $code, 'number' => $n, 'name' => trim( $person['last_name'] . ' ' . $person['first_name'] ), 'before_type' => $old[0]['name'] ?? $old[0]['code'], 'after_type' => $type['name'], 'before_room' => $person['room'], 'after_room' => $new_room, 'before_options' => $person['options'], 'after_options' => $options, 'delta' => $change );
			}
			$total = (int) $row['total_cents'] + $delta;
			if ( $total < 0 || $total > 100000000 ) throw new InvalidArgumentException( 'Il nuovo dovuto di ' . $code . ' non è valido: verifica le rettifiche precedenti.' );
			$managed = in_array( $row['economic_mode'], array( 'FULL_PAYMENT', 'DEPOSIT_BALANCE' ), true );
			$person_deltas = array();
			foreach ( $plan['people'] as $changed_person ) if ( $changed_person['registration_id'] === (int) $row['id'] ) $person_deltas[(int) $changed_person['id']] = (int) $changed_person['delta'];
			$position = MI_Payment_People::read( $row, $movements );
			$due = 0; $refund = 0;
			foreach ( $position['people'] as $person_position ) {
				$projected_total = (int) $person_position['total'] + (int) ( $person_deltas[(int) $person_position['id']] ?? 0 );
				if ( $projected_total < 0 ) throw new InvalidArgumentException( 'Il cambio rende negativa una quota personale. Verifica prima le rettifiche del dovuto.' );
				if ( empty( $person_position['active'] ) ) continue;
				$due += max( 0, $projected_total - (int) $person_position['paid'] );
				$refund += max( 0, (int) $person_position['paid'] - $projected_total );
			}
			$individual_known = ! empty( $position['quotes_known'] ) && ! empty( $position['payments_known'] );
			$deposits = self::percentage_deposits( $row, $position, $person_deltas, $total );
			if ( null === $deposits && 'DEPOSIT_BALANCE' === $row['economic_mode'] && ! empty( $position['quotes_known'] ) ) $deposits = MI_Payment_People::retained_deposits( $position['people'], $person_deltas );
			$initial = 'FULL_PAYMENT' === $row['economic_mode'] ? $total : ( null !== $deposits ? array_sum( $deposits ) : min( (int) $row['initial_due_cents'], $total ) );
			$changes = array( 'total_cents' => $total );
			if ( $managed ) {
				$covered = self::covered_after_change( $row, $position, $person_deltas, null !== $deposits ? $deposits : array(), $paid, $initial );
				$changes += array( 'initial_due_cents' => $initial, 'balance_cents' => $total - $initial );
				$changes += MI_Payment_People::payment_deadline_changes( $row, $covered, (bool) array_filter( $person_deltas ) || $initial !== (int) $row['initial_due_cents'] );
			}
			$plan['orders'][] = array( 'id' => (int) $row['id'], 'code' => $code, 'before_total' => (int) $row['total_cents'], 'after_total' => $total, 'delta' => $delta, 'paid' => $paid, 'due' => $managed ? ( $individual_known ? $due : null ) : 0, 'refund' => $managed ? ( $individual_known ? $refund : null ) : 0, 'individual_known' => $individual_known, 'changes' => $changes, 'deposits' => null !== $deposits ? $deposits : array() );
		}
		foreach ( $occupancy as $code => $count ) if ( $count > ( $inventory[$code]['capacity'] ?? $plan['new_rooms'][$code]['capacity'] ?? 0 ) ) throw new InvalidArgumentException( 'Capienza superata per ' . $code . '. Scegli un’altra camera.' );
		$plan['room_configs'] = $planned_configs;
		if ( class_exists( 'MI_Room_Availability' ) ) {
			$moved_ids = array_map( 'intval', array_column( $plan['people'], 'id' ) );
			$snapshot  = MI_Room_Availability::snapshot( $event_id, $lock, 0, $moved_ids );
			if ( ! empty( $snapshot['config']['enforced'] ) ) {
				$new_requests = array_fill( 0, count( $plan['people'] ), sanitize_key( $data['type'] ) );
				$check = MI_Room_Availability::validate_request( $snapshot, $new_requests, true );
				if ( is_wp_error( $check ) ) throw new InvalidArgumentException( $check->get_error_message() );
			}
		}
		$stable_plan = $plan;
		foreach ( $stable_plan['orders'] as &$order_plan ) { unset( $order_plan['changes']['expires_at'], $order_plan['changes']['payment_deadline_at'] ); } unset( $order_plan );
		$plan['version'] = hash( 'sha256', wp_json_encode( array( $fingerprint, $stable_plan ) ) );
		return $plan;
	}
	public static function change_accommodation( $event_id, $data, $version = null, $request_id = '' ) {
		global $wpdb;
		if ( ! MI_Portal_Management::allowed() || ! MI_Portal_Payments::allowed() || ! MI_Access::can_access_event( $event_id ) ) return new WP_Error( 'mi_room_change_scope', 'Occorre il permesso di gestione dei pagamenti per cambiare sistemazione e dovuto.' );
		$save = null !== $version;
		if ( $save && ! preg_match( '/^wp_' . get_current_user_id() . '_[a-f0-9]{8}-[a-f0-9]{4}-[1-5][a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/i', $request_id ) ) return new WP_Error( 'mi_room_change_request', 'Identificativo non valido.' );
		if ( $save && class_exists( 'MI_Event_Deletion' ) ) { $lease = MI_Event_Deletion::enter( $event_id ); if ( is_wp_error( $lease ) ) return $lease; }
		$hash = hash( 'sha256', wp_json_encode( array( 'CHANGE_ACCOMMODATION', $event_id, $data, $version ) ) );
		try {
			if ( false === $wpdb->query( 'START TRANSACTION' ) ) throw new RuntimeException();
			if ( $save ) {
				self::lock_room_event( $event_id );
				$previous = $wpdb->get_row( $wpdb->prepare( "SELECT request_hash FROM {$wpdb->prefix}mi_management_requests WHERE request_id=%s", $request_id ), ARRAY_A ); self::check_database();
				if ( $previous ) {
					if ( ! hash_equals( $previous['request_hash'], $hash ) ) throw new InvalidArgumentException( 'Identificativo già usato con dati diversi.' );
					if ( false === $wpdb->query( 'COMMIT' ) ) throw new RuntimeException();
					return array( 'saved' => true, 'replayed' => true, 'message' => 'Cambio già registrato. Eventuali rimborsi vanno registrati separatamente.' );
				}
			}
			$plan = self::accommodation_plan( $event_id, $data, $save );
			if ( ! $save ) { $wpdb->query( 'ROLLBACK' ); return $plan; }
			if ( ! is_string( $version ) || ! hash_equals( $plan['version'], $version ) ) throw new InvalidArgumentException( 'I dati o i versamenti sono cambiati. Ricalcola l’anteprima prima di confermare.' );
            $room_before = self::room_demand( $event_id );
			foreach ( $plan['new_rooms'] as $room ) self::save_room( array( 'event_id' => $event_id, 'accommodations' => self::rooms( $event_id ) ), 'room_save', $room );
			foreach ( (array) ( $plan['room_configs'] ?? array() ) as $rc_code => $rc_cfg ) MI_Room_Availability::set_room_config( $event_id, $rc_code, $rc_cfg );
			foreach ( $plan['people'] as $person ) if ( false === $wpdb->update( $wpdb->prefix . 'mi_participants', array( 'options_json' => wp_json_encode( $person['after_options'] ), 'room_code' => $person['after_room'] ), array( 'id' => $person['id'] ) ) ) throw new RuntimeException();
			foreach ( $plan['orders'] as $order ) {
				if ( false === $wpdb->update( $wpdb->prefix . 'mi_registrations', $order['changes'], array( 'id' => $order['id'] ) ) ) throw new RuntimeException();
				foreach ( $order['deposits'] as $person_id => $deposit ) if ( false === $wpdb->update( $wpdb->prefix . 'mi_participants', array( 'deposit_due_cents' => $deposit ), array( 'id' => $person_id, 'registration_id' => $order['id'] ) ) ) throw new RuntimeException();
				MI_Registration_Service::mark_workspace_changed_locked( $order['id'] );
				$audit = array( 'request_id' => $request_id, 'reason' => $plan['reason'], 'economics' => $order, 'people' => array_values( array_filter( $plan['people'], static function ( $p ) use ( $order ) { return $p['registration_id'] === $order['id']; } ) ) );
				if ( ! MI_Registration_Service::append_registration_event( $order['id'], 'CHANGE_ACCOMMODATION', '', '', 'WP#' . get_current_user_id(), $audit ) ) throw new RuntimeException();
			}
			if ( false === $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->prefix}mi_management_state SET revision=revision+1 WHERE event_id=%d", $event_id ) ) || false === $wpdb->insert( $wpdb->prefix . 'mi_management_requests', array( 'request_id' => $request_id, 'event_id' => $event_id, 'registration_id' => 0, 'request_hash' => $hash, 'actor_id' => get_current_user_id(), 'created_at' => current_time( 'mysql', true ) ) ) ) throw new RuntimeException();
            self::verify_room_change( $event_id, $room_before );
			if ( false === $wpdb->query( 'COMMIT' ) ) throw new RuntimeException();
		} catch ( Throwable $error ) {
			$wpdb->query( 'ROLLBACK' );
			if ( $error instanceof InvalidArgumentException ) return array( 'saved' => false, 'rejected' => true, 'message' => $error->getMessage() );
			return new WP_Error( 'mi_room_change_save', 'Operazione non confermata. Riprova la stessa richiesta.' );
		}
		foreach ( $plan['orders'] as $order ) try { MI_Registration_Service::accoda_iscrizione_workspace( $order['id'] ); } catch ( Throwable $error ) { /* Persistent queue retries. */ }
		if ( class_exists( 'MI_Booking_Update_Email' ) ) try { MI_Spedizione_Email::pianifica_spedizione(); } catch ( Throwable $error ) {}
		return array( 'saved' => true, 'message' => 'Sistemazione, camera e dovuto aggiornati. Eventuali rimborsi vanno registrati separatamente.', 'orders' => $plan['orders'] );
	}
	/** Primo lock nelle transazioni di iscrizione e assegnazione delle camere. */
	private static function room_demand( $event_id ) {
        if ( ! class_exists( 'MI_Room_Availability' ) ) return array();
        wp_cache_delete( $event_id, 'post_meta' );
        $config = MI_Room_Availability::config( $event_id );
        if ( ! $config['enforced'] ) return array();
        return MI_Room_Availability::required_by_group( MI_Room_Availability::snapshot( $event_id, true ) );
    }

    private static function verify_room_change( $event_id, $before ) {
        if ( ! $before ) return;
        $after = self::room_demand( $event_id );
        $qty = MI_Room_Availability::config( $event_id )['quantities'];
        foreach ( array( 'SINGOLA', 'DOPPIA', 'TRIPLA', 'MULTIPLA_BEDS' ) as $key ) {
            if ( $after[$key] > max( $before[$key], $qty[$key] ?? 0 ) ) {
                throw new InvalidArgumentException( 'La modifica non lascia spazio per tutte le richieste già ammesse.' );
            }
        }
    }

    public static function lock_room_event( $event_id ) {
		global $wpdb;
		if ( $event_id < 1 || false === $wpdb->query( $wpdb->prepare( "INSERT INTO {$wpdb->prefix}mi_management_state (event_id) VALUES (%d) ON DUPLICATE KEY UPDATE event_id=%d", $event_id, $event_id ) ) ) throw new RuntimeException( 'Evento non disponibile per le assegnazioni.' );
	}
	/** Funzione interna alle transazioni di iscrizione; il chiamante mantiene il lock camere dell'evento. */
	public static function auto_assign_rooms_locked( $registration_id ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}mi_registrations WHERE id=%d FOR UPDATE", $registration_id ), ARRAY_A ); self::check_database();
		if ( ! $row || ! in_array( $row['status'], array( 'CONFIRMED', 'PENDING_PAYMENT' ), true ) ) return;
		$event_id = (int) $row['event_id']; $booking = self::booking( $row ); $all = $booking['participants']; $rooms = self::rooms( $event_id ); $next = array(); $assignments = array();
		$room_config = class_exists( 'MI_Room_Availability' ) ? MI_Room_Availability::config( $event_id ) : array( 'enforced' => false );
		if ( ! empty( $room_config['deferred'] ) ) return;
        $enforced    = ! empty( $room_config['enforced'] );
		foreach ( self::room_types() as $code => $type ) {
			$selected = array_values( array_filter( $all, static function ( $person ) use ( $code ) {
				return 'ACTIVE' === $person['status'] && ! $person['room'] && array_filter( $person['options'], static function ( $option ) use ( $code ) { return ( $option['code'] ?? '' ) === $code && (int) ( $option['quantity'] ?? 0 ) > 0; } );
			} ) );
			if ( ! $selected ) continue;
			$capacity = (int) $type['capacity'];
			$groups   = array();
			if ( 1 === $capacity ) {
				$groups = array_map( static function ( $person ) { return array( $person ); }, $selected );
			} elseif ( $enforced && 3 === $capacity && in_array( count( $selected ), array( 2, 3 ), true ) ) {
				$groups = array( $selected );
			} else {
				if ( count( $selected ) !== $capacity ) continue;
				$groups = array( $selected );
			}
			foreach ( $groups as $persons ) {
				$group_size = count( $persons );
				$room_code  = '';
				// Coerenza 1+2 in tripla: per una coppia in tripla cerca prima una tripla con 1 occupante (2 posti liberi), poi una tripla vuota.
				if ( $enforced && 3 === $capacity && 2 === $group_size ) {
					foreach ( $rooms as $room ) {
						if ( self::room_compatible_with_type( $type, $room ) && 1 === (int) $room['occupied'] && $room['available'] >= 2 ) {
							$room_code = $room['code'];
							break;
						}
					}
				}
				if ( ! $room_code && ( $capacity > 1 || $enforced ) ) {
					foreach ( $rooms as $room ) {
						if ( ! self::room_compatible_with_type( $type, $room ) || $room['available'] < $group_size ) continue;
						if ( 0 === (int) $room['occupied'] ) {
							$room_code = $room['code'];
							break;
						}
					}
				}
				if ( ! $room_code && $enforced && in_array( $type['prefix'], array( 'DM', 'DS' ), true ) ) {
					foreach ( array( '', 'DM' === $type['prefix'] ? 'DS' : 'DM' ) as $candidate_cfg ) {
						foreach ( $rooms as &$cand ) {
							if ( 0 === (int) $cand['occupied'] && 2 === (int) $cand['capacity'] && preg_match( '/^(?:D|DM|DS)[1-9][0-9]*$/D', $cand['code'] ) && (string) ( $cand['config'] ?? '' ) === $candidate_cfg ) {
								MI_Room_Availability::set_room_config( $event_id, $cand['code'], $type['prefix'] );
								$cand['config'] = $type['prefix'];
								$room_code = $cand['code'];
								break 2;
							}
						}
						unset( $cand );
					}
				}
				if ( ! $room_code ) {
					if ( $enforced ) {
						continue;
					}
					$prefix = $type['prefix'];
					if ( ! isset( $next[$prefix] ) ) {
						$next[$prefix] = 1;
						foreach ( $rooms as $room ) if ( preg_match( '/^' . $prefix . '([1-9][0-9]*)$/', $room['code'], $match ) ) $next[$prefix] = max( $next[$prefix], (int) $match[1] + 1 );
					}
					if ( $next[$prefix] > 999999 ) throw new RuntimeException( 'Numerazione camere esaurita.' );
					$room_code = $prefix . $next[$prefix]++;
					self::save_room( array( 'event_id' => $event_id, 'accommodations' => $rooms ), 'room_save', array( 'code' => $room_code, 'name' => $room_code, 'capacity' => $capacity ) );
					$rooms[] = array( 'code' => $room_code, 'name' => $room_code, 'capacity' => $capacity, 'occupied' => 0, 'available' => $capacity );
				}
				foreach ( $persons as $person ) {
					if ( false === $wpdb->update( $wpdb->prefix . 'mi_participants', array( 'room_code' => $room_code ), array( 'id' => $person['id'] ) ) ) throw new RuntimeException( 'Assegnazione automatica non salvata.' );
					$assignments[] = array( 'participant_id' => $person['id'], 'before' => '', 'after' => $room_code );
				}
				foreach ( $rooms as &$room ) if ( $room_code === $room['code'] ) {
					$room['occupied'] += $group_size;
					$room['available'] = max( 0, $room['capacity'] - $room['occupied'] );
					break;
				}
				unset( $room );
			}
		}
		if ( ! $assignments ) return;
		MI_Registration_Service::mark_workspace_changed_locked( $registration_id );
		if ( false === $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->prefix}mi_management_state SET revision=revision+1 WHERE event_id=%d", $event_id ) ) || ! MI_Registration_Service::append_registration_event( $registration_id, 'AUTO_ROOM_ASSIGN', '', '', 'SYSTEM', array( 'assignments' => $assignments ) ) ) throw new RuntimeException( 'Assegnazione automatica non tracciata.' );
	}
	/** L'inventario dell'evento è disponibile anche prima della prima iscrizione. */
	public static function save_event_room( $event_id, $operation, $data, $version, $request_id ) {
		global $wpdb;
		if ( ! MI_Portal_Management::allowed() || ! MI_Access::can_access_event( $event_id ) || ! in_array( $operation, array( 'room_save', 'room_delete' ), true ) || ! is_array( $data ) || ! preg_match( '/^wp_' . get_current_user_id() . '_[a-f0-9]{8}-[a-f0-9]{4}-[1-5][a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/i', $request_id ) ) return new WP_Error( 'mi_room_scope', 'Richiesta non consentita.' );
		if ( class_exists( 'MI_Event_Deletion' ) ) { $lease = MI_Event_Deletion::enter( $event_id ); if ( is_wp_error( $lease ) ) return $lease; }
		$hash = hash( 'sha256', wp_json_encode( array( 'event_room', $event_id, $operation, $data, $version ) ) );
		if ( false === $wpdb->query( 'START TRANSACTION' ) ) return new WP_Error( 'mi_room_busy', 'Registro non disponibile.' );
		try {
			if ( false === $wpdb->query( $wpdb->prepare( "INSERT INTO {$wpdb->prefix}mi_management_state (event_id) VALUES (%d) ON DUPLICATE KEY UPDATE event_id=%d", $event_id, $event_id ) ) ) throw new RuntimeException();
			$previous = $wpdb->get_row( $wpdb->prepare( "SELECT request_hash FROM {$wpdb->prefix}mi_management_requests WHERE request_id=%s", $request_id ), ARRAY_A ); self::check_database();
			if ( $previous ) {
				if ( ! hash_equals( $previous['request_hash'], $hash ) ) throw new InvalidArgumentException( 'Identificativo già utilizzato con dati diversi.' );
			} else {
				$rooms = self::rooms( $event_id );
				if ( ! hash_equals( hash( 'sha256', wp_json_encode( $rooms ) ), (string) $version ) ) throw new InvalidArgumentException( 'Le camere sono cambiate. Aggiorna il riepilogo prima di salvare.' );
				if ( isset( $data['inventory'] ) && 'room_save' === $operation ) {
                    $cfg = MI_Room_Availability::config( $event_id );
                    if ( ! $cfg['enforced'] && ! $cfg['deferred'] ) throw new InvalidArgumentException( 'Inventario non attivo.' );
                    $qty = MI_Room_Availability::sanitize_quantities( (array) $data['inventory'] );
                    $keys = MI_Room_Availability::inventory_keys( $event_id );
                    if ( ! $keys || array_diff( $keys, array_keys( $qty ) ) || array_diff( array_keys( $qty ), $keys ) ) throw new InvalidArgumentException( 'Controlla le quantità.' );
                    $saved = MI_Room_Availability::apply_inventory_change( $event_id, '1', 'PREBOOKED', 'KNOWN', $qty );
                    if ( is_wp_error( $saved ) ) throw new InvalidArgumentException( $saved->get_error_message() );
                } else {
                    self::save_room( array( 'event_id' => $event_id, 'accommodations' => $rooms ), $operation, $data );
                }
				if ( false === $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->prefix}mi_management_state SET revision=revision+1 WHERE event_id=%d", $event_id ) ) ) throw new RuntimeException();
				if ( false === $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->prefix}mi_registrations SET workspace_revision=workspace_revision+1,workspace_status='PENDING',workspace_attempts=0,workspace_next_attempt_at=NULL WHERE event_id=%d", $event_id ) ) ) throw new RuntimeException();
				if ( false === $wpdb->insert( $wpdb->prefix . 'mi_management_requests', array( 'request_id' => $request_id, 'event_id' => $event_id, 'registration_id' => 0, 'request_hash' => $hash, 'actor_id' => get_current_user_id(), 'created_at' => current_time( 'mysql', true ) ) ) ) throw new RuntimeException();
			}
			if ( false === $wpdb->query( 'COMMIT' ) ) throw new RuntimeException();
		} catch ( Throwable $error ) {
			$wpdb->query( 'ROLLBACK' );
			if ( $error instanceof InvalidArgumentException ) return array( 'saved' => false, 'rejected' => true, 'message' => $error->getMessage() );
			return new WP_Error( 'mi_room_save', 'Salvataggio non confermato. Riprova la stessa richiesta.' );
		}
		try { if ( class_exists( 'MI_Sheet_Open' ) ) MI_Sheet_Open::enqueue( $event_id ); } catch ( Throwable $error ) { /* Persistent revisions retain the change. */ }
		return array( 'saved' => true, 'replayed' => (bool) $previous, 'message' => 'Inventario camere salvato. Le prenotazioni sono in attesa di replica sul foglio.' );
	}

	/** La risposta riguarda la prenotazione e non richiede un consenso separato per partecipante. */
	public static function future_events_response( array $registration ) {
		if ( ! empty( $registration['marketing_consent_id'] ) ) return 'Sì';
		$snapshot = self::decode( $registration['snapshot_json'] ?? '' );
		if ( ! empty( $snapshot['consents']['marketing']['accepted'] ) ) return 'Sì';
		if ( array_key_exists( 'marketing_enabled', $snapshot['event'] ?? array() ) ) return ! empty( $snapshot['event']['marketing_enabled'] ) ? 'No' : 'Non richiesto';
		return 'Non rilevato';
	}
	public static function attendance_availability( $event_id ) {
		$group = absint( get_post_meta( $event_id, '_mi_activity_id', true ) );
		$enabled = $group && '1' === get_post_meta( $group, '_mi_annual_attendance_report', true );
		$raw = (string) get_post_meta( $event_id, '_mi_event_starts_at', true );
		$date = DateTimeImmutable::createFromFormat( '!Y-m-d\TH:i', $raw, wp_timezone() );
		$start = $date && $date->format( 'Y-m-d\TH:i' ) === $raw ? $date->getTimestamp() : 0;
		return array( 'enabled' => (bool) $enabled, 'starts_at' => $start, 'server_now' => time(), 'available' => $enabled && $start > 0 && time() >= $start );
	}

	public static function save_attendance_bulk( $event_id, $items, $request_id = '' ) {
		global $wpdb;
		if ( ! MI_Portal_Management::allowed() || ! MI_Access::can_access_event( $event_id ) ) return new WP_Error( 'mi_attendance_access', 'Evento non accessibile.' );
		if ( ! preg_match( '/^wp_' . get_current_user_id() . '_[a-f0-9]{8}-[a-f0-9]{4}-[1-5][a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/i', $request_id ) ) return new WP_Error( 'mi_attendance_request', 'Identificativo non valido. Ricarica e riprova.' );
		if ( ! self::attendance_availability( $event_id )['available'] ) return new WP_Error( 'mi_attendance_start', 'Le presenze si registrano dall’inizio dell’evento, per i gruppi che le richiedono.' );
		$group_id = absint( get_post_meta( $event_id, '_mi_activity_id', true ) );
		if ( ! $group_id || '1' !== get_post_meta( $group_id, '_mi_annual_attendance_report', true ) ) return new WP_Error( 'mi_attendance_disabled', 'La registrazione delle presenze non è attiva per questo gruppo.' );
		if ( ! is_array( $items ) || ! count( $items ) || count( $items ) > 500 ) return new WP_Error( 'mi_attendance_bulk', 'Seleziona da una a 500 persone.' );
		$normalized = array();
		foreach ( $items as $item ) {
			$id = absint( $item['id'] ?? 0 ); $state = sanitize_key( $item['attendance'] ?? '' );
			$state = strtoupper( $state );
			if ( ! $id || ! in_array( $state, array( 'UNRECORDED', 'PRESENT', 'ABSENT' ), true ) ) return new WP_Error( 'mi_attendance_bulk', 'Presenza non valida.' );
			$normalized[$id] = $state;
		}
		ksort( $normalized, SORT_NUMERIC );
		$hash = hash( 'sha256', wp_json_encode( array( 'attendance_bulk', absint( $event_id ), $normalized ) ) );
		$ids = implode( ',', array_map( 'absint', array_keys( $normalized ) ) );
		try {
			if ( false === $wpdb->query( 'START TRANSACTION' ) ) throw new RuntimeException( 'Registro non disponibile.' );
			self::lock_room_event( $event_id );
			$previous = $wpdb->get_row( $wpdb->prepare( "SELECT request_hash FROM {$wpdb->prefix}mi_management_requests WHERE request_id=%s", $request_id ), ARRAY_A );
			self::check_database();
			if ( $previous ) {
				if ( ! hash_equals( $previous['request_hash'], $hash ) ) throw new InvalidArgumentException( 'Identificativo già utilizzato con dati diversi.' );
				if ( false === $wpdb->query( 'COMMIT' ) ) throw new RuntimeException( 'Conferma non ricevuta.' );
				return array( 'ok' => true, 'saved' => true, 'replayed' => true, 'count' => count( $normalized ), 'message' => 'Presenze già registrate.' );
			}
			$rows = $wpdb->get_results( "SELECT p.id,p.registration_id FROM {$wpdb->prefix}mi_participants p JOIN {$wpdb->prefix}mi_registrations r ON r.id=p.registration_id WHERE p.id IN ({$ids}) AND p.status='ACTIVE' AND r.event_id=" . absint( $event_id ) . " AND r.status IN ('CONFIRMED','PENDING_PAYMENT') ORDER BY r.id,p.id FOR UPDATE", ARRAY_A );
			self::check_database();
			if ( count( $rows ) !== count( $normalized ) ) throw new RuntimeException( 'Partecipanti cambiati. Aggiorna l’elenco.' );
			foreach ( $rows as $row ) if ( ! MI_Registration_Service::append_registration_event( (int) $row['registration_id'], 'MANAGEMENT_attendance', '', '', 'WP#' . get_current_user_id(), array( 'participant_id' => (int) $row['id'], 'attendance' => $normalized[(int) $row['id']] ) ) ) throw new RuntimeException( 'Presenza non registrata.' );
			foreach ( array_unique( array_column( $rows, 'registration_id' ) ) as $registration_id ) MI_Registration_Service::mark_workspace_changed_locked( (int) $registration_id );
			if ( false === $wpdb->insert( $wpdb->prefix . 'mi_management_requests', array( 'request_id' => $request_id, 'event_id' => $event_id, 'registration_id' => 0, 'request_hash' => $hash, 'actor_id' => get_current_user_id(), 'created_at' => current_time( 'mysql', true ) ) ) ) throw new RuntimeException( 'Richiesta non registrata.' );
			if ( false === $wpdb->query( 'COMMIT' ) ) throw new RuntimeException( 'Conferma delle presenze non disponibile.' );
		} catch ( Throwable $error ) { $wpdb->query( 'ROLLBACK' ); return new WP_Error( 'mi_attendance_bulk', $error->getMessage() ); }
		foreach ( array_unique( array_column( $rows, 'registration_id' ) ) as $registration_id ) { try { MI_Registration_Service::accoda_iscrizione_workspace( (int) $registration_id ); } catch ( Throwable $error ) { /* Persistent replica queue retains the change. */ } }
		return array( 'ok' => true, 'saved' => true, 'count' => count( $rows ), 'message' => count( $rows ) . ' presenze aggiornate.' );
	}

	private static function options_plan( $locked, $booking, $data ) {
		global $wpdb;
		if ( ! in_array( $locked['status'], array( 'CONFIRMED', 'PENDING_PAYMENT' ), true ) || ! is_array( $data['options'] ?? null ) || ! is_int( $data['participant_id'] ?? null ) || ! is_string( $data['reason'] ?? null ) || mb_strlen( $data['reason'] ) > 500 ) throw new InvalidArgumentException( 'Indica servizi validi per una prenotazione ammessa. L’annotazione facoltativa può contenere al massimo 500 caratteri.' );
		$snapshot = self::decode( $locked['snapshot_json'] ); $person = null;
		if ( $data['participant_id'] ) {
			$person = array_column( $booking['participants'], null, 'id' )[$data['participant_id']] ?? null;
			if ( ! $person || 'ACTIVE' !== $person['status'] ) throw new InvalidArgumentException( 'Servizi individuali non modificabili per questa persona.' );
		}
		$room_types = self::room_types();
		$is_accommodation = static function ( $definition ) use ( $room_types ) { return isset( $room_types[$definition['code'] ?? ''] ); };
		$definitions = array_values( array_filter( (array) ( $snapshot['event']['options'] ?? array() ), static function ( $definition ) use ( $is_accommodation ) { return ! $is_accommodation( (array) $definition ); } ) );
		$accommodation_codes = array_map( static function ( $definition ) { return sanitize_key( $definition['code'] ?? '' ); }, array_filter( (array) ( $snapshot['event']['options'] ?? array() ), $is_accommodation ) );
		if ( $person ) foreach ( array_keys( $data['options'] ) as $option_code ) if ( in_array( sanitize_key( $option_code ), $accommodation_codes, true ) ) throw new InvalidArgumentException( 'Per cambiare alloggio o camera usa Cambia sistemazione.' );
		$options = MI_Registration_Service::validate_options( $data['options'], $definitions, $person ? 'TICKET' : 'ORDER' );
		if ( is_wp_error( $options ) ) throw new InvalidArgumentException( $options->get_error_message() );
		$current_options = $person ? $person['options'] : self::decode( $locked['order_options_json'] );
		if ( $person ) $options = array_merge( array_values( array_filter( $current_options, static function ( $option ) use ( $accommodation_codes ) { return in_array( sanitize_key( $option['code'] ?? '' ), $accommodation_codes, true ); } ) ), $options );
		$assignment = $person ? self::combined_assignment_plan( $locked, $booking, $person, $data, $options ) : array();
		$all_quantities = array_column( $options, 'quantity', 'code' );
		$validated = MI_Registration_Service::validate_options( $all_quantities, $snapshot['event']['options'] ?? array(), $person ? 'TICKET' : 'ORDER' );
		if ( is_wp_error( $validated ) ) throw new InvalidArgumentException( $validated->get_error_message() );
		if ( ! $person && ( isset( $data['accommodation_type'] ) || isset( $data['room'] ) || isset( $data['bus'] ) ) ) throw new InvalidArgumentException( 'Le assegnazioni richiedono una persona.' );
		$cost = static function ( $values ) { $sum = 0; foreach ( $values as $value ) $sum += (int) $value['quantity'] * (int) $value['unit_price_cents']; return $sum; };
		$free = 'ZERO' === ( $snapshot['event']['pricing_mode'] ?? '' );
		if ( $free ) foreach ( $options as &$option ) $option['unit_price_cents'] = 0;
		unset( $option );
		$delta = $free ? 0 : $cost( $options ) - $cost( $current_options );
		$total = (int) $locked['total_cents'] + $delta;
		if ( $total < 0 || $total > 100000000 ) throw new InvalidArgumentException( 'Totale non valido dopo la variazione.' );
		$history = MI_Payment_History::for_registration( $locked['id'] ); self::check_database();
		$position = MI_Payment_People::read( $locked, $history );
		$individual = $person ? ( array_column( $position['people'], null, 'id' )[$person['id']] ?? null ) : null;
		$deltas = $person ? array( $person['id'] => $delta ) : array();
		if ( ! $person ) {
			$before = MI_Payment_People::common_shares( $locked, $position['people'] );
			$after = MI_Payment_People::common_shares( array( 'order_options_json' => wp_json_encode( $options ), 'common_allocations_json' => isset( $data['allocations'] ) ? wp_json_encode( $data['allocations'] ) : ( 0 === $delta ? ( $locked['common_allocations_json'] ?? null ) : null ) ), $position['people'] );
			foreach ( $after as $person_id => $share ) $deltas[$person_id] = $share - ( $before[$person_id] ?? 0 );
		}
		$deposits = self::percentage_deposits( $locked, $position, $deltas, $total );
		foreach ( $position['people'] as $row ) if ( $row['total'] + ( $deltas[$row['id']] ?? 0 ) < 0 ) throw new InvalidArgumentException( 'La variazione rende negativa una quota personale. Controlla la ripartizione e le rettifiche.' );
		if ( null === $deposits ) $deposits = MI_Payment_People::retained_deposits( $position['people'], $deltas );
		$initial = 'FULL_PAYMENT' === $locked['economic_mode'] ? $total : ( $position['quotes_known'] ? array_sum( $deposits ) : min( (int) $locked['initial_due_cents'], $total ) );
		$paid = 0; foreach ( $history as $movement ) $paid += ( 'REFUND' === $movement['transaction_kind'] ? -1 : 1 ) * (int) $movement['amount_cents'];
		$changes = array( 'total_cents' => $total, 'initial_due_cents' => $initial, 'balance_cents' => $total - $initial );
		if ( ! $person ) $changes['common_allocations_json'] = wp_json_encode( $after );
		if ( in_array( $locked['economic_mode'], array( 'FULL_PAYMENT', 'DEPOSIT_BALANCE' ), true ) ) { $covered = self::covered_after_change( $locked, $position, $deltas, $deposits, $paid, $initial ); $changes += MI_Payment_People::payment_deadline_changes( $locked, $covered, (bool) array_filter( $deltas ) || $initial !== (int) $locked['initial_due_cents'] ); }
		return array( 'assignment' => $assignment, 'participant_id' => $person ? $person['id'] : 0, 'allocations' => ! $person ? $after : null, 'person_deltas' => $deltas, 'before_options' => $current_options, 'after_options' => $options, 'reason' => sanitize_textarea_field( $data['reason'] ), 'delta' => $delta, 'before_total' => $individual && $position['quotes_known'] ? $individual['total'] : null, 'after_total' => $individual && $position['quotes_known'] ? $individual['total'] + $delta : null, 'credit' => $individual && $position['payments_known'] && $position['quotes_known'] ? max( 0, $individual['paid'] - $individual['total'] - $delta ) : null, 'changes' => $changes, 'deposits' => $position['quotes_known'] ? $deposits : array() );
	}

	/** La composizione pura mantiene distinti il diritto al servizio e la risorsa concreta. */
	private static function combined_assignment_plan( $registration, $booking, $person, $data, &$options ) {
		if ( ! array_key_exists( 'accommodation_type', $data ) && ! array_key_exists( 'room', $data ) && ! array_key_exists( 'bus', $data ) ) return array();
		$fields = $person['fields']; $room = $person['room']; $new_room = null;
		$snapshot = self::decode( $registration['snapshot_json'] );
		$definitions = array_column( $snapshot['event']['options'] ?? array(), null, 'code' );
		$types = self::room_types();
		$old = array_values( array_filter( $person['options'], static function ( $o ) use ( $types ) { return isset( $types[$o['code']] ) && ! empty( $o['quantity'] ); } ) );
		$type_code = $data['accommodation_type'] ?? ( $old[0]['code'] ?? '' );
		if ( ! is_string( $type_code ) ) throw new InvalidArgumentException( 'Sistemazione non valida.' );
		$type = $types[$type_code] ?? null;
		if ( '' !== $type_code && ( ! $type || ! isset( $definitions[$type_code] ) || 'TICKET' !== ( $definitions[$type_code]['scope'] ?? '' ) ) ) throw new InvalidArgumentException( 'Sistemazione non disponibile per questa iscrizione.' );
		$changed_type = ( $old[0]['code'] ?? '' ) !== $type_code;
		if ( $changed_type && ! $type && class_exists( 'MI_Room_Availability' ) && MI_Room_Availability::config( $booking['event_id'] )['required'] ) throw new InvalidArgumentException( 'Alloggio obbligatorio.' );
        if ( $changed_type ) {
			$options = array_values( array_filter( $options, static function ( $o ) use ( $types ) { return ! isset( $types[$o['code']] ); } ) );
			if ( $type ) {
			$target = $definitions[$type_code];
			if ( ! isset( $target['price_cents'] ) || (int) $target['price_cents'] < 0 ) throw new InvalidArgumentException( 'Tariffa della sistemazione non valida.' );
			$options[] = array( 'code' => $type_code, 'name' => sanitize_text_field( $target['name'] ), 'quantity' => 1, 'unit_price_cents' => (int) $target['price_cents'] );
			} else {
				foreach ( $options as $option ) if ( str_starts_with( $option['code'], 'alloggio-' ) && ! empty( $option['quantity'] ) ) throw new InvalidArgumentException( 'Rimuovi prima i supplementi di pernottamento prima di togliere la sistemazione.' );
			}
		}
		if ( array_key_exists( 'room', $data ) || $changed_type ) {
			$room = $data['room'] ?? '';
			if ( ! is_string( $room ) || ( '' !== $room && ! preg_match( '/^[A-Za-z0-9_-]{1,80}$/', $room ) ) ) throw new InvalidArgumentException( 'Camera non valida.' );
			if ( $room === '__AUTO__' ) {
				if ( ! $type ) throw new InvalidArgumentException( 'Scegli prima la sistemazione.' );
				$next = 1; foreach ( $booking['accommodations'] as $existing ) if ( preg_match( '/^' . $type['prefix'] . '([1-9][0-9]*)$/', $existing['code'], $match ) ) $next = max( $next, (int) $match[1] + 1 );
				$room = $type['prefix'] . $next;
				$capacity = (int) $type['capacity'];
				if ( ! empty( $type['individual'] ) ) {
					$requested_capacity = absint( $data['capacity'] ?? 0 );
					if ( $requested_capacity ) $capacity = $requested_capacity;
					else foreach ( $booking['accommodations'] as $existing ) if ( self::room_compatible_with_type( $type, $existing ) ) { $capacity = (int) $existing['capacity']; break; }
				}
				if ( $capacity < 1 || $capacity > 1000 ) throw new InvalidArgumentException( 'La capienza della camera non è valida.' );
				$new_room = array( 'code' => $room, 'name' => $room, 'capacity' => $capacity );
			} elseif ( '' !== $room ) {
				$destination = array_column( $booking['accommodations'], null, 'code' )[$room] ?? null;
				if ( ! $destination || ( $destination['available'] < 1 && $room !== $person['room'] ) ) throw new InvalidArgumentException( 'Camera non disponibile o al completo.' );
				if ( ! $type || ! self::room_compatible_with_type( $type, $destination ) ) throw new InvalidArgumentException( 'Camera incompatibile con la sistemazione scelta.' );
			}
		}
		if ( array_key_exists( 'bus', $data ) ) {
			if ( '1' !== get_post_meta( $booking['event_id'], '_mi_bus_assignment_enabled', true ) || ! is_string( $data['bus'] ) || mb_strlen( $data['bus'] ) > 80 ) throw new InvalidArgumentException( 'Assegnazione pullman non valida.' );
			$fields['pullman'] = sanitize_text_field( $data['bus'] );
		}
		return array( 'room' => $room, 'before_room' => $person['room'], 'bus' => $fields['pullman'] ?? '', 'before_bus' => $person['fields']['pullman'] ?? '', 'fields' => $fields, 'new_room' => $new_room );
	}

	public static function options_preview( $id, $data, $version ) {
		if ( ! MI_Portal_Payments::allowed() ) return new WP_Error( 'mi_options_permission', 'Occorre il permesso di gestione dei pagamenti per modificare servizi e importi.' );
		try {
			$registration = self::registration( $id ); $booking = self::booking( $registration );
			if ( ! is_array( $data ) || ! hash_equals( $booking['version'], (string) $version ) ) throw new InvalidArgumentException( 'I dati sono cambiati: ricarica la scheda.' );
			$plan = self::options_plan( $registration, $booking, $data );
			return array_intersect_key( $plan, array_flip( array( 'delta', 'before_total', 'after_total', 'credit', 'allocations', 'assignment' ) ) );
		} catch ( Throwable $error ) { return new WP_Error( 'mi_options_preview', $error->getMessage() ); }
	}

	public static function save( $id, $operation, $data, $version, $request_id ) {
		if ( class_exists( 'MI_Event_Deletion' ) ) { $lease = MI_Event_Deletion::enter( MI_Event_Deletion::registration_event( $id ) ); if ( is_wp_error( $lease ) ) return $lease; }
		global $wpdb;
		if ( ! MI_Portal_Management::allowed() || ! preg_match( '/^wp_' . get_current_user_id() . '_[a-f0-9]{8}-[a-f0-9]{4}-[1-5][a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/i', $request_id ) || ! is_array( $data ) || ! in_array( $operation, array( 'participant','room_save','room_delete','request_review','attendance','adjust_due','identity_link','change_options' ), true ) ) return new WP_Error( 'mi_management_request', 'Richiesta non valida.' );
		if ( 'change_options' === $operation && ! MI_Portal_Payments::allowed() ) return new WP_Error( 'mi_options_permission', 'Occorre il permesso di gestione dei pagamenti per modificare servizi e importi.' );
		try { $registration = self::registration( $id ); } catch ( Throwable $error ) { return new WP_Error( 'mi_management_scope', $error->getMessage() ); }
		$event_id = (int) $registration['event_id'];
		$hash = hash( 'sha256', wp_json_encode( array( $id, $operation, $data, $version ) ) );
		if ( false === $wpdb->query( 'START TRANSACTION' ) ) return new WP_Error( 'mi_management_busy', 'Registro non disponibile.' );
		try {
			// Coordina le assegnazioni delle camere di questo evento, mantenendo indipendenti gli altri eventi.
			if ( false === $wpdb->query( $wpdb->prepare( "INSERT INTO {$wpdb->prefix}mi_management_state (event_id) VALUES (%d) ON DUPLICATE KEY UPDATE event_id=%d", $event_id, $event_id ) ) ) throw new RuntimeException( 'Evento non disponibile.' );
			$locked = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}mi_registrations WHERE id=%d FOR UPDATE", $id ), ARRAY_A );
			self::check_database();
			if ( ! $locked || (int) $locked['event_id'] !== $event_id ) throw new InvalidArgumentException( 'Prenotazione non disponibile.' );
			$previous = $wpdb->get_row( $wpdb->prepare( "SELECT request_hash FROM {$wpdb->prefix}mi_management_requests WHERE request_id=%s", $request_id ), ARRAY_A );
			self::check_database();
			if ( $previous ) {
				if ( ! hash_equals( $previous['request_hash'], $hash ) ) throw new InvalidArgumentException( 'Identificativo già utilizzato con dati diversi.' );
				if ( false === $wpdb->query( 'COMMIT' ) ) throw new RuntimeException( 'Conferma non disponibile.' );
				return array( 'ok' => true, 'saved' => true, 'replayed' => true, 'message' => 'Modifica già registrata.' );
			}
            $room_before = self::room_demand( $event_id );
			$booking = self::booking( $locked );
			if ( ! hash_equals( $booking['version'], (string) $version ) ) throw new InvalidArgumentException( 'I dati sono cambiati: ricarica la scheda prima di salvare.' );
			if ( 'request_review' === $operation ) {
				if ( ! isset( $data['reviewed'] ) || ! is_bool( $data['reviewed'] ) || ! trim( (string) ( $locked['special_requests'] ?? '' ) ) ) throw new InvalidArgumentException( 'Richiesta particolare assente o verifica non valida.' );
			} elseif ( 'change_options' === $operation ) {
				$option_change = self::options_plan( $locked, $booking, $data );
				$person_id = $option_change['participant_id'];
				$table = $wpdb->prefix . ( $person_id ? 'mi_participants' : 'mi_registrations' );
				$column = $person_id ? 'options_json' : 'order_options_json';
				if ( false === $wpdb->update( $table, array( $column => wp_json_encode( $option_change['after_options'] ) ), array( 'id' => $person_id ?: $id ) ) ) throw new RuntimeException( 'Servizi non aggiornati.' );
				if ( $option_change['assignment'] ) {
					$assignment = $option_change['assignment'];
					if ( ! empty( $assignment['new_room'] ) ) self::save_room( $booking, 'room_save', $assignment['new_room'] );
					if ( false === $wpdb->update( $wpdb->prefix . 'mi_participants', array( 'room_code' => $assignment['room'], 'extra_json' => wp_json_encode( $assignment['fields'] ) ), array( 'id' => $person_id ) ) ) throw new RuntimeException( 'Assegnazioni non salvate.' );
				}
				if ( false === $wpdb->update( $wpdb->prefix . 'mi_registrations', $option_change['changes'], array( 'id' => $id ) ) ) throw new RuntimeException( 'Importi non aggiornati.' );
				foreach ( $option_change['deposits'] as $person_id => $deposit ) if ( false === $wpdb->update( $wpdb->prefix . 'mi_participants', array( 'deposit_due_cents' => $deposit ), array( 'id' => $person_id, 'registration_id' => $id ) ) ) throw new RuntimeException( 'Caparre non aggiornate.' );
			} elseif ( 'identity_link' === $operation ) {
				$person = array_column( $booking['participants'], null, 'id' )[$data['participant_id'] ?? 0] ?? null;
				if ( ! $person || ! is_int( $data['target_id'] ?? null ) || $data['target_id'] < 0 ) throw new InvalidArgumentException( 'Collegamento personale non valido.' );
				$target_id = 0;
				if ( $data['target_id'] ) {
					$target = MI_Attendance_Report::target( $event_id, sanitize_text_field( $data['target_order'] ?? '' ), (int) ( $data['target_number'] ?? 0 ) );
					if ( (int) $target['id'] !== $data['target_id'] || (int) $target['id'] === (int) $person['id'] ) throw new InvalidArgumentException( 'Riferimento cambiato o uguale alla persona corrente. Verifica nuovamente.' );
					$target_id = (int) $target['id'];
				}
			} elseif ( 'adjust_due' === $operation ) {
				if ( ! MI_Portal_Payments::allowed() || ! in_array( $locked['status'], array( 'CONFIRMED', 'PENDING_PAYMENT', 'CANCELLED', 'EXPIRED' ), true ) || ! in_array( $locked['economic_mode'], array( 'FULL_PAYMENT', 'DEPOSIT_BALANCE' ), true ) || ! is_int( $data['total_cents'] ?? null ) || $data['total_cents'] < 0 || $data['total_cents'] > 100000000 || ! is_string( $data['reason'] ?? null ) || ! trim( $data['reason'] ) || mb_strlen( $data['reason'] ) > 500 ) throw new InvalidArgumentException( 'Indica un importo valido e il motivo della rettifica. È richiesto il permesso pagamenti.' );
				$adjustment = array( 'before_total' => (int) $locked['total_cents'], 'before_initial' => (int) $locked['initial_due_cents'], 'before_balance' => (int) $locked['balance_cents'], 'after_total' => $data['total_cents'], 'reason' => sanitize_textarea_field( $data['reason'] ) );
				if ( ! trim( $adjustment['reason'] ) ) throw new InvalidArgumentException( 'Indica il motivo della rettifica.' );
				$history = MI_Payment_History::for_registration( $id ); self::check_database();
				$position = MI_Payment_People::read( $locked, $history );
				if ( empty( $position['quotes_known'] ) ) throw new InvalidArgumentException( 'Verifica le quote individuali prima della rettifica.' );
				$people = array_column( $position['people'], null, 'id' );
				$person_id = (int) ( $data['participant_id'] ?? ( count( $people ) === 1 ? array_key_first( $people ) : 0 ) );
				if ( ! isset( $people[$person_id] ) ) throw new InvalidArgumentException( 'Scegli la persona a cui attribuire la rettifica.' );
				$delta = $data['total_cents'] - (int) $locked['total_cents'];
				if ( $people[$person_id]['total'] + $delta < 0 ) throw new InvalidArgumentException( 'La rettifica supera la quota della persona scelta.' );
				$allocations = self::decode( $locked['quote_adjustments_json'] ?? '{}' );
				$allocations[$person_id] = (int) ( $allocations[$person_id] ?? 0 ) + $delta;
				$deltas = array( $person_id => $delta );
				$deposits = self::percentage_deposits( $locked, $position, $deltas, $data['total_cents'] );
				if ( null === $deposits ) $deposits = MI_Payment_People::retained_deposits( $people, $deltas );
				$initial = 'FULL_PAYMENT' === $locked['economic_mode'] ? $data['total_cents'] : array_sum( $deposits );
				$changes = array( 'quote_adjustments_json' => wp_json_encode( $allocations ), 'total_cents' => $data['total_cents'], 'initial_due_cents' => $initial, 'balance_cents' => $data['total_cents'] - $initial );
				if ( in_array( $locked['status'], array( 'CONFIRMED', 'PENDING_PAYMENT' ), true ) ) {
					$paid = 0; foreach ( $history as $movement ) $paid += ( 'REFUND' === $movement['transaction_kind'] ? -1 : 1 ) * (int) $movement['amount_cents'];
					$covered = self::covered_after_change( $locked, $position, $deltas, $deposits, $paid, $initial );
					$changes += MI_Payment_People::payment_deadline_changes( $locked, $covered, 0 !== $delta || $initial !== (int) $locked['initial_due_cents'] );
				}
				foreach ( $deposits as $pid => $deposit ) if ( false === $wpdb->update( $wpdb->prefix . 'mi_participants', array( 'deposit_due_cents' => $deposit ), array( 'id' => $pid, 'registration_id' => $id ) ) ) throw new RuntimeException( 'Caparra non aggiornata.' );
				$adjustment['participant_id'] = $person_id; $adjustment['person_delta'] = $delta;
				if ( false === $wpdb->update( $wpdb->prefix . 'mi_registrations', $changes, array( 'id' => $id ) ) ) throw new RuntimeException( 'Rettifica non salvata.' );
			} elseif ( 'attendance' === $operation ) {
				if ( ! self::attendance_availability( $event_id )['available'] ) throw new InvalidArgumentException( 'Le presenze si registrano dall’inizio dell’evento, per i gruppi che le richiedono.' );
				$person = array_column( $booking['participants'], null, 'id' )[$data['participant_id'] ?? 0] ?? null;
				if ( ! $person || 'ACTIVE' !== $person['status'] || ! in_array( $locked['status'], array( 'CONFIRMED', 'PENDING_PAYMENT' ), true ) || ! in_array( $data['attendance'] ?? '', array( 'UNRECORDED', 'PRESENT', 'ABSENT' ), true ) ) throw new InvalidArgumentException( 'La presenza si registra soltanto per una persona ammessa. Scegli uno stato valido.' );
			} elseif ( 'participant' === $operation ) self::save_participant( $booking, $data );
			else self::save_room( $booking, $operation, $data );
			if ( false === $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->prefix}mi_management_state SET revision=revision+1 WHERE event_id=%d", $event_id ) ) ) throw new RuntimeException( 'Versione evento non aggiornata.' );
			if ( in_array( $operation, array( 'participant', 'adjust_due', 'change_options', 'attendance' ), true ) ) MI_Registration_Service::mark_workspace_changed_locked( $id );
			else if ( ! in_array( $operation, array( 'request_review', 'attendance', 'identity_link' ), true ) && false === $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->prefix}mi_registrations SET workspace_revision=workspace_revision+1,workspace_status='PENDING',workspace_attempts=0,workspace_next_attempt_at=NULL WHERE event_id=%d", $event_id ) ) ) throw new RuntimeException( 'Allineamento non accodato.' );
			if ( false === $wpdb->insert( $wpdb->prefix . 'mi_management_requests', array( 'request_id' => $request_id, 'event_id' => $event_id, 'registration_id' => $id, 'request_hash' => $hash, 'actor_id' => get_current_user_id(), 'created_at' => current_time( 'mysql', true ) ) ) ) throw new RuntimeException( 'Richiesta non registrata.' );
			$audit = array( 'request_id' => $request_id );
			if ( 'request_review' === $operation ) $audit += array( 'reviewed' => $data['reviewed'], 'text_hash' => hash( 'sha256', (string) $locked['special_requests'] ) );
			if ( 'attendance' === $operation ) $audit += array( 'participant_id' => (int) $person['id'], 'attendance' => $data['attendance'] );
			if ( 'adjust_due' === $operation ) $audit += $adjustment;
			if ( 'identity_link' === $operation ) $audit += array( 'participant_id' => (int) $person['id'], 'target_id' => $target_id );
			if ( 'change_options' === $operation ) $audit += $option_change;
			if ( ! MI_Registration_Service::append_registration_event( $id, 'MANAGEMENT_' . $operation, '', '', 'WP#' . get_current_user_id(), $audit ) ) throw new RuntimeException( 'Operazione non registrata.' );
            self::verify_room_change( $event_id, $room_before );
			if ( false === $wpdb->query( 'COMMIT' ) ) throw new RuntimeException( 'Conferma del salvataggio non disponibile.' );
		} catch ( Throwable $error ) {
			$wpdb->query( 'ROLLBACK' );
			if ( $error instanceof InvalidArgumentException ) return array( 'ok' => true, 'saved' => false, 'rejected' => true, 'message' => $error->getMessage() );
			return new WP_Error( 'mi_management_save', 'Salvataggio non confermato. Riprova la stessa richiesta.' );
		}
		try { if ( ! in_array( $operation, array( 'request_review', 'identity_link' ), true ) ) MI_Registration_Service::accoda_iscrizione_workspace( $id ); } catch ( Throwable $error ) { /* Persistent queue retains the committed change. */ }
		if ( class_exists( 'MI_Sheet_Open' ) ) MI_Sheet_Open::enqueue( $event_id );
		if ( class_exists( 'MI_Booking_Update_Email' ) ) try { MI_Spedizione_Email::pianifica_spedizione(); } catch ( Throwable $error ) {}
		return array( 'ok' => true, 'saved' => true, 'message' => 'change_options' === $operation ? 'Servizi e importi aggiornati. Eventuali crediti restano da restituire; nessun rimborso è stato registrato.' : ( 'attendance' === $operation ? 'Presenza salvata.' : ( 'request_review' === $operation ? 'Verifica della richiesta salvata.' : 'Modifica salvata. Il foglio Google verrà allineato.' ) ) );
	}
	/** Conferma esplicita su Sheets di tutte le persone coinvolte, inclusi gli scambi di camera. */
	public static function save_sheet( $event_id, $changes, $request_id, $source = 'SHEET_SYNC' ) {
		if ( class_exists( 'MI_Event_Deletion' ) ) { $lease = MI_Event_Deletion::enter( $event_id ); if ( is_wp_error( $lease ) ) return $lease; }
		global $wpdb;
		if ( ! MI_Portal_Management::allowed() || ! MI_Access::can_access_event( $event_id ) || ! preg_match( '/^wp_' . get_current_user_id() . '_[a-f0-9]{8}-[a-f0-9]{4}-[1-5][a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/i', $request_id ) || ! is_array( $changes ) ) return new WP_Error( 'mi_sheet_request', 'Richiesta di sincronizzazione non valida.' );
		if ( ! $changes ) return array( 'ok' => true, 'saved' => true, 'message' => 'Nessuna modifica da sincronizzare.' );
		$grouped = array();
		foreach ( $changes as $change ) {
			if ( ! is_array( $change ) || ! is_string( $change['order_code'] ?? null ) || ! is_int( $change['number'] ?? null ) || $change['number'] < 1 || ! is_string( $change['key'] ?? null ) || ! preg_match( '/^[a-z][a-z0-9_-]*$/', $change['key'] ) || ! is_string( $change['before'] ?? null ) || ! is_string( $change['after'] ?? null ) || mb_strlen( $change['after'] ) > 1000 ) return new WP_Error( 'mi_sheet_data', 'Una delle celle contiene dati non validi.' );
			$grouped[$change['order_code']][] = $change;
		}
		ksort( $grouped );
		if ( ! in_array( $source, array( 'SHEET_SYNC', 'ROOM_SWAP', 'ROOM_ASSIGN' ), true ) ) return new WP_Error( 'mi_sheet_source', 'Operazione non valida.' );
		if ( 'ROOM_ASSIGN' === $source && array_filter( $changes, static function ( $change ) { return 'room' !== $change['key']; } ) ) return new WP_Error( 'mi_room_assign', 'Sono consentite soltanto assegnazioni di camera.' );
		if ( 'ROOM_SWAP' === $source && ( 2 !== count( $changes ) || array_filter( $changes, static function ( $change ) { return 'room' !== $change['key']; } ) ) ) return new WP_Error( 'mi_room_swap', 'Lo scambio deve riguardare le camere di due persone.' );
		$hash = hash( 'sha256', wp_json_encode( 'SHEET_SYNC' === $source ? array( $event_id, $changes ) : array( $event_id, $changes, $source ) ) );
		if ( false === $wpdb->query( 'START TRANSACTION' ) ) return new WP_Error( 'mi_sheet_busy', 'Registro non disponibile.' );
		$ids = array();
		try {
			if ( false === $wpdb->query( $wpdb->prepare( "INSERT INTO {$wpdb->prefix}mi_management_state (event_id) VALUES (%d) ON DUPLICATE KEY UPDATE event_id=%d", $event_id, $event_id ) ) ) throw new RuntimeException( 'Evento non disponibile.' );
			$previous = $wpdb->get_row( $wpdb->prepare( "SELECT request_hash FROM {$wpdb->prefix}mi_management_requests WHERE request_id=%s", $request_id ), ARRAY_A );
			self::check_database();
			if ( $previous ) {
				if ( ! hash_equals( $previous['request_hash'], $hash ) ) throw new InvalidArgumentException( 'Identificativo già utilizzato con dati diversi.' );
				if ( false === $wpdb->query( 'COMMIT' ) ) throw new RuntimeException( 'Conferma non disponibile.' );
				return array( 'ok' => true, 'saved' => true, 'replayed' => true, 'confirmations' => 'SHEET_SYNC' === $source ? self::sheet_confirmations( $event_id, $changes ) : array(), 'message' => 'Modifiche già sincronizzate.' );
			}
            $room_before = self::room_demand( $event_id );
			foreach ( $grouped as $code => $patches ) {
				$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}mi_registrations WHERE event_id=%d AND order_code=%s FOR UPDATE", $event_id, $code ), ARRAY_A );
				self::check_database();
				if ( ! $row ) throw new InvalidArgumentException( 'Prenotazione non disponibile: ' . $code );
				$booking = self::booking( $row ); $people = array_column( $booking['participants'], null, 'number' ); $updates = array(); $seen = array();
				foreach ( $patches as $patch ) {
					$p = $people[$patch['number']] ?? null;
					if ( ! $p || 'ACTIVE' !== $p['status'] ) throw new InvalidArgumentException( 'Partecipante non disponibile: ' . $code );
					if ( 'ROOM_ASSIGN' === $source ) {
						if ( ! in_array( $booking['status'], array( 'CONFIRMED', 'PENDING_PAYMENT' ), true ) ) throw new InvalidArgumentException( 'La persona non è ancora ammessa all’evento.' );
						$type = self::room_types()[$patch['type'] ?? ''] ?? null;
						$requested = array_filter( $p['options'], static function ( $option ) use ( $patch ) { return ( $option['code'] ?? '' ) === ( $patch['type'] ?? '' ) && (int) ( $option['quantity'] ?? 0 ) > 0; } );
						if ( ! $type || ! $requested ) throw new InvalidArgumentException( 'La sistemazione richiesta è cambiata. Aggiorna il riepilogo.' );
						if ( '' !== $patch['after'] ) {
							$valid_pattern = in_array( $type['prefix'], array( 'DM', 'DS' ), true )
								? '/^(?:D|DM|DS)[1-9][0-9]{0,5}$/'
								: '/^' . $type['prefix'] . '[1-9][0-9]{0,5}$/';
							if ( ! preg_match( $valid_pattern, $patch['after'] ) ) throw new InvalidArgumentException( 'Numero o sigla camera non validi per la sistemazione richiesta.' );
							$existing = array_column( self::rooms( $event_id ), null, 'code' )[$patch['after']] ?? null;
							$capacity = ! empty( $type['individual'] ) ? ( $existing['capacity'] ?? ( $patch['capacity'] ?? (int) $type['capacity'] ) ) : (int) $type['capacity'];
							if ( ! is_int( $capacity ) || $capacity < 1 || $capacity > 1000 ) throw new InvalidArgumentException( 'Indica il numero di posti per la camera multipla.' );
							if ( $existing && ! $existing['occupied'] && preg_match( '/^D[1-9][0-9]*$/', $patch['after'] ) && in_array( $type['prefix'], array( 'DS','DM' ), true ) ) {
                                MI_Room_Availability::set_room_config( $event_id, $patch['after'], $type['prefix'] );
                                $existing['config'] = $type['prefix'];
                            }
                            if ( $existing && ! self::room_compatible_with_type( $type, $existing ) ) throw new InvalidArgumentException( 'La capienza della camera non corrisponde al tipo richiesto. Verifica l’inventario.' );
							if ( ! $existing ) self::save_room( array( 'event_id' => $event_id, 'accommodations' => self::rooms( $event_id ) ), 'room_save', array( 'code' => $patch['after'], 'name' => $patch['after'], 'capacity' => $capacity ) );
							$booking['accommodations'] = self::rooms( $event_id );
						}
					}
					$key = self::sheet_field_key( $patch['key'], $booking, $p );
					if ( 'phone' === $key && ! in_array( $key, array_column( $booking['fields'], 'key' ), true ) ) $booking['fields'][] = array( 'key' => 'phone', 'type' => 'tel', 'required' => false );
					$identity = $p['number'] . ':' . $key;
					if ( isset( $seen[$identity] ) ) throw new InvalidArgumentException( 'La stessa cella compare più volte.' );
					$seen[$identity] = true;
					$current = in_array( $key, array( 'first_name','last_name','room' ), true ) ? $p[$key] : ( $p['fields'][$key] ?? '' );
					$displayed = $current;
					if ( ! array_key_exists( $key, $p['fields'] ) && in_array( $patch['key'], array( 'email', 'phone' ), true ) ) $displayed = $booking['buyer'][$patch['key']] ?? '';
					$accepted = self::sheet_accepted_value( $key, $patch['after'], $booking );
					if ( (string) $current !== $patch['before'] && (string) $current !== (string) $accepted && (string) $displayed !== $patch['before'] && ! ( 'SHEET_SYNC' === $source && self::sheet_display_value( $displayed ) === $patch['before'] ) ) throw new InvalidArgumentException( 'Conflitto in ' . $code . ', partecipante ' . $p['number'] . ', campo ' . $patch['key'] . '. Nessuna modifica applicata.' );
					if ( ! isset( $updates[$p['number']] ) ) $updates[$p['number']] = array( 'number' => $p['number'], 'first_name' => $p['first_name'], 'last_name' => $p['last_name'], 'room' => $p['room'], 'fields' => array() );
					if ( in_array( $key, array( 'first_name','last_name','room' ), true ) ) $updates[$p['number']][$key] = $patch['after'];
					else $updates[$p['number']]['fields'][$key] = $patch['after'];
					if ( '' === $patch['after'] && in_array( $patch['key'], array( 'email', 'phone' ), true ) ) {
						$aliases = 'email' === $patch['key'] ? array( 'participant_email', 'email' ) : array( 'participant_phone', 'phone', 'mobile' );
						foreach ( $aliases as $alias ) if ( array_key_exists( $alias, $p['fields'] ) ) $updates[$p['number']]['fields'][$alias] = '';
					}
				}
				foreach ( $updates as $update ) self::save_participant( $booking, $update, true );
				$ids[] = (int) $row['id'];
				MI_Registration_Service::mark_workspace_changed_locked( (int) $row['id'] );
				if ( ! MI_Registration_Service::append_registration_event( (int) $row['id'], $source, '', '', 'WP#' . get_current_user_id(), array( 'request_id' => $request_id, 'cells' => count( $patches ), 'assignments' => in_array( $source, array( 'ROOM_ASSIGN', 'ROOM_SWAP' ), true ) ? $patches : array() ) ) ) throw new RuntimeException( 'Registro operazioni non aggiornato.' );
			}
			self::verify_room_change( $event_id, $room_before );
            foreach ( self::rooms( $event_id ) as $room ) if ( $room['occupied'] > $room['capacity'] ) throw new InvalidArgumentException( 'Capienza superata per la camera ' . $room['code'] . '. Nessuna modifica applicata.' );
			if ( false === $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->prefix}mi_management_state SET revision=revision+1 WHERE event_id=%d", $event_id ) ) ) throw new RuntimeException( 'Versione evento non aggiornata.' );
			if ( false === $wpdb->insert( $wpdb->prefix . 'mi_management_requests', array( 'request_id' => $request_id, 'event_id' => $event_id, 'registration_id' => 0, 'request_hash' => $hash, 'actor_id' => get_current_user_id(), 'created_at' => current_time( 'mysql', true ) ) ) ) throw new RuntimeException( 'Richiesta non registrata.' );
			if ( false === $wpdb->query( 'COMMIT' ) ) throw new RuntimeException( 'Conferma non disponibile.' );
		} catch ( Throwable $error ) {
			$wpdb->query( 'ROLLBACK' );
			if ( $error instanceof InvalidArgumentException ) return array( 'ok' => true, 'saved' => false, 'rejected' => true, 'message' => $error->getMessage() );
			return new WP_Error( 'mi_sheet_save', 'Sincronizzazione non confermata. Riprova la stessa richiesta.' );
		}
		foreach ( $ids as $id ) try { MI_Registration_Service::accoda_iscrizione_workspace( $id ); } catch ( Throwable $error ) { /* Persistent queue retains the committed change. */ }
		if ( class_exists( 'MI_Booking_Update_Email' ) ) try { MI_Spedizione_Email::pianifica_spedizione(); } catch ( Throwable $error ) {}
		return array( 'ok' => true, 'saved' => true, 'confirmations' => 'SHEET_SYNC' === $source ? self::sheet_confirmations( $event_id, $changes ) : array(), 'message' => 'ROOM_ASSIGN' === $source ? 'Assegnazioni camere salvate. Aggiornamento del foglio accodato.' : count( $changes ) . ' celle sincronizzate.' );
	}
	/** La ricevuta viene emessa solo se MySQL conserva ancora il valore accettato da questa richiesta. */
	private static function sheet_confirmations( $event_id, array $changes ) {
		global $wpdb;
		$bookings = array(); $receipts = array(); $revisions = array();
		try {
			foreach ( $changes as $change ) {
				$code = $change['order_code'];
				if ( ! isset( $bookings[$code] ) ) {
					$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}mi_registrations WHERE event_id=%d AND order_code=%s", $event_id, $code ), ARRAY_A );
					self::check_database(); if ( ! $row ) continue;
					$bookings[$code] = self::booking( $row );
					// La ricevuta identifica la replica che contiene la modifica accettata.
					// I dati recenti del partecipante restano associati alla loro revisione di iscrizione.
					$revision = $wpdb->get_var( $wpdb->prepare( "SELECT workspace_revision FROM {$wpdb->prefix}mi_registrations WHERE id=%d", $row['id'] ) );
					self::check_database();
					if ( null === $revision || (string) $revision !== (string) $row['workspace_revision'] ) return array();
					$revisions[$code] = (string) $revision;
				}
				$booking = $bookings[$code]; $person = array_column( $booking['participants'], null, 'number' )[$change['number']] ?? null;
				if ( ! $person ) continue;
				$key = self::sheet_field_key( $change['key'], $booking, $person );
				$expected = self::sheet_accepted_value( $key, $change['after'], $booking );
				$current = in_array( $key, array( 'first_name', 'last_name', 'room' ), true ) ? $person[$key] : ( $person['fields'][$key] ?? '' );
				if ( (string) $current === (string) $expected ) $receipts[] = array_replace( $change, array( 'accepted' => (string) $current, 'workspace_revision' => $revisions[$code] ) );
			}
		} catch ( Throwable $error ) { return array(); }
		return $receipts;
	}
	private static function sheet_accepted_value( $key, $value, $booking ) {
		if ( 'room' === $key ) return $value;
		$value = in_array( $key, array( 'first_name', 'last_name' ), true ) ? sanitize_text_field( $value ) : sanitize_textarea_field( $value );
		$definitions = array_column( $booking['fields'], null, 'key' );
		if ( '' !== $value && ( in_array( $key, array( 'phone', 'participant_phone', 'mobile' ), true ) || 'tel' === ( $definitions[$key]['type'] ?? '' ) ) ) $value = MI_Field_Schema::normalize_phone( $value );
		return $value;
	}
	/** Testo mostrato nel foglio, normalizzato negli spazi e senza la protezione delle formule. */
	private static function sheet_display_value( $value ) {
		$value = preg_replace( '/[\x00-\x1f\x7f]/u', ' ', (string) $value );
		return mb_substr( trim( preg_replace( '/[\s\x{FEFF}]+/u', ' ', $value ) ), 0, 5000 );
	}
	private static function sheet_field_key( $key, $booking, $person ) {
		if ( in_array( $key, array( 'first_name','last_name','room' ), true ) ) return $key;
		if ( in_array( $key, array( 'event','order_code','participant_number','status','options','total','paid','paid_cash','paid_transfer','paid_card','balance','special_requests','constructor','prototype' ), true ) ) throw new InvalidArgumentException( 'Colonna non modificabile: ' . $key );
		$aliases = array( 'email' => array( 'participant_email','email' ), 'phone' => array( 'participant_phone','phone','mobile' ), 'document_expiry_date' => array( 'document_expiry_date','document_expiry' ), 'transport' => array( 'pullman','transport' ) );
		$known = array_column( $booking['fields'], null, 'key' );
		foreach ( $aliases[$key] ?? array( $key ) as $candidate ) if ( isset( $person['fields'][$candidate] ) && '' !== (string) $person['fields'][$candidate] ) return $candidate;
		foreach ( $aliases[$key] ?? array( $key ) as $candidate ) if ( isset( $known[$candidate] ) || array_key_exists( $candidate, $person['fields'] ) ) return $candidate;
		// Il foglio mostra la colonna del cellulare anche nei profili essenziali.
		if ( 'phone' === $key ) return 'phone';
		throw new InvalidArgumentException( 'Campo non previsto nell’iscrizione: ' . $key );
	}
	/** Le camere senza una tipologia di servizio mantengono il flusso operativo previsto. */
	private static function validate_room_entitlement( $person, $destination ) {
		$types = self::room_types();
		foreach ( $person['options'] ?? array() as $option ) {
			$type = $types[$option['code'] ?? ''] ?? null;
			if ( ! $type || (int) ( $option['quantity'] ?? 0 ) < 1 ) continue;
			if ( ! self::room_compatible_with_type( $type, $destination ) ) throw new InvalidArgumentException( 'Camera incompatibile con la sistemazione acquistata. Per cambiare tipologia usa Cambia sistemazione.' );
		}
	}
	private static function save_participant( $booking, $data, $defer_capacity = false ) {
		global $wpdb;
		if ( in_array( $booking['status'], array( 'CANCELLED','EXPIRED' ), true ) ) throw new InvalidArgumentException( 'Prenotazione non modificabile.' );
		$person = null;
		foreach ( $booking['participants'] as $p ) if ( $p['number'] === ( $data['number'] ?? null ) ) $person = $p;
		if ( ! $person || 'ACTIVE' !== $person['status'] ) throw new InvalidArgumentException( 'Partecipante non disponibile.' );
		$names = array();
		foreach ( array( 'first_name','last_name' ) as $key ) {
			$value = $data[$key] ?? null;
			if ( ! is_string( $value ) || ! trim( $value ) || mb_strlen( $value ) > 80 ) throw new InvalidArgumentException( 'Nome e cognome sono obbligatori (massimo 80 caratteri).' );
			$names[$key] = sanitize_text_field( $value );
			if ( ! $names[$key] ) throw new InvalidArgumentException( 'Nome e cognome sono obbligatori.' );
		}
		$allowed = array_column( $booking['fields'], null, 'key' );
		foreach ( $person['fields'] as $key => $value ) if ( ! isset( $allowed[$key] ) ) $allowed[$key] = array( 'type' => 'text' );
		foreach ( array( 'phone', 'participant_phone', 'mobile' ) as $key ) if ( isset( $allowed[$key] ) ) $allowed[$key]['type'] = 'tel';
		foreach ( array( 'email', 'participant_email' ) as $key ) if ( isset( $allowed[$key] ) ) $allowed[$key]['type'] = 'email';
		$fields = $person['fields'];
		if ( ! is_array( $data['fields'] ?? null ) ) throw new InvalidArgumentException( 'Campi non validi.' );
		foreach ( $data['fields'] as $key => $value ) {
			if ( ! isset( $allowed[$key] ) || ! is_string( $value ) || mb_strlen( $value ) > 1000 ) throw new InvalidArgumentException( 'Campo non modificabile o troppo lungo.' );
			$value = sanitize_textarea_field( $value ); $type = $allowed[$key]['type'] ?? 'text';
			if ( $value && 'email' === $type && ! is_email( $value ) ) throw new InvalidArgumentException( 'Email non valida.' );
			if ( '' !== $value && $value !== (string) ( $fields[$key] ?? '' ) && in_array( $type, array( 'tel', 'date' ), true ) ) {
				$definition = $allowed[$key] + array( 'key' => $key );
				$validated = MI_Field_Schema::validate_answers( array( $key => $value ), array( $definition ) );
				if ( is_wp_error( $validated ) ) throw new InvalidArgumentException( $validated->get_error_message() );
				$value = $validated[$key];
			}
			if ( $value && in_array( $type, array( 'select','yesno' ), true ) && ! in_array( $value, $allowed[$key]['options'] ?? array(), true ) && $value !== ( $fields[$key] ?? '' ) ) throw new InvalidArgumentException( 'Scegli uno dei valori disponibili.' );
			$fields[$key] = $value;
		}
		$room = $data['room'] ?? $person['room'];
		if ( ! is_string( $room ) ) throw new InvalidArgumentException( 'Camera non valida.' );
		if ( '' !== $room ) {
			if ( $room !== $person['room'] && ! in_array( $booking['status'], array( 'CONFIRMED', 'PENDING_PAYMENT' ), true ) ) throw new InvalidArgumentException( 'La persona non è ancora ammessa all’evento.' );
			$rooms = array_column( $booking['accommodations'], null, 'code' );
			if ( ! isset( $rooms[$room] ) || ( ! $defer_capacity && $rooms[$room]['available'] < 1 && $person['room'] !== $room ) ) throw new InvalidArgumentException( 'Camera non disponibile o al completo.' );
			if ( $room !== $person['room'] ) self::validate_room_entitlement( $person, $rooms[$room] );
		}
		if ( false === $wpdb->update( $wpdb->prefix . 'mi_participants', $names + array( 'extra_json' => wp_json_encode( $fields ), 'room_code' => $room ), array( 'id' => $person['id'] ) ) ) throw new RuntimeException( 'Partecipante non salvato.' );
	}
	private static function save_room( $booking, $operation, $data ) {
		global $wpdb;
		$code = $data['code'] ?? '';
		if ( ! is_string( $code ) || ! preg_match( '/^[A-Za-z0-9_-]{1,80}$/', $code ) ) throw new InvalidArgumentException( 'Usa un codice camera con lettere, numeri o trattini.' );
		$rooms = array_column( $booking['accommodations'], null, 'code' );
		$occupied = $rooms[$code]['occupied'] ?? 0;
        if ( class_exists( 'MI_Room_Availability' ) && MI_Room_Availability::config( $booking['event_id'] )['enforced'] &&
            ( 'room_delete' === $operation || ! isset( $rooms[$code] ) || (int) $rooms[$code]['capacity'] !== (int) ( $data['capacity'] ?? 0 ) ) ) {
            throw new InvalidArgumentException( 'Modifica prima le quantità delle camere prenotate.' );
        }
		if ( 'room_delete' === $operation ) {
			if ( $occupied ) throw new InvalidArgumentException( 'Riassegna gli occupanti prima di eliminare la camera.' );
			$result = $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->prefix}mi_rooms WHERE event_id=%d AND code=%s", $booking['event_id'], $code ) );
			if ( false !== $result && class_exists( 'MI_Room_Availability' ) ) {
				MI_Room_Availability::delete_room_config( $booking['event_id'], $code );
			}
		} else {
			$capacity = $data['capacity'] ?? null; $name = $data['name'] ?? null;
			if ( ! is_int( $capacity ) || $capacity < max( 1, $occupied ) || $capacity > 1000 || ! is_string( $name ) || ! trim( $name ) || mb_strlen( $name ) > 120 ) throw new InvalidArgumentException( 'Nome o capienza non validi.' );
			$name = sanitize_text_field( $name );
			if ( ! $name ) throw new InvalidArgumentException( 'Nome camera obbligatorio.' );
			if ( array_key_exists( 'config', $data ) && class_exists( 'MI_Room_Availability' ) ) {
				$cfg = strtoupper( (string) $data['config'] );
				if ( ! in_array( $cfg, array( '', 'DM', 'DS' ), true ) || 2 !== $capacity || ! preg_match( '/^(?:D|DM|DS)[1-9][0-9]*$/D', $code ) ) {
					throw new InvalidArgumentException( 'Configurazione consentita solo per camere doppie.' );
				}
				$current_cfg = MI_Room_Availability::room_config( $booking['event_id'], $code );
				if ( $cfg !== $current_cfg && $occupied > 0 ) {
					throw new InvalidArgumentException( 'Puoi cambiare la configurazione soltanto di una camera doppia vuota.' );
				}
				MI_Room_Availability::set_room_config( $booking['event_id'], $code, $cfg );
			}
			$result = $wpdb->query( $wpdb->prepare( "INSERT INTO {$wpdb->prefix}mi_rooms (event_id,code,name,capacity) VALUES (%d,%s,%s,%d) ON DUPLICATE KEY UPDATE name=VALUES(name),capacity=VALUES(capacity)", $booking['event_id'], $code, $name, $capacity ) );
		}
		if ( false === $result ) throw new RuntimeException( 'Camera non salvata.' );
	}
}

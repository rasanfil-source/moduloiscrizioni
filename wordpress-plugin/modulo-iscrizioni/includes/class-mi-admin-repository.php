<?php
defined( 'ABSPATH' ) || exit;
require_once __DIR__ . '/class-mi-booking-search.php';

/** Letture amministrative sulla stessa connessione usata per lo snapshot CSV. */
final class MI_Admin_Repository {
	private $db;

	public function __construct( $db ) {
		$this->db = $db;
	}

	public function failed() {
		return (bool) $this->db->last_error;
	}

	public function demo_registrations( $event_id ) {
		$wpdb = $this->db;
		return $wpdb->get_results( $wpdb->prepare( "SELECT r.id,r.order_code FROM {$wpdb->prefix}mi_registrations r WHERE r.event_id=%d AND r.status IN ('PENDING_PAYMENT','CONFIRMED','TRAVEL_PENDING','WAITLISTED','WAITLIST_OFFERED') AND EXISTS (SELECT 1 FROM {$wpdb->prefix}mi_registration_events a WHERE a.registration_id=r.id AND a.event_type='CREATED' AND a.actor_label='admin_demo') ORDER BY r.id", $event_id ), ARRAY_A );
	}

	public function registration_event( $registration_id ) {
		$wpdb = $this->db;
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT event_id FROM {$wpdb->prefix}mi_registrations WHERE id = %d", $registration_id ) );
	}

	public static function payment_where( $event_id, $source, $transaction, $from, $to ) {
		$scope = MI_Access::event_ids();
		$conditions = array();
		$parameters = array();
		if ( $event_id ) {
			if ( ! MI_Access::can_access_event( $event_id ) ) return array( 'WHERE 1 = 0', array() );
			$conditions[] = 'r.event_id = %d'; $parameters[] = $event_id;
		} elseif ( 'ALL' !== $scope ) {
			$allowed = $scope;
			$conditions[] = 'r.event_id IN (' . implode( ',', array_map( 'absint', $allowed ?: array( 0 ) ) ) . ')';
		}
		if ( $source ) { $conditions[] = 'p.payment_source = %s'; $parameters[] = $source; }
		if ( $transaction ) { $conditions[] = 'p.transaction_kind = %s'; $parameters[] = $transaction; }
		// Le date del modulo sono giorni di calendario locali; le registrazioni contabili usano UTC.
		foreach ( array( 'from' => $from, 'to' => $to ) as $boundary => $input ) {
			if ( ! $input ) continue;
			$date = DateTimeImmutable::createFromFormat( '!Y-m-d', $input, wp_timezone() );
			if ( ! $date || $date->format( 'Y-m-d' ) !== $input ) return array( 'WHERE 1 = 0', array() );
			if ( 'to' === $boundary ) $date = $date->modify( '+1 day' );
			$conditions[] = 'from' === $boundary ? 'p.effective_at >= %s' : 'p.effective_at < %s';
			$parameters[] = $date->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
		}
		return array( $conditions ? 'WHERE ' . implode( ' AND ', $conditions ) : '', $parameters );
	}

	public function payments( $filter_event, $filter_source, $filter_transaction, $filter_from, $filter_to, $per_page, $offset ) {
		$wpdb = $this->db;
		list( $payment_where, $payment_parameters ) = self::payment_where( $filter_event, $filter_source, $filter_transaction, $filter_from, $filter_to );
		$query = "SELECT p.*, r.order_code, TRIM(CONCAT_WS(' ',r.buyer_first_name,r.buyer_last_name)) AS referente, r.event_id, event_post.post_title AS event_title FROM {$wpdb->prefix}mi_payments p INNER JOIN {$wpdb->prefix}mi_registrations r ON r.id = p.registration_id LEFT JOIN {$wpdb->posts} event_post ON event_post.ID=r.event_id {$payment_where} ORDER BY p.id DESC LIMIT %d OFFSET %d";
		$rows = $wpdb->get_results( $wpdb->prepare( $query, array_merge( $payment_parameters, array( $per_page, $offset ) ) ), ARRAY_A );
		$count_query = "SELECT COUNT(*) FROM {$wpdb->prefix}mi_payments p INNER JOIN {$wpdb->prefix}mi_registrations r ON r.id = p.registration_id {$payment_where}";
		$total_rows = (int) $wpdb->get_var( $payment_parameters ? $wpdb->prepare( $count_query, $payment_parameters ) : $count_query );
		$summary_query = "SELECT
			COALESCE(SUM(CASE WHEN p.transaction_kind='PAYMENT' THEN p.amount_cents ELSE 0 END),0) payments,
			COALESCE(SUM(CASE WHEN p.transaction_kind='REFUND' THEN p.amount_cents ELSE 0 END),0) refunds,
			COALESCE(SUM(CASE WHEN p.payment_source='BANK_TRANSFER' THEN CASE WHEN p.transaction_kind='REFUND' THEN -p.amount_cents ELSE p.amount_cents END ELSE 0 END),0) bank_transfers,
			COALESCE(SUM(CASE WHEN p.payment_source='CARD' THEN CASE WHEN p.transaction_kind='REFUND' THEN -p.amount_cents ELSE p.amount_cents END ELSE 0 END),0) cards,
			COALESCE(SUM(CASE WHEN p.payment_source='CASH' THEN CASE WHEN p.transaction_kind='REFUND' THEN -p.amount_cents ELSE p.amount_cents END ELSE 0 END),0) cash
			FROM {$wpdb->prefix}mi_payments p INNER JOIN {$wpdb->prefix}mi_registrations r ON r.id = p.registration_id {$payment_where}";
		$summary_row = $wpdb->get_row( $payment_parameters ? $wpdb->prepare( $summary_query, $payment_parameters ) : $summary_query, ARRAY_A );
		return array( $rows, $total_rows, $summary_row );
	}

	private function export_rows( $query ) {
		$wpdb = $this->db;
		$rows = $wpdb->get_results( $query, ARRAY_A );
		if ( $wpdb->last_error || ! is_array( $rows ) ) throw new RuntimeException( 'Lettura export non disponibile.' );
		return $rows;
	}

	public function balance_batch( $event_id, $cursor ) {
		$wpdb = $this->db;
		return $this->export_rows( $wpdb->prepare(
			"SELECT id,economic_mode FROM {$wpdb->prefix}mi_registrations WHERE event_id=%d AND id>%d AND status IN ('PENDING_PAYMENT','CONFIRMED') AND economic_mode IN ('FULL_PAYMENT','DEPOSIT_BALANCE') ORDER BY id LIMIT 200",
			$event_id, $cursor
		) );
	}

	public function payment_export( $filter_event, $filter_source, $filter_transaction, $filter_from, $filter_to ) {
		$wpdb = $this->db;
		list( $payment_where, $payment_parameters ) = self::payment_where( $filter_event, $filter_source, $filter_transaction, $filter_from, $filter_to );
		return function ( $cursor ) use ( $wpdb, $payment_where, $payment_parameters ) {
			$where = $payment_where;
			$args = $payment_parameters;
			if ( $cursor ) {
				$where .= ( $where ? ' AND ' : 'WHERE ' ) . 'p.id < %d';
				$args[] = $cursor['id'];
			}
			$query = "SELECT p.*, r.order_code, TRIM(CONCAT_WS(' ',r.buyer_first_name,r.buyer_last_name)) AS referente, r.event_id, event_post.post_title AS event_title FROM {$wpdb->prefix}mi_payments p INNER JOIN {$wpdb->prefix}mi_registrations r ON r.id = p.registration_id LEFT JOIN {$wpdb->posts} event_post ON event_post.ID=r.event_id {$where} ORDER BY p.id DESC LIMIT 500";
			return $this->export_rows( $args ? $wpdb->prepare( $query, $args ) : $query );
		};
	}

	public function registrations( $event_id, $scope, $workspace_filter, $search, $per_page, $offset ) {
		$wpdb = $this->db;
		$table = $wpdb->prefix . 'mi_registrations';
		$allowed_events = 'ALL' === $scope ? array() : $scope;
		$per_page = absint( $per_page );
		$offset = absint( $offset );
		$scope_conditions = array();
		$scope_parameters = array();
		if ( $event_id ) {
			$scope_conditions[] = 'event_id = %d';
			$scope_parameters[] = $event_id;
		} elseif ( 'ALL' !== $scope ) {
			$scope_conditions[] = 'event_id IN (' . implode( ',', array_map( 'absint', $allowed_events ?: array( 0 ) ) ) . ')';
		}
		$conditions = $scope_conditions;
		$parameters = $scope_parameters;

		if ( $workspace_filter ) {
			$conditions[] = 'workspace_status = %s';
			$parameters[] = $workspace_filter;
		}
		$where = $conditions ? 'WHERE ' . implode( ' AND ', $conditions ) : '';
		if ( $parameters ) {
			$where = $wpdb->prepare( $where, $parameters );
		}
		if ( '' !== $search ) $where .= ( $where ? ' AND ' : 'WHERE ' ) . MI_Booking_Search::sql( $search, $wpdb );
		$scope_where = $scope_conditions ? 'WHERE ' . implode( ' AND ', $scope_conditions ) : '';
		if ( $scope_parameters ) {
			$scope_where = $wpdb->prepare( $scope_where, $scope_parameters );
		}
		$workspace_counts = array( 'PENDING' => 0, 'SYNCED' => 0 );
		foreach ( $wpdb->get_results( "SELECT workspace_status, COUNT(*) AS totale FROM {$table} {$scope_where} GROUP BY workspace_status", ARRAY_A ) as $workspace_count ) {
			if ( isset( $workspace_counts[ $workspace_count['workspace_status'] ] ) ) {
				$workspace_counts[ $workspace_count['workspace_status'] ] = (int) $workspace_count['totale'];
			}
		}
		$rows = $wpdb->get_results( "SELECT id, order_code, event_id, status, workspace_status, workspace_attempts, buyer_first_name, buyer_last_name, buyer_email, total_qty, economic_mode, total_cents, initial_due_cents, balance_cents, created_at FROM {$table} r {$where} ORDER BY id DESC LIMIT {$per_page} OFFSET {$offset}", ARRAY_A );
		$total_rows = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} r {$where}" );
		return array( $rows, $workspace_counts, $total_rows );
	}

	public function active_counts( $rows ) {
		$wpdb = $this->db;
		$active_counts = array();
		if ( $rows ) {
			$row_ids = implode( ',', array_map( 'intval', array_column( $rows, 'id' ) ) );
			foreach ( $wpdb->get_results( "SELECT registration_id,SUM(status='ACTIVE') active_count FROM {$wpdb->prefix}mi_participants WHERE registration_id IN ({$row_ids}) GROUP BY registration_id", ARRAY_A ) as $active_row ) $active_counts[(int) $active_row['registration_id']] = (int) $active_row['active_count'];
		}
		return $active_counts;
	}

	public function registration( $detail_id ) {
		$wpdb = $this->db;
		$table = $wpdb->prefix . 'mi_registrations';
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $detail_id ), ARRAY_A );
	}

	public function registration_details( $detail_id ) {
		$wpdb = $this->db;
		$participants_table = $wpdb->prefix . 'mi_participants';
		$participants = $wpdb->get_results( $wpdb->prepare( "SELECT id, ticket_type_code, ticket_index, first_name, last_name, extra_json, options_json, status FROM {$participants_table} WHERE registration_id = %d ORDER BY id", $detail_id ), ARRAY_A );
		$registration_items = $wpdb->get_results( $wpdb->prepare( "SELECT ticket_type_code, ticket_type_name, quantity, unit_price_cents, options_json FROM {$wpdb->prefix}mi_registration_items WHERE registration_id = %d ORDER BY id", $detail_id ), ARRAY_A );
		$registration_events = $wpdb->get_results( $wpdb->prepare( "SELECT event_type, from_status, to_status, actor_label, detail_json, created_at FROM {$wpdb->prefix}mi_registration_events WHERE registration_id = %d ORDER BY id", $detail_id ), ARRAY_A );
		$payment_rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}mi_payments WHERE registration_id = %d ORDER BY effective_at", $detail_id ), ARRAY_A );
		return array( $participants, $registration_items, $registration_events, $payment_rows );
	}

	public function workspace_registration( $registration_id ) {
		$wpdb = $this->db;
		$table = $wpdb->prefix . 'mi_registrations';
		return $wpdb->get_row( $wpdb->prepare( "SELECT event_id, workspace_status FROM {$table} WHERE id = %d", $registration_id ), ARRAY_A );
	}

	public function registration_export( $scope, $event_id, $workspace_filter, $search ) {
		$wpdb = $this->db;
		$allowed_events = 'ALL' === $scope ? array() : $scope;
		$conditions = array();
		$parameters = array();
		if ( in_array( $workspace_filter, array( 'PENDING', 'SYNCED' ), true ) ) {
			$conditions[] = 'r.workspace_status = %s';
			$parameters[] = $workspace_filter;
		}
		if ( $event_id ) {
			$conditions[] = 'r.event_id = %d';
			$parameters[] = $event_id;
		} elseif ( 'ALL' !== $scope ) {
			$conditions[] = 'r.event_id IN (' . implode( ',', array_map( 'absint', $allowed_events ?: array( 0 ) ) ) . ')';
		}

		$where = $conditions ? 'WHERE ' . implode( ' AND ', $conditions ) : '';
		if ( $parameters ) {
			$where = $wpdb->prepare( $where, $parameters );
		}
		if ( '' !== $search ) $where .= ( $where ? ' AND ' : 'WHERE ' ) . MI_Booking_Search::sql( $search, $wpdb );
		$registrations = $wpdb->prefix . 'mi_registrations';
		$participants = $wpdb->prefix . 'mi_participants';
		return function ( $cursor ) use ( $wpdb, $where, $registrations, $participants ) {
			$page_where = $where;
			if ( $cursor ) $page_where .= ( $page_where ? ' AND ' : 'WHERE ' ) . $wpdb->prepare( '(r.id < %d OR (r.id = %d AND p.id > %d))', $cursor['id'], $cursor['id'], $cursor['participant_id'] );
			return $this->export_rows( "SELECT r.id, COALESCE(p.id,0) AS participant_id, r.order_code, r.event_id, r.status, r.workspace_status, r.buyer_first_name, r.buyer_last_name, r.buyer_email, r.buyer_phone, r.special_requests, r.economic_mode, r.total_cents, r.initial_due_cents, r.balance_cents, r.order_options_json, r.privacy_consent_id, r.privacy_policy_version, r.privacy_accepted_at, r.created_at, p.ticket_type_code, p.first_name, p.last_name, p.extra_json, p.options_json, p.status AS participant_status FROM {$registrations} r LEFT JOIN {$participants} p ON p.registration_id = r.id {$page_where} ORDER BY r.id DESC, p.id ASC LIMIT 500" );
		};
	}

	public function outbox( $scope, $detail_id ) {
		$wpdb = $this->db;
		$table = $wpdb->prefix . 'mi_email_outbox';
		$registrations = $wpdb->prefix . 'mi_registrations';
		// Gli avvisi evento hanno registration_id=0; l'ambito si ricava dall'istantanea salvata.
		$event_expression = "COALESCE(r.event_id, CASE WHEN JSON_VALID(o.payload_json) THEN CAST(JSON_UNQUOTE(JSON_EXTRACT(o.payload_json, '$.event_id')) AS UNSIGNED) ELSE 0 END)";
		if ( 'ALL' === $scope ) {
			$where = '';
		} else {
			$allowed_events = $scope;
			$where = 'WHERE ' . $event_expression . ' IN (' . implode( ',', array_map( 'absint', $allowed_events ?: array( 0 ) ) ) . ')';
		}
		$rows = $wpdb->get_results( "SELECT o.id, o.registration_id, o.recipient, o.template_type, o.status, o.attempts, o.last_error, o.sent_at, o.created_at FROM {$table} o LEFT JOIN {$registrations} r ON r.id = o.registration_id {$where} ORDER BY o.id DESC LIMIT 100", ARRAY_A );
		$detail = null;
		if ( $detail_id ) {
			$detail = $wpdb->get_row( $wpdb->prepare( "SELECT o.*, {$event_expression} AS event_id FROM {$table} o LEFT JOIN {$registrations} r ON r.id = o.registration_id WHERE o.id = %d", $detail_id ), ARRAY_A );
		}
		return array( $rows, $detail );
	}

	public function activity_can_change( $post_id ) {
		$wpdb = $this->db;
		return ! (bool) $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM {$wpdb->prefix}mi_registrations WHERE event_id = %d LIMIT 1", $post_id ) );
	}
}

<?php
defined( 'ABSPATH' ) || exit;
require_once __DIR__ . '/class-mi-booking-search.php';

/** Ricerca trasversale negli eventi già autorizzati dal servizio. */
final class MI_Management_People_Repository {
	private $db;
	const PAGE_SIZE = 30;

	public function __construct( $db ) {
		$this->db = $db;
	}

	public function search( array $event_ids, $query, $offset, $include_closed, $status, $sort ) {
		$wpdb = $this->db;
		if ( ! $event_ids ) return array();
		$event_ids = array_map( 'intval', $event_ids );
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
		// Una riga in più segnala la pagina successiva senza una seconda query.
		$limit = self::PAGE_SIZE + 1;
		$rows = $wpdb->get_results( "SELECT p.id,p.first_name,p.last_name,p.status,r.status AS booking_status,r.order_code,r.event_id,r.created_at,(SELECT COUNT(*) FROM {$wpdb->prefix}mi_participants sibling WHERE sibling.registration_id=r.id AND sibling.id<=p.id) AS number FROM {$wpdb->prefix}mi_participants p JOIN {$wpdb->prefix}mi_registrations r ON r.id=p.registration_id WHERE $where ORDER BY $order LIMIT $offset,$limit", ARRAY_A );
		if ( $wpdb->last_error ) return new WP_Error( 'mi_search', 'Ricerca non disponibile.' );
		return $rows;
	}
}

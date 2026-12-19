<?php
defined( 'ABSPATH' ) || exit;

interface MI_Registration_Counts {
	public function event_counts( $event_id );
	public function ticket_counts( $event_id );
	public function counts_failed();
}

final class MI_Registration_Availability {
	private $counts;

	public function __construct( MI_Registration_Counts $counts ) {
		$this->counts = $counts;
	}

	public function availability( $event ) {
		$event_id = absint( $event['id'] ?? 0 );
		$capacity = max( 1, absint( $event['capacity'] ?? 1 ) );
		$confirmed = 0;
		$waitlisted = 0;
		if ( $event_id ) {
			$counter = $this->counts->event_counts( $event_id );
			if ( $this->counts->counts_failed() ) return self::availability_error();
			$confirmed = max( 0, (int) ( $counter['confirmed_count'] ?? 0 ) );
			$waitlisted = max( 0, (int) ( $counter['waitlisted_count'] ?? 0 ) );
		}
		$remaining = max( 0, $capacity - $confirmed );
		$ticket_availability = array();
		$any_ticket_available = false;
		if ( $event_id ) {
			$rows = $this->counts->ticket_counts( $event_id );
			if ( $this->counts->counts_failed() || ! is_array( $rows ) ) return self::availability_error();
			$indexed = array();
			foreach ( $rows as $row ) {
				$indexed[ $row['ticket_type_code'] ] = $row;
			}
			foreach ( (array) ( $event['ticket_types'] ?? array() ) as $ticket ) {
				$code = (string) $ticket['code'];
				$type_capacity = absint( $ticket['capacity'] ?? 0 );
				$type_confirmed = (int) ( $indexed[ $code ]['confirmed_count'] ?? 0 );
				$type_remaining = $type_capacity ? max( 0, $type_capacity - $type_confirmed ) : null;
				if ( null === $type_remaining || $type_remaining > 0 ) {
					$any_ticket_available = true;
				}
				$ticket_availability[ $code ] = array( 'capacity' => $type_capacity, 'confirmed' => $type_confirmed, 'waitlisted' => (int) ( $indexed[ $code ]['waitlisted_count'] ?? 0 ), 'remaining' => $type_remaining );
			}
		}
		$waitlist_capacity = min( 10000, max( 1, absint( $event['waitlist_capacity'] ?? 20 ) ) );
		$waitlist_remaining = max( 0, $waitlist_capacity - $waitlisted );
		return array( 'capacity' => $capacity, 'confirmed' => $confirmed, 'waitlisted' => $waitlisted, 'waitlist_capacity' => $waitlist_capacity, 'waitlist_remaining' => $waitlist_remaining, 'remaining' => $remaining, 'full' => 0 === $remaining || ( ! empty( $event['ticket_types'] ) && ! $any_ticket_available ), 'ticket_types' => $ticket_availability );
	}

	private static function availability_error() {
		return new WP_Error( 'mi_availability_unavailable', 'Disponibilità dei posti temporaneamente non verificabile. Riprova tra poco.', array( 'status' => 503 ) );
	}
}

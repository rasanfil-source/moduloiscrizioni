<?php

defined( 'ABSPATH' ) || exit;

/**
 * Prepares and renders the selected event card in the management portal.
 */
final class MI_Portal_Event_Card {
	public static function render( $event_id, $active_count, $registration_count, $list_url, $portal_base_url, $first_payment_deadline ) {
		$event_id = absint( $event_id );
		$event = get_post( $event_id );
		if ( ! $event || ! MI_Access::can_access_event( $event_id ) ) {
			return;
		}

		$starts_at = (string) get_post_meta( $event_id, '_mi_event_starts_at', true );
		$opens_at = (string) get_post_meta( $event_id, '_mi_registration_opens_at', true );
		$configured_closes_at = (string) get_post_meta( $event_id, '_mi_registration_closes_at', true );
		$closes_at = MI_Registration_Service::effective_registration_closing( array(
			'closes_at' => $configured_closes_at,
			'economic_mode' => (string) get_post_meta( $event_id, '_mi_economic_mode', true ),
			'payment_deadline_at' => (string) ( get_post_meta( $event_id, '_mi_payment_deadline_at', true ) ?: get_post_meta( $event_id, '_mi_full_payment_deadline_at', true ) ?: get_post_meta( $event_id, '_mi_deposit_deadline_at', true ) ),
		) );
		$location = (string) get_post_meta( $event_id, '_mi_event_location', true );
		$capacity = max( 1, absint( get_post_meta( $event_id, '_mi_capacity', true ) ) );
		$cancelled = (string) get_post_meta( $event_id, '_mi_event_cancelled_at', true );
		$expired = self::registration_deadline_passed( $closes_at );
		$registration_url = 'publish' === $event->post_status ? esc_url( MI_Shortcode::url_iscrizione( $event_id ) ) : '';

		if ( null === $active_count || null === $registration_count ) {
			global $wpdb;
			$totals = $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(*) AS total_count,SUM(CASE WHEN status IN ('CONFIRMED','PENDING_PAYMENT','TRAVEL_PENDING','WAITLISTED','WAITLIST_OFFERED') AND capacity_released_at IS NULL THEN 1 ELSE 0 END) AS active_count FROM {$wpdb->prefix}mi_registrations WHERE event_id=%d", $event_id ), ARRAY_A );
			$active_count = (int) ( $totals['active_count'] ?? 0 );
			$registration_count = (int) ( $totals['total_count'] ?? 0 );
		}

		require dirname( __DIR__ ) . '/templates/portal-event-card.php';
	}

	private static function registration_deadline_passed( $value ) {
		if ( ! $value ) {
			return false;
		}
		$date = DateTimeImmutable::createFromFormat( '!Y-m-d\TH:i', (string) $value, wp_timezone() );
		return $date instanceof DateTimeImmutable && $date->getTimestamp() < current_time( 'timestamp', true );
	}
}

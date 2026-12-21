<?php
defined( 'ABSPATH' ) || exit;

final class MI_Payment_History {
	public static function checked_for_registration( $registration_id ) {
		global $wpdb;
		$history = self::for_registration( $registration_id );
		if ( $wpdb->last_error ) throw new RuntimeException( 'Lettura del registro non disponibile.' );
		return $history;
	}

	/** Preserve insertion order for allocation and reversal calculations. */
	public static function for_registration( $registration_id ) {
		global $wpdb;
		return $wpdb->get_results(
			$wpdb->prepare( "SELECT * FROM {$wpdb->prefix}mi_payments WHERE registration_id=%d ORDER BY id", $registration_id ),
			ARRAY_A
		);
	}
}

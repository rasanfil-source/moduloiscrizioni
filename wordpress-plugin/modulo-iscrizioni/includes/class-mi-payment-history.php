<?php
defined( 'ABSPATH' ) || exit;

final class MI_Payment_History {
	/** Preserve insertion order for allocation and reversal calculations. */
	public static function for_registration( $registration_id ) {
		global $wpdb;
		return $wpdb->get_results(
			$wpdb->prepare( "SELECT * FROM {$wpdb->prefix}mi_payments WHERE registration_id=%d ORDER BY id", $registration_id ),
			ARRAY_A
		);
	}
}

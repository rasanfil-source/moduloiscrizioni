<?php
defined( 'ABSPATH' ) || exit;

/** Reading the previously accepted dates keeps historical events editable. */
final class MI_Event_Payment_Schedule {
	public static function stored( $event_id, $mode ) {
		$dates = array( 'full' => '', 'deposit' => '', 'balance' => '' );
		if ( ! $event_id ) return $dates;
		$stored_mode = (string) get_post_meta( $event_id, '_mi_economic_mode', true );
		if ( '' !== $stored_mode && $stored_mode !== $mode ) return $dates;
		if ( 'FULL_PAYMENT' === $mode ) {
			$dates['full'] = (string) ( get_post_meta( $event_id, '_mi_full_payment_deadline_at', true ) ?: get_post_meta( $event_id, '_mi_payment_deadline_at', true ) );
		} elseif ( 'DEPOSIT_BALANCE' === $mode ) {
			$dates['deposit'] = (string) ( get_post_meta( $event_id, '_mi_deposit_deadline_at', true ) ?: get_post_meta( $event_id, '_mi_payment_deadline_at', true ) );
			$dates['balance'] = (string) get_post_meta( $event_id, '_mi_balance_deadline_at', true );
		}
		return $dates;
	}
}

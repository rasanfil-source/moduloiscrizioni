<?php
/** Doppio della coda email per i test isolati del registro pagamenti. */
if ( ! class_exists( 'MI_Payment_Receipt_Email' ) ) {
	class MI_Payment_Receipt_Email {
		public static $queued = array();
		public static function enqueue( array $registration, array $payment, $payment_id, array $history ) {
			self::$queued[] = array( $registration, $payment, $payment_id, $history );
		}
	}
}

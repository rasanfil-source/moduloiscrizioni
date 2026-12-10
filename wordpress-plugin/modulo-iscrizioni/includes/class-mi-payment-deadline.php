<?php
defined( 'ABSPATH' ) || exit;

/** Scadenza della prossima rata. Le date della prenotazione sono UTC, quelle dell'evento locali. */
final class MI_Payment_Deadline {
	public static function balance_awaits_definition( $mode, $definition, $balance, $deposit_missing ) {
		return 'DEPOSIT_BALANCE' === $mode && 0 === $deposit_missing
			&& ( 'PENDING' === $definition || ( 'DEFINED' !== $definition && 0 === $balance ) );
	}

	public static function next_utc( array $registration, $balance, $deposit_missing ) {
		if ( $balance <= 0 || ! in_array( $registration['status'] ?? '', array( 'CONFIRMED', 'PENDING_PAYMENT' ), true ) ) return '';
		$mode = $registration['economic_mode'] ?? '';
		if ( ! in_array( $mode, array( 'FULL_PAYMENT', 'DEPOSIT_BALANCE' ), true ) ) return '';
		$utc = new DateTimeZone( 'UTC' );
		$format = 'Y-m-d H:i:s';
		$zone = $utc;
		$value = $registration['payment_deadline_at'] ?? '';
		if ( 'DEPOSIT_BALANCE' === $mode ) {
			if ( null === $deposit_missing ) return '';
			if ( 0 === (int) $deposit_missing ) {
				$snapshot = json_decode( $registration['snapshot_json'] ?? '{}', true );
				$value = $snapshot['event']['payment_deadline_balance_at'] ?? get_post_meta( $registration['event_id'], '_mi_balance_deadline_at', true );
				if ( ! $value ) return '';
				$format = 'Y-m-d\TH:i';
				$zone = wp_timezone();
			}
		}
		if ( ! is_string( $value ) || '' === $value ) return '';
		$date = DateTimeImmutable::createFromFormat( '!' . $format, $value, $zone );
		return $date && $date->format( $format ) === $value ? $date->setTimezone( $utc )->format( 'Y-m-d H:i:s' ) : '';
	}

	public static function display( $utc ) {
		if ( ! $utc ) return '';
		return ( new DateTimeImmutable( $utc, new DateTimeZone( 'UTC' ) ) )->setTimezone( wp_timezone() )->format( 'd/m/Y, H:i' );
	}
}

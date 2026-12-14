<?php
defined( 'ABSPATH' ) || exit;

/** I codici sono quelli pubblici della prenotazione, mai token di gestione. */
final class MI_Payment_Reference {
	public static function single( $code, $stage ) {
		return self::combine( array( $code => array( $stage => 1 ) ) );
	}

	private static function label( $stages ) {
		if ( isset( $stages['full'] ) ) return 'Quota';
		if ( isset( $stages['deposit'], $stages['balance'] ) ) return 'Caparra e saldo';
		return isset( $stages['deposit'] ) ? 'Caparra' : 'Saldo';
	}

	/** Importi in centesimi per codice e rata corrente, esclusi i saldi futuri. */
	public static function combine( array $orders ) {
		if ( ! $orders ) return '';
		ksort( $orders, SORT_STRING );
		$stages = array();
		foreach ( $orders as $amounts ) $stages += $amounts;
		$codes = trim( implode( ' ', array_keys( $orders ) ) );
		$reference = ( $codes ? $codes . ' - ' : '' ) . self::label( $stages );
		if ( strlen( $reference ) <= 140 ) return $reference;
		$lines = array( 'Effettuare bonifici separati' );
		foreach ( $orders as $code => $amounts ) {
			$lines[] = number_format( array_sum( $amounts ) / 100, 2, ',', '.' ) . ' €: ' . $code . ' - ' . self::label( $amounts );
		}
		return implode( "\n", $lines );
	}
}

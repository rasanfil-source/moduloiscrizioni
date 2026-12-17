<?php
defined( 'ABSPATH' ) || exit;

final class MI_Email_Date {
	public static function utc( $value, $include_time = true ) {
		if ( ! $value ) return '';
		try {
			$date = new DateTimeImmutable( $value, new DateTimeZone( 'UTC' ) );
			return self::format( $date->setTimezone( wp_timezone() ), $include_time );
		} catch ( Exception $error ) {
			return '';
		}
	}

	public static function articolo( $date ) {
		return ( preg_match( '/^(?:1º?|8|11)(?:\s|\/)/u', $date ) ? 'l’' : 'il ' ) . $date;
	}

	public static function format( DateTimeImmutable $date, $include_time = true ) {
		$months = array( 'gennaio', 'febbraio', 'marzo', 'aprile', 'maggio', 'giugno', 'luglio', 'agosto', 'settembre', 'ottobre', 'novembre', 'dicembre' );
		return ( '1' === $date->format( 'j' ) ? '1º' : $date->format( 'j' ) ) . ' ' . $months[ (int) $date->format( 'n' ) - 1 ] . $date->format( $include_time ? ' Y, \o\r\e H:i' : ' Y' );
	}
}

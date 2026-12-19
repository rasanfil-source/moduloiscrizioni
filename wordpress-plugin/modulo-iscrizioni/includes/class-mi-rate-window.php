<?php

defined( 'ABSPATH' ) || exit;

final class MI_Rate_Window {
	const LOCK_WAIT_SECONDS = 5;

	/** Reserve one request in a rolling window. A database or cache error denies admission. */
	public static function consume( $base, $seconds, $limit, $now_ms = null ) {
		global $wpdb;
		$seconds = absint( $seconds );
		$limit = absint( $limit );
		if ( ! $seconds || ! $limit ) return false;
		$key = 'mi_rate_window_' . hash( 'sha256', (string) $base . '|' . $seconds );
		$lock = 'mi_rate_' . md5( $wpdb->options . ':' . $key );
		// The critical section contains only the counter read/write; a short burst
		// of parallel public requests should wait instead of receiving an avoidable 503.
		if ( 1 !== (int) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', $lock, self::LOCK_WAIT_SECONDS ) ) ) return false;
		try {
			// Use admission time: a later arrival may have acquired the lock first.
			$now_ms = null === $now_ms ? (int) floor( microtime( true ) * 1000 ) : (int) $now_ms;
			$cutoff = $now_ms - $seconds * 1000;
			if ( wp_using_ext_object_cache() ) {
				$history = wp_cache_get( $key, 'transient', true );
				if ( false !== $history && ! is_array( $history ) ) return false;
				$history = self::recent( is_array( $history ) ? $history : array(), $cutoff, $now_ms );
				if ( count( $history ) >= $limit ) return false;
				$history[] = $now_ms;
				return wp_cache_set( $key, $history, 'transient', $seconds );
			}
			// Read and write the transient rows directly: a waiting request may have stale option caches.
			$name = '_transient_' . $key;
			$stored = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name=%s", $name ) );
			if ( $wpdb->last_error ) return false;
			$history = null === $stored ? array() : json_decode( (string) $stored, true );
			if ( ! is_array( $history ) ) return false;
			$history = self::recent( $history, $cutoff, $now_ms );
			if ( count( $history ) >= $limit ) return false;
			$history[] = $now_ms;
			$encoded = wp_json_encode( $history );
			if ( ! is_string( $encoded ) ) return false;
			$write = $wpdb->query( $wpdb->prepare(
				"INSERT INTO {$wpdb->options} (option_name,option_value,autoload) VALUES (%s,%d,'no'),(%s,%s,'no')
				ON DUPLICATE KEY UPDATE option_value=VALUES(option_value),autoload='no'",
				'_transient_timeout_' . $key,
				time() + $seconds,
				$name,
				$encoded
			) );
			return false !== $write;
		} finally {
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
		}
	}

	private static function recent( array $history, $cutoff, $now_ms ) {
		$history = array_filter( $history, static function ( $timestamp ) use ( $cutoff, $now_ms ) {
			return ( is_int( $timestamp ) || ( is_string( $timestamp ) && ctype_digit( $timestamp ) ) ) && (int) $timestamp > $cutoff && (int) $timestamp <= $now_ms;
		} );
		return array_values( array_map( 'intval', $history ) );
	}

	public static function key( $base, $seconds, $timestamp = null ) {
		return $base . '_' . intdiv( $timestamp ?? time(), $seconds );
	}
}

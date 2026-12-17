<?php

defined( 'ABSPATH' ) || exit;

final class MI_Rate_Window {
	/** Reserve one request in the current fixed window. A database or cache error denies admission. */
	public static function consume( $base, $seconds, $limit ) {
		global $wpdb;
		$key = self::key( $base, $seconds );
		$lock = 'mi_rate_' . md5( $wpdb->options . ':' . $key );
		if ( 1 !== (int) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 2)', $lock ) ) ) return false;
		try {
			if ( wp_using_ext_object_cache() ) {
				$count = (int) wp_cache_get( $key, 'transient', true );
				return $count < $limit && wp_cache_set( $key, $count + 1, 'transient', $seconds );
			}
			// Read and write the transient rows directly: a waiting request may have stale option caches.
			$name = '_transient_' . $key;
			$count = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name=%s", $name ) );
			if ( $wpdb->last_error || (int) $count >= $limit ) return false;
			if ( null === $count ) {
				$timeout = $wpdb->query( $wpdb->prepare(
					"INSERT INTO {$wpdb->options} (option_name,option_value,autoload) VALUES (%s,%d,'no')
					ON DUPLICATE KEY UPDATE option_value=VALUES(option_value)", '_transient_timeout_' . $key, time() + $seconds
				) );
				return false !== $timeout && 1 === $wpdb->insert( $wpdb->options, array( 'option_name' => $name, 'option_value' => 1, 'autoload' => 'no' ) );
			}
			return 1 === $wpdb->update( $wpdb->options, array( 'option_value' => (int) $count + 1 ), array( 'option_name' => $name ) );
		} finally {
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
		}
	}

	public static function key( $base, $seconds, $timestamp = null ) {
		return $base . '_' . intdiv( $timestamp ?? time(), $seconds );
	}
}

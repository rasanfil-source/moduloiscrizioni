<?php
defined( 'ABSPATH' ) || exit;

final class MI_Email_Job_Store {
	public static function scheduled_ids( $owner ) {
		global $wpdb;
		$prefix = $wpdb->esc_like( 'mi_email_scheduled_' . ( $owner ? $owner . '_' : '' ) ) . '%';
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name LIKE %s", $prefix ) );
		return $ids;
	}

	public static function pending( $test, $cursor ) {
		global $wpdb;
		$tests = $wpdb->esc_like( 'mi_email_pending_test_' ) . '%';
		$prefix = $test ? $tests : $wpdb->esc_like( 'mi_email_pending_' ) . '%';
		$exclude = $test ? '' : ' AND option_name NOT LIKE %s';
		$ids = $wpdb->get_results( $wpdb->prepare(
			"SELECT option_id,option_value FROM {$wpdb->options} WHERE option_name LIKE %s" . $exclude . " ORDER BY (option_id > %d) DESC,option_id LIMIT 101",
			$test ? array( $prefix, $cursor ) : array( $prefix, $tests, $cursor )
		), ARRAY_A );
		return $ids;
	}

	public static function delivery( array $keys ) {
		global $wpdb;
		$placeholders = implode( ',', array_fill( 0, count( $keys ), '%s' ) );
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT status,COUNT(*) AS total,MAX(last_error) AS last_error FROM {$wpdb->prefix}mi_email_outbox WHERE origin_key IN ({$placeholders}) GROUP BY status", $keys ), ARRAY_A );
		if ( $wpdb->last_error || ! is_array( $rows ) ) return false;
		return $rows;
	}

	public static function cleanup_candidates( $cursor ) {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT option_id,option_name FROM {$wpdb->options} WHERE option_name LIKE %s AND option_id>%d ORDER BY option_id LIMIT 100", $wpdb->esc_like( 'mi_email_job_' ) . '%', $cursor ), ARRAY_A );
		if ( $wpdb->last_error || ! is_array( $rows ) ) return false;
		return $rows;
	}

	public static function acquire() {
		global $wpdb;
		$lock = 'mi_mail_worker_' . md5( $wpdb->prefix );
		return 1 === (int) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 0)', $lock ) );
	}

	public static function release() {
		global $wpdb;
		$lock = 'mi_mail_worker_' . md5( $wpdb->prefix );
		$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
	}
}

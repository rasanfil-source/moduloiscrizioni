<?php
// CLI only, using the synthetic phase-0 WordPress copy. Workers share a unique run id.
if ( PHP_SAPI !== 'cli' || $argc !== 6 ) exit( 2 );
require $argv[1] . '/wp-load.php';
list( , $root, $run, $mode, $action, $worker ) = $argv;
if ( wp_get_environment_type() !== 'local' || DB_NAME !== 'mi_preview136' || ! WP_HTTP_BLOCK_EXTERNAL ) exit( 2 );
$seconds = $mode === 'saldo' ? 300 : 900;
$limit = $mode === 'saldo' ? 120 : 10;
$base = 'mi_test_rate_' . md5( $run . $mode );
$key = MI_Rate_Window::key( $base, $seconds );
if ( $action === 'init' || $action === 'zero' ) {
	set_transient( $key, $action === 'zero' ? 0 : $limit - 1, $seconds );
} elseif ( $action === 'worker' ) {
	$barrier = sys_get_temp_dir() . '/mi-rate-' . md5( $run . $mode );
	file_put_contents( $barrier . '-' . $worker, '1' );
	$deadline = microtime( true ) + 30;
	while ( count( glob( $barrier . '-*' ) ) < 2 ) {
		if ( microtime( true ) > $deadline ) exit( 3 );
		usleep( 1000 );
	}
	echo MI_Rate_Window::consume( $base, $seconds, $limit ) ? 'accepted' : 'denied';
} elseif ( $action === 'check' || $action === 'pair' ) {
	if ( (int) get_transient( $key ) !== ( $action === 'pair' ? 2 : $limit ) ) exit( 4 );
	if ( $action === 'check' && MI_Rate_Window::consume( $base, $seconds, $limit ) ) exit( 4 );
	delete_transient( $key );
	foreach ( glob( sys_get_temp_dir() . '/mi-rate-' . md5( $run . $mode ) . '-*' ) as $marker ) unlink( $marker );
	if ( $action === 'pair' ) { echo "count=2\n"; exit; }
	foreach ( array( 'originale', 'atomico' ) as $method ) {
		$samples = array();
		for ( $i = 0; $i < 41; ++$i ) {
			set_transient( $key, 1, $seconds );
			$start = hrtime( true );
			if ( $method === 'originale' ) {
				$count = (int) get_transient( $key );
				if ( $count < $limit ) set_transient( $key, $count + 1, $seconds );
			} elseif ( ! MI_Rate_Window::consume( $base, $seconds, $limit ) ) exit( 5 );
			if ( $i ) $samples[] = (hrtime( true ) - $start) / 1e6;
			delete_transient( $key );
		}
		sort( $samples );
		printf( "%s %s median %.3f ms p95 %.3f ms\n", $mode, $method, ($samples[19]+$samples[20])/2, $samples[37] );
	}
	if ( ! MI_Rate_Window::consume( $base, $seconds, $limit ) ) exit( 6 );
	delete_transient( $key );
}

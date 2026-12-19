<?php
define( 'ABSPATH', __DIR__ );
define( 'ARRAY_A', 'ARRAY_A' );
function wp_using_ext_object_cache() { return false; }
require __DIR__ . '/innodb-fixture.php';
require __DIR__ . '/../modulo-iscrizioni/includes/class-mi-rate-window.php';

class RateWindowDatabaseAdapter extends DatabaseAdapter {
	public $options = 'wp_options';
}

$wpdb = new RateWindowDatabaseAdapter();
if ( ! $wpdb->db->select_db( 'mi_ledger_test' ) ) throw new RuntimeException( 'Database di prova non disponibile.' );
$worker = $argv[1] ?? '';
$base = 'concurrent-rate-window-test';
$key = 'mi_rate_window_' . hash( 'sha256', $base . '|60' );
$name = '_transient_' . $key;
$timeout = '_transient_timeout_' . $key;

if ( 'worker' === $worker ) {
	echo MI_Rate_Window::consume( $base, 60, 5 ) ? '1' : '0';
	exit;
}

$wpdb->query( "CREATE TABLE IF NOT EXISTS wp_options (option_id bigint unsigned NOT NULL AUTO_INCREMENT,option_name varchar(191) NOT NULL,option_value longtext NOT NULL,autoload varchar(20) NOT NULL DEFAULT 'yes',PRIMARY KEY(option_id),UNIQUE KEY option_name(option_name)) ENGINE=InnoDB" );
$wpdb->query( $wpdb->prepare( 'DELETE FROM wp_options WHERE option_name IN (%s,%s)', $name, $timeout ) );

$processes = array();
for ( $index = 0; $index < 12; $index++ ) {
	$command = array( PHP_BINARY, __FILE__, 'worker' );
	$pipes = array();
	$process = proc_open( $command, array( 0 => array( 'pipe', 'r' ), 1 => array( 'pipe', 'w' ), 2 => array( 'pipe', 'w' ) ), $pipes );
	if ( ! is_resource( $process ) ) throw new RuntimeException( 'Impossibile avviare il processo concorrente.' );
	fclose( $pipes[0] );
	$processes[] = array( $process, $pipes );
}

$accepted = 0;
foreach ( $processes as $entry ) {
	list( $process, $pipes ) = $entry;
	$output = stream_get_contents( $pipes[1] );
	$error = stream_get_contents( $pipes[2] );
	fclose( $pipes[1] );
	fclose( $pipes[2] );
	if ( 0 !== proc_close( $process ) ) throw new RuntimeException( 'Processo concorrente fallito: ' . $error );
	if ( '1' === trim( $output ) ) $accepted++;
}

$stored = json_decode( (string) $wpdb->get_var( $wpdb->prepare( 'SELECT option_value FROM wp_options WHERE option_name=%s', $name ) ), true );
if ( 5 !== $accepted || ! is_array( $stored ) || 5 !== count( $stored ) ) throw new RuntimeException( 'Il limite concorrente deve ammettere esattamente cinque richieste.' );
$wpdb->query( $wpdb->prepare( 'DELETE FROM wp_options WHERE option_name IN (%s,%s)', $name, $timeout ) );
echo "PASS MariaDB/InnoDB: 12 richieste concorrenti ammettono esattamente cinque ingressi.\n";

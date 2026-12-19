<?php
function wp_using_ext_object_cache() { return false; }
require __DIR__ . '/innodb-fixture.php';
require __DIR__ . '/../modulo-iscrizioni/includes/class-mi-rate-window.php';

class RateWindowDatabaseAdapter extends DatabaseAdapter {
	public $options = 'wp_options';
}

$wpdb = new RateWindowDatabaseAdapter();
if ( ! $wpdb->db->select_db( 'mi_ledger_test' ) ) throw new RuntimeException( 'Database di prova non disponibile.' );
$worker = $argv[1] ?? '';
$base = $argv[2] ?? 'concurrent-rate-window-test';
$key = 'mi_rate_window_' . hash( 'sha256', $base . '|60' );
$name = '_transient_' . $key;
$timeout = '_transient_timeout_' . $key;

if ( 'worker' === $worker ) {
	if ( isset( $argv[3] ) ) file_put_contents( $argv[3], 'ready' );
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
	$result = trim( $output );
	if ( ! in_array( $result, array( '0', '1' ), true ) ) {
		throw new RuntimeException( 'Risposta inattesa del processo concorrente: ' . $output . $error );
	}
	if ( '1' === $result ) $accepted++;
}

$stored = json_decode( (string) $wpdb->get_var( $wpdb->prepare( 'SELECT option_value FROM wp_options WHERE option_name=%s', $name ) ), true );
if ( 5 !== $accepted || ! is_array( $stored ) || 5 !== count( $stored ) ) {
	throw new RuntimeException( sprintf( 'Attese cinque richieste. Accettate %d, registrate %s.', $accepted, is_array( $stored ) ? count( $stored ) : 'non leggibili' ) );
}
$wpdb->query( $wpdb->prepare( 'DELETE FROM wp_options WHERE option_name IN (%s,%s)', $name, $timeout ) );

$wait_base = 'rate-window-lock-wait-test';
$wait_key = 'mi_rate_window_' . hash( 'sha256', $wait_base . '|60' );
$wait_lock = 'mi_rate_' . md5( $wpdb->options . ':' . $wait_key );
$wait_name = '_transient_' . $wait_key;
$wait_timeout = '_transient_timeout_' . $wait_key;
$wpdb->query( $wpdb->prepare( 'DELETE FROM wp_options WHERE option_name IN (%s,%s)', $wait_name, $wait_timeout ) );
if ( 1 !== (int) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 0)', $wait_lock ) ) ) throw new RuntimeException( 'Impossibile acquisire il lock di contesa.' );
$ready_file = tempnam( sys_get_temp_dir(), 'mi-rate-ready-' );
if ( false === $ready_file ) {
	$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $wait_lock ) );
	throw new RuntimeException( 'Impossibile creare il segnale di avvio.' );
}
unlink( $ready_file );
$pipes = array();
$process = proc_open( array( PHP_BINARY, __FILE__, 'worker', $wait_base, $ready_file ), array( 0 => array( 'pipe', 'r' ), 1 => array( 'pipe', 'w' ), 2 => array( 'pipe', 'w' ) ), $pipes );
if ( ! is_resource( $process ) ) {
	if ( file_exists( $ready_file ) ) unlink( $ready_file );
	$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $wait_lock ) );
	throw new RuntimeException( 'Impossibile avviare il processo in attesa.' );
}
fclose( $pipes[0] );
$ready_deadline = microtime( true ) + 5;
while ( ! file_exists( $ready_file ) && microtime( true ) < $ready_deadline ) usleep( 10000 );
if ( ! file_exists( $ready_file ) ) {
	$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $wait_lock ) );
	proc_terminate( $process );
	stream_get_contents( $pipes[1] );
	stream_get_contents( $pipes[2] );
	fclose( $pipes[1] );
	fclose( $pipes[2] );
	proc_close( $process );
	throw new RuntimeException( 'Il processo concorrente non ha raggiunto il contatore.' );
}
$started = microtime( true );
usleep( 2500000 );
$release_ms = (int) floor( microtime( true ) * 1000 );
$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $wait_lock ) );
$wait_output = stream_get_contents( $pipes[1] );
$wait_error = stream_get_contents( $pipes[2] );
fclose( $pipes[1] );
fclose( $pipes[2] );
$wait_exit = proc_close( $process );
$wait_seconds = microtime( true ) - $started;
if ( file_exists( $ready_file ) ) unlink( $ready_file );
if ( 0 !== $wait_exit || '1' !== trim( $wait_output ) || $wait_seconds < 2.4 || $wait_seconds >= 7 ) throw new RuntimeException( 'La richiesta non ha atteso il lock breve: ' . trim( $wait_error ) );
$wait_stored = json_decode( (string) $wpdb->get_var( $wpdb->prepare( 'SELECT option_value FROM wp_options WHERE option_name=%s', $wait_name ) ), true );
if ( ! is_array( $wait_stored ) || 1 !== count( $wait_stored ) ) throw new RuntimeException( 'La richiesta in attesa non ha aggiornato il contatore.' );
if ( $wait_stored[0] < $release_ms ) throw new RuntimeException( 'Richiesta datata prima del rilascio del lock.' );
$wpdb->query( $wpdb->prepare( 'DELETE FROM wp_options WHERE option_name IN (%s,%s)', $wait_name, $wait_timeout ) );
echo "PASS MariaDB/InnoDB: 12 richieste concorrenti ammettono esattamente cinque ingressi.\n";
echo "PASS MariaDB/InnoDB: un contatore attende oltre due secondi e completa senza rifiutare la richiesta.\n";

<?php
define( 'ABSPATH', __DIR__ );
define( 'ARRAY_A', 'ARRAY_A' );
require __DIR__ . '/../modulo-iscrizioni/includes/class-mi-travel-registration-repository.php';

$db = new class {
	public $prefix = 'local_', $last_error = '', $queries = array();
	public function prepare( $sql, ...$args ) { return vsprintf( $sql, $args ); }
	public function get_row( $sql, $format ) { $this->queries[] = $sql; return null; }
	public function get_var( $sql ) { $this->queries[] = $sql; return 0; }
	public function get_results( $sql, $format ) { $this->queries[] = $sql; return array(); }
};
$reader = new MI_Travel_Registration_Repository( $db );
foreach ( array( false, true ) as $locked ) {
	$db->queries = array();
	$reader->cancellation( 7, 42, $locked );
	$reader->confirmed( 42, $locked );
	if ( 2 !== count( $db->queries ) ) throw new Exception( 'Numero letture invito' );
	foreach ( $db->queries as $sql ) {
		if ( $locked !== (bool) preg_match( '/ FOR UPDATE$/', $sql ) || false === strpos( $sql, 'local_mi_registration_events' ) ) {
			throw new Exception( 'Connessione o lock invito' );
		}
	}
}
$db->last_error = 'errore simulato';
foreach ( array( 'participants' => array( 1 ), 'status' => array( 1 ), 'confirmed' => array( 42, true ), 'cancellation' => array( 7, 42, true ) ) as $method => $args ) {
	try { $reader->$method( ...$args ); } catch ( RuntimeException $error ) { continue; }
	throw new Exception( 'Errore non propagato: ' . $method );
}
echo "OK letture passaggi e lock inviti\n";

require __DIR__ . '/../modulo-iscrizioni/includes/class-mi-travel-repository.php';
$connection = new class {
	public $prefix = 'local_', $last_error = '', $log = array();
	public function query( $sql ) { $this->log[] = $sql; return 0; }
	public function update( $table, $data, $where ) { $this->log[] = array( $table, $where ); return 0; }
	public function insert( $table, $data ) { $this->log[] = $table; return false; }
};
$repo = new MI_Travel_Repository( $connection );
$repo->begin();
$repo->update_deposit( 18, 7, array( 'deposit_due_cents' => 100 ) );
try {
	$repo->insert_notice( array() );
	throw new Exception( 'Errore di inserimento ignorato' );
} catch ( RuntimeException $error ) {
	$repo->rollback();
}
if ( $connection->log !== array(
	'START TRANSACTION',
	array( 'local_mi_participants', array( 'id' => 7, 'registration_id' => 18 ) ),
	'local_mi_email_outbox',
	'ROLLBACK',
) ) throw new Exception( 'Sequenza o ambito della scrittura non coerente' );
echo "OK transazione passaggi e rollback della coda\n";

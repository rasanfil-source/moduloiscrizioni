<?php
// Database isolato della CI. Due connessioni distinte sullo stesso evento.
require __DIR__ . '/innodb-fixture.php';
require __DIR__ . '/../modulo-iscrizioni/includes/class-mi-registration-repository.php';

function verify_counter( $condition, $message ) {
    if ( ! $condition ) throw new RuntimeException( $message );
}

$writer = new DatabaseAdapter();
$reader = new DatabaseAdapter();
verify_counter( false !== $writer->query( 'CREATE DATABASE IF NOT EXISTS mi_registration_read_test' ), $writer->last_error );
foreach ( array( $writer, $reader ) as $connection ) {
    verify_counter( $connection->db->select_db( 'mi_registration_read_test' ), 'Database non disponibile' );
    $connection->prefix = 'fixture_';
}
$tables = array( 'fixture_mi_event_counters', 'fixture_mi_ticket_counters' );
foreach ( $tables as $table ) {
    $writer->query( "DROP TABLE IF EXISTS $table" );
    $ticket = $table === $tables[1];
    $columns = $ticket ? 'ticket_type_code varchar(32) NOT NULL,' : '';
    $key = $ticket ? 'event_id,ticket_type_code' : 'event_id';
    verify_counter( false !== $writer->query( "CREATE TABLE $table (event_id bigint NOT NULL, $columns confirmed_count int, waitlisted_count int, PRIMARY KEY ($key)) ENGINE=InnoDB" ), $writer->last_error );
    $code = $ticket ? "'standard'," : '';
    verify_counter( 2 === $writer->query( "INSERT INTO $table VALUES (12,$code 299,0),(13,$code 0,0)" ), 'Dati sintetici' );
}
$reader->query( 'SET SESSION innodb_lock_wait_timeout=1' );
$first = new MI_Registration_Repository( $writer );
$second = new MI_Registration_Repository( $reader );
$writer->query( 'START TRANSACTION' );
try {
    verify_counter( 299 === (int) $first->lock_event_counts( 12 )['confirmed_count'], 'Ultimo posto evento' );
    verify_counter( 299 === (int) $first->lock_ticket_counts( 12, 'standard' )['confirmed_count'], 'Ultimo posto tipologia' );
    foreach ( $tables as $table ) {
        $sql = "UPDATE $table SET confirmed_count=confirmed_count+1 WHERE event_id=";
        verify_counter( 1 === $reader->query( $sql . '13' ), 'Evento diverso bloccato' );
        verify_counter( false === $reader->query( $sql . '12' ) && 1205 === $reader->db->errno, 'Scrittura concorrente ammessa' );
        verify_counter( 1 === $writer->query( $sql . '12' ), 'Aggiornamento fallito' );
    }
    verify_counter( 299 === (int) $second->event_counts( 12 )['confirmed_count'], 'Lettura prima del commit' );
    verify_counter( false !== $writer->query( 'COMMIT' ), 'Commit fallito' );
    verify_counter( 300 === (int) $second->event_counts( 12 )['confirmed_count'], 'Capienza evento' );
    verify_counter( 300 === (int) $second->ticket_counts( 12 )[0]['confirmed_count'], 'Capienza tipologia' );
} finally {
    $writer->query( 'ROLLBACK' );
    foreach ( $tables as $table ) $writer->query( "DROP TABLE IF EXISTS $table" );
}
echo "PASS ultimo posto, isolamento e coerenza dei contatori\n";

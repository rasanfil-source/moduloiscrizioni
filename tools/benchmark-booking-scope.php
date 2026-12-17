<?php
// Solo MariaDB locale di prova. Tabelle temporanee della connessione, nessun dato operativo.
if ( PHP_SAPI !== 'cli' ) exit( 1 );
require __DIR__ . '/../wordpress-plugin/tests/innodb-fixture.php';
require __DIR__ . '/../wordpress-plugin/modulo-iscrizioni/includes/class-mi-booking-search.php';
$wpdb = new DatabaseAdapter();
if ( ! $wpdb->db->select_db( 'mi_ledger_test' ) ) throw new RuntimeException( 'Database di prova assente' );
function benchmark_query( $sql ) {
    global $wpdb;
    $result = $wpdb->query( $sql );
    if ( false === $result ) throw new RuntimeException( $wpdb->last_error );
    return $result;
}
function analyzed_reads( array $node ) {
    $reads = 0;
    if ( isset( $node['table_name'], $node['r_loops'], $node['r_rows'] ) ) {
        $reads += (int) round( $node['r_loops'] * $node['r_rows'] );
    }
    foreach ( $node as $child ) if ( is_array( $child ) ) $reads += analyzed_reads( $child );
    return $reads;
}
$schema = file_get_contents( __DIR__ . '/../wordpress-plugin/modulo-iscrizioni/includes/class-mi-activator.php' );
$candidate = $argv[1] ?? '';
if ( $candidate ) {
    require __DIR__ . '/benchmark-booking-328143.php';
    if ( '--integrata' !== $candidate ) require $candidate;
}
foreach ( array( 'registrations', 'participants' ) as $table ) {
    if ( ! preg_match( '/CREATE TABLE \{\$' . $table . '\} \((.*?)\) ENGINE=InnoDB/s', $schema, $matches ) ) throw new RuntimeException( 'Schema mancante' );
    benchmark_query( "CREATE TEMPORARY TABLE wp_mi_$table (" . $matches[1] . ') ENGINE=InnoDB' );
}
benchmark_query( "INSERT INTO wp_mi_registrations (id,event_id,order_code,status,buyer_first_name,buyer_last_name,buyer_email,buyer_phone,total_qty,idempotency_key,created_at,snapshot_json)
    SELECT seq,1+MOD(seq-1,10),CONCAT('O',seq),'CONFIRMED','Ada',CONCAT('Cliente',seq),'demo@example.invalid','000',1,CONCAT('k',seq),NOW(),'{}' FROM seq_1_to_10000" );
benchmark_query( "INSERT INTO wp_mi_participants (registration_id,first_name,last_name,extra_json)
    SELECT seq,'Ada',CONCAT('Persona',seq),'{\"email\":\"demo@example.invalid\"}' FROM seq_1_to_10000" );
foreach ( array( 'Assente', 'Persona' ) as $term ) {
    $match = $candidate ? Baseline_Search::sql( $term ) : MI_Booking_Search::sql( $term );
    foreach ( array( 'evento'=>'r.event_id=1', 'archivio'=>'1=1' ) as $scope=>$filter ) {
        $sql = "SELECT r.id FROM wp_mi_registrations r WHERE $filter AND $match ORDER BY r.buyer_last_name,r.buyer_first_name,r.id LIMIT 100";
        $variants = array( 'base' => $sql );
        if ( $candidate ) {
            $class = '--integrata' === $candidate ? 'MI_Booking_Search' : 'Candidate_Search';
            $variants[$candidate === '--integrata' ? 'integrata' : 'candidata'] = str_replace( $match, $class::sql( $term ), $sql );
        }
        $samples = array();
        $peaks = array();
        for ( $i=0; $i<=40; $i++ ) {
            $expected = null;
            foreach ( $i % 2 ? $variants : array_reverse( $variants, true ) as $label => $statement ) {
                memory_reset_peak_usage();
                $start = hrtime( true );
                $rows = benchmark_query( $statement )->fetch_all();
                $elapsed = ( hrtime( true ) - $start ) / 1e6;
                $peak = memory_get_peak_usage();
                if ( $i ) {
                    $samples[$label][] = $elapsed;
                    $peaks[$label][] = $peak;
                }
                if ( count( $rows ) !== ( 'Persona' === $term ? 100 : 0 ) || ( null !== $expected && $expected !== $rows ) ) throw new RuntimeException( 'Risultati inattesi' );
                $expected = $rows;
            }
        }
        foreach ( $samples as $label => $times ) {
            sort( $times );
            $plan = json_decode( benchmark_query( 'ANALYZE FORMAT=JSON ' . $variants[$label] )->fetch_row()[0], true, 512, JSON_THROW_ON_ERROR );
            echo json_encode( array( 'term'=>$term, 'scope'=>$scope, 'variant'=>$label, 'p50'=>round(($times[19]+$times[20])/2,3), 'p95'=>round($times[37],3), 'rows'=>analyzed_reads($plan), 'peak'=>max($peaks[$label]) ) ), PHP_EOL;
        }
    }
}

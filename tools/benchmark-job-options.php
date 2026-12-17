<?php
// MariaDB locale, tabella temporanea privata della connessione.
if ( PHP_SAPI !== 'cli' ) exit( 1 );
require __DIR__ . '/../wordpress-plugin/tests/innodb-fixture.php';
$wpdb = new DatabaseAdapter();
$wpdb->db->select_db( 'mi_ledger_test' );
mysqli_report( MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT );
$db = $wpdb->db;
$db->query( 'CREATE TEMPORARY TABLE benchmark_options (option_id bigint unsigned PRIMARY KEY,option_name varchar(191) UNIQUE,option_value longtext) ENGINE=InnoDB' );
foreach ( array( 1000, 10000 ) as $size ) {
    $db->query( 'TRUNCATE TABLE benchmark_options' );
    $db->query( "INSERT INTO benchmark_options SELECT seq, CONCAT(CASE MOD(seq,100) WHEN 0 THEN 'mi_delete_event_' WHEN 1 THEN 'mi_email_pending_' WHEN 2 THEN 'mi_email_pending_test_' ELSE 'option_' END,seq),REPEAT('a',128) FROM seq_1_to_$size" );
    $pending = $wpdb->esc_like( 'mi_email_pending_' ) . '%';
    $test = $wpdb->esc_like( 'mi_email_pending_test_' ) . '%';
    $queries = array(
        'email' => $wpdb->prepare( 'SELECT option_id,option_value FROM benchmark_options WHERE option_name LIKE %s AND (option_id > %d OR option_name LIKE %s) ORDER BY (option_name LIKE %s) DESC,option_id LIMIT 10', $pending, 0, $test, $test ),
        'eliminazioni' => "SELECT option_name,option_value FROM benchmark_options WHERE option_name LIKE 'mi_delete_event_%'",
    );
    foreach ( $queries as $name => $sql ) {
        $plan = $db->query( 'EXPLAIN ' . $sql )->fetch_assoc();
        $samples = array();
        for ( $i = 0; $i <= 20; $i++ ) {
            $start = hrtime( true );
            $rows = $db->query( $sql )->fetch_all();
            $elapsed = ( hrtime( true ) - $start ) / 1e6;
            if ( $i ) $samples[] = $elapsed;
            if ( count( $rows ) !== ( 'email' === $name ? 10 : intdiv( $size, 100 ) ) ) throw new RuntimeException( $name );
        }
        sort( $samples );
        echo json_encode( array( 'options' => $size, 'query' => $name, 'p95_ms' => round( $samples[18], 3 ), 'index' => $plan['key'], 'estimated_rows' => $plan['rows'] ) ), PHP_EOL;
    }
}

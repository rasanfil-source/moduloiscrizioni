<?php
// CLI locale con WordPress di fase 0 e sorgenti correnti.
if ( PHP_SAPI !== 'cli' ) exit( 1 );
$root = dirname( __DIR__ );
define( 'WP_PLUGIN_DIR', $root . '/wordpress-plugin' );
$_SERVER['HTTP_HOST'] = '127.0.0.1:33837';
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = '/?mi_portal=1&mi_portal_view=events';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
require $root . '/.tmp/phase0/preview/wordpress/wp-load.php';
if ( wp_get_environment_type() !== 'local' || DB_NAME !== 'mi_preview136' || DB_HOST !== '127.0.0.1:33536' || ! WP_HTTP_BLOCK_EXTERNAL || ! DISABLE_WP_CRON || wp_using_ext_object_cache() ) exit( 2 );
wp_set_current_user( 1 );
if ( ! current_user_can( 'manage_options' ) ) exit( 3 );
function session_rows() {
    global $wpdb;
    return (int) $wpdb->get_var( "SHOW SESSION STATUS LIKE 'Rows_read'", 1 );
}
function observe( $fn ) {
    global $wpdb;
    $rows = session_rows();
    $queries = $wpdb->num_queries;
    memory_reset_peak_usage();
    $start = hrtime( true );
    $result = $fn();
    $ms = ( hrtime( true ) - $start ) / 1e6;
    $peak = memory_get_peak_usage();
    $queries = $wpdb->num_queries - $queries;
    return array( 'ms' => round( $ms, 3 ), 'peak' => $peak, 'queries' => $queries, 'rows' => session_rows() - $rows, 'result' => $result );
}
$wpdb->query( 'START TRANSACTION' );
try {
    $type = MI_Event_Post_Type::EVENT_TYPE;
    $count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type=%s AND post_status IN ('publish','draft','private')", $type ) );
    if ( ! $count ) throw new RuntimeException( 'Fixture senza eventi' );
    $factor = (int) ( $argv[1] ?? 1 );
    for ( $i = 0; $i < $count * ( $factor - 1 ); $i++ ) {
        $id = wp_insert_post( array( 'post_type' => $type, 'post_status' => 'draft', 'post_title' => 'Fixture ' . $i ), true, false );
        if ( is_wp_error( $id ) ) throw new RuntimeException( $id->get_error_message() );
    }
    $render = new ReflectionMethod( 'MI_Portal', 'manage_view' );
    $render->setAccessible( true );
    $records = array();
    for ( $i = 0; $i < 20; $i++ ) {
        wp_cache_flush();
        foreach ( array( 'fredda', 'calda' ) as $cache ) {
            $records[$cache][] = observe( static function () use ( $render ) {
                ob_start();
                $render->invoke( null );
                $html = ob_get_clean();
                if ( strlen( $html ) < 1000 ) throw new RuntimeException( 'Elenco incompleto' );
                return strlen( $html );
            } );
        }
    }
    echo json_encode( array( 'version' => MI_VERSION, 'count' => $count * $factor, 'events' => $records ) ), PHP_EOL;
    if ( $factor !== 1 ) return;
    $event = $wpdb->get_row( "SELECT event_id,order_code FROM {$wpdb->prefix}mi_registrations WHERE status='CONFIRMED' ORDER BY id LIMIT 1" );
    if ( ! $event ) throw new RuntimeException( 'Manca iscrizione confermata' );
    if ( $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE 'mi_email_pending_%'" ) ) throw new RuntimeException( 'Coda locale occupata' );
    foreach ( array( 1, 10 ) as $size ) {
        $jobs = array();
        for ( $i = 0; $i < $size; $i++ ) {
            $job = MI_Email_Jobs::enqueue( array( 'communication_id' => wp_generate_uuid4(), 'event_id' => $event->event_id, 'template_type' => 'EVENT_NOTICE', 'message' => 'Fixture', 'recipients' => array( array( 'order_code' => $event->order_code ) ) ) );
            if ( is_wp_error( $job ) || $job['mode'] !== 'ANTEPRIMA' ) throw new RuntimeException( 'Accodamento fallito' );
            $jobs[$job['job_id']] = hrtime( true );
        }
        remove_action( 'shutdown', array( 'MI_Email_Jobs', 'dispatch' ) );
        foreach ( $jobs as $id => $queued ) {
            $wait = ( hrtime( true ) - $queued ) / 1e6;
            $measurement = observe( array( 'MI_Email_Jobs', 'prepare_next' ) );
            $state = get_option( 'mi_email_job_' . $id );
            if ( $state['state'] !== 'prepared' ) throw new RuntimeException( $state['state'] . ' ' . $state['error'] );
            echo json_encode( array( 'jobs' => $size, 'wait_ms' => $wait, 'worker' => $measurement, 'origins' => count( $state['origin_keys'] ) ) ), PHP_EOL;
        }
    }
} finally {
    remove_action( 'shutdown', array( 'MI_Email_Jobs', 'dispatch' ) );
    $wpdb->query( 'ROLLBACK' );
}

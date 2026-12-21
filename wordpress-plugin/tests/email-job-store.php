<?php
define( 'ABSPATH', __DIR__ );
define( 'ARRAY_A', 'ARRAY_A' );
require __DIR__ . '/../modulo-iscrizioni/includes/class-mi-email-job-store.php';
$wpdb = new class {
	public $options = 'test_options';
	public $prefix = 'test_';
	public $last_error = 'simulated failure';
	public function prepare( $query, ...$args ) { return $query; }
	public function esc_like( $value ) { return $value; }
	public function get_results( $query, $format ) { return array(); }
};
foreach ( array( false, array() ) as $expected ) {
	if ( MI_Email_Job_Store::cleanup_candidates( 10 ) !== $expected ||
		MI_Email_Job_Store::delivery( array( 'test' ) ) !== $expected ) {
		throw new RuntimeException( 'Errore SQL confuso con un risultato vuoto' );
	}
	$wpdb->last_error = '';
}
echo "OK\n";

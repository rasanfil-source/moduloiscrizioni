<?php
define( 'ABSPATH', __DIR__ );
require_once __DIR__ . '/../modulo-iscrizioni/includes/class-mi-registration-availability.php';
require_once __DIR__ . '/../modulo-iscrizioni/includes/class-mi-travel-reader.php';
function absint( $n ) { return abs( (int) $n ); }
class WP_Error {
	public $code;
	public function __construct( $code ) { $this->code = $code; }
}
function check_read( $ok ) {
	if ( ! $ok ) throw new RuntimeException( 'Disponibilità incoerente' );
}
$counts = new class implements MI_Registration_Counts {
	public $failed = false;
	public $calls = 0;
	public function event_counts( $id ) {
		check_read( 12 === $id );
		return array( 'confirmed_count' => 299, 'waitlisted_count' => 2 );
	}
	public function ticket_counts( $id ) {
		++$this->calls;
		return array( array( 'ticket_type_code' => 'A', 'confirmed_count' => 10 ) );
	}
	public function counts_failed() { return $this->failed; }
};
$service = new MI_Registration_Availability( $counts );
$event = array( 'id' => 12, 'capacity' => 300, 'ticket_types' => array( array( 'code' => 'A', 'capacity' => 10 ) ) );
$result = $service->availability( $event );
check_read( 1 === $result['remaining'] && 18 === $result['waitlist_remaining'] && $result['full'] );
$counts->failed = true;
check_read( 'mi_availability_unavailable' === $service->availability( $event )->code && 1 === $counts->calls );
$source = new class implements MI_Travel_Rows {
	public function rows( $id, $lock = false, $fast = false ) { return array( $id, $lock, $fast ); }
};
$reader = new MI_Travel_Reader( $source, static function ( $rows ) {
	$rows[] = 'restored';
	return $rows;
} );
check_read( array( 12, true, true ) === $reader->rows( 12, true, true ) );
check_read( array( 12, false, false, 'restored' ) === $reader->rows( 12 ) );
echo "Availability dependencies OK\n";

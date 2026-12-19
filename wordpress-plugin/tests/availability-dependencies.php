<?php
define( 'ABSPATH', __DIR__ );
require_once __DIR__ . '/../modulo-iscrizioni/includes/class-mi-registration-availability.php';
require_once __DIR__ . '/../modulo-iscrizioni/includes/class-mi-travel-reader.php';
function absint( $n ) { return abs( (int) $n ); }
class WP_Error {
	public $code;
	public $status;
	public function __construct( $code, $message, $data ) {
		$this->code = $code;
		$this->status = $data['status'];
	}
}
function check_read( $ok ) {
	if ( ! $ok ) throw new RuntimeException( 'Disponibilità incoerente alla riga ' . debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS, 1 )[0]['line'] );
}
$counts = new class implements MI_Registration_Counts {
	public $failed = false;
	public $fail_tickets = false;
	public $confirmed = 299;
	public $calls = 0;
	public function event_counts( $id ) {
		check_read( 12 === $id );
		return array( 'confirmed_count' => $this->confirmed, 'waitlisted_count' => 2 );
	}
	public function ticket_counts( $id ) {
		check_read( 12 === $id );
		++$this->calls;
		$this->failed = $this->fail_tickets;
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
$counts->failed = false;
$counts->fail_tickets = true;
$error = $service->availability( $event );
check_read( 'mi_availability_unavailable' === $error->code && 503 === $error->status && 2 === $counts->calls );
$counts->failed = $counts->fail_tickets = false;
$event['ticket_types'][] = array( 'code' => 'B', 'capacity' => 0 );
$event['waitlist_capacity'] = 2;
$result = $service->availability( $event );
check_read( ! $result['full'] && 1 === $result['remaining'] && 0 === $result['waitlist_remaining'] );
check_read( 0 === $result['ticket_types']['A']['remaining'] && null === $result['ticket_types']['B']['remaining'] );
foreach ( array( 300, 301 ) as $confirmed ) {
	$counts->confirmed = $confirmed;
	$result = $service->availability( $event );
	check_read( $result['full'] && 0 === $result['remaining'] );
}
$source = new class implements MI_Travel_Rows {
	public function rows( $id, $lock = false, $fast = false ) { return array( $id, $lock, $fast ); }
};
$reader = new MI_Travel_Reader( $source, static function ( $rows ) {
	$rows[] = 'restored';
	return $rows;
} );
check_read( array( 12, true, true ) === $reader->rows( 12, true, true ) );
check_read( array( 12, false, false, 'restored' ) === $reader->rows( 12 ) );
check_read( array( 12, true, false, 'restored' ) === $reader->rows( 12, true ) );
check_read( array( 12, false, true ) === $reader->rows( 12, false, true ) );
echo "Availability dependencies OK\n";

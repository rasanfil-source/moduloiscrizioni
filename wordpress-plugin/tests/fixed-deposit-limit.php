<?php
define( 'ABSPATH', __DIR__ );
require __DIR__ . '/../modulo-iscrizioni/includes/class-mi-event-limits.php';
foreach ( array( array( null, false ), array( 0, false ), array( 1, true ), array( 9999, true ), array( 10000, false ), array( 10001, false ) ) as $case ) {
	if ( MI_Event_Limits::valid_fixed_deposit( $case[0], 10000 ) !== $case[1] ) throw new RuntimeException( 'Limite caparra errato' );
}
echo "PASS caparra fissa, casi limite in centesimi.\n";

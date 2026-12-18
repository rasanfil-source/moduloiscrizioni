<?php
// La modifica rapida conserva una chiusura trascorsa, anche se automatica.
define('MI_QUICK_UPDATE_FIXTURE',true);
require __DIR__ . '/event-transport-save.php';
require __DIR__ . '/../modulo-iscrizioni/includes/class-mi-registration-service.php';

function get_post_status( $post_id ) { return 'draft'; }

$_SERVER['REQUEST_METHOD']='POST';
$GLOBALS['transport_writes']=0;
foreach ( array( '2001-02-01T10:00', '' ) as $closing_input ) {
	$GLOBALS['transport_meta'] = array( '_mi_registration_closes_at' => '2001-02-01T10:00' );
	$_POST = array(
		'mi_portal_action' => 'update_event',
		'event_id'         => 42,
		'event_edit_version' => 0,
		'title'            => 'Titolo corretto',
		'location'         => 'Sala nuova',
		'capacity'         => 45,
		'starts_at'        => '2001-02-01T10:30',
		'closes_at'        => $closing_input,
	);

	$before = $GLOBALS['transport_meta'];
	$GLOBALS['transport_update_error'] = new WP_Error('db_error', 'Test');
	try {
		MI_Portal::handle_actions();
	} catch ( TransportRejected $result ) {
		transport_check(str_contains($result->getMessage(), 'aggiornare'), 'Errore di aggiornamento ignorato.');
	}
	unset($GLOBALS['transport_update_error']);
	transport_check($before === $GLOBALS['transport_meta'] && !MI_Portal::is_saving_event(), 'Errore di salvataggio ha modificato la configurazione.');
	try {
		MI_Portal::handle_actions();
	} catch ( TransportRejected $result ) {
		transport_check( str_contains( $result->getMessage(), 'aggiornati' ), 'Modifica rapida rifiutata. ' . $result->getMessage() );
	}
	transport_check(
		$GLOBALS['transport_meta']['_mi_event_location'] === 'Sala nuova'
		&& $GLOBALS['transport_meta']['_mi_capacity'] === 45
		&& $GLOBALS['transport_meta']['_mi_registration_closes_at'] === '2001-02-01T10:00',
		'I dettagli non sono stati salvati o la chiusura è cambiata.'
	);

	$_POST['event_edit_version'] = $GLOBALS['transport_meta']['_mi_portal_edit_version'];
	$_POST['closes_at'] = '2001-02-01T09:00';
	try {
		MI_Portal::handle_actions();
	} catch ( TransportRejected $result ) {
		transport_check( str_contains( $result->getMessage(), 'trascorsa' ), 'Una nuova chiusura nel passato è stata accettata.' );
	}
}

echo "PASS modifica rapida dopo la chiusura esplicita e automatica.\n";

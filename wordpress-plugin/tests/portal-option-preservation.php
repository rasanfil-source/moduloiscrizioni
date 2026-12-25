<?php
// Permanent regression test for option metadata preservation and accommodation reconstruction.
define( 'ABSPATH', __DIR__ . '/../modulo-iscrizioni/' );

$mi_test_meta = array();
$mi_test_post_meta_exists = static function ( $event_id, $key ) use ( &$mi_test_meta ) {
	return isset( $mi_test_meta[ $event_id ] ) && array_key_exists( $key, $mi_test_meta[ $event_id ] );
};

function sanitize_key( $value ) { return strtolower( preg_replace( '/[^a-z0-9_\-]/i', '', (string) $value ) ); }
function sanitize_text_field( $value ) { return trim( strip_tags( (string) $value ) ); }
function wp_unslash( $value ) { return $value; }
function absint( $value ) { return abs( (int) $value ); }
function is_wp_error( $value ) { return false; }
function wp_generate_uuid4() { return '11111111-2222-3333-4444-555555555555'; }
function get_post_meta( $event_id, $key, $single = false ) {
	global $mi_test_meta;
	return $mi_test_meta[ $event_id ][ $key ] ?? '';
}
function metadata_exists( $type, $event_id, $key ) {
	global $mi_test_meta;
	return isset( $mi_test_meta[ $event_id ] ) && array_key_exists( $key, $mi_test_meta[ $event_id ] );
}

require_once ABSPATH . 'includes/class-mi-option-rules.php';
require_once ABSPATH . 'includes/class-mi-amount.php';
require_once ABSPATH . 'includes/class-mi-event-limits.php';
require_once ABSPATH . 'includes/trait-mi-portal-request-handlers.php';

final class MI_Portal_Option_Preservation_Harness {
	use MI_Portal_Request_Handlers;

	public static function parse_euro_cents( $value ) {
		return MI_Amount::cents( $value );
	}

	public static function call( $method, array $args ) {
		$ref = new ReflectionMethod( __CLASS__, $method );
		$ref->setAccessible( true );
		return $ref->invokeArgs( null, $args );
	}
}

$failed = 0;
function check_same( $label, $expected, $actual ) {
	global $failed;
	if ( $expected === $actual ) {
		echo "OK $label\n";
		return;
	}
	echo "FAIL $label\n  expected: " . json_encode( $expected ) . "\n  actual:   " . json_encode( $actual ) . "\n";
	$failed++;
}

// 1. Legacy / synthetic event (like 12 & 91): non-canonical names + custom properties + missing overnight/accommodations meta.
$event_id = 9001;
$legacy_options = array(
	array( 'code' => 'alloggio-singola', 'name' => 'alloggio-singola', 'scope' => 'TICKET', 'price_cents' => 8000, 'max_quantity' => 1, 'legacy_flag' => 'keep-me' ),
	array( 'code' => 'alloggio-doppia-separati', 'name' => 'alloggio-doppia-separati', 'scope' => 'TICKET', 'price_cents' => 5000, 'max_quantity' => 1 ),
	array( 'code' => 'alloggio-tripla', 'name' => 'alloggio-tripla', 'scope' => 'TICKET', 'price_cents' => 2000, 'max_quantity' => 1 ),
	array( 'code' => 'pullman-roma', 'name' => 'pullman-roma', 'scope' => 'TICKET', 'price_cents' => 1500, 'max_quantity' => 1, 'direction' => 'outbound', 'choice_group' => 'navetta' ),
	array( 'code' => 'colazione', 'name' => 'Colazione a buffet', 'scope' => 'ORDER', 'price_cents' => 500, 'max_quantity' => 3, 'category' => 'ristorazione' ),
	array( 'code' => 'pranzo', 'name' => 'pranzo', 'scope' => 'TICKET', 'price_cents' => 1000, 'max_quantity' => 1 ),
	array( 'code' => 'comune', 'name' => 'comune', 'scope' => 'ORDER', 'price_cents' => 1000, 'max_quantity' => 1 ),
);
$mi_test_meta[ $event_id ] = array(
	'_mi_pricing_mode' => 'CALCULATED',
	'_mi_options'      => $legacy_options,
	'_mi_ticket_types' => array( array( 'code' => 'standard', 'name' => 'Quota', 'price_cents' => 3000, 'max_per_order' => 6, 'capacity' => 20 ) ),
);
$_POST = array(
	'overnight'                  => '1',
	'accommodations'             => array( 'SINGOLA', 'DOPPIA_SEPARATI', 'TRIPLA' ),
	'accommodation_price'        => array( 'SINGOLA' => '80,00', 'DOPPIA_SEPARATI' => '50,00', 'TRIPLA' => '20,00' ),
	'service_enabled'            => array( 'colazione' => '1', 'pranzo' => '1' ),
	'service_price'              => array( 'colazione' => '5,00', 'pranzo' => '10,00' ),
	'transport_settings_present' => '1',
	'bus_enabled'                => '1',
	'bus_route_id'               => array( 'pullman-roma' ),
	'bus_route_code'             => array( 'pullman-roma' ),
	'bus_route_direction'        => array( 'outbound' ),
	'bus_route_price'            => array( '15,00' ),
);
$rebuilt = MI_Portal_Option_Preservation_Harness::call( 'wizard_priced_options', array( $event_id, 'CALCULATED', array( 'SINGOLA', 'DOPPIA_SEPARATI', 'TRIPLA' ), array(), true, true ) );
$snap_before = MI_Portal_Option_Preservation_Harness::call( 'wizard_option_snapshot', array( $legacy_options ) );
$snap_after = MI_Portal_Option_Preservation_Harness::call( 'wizard_option_snapshot', array( $rebuilt ) );
check_same( 'legacy snapshot identical on title-only edit', $snap_before, $snap_after );
$rebuilt_by_code = array_column( $rebuilt, null, 'code' );
check_same( 'colazione preserves custom name', 'Colazione a buffet', $rebuilt_by_code['colazione']['name'] );
check_same( 'colazione preserves scope ORDER', 'ORDER', $rebuilt_by_code['colazione']['scope'] );
check_same( 'colazione preserves max_quantity 3', 3, $rebuilt_by_code['colazione']['max_quantity'] );
check_same( 'colazione preserves category ristorazione', 'ristorazione', $rebuilt_by_code['colazione']['category'] );
check_same( 'alloggio-singola preserves legacy_flag', 'keep-me', $rebuilt_by_code['alloggio-singola']['legacy_flag'] );
check_same( 'pullman-roma preserves choice_group', 'navetta', $rebuilt_by_code['pullman-roma']['choice_group'] );
check_same( 'pullman-roma preserves direction', 'outbound', $rebuilt_by_code['pullman-roma']['direction'] );
check_same( 'pullman-roma preserves non-canonical name', 'pullman-roma', $rebuilt_by_code['pullman-roma']['name'] );

// Check quote limits respects max_quantity=3 on colazione: 3000 + 8000 (alloggio max) + 1500 + 3*500 + 1000 + 1000 = 16000
$limits = MI_Portal_Option_Preservation_Harness::call( 'wizard_quote_limits', array( $_POST, $event_id, 'CALCULATED', 0, 3000, array(), true, true ) );
check_same( 'quote limits includes alloggio max and colazione max_quantity=3', array( 3000, 16000, true ), $limits );

// 2. Editing a bus route label MUST update name so economic snapshot detects the change.
$_POST['bus_route_code'] = array( 'Roma Termini' );
$rebuilt_renamed = MI_Portal_Option_Preservation_Harness::call( 'wizard_priced_options', array( $event_id, 'CALCULATED', array( 'SINGOLA', 'DOPPIA_SEPARATI', 'TRIPLA' ), array(), true, true ) );
$renamed_by_code = array_column( $rebuilt_renamed, null, 'code' );
check_same( 'renamed bus route updates name', 'Pullman - Roma Termini', $renamed_by_code['pullman-roma']['name'] );
check_same( 'renamed bus route still preserves choice_group', 'navetta', $renamed_by_code['pullman-roma']['choice_group'] );

// 3. Explicit overnight='0' with discordant alloggio-* options: must NOT delete alloggio-* on title-only edit.
$event_disabled = 9002;
$mi_test_meta[ $event_disabled ] = array(
	'_mi_pricing_mode'      => 'CALCULATED',
	'_mi_overnight_enabled' => '0',
	'_mi_options'           => array(
		array( 'code' => 'alloggio-singola', 'name' => 'Singola legacy', 'scope' => 'TICKET', 'price_cents' => 8000, 'max_quantity' => 1 ),
	),
);
$_POST = array( 'overnight' => '0', 'accommodations' => array(), 'transport_settings_present' => '1' );
$managed_disabled = MI_Portal_Option_Preservation_Harness::call( 'wizard_managed_accommodation_codes', array( $event_disabled, array(), $_POST ) );
check_same( 'explicit overnight=0 does not manage alloggio-*', array(), $managed_disabled );
$rebuilt_disabled = MI_Portal_Option_Preservation_Harness::call( 'wizard_priced_options', array( $event_disabled, 'CALCULATED', array(), array(), true, false ) );
check_same( 'explicit overnight=0 preserves discordant alloggio-singola', 1, count( $rebuilt_disabled ) );

// 4. Explicit empty _mi_accommodations=[] with overnight='1' and discordant alloggio-singola: must NOT delete silently.
$event_empty_acc = 9003;
$mi_test_meta[ $event_empty_acc ] = array(
	'_mi_pricing_mode'      => 'CALCULATED',
	'_mi_overnight_enabled' => '1',
	'_mi_accommodations'    => array(),
	'_mi_options'           => array(
		array( 'code' => 'alloggio-singola', 'name' => 'Singola legacy', 'scope' => 'TICKET', 'price_cents' => 8000, 'max_quantity' => 1 ),
	),
);
$_POST = array( 'overnight' => '1', 'accommodations' => array(), 'transport_settings_present' => '1' );
$managed_empty = MI_Portal_Option_Preservation_Harness::call( 'wizard_managed_accommodation_codes', array( $event_empty_acc, array(), $_POST ) );
check_same( 'explicit empty accommodations does not manage discordant alloggio-*', array(), $managed_empty );

// 5. Coherent event with overnight='1' and _mi_accommodations=['SINGOLA', 'TRIPLA']: unchecking TRIPLA removes only TRIPLA.
$event_coherent = 9004;
$mi_test_meta[ $event_coherent ] = array(
	'_mi_pricing_mode'      => 'CALCULATED',
	'_mi_overnight_enabled' => '1',
	'_mi_accommodations'    => array( 'SINGOLA', 'TRIPLA' ),
	'_mi_options'           => array(
		array( 'code' => 'alloggio-singola', 'name' => 'Alloggio: Singola', 'scope' => 'TICKET', 'price_cents' => 8000, 'max_quantity' => 1, 'category' => 'alloggio' ),
		array( 'code' => 'alloggio-tripla', 'name' => 'Alloggio: Tripla', 'scope' => 'TICKET', 'price_cents' => 2000, 'max_quantity' => 1, 'category' => 'alloggio' ),
	),
);
$_POST = array( 'overnight' => '1', 'accommodations' => array( 'SINGOLA' ), 'accommodation_price' => array( 'SINGOLA' => '80,00' ), 'transport_settings_present' => '1' );
$rebuilt_coherent = MI_Portal_Option_Preservation_Harness::call( 'wizard_priced_options', array( $event_coherent, 'CALCULATED', array( 'SINGOLA' ), array(), true, false ) );
check_same( 'unchecking TRIPLA removes only alloggio-tripla', array( 'alloggio-singola' ), array_column( $rebuilt_coherent, 'code' ) );

// 6. Coherent event turning overnight OFF removes both alloggio-singola and alloggio-tripla.
$_POST = array( 'overnight' => '0', 'accommodations' => array(), 'transport_settings_present' => '1' );
$rebuilt_off = MI_Portal_Option_Preservation_Harness::call( 'wizard_priced_options', array( $event_coherent, 'CALCULATED', array(), array(), true, false ) );
check_same( 'turning overnight off removes managed accommodations', array(), $rebuilt_off );

// 7. Pullman option without previous direction does not inject empty direction key.
$event_no_dir = 9005;
$mi_test_meta[ $event_no_dir ] = array(
	'_mi_pricing_mode' => 'CALCULATED',
	'_mi_options'      => array(
		array( 'code' => 'pullman-nord', 'name' => 'Navetta Nord', 'scope' => 'TICKET', 'price_cents' => 1200, 'max_quantity' => 1, 'category' => 'pullman' ),
	),
);
$_POST = array( 'transport_settings_present' => '1', 'bus_enabled' => '1', 'bus_route_id' => array( 'pullman-nord' ), 'bus_route_code' => array( 'Navetta Nord' ), 'bus_route_direction' => array( '' ), 'bus_route_price' => array( '12,00' ) );
$rebuilt_no_dir = MI_Portal_Option_Preservation_Harness::call( 'wizard_priced_options', array( $event_no_dir, 'CALCULATED', array(), array(), true, true ) );
check_same( 'bus route without prior direction stays exact', $mi_test_meta[ $event_no_dir ]['_mi_options'], $rebuilt_no_dir );

// 8. Inactive deposit parameters are preserved on save and when switching modes.
$event_dep = 9006;
$mi_test_meta[ $event_dep ] = array(
	'_mi_deposit_mode'        => 'PERCENTAGE',
	'_mi_deposit_percentage'  => 45,
	'_mi_deposit_fixed_cents' => 7500,
);
// Saving in PERCENTAGE mode without disabled deposit_fixed field preserves 7500.
$dep_pct = MI_Portal_Option_Preservation_Harness::call( 'wizard_resolve_deposit_meta', array( $event_dep, 'PERCENTAGE', array( 'deposit_percentage' => '45' ), 0 ) );
check_same( 'PERCENTAGE save preserves inactive fixed deposit 7500', array( 45, 7500 ), $dep_pct );
// Saving in PERCENTAGE mode with neither field preserves both 45 and 7500.
$dep_none = MI_Portal_Option_Preservation_Harness::call( 'wizard_resolve_deposit_meta', array( $event_dep, 'PERCENTAGE', array(), 0 ) );
check_same( 'PERCENTAGE save with omitted fields preserves both', array( 45, 7500 ), $dep_none );
// Switching to FIXED mode without disabled deposit_percentage field preserves 45.
$dep_fixed = MI_Portal_Option_Preservation_Harness::call( 'wizard_resolve_deposit_meta', array( $event_dep, 'FIXED', array( 'deposit_fixed' => '60,00' ), 6000 ) );
check_same( 'FIXED switch preserves inactive percentage 45', array( 45, 6000 ), $dep_fixed );
// Switching back to PERCENTAGE mode with new percentage 25 preserves fixed 6000.
$mi_test_meta[ $event_dep ]['_mi_deposit_fixed_cents'] = 6000;
$mi_test_meta[ $event_dep ]['_mi_deposit_percentage'] = 45;
$dep_back = MI_Portal_Option_Preservation_Harness::call( 'wizard_resolve_deposit_meta', array( $event_dep, 'PERCENTAGE', array( 'deposit_percentage' => '25' ), 0 ) );
check_same( 'switching back to PERCENTAGE preserves fixed 6000', array( 25, 6000 ), $dep_back );
// New event without stored deposit defaults to 30% and 0 fixed.
$dep_new = MI_Portal_Option_Preservation_Harness::call( 'wizard_resolve_deposit_meta', array( 0, 'PERCENTAGE', array(), 0 ) );
check_same( 'new event defaults to 30% and 0 fixed', array( 30, 0 ), $dep_new );

// 9. Finding 01: First edit of legacy CALCULATED event without overnight/accommodations meta removes unchecked accommodation.
$event_legacy_first = 9007;
$mi_test_meta[ $event_legacy_first ] = array(
	'_mi_pricing_mode' => 'CALCULATED',
	'_mi_options'      => array(
		array( 'code' => 'alloggio-singola', 'name' => 'Camera A', 'scope' => 'TICKET', 'price_cents' => 8000, 'max_quantity' => 1 ),
		array( 'code' => 'alloggio-doppia-separati', 'name' => 'Camera B', 'scope' => 'TICKET', 'price_cents' => 5000, 'max_quantity' => 1 ),
	),
	'_mi_ticket_types' => array( array( 'code' => 'standard', 'name' => 'Quota', 'price_cents' => 3000, 'max_per_order' => 6, 'capacity' => 20 ) ),
);
$_POST = array(
	'overnight'                  => '1',
	'accommodations'             => array( 'DOPPIA_SEPARATI' ),
	'accommodation_price'        => array( 'DOPPIA_SEPARATI' => '50,00' ),
	'transport_settings_present' => '1',
);
$rebuilt_first = MI_Portal_Option_Preservation_Harness::call( 'wizard_priced_options', array( $event_legacy_first, 'CALCULATED', array( 'DOPPIA_SEPARATI' ), array(), true, false ) );
check_same( 'legacy first edit removes unchecked singola', array( 'alloggio-doppia-separati' ), array_column( $rebuilt_first, 'code' ) );
$limits_first = MI_Portal_Option_Preservation_Harness::call( 'wizard_quote_limits', array( $_POST, $event_legacy_first, 'CALCULATED', 0, 3000, array(), true, false ) );
check_same( 'legacy first edit max drops from 11000 to 8000', array( 3000, 8000, true ), $limits_first );

$_POST = array( 'overnight' => '0', 'accommodations' => array(), 'transport_settings_present' => '1' );
$rebuilt_first_off = MI_Portal_Option_Preservation_Harness::call( 'wizard_priced_options', array( $event_legacy_first, 'CALCULATED', array(), array(), true, false ) );
check_same( 'legacy first edit turning overnight off clears managed accommodations', array(), $rebuilt_first_off );
$limits_first_off = MI_Portal_Option_Preservation_Harness::call( 'wizard_quote_limits', array( $_POST, $event_legacy_first, 'CALCULATED', 0, 3000, array(), true, false ) );
check_same( 'legacy first edit turning overnight off max drops to 3000', array( 3000, 3000, true ), $limits_first_off );

// 10. Finding 02: Inactive FIXED deposit (e.g. FULL_PAYMENT with disabled deposit_fixed) preserves stored cents.
$event_dep_fixed = 9008;
$mi_test_meta[ $event_dep_fixed ] = array(
	'_mi_deposit_mode'        => 'FIXED',
	'_mi_deposit_percentage'  => 41,
	'_mi_deposit_fixed_cents' => 7500,
);
$dep_fixed_inactive = MI_Portal_Option_Preservation_Harness::call( 'wizard_resolve_deposit_meta', array( $event_dep_fixed, 'FIXED', array(), 0 ) );
check_same( 'inactive FIXED deposit preserves stored 7500 cents and 41%', array( 41, 7500 ), $dep_fixed_inactive );

// 11. Finding 05: Duplicate valid bus route ID counts once in wizard_quote_limits; distinct/empty IDs both count.
$event_bus_dup = 9009;
$mi_test_meta[ $event_bus_dup ] = array(
	'_mi_pricing_mode' => 'CALCULATED',
	'_mi_options'      => array(),
	'_mi_ticket_types' => array( array( 'code' => 'standard', 'name' => 'Quota', 'price_cents' => 3000, 'max_per_order' => 6, 'capacity' => 20 ) ),
);
$req_dup = array(
	'transport_settings_present' => '1',
	'bus_enabled'                => '1',
	'bus_route_id'               => array( 'pullman-a', 'pullman-a' ),
	'bus_route_code'             => array( 'Andata', 'Andata dup' ),
	'bus_route_price'            => array( '15,00', '15,00' ),
);
check_same( 'duplicate valid bus route ID counted once (4500)', array( 3000, 4500, true ), MI_Portal_Option_Preservation_Harness::call( 'wizard_quote_limits', array( $req_dup, $event_bus_dup, 'CALCULATED', 0, 3000, array(), true, true ) ) );
$req_dup['bus_route_id'] = array( 'pullman-a', 'pullman-b' );
check_same( 'distinct bus route IDs both counted (6000)', array( 3000, 6000, true ), MI_Portal_Option_Preservation_Harness::call( 'wizard_quote_limits', array( $req_dup, $event_bus_dup, 'CALCULATED', 0, 3000, array(), true, true ) ) );
$req_dup['bus_route_id'] = array( '', '' );
check_same( 'two new bus routes without ID both counted (6000)', array( 3000, 6000, true ), MI_Portal_Option_Preservation_Harness::call( 'wizard_quote_limits', array( $req_dup, $event_bus_dup, 'CALCULATED', 0, 3000, array(), true, true ) ) );

exit( $failed > 0 ? 1 : 0 );

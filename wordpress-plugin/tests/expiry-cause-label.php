<?php
define( 'ABSPATH', __DIR__ );
require __DIR__ . '/../modulo-iscrizioni/includes/class-mi-registration-service.php';
$wpdb = new class {
    public $prefix = 'wp_';
    public $cause;
    function prepare( $query, $id ) {
        if ( 7 !== $id || ! str_contains( $query, "to_status='EXPIRED'" ) || ! str_contains( $query, 'ORDER BY id DESC' ) ) throw new RuntimeException( 'Transizione terminale errata' );
        return $query;
    }
    function get_var( $query ) { return $this->cause; }
};
foreach ( array( 'waitlist_offer_expired'=>'Offerta di posto scaduta', 'expired'=>'Scaduta per mancato pagamento', ''=>'Scaduta' ) as $cause=>$expected ) {
    $wpdb->cause = $cause;
    if ( MI_Registration_Service::expiry_label( 7 ) !== $expected ) throw new RuntimeException( $cause );
}
echo "PASS cause storiche e assenza di audit.\n";

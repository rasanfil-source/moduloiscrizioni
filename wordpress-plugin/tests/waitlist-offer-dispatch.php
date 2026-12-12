<?php
ob_start(); require __DIR__ . '/email-queue-fairness.php'; ob_end_clean();
require __DIR__ . '/../modulo-iscrizioni/includes/class-mi-travel.php';
require __DIR__ . '/../modulo-iscrizioni/includes/class-mi-registration-service.php';
function wp_timezone() { return new DateTimeZone( 'Europe/Rome' ); }
function wp_parse_url( $url, $component ) { return parse_url( $url, $component ); }
function wp_date( $format, $time, $zone ) { return gmdate( $format, $time ); }
function get_the_title( $id ) { return 'Evento di prova'; }
function get_post_meta( $id, $key, $single = true ) { return $GLOBALS['offer_meta'][$key] ?? ''; }
class OfferQueueDatabase extends AuditQueueDatabase {
    public $offer;
    public $read_error = false;
    function get_row( $sql, $format ) {
        if ( str_contains( $sql, 'waitlist_offer_token_hash' ) ) {
            $this->last_error = $this->read_error ? 'errore sintetico' : '';
            return $this->read_error ? null : $this->offer;
        }
        return parent::get_row( $sql, $format );
    }
}
$token = str_repeat( 'a', 64 );
foreach ( array( 'scaduta'=>'SUPERSEDED', 'valida'=>'SENT', 'accettata'=>'SUPERSEDED', 'altra offerta'=>'SUPERSEDED', 'termine comune'=>'SUPERSEDED', 'altra prenotazione'=>'SUPERSEDED', 'errore lettura'=>'PENDING', 'evento iniziato'=>'SUPERSEDED', 'evento annullato'=>'SUPERSEDED' ) as $case => $expected ) {
    seed_queue( 0, 1 );
    $seed = $wpdb->rows;
    $wpdb = new OfferQueueDatabase();
    $wpdb->rows = $seed;
    $GLOBALS['offer_meta'] = array( '_mi_event_starts_at' => 'evento iniziato' === $case ? '2020-01-01T10:00' : '2099-01-01T10:00' );
    if ( 'termine comune' === $case ) $GLOBALS['offer_meta']['_mi_payment_deadline_at'] = '2020-01-01T10:00';
    if ( 'evento annullato' === $case ) $GLOBALS['offer_meta']['_mi_event_cancelled_at'] = '2026-01-01';
    $wpdb->offer = array( 'event_id'=>43, 'status'=>'accettata' === $case ? 'CONFIRMED' : 'WAITLIST_OFFERED', 'waitlist_offer_expires_at'=>gmdate( 'Y-m-d H:i:s', time() + ( 'scaduta' === $case ? -60 : 3600 ) ), 'waitlist_offer_token_hash'=>hash( 'sha256', 'altra offerta' === $case ? str_repeat( 'b', 64 ) : $token ) );
    $wpdb->read_error = 'errore lettura' === $case;
    $payload = json_decode( $seed[1]['payload_json'], true );
    $payload['email_preview']['action_url'] = 'https://example.invalid/?mi_waitlist_offer=' . ( 'altra prenotazione' === $case ? 3 : 9 ) . '&mi_waitlist_token=' . $token;
    $wpdb->rows[1] = array_replace( $seed[1], array( 'template_type'=>'WAITLIST_OFFER', 'registration_id'=>9, 'payload_json'=>json_encode( $payload ) ) );
    MI_Workspace_Client::$messages = array();
    MI_Spedizione_Email::spedisci_coda();
    if ( $expected !== $wpdb->rows[1]['status'] || count( MI_Workspace_Client::$messages ) !== ( 'SENT' === $expected ? 1 : 0 ) ) throw new RuntimeException( $case . ': ' . $wpdb->rows[1]['status'] );
}
echo "PASS nove scenari nel gestore di invio.\n";

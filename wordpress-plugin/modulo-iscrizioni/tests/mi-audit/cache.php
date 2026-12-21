<?php
// Eseguire esclusivamente in staging con wp eval-file, su un evento sintetico dedicato.
if ( ! defined( 'WP_CLI' ) || ! WP_CLI || ! in_array( wp_get_environment_type(), array( 'local', 'development', 'staging' ), true ) ) exit( 1 );
$event = absint( $args[0] ?? 0 );
$action = $args[1] ?? '';
$operations = array( 'iscrizione', 'annullamento', 'camera', 'alloggio', 'incasso', 'storno', 'rimborso', 'foglio', 'trasporti', 'servizi' );
if ( ! $event || ! in_array( $action, $operations, true ) || ! current_user_can( 'manage_options' ) ) WP_CLI::error( 'Indicare evento, operazione e amministratore di test.' );
$key = 'mi_test_' . $event . '_' . $action;
$read = static function () use ( $event ) {
    $model = MI_Management_Service::summary( $event );
    if ( is_wp_error( $model ) ) WP_CLI::error( $model->get_error_message() );
    unset( $model['updated_at'] );
    return $model;
};
$token = MI_Event_Read_Cache::state( $event )['token'];
$warm = $read();
if ( null === MI_Event_Read_Cache::get( $event, $token ) ) WP_CLI::error( 'Cache non popolata. Verificare dimensione e transient.' );
if ( 'prima' === ( $args[2] ?? '' ) ) {
    if ( 300 !== count( $warm['people'] ) ) WP_CLI::error( 'Occorrono 300 partecipanti iniziali.' );
    set_transient( $key, $token, 300 );
    WP_CLI::success( 'Cache pronta. Eseguire una sola modifica e verificare entro cinque minuti.' );
    return;
}
$before = get_transient( $key );
if ( ! $before || 'dopo' !== ( $args[2] ?? '' ) ) WP_CLI::error( 'Preparazione mancante o scaduta.' );
if ( $before === $token ) WP_CLI::error( 'Revisione invariata dopo ' . $action );
if ( null !== MI_Event_Read_Cache::get( $event, $before ) ) WP_CLI::error( 'La vecchia revisione risulta ancora leggibile.' );
delete_transient( 'mi_read_267_' . $event );
$cold = $read();
if ( $token !== MI_Event_Read_Cache::state( $event )['token'] ) WP_CLI::error( 'Altra modifica durante la prova.' );
if ( MI_Workspace_Client::stable_json( $warm ) !== MI_Workspace_Client::stable_json( $cold ) ) WP_CLI::error( 'Il riepilogo differisce dalla ricostruzione.' );
delete_transient( $key );
WP_CLI::success( $action . ' — token aggiornato e riepiloghi coerenti.' );

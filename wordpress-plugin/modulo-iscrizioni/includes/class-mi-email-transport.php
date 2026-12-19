<?php
defined( 'ABSPATH' ) || exit;

/** Un solo tentativo per richiesta. La coda decide se e quando riprovare. */
final class MI_Email_Transport {
	private $request;
	private $save_option;

	public function __construct( callable $request, callable $save_option ) {
		$this->request = $request;
		$this->save_option = $save_option;
	}

	public function test( array $payload ) {
		return ($this->request)( 'INVIA_EMAIL_PROVA', $payload );
	}

	public function send( $action, array $payload ) {
		$result = ($this->request)( $action, $payload );
		return is_wp_error( $result ) ? $result : ( ! empty( $result['ok'] ) && 'GOOGLE_WORKSPACE' === ( $result['channel'] ?? '' ) );
	}

	public function batch( array $deliveries, callable $record ) {
		try {
			$response = ($this->request)( 'INVIA_EMAIL_LOTTO', array( 'messages' => array_column( $deliveries, 'payload' ) ) );
		} catch ( Throwable $error ) { $response = new WP_Error( 'mi_email_transport', 'Trasporto interrotto: verifica in corso tramite la stessa chiave di consegna.' ); }
		if ( ! is_wp_error( $response ) && isset( $response['quota_remaining'] ) ) ($this->save_option)( 'mi_email_quota_remaining', max( 0, (int) $response['quota_remaining'] ), false );
		foreach ( $deliveries as $delivery ) {
			$key = $delivery['payload']['delivery_key'];
			$result = ! is_wp_error( $response ) && isset( $response['results'][$key] ) ? $response['results'][$key] : null;
			if ( is_wp_error( $response ) ) $outcome = $response;
			elseif ( is_array( $result ) && ! empty( $result['ok'] ) && 'GOOGLE_WORKSPACE' === ( $result['channel'] ?? '' ) ) $outcome = true;
			else {
				$code = sanitize_key( $result['error'] ?? 'EMAIL_RESULT_MISSING' );
				if ( in_array( $code, array( 'email_alias_not_authorized', 'email_alias_check_failed' ), true ) ) {
					($this->save_option)( 'mi_last_alias_failure', array(
						'sender' => sanitize_email( $delivery['payload']['indirizzo_mittente'] ),
						'time' => time(),
					), false );
				}
				$messages = array(
					'email_alias_not_authorized' => 'Invio fermato. Verifica il mittente del gruppo in Gmail, «Invia messaggio come».',
					'email_alias_check_failed' => 'Invio fermato. Controlla le autorizzazioni Gmail di MODULI AUTONOMO.',
					'email_quota_exceeded' => 'Quota giornaliera Google esaurita: invio sospeso, ripresa automatica.',
					'email_delivery_uncertain' => 'Esito incerto: verifica la consegna prima di rigenerare. Reinvio automatico bloccato.',
					'email_busy' => 'Google occupato: invio mantenuto in coda.',
					'email_deferred' => 'Lotto concluso: email mantenuta nel prossimo passaggio.',
				);
				$outcome = new WP_Error( 'mi_email_remote', $messages[$code] ?? 'Google ha rifiutato l’email (' . strtoupper( $code ) . ').', array( 'remote_code' => strtoupper( $code ) ) );
			}
			$record( $delivery['row'], $outcome );
		}
	}
}

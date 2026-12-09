<?php
defined( 'ABSPATH' ) || exit;

/** Ricevuta email dopo la registrazione di un nuovo incasso nella contabilità. */
final class MI_Payment_Receipt_Email {
	public static function enqueue( array $registration, array $payment, $payment_id, array $history ) {
		global $wpdb;
		$recipient = sanitize_email( (string) ( $registration['buyer_email'] ?? '' ) );
		$event_id = absint( $registration['event_id'] ?? 0 );
		if ( ! $event_id || ! is_email( $recipient ) ) return;

		$snapshot = self::snapshot( $registration, $payment, $history );
		$payload = array( 'event_id' => $event_id, 'template_type' => 'PAYMENT_RECEIPT', 'email_preview' => $snapshot );
		$json = wp_json_encode( $payload );
		if ( false === $json ) throw new RuntimeException( 'Ricevuta email non preparata.' );
		$origin_key = hash( 'sha256', 'payment-receipt|' . absint( $payment_id ) );
		$inserted = $wpdb->query( $wpdb->prepare(
			"INSERT IGNORE INTO {$wpdb->prefix}mi_email_outbox (registration_id,recipient,template_type,origin_key,payload_json,status,created_at) VALUES (%d,%s,'PAYMENT_RECEIPT',%s,%s,%s,%s)",
			absint( $registration['id'] ?? 0 ),
			$recipient,
			$origin_key,
			$json,
			MI_Spedizione_Email::stato_nuova_email( $snapshot ),
			current_time( 'mysql', true )
		) );
		if ( false === $inserted ) throw new RuntimeException( 'Ricevuta email non accodata.' );
	}

	private static function snapshot( array $registration, array $payment, array $history ) {
		$event_id = absint( $registration['event_id'] ?? 0 );
		$title = sanitize_text_field( get_the_title( $event_id ) ?: 'evento' );
		$buyer_name = trim( sanitize_text_field( (string) ( $registration['buyer_first_name'] ?? '' ) . ' ' . (string) ( $registration['buyer_last_name'] ?? '' ) ) );
		$amount = number_format( max( 0, (int) ( $payment['amount_cents'] ?? 0 ) ) / 100, 2, ',', '.' ) . ' €';
		$method_code = strtoupper( (string) ( $payment['payment_source'] ?? '' ) );
		$method = array( 'BANK_TRANSFER' => 'bonifico', 'CARD' => 'carta', 'CASH' => 'contanti' )[ $method_code ] ?? 'metodo registrato';
		$effective_at = (string) ( $payment['effective_at'] ?? '' );
		try {
			$payment_date = ( new DateTimeImmutable( $effective_at, new DateTimeZone( 'UTC' ) ) )->setTimezone( wp_timezone() )->format( 'd/m/Y' );
		} catch ( Exception $error ) {
			$payment_date = '';
		}

		$paragraphs = array(
			'Buongiorno' . ( $buyer_name ? ' ' . $buyer_name : '' ) . ',',
			'abbiamo registrato un versamento di ' . $amount . ' per ' . $title . ', ricevuto tramite ' . $method . ( $payment_date ? ' il ' . $payment_date : '' ) . '.',
		);
		$managed = in_array( $registration['economic_mode'] ?? '', array( 'FULL_PAYMENT', 'DEPOSIT_BALANCE' ), true );
		if ( $managed ) {
			$position = MI_Payment_People::read( $registration, $history );
			$summary = MI_Payment_People::summary( $position );
			if ( ! empty( $summary['totals_known'] ) ) {
				$paid = number_format( max( 0, (int) $summary['paid'] ) / 100, 2, ',', '.' ) . ' €';
				$paragraphs[] = 'Versato finora: ' . $paid . '.';
				$balance_cents = max( 0, (int) $summary['balance'] );
				if ( 0 === $balance_cents && empty( $summary['credit'] ) ) {
					$paragraphs[] = 'La quota risulta interamente versata. Grazie!';
				} elseif ( $balance_cents > 0 ) {
					$balance = number_format( $balance_cents / 100, 2, ',', '.' ) . ' €';
					$paragraphs[] = 'Restano da versare ' . $balance . '.';
					$deadline = self::payment_deadline( $event_id, $registration, $summary );
					if ( $deadline ) $paragraphs[] = 'La scadenza per il prossimo versamento è il ' . $deadline . '.';
				} else {
					$paragraphs[] = 'La quota risulta coperta; la segreteria verificherà l’importo eccedente.';
				}
			} else {
				$paragraphs[] = 'Il versamento è registrato. La situazione complessiva delle quote è in verifica; può consultare il riepilogo aggiornato dal collegamento qui sotto.';
			}
		}

		$snapshot = MI_Modello_Email::crea_istantanea( $event_id, array() );
		$snapshot['attivo'] = true;
		$snapshot['oggetto'] = 'Pagamento registrato — ' . $title;
		$snapshot['titolo'] = 'Pagamento registrato';
		$snapshot['preheader'] = 'Abbiamo registrato un versamento di ' . $amount . ' tramite ' . $method . '.';
		$snapshot['testo'] = implode( "\n\n", $paragraphs );
		$snapshot['html'] = implode( '', array_map( static function ( $paragraph ) {
			return '<p>' . esc_html( $paragraph ) . '</p>';
		}, $paragraphs ) );
		$snapshot['identificativo'] = array( 'modalita' => 'NONE', 'codice' => '', 'payload_qr' => '' );
		$snapshot['gestione_partecipanti'] = array();
		$snapshot['status_url'] = $managed ? MI_Portal::balance_url( (int) $registration['id'], (string) $registration['order_code'], (string) $registration['buyer_email'] ) : '';
		return MI_Modello_Email::ripara_istantanea_codifica( $snapshot );
	}

	private static function payment_deadline( $event_id, array $registration, array $summary ) {
		$keys = array();
		if ( 'DEPOSIT_BALANCE' === ( $registration['economic_mode'] ?? '' ) ) {
			$deposit_missing = $summary['deposit_missing'] ?? null;
			$keys = null !== $deposit_missing && (int) $deposit_missing > 0
				? array( '_mi_deposit_deadline_at', '_mi_payment_deadline_at' )
				: array( '_mi_balance_deadline_at' );
		} else {
			$keys = array( '_mi_full_payment_deadline_at', '_mi_payment_deadline_at' );
		}
		foreach ( $keys as $key ) {
			$value = trim( (string) get_post_meta( $event_id, $key, true ) );
			if ( ! $value ) continue;
			try {
				$date = new DateTimeImmutable( $value, wp_timezone() );
				$has_time = (bool) preg_match( '/(?:T|\s)\d{1,2}:\d{2}/', $value );
				return $date->format( $has_time ? 'd/m/Y \a\l\le H:i' : 'd/m/Y' );
			} catch ( Exception $error ) {
				continue;
			}
		}
		return '';
	}
}

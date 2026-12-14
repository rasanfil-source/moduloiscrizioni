<?php
defined( 'ABSPATH' ) || exit;
require_once __DIR__ . '/class-mi-email-date.php';
require_once __DIR__ . '/class-mi-payment-deadline.php';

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
		$method = array( 'BANK_TRANSFER' => 'bonifico', 'CARD' => 'carta', 'CASH' => 'contanti' )[ $method_code ] ?? '';
		$effective_at = (string) ( $payment['effective_at'] ?? '' );
		$payment_date = MI_Email_Date::utc( $effective_at, false );

		$kind = $payment['movement_kind'] ?? 'INCASSO';
		$headings = array( 'INCASSO' => 'Pagamento registrato', 'RIMBORSO' => 'Rimborso registrato', 'STORNO' => 'Rettifica contabile registrata' );
		$heading = $headings[$kind] ?? 'Movimento registrato';
		$details = array(
			'INCASSO' => 'Abbiamo registrato un versamento di ',
			'RIMBORSO' => 'Abbiamo registrato un rimborso di ',
			'STORNO' => 'Abbiamo rettificato la registrazione contabile di ',
		);
		$description = ( $details[$kind] ?? 'Abbiamo registrato un movimento di ' ) . $amount . ' per ' . $title . ( $method ? ' (' . $method . ')' : '' ) . ( $payment_date ? ' ' . MI_Email_Date::articolo( $payment_date ) : '' ) . '.';
		$paragraphs = array( 'Buongiorno' . ( $buyer_name ? ' ' . $buyer_name : '' ) . ',', $description );
		if ( ! empty( $payment['participation_confirmed'] ) ) $paragraphs[] = 'La partecipazione è confermata.';
		$mode = $registration['economic_mode'] ?? '';
		$managed = in_array( $mode, array( 'FULL_PAYMENT', 'DEPOSIT_BALANCE' ), true ) && in_array( $registration['status'], array( 'CONFIRMED', 'PENDING_PAYMENT' ), true );
		if ( $managed ) {
			$position = MI_Payment_People::read( $registration, $history );
			$summary = MI_Payment_People::summary( $position );
			if ( ! empty( $summary['totals_known'] ) ) {
				$paid = number_format( max( 0, (int) $summary['paid'] ) / 100, 2, ',', '.' ) . ' €';
				$paragraphs[] = 'Versato finora: ' . $paid . '.';
				$balance_cents = max( 0, (int) $summary['balance'] );
				$definition = 'DEPOSIT_BALANCE' === $mode ? (string) get_post_meta( $event_id, '_mi_balance_definition', true ) : '';
				$balance_pending = MI_Payment_Deadline::balance_awaits_definition( $mode, $definition, $balance_cents, $summary['deposit_missing'] );
				if ( $balance_pending ) {
					$paragraphs[] = $summary['deposit_due'] > 0 && $summary['paid'] > 0
						? 'Abbiamo ricevuto la caparra. Saldo ancora da determinare.'
						: 'Saldo ancora da determinare.';
				} elseif ( 'DEPOSIT_BALANCE' === $mode && null === $summary['deposit_missing'] ) {
					$paragraphs[] = 'La situazione della caparra è in verifica presso la segreteria.';
				} elseif ( 0 === $balance_cents && empty( $summary['credit'] ) ) {
					$paragraphs[] = 'La quota risulta interamente versata. Grazie!';
				} elseif ( $balance_cents > 0 ) {
					$balance = number_format( $balance_cents / 100, 2, ',', '.' ) . ' €';
					$deposit_outstanding = 'DEPOSIT_BALANCE' === $mode && $summary['deposit_missing'] > 0;
					if ( $deposit_outstanding ) {
						$remaining_deposit = min( $balance_cents, $summary['deposit_missing'] );
						$paragraphs[] = 'Per completare la caparra restano da versare ' . number_format( $remaining_deposit / 100, 2, ',', '.' ) . ' €.';
						if ( 'PENDING' === $definition ) {
							$paragraphs[] = 'Il saldo successivo è ancora da definire.';
						} elseif ( 'DEFINED' === $definition && $balance_cents > $remaining_deposit ) {
							$paragraphs[] = 'Il saldo successivo è di ' . number_format( ( $balance_cents - $remaining_deposit ) / 100, 2, ',', '.' ) . ' €.';
						}
					} else {
						$paragraphs[] = 'Restano da versare ' . $balance . '.';
					}
					$deadline = MI_Email_Date::utc( MI_Payment_Deadline::next_utc( $registration, $balance_cents, $summary['deposit_missing'] ) );
					if ( $deadline ) $paragraphs[] = ( $deposit_outstanding ? 'La scadenza per completare la caparra è ' : 'La scadenza per il prossimo versamento è ' ) . MI_Email_Date::articolo( $deadline ) . '.';
				} else {
					$paragraphs[] = 'La quota risulta coperta; la segreteria verificherà l’importo eccedente.';
				}
			} else {
				$paragraphs[] = 'Il movimento è registrato. La situazione complessiva delle quote è in verifica; può consultare il riepilogo aggiornato dal collegamento qui sotto.';
			}
		}

		$snapshot = MI_Modello_Email::crea_istantanea( $event_id, array() );
		$snapshot['attivo'] = true;
		$snapshot['oggetto'] = $heading . ' — ' . $title;
		$snapshot['titolo'] = $heading;
		$snapshot['preheader'] = $description;
		$snapshot['testo'] = implode( "\n\n", $paragraphs );
		$snapshot['html'] = implode( '', array_map( static function ( $paragraph ) {
			return '<p>' . esc_html( $paragraph ) . '</p>';
		}, $paragraphs ) );
		if ( isset( $paid, $balance ) && empty( $balance_pending ) && empty( $summary['credit'] ) && ! ( ! empty( $deposit_outstanding ) && 'PENDING' === $definition ) ) {
			$snapshot['html'] .= MI_Modello_Email::riepilogo_email( array( 'Versato finora' => $paid, 'Residuo' => $balance ) );
		}
		$snapshot['identificativo'] = array( 'modalita' => 'NONE', 'codice' => '', 'payload_qr' => '' );
		$snapshot['gestione_partecipanti'] = array();
		$snapshot['status_url'] = $managed ? MI_Portal::balance_url( (int) $registration['id'], (string) $registration['order_code'], (string) $registration['buyer_email'] ) : '';
		return MI_Modello_Email::ripara_istantanea_codifica( $snapshot );
	}

}

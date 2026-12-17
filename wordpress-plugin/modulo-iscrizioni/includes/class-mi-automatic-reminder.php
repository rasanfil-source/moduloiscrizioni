<?php
defined( 'ABSPATH' ) || exit;
require_once __DIR__ . '/class-mi-email-date.php';

final class MI_Automatic_Reminder {
	public static function hours() {
		return max( 0, min( 720, (int) get_option( 'mi_payment_reminder_hours', 48 ) ) );
	}

	public static function scan() {
		global $wpdb;
		$hours = self::hours();
		$status = MI_Spedizione_Email::stato_nuova_email( array( 'attivo' => true ) );
		if ( ! $hours || ! in_array( $status, array( 'PENDING', 'TEST_PENDING' ), true ) ) return;
		$now = time();
		$cursor = (int) get_option( 'mi_payment_reminder_cursor', 0 );
		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT r.* FROM {$wpdb->prefix}mi_registrations r INNER JOIN {$wpdb->posts} e ON e.ID=r.event_id
			 WHERE e.post_status='publish' AND r.status='PENDING_PAYMENT' AND r.capacity_released_at IS NULL
			 AND r.expires_at>%s AND r.expires_at<=%s AND r.id>%d
			 AND r.economic_mode IN ('FULL_PAYMENT','DEPOSIT_BALANCE')
			 AND NOT EXISTS (SELECT 1 FROM {$wpdb->prefix}mi_email_outbox o
			 WHERE o.origin_key=SHA2(CONCAT('auto|',%s,'|',r.id,'|',r.expires_at),256))
			 ORDER BY r.id LIMIT 100",
			gmdate( 'Y-m-d H:i:s', $now ), gmdate( 'Y-m-d H:i:s', $now + 3600 * $hours ), $cursor, $status
		), ARRAY_A );
		if ( ! $rows ) {
			if ( $cursor && ! $wpdb->last_error ) update_option( 'mi_payment_reminder_cursor', 0, false );
			return;
		}
		$queued = false;
		try {
			$positions = MI_Payment_Ledger::positions( $rows );
			foreach ( $rows as $row ) {
				$payload = self::build( $row, $positions[$row['id']] ?? array(), $now );
				if ( ! $payload ) continue;
				$key = hash( 'sha256', "auto|{$status}|{$row['id']}|{$row['expires_at']}" );
				$inserted = $wpdb->query( $wpdb->prepare(
					"INSERT INTO {$wpdb->prefix}mi_email_outbox (registration_id,recipient,template_type,origin_key,payload_json,status,created_at)
					 VALUES (%d,%s,'AUTO_PAYMENT_REMINDER',%s,%s,%s,%s) ON DUPLICATE KEY UPDATE id=id",
					$row['id'], $row['buyer_email'], $key, $payload, $status, gmdate( 'Y-m-d H:i:s', $now )
				) );
				if ( false === $inserted ) throw new RuntimeException();
				$queued = $queued || $inserted > 0;
			}
			update_option( 'mi_payment_reminder_cursor', count( $rows ) < 100 ? 0 : (int) end( $rows )['id'], false );
		} catch ( Throwable $error ) {
			error_log( 'MI_AUTOMATIC_REMINDER_SCAN_FAILED' );
		}
		if ( $queued ) MI_Spedizione_Email::pianifica_spedizione();
	}

	// Eseguito sotto lo stesso blocco di consegna usato dai promemoria manuali.
	public static function refresh( &$message ) {
		global $wpdb;
		$old = json_decode( $message['payload_json'], true );
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}mi_registrations WHERE id=%d", $message['registration_id'] ), ARRAY_A );
		if ( $wpdb->last_error ) throw new RuntimeException( 'Iscrizione non disponibile.' );
		if ( ! $row || $row['expires_at'] !== ( $old['deadline'] ?? '' ) || $row['buyer_email'] !== $message['recipient'] ) return false;
		$position = MI_Payment_Ledger::positions( array( $row ) )[$row['id']] ?? array();
		$payload = self::build( $row, $position, time() );
		if ( ! $payload ) return false;
		if ( false === $wpdb->update( $wpdb->prefix . 'mi_email_outbox', array( 'payload_json' => $payload ), array( 'id' => $message['id'], 'status' => 'TEST_PENDING' === $message['status'] ? 'TEST_SENDING' : 'SENDING' ) ) ) throw new RuntimeException( 'Promemoria non aggiornato.' );
		$message['payload_json'] = $payload;
		return true;
	}

	private static function build( $row, $position, $now ) {
		$id = (int) $row['event_id'];
		if ( ! empty( $row['payment_deadline_at'] ) && $row['payment_deadline_at'] !== $row['expires_at'] ) return false;
		$deadline = strtotime( $row['expires_at'] . ' UTC' );
		if ( ! $row['expires_at'] || $deadline <= $now || $deadline > $now + self::hours() * 3600 ) return false;
		if ( 'PENDING_PAYMENT' !== $row['status'] || ! empty( $row['capacity_released_at'] ) || ! is_email( $row['buyer_email'] ) ) return false;
		if ( 'publish' !== get_post_status( $id ) || get_post_meta( $id, '_mi_event_cancellation_job', true ) || get_post_meta( $id, '_mi_event_cancelled_at', true ) ) return false;
		if ( empty( $position['managed'] ) || empty( $position['individual_known'] ) || empty( $position['individual_active_count'] ) || ! MI_Registration_Service::has_payment_deadline_source( $row ) ) return false;
		$deposit = 'DEPOSIT_BALANCE' === $row['economic_mode'];
		$due = (int) ( $deposit ? $position['individual_deposit_missing'] : $position['effective_balance'] );
		if ( $due < 1 || $due > $position['effective_balance'] ) return false;
		$title = get_the_title( $id );
		$subject = $deposit ? 'Promemoria caparra' : 'Promemoria pagamento';
		$amount = number_format( $due / 100, 2, ',', '.' ) . ' €';
		$lines = array(
			'Buongiorno' . ( ! empty( $row['buyer_first_name'] ) ? ' ' . $row['buyer_first_name'] : '' ) . ',',
			'per ' . $title . ' restano da versare ' . $amount . ( $deposit ? ' per completare la caparra' : '' ) . ' entro ' . MI_Email_Date::articolo( MI_Email_Date::utc( $row['expires_at'] ) ) . '.',
			'Il versamento è necessario per confermare il posto. Se il pagamento è già stato effettuato, non occorre ripeterlo.',
			'Codice prenotazione: ' . $row['order_code'],
			'Per chiarimenti può rispondere a questa email.',
		);
		$mail = MI_Modello_Email::crea_istantanea_istituzionale( $id, $subject . ' — ' . $title, $amount . ' entro ' . MI_Email_Date::articolo( MI_Email_Date::utc( $row['expires_at'] ) ), '<p>' . implode( '</p><p>', array_map( 'esc_html', $lines ) ) . '</p>', implode( "\n\n", $lines ), array(), true );
		$mail['html'] = MI_Modello_Email::riepilogo_email( array( 'Da versare' => $amount, 'Scadenza' => MI_Email_Date::utc( $row['expires_at'] ) ) ) . $mail['html'];
		$mail['status_url'] = MI_Portal::balance_url( (int) $row['id'], $row['order_code'], $row['buyer_email'] );
		return wp_json_encode( array( 'event_id' => $id, 'deadline' => $row['expires_at'], 'email_preview' => $mail ) );
	}
}

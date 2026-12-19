<?php
require_once __DIR__ . '/class-mi-email-copy.php';
defined( 'ABSPATH' ) || exit;
require_once __DIR__ . '/class-mi-organization.php';
require_once __DIR__ . '/class-mi-email-date.php';
require_once __DIR__ . '/class-mi-payment-reference.php';
require_once __DIR__ . '/class-mi-payment-deadline.php';
require_once __DIR__ . '/class-mi-rate-window.php';
require_once __DIR__ . '/class-mi-option-rules.php';
require_once __DIR__ . '/class-mi-payment-people.php';
require_once __DIR__ . '/class-mi-iban.php';

/** Flusso pubblico per consultare e aggiornare le scelte dei partecipanti. */
final class MI_Public_Balance {
	const DEFAULT_CASH_PAYMENT_PLACE = MI_Organization::CASH_PLACE;
	private static function normalize_card_url( $url ) {
		$url = esc_url_raw( (string) $url, array( 'https' ) );
		$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		$is_legacy_card_url = 'tinaba.it' === $host || ( strlen( $host ) > 10 && '.tinaba.it' === substr( $host, -10 ) );
		return $is_legacy_card_url ? '' : $url;
	}

	private static function phone_enabled( $event ) {
		if ( '1' !== get_post_meta( $event, '_mi_balance_phone_check', true ) ) return false;
		require_once __DIR__ . '/class-mi-balance-phone.php';
		return true;
	}
	private static function decode( $json ) { return (array) json_decode( (string) $json, true ); }
	private static function check() { global $wpdb; if ( $wpdb->last_error ) throw new RuntimeException( 'Servizio momentaneamente non disponibile. Riprova.' ); }
	public static function normalize( $text ) {
		$text = strtolower( remove_accents( sanitize_text_field( (string) $text ) ) );
		$text = str_replace( array( "'", '’', '‘', 'ʼ', '`' ), '', $text );
		$text = str_replace( array( '-', '–', '—', "\xc2\xa0" ), ' ', $text );
		return trim( preg_replace( '/\s+/u', ' ', $text ) );
	}
	private static function token( $event, $id ) {
		if ( self::phone_enabled( $event ) ) return MI_Balance_Phone::grant( $event, $id, MI_Balance_Phone::phone( self::bundle( $event, $id ), $id ) );
		return hash_hmac( 'sha256', 'balance-person|' . $event . '|' . $id, wp_salt( 'auth' ) );
	}
	private static function edit_signature( $event, $id, $expires ) {
		return hash_hmac( 'sha256', 'balance-edit|' . $event . '|' . $id . '|' . $expires, wp_salt( 'auth' ) );
	}
	private static function can_edit_transfer( $event, $id, $grant ) {
		if ( self::phone_enabled( $event ) ) return true; // Il grant telefonico viene ricontrollato sotto lock.
		$parts = explode( '.', (string) $grant, 2 );
		return count( $parts ) === 2 && ctype_digit( $parts[0] ) && (int) $parts[0] >= time() && hash_equals( self::edit_signature( $event, $id, $parts[0] ), $parts[1] );
	}
	private static function token_valid( $event, $id, $token ) {
		if ( self::phone_enabled( $event ) ) return MI_Balance_Phone::allowed( $event, $id, MI_Balance_Phone::phone( self::bundle( $event, $id ), $id ), $token );
		return hash_equals( self::token( $event, $id ), (string) $token );
	}
	private static function event( $event ) {
		if ( ! $event || 'publish' !== get_post_status( $event ) || MI_Event_Post_Type::EVENT_TYPE !== get_post_type( $event ) || get_post_meta( $event, '_mi_event_cancelled_at', true ) ) throw new InvalidArgumentException( 'Evento non disponibile.' );
		$pricing_mode = strtoupper( (string) get_post_meta( $event, '_mi_pricing_mode', true ) );
		$economic_mode = strtoupper( (string) get_post_meta( $event, '_mi_economic_mode', true ) );
		if ( 'ZERO' === $pricing_mode || ! in_array( $economic_mode, array( 'FULL_PAYMENT', 'DEPOSIT_BALANCE' ), true ) ) throw new InvalidArgumentException( 'Per questo evento non è previsto alcun pagamento.' );
	}
	public static function payment_config( $event ) {
		$defaults = (array) get_option( 'mi_public_balance_payment', array() );
		$config_file = MI_PLUGIN_DIR . 'public-balance-config.json';
		if ( ! $defaults && is_readable( $config_file ) ) {
			$local = self::decode( file_get_contents( $config_file ) );
			$iban = strtoupper( preg_replace( '/\s+/', '', sanitize_text_field( (string) ( $local['iban'] ?? '' ) ) ) );
			$holder = sanitize_text_field( (string) ( $local['holder'] ?? '' ) );
			$card_url = esc_url_raw( (string) ( $local['cardUrl'] ?? '' ), array( 'https' ) );
			if ( MI_IBAN::valid( $iban ) && $holder && $card_url && 'https' === wp_parse_url( $card_url, PHP_URL_SCHEME ) ) {
				$defaults = array( 'iban' => $iban, 'holder' => $holder, 'cardUrl' => $card_url );
				update_option( 'mi_public_balance_payment', $defaults, false );
			}
		}
		$group_id = $event ? absint( get_post_meta( $event, '_mi_activity_id', true ) ) : 0;
		$event_cash_place = $event ? trim( sanitize_text_field( (string) get_post_meta( $event, '_mi_cash_payment_place', true ) ) ) : '';
		$group_cash_place = $group_id ? trim( sanitize_text_field( (string) get_post_meta( $group_id, '_mi_cash_payment_place', true ) ) ) : '';
		$place = $event_cash_place ?: ( $group_cash_place ?: MI_Organization::cash_place() );
		$hours = $event ? trim( sanitize_text_field( get_post_meta( $event, '_mi_cash_payment_hours', true ) ) ) : '';
		if ( ! $hours && ! $event_cash_place && $group_id ) $hours = trim( sanitize_text_field( get_post_meta( $group_id, '_mi_cash_payment_hours', true ) ) );
		if ( ! $hours && ! $event_cash_place ) $hours = MI_Organization::cash_hours( $place );
		return array(
			'iban' => (string) ( $event ? get_post_meta( $event, '_mi_balance_iban', true ) : '' ) ?: (string) ( $defaults['iban'] ?? '' ),
			'holder' => (string) ( $event ? get_post_meta( $event, '_mi_balance_holder', true ) : '' ) ?: (string) ( $defaults['holder'] ?? '' ),
			'cardUrl' => self::normalize_card_url( ( $event ? get_post_meta( $event, '_mi_balance_card_url', true ) : '' ) ?: ( $defaults['cardUrl'] ?? '' ) ),
			'cashPlace' => $place,
			'cashHours' => $hours,
			'cashDetails' => $place . ( $hours ? ' — ' . $hours : '' ),
			'contact' => $event ? MI_Spedizione_Email::destinatario_evento( $event ) : MI_Spedizione_Email::destinatario_segreteria(),
			'methods' => $event ? (array) get_post_meta( $event, '_mi_payment_methods', true ) : array(),
		);
	}
	public static function route() {
		if ( empty( $_GET['mi_public_balance'] ) ) return;
		nocache_headers();
		try {
			$event = absint( $_GET['mi_public_balance'] ); self::event( $event );
			if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) throw new InvalidArgumentException( 'Richiesta non valida.' );
			$raw = file_get_contents( 'php://input', false, null, 0, 65537 );
			if ( strlen( $raw ) > 65536 ) throw new InvalidArgumentException( 'Richiesta troppo grande.' );
			$data = json_decode( $raw, true );
			if ( ! is_array( $data ) || ! wp_verify_nonce( $data['nonce'] ?? '', 'mi_public_balance_' . $event ) ) throw new InvalidArgumentException( 'La pagina è scaduta. Ricaricala e riprova.' );
			$key = 'mi_balance_rate_' . hash_hmac( 'sha256', MI_Registration_Service::client_ip(), wp_salt( 'nonce' ) );
			if ( ! MI_Rate_Window::consume( $key, 5 * MINUTE_IN_SECONDS, 120 ) ) throw new InvalidArgumentException( 'Troppe richieste ravvicinate. Attendi qualche minuto.' );
			$action = $data['action'] ?? '';
			if ( '__ping__' === $action ) $result = array( 'success' => true );
			elseif ( in_array( $action, array( 'lookupByCognome', 'lookupPersona', 'verifyPhone' ), true ) ) $result = self::lookup( $event, $data );
			elseif ( in_array( $action, array( 'preview', 'salvaTransfer' ), true ) ) $result = self::save( $event, $data, 'preview' === $action );
			else throw new InvalidArgumentException( 'Operazione non disponibile.' );
			wp_send_json( $result );
		} catch ( Throwable $error ) { wp_send_json( array( 'success' => false, 'error' => $error->getMessage(), 'message' => $error->getMessage() ) ); }
	}
	public static function lookup( $event, $data ) {
		global $wpdb;
		self::event( $event );
		$surname = self::normalize( $data['cognome'] ?? '' );
		$name = self::normalize( $data['nome'] ?? '' );
		if ( ! $surname ) throw new InvalidArgumentException( 'Inserisci il cognome.' );
		$phone_enabled = self::phone_enabled( $event );
		$contact_columns = $phone_enabled ? ',p.extra_json,r.buyer_phone' : '';
		// La normalizzazione finale resta PHP (apostrofi, accenti e trattini); il filtro
		// per iniziale riduce le righe lette senza escludere varianti equivalenti.
		$prefix = $wpdb->esc_like( substr( $surname, 0, 1 ) ) . '%';
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT p.id,p.first_name,p.last_name,p.room_code{$contact_columns} FROM {$wpdb->prefix}mi_participants p JOIN {$wpdb->prefix}mi_registrations r ON r.id=p.registration_id WHERE r.event_id=%d AND p.status='ACTIVE' AND r.status IN ('CONFIRMED','PENDING_PAYMENT') AND p.last_name LIKE %s ORDER BY p.last_name,p.first_name,p.id", $event, $prefix ), ARRAY_A ); self::check();
		$matches = array_values( array_filter( $rows, static function ( $row ) use ( $surname ) { return self::normalize( $row['last_name'] ) === $surname; } ) );
		if ( in_array( $data['action'] ?? '', array( 'lookupPersona', 'verifyPhone' ), true ) ) $matches = array_values( array_filter( $matches, static function ( $row ) use ( $name, $data ) { return self::normalize( $row['first_name'] ) === $name && ( empty( $data['candidate'] ) || (int) $row['id'] === (int) $data['candidate'] ); } ) );
		if ( ! $matches ) return array( 'success' => false, 'error' => 'not_found' );
		if ( count( $matches ) > 1 ) {
			$names = array_count_values( array_map( static function ( $row ) { return self::normalize( $row['first_name'] ); }, $matches ) );
			$candidates = array();
			foreach ( $matches as $row ) {
				$candidate = array( 'nome' => $row['first_name'], 'cognome' => $row['last_name'], 'row' => (int) $row['id'], 'room' => $phone_enabled ? '' : $row['room_code'] );
				if ( $phone_enabled && $names[self::normalize( $row['first_name'] )] > 1 ) {
					$candidate['phone_masked'] = MI_Balance_Phone::masked( MI_Balance_Phone::contact_phone( $row['extra_json'] ?? '{}', $row['buyer_phone'] ?? '' ) );
				}
				$candidates[] = $candidate;
			}
			return array( 'success' => false, 'error' => 'duplicate', 'candidates' => $candidates );
		}
		if ( self::phone_enabled( $event ) ) {
			$id = (int) $matches[0]['id']; $phone = MI_Balance_Phone::phone( self::bundle( $event, $id ), $id );
			if ( 'verifyPhone' !== ( $data['action'] ?? '' ) ) return array_merge( MI_Balance_Phone::challenge( $event, $id, $phone ), array( 'nome' => $matches[0]['first_name'] ) );
			$verification = MI_Balance_Phone::verify( $event, $id, $phone, $data );
			if ( ! $verification['success'] ) return $verification;
		}
		$result = self::person( $event, (int) $matches[0]['id'] );
		// Solo una camera matrimoniale dichiarata condivisa comporta una scelta comune.
		$result['partner'] = null;
		$is_matrimonial = class_exists( 'MI_Room_Availability' )
			? MI_Room_Availability::is_matrimonial_room( $event, (string) $matches[0]['room_code'] )
			: (bool) preg_match( '/^DM[1-9][0-9]*$/', (string) $matches[0]['room_code'] );
		if ( ! self::phone_enabled( $event ) && $is_matrimonial ) foreach ( $rows as $row ) {
			if ( $row['id'] !== $matches[0]['id'] && $row['room_code'] === $matches[0]['room_code'] ) { $result['partner'] = self::person( $event, (int) $row['id'] ); break; }
		}
		return $result;
	}
	private static function bundle( $event, $id, $lock = false ) {
		global $wpdb;
		$reg = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}mi_registrations WHERE event_id=%d AND id=(SELECT registration_id FROM {$wpdb->prefix}mi_participants WHERE id=%d)" . ( $lock ? ' FOR UPDATE' : '' ), $event, $id ), ARRAY_A ); self::check();
		if ( ! $reg || ! in_array( $reg['status'], array( 'CONFIRMED', 'PENDING_PAYMENT' ), true ) ) throw new InvalidArgumentException( 'Iscrizione non disponibile. Ricarica la pagina.' );
		$people = $wpdb->get_results( $wpdb->prepare( "SELECT id,ticket_type_code,first_name,last_name,status,room_code,options_json,extra_json,deposit_due_cents FROM {$wpdb->prefix}mi_participants WHERE registration_id=%d ORDER BY id" . ( $lock ? ' FOR UPDATE' : '' ), $reg['id'] ), ARRAY_A ); self::check();
		$payments = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}mi_payments WHERE registration_id=%d ORDER BY id" . ( $lock ? ' FOR UPDATE' : '' ), $reg['id'] ), ARRAY_A ); self::check();
		$paid = 0; foreach ( $payments as $payment ) $paid += ( 'REFUND' === $payment['transaction_kind'] ? -1 : 1 ) * (int) $payment['amount_cents'];
		$version = hash( 'sha256', wp_json_encode( array( $reg['status'], $reg['total_cents'], $reg['initial_due_cents'], $people, $payments ) ) );
		return array( 'registration' => $reg, 'people' => $people, 'payments' => $payments, 'individual' => MI_Payment_People::read( $reg, $payments ), 'paid' => $paid, 'version' => $version );
	}
	private static function option_total( $options ) { $sum = 0; foreach ( $options as $o ) $sum += (int) ( $o['quantity'] ?? 0 ) * (int) ( $o['unit_price_cents'] ?? 0 ); return $sum; }
	public static function payment_position( $total, $deposit, $paid ) {
		$total = max( 0, (int) $total ); $deposit = min( $total, max( 0, (int) $deposit ) ); $paid = max( 0, (int) $paid );
		return array( 'deposit' => $deposit, 'depositPaid' => min( $deposit, $paid ), 'depositDue' => max( 0, $deposit - $paid ), 'saldoDue' => max( 0, $total - max( $deposit, $paid ) ), 'balance' => max( 0, $total - $paid ) );
	}
	private static function definitions( $bundle ) {
		$snapshot = self::decode( $bundle['registration']['snapshot_json'] );
		$definitions = array_column( (array) get_post_meta( $bundle['registration']['event_id'], '_mi_options', true ), null, 'code' );
		foreach ( $snapshot['event']['options'] ?? array() as $o ) {
			$current = $definitions[$o['code']] ?? array();
			if ( array_key_exists( 'direction', $current ) ) $o['direction'] = $current['direction'];
			$definitions[$o['code']] = $o;
		}
		return $definitions;
	}
	private static function person( $event, $id, $bundle = null ) {
		$b = $bundle ?: self::bundle( $event, $id ); $r = $b['registration'];
		$active = array_values( array_filter( $b['people'], static function ( $p ) { return 'ACTIVE' === $p['status']; } ) );
		$index = array_search( $id, array_map( 'intval', array_column( $active, 'id' ) ), true );
		if ( false === $index ) throw new InvalidArgumentException( 'Persona non disponibile.' );
		$p = $active[$index]; $opts = self::decode( $p['options_json'] ); $definitions = self::definitions( $b );
		$editable = array(); $locked = array(); $selected = array_column( $opts, null, 'code' );
		$snapshot = self::decode( $r['snapshot_json'] );
		$can_edit = 'ALL' === ( $snapshot['event']['participant_extra_scope'] ?? 'ONE' ) || (int) ( $active[0]['id'] ?? 0 ) === $id;
		$managed = in_array( $r['economic_mode'], array( 'FULL_PAYMENT', 'DEPOSIT_BALANCE' ), true );
		$individual = array_column( $b['individual']['people'], null, 'id' )[$id] ?? null;
		if ( $managed && ( ! $individual || empty( $b['individual']['quotes_known'] ) || empty( $b['individual']['payments_known'] ) ) ) throw new InvalidArgumentException( $b['individual']['message'] ?: 'La posizione individuale deve essere verificata dalla segreteria prima di modificare i servizi.' );
		if ( 'DEPOSIT_BALANCE' === $r['economic_mode'] && empty( $b['individual']['deposits_known'] ) ) throw new InvalidArgumentException( 'La caparra deve essere verificata dalla segreteria prima di confermare il riepilogo.' );
		foreach ( $definitions as $code => $o ) if ( $can_edit && $managed && 'TICKET' === ( $o['scope'] ?? '' ) && MI_Option_Rules::is_bus( $o ) && (int) ( $o['max_quantity'] ?? 1 ) <= 1 && (int) ( $selected[$code]['quantity'] ?? 0 ) <= 1 ) {
			$direction = preg_match( '/ritorno|fiumicino.{0,5}roma|santiago.{0,5}a coru/i', $o['name'] ) ? 'Al ritorno' : ( preg_match( '/andata|roma.{0,5}fiumicino|porto.{0,5}tui/i', $o['name'] ) ? 'All’andata' : 'Trasferimenti' );
			if ( 'outbound' === ( $o['direction'] ?? '' ) ) $direction = 'All’andata';
			elseif ( 'return' === ( $o['direction'] ?? '' ) ) $direction = 'Al ritorno';
			$editable[] = array( 'code' => $code, 'name' => $o['name'], 'price' => isset( $selected[$code] ) ? (int) $selected[$code]['unit_price_cents'] : (int) $o['price_cents'], 'selected' => ! empty( $selected[$code]['quantity'] ), 'group' => MI_Option_Rules::choice_group( $o ), 'direction' => $direction );
		}
		$editable_codes = array_column( $editable, 'code' );
		foreach ( $opts as $o ) if ( ! in_array( $o['code'], $editable_codes, true ) && ! empty( $o['quantity'] ) ) $locked[] = array( 'name' => $o['name'], 'accommodation' => MI_Option_Rules::is_accommodation( $definitions[$o['code']] ?? $o ), 'price' => (int) $o['unit_price_cents'] * (int) $o['quantity'] );
		$editable_selected = 0; foreach ( $opts as $option ) if ( in_array( $option['code'] ?? '', $editable_codes, true ) ) $editable_selected += (int) ( $option['unit_price_cents'] ?? 0 ) * (int) ( $option['quantity'] ?? 0 );
		$fixed = $managed ? (int) $individual['total'] - $editable_selected : 0;
		$extra = self::decode( $p['extra_json'] ); $email = self::participant_email( $extra, $r['buyer_email'] ?? '' );
		$deadline = $managed ? MI_Payment_Deadline::next_utc( $r, $individual['balance'], $individual['deposit_missing'] ) : '';
		return array( 'success' => true, 'row' => $id, 'persona' => array( 'deadline' => $deadline ? MI_Email_Date::utc( $deadline ) : '', 'balancePending' => $managed && self::balance_pending( $event, $r, $individual['balance'], $individual['deposit_missing'] ), 'nome' => $p['first_name'], 'cognome' => $p['last_name'], 'email_masked' => self::masked_email( $email ), 'siglaAlloggio' => $p['room_code'], 'alloggio' => $p['room_code'], 'locked' => $locked, 'services' => $editable, 'fixed' => $fixed, 'paid' => $managed ? (int) $individual['paid'] : 0, 'deposit' => $managed && 'DEPOSIT_BALANCE' === $r['economic_mode'] ? (int) $individual['deposit'] : 0, 'managed' => $managed, 'shared' => count( $active ) > 1, 'token' => self::token( $event, $id ), 'version' => $b['version'] ) );
	}
	/** Risolve i nomi storici del campo email personale prima del recapito del referente. */
	private static function participant_email( $extra, $fallback = '' ) {
		$extra = is_array( $extra ) ? $extra : array();
		foreach ( array( 'participant_email', 'email' ) as $key ) {
			$email = sanitize_email( $extra[ $key ] ?? '' );
			if ( is_email( $email ) ) return $email;
		}
		$fallback = sanitize_email( $fallback );
		return is_email( $fallback ) ? $fallback : '';
	}
	private static function balance_pending( $event, $registration, $balance, $deposit_missing ) {
		return MI_Payment_Deadline::balance_awaits_definition( $registration['economic_mode'], (string) get_post_meta( $event, '_mi_balance_definition', true ), $balance, $deposit_missing );
	}

	private static function public_receipt( $receipt ) {
		$receipt['email_masked'] = self::masked_email( $receipt['email'] ?? '' );
		unset( $receipt['email'] );
		return $receipt;
	}
	private static function masked_email( $email ) {
		if ( ! is_email( $email ) ) return '';
		list( $local, $domain ) = explode( '@', $email, 2 );
		$dot = strrpos( $domain, '.' );
		$host = false === $dot ? $domain : substr( $domain, 0, $dot );
		$suffix = false === $dot ? '' : substr( $domain, $dot );
		$visible = strlen( $local ) > 4 ? substr( $local, 0, 2 ) . '*****' . substr( $local, -2 ) : substr( $local, 0, 1 ) . '*****';
		return $visible . '@' . substr( $host, 0, 1 ) . '***' . $suffix;
	}
	private static function queue_email( $event, $receipt, $key, $registration ) {
		global $wpdb;
		$payment = self::payment_config( $event );
		$money = static function ( $c ) { return number_format( $c / 100, 2, ',', '.' ) . ' €'; };

		$deadlines = self::instalment_lines( $receipt );
		$text = 'Riepilogo — ' . get_the_title( $event ) . "\n\n" . self::email_balance_status( $receipt );
		if ( $receipt['balance'] > 0 ) {
			if ( ! empty( $receipt['nextDue'] ) && $receipt['nextDue'] < $receipt['balance'] ) $text .= "\nProssimo versamento: " . $money( $receipt['nextDue'] );
			if ( $deadlines ) $text .= "\nProssimi versamenti:\n" . implode( "\n", $deadlines );
			if ( in_array( 'CARD', $payment['methods'], true ) && ! empty( $payment['cardUrl'] ) ) $text .= "\n\nPagare con carta: " . $payment['cardUrl'];
			if ( in_array( 'BANK_TRANSFER', $payment['methods'], true ) ) $text .= "\n\nIntestatario: " . $payment['holder'] . "\nIBAN: " . $payment['iban'];
			if ( in_array( 'BANK_TRANSFER', $payment['methods'], true ) && ! empty( $receipt['causale'] ) ) $text .= "\nCausale: " . $receipt['causale'];
			if ( in_array( 'CASH', $payment['methods'], true ) ) $text .= "\nContanti: " . $payment['cashDetails'];
		}
		$text .= "\n\nDettaglio della prenotazione\n";
		foreach ( $receipt['people'] as $person ) {
			$text .= "\n" . $person['name'];
			foreach ( $person['lines'] as $line ) $text .= "\n• " . $line['name'] . ': ' . $money( $line['price'] );
		}
		$text .= "\n";
		foreach ( self::email_amounts( $receipt ) as $label => $value ) $text .= "\n" . $label . ': ' . $money( $value );
		$text .= "\nRiepilogo del " . current_time( 'd/m/Y H:i' );
		foreach ( $receipt['people'] as $person ) if ( ! empty( $person['missing'] ) ) $text .= "\n\nInformazioni da completare — " . $person['name'] . ': ' . implode( ', ', $person['missing'] ) . '. È sufficiente rispondere a questa email con le informazioni richieste.';
		$snapshot = MI_Modello_Email::crea_istantanea( $event, array() );
		$snapshot['attivo'] = true; $snapshot['oggetto'] = 'Riepilogo del saldo e istruzioni di pagamento — ' . get_the_title( $event ); $snapshot['testo'] = $text;
		$snapshot['titolo'] = 'Riepilogo del saldo'; $snapshot['chiusura_sobria'] = true; $snapshot['footer'] = 'Un saluto,'; $snapshot['preheader'] = self::email_balance_status( $receipt ); $snapshot['html'] = self::email_body( $event, $receipt, $payment, $snapshot['identita']['secondary_color'] ?? '' );
		$snapshot['identita_email']['indirizzo_risposte'] = $payment['contact'];
		$snapshot['identificativo'] = array( 'modalita' => 'NONE', 'codice' => '', 'payload_qr' => '' );
		$status = MI_Spedizione_Email::stato_nuova_email( $snapshot );
		$payload = wp_json_encode( array( 'event_id' => $event, 'template_type' => 'PUBLIC_BALANCE', 'email_preview' => $snapshot ) );
		if ( false === $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->prefix}mi_email_outbox (registration_id,recipient,template_type,origin_key,payload_json,status,created_at) VALUES (%d,%s,'PUBLIC_BALANCE',%s,%s,%s,%s)", $registration, $receipt['email'], $key, $payload, $status, current_time( 'mysql', true ) ) ) ) throw new RuntimeException( 'Riepilogo non archiviato. Riprova.' );
		return MI_Spedizione_Email::email_da_spedire( $status );
	}
	private static function instalment_lines( $receipt ) {
		$lines = array();
		foreach ( $receipt['people'] as $person ) {
			if ( ! empty( $person['balancePending'] ) ) continue;
			$position = self::payment_position( $person['total'] ?? 0, $person['deposit'] ?? 0, $person['paid'] ?? 0 );
			$due = $position['depositDue'] ?: $position['balance'];
			if ( $due > 0 ) $lines[] = $person['name'] . ' — ' . ( $position['depositDue'] ? 'caparra ' : '' ) . number_format( $due / 100, 2, ',', '.' ) . ' €' . ( ! empty( $person['deadline'] ) ? ' entro ' . MI_Email_Date::articolo( $person['deadline'] ) : ' · scadenza da concordare con la segreteria' );
		}
		return $lines;
	}
	private static function email_balance_status( $receipt ) {
		$pending = ! empty( $receipt['balancePending'] );
		if ( $receipt['balance'] > 0 ) {
			$label = $pending ? 'Importo già determinato da versare: ' : 'Totale da versare: ';
			$amount = $label . number_format( $receipt['balance'] / 100, 2, ',', '.' ) . ' €';
			return $pending ? $amount . '. Per le altre partecipazioni il saldo sarà calcolato in base ai servizi scelti da ciascuno.' : $amount;
		}
		return $pending ? MI_Email_Copy::SALDO_SERVIZI : 'Quota interamente coperta';
	}

	private static function email_amounts( $receipt ) {
		$amounts = array( 'Quota complessiva' => $receipt['total'], 'Versato, esclusi i rimborsi' => $receipt['paid'] );
		if ( $receipt['balance'] > 0 ) $amounts['Totale da versare'] = $receipt['balance'];
		if ( $receipt['deposit'] ) {
			if ( $receipt['depositDue'] > 0 ) $amounts['Caparra da versare'] = $receipt['depositDue'];
			if ( $receipt['saldoDue'] > 0 ) $amounts['Saldo da versare'] = $receipt['saldoDue'];
		}
		return $amounts;
	}

	private static function email_body( $event, $receipt, $payment, $color = '' ) {
		$money = static function ( $cents ) { return number_format( $cents / 100, 2, ',', '.' ) . ' €'; };
		$rows = ''; $missing = ''; $instalments = self::instalment_lines( $receipt );
		foreach ( $receipt['people'] as $person ) {
			$rows .= '<p><strong>' . esc_html( $person['name'] ) . '</strong>';
			foreach ( $person['lines'] as $line ) $rows .= '<br>' . esc_html( $line['name'] . ' — ' . $money( $line['price'] ) );
			$rows .= '</p>';
			if ( ! empty( $person['missing'] ) ) $missing .= '<p><strong>' . esc_html( $person['name'] ) . '</strong></p><ul><li>' . implode( '</li><li>', array_map( 'esc_html', $person['missing'] ) ) . '</li></ul>';
		}
		$html = '<h2 style="font-size:18px;margin:0 0 20px;">' . esc_html( self::email_balance_status( $receipt ) ) . '</h2>';
		if ( ! empty( $receipt['nextDue'] ) && $receipt['nextDue'] < $receipt['balance'] ) $html .= '<p><strong>Prossimo versamento: ' . esc_html( $money( $receipt['nextDue'] ) ) . '</strong></p>';
		if ( $instalments ) $html .= '<h2 style="font-size:18px;margin:18px 0 8px;">Prossimi versamenti</h2><ul><li>' . implode( '</li><li>', array_map( 'esc_html', $instalments ) ) . '</li></ul>';
		if ( $receipt['balance'] > 0 ) {
			if ( in_array( 'CARD', $payment['methods'], true ) && ! empty( $payment['cardUrl'] ) ) $html .= MI_Modello_Email::pulsante_email( 'Pagare con carta', $payment['cardUrl'], $color );
			if ( in_array( 'BANK_TRANSFER', $payment['methods'], true ) ) $html .= '<h2 style="font-size:18px;margin:24px 0 12px;">Coordinate per il bonifico</h2><p><strong>Intestatario</strong><br>' . esc_html( $payment['holder'] ) . '</p><p><strong>IBAN</strong><br><span style="overflow-wrap:anywhere;word-break:break-all;">' . esc_html( $payment['iban'] ) . '</span></p>';
			if ( in_array( 'BANK_TRANSFER', $payment['methods'], true ) && ! empty( $receipt['causale'] ) ) $html .= '<p><strong>Causale</strong><br><code>' . nl2br( esc_html( $receipt['causale'] ) ) . '</code></p>';
			if ( in_array( 'CASH', $payment['methods'], true ) ) $html .= '<p><strong>Contanti</strong><br>' . esc_html( $payment['cashDetails'] ?? $payment['cashPlace'] ?? '' ) . '</p>';
		}
		$costs = self::email_amounts( $receipt );
		$html .= '<h2 style="font-size:18px;margin:26px 0 12px;">Dettaglio della prenotazione</h2>' . $rows . '<table style="width:100%;border-collapse:collapse;">';
		foreach ( $costs as $label => $value ) $html .= '<tr><td style="padding:9px 0;border-bottom:1px solid #e0e5e9;">' . esc_html( $label ) . '</td><td style="padding:9px 0 9px 10px;border-bottom:1px solid #e0e5e9;text-align:right;white-space:nowrap;font-weight:700;">' . esc_html( $money( $value ) ) . '</td></tr>';
		$html .= '</table><p style="color:#535d70;margin-top:16px;">Riepilogo del ' . esc_html( current_time( 'd/m/Y H:i' ) ) . '.</p>';
		if ( $missing ) $html .= '<h2 style="font-size:18px;margin-top:26px;">Informazioni da completare</h2>' . $missing . '<p>È sufficiente rispondere a questa email con le informazioni richieste.</p>';
		return '<div style="font-family:Arial,Helvetica,sans-serif;color:#111827;font-size:17px;line-height:1.68;">' . $html . '</div>';
	}

	public static function email_html( $event, $receipt, $payment ) {
		$snapshot = MI_Modello_Email::crea_istantanea( $event, array() );
		$snapshot['attivo'] = true; $snapshot['oggetto'] = 'Riepilogo — ' . get_the_title( $event ); $snapshot['titolo'] = 'Riepilogo del saldo'; $snapshot['chiusura_sobria'] = true; $snapshot['footer'] = 'Un saluto,'; $snapshot['html'] = self::email_body( $event, $receipt, $payment, $snapshot['identita']['secondary_color'] ?? '' );
		return MI_Modello_Email::componi_html( $snapshot );
	}
	public static function save( $event, $data, $preview = false ) {
		global $wpdb;
		self::event( $event );
		$people = $data['persone'] ?? null; $email = sanitize_email( $data['email'] ?? '' );
		if ( ! is_array( $people ) || ! count( $people ) || count( $people ) > 20 || ( '' !== $email && ! is_email( $email ) ) ) throw new InvalidArgumentException( 'Carica le persone e inserisci un’email valida prima di confermare.' );
		$request = (string) ( $data['requestId'] ?? '' );
		if ( ! $preview && ! preg_match( '/^[a-f0-9-]{36}$/i', $request ) ) throw new InvalidArgumentException( 'Identificativo richiesta non valido.' );
		$hash = hash( 'sha256', wp_json_encode( array( $event, $people, $email ) ) );
		$key = hash( 'sha256', 'public-balance|' . $event . '|' . $request );
		$seen = array(); foreach ( $people as $p ) {
			$id = absint( $p['row'] ?? 0 );
			if ( ! $id || isset( $seen[$id] ) || ! self::token_valid( $event, $id, $p['token'] ?? '' ) ) throw new InvalidArgumentException( 'Persona duplicata o riferimento non valido. Ricarica la prenotazione.' );
			$seen[$id] = true;
		}
		if ( class_exists( 'MI_Event_Deletion' ) ) { $lease = MI_Event_Deletion::enter( $event ); if ( is_wp_error( $lease ) ) throw new RuntimeException( $lease->get_error_message() ); }
		if ( false === $wpdb->query( 'START TRANSACTION' ) ) throw new RuntimeException( 'Registro non disponibile.' );
		try {
			MI_Management_Service::lock_room_event( $event );
			if ( ! $preview ) {
				$prior = $wpdb->get_var( $wpdb->prepare( "SELECT detail_json FROM {$wpdb->prefix}mi_registration_events WHERE event_type='public_balance' AND actor_label=%s LIMIT 1", $key ) ); self::check();
				if ( $prior ) { $prior = self::decode( $prior ); if ( ! hash_equals( $hash, $prior['hash'] ) ) throw new InvalidArgumentException( 'Richiesta già utilizzata con dati diversi.' ); $wpdb->query( 'COMMIT' ); return self::public_receipt( $prior['receipt'] ); }
			}
			$bundles = array(); $changes = array(); $deltas = array(); $person_deltas = array(); $receipt = array( 'success' => true, 'people' => array(), 'total' => 0, 'paid' => 0, 'email' => $email, 'deposit' => 0, 'depositPaid' => 0, 'depositDue' => 0, 'saldoDue' => 0, 'balance' => 0 );
			foreach ( $people as $person ) {
				$id = (int) $person['row']; $b = self::bundle( $event, $id, true ); $r = $b['registration']; $rid = (int) $r['id'];
				if ( self::phone_enabled( $event ) && ! MI_Balance_Phone::allowed( $event, $id, MI_Balance_Phone::phone( $b, $id ), $person['token'] ?? '' ) ) throw new InvalidArgumentException( 'Verifica nuovamente il telefono prima di proseguire.' );
				if ( ! hash_equals( $b['version'], (string) ( $person['version'] ?? '' ) ) ) throw new InvalidArgumentException( 'Iscrizione o pagamenti aggiornati dalla segreteria. Premi Cambia e carica nuovamente le persone.' );
				$bundles[$rid] = $b; $view = self::person( $event, $id, $b )['persona'];
				$input = $person['services'] ?? array(); if ( ! is_array( $input ) ) throw new InvalidArgumentException( 'Servizi non validi.' );
				$allowed = array_column( $view['services'], null, 'code' );
				foreach ( $input as $code => $quantity ) if ( ! isset( $allowed[$code] ) || ! in_array( $quantity, array( 0, 1 ), true ) ) throw new InvalidArgumentException( 'Servizio non modificabile.' );
				$changed_selection = false;
				foreach ( $allowed as $code => $service ) {
					if ( (bool) $service['selected'] !== ! empty( $input[$code] ) ) $changed_selection = true;
				}
				if ( $changed_selection ) {
					$end = get_post_meta( $event, '_mi_event_ends_at', true ) ?: get_post_meta( $event, '_mi_event_starts_at', true );
					$end_timestamp = $end ? MI_Travel::local_timestamp( $end ) : false;
					if ( $end && false === $end_timestamp ) throw new InvalidArgumentException( 'La data dell’evento non è valida. Contatta la segreteria.' );
					if ( false !== $end_timestamp && $end_timestamp <= time() ) throw new InvalidArgumentException( 'Il termine per modificare i trasferimenti è trascorso.' );
				}
				if ( $changed_selection && ! self::can_edit_transfer( $event, $id, $person['editGrant'] ?? '' ) ) throw new InvalidArgumentException( 'Apri il collegamento personale della prenotazione per modificare i trasferimenti.' );
				$original = self::decode( array_column( $b['people'], null, 'id' )[$id]['options_json'] );
				$options = array_values( array_filter( $original, static function ( $o ) use ( $allowed ) { return ! isset( $allowed[$o['code']] ); } ) );
				$lines = $view['locked']; $sum = $view['fixed']; $groups = array();
				$definitions = self::definitions( $b );
				foreach ( $options as $option ) {
					$group = MI_Option_Rules::choice_group( $definitions[$option['code']] ?? $option );
					if ( ! empty( $option['quantity'] ) && $group ) $groups[$group] = true;
				}
				$base = $sum - array_sum( array_column( $lines, 'price' ) );
				if ( $base ) array_unshift( $lines, array( 'name' => 'Quota base e rettifiche', 'price' => $base ) );
				foreach ( $allowed as $code => $service ) if ( ! empty( $input[$code] ) ) {
					if ( $service['group'] && isset( $groups[$service['group']] ) ) throw new InvalidArgumentException( 'Scegli una sola alternativa per ogni gruppo di servizi.' );
					$groups[$service['group']] = true;
					$options[] = array( 'code' => $code, 'name' => $service['name'], 'quantity' => 1, 'unit_price_cents' => $service['price'] );
					$sum += $service['price']; $lines[] = array( 'name' => $service['name'], 'price' => $service['price'] );
				}
				if ( $sum < 0 ) throw new InvalidArgumentException( 'La rettifica presente richiede una verifica della segreteria.' );
				$delta = self::option_total( $options ) - self::option_total( $original );
				$deltas[$rid] = ( $deltas[$rid] ?? 0 ) + $delta;
				$person_deltas[$rid][$id] = $delta;
				if ( $changed_selection ) $changes[$id] = array( 'before' => $original, 'after' => $options );
				$person_row = array_column( $b['people'], null, 'id' )[$id]; $fields = self::decode( $person_row['extra_json'] ); $snapshot = self::decode( $r['snapshot_json'] ); $missing = array();
				if ( 'ALL' === ( $snapshot['event']['participant_extra_scope'] ?? 'ONE' ) || (int) ( $b['people'][0]['id'] ?? 0 ) === $id ) foreach ( $snapshot['event']['participant_fields'] ?? array() as $field ) {
					if ( ! empty( $field['required'] ) && '' === trim( (string) ( $fields[$field['key']] ?? '' ) ) ) $missing[] = $field['label'] ?? $field['key'];
				}
				$receipt['people'][] = array( 'row' => $id, 'registration_id' => $rid, 'name' => $view['cognome'] . ' ' . $view['nome'], 'lines' => $lines, 'total' => $sum, 'paid' => $view['paid'], 'deposit' => $view['deposit'], 'missing' => $missing, 'deadline' => '' );
				$receipt['total'] += $sum; $receipt['paid'] += $view['paid'];
			}
			$projected_by_registration = array(); $registration_updates = array();
			foreach ( $bundles as $rid => $bundle ) {
				if ( ! array_intersect( array_column( $bundle['people'], 'id' ), array_keys( $changes ) ) ) {
					$projected_by_registration[$rid] = array();
					continue;
				}
				$new_total = (int) $bundle['registration']['total_cents'] + (int) ( $deltas[$rid] ?? 0 );
				if ( $new_total < 0 ) throw new InvalidArgumentException( 'La rettifica presente richiede una verifica della segreteria.' );
				$projected = MI_Payment_People::projected_deposits( $bundle['registration'], $bundle['individual'], $person_deltas[$rid] ?? array(), $new_total );
				if ( null === $projected && 'DEPOSIT_BALANCE' === $bundle['registration']['economic_mode'] ) $projected = MI_Payment_People::retained_deposits( $bundle['individual']['people'], $person_deltas[$rid] ?? array() );
				$projected_by_registration[$rid] = $projected ?: array();
				$r = $bundle['registration'];
				$initial = 'FULL_PAYMENT' === $r['economic_mode'] ? $new_total : array_sum( $projected ?: array() );
				$covered = MI_Payment_People::covered( $bundle['individual'], $r['economic_mode'], $person_deltas[$rid] ?? array(), $projected ?: array() );
				if ( null === $covered ) $covered = $bundle['paid'] >= $initial;
				$economic_change = (bool) array_filter( $person_deltas[$rid] ?? array() ) || $initial !== (int) $r['initial_due_cents'];
				$registration_updates[$rid] = array( 'total_cents' => $new_total, 'initial_due_cents' => $initial, 'balance_cents' => $new_total - $initial ) + MI_Payment_People::payment_deadline_changes( $r, $covered, $economic_change );
			}
			foreach ( array( 'deposit', 'depositPaid', 'depositDue', 'saldoDue', 'balance' ) as $field ) $receipt[$field] = 0;
			$references = array();
			foreach ( $receipt['people'] as &$receipt_person ) {
				$rid = (int) $receipt_person['registration_id'];
				$deposit = (int) ( $projected_by_registration[(int) $receipt_person['registration_id']][(int) $receipt_person['row']] ?? $receipt_person['deposit'] );
				$receipt_person['deposit'] = $deposit;
				$amounts = self::payment_position( $receipt_person['total'], $deposit, $receipt_person['paid'] );
				$registration = array_replace( $bundles[$rid]['registration'], $registration_updates[$rid] ?? array() );
				$pending = self::balance_pending( $event, $registration, $amounts['balance'], $amounts['depositDue'] );
				$receipt_person['balancePending'] = $pending;
				if ( $pending ) {
					$receipt['balancePending'] = true;
					$amounts['saldoDue'] = $amounts['balance'] = 0;
				}
				$deadline = MI_Payment_Deadline::next_utc( $registration, $amounts['balance'], $amounts['depositDue'] );
				if ( $amounts['balance'] > 0 ) {
					$code = (string) ( $registration['order_code'] ?? '' );
					$stage = 'DEPOSIT_BALANCE' === $registration['economic_mode'] ? ( $amounts['depositDue'] ? 'deposit' : 'balance' ) : 'full';
					$references[$code][$stage] = ( $references[$code][$stage] ?? 0 ) + ( $amounts['depositDue'] ?: $amounts['balance'] );
				}
				$receipt_person['deadline'] = $deadline && function_exists( 'get_date_from_gmt' ) ? MI_Email_Date::utc( $deadline ) : $deadline;
				foreach ( $amounts as $field => $amount ) $receipt[$field] += $amount;
			} unset( $receipt_person );
			if ( '' === $email ) {
				$last_person = end( $people ); $selected = (int) $last_person['row'];
				foreach ( $bundles as $bundle ) foreach ( $bundle['people'] as $registered ) if ( (int) $registered['id'] === $selected ) {
					$extra = self::decode( $registered['extra_json'] );
					$email = self::participant_email( $extra, $bundle['registration']['buyer_email'] ?? '' );
				}
				if ( ! is_email( $email ) ) {
					if ( ! $preview ) throw new InvalidArgumentException( 'Non è presente un’email valida nella prenotazione. Inseriscila per ricevere il riepilogo.' );
				} else {
					$receipt['email'] = $email;
				}
			}
			$receipt['nextDue'] = array_sum( array_map( 'array_sum', $references ) );
			$receipt['causale'] = in_array( 'BANK_TRANSFER', (array) get_post_meta( $event, '_mi_payment_methods', true ), true )
				? MI_Payment_Reference::combine( $references ) : '';
			// La scadenza riaperta parte dall'ora di conferma. Il riepilogo economico resta valido
			// il riepilogo economico resta valido anche se la seconda richiesta arriva prima della conferma.
			// L'impronta include la scadenza salvata per rilevare le modifiche della segreteria.
			$fingerprint_receipt = $receipt;
			foreach ( $fingerprint_receipt['people'] as &$fingerprint_person ) $fingerprint_person['deadline'] = (string) ( $bundles[(int) $fingerprint_person['registration_id']]['registration']['payment_deadline_at'] ?? '' );
			unset( $fingerprint_person );
			$receipt['fingerprint'] = hash( 'sha256', wp_json_encode( $fingerprint_receipt ) );
			if ( $preview ) { $wpdb->query( 'ROLLBACK' ); return self::public_receipt( $receipt ); }
			if ( ! hash_equals( $receipt['fingerprint'], (string) ( $data['fingerprint'] ?? '' ) ) ) throw new InvalidArgumentException( 'Il riepilogo è cambiato. Controlla di nuovo gli importi prima di confermare.' );
			foreach ( $changes as $id => $change ) if ( $change['before'] !== $change['after'] && false === $wpdb->update( $wpdb->prefix . 'mi_participants', array( 'options_json' => wp_json_encode( $change['after'] ) ), array( 'id' => $id ) ) ) throw new RuntimeException( 'Servizi non salvati.' );
			foreach ( $bundles as $rid => $b ) {
				if ( ! array_intersect( array_column( $b['people'], 'id' ), array_keys( $changes ) ) ) continue;
				$deposits = $projected_by_registration[$rid];
				$registration_changes = $registration_updates[$rid];
				if ( false === $wpdb->update( $wpdb->prefix . 'mi_registrations', $registration_changes, array( 'id' => $rid ) ) ) throw new RuntimeException( 'Importi non salvati.' );
				foreach ( $deposits ?: array() as $participant_id => $deposit_due ) if ( false === $wpdb->update( $wpdb->prefix . 'mi_participants', array( 'deposit_due_cents' => (int) $deposit_due ), array( 'id' => (int) $participant_id, 'registration_id' => $rid ), array( '%d' ), array( '%d', '%d' ) ) ) throw new RuntimeException( 'Caparre individuali non salvate.' );
				MI_Registration_Service::mark_workspace_changed_locked( $rid );
			}
			$receipt['emailQueued'] = self::queue_email( $event, $receipt, $key, (int) array_key_first( $bundles ) );
			$receipt['versions'] = array(); foreach ( $people as $p ) $receipt['versions'][(int) $p['row']] = self::bundle( $event, (int) $p['row'], true )['version'];
			foreach ( $bundles as $rid => $b ) if ( ! MI_Registration_Service::append_registration_event( $rid, 'public_balance', $b['registration']['status'], '', $key, array( 'hash' => $hash, 'receipt' => $receipt, 'changes' => $changes ) ) ) throw new RuntimeException( 'Conferma non archiviata.' );
			if ( false === $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->prefix}mi_management_state SET revision=revision+1 WHERE event_id=%d", $event ) ) || false === $wpdb->query( 'COMMIT' ) ) throw new RuntimeException( 'Conferma non disponibile.' );
		} catch ( Throwable $error ) { $wpdb->query( 'ROLLBACK' ); throw $error; }
		MI_Spedizione_Email::pianifica_spedizione();
		foreach ( $bundles as $rid => $b ) try { MI_Registration_Service::accoda_iscrizione_workspace( $rid ); } catch ( Throwable $error ) { /* Durable workspace queue will retry. */ }
		return self::public_receipt( $receipt );
	}
	public static function render( $event, $prefill = array() ) {
		try { self::event( $event ); } catch ( Throwable $error ) { wp_die( esc_html( $error->getMessage() ) ); }
		nocache_headers();
		$prefill = is_array( $prefill ) ? array( 'row' => absint( $prefill['row'] ?? 0 ), 'nome' => sanitize_text_field( (string) ( $prefill['nome'] ?? '' ) ), 'cognome' => sanitize_text_field( (string) ( $prefill['cognome'] ?? '' ) ), 'people' => array_map( static function ( $person ) { return array( 'row' => absint( $person['row'] ?? 0 ), 'nome' => sanitize_text_field( (string) ( $person['nome'] ?? '' ) ), 'cognome' => sanitize_text_field( (string) ( $person['cognome'] ?? '' ) ) ); }, is_array( $prefill['people'] ?? null ) ? $prefill['people'] : array() ) ) : array();
		$edit_grants = array();
		$expires = time() + 1800;
		foreach ( $prefill['people'] as $person ) {
			$id = $person['row'];
			$edit_grants[$id] = $expires . '.' . self::edit_signature( $event, $id, $expires );
		}
		$legacy_payment_deadline = (string) get_post_meta( $event, '_mi_payment_deadline_at', true );
		$payment_deadlines = array(
			'full' => (string) ( get_post_meta( $event, '_mi_full_payment_deadline_at', true ) ?: $legacy_payment_deadline ),
			'deposit' => (string) ( get_post_meta( $event, '_mi_deposit_deadline_at', true ) ?: $legacy_payment_deadline ),
			'balance' => (string) get_post_meta( $event, '_mi_balance_deadline_at', true ),
		);
		$config = array_merge( self::payment_config( $event ), array( 'eventTitle' => get_the_title( $event ), 'siteName' => trim( get_bloginfo( 'name' ) ) ?: 'Segreteria', 'deadlines' => $payment_deadlines, 'endpoint' => add_query_arg( 'mi_public_balance', $event, home_url( '/' ) ), 'nonce' => wp_create_nonce( 'mi_public_balance_' . $event ), 'prefill' => $prefill, 'editGrants' => $edit_grants, 'phoneRequired' => self::phone_enabled( $event ) ) );
		$asset = MI_PLUGIN_URL . 'assets/';
		header( 'Content-Type: text/html; charset=UTF-8' );
		echo '<!doctype html><html lang="it"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow,noarchive"><meta name="referrer" content="no-referrer"><title>Servizi e saldo — ' . esc_html( get_the_title( $event ) ) . '</title><link rel="stylesheet" href="' . esc_url( MI_Assets::filter_url( $asset . 'ui-tokens.css?ver=' . MI_VERSION ) ) . '"><link rel="stylesheet" href="' . esc_url( MI_Assets::filter_url( $asset . 'public-balance.css?ver=' . MI_VERSION ) ) . '"></head><body class="mi-balance-page">';
		include MI_PLUGIN_DIR . 'templates/public-balance.php';
		if ( self::phone_enabled( $event ) ) echo '<link rel="stylesheet" href="' . esc_url( MI_Assets::filter_url( $asset . 'balance-phone.css?ver=' . MI_VERSION ) ) . '"><script src="' . esc_url( MI_Assets::filter_url( $asset . 'balance-phone.js?ver=' . MI_VERSION ) ) . '"></script>';
		echo '<script>window.MIBalance=' . wp_json_encode( $config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . ';</script><script src="' . esc_url( MI_Assets::filter_url( $asset . 'dialog.js?ver=' . MI_VERSION ) ) . '"></script><script src="' . esc_url( MI_Assets::filter_url( $asset . 'public-balance.js?ver=' . MI_VERSION ) ) . '"></script></body></html>';
	}
}

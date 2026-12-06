<?php
defined( 'ABSPATH' ) || exit;

final class MI_Group_Contacts {
	public static function consent_text( $group_name ) {
		$group_name = sanitize_text_field( (string) $group_name );
		return 'Desidero ricevere da ' . ( $group_name ?: 'questo gruppo' ) . ' informazioni su eventi simili via email. Posso chiedere al gruppo di revocare il consenso.';
	}

	public static function install( $charset ) {
		global $wpdb;
		dbDelta( "CREATE TABLE {$wpdb->prefix}mi_contact_groups (
			group_id bigint unsigned NOT NULL,
			revision bigint unsigned NOT NULL DEFAULT 0,
			synced bigint unsigned NOT NULL DEFAULT 0,
			sheet_id varchar(120) NOT NULL DEFAULT '',
			repair_token varchar(64) NOT NULL DEFAULT '',
			repair_completed_token varchar(64) NOT NULL DEFAULT '',
			PRIMARY KEY  (group_id)
		) ENGINE=InnoDB {$charset};" );
		dbDelta( "CREATE TABLE {$wpdb->prefix}mi_group_contacts (
			id bigint unsigned NOT NULL AUTO_INCREMENT,
			group_id bigint unsigned NOT NULL,
			identity_hash char(64) NOT NULL,
			name varchar(255) NOT NULL,
			email varchar(254) NOT NULL,
			phone varchar(64) NOT NULL,
			event_title text NOT NULL,
			accepted_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY group_identity (group_id,identity_hash),
			KEY group_phone (group_id,phone)
		) ENGINE=InnoDB {$charset};" );
		dbDelta( "CREATE TABLE {$wpdb->prefix}mi_group_contact_revocation_tokens (
			token_hash char(64) NOT NULL,
			group_id bigint unsigned NOT NULL,
			contact_id bigint unsigned NOT NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (token_hash),
			KEY contact (group_id,contact_id)
		) ENGINE=InnoDB {$charset};" );
		dbDelta( "CREATE TABLE {$wpdb->prefix}mi_group_contact_consent_queue (
			id bigint unsigned NOT NULL AUTO_INCREMENT,
			group_id bigint unsigned NOT NULL,
			registration_id bigint unsigned NOT NULL,
			event_title varchar(255) NOT NULL DEFAULT '',
			accepted_at datetime NOT NULL,
			attempts smallint unsigned NOT NULL DEFAULT 0,
			next_attempt_at datetime NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY registration_id (registration_id),
			KEY retry_queue (next_attempt_at,id)
		) ENGINE=InnoDB {$charset};" );
		dbDelta( "CREATE TABLE {$wpdb->prefix}mi_group_contact_suppressions (
			group_id bigint unsigned NOT NULL,
			identity_hash char(64) NOT NULL,
			revoked_at datetime NOT NULL,
			actor_id bigint unsigned NOT NULL DEFAULT 0,
			method varchar(24) NOT NULL DEFAULT 'self_service',
			PRIMARY KEY  (group_id,identity_hash),
			KEY revoked_at (revoked_at)
		) ENGINE=InnoDB {$charset};" );
		dbDelta( "CREATE TABLE {$wpdb->prefix}mi_group_contact_revocation_log (
			id bigint unsigned NOT NULL AUTO_INCREMENT,
			group_id bigint unsigned NOT NULL,
			identity_hash char(64) NOT NULL,
			revoked_at datetime NOT NULL,
			actor_id bigint unsigned NOT NULL DEFAULT 0,
			method varchar(24) NOT NULL DEFAULT 'self_service',
			PRIMARY KEY  (id),
			KEY group_identity (group_id,identity_hash),
			KEY revoked_at (revoked_at)
		) ENGINE=InnoDB {$charset};" );
		dbDelta( "CREATE TABLE {$wpdb->prefix}mi_group_contact_reactivation_tokens (
			token_hash char(64) NOT NULL,
			group_id bigint unsigned NOT NULL,
			registration_id bigint unsigned NOT NULL,
			identity_hash char(64) NOT NULL,
			created_at datetime NOT NULL,
			expires_at datetime NOT NULL,
			PRIMARY KEY  (token_hash),
			UNIQUE KEY registration_group (registration_id,group_id),
			KEY expires_at (expires_at)
		) ENGINE=InnoDB {$charset};" );
		return 7 === (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND ENGINE='InnoDB' AND TABLE_NAME IN (%s,%s,%s,%s,%s,%s,%s)", $wpdb->prefix . 'mi_contact_groups', $wpdb->prefix . 'mi_group_contacts', $wpdb->prefix . 'mi_group_contact_revocation_tokens', $wpdb->prefix . 'mi_group_contact_consent_queue', $wpdb->prefix . 'mi_group_contact_suppressions', $wpdb->prefix . 'mi_group_contact_revocation_log', $wpdb->prefix . 'mi_group_contact_reactivation_tokens' ) );
	}

	private static function checked( $result ) {
		if ( false === $result ) throw new RuntimeException( 'Impossibile aggiornare i contatti del gruppo.' );
		return $result;
	}

	private static function normalized_identity( $buyer ) {
		$email = strtolower( trim( (string) ( $buyer['email'] ?? '' ) ) );
		if ( $email ) return 'email:' . $email;
		$formatted = MI_Field_Schema::normalize_phone( $buyer['phone'] ?? '' );
		$phone = preg_replace( '/[^0-9+]/', '', $formatted );
		$phone = preg_replace( '/^00/', '+', $phone );
		return preg_match( '/\d/', $phone ) ? 'tel:' . $phone : '';
	}

	private static function suppression_hash( $buyer ) {
		$identity = self::normalized_identity( $buyer );
		return $identity ? hash_hmac( 'sha256', $identity, wp_salt( 'auth' ) ) : '';
	}

	private static function is_suppressed( $group, $identity_hash, $lock = false ) {
		global $wpdb;
		if ( ! $identity_hash ) return false;
		$table = $wpdb->prefix . 'mi_group_contact_suppressions';
		$locking = $lock ? ' FOR UPDATE' : '';
		$found = $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM {$table} WHERE group_id=%d AND identity_hash=%s LIMIT 1{$locking}", absint( $group ), $identity_hash ) );
		if ( $wpdb->last_error ) throw new RuntimeException( 'Verifica della revoca non riuscita.' );
		return (bool) $found;
	}

	/** Registra l'intenzione nella stessa transazione dell'iscrizione; la rubrica viene aggiornata dopo il commit. */
	public static function enqueue_registration( $group, $registration, $title, $date ) {
		global $wpdb;
		$group = absint( $group ); $registration = absint( $registration );
		if ( ! $group || ! $registration ) throw new RuntimeException( 'Impossibile accodare il consenso del gruppo.' );
		$table = $wpdb->prefix . 'mi_group_contact_consent_queue';
		$result = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$table} (group_id,registration_id,event_title,accepted_at,created_at) VALUES (%d,%d,%s,%s,%s)", $group, $registration, mb_substr( sanitize_text_field( (string) $title ), 0, 255 ), $date, current_time( 'mysql', true ) ) );
		if ( false === $result ) throw new RuntimeException( 'Consenso del gruppo non accodato.' );
		return true;
	}

	/** Elabora una coda durevole fuori dalla transazione di prenotazione; gli errori restano ritentabili. */
	public static function process_pending( $registration = 0, $limit = 5 ) {
		global $wpdb;
		$queue = $wpdb->prefix . 'mi_group_contact_consent_queue';
		$registrations = $wpdb->prefix . 'mi_registrations';
		$registration = absint( $registration );
		$limit = min( 20, max( 1, absint( $limit ) ) );
		$now = current_time( 'mysql', true );
		$sql = $registration
			? $wpdb->prepare( "SELECT id FROM {$queue} WHERE registration_id=%d AND (next_attempt_at IS NULL OR next_attempt_at<=%s) LIMIT 1", $registration, $now )
			: $wpdb->prepare( "SELECT id FROM {$queue} WHERE (next_attempt_at IS NULL OR next_attempt_at<=%s) ORDER BY id LIMIT %d", $now, $limit );
		$ids = $wpdb->get_col( $sql );
		if ( $wpdb->last_error || ! is_array( $ids ) ) return 0;
		$completed = 0;
		foreach ( $ids as $queue_id ) {
			$queue_id = absint( $queue_id );
			$lock_name = 'mi_gc_queue_' . substr( hash( 'sha256', $wpdb->prefix . ':' . $queue_id ), 0, 40 );
			if ( 1 !== (int) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s,0)', $lock_name ) ) ) continue;
			$group_id = 0;
			$sync_group = false;
			try {
				self::checked( $wpdb->query( 'START TRANSACTION' ) );
				$job = $wpdb->get_row( $wpdb->prepare( "SELECT id,group_id,registration_id,event_title,accepted_at FROM {$queue} WHERE id=%d FOR UPDATE", $queue_id ), ARRAY_A );
				if ( $wpdb->last_error ) throw new RuntimeException( 'Lettura della coda consenso non riuscita.' );
				if ( ! $job ) { self::checked( $wpdb->query( 'COMMIT' ) ); continue; }
				$group_id = absint( $job['group_id'] );
				$buyer = $wpdb->get_row( $wpdb->prepare( "SELECT buyer_first_name,buyer_last_name,buyer_email,buyer_phone,marketing_consent_id,marketing_accepted_at FROM {$registrations} WHERE id=%d", $job['registration_id'] ), ARRAY_A );
				if ( $wpdb->last_error ) throw new RuntimeException( 'Lettura iscrizione per il consenso non riuscita.' );
				if ( $buyer && ! empty( $buyer['marketing_consent_id'] ) && ! empty( $buyer['marketing_accepted_at'] ) ) {
					$result = self::record( $group_id, array( 'first_name' => $buyer['buyer_first_name'], 'last_name' => $buyer['buyer_last_name'], 'email' => $buyer['buyer_email'], 'phone' => $buyer['buyer_phone'] ), $job['event_title'], $job['accepted_at'] );
					$sync_group = true === $result;
					if ( 'suppressed' === $result && ! self::has_reactivation_token( $group_id, (int) $job['registration_id'] ) ) {
						$buyer_data = array( 'first_name' => $buyer['buyer_first_name'], 'last_name' => $buyer['buyer_last_name'], 'email' => $buyer['buyer_email'], 'phone' => $buyer['buyer_phone'] );
						$token = self::reactivation_token_for_registration( $group_id, (int) $job['registration_id'], $buyer_data, true );
						if ( $token && ! self::append_reactivation_to_confirmation( (int) $job['registration_id'], $token ) ) self::checked( $wpdb->delete( $wpdb->prefix . 'mi_group_contact_reactivation_tokens', array( 'token_hash' => hash( 'sha256', $token ) ) ) );
					}
				}
				self::checked( $wpdb->delete( $queue, array( 'id' => $queue_id ) ) );
				self::checked( $wpdb->query( 'COMMIT' ) );
				$completed++;
			} catch ( Throwable $error ) {
				$wpdb->query( 'ROLLBACK' );
				$attempt = (int) $wpdb->get_var( $wpdb->prepare( "SELECT attempts FROM {$queue} WHERE id=%d", $queue_id ) );
				$delay = min( DAY_IN_SECONDS, 30 * ( 2 ** min( 10, max( 0, $attempt ) ) ) );
				$wpdb->query( $wpdb->prepare( "UPDATE {$queue} SET attempts=attempts+1,next_attempt_at=DATE_ADD(UTC_TIMESTAMP(),INTERVAL %d SECOND) WHERE id=%d", $delay, $queue_id ) );
				error_log( 'MI_GROUP_CONTACT_QUEUE_RETRY' );
			} finally {
				$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock_name ) );
			}
			if ( $sync_group && $group_id ) self::sync_group( $group_id );
		}
		return $completed;
	}

	/** Crea un collegamento di riconferma solo se l'indirizzo ha già revocato il consenso. */
	private static function has_reactivation_token( $group, $registration ) {
		global $wpdb;
		$table = $wpdb->prefix . 'mi_group_contact_reactivation_tokens';
		$found = $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM {$table} WHERE group_id=%d AND registration_id=%d AND expires_at>UTC_TIMESTAMP() LIMIT 1", absint( $group ), absint( $registration ) ) );
		if ( $wpdb->last_error ) throw new RuntimeException( 'Impossibile verificare il collegamento di riconferma.' );
		return (bool) $found;
	}

	public static function reactivation_token_for_registration( $group, $registration, $buyer, $suppression_confirmed = false ) {
		global $wpdb;
		$group = absint( $group ); $registration = absint( $registration );
		$identity_hash = self::suppression_hash( $buyer );
		$email = strtolower( trim( (string) ( $buyer['email'] ?? '' ) ) );
		if ( ! $group || ! $registration || ! $identity_hash || ! is_email( $email ) || ( ! $suppression_confirmed && ! self::is_suppressed( $group, $identity_hash ) ) ) return '';
		$token = bin2hex( random_bytes( 32 ) );
		$table = $wpdb->prefix . 'mi_group_contact_reactivation_tokens';
		$result = $wpdb->query( $wpdb->prepare( "INSERT INTO {$table} (token_hash,group_id,registration_id,identity_hash,created_at,expires_at) VALUES (%s,%d,%d,%s,%s,%s) ON DUPLICATE KEY UPDATE token_hash=VALUES(token_hash),identity_hash=VALUES(identity_hash),created_at=VALUES(created_at),expires_at=VALUES(expires_at)", hash( 'sha256', $token ), $group, $registration, $identity_hash, current_time( 'mysql', true ), gmdate( 'Y-m-d H:i:s', time() + 30 * DAY_IN_SECONDS ) ) );
		if ( false === $result ) throw new RuntimeException( 'Conferma del nuovo consenso non salvata.' );
		return $token;
	}

	public static function add_reactivation_link( $snapshot, $token ) {
		if ( ! is_array( $snapshot ) || ! $token ) return $snapshot;
		$url = MI_Portal::group_contact_reactivation_url( $token );
		$label = 'Se desideri ricevere di nuovo queste informazioni, conferma la tua scelta qui.';
		$snapshot['html'] = (string) ( $snapshot['html'] ?? '' ) . '<p style="margin-top:20px;padding-top:14px;border-top:1px solid #d8dee8;"><a href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a></p>';
		$snapshot['testo'] = rtrim( (string) ( $snapshot['testo'] ?? '' ) ) . "\n\n" . $label . ': ' . $url;
		return $snapshot;
	}

	private static function append_reactivation_to_confirmation( $registration, $token ) {
		global $wpdb;
		$table = $wpdb->prefix . 'mi_email_outbox';
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT id,payload_json FROM {$table} WHERE registration_id=%d AND template_type='REGISTRATION_CONFIRMATION' AND status='PENDING' ORDER BY id DESC LIMIT 1 FOR UPDATE", absint( $registration ) ), ARRAY_A );
		if ( $wpdb->last_error ) throw new RuntimeException( 'Impossibile aggiornare la conferma di iscrizione.' );
		if ( $row ) {
			$payload = json_decode( (string) $row['payload_json'], true );
			if ( ! is_array( $payload ) || ! is_array( $payload['email_preview'] ?? null ) ) throw new RuntimeException( 'Conferma di iscrizione non leggibile.' );
			$payload['email_preview'] = self::add_reactivation_link( $payload['email_preview'], $token );
			$json = wp_json_encode( $payload );
			if ( false === $json || 1 !== (int) $wpdb->query( $wpdb->prepare( "UPDATE {$table} SET payload_json=%s WHERE id=%d AND status='PENDING'", $json, absint( $row['id'] ) ) ) ) throw new RuntimeException( 'Collegamento di riconferma non salvato nella conferma email.' );
			return true;
		}

		// La conferma può essere già partita prima del completamento della coda consenso.
		// In modalità operativa invia allora un messaggio separato; PROVA/ANTEPRIMA
		// non devono esporre un token personale a un destinatario di test.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT recipient,payload_json,status FROM {$table} WHERE registration_id=%d AND template_type='REGISTRATION_CONFIRMATION' ORDER BY id DESC LIMIT 1 FOR UPDATE", absint( $registration ) ), ARRAY_A );
		if ( $wpdb->last_error ) throw new RuntimeException( 'Impossibile verificare la conferma di iscrizione.' );
		if ( ! $row || ! is_email( (string) $row['recipient'] ) ) return false;
		$payload = json_decode( (string) $row['payload_json'], true );
		if ( ! is_array( $payload ) ) throw new RuntimeException( 'Conferma di iscrizione non leggibile.' );
		$event_id = absint( $wpdb->get_var( $wpdb->prepare( "SELECT event_id FROM {$wpdb->prefix}mi_registrations WHERE id=%d", absint( $registration ) ) ) );
		if ( $wpdb->last_error || ! $event_id ) throw new RuntimeException( 'Evento della conferma non disponibile.' );
		$group = self::reactivation_preview( $token );
		$group_title = sanitize_text_field( (string) ( $group['title'] ?? 'il gruppo' ) );
		$url = MI_Portal::group_contact_reactivation_url( $token );
		$subject = 'Conferma gli inviti a eventi simili';
		$body_html = '<p>Buongiorno.</p><p>Hai scelto di ricevere di nuovo informazioni sugli eventi simili del gruppo <strong>' . esc_html( $group_title ) . '</strong>.</p><p><a href="' . esc_url( $url ) . '">Conferma la tua scelta</a></p>';
		$body_text = 'Hai scelto di ricevere di nuovo informazioni sugli eventi simili del gruppo ' . $group_title . ".\n\nConferma la tua scelta: " . $url;
		$snapshot = MI_Modello_Email::crea_istantanea_istituzionale( $event_id, $subject, 'Conferma la nuova scelta per gli inviti futuri.', $body_html, $body_text, array(), true );
		$status = MI_Spedizione_Email::stato_nuova_email( $snapshot );
		if ( 'PENDING' !== $status ) return false;
		$new_payload = wp_json_encode( array( 'event_id' => $event_id, 'event_title' => sanitize_text_field( (string) ( $payload['event_title'] ?? get_the_title( $event_id ) ) ), 'status' => 'REACTIVATION_REQUIRED', 'email_preview' => $snapshot ) );
		$origin = hash( 'sha256', 'group-contact-reactivation|' . absint( $registration ) . '|' . hash( 'sha256', (string) $token ) );
		if ( false === $new_payload || false === $wpdb->insert( $table, array( 'registration_id' => absint( $registration ), 'recipient' => sanitize_email( (string) $row['recipient'] ), 'template_type' => 'GROUP_CONTACT_REACTIVATION', 'origin_key' => $origin, 'payload_json' => $new_payload, 'status' => $status, 'created_at' => current_time( 'mysql', true ) ), array( '%d', '%s', '%s', '%s', '%s', '%s', '%s' ) ) ) throw new RuntimeException( 'Email per riattivare il consenso non accodata.' );
		MI_Spedizione_Email::pianifica_spedizione();
		return true;
	}

	public static function reactivation_preview( $token ) {
		global $wpdb;
		if ( ! preg_match( '/^[a-f0-9]{64}$/D', (string) $token ) ) return false;
		$table = $wpdb->prefix . 'mi_group_contact_reactivation_tokens';
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT group_id FROM {$table} WHERE token_hash=%s AND expires_at>UTC_TIMESTAMP() LIMIT 1", hash( 'sha256', $token ) ), ARRAY_A );
		if ( $wpdb->last_error || ! $row ) return false;
		return array( 'group_id' => absint( $row['group_id'] ), 'title' => get_the_title( absint( $row['group_id'] ) ) );
	}

	public static function confirm_reactivation_by_token( $token ) {
		global $wpdb;
		if ( ! preg_match( '/^[a-f0-9]{64}$/D', (string) $token ) ) return array( 'status' => 'inactive', 'sheet_synced' => false );
		$token_hash = hash( 'sha256', $token );
		$tokens = $wpdb->prefix . 'mi_group_contact_reactivation_tokens';
		$initial = $wpdb->get_row( $wpdb->prepare( "SELECT group_id,registration_id FROM {$tokens} WHERE token_hash=%s AND expires_at>UTC_TIMESTAMP()", $token_hash ), ARRAY_A );
		if ( $wpdb->last_error ) throw new RuntimeException( 'Impossibile verificare la nuova scelta.' );
		if ( ! $initial ) return array( 'status' => 'inactive', 'sheet_synced' => false );
		$group = absint( $initial['group_id'] ); $registration_id = absint( $initial['registration_id'] );
		$lock_name = 'mi_gc_reactivate_' . substr( hash( 'sha256', $wpdb->prefix . ':' . $token_hash ), 0, 40 );
		if ( 1 !== (int) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s,5)', $lock_name ) ) ) throw new RuntimeException( 'Conferma già in corso. Riprova tra poco.' );
		$confirmed = false;
		try {
			self::checked( $wpdb->query( 'START TRANSACTION' ) );
			$row = $wpdb->get_row( $wpdb->prepare( "SELECT group_id,registration_id,identity_hash FROM {$tokens} WHERE token_hash=%s AND expires_at>UTC_TIMESTAMP() FOR UPDATE", $token_hash ), ARRAY_A );
			if ( $wpdb->last_error ) throw new RuntimeException( 'Impossibile verificare la nuova scelta.' );
			if ( ! $row || absint( $row['group_id'] ) !== $group || absint( $row['registration_id'] ) !== $registration_id ) { self::checked( $wpdb->query( 'COMMIT' ) ); return array( 'status' => 'inactive', 'sheet_synced' => false ); }
			$registration = $wpdb->get_row( $wpdb->prepare( "SELECT buyer_first_name,buyer_last_name,buyer_email,buyer_phone,marketing_consent_id,marketing_accepted_at,event_id FROM {$wpdb->prefix}mi_registrations WHERE id=%d", $registration_id ), ARRAY_A );
			if ( $wpdb->last_error ) throw new RuntimeException( 'Impossibile verificare la nuova scelta.' );
			$buyer = $registration ? array( 'first_name' => $registration['buyer_first_name'], 'last_name' => $registration['buyer_last_name'], 'email' => $registration['buyer_email'], 'phone' => $registration['buyer_phone'] ) : array();
			if ( ! $registration || empty( $registration['marketing_consent_id'] ) || empty( $registration['marketing_accepted_at'] ) || ! hash_equals( (string) $row['identity_hash'], self::suppression_hash( $buyer ) ) ) {
				self::checked( $wpdb->delete( $tokens, array( 'token_hash' => $token_hash ) ) );
				self::checked( $wpdb->query( 'COMMIT' ) );
				return array( 'status' => 'inactive', 'sheet_synced' => false );
			}
			$suppressions = $wpdb->prefix . 'mi_group_contact_suppressions';
			$removed = $wpdb->delete( $suppressions, array( 'group_id' => $group, 'identity_hash' => $row['identity_hash'] ) );
			if ( false === $removed ) throw new RuntimeException( 'Impossibile riattivare la scelta.' );
			if ( ! $removed ) {
				self::checked( $wpdb->delete( $tokens, array( 'token_hash' => $token_hash ) ) );
				self::checked( $wpdb->query( 'COMMIT' ) );
				return array( 'status' => 'inactive', 'sheet_synced' => false );
			}
			$title = get_the_title( absint( $registration['event_id'] ) );
			if ( true !== self::record( $group, $buyer, $title ?: 'Evento', $registration['marketing_accepted_at'] ) ) throw new RuntimeException( 'Impossibile riattivare il contatto.' );
			self::checked( $wpdb->delete( $tokens, array( 'token_hash' => $token_hash ) ) );
			self::checked( $wpdb->query( 'COMMIT' ) );
			$confirmed = true;
		} catch ( Throwable $error ) {
			$wpdb->query( 'ROLLBACK' );
			throw $error;
		} finally {
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock_name ) );
		}
		return array( 'status' => $confirmed ? 'confirmed' : 'inactive', 'sheet_synced' => $confirmed ? self::sync_group( $group ) : false );
	}

	// La riga del gruppo serializza anche consensi provenienti da eventi diversi.
	private static function touch( $group ) {
		global $wpdb;
		$table = $wpdb->prefix . 'mi_contact_groups';
		// Serializza anche il caso in cui più transazioni creino insieme la prima riga del gruppo.
		self::checked( $wpdb->query( $wpdb->prepare( "INSERT INTO {$table} (group_id,revision) VALUES (%d,1) ON DUPLICATE KEY UPDATE revision=revision+1", $group ) ) );
	}

	private static function delivery_lock_name( $group, $contact ) {
		return 'mi_gc_delivery_' . substr( hash( 'sha256', absint( $group ) . ':' . absint( $contact ) ), 0, 40 );
	}

	public static function acquire_delivery_lock( $group, $contact, $timeout = 1 ) {
		global $wpdb;
		$group = absint( $group ); $contact = absint( $contact );
		if ( ! $group || ! $contact ) return false;
		$name = self::delivery_lock_name( $group, $contact );
		return 1 === (int) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s,%d)', $name, max( 0, absint( $timeout ) ) ) );
	}

	public static function release_delivery_lock( $group, $contact ) {
		global $wpdb;
		$group = absint( $group ); $contact = absint( $contact );
		if ( ! $group || ! $contact ) return;
		$name = self::delivery_lock_name( $group, $contact );
		$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $name ) );
	}

	private static function lock_group( $group ) {
		global $wpdb;
		$wpdb->get_var( $wpdb->prepare( "SELECT group_id FROM {$wpdb->prefix}mi_contact_groups WHERE group_id=%d FOR UPDATE", $group ) );
		if ( $wpdb->last_error ) throw new RuntimeException( 'Impossibile bloccare il gruppo.' );
	}

	public static function record( $group, $buyer, $title, $date ) {
		global $wpdb;
		$email = strtolower( trim( (string) ( $buyer['email'] ?? '' ) ) );
		if ( $email && ( ! is_email( $email ) || sanitize_email( $email ) !== $email ) ) throw new RuntimeException( 'Indirizzo email del consenso non valido.' );
		$formatted = MI_Field_Schema::normalize_phone( $buyer['phone'] ?? '' );
		$phone = preg_replace( '/[^0-9+]/', '', $formatted );
		$phone = preg_replace( '/^00/', '+', $phone );
		if ( ! preg_match( '/\d/', $phone ) ) $phone = '';
		if ( ! $email && ! $phone ) return false;
		if ( ! $group ) throw new RuntimeException( 'Gruppo del consenso non disponibile.' );
		$suppression_hash = self::suppression_hash( array( 'email' => $email, 'phone' => $phone ) );
		if ( self::is_suppressed( $group, $suppression_hash ) ) return 'suppressed';
		self::touch( $group );
		// La lettura bloccante vede anche revoche commesse dopo uno snapshot Repeatable Read.
		if ( self::is_suppressed( $group, $suppression_hash, true ) ) return 'suppressed';
		$table = $wpdb->prefix . 'mi_group_contacts';
		$identity = hash( 'sha256', $email ? 'email:' . $email : 'tel:' . $phone );
		$existing = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table WHERE group_id=%d AND identity_hash=%s", $group, $identity ), ARRAY_A );
		if ( $wpdb->last_error ) throw new RuntimeException( 'Lettura contatto non riuscita.' );
		$matches = array();
		$phone_only_matches = array();
		if ( $phone ) {
			// Il lock preso da touch() serializza chi scrive nello stesso gruppo. Evita
			// i gap lock di FOR UPDATE sulle ricerche vuote, che coinvolgono gruppi distinti.
			$matches = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $table WHERE group_id=%d AND phone=%s ORDER BY id LIMIT 2", $group, $phone ), ARRAY_A );
			if ( $wpdb->last_error ) throw new RuntimeException( 'Lettura telefono non riuscita.' );
			if ( $email ) {
				$phone_only_matches = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $table WHERE group_id=%d AND phone=%s AND email='' ORDER BY id LIMIT 2", $group, $phone ), ARRAY_A );
				if ( $wpdb->last_error ) throw new RuntimeException( 'Lettura del contatto telefonico non riuscita.' );
			}
		}
		if ( $email ) {
			if ( count( $phone_only_matches ) > 1 ) return; // Più identità telefoniche storiche: non associare o duplicare un'identità ambigua.
			if ( ! $existing && 1 === count( $phone_only_matches ) ) $existing = $phone_only_matches[0];
			elseif ( $existing && 1 === count( $phone_only_matches ) && (int) $phone_only_matches[0]['id'] !== (int) $existing['id'] ) self::checked( $wpdb->delete( $table, array( 'id' => $phone_only_matches[0]['id'] ) ) );
		} elseif ( ! $existing ) {
			if ( 1 === count( $matches ) ) $existing = $matches[0];
			elseif ( count( $matches ) > 1 ) return; // Cellulare condiviso: non associare né duplicare un'identità ambigua.
		}
		$name = trim( (string) ( $buyer['first_name'] ?? '' ) . ' ' . (string) ( $buyer['last_name'] ?? '' ) );
		if ( ! $email && $existing && ! empty( $existing['email'] ) ) $name = (string) $existing['name'];
		$data = array(
			'group_id' => $group,
			'identity_hash' => $email ? $identity : ( $existing['identity_hash'] ?? $identity ),
			'name' => $name,
			'email' => $email ?: ( $existing['email'] ?? '' ),
			'phone' => $phone ?: ( $existing['phone'] ?? '' ),
			'event_title' => $title,
			'accepted_at' => $date,
		);
		if ( $existing ) {
			self::checked( $wpdb->update( $table, $data, array( 'id' => $existing['id'] ) ) );
		} else {
			// Una lettura ripetibile può non vedere un consenso inserito da una
			// transazione concorrente prima del lock sul gruppo. L'indice univoco
			// resta l'arbitro finale: aggiorna quel record senza fallire o duplicarlo.
			$insert = $wpdb->query( $wpdb->prepare(
				"INSERT INTO {$table} (group_id,identity_hash,name,email,phone,event_title,accepted_at) VALUES (%d,%s,%s,%s,%s,%s,%s) ON DUPLICATE KEY UPDATE name=VALUES(name),email=VALUES(email),phone=VALUES(phone),event_title=VALUES(event_title),accepted_at=VALUES(accepted_at)",
				$data['group_id'], $data['identity_hash'], $data['name'], $data['email'], $data['phone'], $data['event_title'], $data['accepted_at']
			) );
			self::checked( $insert );
		}
		return true;
	}

	private static function record_revocation( $group, $contact, $method, $actor_id ) {
		global $wpdb;
		$identity_hash = self::suppression_hash( array( 'email' => $contact['email'] ?? '', 'phone' => $contact['phone'] ?? '' ) );
		if ( ! $identity_hash ) throw new RuntimeException( 'Identità del contatto non disponibile per la revoca.' );
		$now = current_time( 'mysql', true );
		$suppressions = $wpdb->prefix . 'mi_group_contact_suppressions';
		$result = $wpdb->query( $wpdb->prepare( "INSERT INTO {$suppressions} (group_id,identity_hash,revoked_at,actor_id,method) VALUES (%d,%s,%s,%d,%s) ON DUPLICATE KEY UPDATE revoked_at=VALUES(revoked_at),actor_id=VALUES(actor_id),method=VALUES(method)", absint( $group ), $identity_hash, $now, absint( $actor_id ), sanitize_key( $method ) ) );
		if ( false === $result ) throw new RuntimeException( 'Soppressione della revoca non salvata.' );
		$log = $wpdb->prefix . 'mi_group_contact_revocation_log';
		self::checked( $wpdb->insert( $log, array( 'group_id' => absint( $group ), 'identity_hash' => $identity_hash, 'revoked_at' => $now, 'actor_id' => absint( $actor_id ), 'method' => sanitize_key( $method ) ), array( '%d', '%s', '%s', '%d', '%s' ) ) );
	}

	public static function revoke( $group, $id ) {
		global $wpdb;
		$group = absint( $group ); $id = absint( $id );
		if ( ! $group || ! $id ) return false;
		if ( ! self::acquire_delivery_lock( $group, $id, 5 ) ) throw new RuntimeException( 'La spedizione del contatto è ancora in corso. Riprova tra poco.' );
		$removed = false;
		try {
			self::checked( $wpdb->query( 'START TRANSACTION' ) );
			$contacts_table = $wpdb->prefix . 'mi_group_contacts';
			self::lock_group( $group );
			$contact = $wpdb->get_row( $wpdb->prepare( "SELECT id,identity_hash,email,phone FROM {$contacts_table} WHERE group_id=%d AND id=%d FOR UPDATE", $group, $id ), ARRAY_A );
			if ( $wpdb->last_error ) throw new RuntimeException( 'Impossibile verificare il contatto.' );
			if ( $contact ) {
				self::touch( $group );
				self::record_revocation( $group, $contact, 'operator', get_current_user_id() );
				self::delete_tokens( $group, $id );
				$removed = (bool) self::checked( $wpdb->delete( $contacts_table, array( 'group_id' => $group, 'id' => $id ) ) );
			}
			self::checked( $wpdb->query( $removed ? 'COMMIT' : 'ROLLBACK' ) );
		} catch ( Throwable $error ) {
			$wpdb->query( 'ROLLBACK' );
			throw $error;
		} finally {
			self::release_delivery_lock( $group, $id );
		}
		if ( $removed ) self::sync_group( $group );
		return $removed;
	}

	private static function delete_tokens( $group, $contact ) {
		global $wpdb;
		self::checked( $wpdb->delete( $wpdb->prefix . 'mi_group_contact_revocation_tokens', array( 'group_id' => $group, 'contact_id' => $contact ) ) );
	}

	public static function create_revocation_token( $group, $contact ) {
		global $wpdb;
		$token = bin2hex( random_bytes( 32 ) );
		$inserted = $wpdb->insert(
			$wpdb->prefix . 'mi_group_contact_revocation_tokens',
			array( 'token_hash' => hash( 'sha256', $token ), 'group_id' => absint( $group ), 'contact_id' => absint( $contact ), 'created_at' => current_time( 'mysql', true ) ),
			array( '%s', '%d', '%d', '%s' )
		);
		if ( false === $inserted ) throw new RuntimeException( 'Collegamento di revoca non salvato.' );
		return $token;
	}

	public static function delete_revocation_token( $token ) {
		global $wpdb;
		self::checked( $wpdb->delete( $wpdb->prefix . 'mi_group_contact_revocation_tokens', array( 'token_hash' => hash( 'sha256', (string) $token ) ) ) );
	}

	public static function revocation_preview( $token ) {
		global $wpdb;
		if ( ! preg_match( '/^[a-f0-9]{64}$/D', (string) $token ) ) return false;
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT g.group_id,p.id FROM {$wpdb->prefix}mi_group_contact_revocation_tokens g JOIN {$wpdb->prefix}mi_group_contacts p ON p.group_id=g.group_id AND p.id=g.contact_id WHERE g.token_hash=%s LIMIT 1", hash( 'sha256', $token ) ), ARRAY_A );
		if ( $wpdb->last_error || ! $row ) return false;
		return array( 'group_id' => absint( $row['group_id'] ), 'title' => get_the_title( absint( $row['group_id'] ) ) );
	}

	public static function revoke_by_token( $token ) {
		global $wpdb;
		if ( ! preg_match( '/^[a-f0-9]{64}$/D', (string) $token ) ) return array( 'status' => 'inactive', 'sheet_synced' => false );
		$token_hash = hash( 'sha256', $token );
		$token_row = $wpdb->get_row( $wpdb->prepare( "SELECT group_id,contact_id FROM {$wpdb->prefix}mi_group_contact_revocation_tokens WHERE token_hash=%s", $token_hash ), ARRAY_A );
		if ( $wpdb->last_error ) throw new RuntimeException( 'Impossibile verificare la revoca.' );
		if ( ! $token_row ) return array( 'status' => 'inactive', 'sheet_synced' => false );
		$group = absint( $token_row['group_id'] );
		$contact = absint( $token_row['contact_id'] );
		if ( ! self::acquire_delivery_lock( $group, $contact, 5 ) ) throw new RuntimeException( 'La spedizione del contatto è ancora in corso. Riprova tra poco.' );
		$revoked = false;
		try {
			self::checked( $wpdb->query( 'START TRANSACTION' ) );
			$tokens_table = $wpdb->prefix . 'mi_group_contact_revocation_tokens';
			$current_token = $wpdb->get_row( $wpdb->prepare( "SELECT group_id,contact_id FROM {$tokens_table} WHERE token_hash=%s FOR UPDATE", $token_hash ), ARRAY_A );
			if ( $wpdb->last_error ) throw new RuntimeException( 'Impossibile verificare la revoca.' );
			if ( ! $current_token || absint( $current_token['group_id'] ) !== $group || absint( $current_token['contact_id'] ) !== $contact ) {
				self::checked( $wpdb->query( 'COMMIT' ) );
				return array( 'status' => 'inactive', 'sheet_synced' => false );
			}
			$contacts_table = $wpdb->prefix . 'mi_group_contacts';
			self::lock_group( $group );
			$active = $wpdb->get_row( $wpdb->prepare( "SELECT id,identity_hash,email,phone FROM {$contacts_table} WHERE group_id=%d AND id=%d FOR UPDATE", $group, $contact ), ARRAY_A );
			if ( $wpdb->last_error ) throw new RuntimeException( 'Impossibile verificare il contatto.' );
			if ( ! $active ) {
				self::delete_tokens( $group, $contact );
				self::checked( $wpdb->query( 'COMMIT' ) );
				return array( 'status' => 'inactive', 'sheet_synced' => false );
			}
			self::touch( $group );
			self::record_revocation( $group, $active, 'self_service', 0 );
			self::delete_tokens( $group, $contact );
			self::checked( $wpdb->delete( $contacts_table, array( 'group_id' => $group, 'id' => $contact ) ) );
			self::checked( $wpdb->query( 'COMMIT' ) );
			$revoked = true;
		} catch ( Throwable $error ) {
			$wpdb->query( 'ROLLBACK' );
			throw $error;
		} finally {
			self::release_delivery_lock( $group, $contact );
		}
		return array( 'status' => $revoked ? 'revoked' : 'inactive', 'sheet_synced' => $revoked ? self::sync_group( $group ) : false );
	}

	public static function snapshot( $group ) {
		global $wpdb;
		$group = absint( $group );
		if ( ! $group ) return new WP_Error( 'mi_contacts_group', 'Gruppo non valido.', array( 'status' => 404 ) );
		$post = get_post( $group );
		if ( ! $post || MI_Event_Post_Type::GROUP_TYPE !== $post->post_type || 'trash' === $post->post_status ) return array( 'ok' => true, 'contacts' => array(), 'title' => 'Gruppo rimosso' );
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id,name,email,phone,accepted_at,event_title FROM {$wpdb->prefix}mi_group_contacts WHERE group_id=%d ORDER BY id", $group ), ARRAY_A );
		if ( $wpdb->last_error ) return new WP_Error( 'mi_contacts_read', 'Lettura contatti non riuscita.', array( 'status' => 503 ) );
		return array( 'ok' => true, 'contacts' => is_array( $rows ) ? $rows : array(), 'title' => get_the_title( $group ) );
	}

	public static function sync() {
		global $wpdb;
		self::process_pending( 0, 5 );
		$table = $wpdb->prefix . 'mi_contact_groups';
		$contacts = $wpdb->prefix . 'mi_group_contacts';
		$tokens = $wpdb->prefix . 'mi_group_contact_revocation_tokens';
		$consent_queue = $wpdb->prefix . 'mi_group_contact_consent_queue';
		$suppressions = $wpdb->prefix . 'mi_group_contact_suppressions';
		$revocation_log = $wpdb->prefix . 'mi_group_contact_revocation_log';
		$reactivation_tokens = $wpdb->prefix . 'mi_group_contact_reactivation_tokens';
		$orphan = $wpdb->get_var( $wpdb->prepare(
			"SELECT cg.group_id FROM {$table} cg LEFT JOIN {$wpdb->posts} p ON p.ID=cg.group_id WHERE (p.ID IS NULL OR p.post_type<>%s OR p.post_status='trash') AND (cg.synced<cg.revision OR EXISTS (SELECT 1 FROM {$contacts} c WHERE c.group_id=cg.group_id) OR EXISTS (SELECT 1 FROM {$tokens} t WHERE t.group_id=cg.group_id) OR EXISTS (SELECT 1 FROM {$consent_queue} q WHERE q.group_id=cg.group_id) OR EXISTS (SELECT 1 FROM {$suppressions} s WHERE s.group_id=cg.group_id) OR EXISTS (SELECT 1 FROM {$revocation_log} l WHERE l.group_id=cg.group_id) OR EXISTS (SELECT 1 FROM {$reactivation_tokens} r WHERE r.group_id=cg.group_id)) ORDER BY cg.group_id LIMIT 1",
			MI_Event_Post_Type::GROUP_TYPE
		) );
		if ( $wpdb->last_error ) return;
		if ( $orphan ) {
			$group_id = absint( $orphan );
			try {
				if ( self::purge_group( $group_id, false ) ) self::sync_group( $group_id );
			} catch ( Throwable $error ) {
				error_log( 'Modulo Iscrizioni: pulizia contatti del gruppo rinviata.' );
			}
			return;
		}
		$cursor = absint( get_option( 'mi_group_contacts_sync_cursor', 0 ) );
		$group_id = $wpdb->get_var( $wpdb->prepare( "SELECT group_id FROM {$table} WHERE (synced<revision OR repair_token<>'') AND group_id>%d ORDER BY group_id LIMIT 1", $cursor ) );
		if ( $wpdb->last_error ) return;
		if ( ! $group_id ) {
			if ( $cursor ) update_option( 'mi_group_contacts_sync_cursor', 0, false );
			$group_id = $wpdb->get_var( "SELECT group_id FROM {$table} WHERE synced<revision OR repair_token<>'' ORDER BY group_id LIMIT 1" );
		}
		if ( $group_id ) {
			update_option( 'mi_group_contacts_sync_cursor', absint( $group_id ), false );
			self::sync_group( absint( $group_id ) );
		}
	}

	/** Elimina il consenso attivo e i token di un gruppo dismesso; conserva il tombstone per svuotare il foglio. */
	public static function purge_group( $group_id, $sync = true ) {
		global $wpdb;
		$group_id = absint( $group_id );
		if ( ! $group_id ) return false;
		$state = $wpdb->prefix . 'mi_contact_groups';
		$contacts = $wpdb->prefix . 'mi_group_contacts';
		$tokens = $wpdb->prefix . 'mi_group_contact_revocation_tokens';
		$consent_queue = $wpdb->prefix . 'mi_group_contact_consent_queue';
		$suppressions = $wpdb->prefix . 'mi_group_contact_suppressions';
		$revocation_log = $wpdb->prefix . 'mi_group_contact_revocation_log';
		$reactivation_tokens = $wpdb->prefix . 'mi_group_contact_reactivation_tokens';
		$contact_rows = $wpdb->get_results( $wpdb->prepare( "SELECT id FROM {$contacts} WHERE group_id=%d ORDER BY id", $group_id ), ARRAY_A );
		if ( $wpdb->last_error || ! is_array( $contact_rows ) ) throw new RuntimeException( 'Impossibile verificare i contatti del gruppo.' );
		$locked_contacts = array();
		foreach ( array_map( 'absint', array_column( $contact_rows, 'id' ) ) as $contact_id ) {
			if ( ! self::acquire_delivery_lock( $group_id, $contact_id, 0 ) ) {
				foreach ( $locked_contacts as $locked_id ) self::release_delivery_lock( $group_id, $locked_id );
				throw new RuntimeException( 'La spedizione di un contatto è ancora in corso. Riprova tra poco.' );
			}
			$locked_contacts[] = $contact_id;
		}
		try {
			self::checked( $wpdb->query( 'START TRANSACTION' ) );
			$state_exists = (bool) $wpdb->get_var( $wpdb->prepare( "SELECT group_id FROM {$state} WHERE group_id=%d FOR UPDATE", $group_id ) );
			$contact_count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$contacts} WHERE group_id=%d", $group_id ) );
			$token_count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$tokens} WHERE group_id=%d", $group_id ) );
			$pending_count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$consent_queue} WHERE group_id=%d", $group_id ) );
			$suppression_count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$suppressions} WHERE group_id=%d", $group_id ) );
			$log_count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$revocation_log} WHERE group_id=%d", $group_id ) );
			$reactivation_count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$reactivation_tokens} WHERE group_id=%d", $group_id ) );
			if ( $wpdb->last_error ) throw new RuntimeException( 'Impossibile verificare i dati del gruppo.' );
			if ( ! $state_exists && ! $contact_count && ! $token_count && ! $pending_count && ! $suppression_count && ! $log_count && ! $reactivation_count ) {
				self::checked( $wpdb->query( 'COMMIT' ) );
				return false;
			}
			$current_rows = $wpdb->get_results( $wpdb->prepare( "SELECT id FROM {$contacts} WHERE group_id=%d ORDER BY id FOR UPDATE", $group_id ), ARRAY_A );
			if ( $wpdb->last_error || ! is_array( $current_rows ) ) throw new RuntimeException( 'Impossibile ricontrollare i contatti del gruppo.' );
			$current_ids = array_map( 'absint', array_column( $current_rows, 'id' ) );
			if ( $current_ids !== $locked_contacts ) throw new RuntimeException( 'Il gruppo è cambiato durante l’eliminazione. Riprova.' );
			if ( $state_exists || $contact_count || $token_count ) self::touch( $group_id );
			self::checked( $wpdb->delete( $contacts, array( 'group_id' => $group_id ) ) );
			self::checked( $wpdb->delete( $tokens, array( 'group_id' => $group_id ) ) );
			self::checked( $wpdb->delete( $consent_queue, array( 'group_id' => $group_id ) ) );
			self::checked( $wpdb->delete( $suppressions, array( 'group_id' => $group_id ) ) );
			self::checked( $wpdb->delete( $revocation_log, array( 'group_id' => $group_id ) ) );
			self::checked( $wpdb->delete( $reactivation_tokens, array( 'group_id' => $group_id ) ) );
			self::checked( $wpdb->query( 'COMMIT' ) );
		} catch ( Throwable $error ) {
			$wpdb->query( 'ROLLBACK' );
			throw $error;
		} finally {
			foreach ( $locked_contacts as $locked_id ) self::release_delivery_lock( $group_id, $locked_id );
		}
		return $sync ? self::sync_group( $group_id ) : true;
	}

	public static function sync_group( $group_id, $repair_token = '' ) {
		global $wpdb;
		$group_id = absint( $group_id );
		if ( ! $group_id ) return false;
		$repair_token = (string) $repair_token;
		if ( $repair_token && ! preg_match( '/^[A-Za-z0-9]{32,64}$/D', $repair_token ) ) return false;
		$lock_name = 'mi_gc_sync_' . substr( hash( 'sha256', $wpdb->prefix . ':' . $group_id ), 0, 40 );
		if ( 1 !== (int) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s,0)', $lock_name ) ) ) return false;
		try {
		$table = $wpdb->prefix . 'mi_contact_groups';
		$group = $wpdb->get_row( $wpdb->prepare( "SELECT group_id,revision,synced,sheet_id,repair_token,repair_completed_token FROM {$table} WHERE group_id=%d", $group_id ), ARRAY_A );
		if ( $wpdb->last_error || ! $group ) { error_log( 'MI_GROUP_CONTACT_SYNC_STATE_UNAVAILABLE' ); return false; }
		// Se un ripristino precedente è fallito, riusa la sua chiave idempotente:
		// il lock di gruppo garantisce che non sia ancora in esecuzione.
		if ( ! $repair_token && $group['repair_token'] ) $repair_token = (string) $group['repair_token'];
		if ( $repair_token && hash_equals( (string) $group['repair_completed_token'], $repair_token ) ) return true;
		if ( $repair_token ) {
			if ( $group['repair_token'] && ! hash_equals( (string) $group['repair_token'], $repair_token ) ) return false;
			if ( ! $group['repair_token'] ) {
				$claimed = $wpdb->query( $wpdb->prepare( "UPDATE {$table} SET repair_token=%s WHERE group_id=%d AND repair_token=''", $repair_token, $group_id ) );
				if ( false === $claimed ) { error_log( 'MI_GROUP_CONTACT_REPAIR_CLAIM_FAILED' ); return false; }
				$group = $wpdb->get_row( $wpdb->prepare( "SELECT group_id,revision,synced,sheet_id,repair_token,repair_completed_token FROM {$table} WHERE group_id=%d", $group_id ), ARRAY_A );
				if ( ! $group || ! hash_equals( (string) $group['repair_token'], $repair_token ) ) return false;
			}
		} elseif ( $group['repair_token'] ) {
			return false;
		}
		if ( ! $repair_token && (int) $group['synced'] >= (int) $group['revision'] && preg_match( '/^[A-Za-z0-9_-]{20,120}$/D', (string) $group['sheet_id'] ) ) return true;
		$sync_payload = array( 'group_id' => absint( $group['group_id'] ), 'revision' => absint( $group['revision'] ), 'sheet_id' => (string) $group['sheet_id'] );
		if ( $repair_token ) { $sync_payload['force_recreate'] = true; $sync_payload['repair_token'] = $repair_token; }
		try { $result = MI_Workspace_Client::request( 'SYNC_GROUP_CONTACTS', $sync_payload ); }
		catch ( Throwable $error ) { error_log( 'MI_GROUP_CONTACT_SYNC_REMOTE_FAILURE' ); return false; }
		if ( is_wp_error( $result ) ) { error_log( 'MI_GROUP_CONTACT_SYNC_REMOTE_ERROR_' . sanitize_key( $result->get_error_code() ) ); return false; }
		if ( ! preg_match( '/^[A-Za-z0-9_-]{20,120}$/D', $result['sheet_id'] ?? '' ) ) { error_log( 'MI_GROUP_CONTACT_SYNC_INVALID_SHEET_ID' ); return false; }
		if ( $group['sheet_id'] && $result['sheet_id'] !== $group['sheet_id'] && empty( $result['sheet_replaced'] ) ) { error_log( 'MI_GROUP_CONTACT_SYNC_SHEET_ID_MISMATCH' ); return false; }
		if ( $repair_token && empty( $result['sheet_replaced'] ) ) { error_log( 'MI_GROUP_CONTACT_REPAIR_NOT_REPLACED' ); return false; }
		$updated = $repair_token
			? $wpdb->query( $wpdb->prepare( "UPDATE {$table} SET synced=GREATEST(synced,%d),sheet_id=%s,repair_completed_token=%s,repair_token='' WHERE group_id=%d AND repair_token=%s", $group['revision'], $result['sheet_id'], $repair_token, $group['group_id'], $repair_token ) )
			: $wpdb->query( $wpdb->prepare( "UPDATE {$table} SET synced=GREATEST(synced,%d),sheet_id=%s WHERE group_id=%d", $group['revision'], $result['sheet_id'], $group['group_id'] ) );
		if ( false === $updated ) { error_log( 'MI_GROUP_CONTACT_SYNC_SAVE_FAILED' ); return false; }
		if ( $repair_token && 0 === $updated ) {
			$completed = $wpdb->get_var( $wpdb->prepare( "SELECT repair_completed_token FROM {$table} WHERE group_id=%d", $group_id ) );
			if ( ! is_string( $completed ) || ! hash_equals( $completed, $repair_token ) ) return false;
		}
		$latest = $wpdb->get_row( $wpdb->prepare( "SELECT revision,synced FROM {$table} WHERE group_id=%d", $group_id ), ARRAY_A );
		$complete = $latest && (int) $latest['synced'] >= (int) $latest['revision'];
		if ( ! $complete ) error_log( 'MI_GROUP_CONTACT_SYNC_REVISION_PENDING' );
		return $complete;
		} finally {
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock_name ) );
		}
	}

	public static function render( $group ) {
		global $wpdb;
		$state = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}mi_contact_groups WHERE group_id=%d", $group ), ARRAY_A );
		if ( ! $state ) return;
		$contacts = $wpdb->get_results( $wpdb->prepare( "SELECT id,name,email,phone FROM {$wpdb->prefix}mi_group_contacts WHERE group_id=%d ORDER BY name,id", $group ), ARRAY_A );
		?>
		<details><summary>Contatti del gruppo per eventi simili</summary>
		<?php if ( $state['sheet_id'] ) : ?><p><a href="<?php echo esc_url( 'https://docs.google.com/spreadsheets/d/' . $state['sheet_id'] . '/edit' ); ?>">Apri il foglio contatti del gruppo</a></p><?php endif; ?>
		<?php if ( $state['repair_token'] ) : ?><p>Ripristino del foglio in attesa. Usa il comando qui sotto per completarlo.</p><?php elseif ( $state['revision'] !== $state['synced'] ) : ?><p>Aggiornamento del foglio in attesa.</p><?php endif; ?>
		<p>Se il foglio è stato eliminato o non è più accessibile, puoi ricreare la proiezione dai contatti conservati nel database.</p>
		<form method="post" data-mi-confirm="Ricreare il foglio contatti del gruppo? Il contenuto sarà ricostruito dal database.">
		<input type="hidden" name="mi_portal_action" value="repair_group_contact_sheet"><input type="hidden" name="group_id" value="<?php echo esc_attr( $group ); ?>">
		<input type="hidden" name="repair_token" value="<?php echo esc_attr( $state['repair_token'] ?: wp_generate_password( 48, false, false ) ); ?>">
		<?php wp_nonce_field( 'mi_portal_manage_groups', 'mi_portal_nonce' ); ?>
		<button type="submit">Ricrea il foglio contatti del gruppo</button></form>
		<?php if ( $contacts ) : ?><form method="post" data-mi-confirm="Revocare il consenso di questo contatto per il gruppo?">
		<input type="hidden" name="mi_portal_action" value="revoke_contact"><input type="hidden" name="group_id" value="<?php echo esc_attr( $group ); ?>">
		<?php wp_nonce_field( 'mi_portal_manage_groups', 'mi_portal_nonce' ); ?>
		<label>Contatto da revocare<select name="contact_id" required><option value="">Scegli un contatto</option><?php foreach ( $contacts as $contact ) : ?><option value="<?php echo esc_attr( $contact['id'] ); ?>"><?php echo esc_html( $contact['name'] . ' · ' . ( $contact['email'] ?: $contact['phone'] ) ); ?></option><?php endforeach; ?></select></label>
		<button type="submit">Revoca il consenso per questo gruppo</button></form><?php else : ?><p>Nessun contatto attivo ha chiesto informazioni su eventi simili.</p><?php endif; ?></details>
		<?php
	}
}

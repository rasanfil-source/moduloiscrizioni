<?php
defined( 'ABSPATH' ) || exit;

final class MI_Group_Contacts {
	public static function install( $charset ) {
		global $wpdb;
		dbDelta( "CREATE TABLE {$wpdb->prefix}mi_contact_groups (
			group_id bigint unsigned NOT NULL,
			revision bigint unsigned NOT NULL DEFAULT 0,
			synced bigint unsigned NOT NULL DEFAULT 0,
			sheet_id varchar(120) NOT NULL DEFAULT '',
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
		return 3 === (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND ENGINE='InnoDB' AND TABLE_NAME IN (%s,%s,%s)", $wpdb->prefix . 'mi_contact_groups', $wpdb->prefix . 'mi_group_contacts', $wpdb->prefix . 'mi_group_contact_revocation_tokens' ) );
	}

	private static function checked( $result ) {
		if ( false === $result ) throw new RuntimeException( 'Impossibile aggiornare i contatti del gruppo.' );
		return $result;
	}

	// La riga del gruppo serializza anche consensi provenienti da eventi diversi.
	private static function touch( $group ) {
		global $wpdb;
		$table = $wpdb->prefix . 'mi_contact_groups';
		// Serializza anche il caso in cui più transazioni creino insieme la prima riga del gruppo.
		$lock_name = 'mi_gc_touch_' . substr( hash( 'sha256', $wpdb->prefix . ':' . absint( $group ) ), 0, 40 );
		if ( 1 !== (int) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s,%d)', $lock_name, 30 ) ) ) {
			throw new RuntimeException( 'Impossibile bloccare i contatti del gruppo.' );
		}
		try {
			self::checked( $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$table} (group_id,revision) VALUES (%d,0)", $group ) ) );
			self::checked( $wpdb->query( $wpdb->prepare( "UPDATE {$table} SET revision=revision+1 WHERE group_id=%d", $group ) ) );
		} finally {
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock_name ) );
		}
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
		if ( ! $email && ! $phone ) return;
		if ( ! $group ) throw new RuntimeException( 'Gruppo del consenso non disponibile.' );
		self::touch( $group );
		$table = $wpdb->prefix . 'mi_group_contacts';
		$identity = hash( 'sha256', $email ? 'email:' . $email : 'tel:' . $phone );
		$existing = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table WHERE group_id=%d AND identity_hash=%s FOR UPDATE", $group, $identity ), ARRAY_A );
		if ( $wpdb->last_error ) throw new RuntimeException( 'Lettura contatto non riuscita.' );
		$matches = array();
		if ( $phone ) {
			$matches = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $table WHERE group_id=%d AND phone=%s ORDER BY id LIMIT 2 FOR UPDATE", $group, $phone ), ARRAY_A );
			if ( $wpdb->last_error ) throw new RuntimeException( 'Lettura telefono non riuscita.' );
		}
		if ( $email ) {
			$phone_only = array_values( array_filter( $matches, static function ( $row ) { return '' === (string) $row['email']; } ) );
			if ( ! $existing && 1 === count( $matches ) && 1 === count( $phone_only ) ) $existing = $matches[0];
			elseif ( $existing && 1 === count( $matches ) && 1 === count( $phone_only ) && (int) $matches[0]['id'] !== (int) $existing['id'] ) self::checked( $wpdb->delete( $table, array( 'id' => $matches[0]['id'] ) ) );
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
		self::checked( $existing ? $wpdb->update( $table, $data, array( 'id' => $existing['id'] ) ) : $wpdb->insert( $table, $data ) );
	}

	public static function revoke( $group, $id ) {
		global $wpdb;
		$group = absint( $group ); $id = absint( $id );
		if ( ! $group || ! $id ) return false;
		if ( ! self::acquire_delivery_lock( $group, $id, 65 ) ) throw new RuntimeException( 'La spedizione del contatto è ancora in corso. Riprova tra poco.' );
		$removed = false;
		try {
			self::checked( $wpdb->query( 'START TRANSACTION' ) );
			$contacts_table = $wpdb->prefix . 'mi_group_contacts';
			self::lock_group( $group );
			$contact = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$contacts_table} WHERE group_id=%d AND id=%d FOR UPDATE", $group, $id ) );
			if ( $wpdb->last_error ) throw new RuntimeException( 'Impossibile verificare il contatto.' );
			if ( $contact ) {
				self::touch( $group );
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
		if ( ! self::acquire_delivery_lock( $group, $contact, 65 ) ) throw new RuntimeException( 'La spedizione del contatto è ancora in corso. Riprova tra poco.' );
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
			$active = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$contacts_table} WHERE group_id=%d AND id=%d FOR UPDATE", $group, $contact ) );
			if ( $wpdb->last_error ) throw new RuntimeException( 'Impossibile verificare il contatto.' );
			if ( ! $active ) {
				self::delete_tokens( $group, $contact );
				self::checked( $wpdb->query( 'COMMIT' ) );
				return array( 'status' => 'inactive', 'sheet_synced' => false );
			}
			self::touch( $group );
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
		$table = $wpdb->prefix . 'mi_contact_groups';
		$contacts = $wpdb->prefix . 'mi_group_contacts';
		$tokens = $wpdb->prefix . 'mi_group_contact_revocation_tokens';
		$orphan = $wpdb->get_var( $wpdb->prepare(
			"SELECT cg.group_id FROM {$table} cg LEFT JOIN {$wpdb->posts} p ON p.ID=cg.group_id WHERE (p.ID IS NULL OR p.post_type<>%s OR p.post_status='trash') AND (cg.synced<cg.revision OR EXISTS (SELECT 1 FROM {$contacts} c WHERE c.group_id=cg.group_id) OR EXISTS (SELECT 1 FROM {$tokens} t WHERE t.group_id=cg.group_id)) ORDER BY cg.group_id LIMIT 1",
			MI_Event_Post_Type::GROUP_TYPE
		) );
		if ( $wpdb->last_error ) return;
		if ( $orphan ) {
			$group_id = absint( $orphan );
			if ( self::purge_group( $group_id, false ) ) self::sync_group( $group_id );
			return;
		}
		$cursor = absint( get_option( 'mi_group_contacts_sync_cursor', 0 ) );
		$group_id = $wpdb->get_var( $wpdb->prepare( "SELECT group_id FROM {$table} WHERE synced<revision AND group_id>%d ORDER BY group_id LIMIT 1", $cursor ) );
		if ( $wpdb->last_error ) return;
		if ( ! $group_id ) {
			if ( $cursor ) update_option( 'mi_group_contacts_sync_cursor', 0, false );
			$group_id = $wpdb->get_var( "SELECT group_id FROM {$table} WHERE synced<revision ORDER BY group_id LIMIT 1" );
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
		$contact_rows = $wpdb->get_results( $wpdb->prepare( "SELECT id FROM {$contacts} WHERE group_id=%d ORDER BY id", $group_id ), ARRAY_A );
		if ( $wpdb->last_error || ! is_array( $contact_rows ) ) throw new RuntimeException( 'Impossibile verificare i contatti del gruppo.' );
		$locked_contacts = array();
		foreach ( array_map( 'absint', array_column( $contact_rows, 'id' ) ) as $contact_id ) {
			if ( ! self::acquire_delivery_lock( $group_id, $contact_id, 65 ) ) {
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
			if ( $wpdb->last_error ) throw new RuntimeException( 'Impossibile verificare i dati del gruppo.' );
			if ( ! $state_exists && ! $contact_count && ! $token_count ) {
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
			self::checked( $wpdb->query( 'COMMIT' ) );
		} catch ( Throwable $error ) {
			$wpdb->query( 'ROLLBACK' );
			throw $error;
		} finally {
			foreach ( $locked_contacts as $locked_id ) self::release_delivery_lock( $group_id, $locked_id );
		}
		return $sync ? self::sync_group( $group_id ) : true;
	}

	public static function sync_group( $group_id ) {
		global $wpdb;
		$group_id = absint( $group_id );
		if ( ! $group_id ) return false;
		$lock_name = 'mi_gc_sync_' . substr( hash( 'sha256', $wpdb->prefix . ':' . $group_id ), 0, 40 );
		if ( 1 !== (int) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s,0)', $lock_name ) ) ) return false;
		try {
		$table = $wpdb->prefix . 'mi_contact_groups';
		$group = $wpdb->get_row( $wpdb->prepare( "SELECT group_id,revision,synced,sheet_id FROM {$table} WHERE group_id=%d", $group_id ), ARRAY_A );
		if ( $wpdb->last_error || ! $group ) return false;
		if ( (int) $group['synced'] >= (int) $group['revision'] && preg_match( '/^[A-Za-z0-9_-]{20,120}$/D', (string) $group['sheet_id'] ) ) return true;
		$sync_payload = array( 'group_id' => absint( $group['group_id'] ), 'revision' => absint( $group['revision'] ), 'sheet_id' => (string) $group['sheet_id'] );
		try { $result = MI_Workspace_Client::request( 'SYNC_GROUP_CONTACTS', $sync_payload ); }
		catch ( Throwable $error ) { return false; }
		if ( is_wp_error( $result ) || ! preg_match( '/^[A-Za-z0-9_-]{20,120}$/D', $result['sheet_id'] ?? '' ) ) return false;
		$updated = $wpdb->query( $wpdb->prepare( "UPDATE {$table} SET synced=GREATEST(synced,%d),sheet_id=%s WHERE group_id=%d", $group['revision'], $result['sheet_id'], $group['group_id'] ) );
		if ( false === $updated ) return false;
		$latest = $wpdb->get_row( $wpdb->prepare( "SELECT revision,synced FROM {$table} WHERE group_id=%d", $group_id ), ARRAY_A );
		return $latest && (int) $latest['synced'] >= (int) $latest['revision'];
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
		<?php if ( $state['revision'] !== $state['synced'] ) : ?><p>Aggiornamento del foglio in attesa.</p><?php endif; ?>
		<?php if ( $contacts ) : ?><form method="post" data-mi-confirm="Revocare il consenso di questo contatto per il gruppo?">
		<input type="hidden" name="mi_portal_action" value="revoke_contact"><input type="hidden" name="group_id" value="<?php echo esc_attr( $group ); ?>">
		<?php wp_nonce_field( 'mi_portal_manage_groups', 'mi_portal_nonce' ); ?>
		<label>Contatto da revocare<select name="contact_id" required><option value="">Scegli un contatto</option><?php foreach ( $contacts as $contact ) : ?><option value="<?php echo esc_attr( $contact['id'] ); ?>"><?php echo esc_html( $contact['name'] . ' · ' . ( $contact['email'] ?: $contact['phone'] ) ); ?></option><?php endforeach; ?></select></label>
		<button type="submit">Revoca il consenso per questo gruppo</button></form><?php else : ?><p>Nessun contatto attivo ha chiesto informazioni su eventi simili.</p><?php endif; ?></details>
		<?php
	}
}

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
		return 2 === (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND ENGINE='InnoDB' AND TABLE_NAME IN (%s,%s)", $wpdb->prefix . 'mi_contact_groups', $wpdb->prefix . 'mi_group_contacts' ) );
	}

	private static function checked( $result ) {
		if ( false === $result ) throw new RuntimeException( 'Impossibile aggiornare i contatti del gruppo.' );
		return $result;
	}

	// La riga del gruppo serializza anche consensi provenienti da eventi diversi.
	private static function touch( $group ) {
		global $wpdb;
		self::checked( $wpdb->query( $wpdb->prepare( "INSERT INTO {$wpdb->prefix}mi_contact_groups (group_id,revision) VALUES (%d,1) ON DUPLICATE KEY UPDATE revision=revision+1", $group ) ) );
	}

	public static function record( $group, $buyer, $title, $date ) {
		global $wpdb;
		$email = strtolower( trim( $buyer['email'] ) );
		$formatted = MI_Field_Schema::normalize_phone( $buyer['phone'] );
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
		if ( $phone ) {
			$matches = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $table WHERE group_id=%d AND phone=%s ORDER BY id LIMIT 2 FOR UPDATE", $group, $phone ), ARRAY_A );
			if ( $wpdb->last_error ) throw new RuntimeException( 'Lettura telefono non riuscita.' );
			if ( 1 === count( $matches ) && ( ! $email || ! $matches[0]['email'] ) ) {
				if ( $existing && $existing['id'] !== $matches[0]['id'] ) self::checked( $wpdb->delete( $table, array( 'id' => $matches[0]['id'] ) ) );
				else $existing = $matches[0];
			}
		}
		$data = array( 'group_id' => $group, 'identity_hash' => $email ? $identity : ( $existing['identity_hash'] ?? $identity ), 'name' => trim( $buyer['first_name'] . ' ' . $buyer['last_name'] ), 'email' => $email ?: ( $existing['email'] ?? '' ), 'phone' => $phone ?: ( $existing['phone'] ?? '' ), 'event_title' => $title, 'accepted_at' => $date );
		self::checked( $existing ? $wpdb->update( $table, $data, array( 'id' => $existing['id'] ) ) : $wpdb->insert( $table, $data ) );
	}

	public static function revoke( $group, $id ) {
		global $wpdb;
		self::checked( $wpdb->query( 'START TRANSACTION' ) );
		try {
			self::touch( $group );
			$count = self::checked( $wpdb->delete( $wpdb->prefix . 'mi_group_contacts', array( 'group_id' => $group, 'id' => $id ) ) );
			self::checked( $wpdb->query( $count ? 'COMMIT' : 'ROLLBACK' ) );
			return (bool) $count;
		} catch ( Throwable $error ) {
			$wpdb->query( 'ROLLBACK' );
			throw $error;
		}
	}

	public static function snapshot( $group ) {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id,name,email,phone,accepted_at,event_title FROM {$wpdb->prefix}mi_group_contacts WHERE group_id=%d ORDER BY id", $group ), ARRAY_A );
		if ( $wpdb->last_error ) return new WP_Error( 'mi_contacts_read', 'Lettura contatti non riuscita.', array( 'status' => 503 ) );
		return array( 'ok' => true, 'contacts' => $rows, 'title' => get_the_title( $group ) );
	}

	public static function sync() {
		global $wpdb;
		$table = $wpdb->prefix . 'mi_contact_groups';
		$groups = $wpdb->get_results( "SELECT group_id,revision,sheet_id FROM $table WHERE synced<revision ORDER BY group_id", ARRAY_A );
		foreach ( $groups as $group ) {
			$result = MI_Workspace_Client::request( 'SYNC_GROUP_CONTACTS', $group );
			if ( is_wp_error( $result ) || ! preg_match( '/^[A-Za-z0-9_-]{20,120}$/D', $result['sheet_id'] ?? '' ) ) continue;
			$wpdb->query( $wpdb->prepare( "UPDATE $table SET synced=GREATEST(synced,%d),sheet_id=%s WHERE group_id=%d", $group['revision'], $result['sheet_id'], $group['group_id'] ) );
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

<?php

defined( 'ABSPATH' ) || exit;

final class MI_Activator {
	const SCHEMA_REVISION = 17;
	public static function activate() {
		self::upgrade_schema( true );
		self::ensure_schedule();
	}

	public static function deactivate() {
		wp_unschedule_hook( 'mi_sync_workspace_pending' );
		wp_unschedule_hook( 'mi_sync_workspace_registration' );
		wp_unschedule_hook( 'mi_spedisci_email_in_coda' );
		wp_unschedule_hook( 'mi_prepara_comunicazioni' );
		wp_unschedule_hook( 'mi_pulisci_email_jobs' );
		wp_unschedule_hook( 'mi_web_push_registration' );
		wp_unschedule_hook( 'mi_riprova_notifica_pubblicazione' );
		wp_unschedule_hook( 'mi_expire_registrations' );
		wp_unschedule_hook( 'mi_promote_available_places' );
		wp_unschedule_hook( 'mi_pulisci_bozze_cestinate' );
		wp_unschedule_hook( 'mi_organizza_fogli_evento' );
		// Rimuove anche le occorrenze che hanno l'ID evento negli argomenti.
		wp_unschedule_hook( 'mi_refresh_event_sheet' );
		wp_unschedule_hook( 'mi_sync_workspace_event' );
	}

	public static function maybe_upgrade() {
		if ( MI_VERSION !== get_option( 'mi_db_version' ) || self::SCHEMA_REVISION !== (int) get_option( 'mi_db_schema_revision', 0 ) ) {
			self::upgrade_schema( false );
		}
		if ( get_option( 'mi_schema_upgrade_failed', false ) ) add_action( 'admin_notices', array( __CLASS__, 'schema_notice' ) );
		self::ensure_schedule();
	}

	public static function schema_notice() {
		if ( ! current_user_can( 'manage_options' ) ) return;
		echo '<div class="notice notice-error"><p>Modulo iscrizioni: aggiornamento del database incompleto. Il sistema ritenterà tra cinque minuti. Se il problema persiste, verificare i permessi ALTER/CREATE del database e il registro errori del server.</p></div>';
	}

	private static function upgrade_schema( $activation ) {
		global $wpdb;
		$retry_key = 'mi_schema_retry_' . self::SCHEMA_REVISION;
		if ( ! $activation && get_transient( $retry_key ) ) return;
		$lock = 'mi_schema_' . md5( DB_NAME . ':' . $wpdb->prefix );
		if ( 1 !== (int) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 0)', $lock ) ) ) return;
		try {
			if ( ! $activation && get_transient( $retry_key ) ) return;
			if ( ! $activation && MI_VERSION === get_option( 'mi_db_version' ) && self::SCHEMA_REVISION === (int) get_option( 'mi_db_schema_revision' ) ) return;
			set_transient( $retry_key, 1, 300 );
			if ( ! self::create_tables() ) {
				update_option( 'mi_schema_upgrade_failed', true, false );
				error_log( 'MI_SCHEMA_UPGRADE_INCOMPLETE' );
				return;
			}
			self::add_roles_and_capabilities();
			self::ensure_default_groups();
			update_option( 'mi_db_schema_revision', self::SCHEMA_REVISION, false );
			update_option( 'mi_db_version', MI_VERSION, false );
			delete_option( 'mi_schema_upgrade_failed' );
			delete_transient( $retry_key );
		} catch ( Throwable $error ) {
			update_option( 'mi_schema_upgrade_failed', true, false );
			error_log( 'MI_SCHEMA_UPGRADE_INCOMPLETE' );
		} finally {
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
		}
	}

	public static function cron_schedules( $schedules ) {
		$schedules['mi_five_minutes'] = array( 'interval' => 300, 'display' => 'Ogni cinque minuti' );
		return $schedules;
	}

	private static function ensure_schedule() {
		// Aggiorna anche le installazioni che avevano il recupero orario.
		if ( wp_next_scheduled( 'mi_sync_workspace_pending' ) && 'mi_five_minutes' !== wp_get_schedule( 'mi_sync_workspace_pending' ) ) {
			wp_clear_scheduled_hook( 'mi_sync_workspace_pending' );
		}
		if ( ! wp_next_scheduled( 'mi_sync_workspace_pending' ) ) {
			wp_schedule_event( time() + 1, 'mi_five_minutes', 'mi_sync_workspace_pending' );
		}
		if ( wp_next_scheduled( 'mi_expire_registrations' ) && 'mi_five_minutes' !== wp_get_schedule( 'mi_expire_registrations' ) ) wp_clear_scheduled_hook( 'mi_expire_registrations' );
		if ( ! wp_next_scheduled( 'mi_expire_registrations' ) ) {
			wp_schedule_event( time() + 300, 'mi_five_minutes', 'mi_expire_registrations' );
		}
		if ( ! wp_next_scheduled( 'mi_pulisci_bozze_cestinate' ) ) {
			wp_schedule_event( time() + DAY_IN_SECONDS, 'daily', 'mi_pulisci_bozze_cestinate' );
		}
	}

	/** Crea soltanto i gruppi iniziali mancanti, senza modificare dati esistenti. */
	private static function ensure_default_groups() {
		$groups = array(
			'parrocchia' => 'Parrocchia',
			'12-ceste'   => '12 Ceste',
			'icef'       => 'ICEF',
			'escursioni' => 'Escursioni',
			'visite'     => 'Visite',
		);
		foreach ( $groups as $slug => $name ) {
			if ( get_page_by_path( $slug, OBJECT, MI_Event_Post_Type::GROUP_TYPE ) ) {
				continue;
			}
			wp_insert_post(
				array(
					'post_type'   => MI_Event_Post_Type::GROUP_TYPE,
					'post_status' => 'publish',
					'post_title'  => $name,
					'post_name'   => $slug,
				)
			);
		}
	}

	private static function create_tables() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		if ( class_exists( 'MI_Travel' ) && ! MI_Travel::create_table() ) return false;
		$charset = $wpdb->get_charset_collate();
		if ( ! MI_Group_Contacts::install( $charset ) ) return false;
		$registrations = $wpdb->prefix . 'mi_registrations';
		$items = $wpdb->prefix . 'mi_registration_items';
		$participants = $wpdb->prefix . 'mi_participants';
		$counters = $wpdb->prefix . 'mi_event_counters';
		$outbox = $wpdb->prefix . 'mi_email_outbox';
		$payments = $wpdb->prefix . 'mi_payments';
		$ticket_counters = $wpdb->prefix . 'mi_ticket_counters';
		$event_revisions = $wpdb->prefix . 'mi_event_revisions';
		$registration_events = $wpdb->prefix . 'mi_registration_events';
		$rooms = $wpdb->prefix . 'mi_rooms';
		$management_state = $wpdb->prefix . 'mi_management_state';
		$management_requests = $wpdb->prefix . 'mi_management_requests';
		$push_subscriptions = $wpdb->prefix . 'mi_web_push_subscriptions';

		dbDelta( "CREATE TABLE {$registrations} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			order_code varchar(32) NOT NULL,
			event_id bigint(20) unsigned NOT NULL,
			status varchar(24) NOT NULL,
			buyer_first_name varchar(80) NOT NULL,
			buyer_last_name varchar(80) NOT NULL,
			buyer_email varchar(254) NOT NULL,
			buyer_phone varchar(32) NOT NULL,
			special_requests text NULL,
			total_qty smallint(5) unsigned NOT NULL,
			economic_mode varchar(24) NOT NULL DEFAULT 'REGISTRATION_ONLY',
			total_cents int(10) unsigned NOT NULL DEFAULT 0,
			initial_due_cents int(10) unsigned NOT NULL DEFAULT 0,
			balance_cents int(10) unsigned NOT NULL DEFAULT 0,
			payment_methods_json longtext NULL,
			order_options_json longtext NULL,
			quote_adjustments_json longtext NULL,
			common_allocations_json longtext NULL,
			idempotency_key varchar(64) NOT NULL,
			workspace_status varchar(24) NOT NULL DEFAULT 'PENDING',
			workspace_attempts smallint(5) unsigned NOT NULL DEFAULT 0,
			workspace_next_attempt_at datetime NULL,
			workspace_last_error varchar(80) NULL,
			workspace_synced_at datetime NULL,
			workspace_revision bigint(20) unsigned NOT NULL DEFAULT 0,
			event_revision_id bigint(20) unsigned NULL,
			event_revision_hash varchar(64) NULL,
			snapshot_json longtext NULL,
			privacy_consent_id varchar(100) NULL,
			privacy_policy_version varchar(64) NULL,
			privacy_accepted_at datetime NULL,
			marketing_consent_id varchar(100) NULL,
			marketing_accepted_at datetime NULL,
			expires_at datetime NULL,
			payment_deadline_at datetime NULL,
			waitlist_offer_token_hash char(64) NULL,
			waitlist_partial_type varchar(80) NULL,
			waitlist_partial_participant_id bigint(20) unsigned NULL,
			waitlist_partial_attempts_json longtext NULL,
			waitlist_together tinyint unsigned NOT NULL DEFAULT 0,
			waitlist_offered_at datetime NULL,
			waitlist_offer_expires_at datetime NULL,
			waitlist_reminder_for_start_at datetime NULL,
			capacity_released_at datetime NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY order_code (order_code),
			UNIQUE KEY idempotency_key (event_id,idempotency_key),
			KEY event_status (event_id,status),
			KEY event_created (event_id,created_at),
			KEY workspace_status (workspace_status),
			KEY workspace_queue (workspace_status,workspace_next_attempt_at,workspace_attempts,id),
			KEY waitlist_queue (event_id,status,capacity_released_at,created_at),
			KEY waitlist_offer_expiry (status,waitlist_offer_expires_at),
			KEY payment_deadline (status,payment_deadline_at),
			KEY pending_expiry (status,expires_at)
		) ENGINE=InnoDB {$charset};" );

		dbDelta( "CREATE TABLE {$items} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			registration_id bigint(20) unsigned NOT NULL,
			ticket_type_code varchar(64) NOT NULL,
			ticket_type_name varchar(180) NOT NULL DEFAULT '',
			quantity smallint(5) unsigned NOT NULL,
			unit_price_cents int(10) unsigned NOT NULL DEFAULT 0,
			options_json longtext NULL,
			PRIMARY KEY  (id),
			KEY registration_id (registration_id)
		) ENGINE=InnoDB {$charset};" );

		dbDelta( "CREATE TABLE {$participants} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			registration_id bigint(20) unsigned NOT NULL,
			ticket_type_code varchar(64) NOT NULL DEFAULT '',
			ticket_index smallint(5) unsigned NOT NULL DEFAULT 0,
			first_name varchar(80) NOT NULL,
			last_name varchar(80) NOT NULL,
			extra_json longtext NULL,
			deposit_due_cents bigint(20) unsigned NULL,
			room_code varchar(80) NOT NULL DEFAULT '',
			options_json longtext NULL,
			status varchar(24) NOT NULL DEFAULT 'ACTIVE',
			cancellation_token_hash char(64) NULL,
			cancelled_at datetime NULL,
			cancellation_actor varchar(120) NULL,
			PRIMARY KEY  (id),
			KEY registration_id (registration_id),
			KEY participant_status (registration_id,status),
			KEY room_occupancy (room_code,status,registration_id)
		) ENGINE=InnoDB {$charset};" );

		$cancellation_tokens = $wpdb->prefix . 'mi_cancellation_tokens';
		dbDelta( "CREATE TABLE {$cancellation_tokens} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			participant_id bigint(20) unsigned NOT NULL,
			token_hash char(64) NOT NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY token_hash (token_hash),
			KEY participant_id (participant_id)
		) ENGINE=InnoDB {$charset};" );

		dbDelta( "CREATE TABLE {$counters} (
			event_id bigint(20) unsigned NOT NULL,
			confirmed_count int(10) unsigned NOT NULL DEFAULT 0,
			waitlisted_count int(10) unsigned NOT NULL DEFAULT 0,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (event_id)
		) ENGINE=InnoDB {$charset};" );

		dbDelta( "CREATE TABLE {$ticket_counters} (
			event_id bigint(20) unsigned NOT NULL,
			ticket_type_code varchar(64) NOT NULL,
			confirmed_count int(10) unsigned NOT NULL DEFAULT 0,
			waitlisted_count int(10) unsigned NOT NULL DEFAULT 0,
			updated_at datetime NOT NULL,
			PRIMARY KEY (event_id,ticket_type_code)
		) ENGINE=InnoDB {$charset};" );

		dbDelta( "CREATE TABLE {$event_revisions} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			event_id bigint(20) unsigned NOT NULL,
			revision_number int(10) unsigned NOT NULL,
			config_hash varchar(64) NOT NULL,
			config_json longtext NOT NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY event_revision (event_id,revision_number),
			UNIQUE KEY event_hash (event_id,config_hash)
		) ENGINE=InnoDB {$charset};" );

		dbDelta( "CREATE TABLE {$registration_events} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			registration_id bigint(20) unsigned NOT NULL,
			event_type varchar(40) NOT NULL,
			from_status varchar(24) NULL,
			to_status varchar(24) NULL,
			actor_label varchar(120) NULL,
			detail_json longtext NULL,
			created_at datetime NOT NULL,
			source_cancellation_id bigint(20) unsigned NULL,
			PRIMARY KEY  (id),
			KEY registration_id (registration_id),
			UNIQUE KEY cancellation_seat (source_cancellation_id),
			KEY reg_type (registration_id,event_type),
			KEY type_actor (event_type,actor_label)
		) ENGINE=InnoDB {$charset};" );

		dbDelta( "CREATE TABLE {$outbox} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			registration_id bigint(20) unsigned NOT NULL,
			recipient varchar(254) NOT NULL,
			template_type varchar(40) NOT NULL,
			origin_key varchar(64) NULL,
			payload_json longtext NOT NULL,
			status varchar(24) NOT NULL DEFAULT 'PREVIEW',
			attempts smallint(5) unsigned NOT NULL DEFAULT 0,
			last_error varchar(190) NULL,
			sent_at datetime NULL,
			processing_started_at datetime NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY registration_id (registration_id),
			UNIQUE KEY origin_key (origin_key),
			KEY status (status),
			KEY dispatch_queue (status,attempts,id)
		) ENGINE=InnoDB {$charset};" );

		dbDelta( "CREATE TABLE {$payments} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			registration_id bigint(20) unsigned NOT NULL,
			reverses_payment_id bigint(20) unsigned NULL,
			transaction_kind varchar(24) NOT NULL DEFAULT 'PAYMENT',
			movement_kind varchar(24) NOT NULL DEFAULT '',
			request_hash char(64) NULL,
			installment_kind varchar(24) NOT NULL DEFAULT 'FULL',
			participant_allocations_json longtext NULL,
			effective_at datetime NOT NULL,
			amount_cents int(10) unsigned NOT NULL DEFAULT 0,
			payment_source varchar(24) NOT NULL,
			external_reference varchar(120) NULL,
			operator_label varchar(120) NULL,
			administrative_note text NULL,
			origin_channel varchar(24) NOT NULL DEFAULT 'WORDPRESS',
			origin_id varchar(120) NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY registration_id (registration_id),
			KEY effective_at (effective_at),
			UNIQUE KEY origin_payment (origin_channel,origin_id)
		) ENGINE=InnoDB {$charset};" );
		dbDelta( "CREATE TABLE {$rooms} (
			event_id bigint(20) unsigned NOT NULL,
			code varchar(80) NOT NULL,
			name varchar(120) NOT NULL,
			capacity smallint unsigned NOT NULL,
			PRIMARY KEY  (event_id,code)
		) ENGINE=InnoDB {$charset};" );
		dbDelta( "CREATE TABLE {$management_state} (
			event_id bigint(20) unsigned NOT NULL,
			revision bigint(20) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (event_id)
		) ENGINE=InnoDB {$charset};" );
		dbDelta( "CREATE TABLE {$management_requests} (
			request_id varchar(100) NOT NULL,
			event_id bigint(20) unsigned NOT NULL,
			registration_id bigint(20) unsigned NOT NULL,
			request_hash char(64) NOT NULL,
			actor_id bigint(20) unsigned NOT NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (request_id),
			KEY event_requests (event_id,created_at)
		) ENGINE=InnoDB {$charset};" );

		$nonce_table = $wpdb->prefix . 'mi_workspace_nonces';
		dbDelta( "CREATE TABLE {$nonce_table} (
			nonce_hash char(64) NOT NULL,
			expires_at bigint(20) unsigned NOT NULL,
			PRIMARY KEY  (nonce_hash),
			KEY expires_at (expires_at)
		) ENGINE=InnoDB {$charset};" );
		dbDelta( "CREATE TABLE {$push_subscriptions} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			user_id bigint(20) unsigned NOT NULL,
			endpoint_hash char(64) NOT NULL,
			endpoint text NOT NULL,
			p256dh varchar(128) NOT NULL,
			auth varchar(128) NOT NULL,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY endpoint_hash (endpoint_hash),
			KEY user_id (user_id)
		) ENGINE=InnoDB {$charset};" );
		dbDelta( "CREATE TABLE {$wpdb->prefix}mi_booking_codes (
			event_id bigint(20) unsigned NOT NULL,
			prefix varchar(16) NOT NULL,
			sequence bigint(20) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (event_id),
			UNIQUE KEY prefix (prefix)
		) ENGINE=InnoDB {$charset};" );
		$wpdb->query( "UPDATE {$registrations} SET payment_deadline_at = expires_at WHERE payment_deadline_at IS NULL AND expires_at IS NOT NULL AND status IN ('CONFIRMED','PENDING_PAYMENT')" );

		self::backfill_ticket_counters( $ticket_counters, $registrations, $items );
		// Completa la migrazione degli indici prima di registrare lo schema come aggiornato.
		$registration_columns = $wpdb->get_col( "SHOW COLUMNS FROM {$registrations}" );
		$nonce_primary = $wpdb->get_row( "SHOW INDEX FROM {$nonce_table} WHERE Key_name='PRIMARY'", ARRAY_A );
		$seat_index = $wpdb->get_results( "SHOW INDEX FROM {$registration_events} WHERE Key_name='cancellation_seat'", ARRAY_A );
		$required_registration_columns = array( 'waitlist_partial_type', 'waitlist_partial_participant_id', 'waitlist_partial_attempts_json', 'waitlist_reminder_for_start_at' );
		return ! $wpdb->last_error && ! array_diff( $required_registration_columns, (array) $registration_columns ) && count( (array) $seat_index ) === 1 && 'source_cancellation_id' === $seat_index[0]['Column_name'] && 0 === (int) $seat_index[0]['Non_unique'] && self::repair_audit_index( $registration_events ) && 'nonce_hash' === ( $nonce_primary['Column_name'] ?? '' );
	}

	/** dbDelta non sostituisce un indice omonimo con colonne differenti. */
	private static function repair_audit_index( $table ) {
		global $wpdb;
		$read_columns = static function () use ( $wpdb, $table ) {
			$rows = $wpdb->get_results( "SHOW INDEX FROM {$table} WHERE Key_name='type_actor'", ARRAY_A );
			if ( $wpdb->last_error ) return null;
			usort( $rows, static function ( $a, $b ) { return (int) $a['Seq_in_index'] <=> (int) $b['Seq_in_index']; } );
			return array_column( $rows, 'Column_name' );
		};
		$expected = array( 'event_type', 'actor_label' );
		$columns = $read_columns();
		if ( null === $columns ) return false;
		if ( $expected === $columns ) return true;
		// Un solo ALTER: un errore non lascia intenzionalmente una tabella senza indice.
		$drop = $columns ? 'DROP INDEX type_actor, ' : '';
		if ( false === $wpdb->query( "ALTER TABLE {$table} {$drop}ADD INDEX type_actor (event_type,actor_label)" ) ) return false;
		return $expected === $read_columns();
	}

	private static function backfill_ticket_counters( $ticket_counters, $registrations, $items ) {
		global $wpdb;
		$now = current_time( 'mysql', true );
		$participants = $wpdb->prefix . 'mi_participants';
		$wpdb->query(
			$wpdb->prepare(
				"INSERT INTO {$ticket_counters} (event_id, ticket_type_code, confirmed_count, waitlisted_count, updated_at)
				 SELECT r.event_id, p.ticket_type_code,
				 SUM(CASE WHEN r.capacity_released_at IS NULL AND (
					 r.status IN ('CONFIRMED','PENDING_PAYMENT','TRAVEL_PENDING') OR
					 (r.status = 'WAITLIST_OFFERED' AND (r.waitlist_partial_type IS NULL OR
					  p.id = COALESCE(r.waitlist_partial_participant_id, (
						 SELECT MIN(p2.id) FROM {$participants} p2
						 WHERE p2.registration_id = r.id AND p2.status = 'ACTIVE' AND p2.ticket_type_code = r.waitlist_partial_type
					  ), 0)))
				 ) THEN 1 ELSE 0 END),
				 SUM(CASE WHEN r.capacity_released_at IS NULL AND (
					 r.status = 'WAITLISTED' OR
					 (r.status = 'WAITLIST_OFFERED' AND r.waitlist_partial_type IS NOT NULL AND
					  p.id <> COALESCE(r.waitlist_partial_participant_id, (
						 SELECT MIN(p2.id) FROM {$participants} p2
						 WHERE p2.registration_id = r.id AND p2.status = 'ACTIVE' AND p2.ticket_type_code = r.waitlist_partial_type
					  ), 0))
				 ) THEN 1 ELSE 0 END), %s
				 FROM {$participants} p INNER JOIN {$registrations} r ON r.id = p.registration_id
				 WHERE p.status = 'ACTIVE'
				 GROUP BY r.event_id, p.ticket_type_code
				 ON DUPLICATE KEY UPDATE event_id={$ticket_counters}.event_id",
				$now
			)
		);
	}

	private static function add_roles_and_capabilities() {
		$common = array(
			'read'                     => true,
			'mi_portal_access'         => true,
			'mi_manage_events'         => true,
			'mi_publish_events'        => true,
			'mi_view_registrations'    => true,
			'mi_manage_payments'       => true,
			'mi_manage_communications' => true,
		);
		$roles = array(
			'mi_registration_manager' => array(
				'name' => 'Gestore iscrizioni',
				'caps' => array_merge( $common, array( 'mi_manage_all_events' => true, 'mi_create_events' => true, 'mi_manage_groups' => true, 'mi_manage_module_users' => true ) ),
			),
			'mi_group_manager' => array(
				'name' => 'Gestore gruppo',
				'caps' => array_merge( $common, array( 'mi_create_events' => true ) ),
			),
			'mi_assigned_event_manager' => array(
				'name' => 'Gestore evento',
				'caps' => $common,
			),
		);
		$all_plugin_capabilities = array( 'mi_portal_access', 'mi_manage_all_events', 'mi_create_events', 'mi_manage_events', 'mi_publish_events', 'mi_view_registrations', 'mi_manage_payments', 'mi_manage_communications', 'mi_manage_groups', 'mi_manage_module_users' );
		foreach ( $roles as $slug => $definition ) {
			add_role( $slug, $definition['name'], $definition['caps'] );
			$role = get_role( $slug );
			if ( ! $role ) continue;
			foreach ( $all_plugin_capabilities as $capability ) $role->remove_cap( $capability );
			foreach ( $definition['caps'] as $capability => $grant ) $role->add_cap( $capability, $grant );
		}
		self::migrate_legacy_roles();
		$administrator = get_role( 'administrator' );
		if ( $administrator ) {
			foreach ( $all_plugin_capabilities as $capability ) {
				$administrator->add_cap( $capability );
			}
		}
	}

	/** Applica una sola volta la mappatura dei ruoli, preservando gli ambiti già assegnati. */
	private static function migrate_legacy_roles() {
		$mapping = array(
			'mi_secretary'      => 'mi_registration_manager',
			'mi_event_manager'  => 'mi_group_manager',
			'mi_event_operator' => 'mi_assigned_event_manager',
		);
		foreach ( $mapping as $legacy_role => $new_role ) {
			$users = get_users( array( 'role' => $legacy_role, 'fields' => array( 'ID' ) ) );
			foreach ( $users as $user_record ) {
				$user = get_user_by( 'id', (int) $user_record->ID );
				if ( ! $user ) continue;
				if ( 'mi_event_operator' === $legacy_role ) {
					$groups = array_values( array_filter( array_map( 'absint', (array) get_user_meta( $user->ID, '_mi_activity_scope', true ) ) ) );
					$events = $groups ? get_posts( array(
						'post_type' => MI_Event_Post_Type::EVENT_TYPE, 'post_status' => array( 'publish', 'draft', 'private' ),
						'numberposts' => -1, 'fields' => 'ids', 'meta_query' => array( array( 'key' => '_mi_activity_id', 'value' => $groups, 'compare' => 'IN', 'type' => 'NUMERIC' ) ),
					) ) : array();
					update_user_meta( $user->ID, '_mi_event_scope', array_values( array_unique( array_map( 'absint', $events ) ) ) );
				}
				$user->remove_role( $legacy_role );
				$user->add_role( $new_role );
				if ( in_array( $new_role, array( 'mi_registration_manager', 'mi_assigned_event_manager' ), true ) ) delete_user_meta( $user->ID, '_mi_activity_scope' );
			}
			remove_role( $legacy_role );
		}
	}
}

<?php
defined( 'ABSPATH' ) || exit;
require_once __DIR__ . '/class-mi-transaction.php';

final class MI_Event_Save_Rejected extends RuntimeException {}

/** Una sola transazione locale per richiesta, sul collegamento WordPress principale. */
final class MI_Portal_Event_Save {
	private $id = 0;
	private $active = false;
	private $cache_was_suspended;
	private $shared_cache;
	private $connection;
	private $uncertain = false;
	private $expected = array();
	private $slugs = array();
	private $jobs = array();
	private $priority;
	private $published = false;
	private $attached = false;
	private $cover_prefix = '';
	private $cover_directory = '';
	private $cover_session;

	// Isola i nomi del solo upload di copertina, incluse le varianti generate da WordPress.
	public function name_cover( $file ) {
		if ( $this->active && ! empty( $_FILES['cover_image']['tmp_name'] ) && ( $file['tmp_name'] ?? '' ) === $_FILES['cover_image']['tmp_name'] ) {
			$this->cover_prefix = 'mi-' . wp_generate_uuid4() . '-';
			$file['name'] = $this->cover_prefix . $file['name'];
		}
		return $file;
	}

	public function track_cover( $upload ) {
		if ( $this->cover_prefix && ! empty( $upload['file'] ) && 0 === strpos( basename( $upload['file'] ), $this->cover_prefix ) ) {
			$this->cover_directory = dirname( $upload['file'] );
			try {
				$this->cover_session = $this->cover_server();
			} catch ( Throwable $e ) {
				$this->cover_session = null;
			}
		}
		return $upload;
	}

	// Use the actual WordPress writer. Never infer rollback from a failed read.
	private function cover_server() {
		global $wpdb;
		$db = $wpdb->dbh;
		$res = $db->query( 'SELECT CONNECTION_ID(), DATABASE(), CURRENT_USER(), USER(), @@hostname, @@port, @@server_id' );
		if ( ! $res ) return null;
		$row = $res->fetch_row();
		$res->free();
		return $row && ! in_array( null, $row, true ) ? $row : null;
	}

	private function cover_is_orphan() {
		global $wpdb;
		$old = $this->cover_session;
		$attachment = (int) ( $this->expected['_thumbnail_id'] ?? 0 );
		if ( ! $old || ! $attachment || ! $this->id || ! preg_match( '/^mi-[a-f0-9-]{36}-$/D', $this->cover_prefix ) ) return false;
		if ( 'wpdb' !== get_class( $wpdb ) || ! $wpdb->check_connection( false ) ) return false;
		$current = $this->cover_server();
		if ( ! $current || $old[0] === $current[0] || array_slice( $old, 1 ) !== array_slice( $current, 1 ) ) return false;
		$db = $wpdb->dbh;
		$previous = (int) $old[0];
		// Check session termination before opening the read view for the attachment.
		$result = $db->query( "SELECT COUNT(*) FROM information_schema.PROCESSLIST WHERE ID=$previous" );
		if ( ! $result || '0' !== (string) $result->fetch_row()[0] ) return false;
		if ( ( new MI_Transaction() )->active() ) return false;
		$result = $db->query(
			"SELECT EXISTS(SELECT 1 FROM {$wpdb->posts} WHERE ID=$attachment)
			 OR EXISTS(SELECT 1 FROM {$wpdb->postmeta} WHERE post_id=$attachment
			 OR (post_id={$this->id} AND meta_key='_thumbnail_id' AND meta_value='$attachment'))
			 OR EXISTS(SELECT 1 FROM {$wpdb->postmeta} WHERE meta_key='_wp_attached_file'
			 AND meta_value LIKE '%{$this->cover_prefix}%')"
		);
		return $result && '0' === (string) $result->fetch_row()[0] && $current === $this->cover_server();
	}

	private function discard_rolled_back_cover() {
		if ( ! $this->cover_directory || ! $this->cover_prefix || ! is_dir( $this->cover_directory ) ) return;
		$uploads = wp_get_upload_dir();
		$base = realpath( $uploads['basedir'] );
		$dir = realpath( $this->cover_directory );
		if ( ! $base || ! $dir || 0 !== strpos( trailingslashit( wp_normalize_path( $dir ) ), trailingslashit( wp_normalize_path( $base ) ) ) ) return;
		foreach ( new DirectoryIterator( $dir ) as $entry ) {
			if ( 0 !== strpos( $entry->getFilename(), $this->cover_prefix ) || $entry->isLink() || ! $entry->isFile() ) continue;
			wp_delete_file_from_directory( $entry->getPathname(), $dir );
		}
	}

	public static function refresh( $id ) {
		wp_cache_delete( $id, 'posts' );
		wp_cache_delete( $id, 'post_meta' );
	}

	public function begin( $id, $version, $status ) {
		global $wpdb;
		$this->id = (int) $id;
		if ( $this->active ) throw new RuntimeException( 'nested' );
		$this->connection = new MI_Transaction();
		if ( $this->connection->active() ) throw new RuntimeException( 'nested' );
		$tables = array( $wpdb->posts, $wpdb->postmeta, $wpdb->options, $wpdb->prefix . 'mi_rooms', $wpdb->prefix . 'mi_management_state', $wpdb->prefix . 'mi_event_revisions' );
		$sql = "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND ENGINE='InnoDB' AND TABLE_NAME IN (%s,%s,%s,%s,%s,%s)";
		if ( count( $tables ) !== (int) $wpdb->get_var( $wpdb->prepare( $sql, $tables ) ) ) throw new RuntimeException( 'engine' );
		$this->connection->control( 'START TRANSACTION', false, true );
		$this->active = true;
		register_shutdown_function( array( $this, 'abort' ) );
		$this->check();
		// WP_Post::get_instance can use wp_cache_set even when additions are suspended.
		// Keep Redis post groups request-local until the transaction has ended.
		$cache = $GLOBALS['wp_object_cache'] ?? null;
		if ( function_exists( 'wp_using_ext_object_cache' ) && wp_using_ext_object_cache() &&
			is_object( $cache ) && method_exists( $cache, 'redis_instance' ) &&
			method_exists( $cache, 'add_non_persistent_groups' ) ) {
			$local = clone $cache;
			$local->add_non_persistent_groups( array( 'posts', 'post_meta' ) );
			if ( isset( $local->ignored_groups ) && array_diff( array( 'posts', 'post_meta' ), $local->ignored_groups ) ) {
				throw new RuntimeException( 'cache' );
			}
			$this->shared_cache = $cache;
			$GLOBALS['wp_object_cache'] = $local;
		}
		if ( $id ) {
			$row = $wpdb->get_row( $wpdb->prepare( "SELECT post_status,post_type FROM {$wpdb->posts} WHERE ID=%d FOR UPDATE", $id ) );
			if ( ! $row || $row->post_status !== $status || MI_Event_Post_Type::EVENT_TYPE !== $row->post_type ) throw new MI_Event_Save_Rejected( 'Stato evento cambiato. Ricarica la scheda.' );
			$versions = $wpdb->get_col( $wpdb->prepare( "SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id=%d AND meta_key='_mi_portal_edit_version' FOR UPDATE", $id ) );
			if ( $wpdb->last_error || count( $versions ) > 1 || (int) ( $versions[0] ?? 0 ) !== (int) $version ) throw new MI_Event_Save_Rejected( 'Versione evento cambiata. Ricarica la scheda.' );
			self::refresh( $id );
		}
		if ( function_exists( 'wp_suspend_cache_addition' ) ) {
			$this->cache_was_suspended = wp_suspend_cache_addition();
			wp_suspend_cache_addition( true );
		}
		$this->attached = true;
		if ( ! empty( $_FILES['cover_image']['tmp_name'] ) ) {
			add_filter( 'wp_handle_upload_prefilter', array( $this, 'name_cover' ), PHP_INT_MAX );
			add_filter( 'wp_handle_upload', array( $this, 'track_cover' ), 1 );
		}
		add_filter( 'update_post_metadata', array( $this, 'remember' ), PHP_INT_MAX, 4 );
		add_filter( 'delete_post_metadata', array( $this, 'forget' ), PHP_INT_MAX, 4 );
		add_filter( 'pre_schedule_event', array( $this, 'defer' ), 1, 2 );
		$hook = 'save_post_' . MI_Event_Post_Type::EVENT_TYPE;
		$cb = array( 'MI_Spedizione_Email', 'notifica_pubblicazione' );
		$this->priority = has_action( $hook, $cb );
		if ( false !== $this->priority ) remove_action( $hook, $cb, $this->priority );
	}

	public function created( $id ) {
		$this->id = (int) $id;
	}

	public function inventory_parent() {
		$this->check();
		return $this->connection;
	}

	private function check() {
		global $wpdb;
		try {
			$this->connection->expect( true );
		} catch ( Throwable $e ) {
			$this->uncertain = true;
			throw new RuntimeException( 'session' );
		}
	}

	public function remember( $check, $id, $key, $value ) {
		if ( (int) $id === $this->id && ( 0 === strpos( $key, '_mi_' ) || '_thumbnail_id' === $key ) ) $this->expected[$key] = (string) maybe_serialize( $value );
		return $check;
	}

	public function forget( $check, $id, $key, $value ) {
		if ( (int) $id === $this->id && 0 === strpos( $key, '_mi_' ) && '' === $value ) $this->expected[$key] = null;
		return $check;
	}

	public function defer( $pre, $event ) {
		if ( null === $pre && (int) ( $event->args[0] ?? 0 ) === $this->id && in_array( $event->hook, array( 'mi_promote_available_places', 'mi_riprova_notifica_pubblicazione' ), true ) ) {
			$this->jobs[$event->hook] = clone $event;
			return true;
		}
		return $pre;
	}

	public function slug( $slug, $release ) {
		$old = sanitize_title( (string) get_post_meta( $this->id, '_mi_public_slug', true ) );
		$new = sanitize_title( strtolower( trim( (string) $slug ) ) );
		if ( '' !== $new ) $this->slugs[$new] = true;
		if ( '' !== $old && $old !== $new && ( '' !== $new || $release ) && 'draft' === get_post_status( $this->id ) && ! get_post_meta( $this->id, '_mi_published_revision_id', true ) ) $this->slugs[$old] = false;
		$result = MI_Shortcode::save_public_slug( $this->id, $slug, $release );
		if ( is_wp_error( $result ) ) throw new MI_Event_Save_Rejected( $result->get_error_message() );
	}

	public function revision() {
		$this->check();
		self::refresh( $this->id );
		$r = MI_Registration_Service::ensure_published_revision( $this->id, true );
		if ( is_wp_error( $r ) || empty( $r['id'] ) ) throw new MI_Event_Save_Rejected( 'Revisione pubblica non disponibile. Salvataggio annullato.' );
		$this->expected['_mi_published_revision_id'] = (string) $r['id'];
		$this->expected['_mi_needs_republish'] = null;
		// Stesso protocollo di MI_Event_Workspace_Sync::queue, pianificazione dopo COMMIT.
		update_post_meta( $this->id, '_mi_workspace_event_pending', wp_generate_uuid4() );
		update_post_meta( $this->id, '_mi_workspace_event_attempts', 0 );
		delete_post_meta( $this->id, '_mi_workspace_event_error' );
		$this->published = true;
	}

	public function commit( $status ) {
		global $wpdb;
		$this->check();
		if ( $status !== $wpdb->get_var( $wpdb->prepare( "SELECT post_status FROM {$wpdb->posts} WHERE ID=%d", $this->id ) ) ) throw new RuntimeException( 'status' );
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT meta_key,meta_value FROM {$wpdb->postmeta} WHERE post_id=%d", $this->id ) );
		if ( $wpdb->last_error || ! is_array( $rows ) ) throw new RuntimeException( 'readback' );
		$got = array();
		foreach ( $rows as $row ) $got[$row->meta_key][] = $row->meta_value;
		foreach ( $this->expected as $key => $value ) {
			if ( ( $got[$key] ?? array() ) !== ( null === $value ? array() : array( $value ) ) ) throw new RuntimeException( 'metadata' );
		}
		foreach ( $this->slugs as $slug => $mine ) {
			$owner = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name=%s FOR UPDATE", 'mi_public_slug_' . $slug ) );
			if ( $wpdb->last_error || $mine !== ( (int) $owner === $this->id ) ) throw new RuntimeException( 'slug' );
		}
		$this->check();
		$this->uncertain = true;
		$this->connection->control( 'COMMIT', true, false );
		$this->active = false;
		$this->uncertain = false;
	}

	private function cleanup() {
		if ( $this->shared_cache ) {
			$GLOBALS['wp_object_cache'] = $this->shared_cache;
			$this->shared_cache = null;
		}
		if ( null !== $this->cache_was_suspended ) wp_suspend_cache_addition( $this->cache_was_suspended );
		if ( $this->attached ) {
			remove_filter( 'wp_handle_upload_prefilter', array( $this, 'name_cover' ), PHP_INT_MAX );
			remove_filter( 'wp_handle_upload', array( $this, 'track_cover' ), 1 );
			remove_filter( 'update_post_metadata', array( $this, 'remember' ), PHP_INT_MAX );
			remove_filter( 'delete_post_metadata', array( $this, 'forget' ), PHP_INT_MAX );
			remove_filter( 'pre_schedule_event', array( $this, 'defer' ), 1 );
			if ( false !== $this->priority ) add_action( 'save_post_' . MI_Event_Post_Type::EVENT_TYPE, array( 'MI_Spedizione_Email', 'notifica_pubblicazione' ), $this->priority, 2 );
			$this->attached = false;
		}
		if ( class_exists( 'MI_Place_Links' ) ) MI_Place_Links::release_held_lock();
		if ( $this->id ) self::refresh( $this->id );
		foreach ( $this->slugs as $slug => $unused ) wp_cache_delete( 'mi_public_slug_' . $slug, 'options' );
		if ( $this->slugs ) wp_cache_delete( 'notoptions', 'options' );
		if ( function_exists( 'wp_cache_set_posts_last_changed' ) ) wp_cache_set_posts_last_changed();
	}

	public function abort() {
		global $wpdb;
		if ( ! $this->active ) return;
		$this->active = false;
		try {
			$this->connection->control( 'ROLLBACK', true, false );
		} catch ( Throwable $e ) { $this->uncertain = true; }
		if ( $this->cover_directory ) {
			try {
				if ( ! $this->uncertain || $this->cover_is_orphan() ) $this->discard_rolled_back_cover();
			} catch ( Throwable $e ) {
				error_log( 'MI_COVER_ROLLBACK_FAILED' );
			}
		}
		try { $this->cleanup(); } catch ( Throwable $e ) { $this->uncertain = true; }
	}

	public function failure( Throwable $e ) {
		$this->abort();
		if ( $this->uncertain ) return 'Esito incerto. Ricarica e verifica lo stato prima di riprovare.';
		if ( $e instanceof MI_Event_Save_Rejected ) return $e->getMessage();
		error_log( 'MI_EVENT_SAVE_FAILED ' . get_class( $e ) );
		return 'Salvataggio evento non completato. Verifica i dati e riprova.';
	}

	public function after( $notify = true ) {
		$warning = '';
		$tasks = array( function () { $this->cleanup(); } );
		if ( $this->published ) $tasks[] = function () {
			if ( false === MI_Event_Workspace_Sync::schedule( $this->id, 30 ) ) throw new RuntimeException( 'cron' );
		};
		foreach ( $this->jobs as $job ) $tasks[] = static function () use ( $job ) {
			if ( ! wp_schedule_single_event( $job->timestamp, $job->hook, $job->args ) && ! wp_next_scheduled( $job->hook, $job->args ) ) throw new RuntimeException( 'cron' );
		};
		if ( $notify && $this->published && false !== $this->priority ) $tasks[] = function () { MI_Spedizione_Email::notifica_pubblicazione( $this->id, get_post( $this->id ) ); };
		foreach ( $tasks as $task ) {
			try { $task(); } catch ( Throwable $e ) {
				error_log( 'MI_EVENT_AFTER_SAVE_FAILED ' . get_class( $e ) );
				$warning = ' Verifica cache e attività in coda.';
			}
		}
		return $warning;
	}
}

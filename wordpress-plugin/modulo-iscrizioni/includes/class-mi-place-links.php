<?php
defined( 'ABSPATH' ) || exit;

/** Collegamenti brevi alle mappe assegnati agli eventi. */
final class MI_Place_Links {
	const ALIAS_META = '_mi_maps_place_alias';
	const URL_META = '_mi_maps_place_url';
	const FREE_CHOICES = 100;
	private static $held_lock = '';

	public static function boot() {
		add_action( 'template_redirect', array( __CLASS__, 'route' ), -100 );
	}

	public static function render_fields( $event_id, $wizard = false ) {
		$current = (string) get_post_meta( $event_id, self::ALIAS_META, true );
		$url = (string) get_post_meta( $event_id, self::URL_META, true );
		$taken = self::taken_aliases( $event_id );
		$choices = array();
		if ( ! isset( $taken['posto'] ) ) $choices['posto'] = '/posto (senza numero)';
		$free = 0;
		for ( $number = 1; $free < self::FREE_CHOICES; ++$number ) {
			$alias = 'posto' . $number;
			if ( isset( $taken[ $alias ] ) ) continue;
			$choices[ $alias ] = '/' . $alias;
			++$free;
		}
		if ( self::valid_alias( $current ) && ! isset( $choices[ $current ] ) ) {
			$choices[ $current ] = '/' . $current . ( isset( $taken[ $current ] ) ? ' (già assegnato a un altro evento)' : '' );
		}
		?>
		<?php if ( $wizard ) : ?>
		<details class="mi-wizard-place-shortcut"<?php echo ( '' !== $current || '' !== $url ) ? ' open' : ''; ?>>
			<summary><strong>Link brevi Google Maps</strong></summary>
		<?php else : ?>
		<fieldset class="mi-maps-place">
			<legend><strong>Segnaposto Google Maps</strong></legend>
		<?php endif; ?>
			<p>Incolla un link di Google Maps e scegli un indirizzo breve da condividere.</p>
			<p><label for="mi_maps_place_alias"><strong>Indirizzo breve</strong></label><br>
				<select id="mi_maps_place_alias" name="mi_maps_place_alias">
					<option value="" <?php selected( '', $current ); ?>>Nessun segnaposto</option>
					<?php foreach ( $choices as $alias => $label ) : ?>
						<option value="<?php echo esc_attr( $alias ); ?>" <?php selected( $current, $alias ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
			</p>
			<p><label for="mi_maps_place_url"><strong>Link Google Maps</strong></label><br>
				<input id="mi_maps_place_url" name="mi_maps_place_url" type="url" maxlength="2048" value="<?php echo esc_attr( $url ); ?>" placeholder="https://maps.app.goo.gl/…" class="large-text">
			</p>
			<p class="description">La prima scelta è /posto, seguita da /posto1, /posto2 e altri numeri liberi. Il segnaposto si libera alla conclusione dell’evento; se manca la data di conclusione, resta riservato fino alla fine del giorno d’inizio. Eventi senza date valide mantengono il numero riservato.</p>
		<?php if ( $wizard ) : ?>
		</details>
		<?php else : ?>
		</fieldset>
		<?php endif; ?>
		<?php
	}

	public static function validate_request( $event_id = 0, $hold_lock = false ) {
		$values = self::request_values();
		if ( is_wp_error( $values ) || ! empty( $values['skip'] ) ) return $values;
		$lock = self::claim_lock();
		if ( is_wp_error( $lock ) ) return $lock;
		if ( $hold_lock ) {
			self::release_held_lock();
			self::$held_lock = $lock;
			register_shutdown_function( array( __CLASS__, 'release_held_lock' ) );
			$valid = self::validate_claim( $event_id, $values['alias'] );
			if ( is_wp_error( $valid ) ) self::release_held_lock();
			return $valid;
		}
		try {
			return self::validate_claim( $event_id, $values['alias'] );
		} finally {
			self::release_claim_lock( $lock );
		}
	}

	public static function release_held_lock() {
		if ( '' === self::$held_lock ) return;
		$lock = self::$held_lock;
		self::$held_lock = '';
		self::release_claim_lock( $lock );
	}

	private static function request_values() {
		$has_alias = array_key_exists( 'mi_maps_place_alias', $_POST );
		$has_url = array_key_exists( 'mi_maps_place_url', $_POST );
		if ( ! $has_alias && ! $has_url ) return array( 'skip' => true, 'alias' => '', 'url' => '' );
		if ( ! $has_alias || ! $has_url || ! is_scalar( $_POST['mi_maps_place_alias'] ) || ! is_scalar( $_POST['mi_maps_place_url'] ) ) {
			return new WP_Error( 'mi_maps_place_input', 'Configurazione del segnaposto Google Maps non valida.' );
		}
		$alias = trim( sanitize_text_field( wp_unslash( $_POST['mi_maps_place_alias'] ) ) );
		$raw_url = trim( wp_unslash( (string) $_POST['mi_maps_place_url'] ) );
		if ( '' !== $alias && ! self::valid_alias( $alias ) ) return new WP_Error( 'mi_maps_place_alias', 'Scegli un indirizzo breve disponibile dall’elenco.' );
		$url = '' === $raw_url ? '' : esc_url_raw( $raw_url, array( 'https' ) );
		if ( ( '' === $alias ) !== ( '' === $raw_url ) ) return new WP_Error( 'mi_maps_place_pair', 'Per usare il segnaposto, selezionalo e inserisci il relativo link Google Maps.' );
		if ( '' !== $raw_url && ! self::valid_maps_url( $url ) ) return new WP_Error( 'mi_maps_place_url', 'Inserisci un link HTTPS di Google Maps, per esempio maps.app.goo.gl o google.com/maps.' );
		return array( 'skip' => false, 'alias' => $alias, 'url' => $url );
	}

	private static function validate_claim( $event_id, $alias ) {
		if ( '' === $alias ) return true;
		$current = (string) get_post_meta( $event_id, self::ALIAS_META, true );
		if ( absint( get_option( 'mi_group_link_' . $alias, 0 ) ) ) return new WP_Error( 'mi_maps_place_conflict', 'Questo indirizzo breve è già riservato a un link permanente del gruppo.' );
		if ( $alias !== $current && get_page_by_path( $alias, OBJECT, get_post_types( array( 'public' => true ) ) ) ) {
			return new WP_Error( 'mi_maps_place_conflict', 'Questo indirizzo breve è già usato da una pagina del sito.' );
		}
		if ( ! empty( self::alias_owners( $alias, $event_id ) ) ) return new WP_Error( 'mi_maps_place_taken', 'Questo segnaposto è già assegnato a un evento attivo. Scegline un altro.' );
		return true;
	}

	private static function claim_lock() {
		global $wpdb;
		$lock = 'mi_group_links_' . md5( $wpdb->prefix );
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 5)', $lock ) ) ) {
			return new WP_Error( 'mi_maps_place_busy', 'Un altro salvataggio dei link è in corso. Riprova tra poco.' );
		}
		return $lock;
	}

	private static function release_claim_lock( $lock ) {
		global $wpdb;
		$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
	}

	public static function save_from_request( $event_id, $until_commit = false ) {
		$values = self::request_values();
		if ( is_wp_error( $values ) ) { self::release_held_lock(); return $values; }
		if ( ! empty( $values['skip'] ) ) { self::release_held_lock(); return true; }
		$held = '' !== self::$held_lock;
		$lock = $held ? self::$held_lock : self::claim_lock();
		if ( is_wp_error( $lock ) ) return $lock;
		try {
			$valid = self::validate_claim( $event_id, $values['alias'] );
			if ( is_wp_error( $valid ) ) return $valid;
			if ( '' !== $values['alias'] ) {
				update_post_meta( $event_id, self::ALIAS_META, $values['alias'] );
				update_post_meta( $event_id, self::URL_META, $values['url'] );
			} else {
				delete_post_meta( $event_id, self::ALIAS_META );
				delete_post_meta( $event_id, self::URL_META );
			}
			return true;
		} finally {
			if ( $held ) { if ( ! $until_commit ) self::release_held_lock(); }
			else self::release_claim_lock( $lock );
		}
	}

	public static function route() {
		$alias = self::request_alias( wp_unslash( $_SERVER['REQUEST_URI'] ?? '' ) );
		if ( false === $alias ) return;
		$all_events = self::event_ids( $alias );
		if ( empty( $all_events ) ) return;
		self::prevent_caching();
		$owners = self::alias_owners( $alias );
		if ( 1 !== count( $owners ) ) {
			self::not_found();
			return;
		}
		$event = get_post( $owners[0] );
		$url = (string) get_post_meta( $owners[0], self::URL_META, true );
		if ( ! $event || 'publish' !== $event->post_status || ! self::valid_maps_url( $url ) ) {
			self::not_found();
			return;
		}
		wp_redirect( $url, 302, 'Modulo Iscrizioni' );
		exit;
	}

	private static function valid_alias( $alias ) {
		return is_string( $alias ) && 1 === preg_match( '/^posto(?:[1-9][0-9]*)?$/D', $alias );
	}

	private static function valid_maps_url( $url ) {
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || 'https' !== strtolower( (string) ( $parts['scheme'] ?? '' ) ) || empty( $parts['host'] ) || isset( $parts['user'] ) || isset( $parts['pass'] ) || isset( $parts['port'] ) ) return false;
		$host = strtolower( rtrim( $parts['host'], '.' ) );
		$path = (string) ( $parts['path'] ?? '/' );
		if ( 'maps.app.goo.gl' === $host ) return strlen( $path ) > 1;
		if ( 'goo.gl' === $host ) return 1 === preg_match( '#^/maps(?:/|$)#D', $path );
		if ( in_array( $host, array( 'maps.google.com', 'maps.google.it' ), true ) ) return true;
		return in_array( $host, array( 'google.com', 'www.google.com', 'google.it', 'www.google.it' ), true ) && 1 === preg_match( '#^/maps(?:/|$)#D', $path );
	}

	private static function event_ids( $alias = null ) {
		$condition = array( 'key' => self::ALIAS_META, 'compare' => 'EXISTS' );
		if ( null !== $alias ) {
			$condition['value'] = $alias;
			$condition['compare'] = '=';
		}
		return array_map( 'absint', (array) get_posts( array(
			'post_type' => MI_Event_Post_Type::EVENT_TYPE,
			'post_status' => array( 'publish', 'private', 'draft', 'pending', 'future', 'auto-draft' ),
			'numberposts' => -1,
			'fields' => 'ids',
			'meta_query' => array( $condition ),
		) ) );
	}

	private static function taken_aliases( $exclude_event_id = 0 ) {
		$taken = array();
		foreach ( self::event_ids() as $event_id ) {
			if ( (int) $exclude_event_id === $event_id || ! self::event_active( $event_id ) ) continue;
			$alias = (string) get_post_meta( $event_id, self::ALIAS_META, true );
			if ( self::valid_alias( $alias ) ) $taken[ $alias ] = true;
		}
		return $taken;
	}

	private static function alias_owners( $alias, $exclude_event_id = 0 ) {
		$owners = array();
		foreach ( self::event_ids( $alias ) as $event_id ) {
			if ( (int) $exclude_event_id === $event_id || ! self::event_active( $event_id ) ) continue;
			$owners[] = $event_id;
		}
		return $owners;
	}

	private static function event_active( $event_id ) {
		$event = get_post( $event_id );
		if ( ! $event || in_array( $event->post_status, array( 'trash', 'mi_archived' ), true ) || get_post_meta( $event_id, '_mi_event_cancelled_at', true ) || get_post_meta( $event_id, '_mi_event_archived_at', true ) ) return false;
		$expiry = self::event_expiry( $event_id );
		return null === $expiry || $expiry > time();
	}

	private static function event_expiry( $event_id ) {
		$value = (string) get_post_meta( $event_id, '_mi_event_ends_at', true );
		$fallback_to_start = '' === $value;
		if ( $fallback_to_start ) $value = (string) get_post_meta( $event_id, '_mi_event_starts_at', true );
		if ( '' === $value ) return null;
		$date = DateTimeImmutable::createFromFormat( '!Y-m-d\TH:i', $value, wp_timezone() );
		$errors = DateTimeImmutable::getLastErrors();
		if ( ! $date || ( is_array( $errors ) && ( $errors['warning_count'] || $errors['error_count'] ) ) || $date->format( 'Y-m-d\TH:i' ) !== $value ) return null;
		if ( $fallback_to_start ) $date = $date->setTime( 23, 59, 59 );
		return $date->getTimestamp();
	}

	private static function request_alias( $uri ) {
		$path = wp_parse_url( $uri, PHP_URL_PATH );
		$base = rtrim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
		$pattern = '#^' . preg_quote( $base, '#' ) . '/(posto(?:[1-9][0-9]*)?)/?$#D';
		return preg_match( $pattern, (string) $path, $match ) ? $match[1] : false;
	}

	private static function prevent_caching() {
		if ( ! defined( 'DONOTCACHEPAGE' ) ) define( 'DONOTCACHEPAGE', true );
		nocache_headers();
		if ( headers_sent() ) return;
		header( 'Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0, s-maxage=0', true );
		header( 'CDN-Cache-Control: no-store', true );
		header( 'Surrogate-Control: no-store', true );
		header( 'X-Accel-Expires: 0', true );
		header( 'X-LiteSpeed-Cache-Control: no-cache', true );
		header( 'X-Robots-Tag: noindex, nofollow, noarchive', true );
		do_action( 'litespeed_control_set_nocache', 'MI Maps place resolver' );
	}

	private static function not_found() {
		global $wp_query;
		if ( isset( $wp_query ) && $wp_query instanceof WP_Query ) $wp_query->set_404();
		status_header( 404 );
	}
}

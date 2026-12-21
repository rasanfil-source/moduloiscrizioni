<?php
defined( 'ABSPATH' ) || exit;

final class MI_Shortcode {
	private static $rendered = 0;
	const FOCUSED_TEMPLATE = 'mi-pagina-iscrizione-concentrata.php';

	public static function boot() {
		add_filter( 'posts_pre_query', array( __CLASS__, 'skip_registration_query' ), 20, 2 );
		add_shortcode( 'modulo_iscrizioni', array( __CLASS__, 'render' ) );
		add_action( 'template_redirect', array( __CLASS__, 'mostra_pagina_iscrizione_pubblica' ), -80 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'maybe_enqueue_assets' ) );
		add_action( 'template_redirect', array( __CLASS__, 'maybe_disable_page_cache' ), 0 );
		add_filter( 'theme_page_templates', array( __CLASS__, 'register_focused_template' ) );
		add_filter( 'template_include', array( __CLASS__, 'use_focused_template' ) );
		add_action( 'admin_post_mi_anteprima_evento', array( __CLASS__, 'mostra_anteprima_riservata' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'dequeue_focused_divi_assets' ), PHP_INT_MAX );
		add_action( 'wp_print_styles', array( __CLASS__, 'dequeue_focused_divi_assets' ), PHP_INT_MAX );
		add_filter( 'style_loader_tag', array( __CLASS__, 'filter_focused_divi_asset' ), PHP_INT_MAX, 4 );
		add_filter( 'script_loader_tag', array( __CLASS__, 'filter_focused_divi_asset' ), PHP_INT_MAX, 3 );
	}

	public static function dequeue_focused_divi_assets() {
		if ( ! absint( $_GET['mi_iscrizione'] ?? 0 ) ) return;
		foreach ( array( wp_styles(), wp_scripts() ) as $registry ) {
			foreach ( (array) $registry->queue as $handle ) {
				$source = isset( $registry->registered[ $handle ] ) ? (string) $registry->registered[ $handle ]->src : '';
				if ( self::is_divi_asset_url( $source ) ) $registry->dequeue( $handle );
			}
		}
	}

	public static function filter_focused_divi_asset( $html, $handle = '', $source = '' ) {
		if ( ! absint( $_GET['mi_iscrizione'] ?? 0 ) ) return $html;
		return self::is_divi_asset_url( $source ?: $html ) ? '' : $html;
	}

	private static function is_divi_asset_url( $source ) {
		return (bool) preg_match( '#/(?:themes/Divi/|plugins/divi-[^/]+/|et-cache/)#i', (string) $source );
	}

	public static function url_iscrizione( $event_id ) {
		$slug = (string) get_post_meta( $event_id, '_mi_public_slug', true );
		if ( $slug && (int) get_option( 'mi_public_slug_' . $slug ) === (int) $event_id ) return home_url( '/v/' . $slug );
		return add_query_arg( 'mi_iscrizione', absint( $event_id ), home_url( '/' ) );
	}

	private static function format_description( $description ) {
		$escaped = esc_html( (string) $description );
		$formatted = preg_replace( '/\*\*([\s\S]+?)\*\*/u', '<strong>$1</strong>', $escaped );
		return nl2br( null === $formatted ? $escaped : $formatted, false );
	}

	/** Mantiene il lock del namespace durante la creazione dell'evento e l'assegnazione dell'alias. */
	public static function validate_public_slug( $raw, $event_id = 0 ) {
		$slug = strtolower( trim( (string) $raw ) );
		if ( '' === $slug ) return '';
		if ( strlen( $slug ) > 60 || ! preg_match( '/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $slug ) ) return new WP_Error( 'mi_slug_invalid', 'Usa da 1 a 60 caratteri: lettere non accentate e numeri, con trattini singoli tra i gruppi. Non inserire spazi né l’indirizzo completo.' );
		global $wpdb;
		$lock = 'mi_slug_' . substr( hash( 'sha256', $wpdb->prefix . $slug ), 0, 48 );
		if ( 1 !== (int) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 5)', $lock ) ) ) return new WP_Error( 'mi_slug_busy', 'Verifica indirizzo occupata. Riprova tra qualche secondo.' );
		register_shutdown_function( static function () use ( $wpdb, $lock ) { $wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) ); } );
		$owner = get_option( 'mi_public_slug_' . $slug, false );
		if ( false !== $owner && (int) $owner !== (int) $event_id ) return new WP_Error( 'mi_slug_taken', 'Questo indirizzo è già stato utilizzato. Scegli un altro nome abbreviato.' );
		if ( get_page_by_path( 'v/' . $slug ) ) return new WP_Error( 'mi_slug_page', 'Questo indirizzo è già utilizzato da una pagina del sito.' );
		return $slug;
	}

	public static function save_public_slug( $event_id, $slug, $release_unpublished_slug = false ) {
		$event_id = absint( $event_id );
		$slug = sanitize_title( strtolower( trim( (string) $slug ) ) );
		$previous = sanitize_title( (string) get_post_meta( $event_id, '_mi_public_slug', true ) );
		$never_published = 'draft' === get_post_status( $event_id ) && ! absint( get_post_meta( $event_id, '_mi_published_revision_id', true ) );
		if ( '' !== $slug ) {
			$key = 'mi_public_slug_' . $slug;
			if ( ! add_option( $key, $event_id, '', false ) && (int) get_option( $key ) !== $event_id ) return new WP_Error( 'mi_slug_taken', 'Indirizzo non assegnato: il nome è già utilizzato.' );
			update_post_meta( $event_id, '_mi_public_slug', $slug );
		} elseif ( $never_published && $release_unpublished_slug ) {
			delete_post_meta( $event_id, '_mi_public_slug' );
		}
		if ( $never_published && '' !== $previous && $previous !== $slug && ( '' !== $slug || $release_unpublished_slug ) ) {
			$previous_key = 'mi_public_slug_' . $previous;
			if ( (int) get_option( $previous_key, 0 ) === $event_id ) delete_option( $previous_key );
		}
		update_post_meta( $event_id, '_mi_registration_url', self::url_iscrizione( $event_id ) );
		return true;
	}

	public static function release_unpublished_slug( $event_id ) {
		$event_id = absint( $event_id );
		$event = $event_id ? get_post( $event_id ) : null;
		if ( ! $event || MI_Event_Post_Type::EVENT_TYPE !== $event->post_type || 'trash' !== $event->post_status || absint( get_post_meta( $event_id, '_mi_published_revision_id', true ) ) ) return false;
		$slug = sanitize_title( (string) get_post_meta( $event_id, '_mi_public_slug', true ) );
		if ( '' === $slug ) return false;
		$key = 'mi_public_slug_' . $slug;
		if ( (int) get_option( $key, 0 ) === $event_id ) delete_option( $key );
		delete_post_meta( $event_id, '_mi_public_slug' );
		delete_post_meta( $event_id, '_mi_registration_url' );
		return true;
	}

	// Il documento autonomo legge direttamente l'evento, senza usare il loop del tema.
	public static function skip_registration_query( $posts, $query ) {
		if ( null !== $posts || ! $query->is_main_query() ) return $posts;
		if ( ! isset( $_GET['mi_iscrizione'] ) && false === strpos( $_SERVER['REQUEST_URI'] ?? '', '/v/' ) ) return $posts;
		if ( is_admin() || wp_doing_ajax()
			|| ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || ! in_array( $_SERVER['REQUEST_METHOD'] ?? '', array( 'GET', 'HEAD' ), true ) ) return $posts;
		if ( $query->is_feed() || $query->is_preview() || $query->is_search() || $query->is_embed() || $query->is_paged() ) return $posts;
		// Conserva il percorso ordinario per builder, anteprime e richieste miste.
		if ( array_diff( array_keys( $_GET ), array( 'mi_iscrizione', 'utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term' ) ) ) return $posts;
		$event_id = self::registration_event( true );
		if ( ! $event_id ) return $posts;

		// Divi legge il post corrente già durante wp, prima di template_redirect.
		// Usa solo l'evento pubblico, senza esporre bozze o altri tipi di post.
		$event = get_post( $event_id );
		if ( ! $event || MI_Event_Post_Type::EVENT_TYPE !== $event->post_type || 'publish' !== $event->post_status ) return $posts;
		$query->queried_object = $event;
		$query->queried_object_id = $event->ID;
		$query->post = $event;
		// Il renderer decide lo stato 200/404 in base alla disponibilità reale.
		add_filter( 'pre_handle_404', static function ( $handled, $current ) use ( $query ) {
			return $current === $query && false === $handled ? true : $handled;
		}, 10, 2 );
		$query->found_posts = 1;
		$query->max_num_pages = 1;
		return array( $event );
	}

	private static function registration_event( $strict = false ) {
		$path = wp_parse_url( wp_unslash( $_SERVER['REQUEST_URI'] ?? '' ), PHP_URL_PATH );
		$base = rtrim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
		if ( preg_match( '#^' . preg_quote( $base, '#' ) . '/v/([a-z0-9-]{1,60})/?$#D', (string) $path, $match ) ) {
			$owner = absint( get_option( 'mi_public_slug_' . $match[1] ) );
			if ( $owner || $strict ) return $owner;
		}
		$id = $_GET['mi_iscrizione'] ?? '';
		if ( ! is_scalar( $id ) ) return 0;
		if ( $strict && ( $base . '/' !== $path || ! preg_match( '/^[1-9][0-9]*$/D', (string) $id ) ) ) return 0;
		return absint( $id );
	}

	public static function mostra_pagina_iscrizione_pubblica() {
		$event_id = self::registration_event();
		if ( ! $event_id ) return;
		$_GET['mi_iscrizione'] = $event_id;
		$content = self::render( array( 'event' => $event_id ) );
		if ( '' === trim( $content ) ) {
			status_header( 404 );
			$content = '<p class="mi-registration__notice">Questo evento non è disponibile.</p>';
		} else {
			status_header( 200 );
		}
		if ( ! defined( 'DONOTCACHEPAGE' ) ) define( 'DONOTCACHEPAGE', true );
		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow, noarchive', true );
		show_admin_bar( false );
		self::render_focused_document( $content, get_the_title( $event_id ) );
		exit;
	}

	private static function render_focused_document( $content, $event_title = '' ) {
		$page_title = get_bloginfo( 'name' ) . ( $event_title ? ' — Iscrizione: ' . $event_title : ' — Iscrizione evento' );
		?><!doctype html><html <?php language_attributes(); ?>><head><meta charset="<?php bloginfo( 'charset' ); ?>"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex,nofollow,noarchive"><title><?php echo esc_html( $page_title ); ?></title><?php wp_print_styles( 'mi-public' ); ?></head><body class="mi-focused-page"><main class="mi-focused-page__main"><?php echo $content; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML protetto dal renderer. ?></main><?php wp_print_scripts( array( 'mi-core', 'mi-public' ) ); ?></body></html><?php
	}

	public static function maybe_disable_page_cache() {
		if ( ! is_singular() ) return;
		$post = get_post();
		if ( ! $post || ( ! has_shortcode( $post->post_content, 'modulo_iscrizioni' ) && ! has_shortcode( $post->post_content, 'mi_divi_modulo_iscrizioni' ) ) ) return;
		if ( ! defined( 'DONOTCACHEPAGE' ) ) define( 'DONOTCACHEPAGE', true );
		nocache_headers();
	}

	public static function register_focused_template( $templates ) {
		$templates[ self::FOCUSED_TEMPLATE ] = 'Iscrizione — modalità concentrata';
		return $templates;
	}

	public static function use_focused_template( $template ) {
		$focused = MI_PLUGIN_DIR . 'templates/pagina-iscrizione-concentrata.php';
		return is_page() && self::FOCUSED_TEMPLATE === get_page_template_slug() && is_readable( $focused ) ? $focused : $template;
	}

	public static function maybe_enqueue_assets() {
		global $post;
		if ( is_singular() && $post instanceof WP_Post && ( has_shortcode( $post->post_content, 'modulo_iscrizioni' ) || has_shortcode( $post->post_content, 'mi_divi_modulo_iscrizioni' ) ) ) self::enqueue_assets();
	}

	private static function enqueue_assets() {
		wp_enqueue_style( 'mi-ui-tokens', MI_PLUGIN_URL . 'assets/ui-tokens.css', array(), MI_VERSION );
		wp_enqueue_style( 'mi-public', MI_PLUGIN_URL . 'assets/public.css', array( 'mi-ui-tokens' ), MI_VERSION );
		// WordPress mantiene l'ordine delle dipendenze e valuta gli eventuali script inline.
		wp_enqueue_script( 'mi-dialog', MI_PLUGIN_URL . 'assets/dialog.js', array(), MI_VERSION, array( 'in_footer' => true, 'strategy' => 'defer' ) );
		wp_enqueue_script( 'mi-core', MI_PLUGIN_URL . 'assets/core.js', array(), MI_VERSION, array( 'in_footer' => true, 'strategy' => 'defer' ) );
		wp_enqueue_script( 'mi-travel', MI_PLUGIN_URL . 'assets/travel.js', array(), MI_VERSION, array( 'in_footer' => true, 'strategy' => 'defer' ) );
		wp_enqueue_script( 'mi-public', MI_PLUGIN_URL . 'assets/public.js', array( 'mi-core', 'mi-travel', 'mi-dialog' ), MI_VERSION, array( 'in_footer' => true, 'strategy' => 'defer' ) );
	}

	public static function render( $attributes ) {
		if ( ! headers_sent() ) nocache_headers();
		if ( ! defined( 'DONOTCACHEPAGE' ) ) define( 'DONOTCACHEPAGE', true );
		$attributes = shortcode_atts( array( 'event' => 0, 'anteprima' => 0 ), $attributes, 'modulo_iscrizioni' );
		$event_id = absint( $attributes['event'] );
		$is_preview = ! empty( $attributes['anteprima'] ) && current_user_can( 'mi_manage_events' ) && MI_Access::can_access_event( $event_id );
		$event = MI_Registration_Service::public_event( $event_id, $is_preview );
		if ( is_wp_error( $event ) && 'mi_availability_unavailable' === $event->get_error_code() ) return '<p class="mi-registration__notice">' . esc_html( $event->get_error_message() ) . '</p>';
		if ( is_wp_error( $event ) ) return current_user_can( 'mi_manage_events' ) ? '<p class="mi-registration__notice">Evento non pubblicato o configurazione incompleta.</p>' : '';
		self::$rendered++;
		$instance_id = 'mi-registration-' . self::$rendered . '-' . $event_id;
		self::enqueue_assets();
		$config = array( 'event' => $event, 'state' => $is_preview ? 'OPEN' : MI_Registration_Service::registration_state( $event ), 'preview' => $is_preview, 'endpoint' => esc_url_raw( rest_url( MI_REST_Controller::NAMESPACE . '/events/' . $event_id . '/registrations' ) ), 'eventEndpoint' => esc_url_raw( rest_url( MI_REST_Controller::NAMESPACE . '/events/' . $event_id ) ), 'instanceId' => $instance_id, 'homeUrl' => esc_url_raw( home_url( '/' ) ), 'privacyUrl' => $event['privacy_url'], 'qrScriptUrl' => esc_url_raw( MI_PLUGIN_URL . 'assets/qrcode-generator-2.0.4.js?ver=2.0.4' ) );
		$payment_config = MI_Public_Balance::payment_config( $event_id );
		$config['payNowCardUrl'] = in_array( 'CARD', (array) ( $event['payment_methods'] ?? array() ), true ) ? esc_url_raw( $payment_config['cardUrl'] ?? '', array( 'https' ) ) : '';
		$formatted_date = self::formatted_event_date( $event['event_starts_at'] );
		$formatted_opens = self::formatted_event_date( $event['opens_at'] );
		$formatted_closes = self::formatted_event_date( MI_Registration_Service::effective_registration_closing( $event ) );
		ob_start(); ?>
		<section id="<?php echo esc_attr( $instance_id ); ?>" class="mi-registration" style="--mi-primary:<?php echo esc_attr( $event['accent_color'] ); ?>;--mi-primary-dark:<?php echo esc_attr( self::darken_color( $event['accent_color'] ) ); ?>;--mi-primary-contrast:<?php echo esc_attr( self::contrast_color( $event['accent_color'] ) ); ?>" data-mi-config="<?php echo esc_attr( wp_json_encode( $config ) ); ?>">
			<?php if ( $is_preview ) : ?><p class="mi-registration__preview-notice" role="status">Anteprima riservata: puoi provare tutti i passaggi, ma nessuna iscrizione verrà inviata.</p><?php endif; ?>
			<header class="mi-registration__hero<?php echo $event['cover_image'] ? ' mi-registration__hero--with-image' : ''; ?>">
				<?php if ( $event['cover_image'] ) : ?><img class="mi-registration__cover" src="<?php echo esc_url( $event['cover_image'] ); ?>" alt="<?php echo esc_attr( $event['cover_image_alt'] ?: $event['title'] ); ?>"><?php endif; ?>
				<div class="mi-registration__hero-content">
					<?php if ( $event['activity_logo'] ) : ?><img class="mi-registration__logo" src="<?php echo esc_url( $event['activity_logo'] ); ?>" alt="<?php echo esc_attr( $event['activity_logo_alt'] ); ?>" width="180" height="80"><?php endif; ?>
					<p class="mi-registration__eyebrow"><?php echo esc_html( $event['activity'] ); ?></p><h1 class="mi-registration__title"><?php echo esc_html( $event['title'] ); ?></h1>
					<?php if ( $formatted_date || $event['event_location'] ) : ?><dl class="mi-registration__facts"><?php if ( $formatted_date ) : ?><div><dt>Quando</dt><dd><?php echo esc_html( $formatted_date ); ?></dd></div><?php endif; ?><?php if ( $event['event_location'] ) : ?><div><dt>Dove</dt><dd><?php echo esc_html( $event['event_location'] ); ?></dd></div><?php endif; ?></dl><?php endif; ?>
					<?php if ( $event['description'] ) : ?><details class="mi-registration__programme" open><summary>Programma e informazioni</summary><p class="mi-registration__lead"><?php echo wp_kses( self::format_description( $event['description'] ), array( 'strong' => array(), 'br' => array() ) ); ?></p></details><?php endif; ?>
				</div>
			</header>
			<?php if ( 'OPEN' !== $config['state'] ) : ?><p class="mi-registration__notice" role="status"><?php echo esc_html( self::state_message( $config['state'], $formatted_opens, $event ) ); ?></p><?php else : ?>
			<?php if ( $event['availability']['full'] && $event['waitlist_enabled'] && $event['availability']['waitlist_remaining'] > 0 ) : ?><p class="mi-registration__availability mi-registration__availability--waitlist" role="status"><span><strong>Posti ordinari esauriti.</strong> Puoi inviare la richiesta: sarà inserita in lista d’attesa (ancora <?php echo esc_html( (string) $event['availability']['waitlist_remaining'] ); ?> <?php echo 1 === (int) $event['availability']['waitlist_remaining'] ? 'posto' : 'posti'; ?>).</span><?php if ( $formatted_closes ) : ?><small data-mi-waitlist-closing>Richieste aperte fino a <?php echo esc_html( $formatted_closes ); ?>.</small><?php endif; ?></p><?php elseif ( ! empty( $event['availability_count_visible'] ) ) : ?><p class="mi-registration__availability" role="status"><span><strong data-mi-remaining><?php $remaining = (int) $event['availability']['remaining']; echo esc_html( 1 === $remaining ? '1 posto ancora disponibile' : $remaining . ' posti ancora disponibili' ); ?></strong></span><?php if ( $formatted_closes ) : ?><small>Iscrizioni aperte fino a <?php echo esc_html( $formatted_closes ); ?>.</small><?php endif; ?></p><?php elseif ( $formatted_closes ) : ?><p class="mi-registration__availability" role="status"><small>Iscrizioni aperte fino a <?php echo esc_html( $formatted_closes ); ?>.</small></p><?php endif; ?>
			<nav class="mi-registration__progress" aria-label="Avanzamento iscrizione"><ol><li aria-current="step" data-mi-progress="1"><span aria-hidden="true">1</span> Partecipanti</li><li data-mi-progress="2"><span aria-hidden="true">2</span> Dati e servizi</li><li data-mi-progress="3"><span aria-hidden="true">3</span> Riepilogo</li></ol><p class="mi-registration__step-count" data-mi-step-count>Passaggio 1 di 3</p></nav>
			<form class="mi-registration__form" novalidate>
				<section class="mi-registration__step" data-mi-step="1" aria-labelledby="<?php echo esc_attr( $instance_id ); ?>-step-1"><h2 id="<?php echo esc_attr( $instance_id ); ?>-step-1" tabindex="-1">Iscrizioni</h2>
					<div class="mi-registration__tickets"><?php foreach ( $event['ticket_types'] as $ticket ) : ?><?php $type_availability = $event['availability']['ticket_types'][ $ticket['code'] ] ?? array(); $type_remaining = $type_availability['remaining'] ?? null; $maximum = ( $event['waitlist_enabled'] || null === $type_remaining ) ? $ticket['max_per_order'] : min( $ticket['max_per_order'], $type_remaining ); if ( $maximum <= 0 ) continue; $default_quantity = 1 === count( $event['ticket_types'] ) ? 1 : 0; $ticket_price_cents = 'FIXED' === $event['pricing_mode'] ? (int) $event['fixed_price_cents'] : ( 'CALCULATED' === $event['pricing_mode'] ? (int) $ticket['price_cents'] : 0 ); ?>
					<?php if ( count( $event['ticket_types'] ) === 1 && (int) $ticket['max_per_order'] === 1 ) : ?><div class="mi-registration__ticket"><span><strong>Iscrizione per una persona</strong><?php if ( $ticket_price_cents > 0 ) : ?> · <?php echo esc_html( number_format_i18n( $ticket_price_cents / 100, 2 ) ); ?> €<?php endif; ?></span><input type="hidden" max="1" value="1" data-mi-ticket="<?php echo esc_attr( $ticket['code'] ); ?>"></div><?php else : ?><div class="mi-registration__ticket"><span><strong><?php echo esc_html( 1 === count( $event['ticket_types'] ) ? 'Seleziona la quantità' : $ticket['name'] ); ?></strong><?php if ( $ticket_price_cents > 0 ) : ?> · <?php echo esc_html( number_format_i18n( $ticket_price_cents / 100, 2 ) ); ?> € a persona<?php endif; ?></span><span class="mi-registration__quantity" role="group" aria-label="Quantità <?php echo esc_attr( 1 === count( $event['ticket_types'] ) ? 'partecipanti' : $ticket['name'] ); ?>">
						<button type="button" class="mi-registration__quantity-button" data-mi-quantity-delta="-1" aria-label="Riduci quantità: <?php echo esc_attr( 1 === count( $event['ticket_types'] ) ? 'partecipanti' : $ticket['name'] ); ?>" <?php disabled( 0 === $default_quantity ); ?>>−</button>
						<output data-mi-quantity-value aria-live="polite" aria-atomic="true"><?php echo esc_html( $default_quantity ); ?></output>
						<button type="button" class="mi-registration__quantity-button" data-mi-quantity-delta="1" aria-label="Aumenta quantità: <?php echo esc_attr( 1 === count( $event['ticket_types'] ) ? 'partecipanti' : $ticket['name'] ); ?>" <?php disabled( $default_quantity >= $maximum ); ?>>+</button>
						<input type="hidden" value="<?php echo esc_attr( $default_quantity ); ?>" data-mi-ticket="<?php echo esc_attr( $ticket['code'] ); ?>" data-mi-ticket-max="<?php echo esc_attr( $maximum ); ?>">
					</span></div><?php endif; ?><?php endforeach; ?></div>
					<?php $order_options = array_values( array_filter( $event['options'], static function ( $option ) { return 'ORDER' === ( $option['scope'] ?? '' ); } ) ); if ( $order_options ) : ?><fieldset class="mi-registration__options"><legend>Opzioni per l’ordine</legend><?php foreach ( $order_options as $option ) : ?><label><span><?php echo esc_html( $option['name'] ); ?><?php if ( in_array( $event['pricing_mode'], array( 'FIXED', 'CALCULATED' ), true ) && (int) $option['price_cents'] > 0 ) : ?> · <?php echo esc_html( number_format_i18n( $option['price_cents'] / 100, 2 ) ); ?> €<?php endif; ?></span><input type="number" min="0" max="<?php echo esc_attr( $option['max_quantity'] ); ?>" value="0" data-mi-order-option="<?php echo esc_attr( $option['code'] ); ?>"></label><?php endforeach; ?></fieldset><?php endif; ?>
					<?php if ( 'CALCULATED' === $event['pricing_mode'] ) : ?>
						<?php $priced_services = array_filter( $event['options'], static function ( $option ) { return 'TICKET' === ( $option['scope'] ?? '' ) && (int) ( $option['price_cents'] ?? 0 ) > 0; } ); ?>
						<?php if ( $priced_services ) : ?><section class="mi-registration__price-preview"><h3>Quote dei servizi</h3><ul>
							<?php foreach ( $priced_services as $service ) : ?><li><span><?php echo esc_html( $service['name'] ); ?></span><strong><?php echo esc_html( number_format_i18n( $service['price_cents'] / 100, 2 ) ); ?> €</strong></li><?php endforeach; ?>
						</ul></section><?php endif; ?>
					<?php endif; ?>
				</section>
				<?php $waitlist_email_required = $event['availability']['full'] && $event['waitlist_enabled']; $paid_email_required = in_array( $event['economic_mode'] ?? '', array( 'FULL_PAYMENT', 'DEPOSIT_BALANCE' ), true ); $buyer_email_required = $waitlist_email_required || $paid_email_required || ! empty( $event['marketing_enabled'] ); ?>
				<section class="mi-registration__step" data-mi-step="2" aria-labelledby="<?php echo esc_attr( $instance_id ); ?>-step-2" hidden><h2 id="<?php echo esc_attr( $instance_id ); ?>-step-2" tabindex="-1">Dati e servizi</h2><p class="mi-registration__hint">I campi contrassegnati con * sono obbligatori.</p><div class="mi-registration__contact" hidden><label>Nome *<input name="buyerFirstName" maxlength="80" autocomplete="given-name" required></label><label>Cognome *<input name="buyerLastName" maxlength="80" autocomplete="family-name" required></label><label>Indirizzo email<?php echo $buyer_email_required ? ' *' : ''; ?><input name="buyerEmail" type="email" maxlength="254" <?php echo $buyer_email_required ? 'required ' : ''; ?>autocomplete="email"><?php if ( ! empty( $event['marketing_enabled'] ) ) : ?><small class="mi-registration__field-help">Necessaria per ricevere le comunicazioni sull’iscrizione.</small><?php elseif ( $waitlist_email_required ) : ?><small class="mi-registration__field-help">Necessaria per ricevere la proposta quando si libera un posto.</small><?php elseif ( $paid_email_required ) : ?><small class="mi-registration__field-help">Necessaria per ricevere importi, scadenze e modalità di pagamento.</small><?php endif; ?></label><label>Telefono cellulare *<input name="buyerPhone" type="tel" maxlength="32" autocomplete="tel" placeholder="+39 …" required><small class="mi-registration__field-help">Inserire il prefisso internazionale, per esempio +39.</small></label></div><div class="mi-registration__participants" data-mi-participants></div></section>
				<section class="mi-registration__step" data-mi-step="3" aria-labelledby="<?php echo esc_attr( $instance_id ); ?>-step-3" hidden><h2 id="<?php echo esc_attr( $instance_id ); ?>-step-3" tabindex="-1">Riepilogo dell’iscrizione</h2><p class="mi-registration__hint" data-mi-review-intro>Verifica i dati e i servizi selezionati prima di completare l’iscrizione.</p><div class="mi-registration__honeypot" aria-hidden="true"><label>Lascia vuoto <input name="website" tabindex="-1" autocomplete="off"></label></div><label class="mi-registration__consent"><input name="privacyAccepted" type="checkbox" required> <span>Ho preso visione dell’<?php if ( $config['privacyUrl'] ) : ?><a href="<?php echo esc_url( $config['privacyUrl'] ); ?>" target="_blank" rel="noopener noreferrer">informativa privacy</a><?php else : ?>informativa privacy<?php endif; ?>.</span></label><?php if ( $event['marketing_enabled'] ) : ?><label class="mi-registration__consent"><input name="marketingAccepted" type="checkbox"> <span>Desidero ricevere informazioni su eventi simili via email (facoltativo)</span></label><?php endif; ?><p class="mi-registration__hint" data-mi-payment-instructions hidden></p></section>
				<p class="mi-registration__error" data-mi-error role="alert" tabindex="-1" hidden></p>
				<div class="mi-registration__action-bar"><div aria-live="polite"><strong data-mi-sticky-summary>Nessuna persona selezionata</strong></div><div class="mi-registration__actions"><button class="mi-registration__back" type="button" data-mi-back hidden>Indietro</button><button class="mi-registration__next" type="button" data-mi-next>Continua</button><button class="mi-registration__submit" type="submit" hidden>Invia iscrizione</button></div></div>
			</form><div class="mi-registration__success" data-mi-success role="status" tabindex="-1" hidden></div><?php endif; ?>
		</section><?php
		$markup = ob_get_clean();
		$submit_placeholder = '<button class="mi-registration__submit" type="submit" hidden>Invia iscrizione</button>';
		$payment_choices = '<div class="mi-registration__pay-later-group" data-mi-pay-later-group hidden><button class="mi-registration__submit mi-registration__pay-later" type="submit" data-mi-pay-choice="PAY_LATER">Iscriviti e paga dopo</button><p class="mi-registration__pay-later-note" data-mi-pay-later-note>Riceverai per email le istruzioni per pagare.</p></div><button class="mi-registration__submit mi-registration__pay-now" type="submit" data-mi-pay-choice="PAY_NOW" hidden><span aria-hidden="true">💳</span> Iscriviti e paga <span data-mi-pay-now-amount>0,00 €</span></button><button class="mi-registration__submit" data-mi-standard-submit type="submit" hidden>Invia iscrizione</button>';
		return str_replace( $submit_placeholder, $payment_choices, $markup );
	}

	private static function formatted_event_date( $value ) {
		if ( ! $value ) return '';
		$date = DateTimeImmutable::createFromFormat( 'Y-m-d\TH:i', $value, wp_timezone() );
		return $date ? wp_date( 'l j F Y, H:i', $date->getTimestamp(), wp_timezone() ) : '';
	}

	public static function mostra_anteprima_riservata() {
		$event_id = isset( $_GET['event'] ) ? absint( $_GET['event'] ) : 0;
		if ( ! current_user_can( 'mi_manage_events' ) || ! MI_Access::can_access_event( $event_id ) ) wp_die( 'Non hai accesso a questo evento.', 'Accesso negato', array( 'response' => 403 ) );
		check_admin_referer( 'mi_anteprima_evento_' . $event_id );
		// admin-post.php non inizializza uno screen: Divi e la toolbar lo assumono presente negli hook di pagina.
		if ( function_exists( 'get_current_screen' ) && function_exists( 'set_current_screen' ) && ! get_current_screen() ) {
			set_current_screen( 'mi_event_preview' );
		}
		show_admin_bar( false );
		$content = self::render( array( 'event' => $event_id, 'anteprima' => 1 ) );
		nocache_headers();
		self::render_focused_document( $content, get_the_title( $event_id ) );
		exit;
	}

	private static function darken_color( $color ) {
		$color = sanitize_hex_color( $color ) ?: '#c43b2f';
		if ( 4 === strlen( $color ) ) $color = '#' . str_repeat( $color[1], 2 ) . str_repeat( $color[2], 2 ) . str_repeat( $color[3], 2 );
		// Conserva la tonalità dell’evento rendendola leggibile anche come testo su fondo chiaro.
		foreach ( array( .72, .62, .52, .42 ) as $factor ) {
			$dark = '#';
			foreach ( array( 1, 3, 5 ) as $offset ) $dark .= sprintf( '%02x', round( hexdec( substr( $color, $offset, 2 ) ) * $factor ) );
			if ( '#ffffff' === self::contrast_color( $dark ) ) return $dark;
		}
		return '#172033';
	}

	private static function contrast_color( $color ) {
		$color = sanitize_hex_color( $color ) ?: '#c43b2f';
		if ( 4 === strlen( $color ) ) $color = '#' . str_repeat( $color[1], 2 ) . str_repeat( $color[2], 2 ) . str_repeat( $color[3], 2 );
		$channels = array( hexdec( substr( $color, 1, 2 ) ), hexdec( substr( $color, 3, 2 ) ), hexdec( substr( $color, 5, 2 ) ) );
		$linear = array_map( static function ( $channel ) {
			$value = $channel / 255;
			return $value <= .04045 ? $value / 12.92 : pow( ( $value + .055 ) / 1.055, 2.4 );
		}, $channels );
		$luminance = .2126 * $linear[0] + .7152 * $linear[1] + .0722 * $linear[2];
		return 1.05 / ( $luminance + .05 ) >= 4.5 ? '#ffffff' : '#000000';
	}

	private static function state_message( $state, $formatted_opens = '', array $event = array() ) {
		if ( 'NOT_OPEN' === $state && $formatted_opens ) return 'Le iscrizioni apriranno ' . str_replace( ', ', ' alle ', $formatted_opens ) . '.';
		$sold_out_message = ! empty( $event['waitlist_enabled'] ) && empty( $event['availability']['waitlist_remaining'] ) ? 'I posti sono esauriti e la lista d’attesa ha raggiunto la capienza massima.' : 'I posti sono esauriti e la lista d’attesa non è attiva.';
		$messages = array( 'NOT_OPEN' => 'Le iscrizioni non sono ancora aperte.', 'CLOSED' => 'Le iscrizioni sono chiuse.', 'SOLD_OUT' => $sold_out_message, 'MISCONFIGURED' => 'Le iscrizioni non sono al momento disponibili.' );
		return $messages[ $state ] ?? 'Le iscrizioni non sono disponibili.';
	}
}

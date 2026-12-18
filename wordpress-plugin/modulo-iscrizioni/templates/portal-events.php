<?php
defined( 'ABSPATH' ) || exit;

echo '<section id="mi-elenco-eventi"><h2>' . ( $show_past ? 'Eventi passati' : 'Eventi' ) . '</h2>';
if ( $events ) echo '<div class="mi-event-grid">';
$can_duplicate = current_user_can( 'mi_create_events' ) || current_user_can( 'manage_options' );
$can_delete = $events && MI_Event_Deletion::allowed();
$group_covers = array();
$group_logos = array();
foreach ( $events as $event ) {
	$is_selected = $selected === (int) $event->ID;
	$count = (int) ( $counts[ $event->ID ] ?? 0 );
	$is_cancelled = ! empty( $cancelled_events[ $event->ID ] );
	$published = (array) ( $published_summaries[ $event->ID ] ?? array() );
	$capacity = max( 1, absint( $published['capacity'] ?? get_post_meta( $event->ID, '_mi_capacity', true ) ) );
	$starts_at = (string) ( $published['event_starts_at'] ?? get_post_meta( $event->ID, '_mi_event_starts_at', true ) );
	$payment_deadline_at = array_key_exists( 'payment_deadline_at', $published ) ? (string) $published['payment_deadline_at'] : (string) ( get_post_meta( $event->ID, '_mi_payment_deadline_at', true ) ?: get_post_meta( $event->ID, '_mi_full_payment_deadline_at', true ) ?: get_post_meta( $event->ID, '_mi_deposit_deadline_at', true ) );
	$closes_at = MI_Registration_Service::effective_registration_closing( array(
		'closes_at' => (string) ( $published['closes_at'] ?? get_post_meta( $event->ID, '_mi_registration_closes_at', true ) ),
		'economic_mode' => (string) ( $published['economic_mode'] ?? get_post_meta( $event->ID, '_mi_economic_mode', true ) ),
		'payment_deadline_at' => $payment_deadline_at,
	) );
	$is_expired = self::registration_deadline_passed( $closes_at );
	$opens_at = (string) ( $published['opens_at'] ?? get_post_meta( $event->ID, '_mi_registration_opens_at', true ) );
	$registration_opens_later = ! $is_expired && ! $is_cancelled && 'publish' === $event->post_status && $opens_at && $opens_at > current_time( 'Y-m-d\TH:i' );
	$registration_label = '';
	if ( $is_expired ) $registration_label = 'Iscrizioni chiuse';
	elseif ( $registration_opens_later ) $registration_label = 'dal ' . self::format_date( $opens_at, 'd/m/Y' );
	elseif ( $count >= $capacity ) $registration_label = ( $published['waitlist_enabled'] ?? ( '1' === get_post_meta( $event->ID, '_mi_waitlist_enabled', true ) ) ) ? 'Lista d’attesa aperta' : 'Posti esauriti';
	if ( $is_cancelled || 'publish' !== $event->post_status ) $registration_label = 'Iscrizioni non disponibili';
	$event_title = sanitize_text_field( (string) ( $published['title'] ?? $event->post_title ) );
	$activity_name = sanitize_text_field( (string) ( $published['activity'] ?? '' ) );
	$activity_id = absint( get_post_meta( $event->ID, '_mi_activity_id', true ) );
	if ( ! $activity_name && $activity_id ) $activity_name = get_the_title( $activity_id );
	// Le tessere non richiedono la copertina grande conservata nello snapshot.
	$cover_image = esc_url( (string) ( get_the_post_thumbnail_url( $event->ID, 'medium' ) ?: ( $published['cover_image'] ?? '' ) ) );
	if ( ! $cover_image ) {
		$group_covers[ $activity_id ] ??= self::group_cover_url( $activity_id, 'thumbnail' );
		$cover_image = $group_covers[ $activity_id ];
	}
	$group_logos[ $activity_id ] ??= self::group_logo_url( $activity_id, 'thumbnail' );
	$group_logo = $group_logos[ $activity_id ];
	$date_badge = self::date_badge( $starts_at );
	$occupancy_percentage = min( 100, max( 0, (int) round( ( $count / $capacity ) * 100 ) ) );
	if ( 'draft' === $event->post_status && ! $is_cancelled ) {
		// Una bozza è sempre un processo di creazione interrotto: riapriamo
		// l'intero percorso, anche quando i soli elementi mancanti sono operativi.
		$url_args = array( 'mi_portal_view' => 'create', 'mi_portal_draft' => $event->ID );
	} elseif ( $is_selected ) {
		$url_args = array( 'mi_portal_view' => 'manage', 'mi_portal_event' => 0 );
	} else {
		$url_args = array( 'mi_portal_view' => 'manage', 'mi_portal_event' => $event->ID );
	}
	if ( $show_past ) $url_args['mi_portal_history'] = '1';
	$url_args['mi_portal_page'] = $page;
	$url = add_query_arg( $url_args, $base_url );
	echo '<article class="mi-event-card-shell' . ( $is_selected ? ' is-selected' : '' ) . '"><a class="mi-event-card' . ( $is_cancelled ? ' is-cancelled' : ( $is_expired ? ' is-expired' : '' ) ) . '" href="' . esc_url( $url ) . '"' . ( 'draft' !== $event->post_status ? ' data-mi-event-open data-mi-event-id="' . esc_attr( $event->ID ) . '"' : '' ) . ( $is_selected ? ' aria-expanded="true" aria-controls="mi-event-inline-panel-' . esc_attr( $event->ID ) . '"' : ' aria-expanded="false"' ) . '><span class="mi-event-card__toggle" aria-hidden="true"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m6 13 6 6 6-6M6 6l6 6 6-6"/></svg></span><span class="mi-event-card__date"><small>' . esc_html( $date_badge['month'] ) . '</small><strong>' . esc_html( $date_badge['day'] ) . '</strong>' . ( $group_logo ? '<img class="mi-event-card__group-logo" src="' . esc_url( $group_logo ) . '" alt="" loading="lazy" decoding="async">' : '' ) . '</span><span class="mi-event-card__content"><span class="mi-event-card__image">';
	if ( $cover_image ) echo '<img src="' . esc_url( $cover_image ) . '" alt="" loading="lazy" decoding="async" fetchpriority="low">';
	echo '</span><span class="mi-event-card__identity"><strong>' . esc_html( $event_title ) . '</strong>';
	if ( $activity_name ) echo '<small>' . esc_html( $activity_name ) . '</small>';
	echo '<span class="mi-event-card__date-row"><small>' . esc_html( self::format_date( $starts_at ) ) . '</small>';
	$price_config = $published ?: array( 'pricing_mode' => get_post_meta( $event->ID, '_mi_pricing_mode', true ) );
	if ( self::is_free_configuration( $price_config ) ) echo '<span class="mi-event-free">Gratuito</span>';
	echo '</span>';
	// Gli archiviati possono essere ancora in corso. Gli altri sono già classificati.
	$ended = $show_past && ( empty( $archived_events[ $event->ID ] ) || self::event_dates_past( $event->ID, $published ) );
	$status_label = $is_cancelled ? 'Annullato' : ( 'publish' === $event->post_status ? ( $ended ? 'Concluso' : 'Attivo' ) : 'Bozza' );
	echo '</span><span class="mi-event-card__footer"><span class="mi-event-card__capacity"><small>Posti occupati</small><strong>' . esc_html( $count . ' / ' . $capacity ) . '</strong><i aria-hidden="true"><b style="width:' . esc_attr( $occupancy_percentage ) . '%"></b></i>' . ( $count > $capacity ? '<small class="mi-event-card__capacity-warning" role="status">Attenzione: capienza superata di ' . esc_html( $count - $capacity ) . ' posti.</small>' : '' ) . '</span><span class="mi-event-card__status"><strong>' . esc_html( $status_label ) . '</strong>' . ( $registration_label ? '<small>' . ( $registration_opens_later ? '<b>' . esc_html( $registration_label ) . '</b>' : esc_html( $registration_label ) ) . '</small>' : '' ) . '<small>Scadenza: ' . esc_html( self::format_date( $closes_at ) ) . '</small></span></span></span></a>';
	$registration_count = (int) ( $registration_counts[ $event->ID ] ?? 0 );
	$active_count = (int) ( $active_registration_counts[ $event->ID ] ?? 0 );
	$can_trash = ! $is_cancelled && 'draft' === $event->post_status && 0 === $registration_count;
	$can_archive = $is_cancelled && empty( $archived_events[ $event->ID ] );
	$can_cancel = ! $is_cancelled && 'draft' !== $event->post_status;
	if ( $can_trash || $can_archive || $can_cancel || $can_duplicate || $can_delete ) {
		echo '<details class="mi-event-card-menu"><summary aria-label="Azioni per ' . esc_attr( $event_title ) . '"><span aria-hidden="true">⋮</span></summary><div>';
		if ( $can_duplicate ) {
			echo '<form method="post"><input type="hidden" name="mi_portal_action" value="duplicate_event"><input type="hidden" name="event_id" value="' . esc_attr( $event->ID ) . '"><input type="hidden" name="duplicate_request" value="' . esc_attr( wp_generate_uuid4() ) . '">';
			wp_nonce_field( 'mi_portal_manage_event_' . $event->ID, 'mi_portal_nonce' );
			echo '<button type="submit">Duplica evento</button></form>';
		}
		if ( $can_trash ) {
			echo '<form method="post" data-mi-confirm="Eliminare questa bozza? Sarà spostata nel cestino di WordPress."><input type="hidden" name="mi_portal_action" value="trash_event"><input type="hidden" name="event_id" value="' . esc_attr( $event->ID ) . '">';
			wp_nonce_field( 'mi_portal_manage_event_' . $event->ID, 'mi_portal_nonce' );
			echo '<button class="mi-text-danger" type="submit">Elimina bozza</button></form>';
		} elseif ( $can_archive ) {
			echo '<form method="post" data-mi-confirm="Archiviare questo evento annullato? Resterà consultabile nello storico."><input type="hidden" name="mi_portal_action" value="archive_event"><input type="hidden" name="event_id" value="' . esc_attr( $event->ID ) . '">';
			wp_nonce_field( 'mi_portal_manage_event_' . $event->ID, 'mi_portal_nonce' );
			echo '<button type="submit">Archivia</button></form>';
		} elseif ( $can_cancel ) {
			echo '<button class="mi-text-danger" type="button" data-mi-cancel-dialog-open="mi-cancel-event-' . esc_attr( $event->ID ) . '">Annulla evento</button>';
		}
		if ( $can_delete ) echo '<a class="mi-text-danger" href="' . esc_url( MI_Event_Deletion::url( $event->ID ) ) . '">Elimina definitivamente…</a>';
		echo '</div></details>';
		if ( $can_cancel ) {
			echo '<dialog class="mi-event-cancel-dialog" id="mi-cancel-event-' . esc_attr( $event->ID ) . '" aria-labelledby="mi-cancel-event-title-' . esc_attr( $event->ID ) . '"><form method="post"><input type="hidden" name="mi_portal_action" value="cancel_event"><input type="hidden" name="event_id" value="' . esc_attr( $event->ID ) . '">';
			wp_nonce_field( 'mi_portal_manage_event_' . $event->ID, 'mi_portal_nonce' );
			echo '<div class="mi-event-cancel-dialog__heading"><div><span class="mi-portal-eyebrow">Azione evento</span><h2 id="mi-cancel-event-title-' . esc_attr( $event->ID ) . '">Annulla “' . esc_html( $event_title ) . '”</h2></div><button type="button" class="mi-event-cancel-dialog__close" data-mi-cancel-dialog-close aria-label="Chiudi">×</button></div>';
			if ( $active_count > 0 ) echo '<p><strong>Attenzione:</strong> saranno annullate ' . esc_html( $active_count ) . ' iscrizioni. I dati resteranno nello storico.</p><label>Motivo <small>(facoltativo)</small><textarea name="cancellation_reason" rows="6" maxlength="2000" placeholder="Spiega brevemente perché l’evento viene annullato."></textarea></label><label class="mi-check"><input type="checkbox" name="confirm_cancellation" value="1" required> Ho compreso che le iscrizioni saranno annullate</label>';
			else echo '<p>L’evento non ha iscrizioni attive.</p><input type="hidden" name="confirm_cancellation" value="1">';
			echo '<div class="mi-event-cancel-dialog__actions"><button type="button" class="mi-secondary" data-mi-cancel-dialog-close>Indietro</button><button class="mi-danger" type="submit">Annulla definitivamente l’evento</button></div></form></dialog>';
		}
	}
	echo '</article>';
	if ( $is_selected ) {
		echo '<div id="mi-event-inline-panel-' . esc_attr( $event->ID ) . '" class="mi-event-inline-panel" data-mi-event-inline-panel data-mi-event-id="' . esc_attr( $event->ID ) . '">';
		self::event_management_card( $selected, $active_count, $registration_count );
		if ( ! empty( $_GET['mi_portal_outputs'] ) ) {
			self::event_outputs_panel( $selected );
			self::notice();
		}
		echo '</div>';
	}
}
if ( $events ) echo '</div>'; else echo '<p class="mi-portal-muted">' . ( $show_past ? 'Non ci sono eventi passati.' : 'Non ci sono eventi in corso, futuri o in bozza.' ) . '</p>';
echo '</section>';
if ( $total_pages > 1 ) {
	$page_url = static function ( $target_page ) use ( $base_url, $show_past ) {
		$args = array( 'mi_portal_view' => 'manage', 'mi_portal_event' => 0, 'mi_portal_page' => (int) $target_page );
		if ( $show_past ) $args['mi_portal_history'] = '1';
		return add_query_arg( $args, $base_url );
	};
	echo '<nav class="mi-event-pagination" aria-label="Pagine degli eventi"><span>Pagina ' . esc_html( $page ) . ' di ' . esc_html( $total_pages ) . ' · ' . esc_html( $total_events ) . ' eventi</span><div>';
	if ( $page > 1 ) echo '<a rel="prev" href="' . esc_url( $page_url( $page - 1 ) ) . '">Pagina precedente</a>';
	if ( $page < $total_pages ) echo '<a rel="next" href="' . esc_url( $page_url( $page + 1 ) ) . '">Pagina successiva</a>';
	echo '</div></nav>';
}
$history_url = $show_past
	? add_query_arg( array( 'mi_portal_view' => 'manage', 'mi_portal_page' => 1 ), $base_url )
	: add_query_arg( array( 'mi_portal_view' => 'manage', 'mi_portal_history' => '1', 'mi_portal_page' => 1 ), $base_url );
echo '<p class="mi-event-history-link"><a href="' . esc_url( $history_url ) . '">' . ( $show_past ? 'Torna agli eventi attuali' : 'Visualizza eventi passati' ) . '</a></p>';

<?php
defined( 'ABSPATH' ) || exit;
require_once __DIR__ . '/class-mi-booking-search.php';
require_once __DIR__ . '/class-mi-payment-deadline.php';

/** Interfaccia privata: WordPress autorizza, MySQL convalida e registra i pagamenti. */
final class MI_Portal_Payments {
	public static function boot() {
		add_action( 'wp_ajax_mi_portal_payment', array( __CLASS__, 'ajax' ) );
	}
	public static function allowed() {
		return is_user_logged_in() && ! MI_Access::is_suspended() && ( current_user_can( 'manage_options' ) || ( current_user_can( 'mi_portal_access' ) && current_user_can( 'mi_manage_payments' ) ) );
	}
	public static function report_allowed() {
		return is_user_logged_in() && ! MI_Access::is_suspended() && ( current_user_can( 'mi_portal_access' ) || current_user_can( 'manage_options' ) ) && current_user_can( 'mi_view_registrations' );
	}
	public static function report_url( $event_id = 0 ) {
		return add_query_arg( array( 'mi_portal_view' => 'payment-report', 'payment_event_id' => absint( $event_id ), 'mi_portal_event' => absint( $event_id ) ), MI_Portal::url() );
	}
	public static function render_report() {
		if ( ! self::report_allowed() ) { echo '<p class="mi-portal-notice mi-portal-error">Non disponi del permesso per consultare il report pagamenti.</p>'; return; }
		MI_Admin::payments_page( true );
	}
	public static function registration( $id ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT id,event_id,order_code,status FROM {$wpdb->prefix}mi_registrations WHERE id=%d", absint( $id ) ), ARRAY_A );
		return $row && MI_Access::can_access_event( (int) $row['event_id'] ) ? $row : null;
	}
	public static function search( $query, $offset = 0, $event_id = 0 ) {
		global $wpdb;
		$query = mb_substr( sanitize_text_field( $query ), 0, 80 );
		$offset = max( 0, (int) $offset );
		$empty = array( 'iscrizioni' => array(), 'has_more' => false, 'next_offset' => $offset );
		if ( mb_strlen( $query ) < 2 ) return $empty;
		$scope = MI_Access::event_ids();
		if ( ( 'ALL' !== $scope && ! $scope ) || ( $event_id && ! MI_Access::can_access_event( $event_id ) ) ) return $empty;
		$where = 'ALL' === $scope ? '1=1' : 'event_id IN (' . implode( ',', array_map( 'absint', $scope ) ) . ')';
		if ( $event_id ) $where .= $wpdb->prepare( ' AND r.event_id=%d', $event_id );
		$match = MI_Booking_Search::sql( $query );
		$batch_size = 100;
		$raw_offset = $offset;
		$accepted = array();
		$has_more = false;
		$next_offset = $offset;
		while ( true ) {
			$rows = $wpdb->get_results( "SELECT r.id,r.event_id,r.order_code,r.status,r.buyer_first_name,r.buyer_last_name,event_post.post_status AS event_status,event_post.post_title AS event_title FROM {$wpdb->prefix}mi_registrations r LEFT JOIN {$wpdb->posts} event_post ON event_post.ID=r.event_id WHERE {$where} AND {$match} ORDER BY r.buyer_last_name,r.buyer_first_name,r.id LIMIT {$batch_size} OFFSET {$raw_offset}", ARRAY_A );
			if ( $wpdb->last_error ) return new WP_Error( 'mi_payment_search', 'Ricerca non disponibile. Riprova.' );
			if ( ! $rows ) break;
			try { $positions = MI_Payment_Ledger::positions( $rows ); }
			catch ( Throwable $error ) { return new WP_Error( 'mi_payment_search', 'Saldi non disponibili. Riprova.' ); }
			foreach ( $rows as $index => $row ) {
				$actions = self::economic_actions( $row, $positions[(int) $row['id']] ?? array() );
				$archived = 'mi_archived' === ( $row['event_status'] ?? '' );
				if ( ! $actions && ! ( $archived && ! empty( $positions[(int) $row['id']]['managed'] ) ) ) continue;
				if ( count( $accepted ) >= 30 ) {
					$has_more = true;
					$next_offset = $raw_offset + $index;
					break 2;
				}
				$row['economic_actions'] = $actions;
				$accepted[] = $row;
			}
			$raw_offset += count( $rows );
			if ( count( $rows ) < $batch_size ) break;
		}
		if ( ! $has_more ) $next_offset = $raw_offset;
		$presented = self::present_results( $accepted, $query );
		if ( is_wp_error( $presented ) ) return $presented;
		return array( 'iscrizioni' => $presented, 'has_more' => $has_more, 'next_offset' => $next_offset );
	}

	private static function present_results( array $rows, $query = '' ) {
		global $wpdb;
		$participants_by_registration = array();
		$matches = array();
		if ( $rows ) {
			$ids = implode( ',', array_map( 'intval', array_column( $rows, 'id' ) ) );
			$people = $wpdb->get_results( "SELECT id,registration_id,first_name,last_name,status FROM {$wpdb->prefix}mi_participants WHERE registration_id IN ({$ids}) ORDER BY id", ARRAY_A );
			if ( $wpdb->last_error ) return new WP_Error( 'mi_payment_search', 'Nominativi non disponibili. Riprova.' );
			foreach ( $people as $person ) {
				$registration_id = (int) $person['registration_id'];
				$name = trim( $person['first_name'] . ' ' . $person['last_name'] );
				$participants_by_registration[$registration_id][] = array( 'id' => (int) $person['id'], 'name' => $name, 'status' => (string) $person['status'] );
				if ( $query && MI_Booking_Search::matches( array( $name ), $query ) ) $matches[$registration_id][] = array( 'id' => (int) $person['id'], 'name' => $name );
			}
		}
		$results = array();
		foreach ( $rows as $row ) {
			$id = (int) $row['id'];
			$people = $participants_by_registration[$id] ?? array();
			$found = $matches[$id] ?? array();
			$names = array_column( $people, 'name' );
			$cancelled_names = array();
			foreach ( $people as $person ) if ( in_array( $person['status'], array( 'CANCELLED', 'EXPIRED' ), true ) ) $cancelled_names[] = $person['name'];
			$booking_status = strtoupper( (string) $row['status'] );
			if ( 'CANCELLED' === $booking_status ) $status_label = 'Annullata';
			elseif ( 'EXPIRED' === $booking_status ) $status_label = 'Scaduta';
			elseif ( $cancelled_names ) $status_label = 'Partecipazione annullata in parte';
			else $status_label = '';
			$result = array(
				'id' => $id,
				'nome' => $found ? implode( ', ', array_column( $found, 'name' ) ) : implode( ', ', $names ?: array( trim( $row['buyer_first_name'] . ' ' . $row['buyer_last_name'] ) ) ),
				'matched_participant_ids' => array_column( $found, 'id' ),
				'codice' => $row['order_code'],
				'evento' => html_entity_decode( (string) $row['event_title'], ENT_QUOTES | ENT_HTML5, 'UTF-8' ) . ( 'mi_archived' === ( $row['event_status'] ?? '' ) ? ' (archiviato)' : '' ),
				'partecipanti' => $names,
				'annullati' => $cancelled_names,
				'stato_iscrizione' => $status_label,
				'azioni' => $row['economic_actions'],
			);
			if ( isset( $row['pending_amount_cents'] ) ) $result['importo_da_incassare'] = (int) $row['pending_amount_cents'];
			if ( isset( $row['pending_amount_unverified'] ) ) $result['importo_da_verificare'] = (bool) $row['pending_amount_unverified'];
			if ( isset( $row['deadline_label'] ) ) $result['scadenza'] = (string) $row['deadline_label'];
			if ( isset( $row['created_label'] ) ) $result['inserita_il'] = (string) $row['created_label'];
			$results[] = $result;
		}
		return $results;
	}

	public static function pending_queue( $event_id = 0, $limit = 6, $cursor = '' ) {
		global $wpdb;
		$event_id = absint( $event_id );
		$limit = min( 10, max( 1, absint( $limit ) ) );
		$scope = MI_Access::event_ids();
		$empty = array( 'iscrizioni' => array(), 'has_more' => false, 'next_cursor' => '' );
		if ( ( 'ALL' !== $scope && ! $scope ) || ( $event_id && ! MI_Access::can_access_event( $event_id ) ) ) return $empty;
		$where = '1=1';
		if ( 'ALL' !== $scope ) $where = 'r.event_id IN (' . implode( ',', array_map( 'absint', $scope ) ) . ')';
		if ( $event_id ) $where .= $wpdb->prepare( ' AND r.event_id=%d', $event_id );
		$batch_size = 100;
		$after = '';
		if ( '' !== $cursor ) {
			if ( ! is_string( $cursor ) || ! preg_match( '/^(\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2})\|([1-9]\d{0,18})$/D', $cursor, $parts ) ) return new WP_Error( 'mi_payment_cursor', 'Ricarica l’elenco degli incassi.' );
			$after = $wpdb->prepare( ' AND (r.created_at > %s OR (r.created_at = %s AND r.id > %d))', $parts[1], $parts[1], $parts[2] );
		}
		$accepted = array();
		$has_more = false;
		while ( true ) {
			$rows = $wpdb->get_results( "SELECT r.id,r.event_id,r.order_code,r.status,r.buyer_first_name,r.buyer_last_name,r.economic_mode,r.snapshot_json,r.payment_deadline_at,r.expires_at,r.created_at,event_post.post_status AS event_status,event_post.post_title AS event_title FROM {$wpdb->prefix}mi_registrations r LEFT JOIN {$wpdb->posts} event_post ON event_post.ID=r.event_id WHERE {$where} AND r.status IN ('CONFIRMED','PENDING_PAYMENT'){$after} ORDER BY r.created_at ASC,r.id ASC LIMIT {$batch_size}", ARRAY_A );
			if ( $wpdb->last_error ) return new WP_Error( 'mi_payment_queue', 'Elenco degli incassi non disponibile. Riprova.' );
			if ( ! $rows ) break;
			try { $positions = MI_Payment_Ledger::positions( $rows ); }
			catch ( Throwable $error ) { return new WP_Error( 'mi_payment_queue', 'Saldi non disponibili. Riprova.' ); }
			foreach ( $rows as $row ) {
				$actions = self::economic_actions( $row, $positions[(int) $row['id']] ?? array() );
				$due_actions = array_values( array_filter( $actions, static function ( $action ) { return in_array( $action['codice'] ?? '', array( 'caparra', 'saldo', 'importo-verifica' ), true ); } ) );
				if ( ! $due_actions ) continue;
				if ( count( $accepted ) >= $limit ) { $has_more = true; break 2; }
				$row['economic_actions'] = $due_actions;
				$row['pending_amount_cents'] = array_sum( array_map( static function ( $action ) { return max( 0, absint( $action['importo_centesimi'] ?? 0 ) ); }, $due_actions ) );
				$row['pending_amount_unverified'] = (bool) array_filter( $due_actions, static function ( $action ) { return 'importo-verifica' === ( $action['codice'] ?? '' ); } );
				$position = $positions[(int) $row['id']];
				if ( ! $row['payment_deadline_at'] ) $row['payment_deadline_at'] = $row['expires_at'];
				$deadline = $row['pending_amount_unverified'] ? $row['payment_deadline_at'] : MI_Payment_Deadline::next_utc( $row, $row['pending_amount_cents'], $position['individual_deposit_missing'] ?? null );
				if ( $row['pending_amount_unverified'] ) unset( $row['pending_amount_cents'] );
				$row['deadline_label'] = $deadline ? get_date_from_gmt( $deadline, 'd/m/Y H:i' ) : 'Scadenza non indicata';
				$row['created_label'] = $row['created_at'] ? get_date_from_gmt( (string) $row['created_at'], 'd/m/Y' ) : '';
				$accepted[] = $row;
			}
			if ( count( $rows ) < $batch_size ) break;
			$last = end( $rows );
			$after = $wpdb->prepare( ' AND (r.created_at > %s OR (r.created_at = %s AND r.id > %d))', $last['created_at'], $last['created_at'], $last['id'] );
		}
		$presented = self::present_results( $accepted );
		if ( is_wp_error( $presented ) ) return $presented;
		$last = end( $accepted );
		return array( 'iscrizioni' => $presented, 'has_more' => $has_more, 'next_cursor' => $has_more ? $last['created_at'] . '|' . $last['id'] : '' );
	}

	private static function economic_actions( array $registration, array $position ) {
		$actions = array();
		$status = strtoupper( (string) ( $registration['status'] ?? '' ) );
		$collectible = in_array( $status, array( 'CONFIRMED', 'PENDING_PAYMENT' ), true );
		$closed = in_array( $status, array( 'CANCELLED', 'EXPIRED' ), true );
		$individual = (array) ( $position['individual'] ?? array() );
		$people = (array) ( $individual['people'] ?? array() );
		$known = ! empty( $position['individual_known'] );
		$payments_known = ! empty( $individual['payments_known'] );
		$quotes_known = ! empty( $individual['quotes_known'] );
		$managed = ! empty( $position['managed'] );
		$deposit_plan = ! empty( $position['deposit_plan'] );
		$deposit_due = 0;
		$balance_due = 0;
		$refund_due = 0;
		$refund_review = false;
		$has_active = false;
		$has_inactive = false;
		foreach ( $people as $person ) {
			$paid = (int) ( $person['paid'] ?? 0 );
			$active = ! empty( $person['active'] ) && $collectible;
			if ( ! $active ) {
				$has_inactive = true;
				if ( $payments_known ) $refund_due += max( 0, $paid );
				elseif ( $paid > 0 ) $refund_review = true;
				continue;
			}
			$has_active = true;
			if ( $payments_known && $quotes_known ) $refund_due += max( 0, (int) ( $person['credit'] ?? 0 ) );
			if ( ! $known || ! $managed ) continue;
			if ( $deposit_plan && (int) ( $person['deposit_missing'] ?? 0 ) > 0 ) $deposit_due += (int) $person['deposit_missing'];
			else $balance_due += max( 0, (int) ( $person['balance'] ?? 0 ) );
		}
		if ( $known && $managed ) {
			if ( $deposit_due > 0 ) $actions[] = array( 'codice' => 'caparra', 'etichetta' => 'Caparra da versare', 'importo_centesimi' => $deposit_due );
			if ( $balance_due > 0 && $deposit_plan && 'PENDING' === get_post_meta( $registration['event_id'], '_mi_balance_definition', true ) ) {
				$actions[] = array( 'codice' => 'saldo-da-definire', 'etichetta' => 'Saldo da definire', 'importo_centesimi' => null );
			} elseif ( $balance_due > 0 ) $actions[] = array( 'codice' => 'saldo', 'etichetta' => $deposit_plan ? 'Saldo da versare' : 'Quota da versare', 'importo_centesimi' => $balance_due );
		} elseif ( $collectible && $managed && ( $has_active || ! $has_inactive ) ) {
			// Il netto storico può comprendere quote e crediti di persone annullate.
			if ( $has_inactive || (int) ( $position['balance'] ?? 0 ) > 0 ) $actions[] = array( 'codice' => 'importo-verifica', 'etichetta' => 'Importo da verificare', 'importo_centesimi' => null );
		}
		if ( ! $payments_known && ( $closed || $has_inactive ) && max( 0, (int) ( $position['paid'] ?? 0 ) ) > 0 ) $refund_review = true;
		if ( $refund_due > 0 ) $actions[] = array( 'codice' => 'rimborso', 'etichetta' => 'Rimborso da registrare', 'importo_centesimi' => $refund_due );
		if ( $refund_review && max( 0, (int) ( $position['paid'] ?? 0 ) ) > 0 ) $actions[] = array( 'codice' => 'rimborso-verifica', 'etichetta' => 'Rimborso da verificare', 'importo_centesimi' => max( 0, (int) ( $position['paid'] ?? 0 ) ) );
		return $actions;
	}
	public static function ajax() {
		nocache_headers();
		if ( ! self::allowed() ) wp_send_json_error( array( 'message' => 'Accesso non consentito ai pagamenti.' ), 403 );
		if ( ! check_ajax_referer( 'mi_portal_payment', 'nonce', false ) ) wp_send_json_error( array( 'code' => 'mi_session_expired', 'message' => 'Sessione scaduta. Ricarica il portale.' ), 403 );
		$operation = sanitize_key( wp_unslash( $_POST['operation'] ?? '' ) );
		if ( 'pending' === $operation ) {
			$result = self::pending_queue( absint( $_POST['event_id'] ?? 0 ), 6, wp_unslash( $_POST['cursor'] ?? '' ) );
			if ( is_wp_error( $result ) ) wp_send_json_error( array( 'message' => $result->get_error_message() ), 502 );
			wp_send_json_success( $result );
		}
		if ( 'search' === $operation ) {
			$result = self::search( wp_unslash( $_POST['query'] ?? '' ), absint( $_POST['offset'] ?? 0 ), absint( $_POST['event_id'] ?? 0 ) );
			if ( is_wp_error( $result ) ) wp_send_json_error( array( 'message' => $result->get_error_message() ), 502 );
			wp_send_json_success( $result );
		}
		if ( ! in_array( $operation, array( 'detail', 'save' ), true ) ) wp_send_json_error( array( 'message' => 'Operazione non valida.' ), 400 );
		$row = self::registration( $_POST['registration_id'] ?? 0 );
		if ( ! $row ) wp_send_json_error( array( 'message' => 'Iscrizione non accessibile: verifica gli eventi assegnati.' ), 403 );
		$payload = array( 'order_code' => $row['order_code'], 'event_id' => (string) $row['event_id'] );
		if ( 'save' === $operation ) {
			$request_id = sanitize_text_field( wp_unslash( $_POST['request_id'] ?? '' ) );
			if ( ! preg_match( '/^[a-f0-9-]{36}$/i', $request_id ) ) wp_send_json_error( array( 'message' => 'Richiesta non valida. Riprova.' ), 400 );
			$payload['request_id'] = 'wp_' . get_current_user_id() . '_' . $request_id;
			$payload['operator_label'] = mb_substr( 'WP#' . get_current_user_id() . ' · ' . wp_get_current_user()->display_name, 0, 100 );
			if ( isset( $_POST['participant_ids'] ) ) $payload['participant_ids'] = wp_unslash( $_POST['participant_ids'] );
			foreach ( array( 'data', 'tipo', 'rata', 'importo', 'metodo', 'riferimento', 'nota', 'reverses_payment_id' ) as $field ) {
				$payload[ $field ] = mb_substr( sanitize_textarea_field( wp_unslash( $_POST[ $field ] ?? '' ) ), 0, 'nota' === $field ? 500 : 120 );
			}
		}
		$result = 'save' === $operation ? MI_Payment_Ledger::save( (int) $row['id'], $payload ) : MI_Payment_Ledger::detail( (int) $row['id'] );
		if ( is_wp_error( $result ) ) wp_send_json_error( array( 'message' => $result->get_error_message(), 'uncertain' => 'save' === $operation ), 502 );
		wp_send_json_success( $result );
	}
	public static function render() {
		if ( ! self::allowed() ) { echo '<p class="mi-portal-notice mi-portal-error">Non disponi del permesso per registrare pagamenti.</p>'; return; }
		$scope = MI_Access::event_ids();
		$event_query = array( 'post_type' => MI_Event_Post_Type::EVENT_TYPE, 'post_status' => array( 'publish', 'draft', 'private', 'mi_archived' ), 'numberposts' => -1, 'orderby' => 'title', 'order' => 'ASC', 'update_post_meta_cache' => false, 'update_post_term_cache' => false );
		$event_query['meta_query'] = array( array( 'key' => '_mi_economic_mode', 'value' => array( 'FULL_PAYMENT', 'DEPOSIT_BALANCE' ), 'compare' => 'IN' ) );
		if ( 'ALL' !== $scope ) $event_query['post__in'] = $scope ? array_map( 'absint', $scope ) : array( 0 );
		$events = get_posts( $event_query );
		$selected_event = 0;
		$requested = $_GET['payment_event_id'] ?? $_GET['mi_portal_event'] ?? 0;
		$requested_event = is_scalar( $requested ) ? absint( $requested ) : 0;
		foreach ( $events as $event ) if ( (int) $event->ID === $requested_event ) { $selected_event = $requested_event; break; }
		?>
		<section class="mi-payments" data-mi-payments data-event="<?php echo esc_attr( $selected_event ); ?>" data-initial-order="<?php echo esc_attr( sanitize_text_field( wp_unslash( $_GET['mi_order'] ?? '' ) ) ); ?>" data-endpoint="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( 'mi_portal_payment' ) ); ?>">
		<h2>Inserisci un pagamento</h2><p>Cerca un’iscrizione, controlla il saldo e registra un pagamento o un rimborso.</p>
		<fieldset data-search-fields>
		<label for="mi-payment-event">Filtra per attività</label><select id="mi-payment-event" data-payment-event><option value="0" <?php selected( 0, $selected_event ); ?>>Tutte le attività</option><?php foreach ( $events as $event ) : ?><option value="<?php echo esc_attr( (int) $event->ID ); ?>" <?php selected( (int) $event->ID, $selected_event ); ?>><?php echo esc_html( html_entity_decode( $event->post_title, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) . ( 'mi_archived' === ( $event->post_status ?? '' ) ? ' (archiviato)' : '' ) ); ?></option><?php endforeach; ?></select>
		<?php if ( 'ALL' !== $scope ) : ?><p class="mi-portal-muted mi-payment-event-help"><?php echo $events ? 'Sono mostrate le attività assegnate al tuo profilo.' : 'Non hai attività con pagamenti assegnate.'; ?></p><?php endif; ?>
		<section class="mi-payment-pending" data-pending-section aria-labelledby="mi-payment-pending-title"><h3 id="mi-payment-pending-title">Da incassare</h3><p class="mi-payment-pending__intro">Iscrizioni con importi da incassare. Le più vecchie sono in alto.</p><p data-pending-status role="status" aria-live="polite"></p><div data-pending-list class="mi-booking-list"></div><button type="button" class="mi-secondary" data-pending-more hidden>Mostra altre iscrizioni</button></section>
		<label for="mi-payment-search">Cerca iscritto</label>
		<div class="mi-payment-search"><div class="mi-payment-search__control"><svg aria-hidden="true" focusable="false" viewBox="0 0 24 24"><circle cx="10.8" cy="10.8" r="6.4"></circle><path d="m16 16 4.5 4.5"></path></svg><input id="mi-payment-search" type="search" autocomplete="off" maxlength="80" placeholder="Nome, email, telefono o codice iscrizione" aria-describedby="mi-payment-search-status"><button type="button" data-clear aria-label="Cancella ricerca" title="Cancella ricerca" hidden><svg aria-hidden="true" focusable="false" viewBox="0 0 24 24"><path d="m6 6 12 12M18 6 6 18"></path></svg></button></div></div>
		<p id="mi-payment-search-status" role="status" aria-live="polite"></p><div data-results class="mi-booking-list"></div></fieldset>
		<?php if ( current_user_can( 'mi_view_registrations' ) || current_user_can( 'manage_options' ) ) : ?><p class="mi-payment-tools"><a data-payment-report href="<?php echo esc_url( self::report_url( $selected_event ) ); ?>">Report pagamenti e rimborsi</a></p><?php endif; ?>
		<p data-status class="mi-payment-status" role="status" aria-live="polite"></p>
		<button type="button" data-retry-detail class="mi-secondary" hidden>Riprova caricamento saldo</button>
		<form data-payment-form novalidate hidden>
		<section class="mi-payment-summary" aria-label="Riepilogo iscrizione"><h3 data-person></h3><p data-event></p><p data-order class="mi-portal-muted"></p><div class="mi-payment-totals"><p>Totale<strong data-total></strong></p><p>Già versato<strong data-paid></strong></p><p>Da versare<strong data-balance></strong></p></div></section>
		<section data-payment-history aria-label="Storico movimenti"></section><fieldset data-payment-fields><div class="mi-payment-grid">
		<label>Importo in euro<input name="importo" inputmode="decimal" required pattern="[0-9]+([,.][0-9]{1,2})?|[0-9]{1,3}(\.[0-9]{3})+(,[0-9]{1,2})?|[0-9]{1,3}(,[0-9]{3})+(\.[0-9]{1,2})?" placeholder="0,00" aria-describedby="mi-payment-error"></label>
		<label>Metodo<select name="metodo"><option value="BONIFICO">Bonifico</option><option value="CARTA">Carta</option><option value="CONTANTE">Contanti</option></select></label>
		<label>Data effettiva<input name="data" type="date" required aria-describedby="mi-payment-error"></label>
		<label>Tipo di operazione<select name="tipo"><option value="INCASSO">Incasso</option><option value="RIMBORSO">Rimborso</option><option value="STORNO">Storno</option></select></label>
		<label data-reversal-label hidden>Incasso di riferimento (facoltativo)<select name="reverses_payment_id"><option value="">Nessun collegamento</option></select></label>
		<label data-installment-label hidden>Versamento<select name="rata"><option value="DEPOSIT">Caparra</option><option value="BALANCE">Saldo</option><option value="FULL">Totale</option></select></label>
		<label>Riferimento<input name="riferimento" maxlength="120" placeholder="Bonifico o ricevuta"></label>
		<details class="mi-payment-wide"><summary>Nota amministrativa</summary><textarea name="nota" aria-label="Nota amministrativa" rows="3" maxlength="500"></textarea></details>
		</div><label class="mi-check"><input type="checkbox" name="conferma" required aria-describedby="mi-payment-error"> Ho verificato iscrizione, importo, tipo e data.</label></fieldset>
		<p id="mi-payment-error" role="alert"></p><div class="mi-payment-actions"><button type="submit" class="mi-primary" data-save>Registra pagamento</button><button type="button" class="mi-secondary" data-new hidden>Inserisci un altro pagamento</button></div>
		</form><noscript>Per cercare e registrare un pagamento è necessario attivare JavaScript.</noscript></section>
		<?php
	}
}

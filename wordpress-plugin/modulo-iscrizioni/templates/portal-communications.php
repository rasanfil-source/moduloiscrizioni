<?php
defined( 'ABSPATH' ) || exit;

$notice = $test_ready ? '<strong>Modalità test.</strong> Le comunicazioni degli eventi pubblicati vengono inviate esclusivamente all’indirizzo configurato per i test, non ai destinatari reali.' : ( $test_mode ? '<strong>Modalità test.</strong> Configura un indirizzo di test per abilitare l’invio. Per ora le comunicazioni vengono preparate senza invio.' : ( 'OPERATIVO' === MI_Spedizione_Email::modalita() ? '' : '<strong>Preparazione senza invio.</strong> Da questa schermata le comunicazioni vengono preparate, ma non inviate.' ) );
echo '<section class="mi-portal-communications"><h2>Comunicazioni</h2>';
if ( $notice ) echo '<p class="mi-portal-notice">' . $notice . '</p>';
if ( ! $events ) echo '<p class="mi-portal-muted">Non ci sono eventi in questo elenco. Puoi consultare lo storico dalla tendina.</p>';
echo '<form method="post" data-mi-communication-messages data-events-ajax="' . esc_url( admin_url( 'admin-ajax.php' ) ) . '" data-events-nonce="' . esc_attr( wp_create_nonce( 'mi_communication_events' ) ) . '" data-events-past="' . ( $show_past ? '1' : '0' ) . '"><input type="hidden" name="mi_portal_action" value="prepare_communication">';
wp_nonce_field( 'mi_portal_prepare_communication', 'mi_portal_nonce' );
echo '<label>Evento<select name="event_id" required><option value="">Scegli un evento</option>';
foreach ( $events as $event ) echo '<option value="' . esc_attr( $event->ID ) . '" data-mi-travel-shared="' . ( ( class_exists( 'MI_Travel' ) && ! empty( MI_Travel::config( $event->ID )['enabled'] ) ) ? '1' : '0' ) . '" ' . selected( $selected_event, $event->ID, false ) . '>' . esc_html( $event->post_title ) . '</option>';
echo '<option value="__mi_toggle_events__">' . ( $show_past ? 'Torna agli eventi attivi' : 'Visualizza eventi passati' ) . '</option></select><small data-mi-events-help role="status" aria-live="polite"></small></label><label>Tipo<select name="template_type" data-mi-communication-type required>';
$types = array_merge( array( 'PRE_DEPARTURE_REMINDER' => 'Informazioni prima dell’evento', 'PARTICIPATION_CANCELLATION_REMINDER' => 'Verifica della partecipazione', 'BALANCE_REMINDER' => 'Promemoria del saldo', 'SIMILAR_EVENTS_INVITE' => 'Invito eventi simili', 'TRAVEL_DRIVER_SUMMARY' => 'Riepilogo dei passaggi condivisi' ), $custom_types );
$initial_type = isset( $types[ $edit['template_type'] ?? '' ] ) ? $edit['template_type'] : 'PRE_DEPARTURE_REMINDER';
foreach ( $types as $code => $label ) echo '<option value="' . esc_attr( $code ) . '" data-mi-message="' . esc_attr( MI_Modello_Email::default_communication_message( $code ) ) . '" data-mi-help="' . esc_attr( MI_Modello_Email::default_communication_help( $code ) ) . '" ' . selected( $initial_type, $code, false ) . '>' . esc_html( $label ) . '</option>';
$initial_message = $edit['message'] ?? MI_Modello_Email::default_communication_message( $initial_type );
$initial_help = MI_Modello_Email::default_communication_help( $initial_type );
$invite = 'SIMILAR_EVENTS_INVITE' === $initial_type;
$group_audience = $invite && 'group' === ( $edit['recipient_source'] ?? '' );
echo '</select></label><label>Destinatari<select name="future_only"><option value="0">Tutte le iscrizioni idonee al messaggio</option><option value="1" ' . selected( ! $group_audience && ( $invite || ! empty( $edit['future_only'] ) ), true, false ) . '>Solo iscritti interessati a eventi futuri</option><option value="group" ' . selected( $group_audience, true, false ) . '>Contatti del gruppo per eventi simili</option></select><small>La lista del gruppo include soltanto email attive e viene aggiornata prima della preparazione dell’invio.</small></label>';
echo '<label data-mi-communication-subject>Oggetto dell’email<small>Lascia vuoto per usare l’oggetto previsto per il tipo di messaggio.</small><input name="subject" maxlength="180" value="' . esc_attr( $edit['subject'] ?? '' ) . '"></label>';
echo '<label>Messaggio<small data-mi-communication-help role="status" aria-live="polite">' . esc_html( $initial_help ) . '</small><textarea name="message" data-mi-communication-message rows="8" maxlength="4000">' . esc_textarea( $initial_message ) . '</textarea></label><button type="button" class="mi-secondary" data-mi-communication-reset hidden>Ripristina testo suggerito</button><p class="mi-portal-muted">Grassetto: **testo** · Corsivo: *testo* · Elenco: una riga per voce preceduta da - . I segnaposto disponibili cambiano in base al tipo di messaggio.</p><button class="mi-primary" type="submit">Controlla anteprima e destinatari</button></form>';
if ( current_user_can( 'mi_manage_all_events' ) || current_user_can( 'manage_options' ) ) {
	echo '<details class="mi-communication-types"><summary>Gestisci i tipi di messaggio</summary><div><form method="post"><input type="hidden" name="mi_portal_action" value="add_communication_type">';
	wp_nonce_field( 'mi_portal_manage_communication_types', 'mi_portal_nonce' );
	echo '<label>Nuovo tipo<input name="communication_type_label" maxlength="80" placeholder="Per esempio: Cambio del punto di ritrovo" required></label><button class="mi-secondary" type="submit">Aggiungi e salva</button></form>';
	if ( $custom_types ) {
		echo '<form class="mi-communication-type-delete" method="post" data-mi-confirm="Eliminare questo tipo di comunicazione? Le comunicazioni già preparate resteranno conservate."><input type="hidden" name="mi_portal_action" value="delete_communication_type">';
		wp_nonce_field( 'mi_portal_manage_communication_types', 'mi_portal_nonce' );
		echo '<label>Tipo personalizzato<select name="communication_type_code" required>';
		foreach ( $custom_types as $code => $label ) echo '<option value="' . esc_attr( $code ) . '">' . esc_html( $label ) . '</option>';
		echo '</select></label><button class="mi-text-danger" type="submit">Elimina</button></form>';
	}
	echo '<p class="mi-portal-muted"><small>I tipi di sistema non possono essere eliminati.</small></p></div></details>';
}
echo '</section>';

<?php
defined( 'ABSPATH' ) || exit;

echo '<section><h2>Conferma comunicazione</h2><h3>' . esc_html( get_the_title( $draft['event_id'] ) ) . '</h3><p>' . esc_html( $draft['count'] ) . ( 'group' === ( $draft['recipient_source'] ?? '' ) ? ' email ai contatti del gruppo.' : ' email per le iscrizioni selezionate.' ) . '</p>';
echo '<p><strong>' . ( 'OPERATIVO' === $display_mode ? 'Invio ai destinatari reali' : ( 'PROVA' === $display_mode ? 'Invio esclusivamente alla casella di prova' : 'Solo preparazione, senza invio' ) ) . '</strong></p>';
if ( ! empty( $draft['future_only'] ) ) echo '<p>Destinatari: solo interessati a eventi futuri.</p>';
if ( ! empty( $draft['subject'] ) ) echo '<p>Oggetto: ' . esc_html( $draft['subject'] ) . '</p>';
if ( ! empty( $draft['excluded'] ) ) echo '<p>' . esc_html( $draft['excluded'] ) . ( 'group' === ( $draft['recipient_source'] ?? '' ) ? ' contatti esclusi perché privi di un indirizzo email valido.' : ' iscrizioni escluse per email non valida o contatto del gruppo assente.' ) . '</p>';
if ( 'publish' !== get_post_status( $draft['event_id'] ) ) echo '<p>Evento non pubblicato: verranno salvate soltanto anteprime, senza invio.</p>';
echo '<details><summary>' . ( 'group' === ( $draft['recipient_source'] ?? '' ) ? 'Contatti del gruppo' : 'Destinatari delle iscrizioni' ) . '</summary><p>' . esc_html( implode( ', ', $draft['emails'] ) ) . '</p></details><h3>Testo del messaggio</h3>';
if ( false === $driver_cards ) {
	echo '<p role="alert">Il riepilogo dei passaggi non è disponibile. Aggiorna l’anteprima prima di confermare l’invio.</p>';
} elseif ( is_array( $driver_cards ) ) {
	if ( ! $driver_cards ) echo '<p>Nessun conducente con posti offerti corrisponde alla selezione.</p>';
	foreach ( $driver_cards as $card ) echo '<article class="mi-driver-summary-preview">' . $card . '</article>';
} else {
	if ( is_array( $preview ) ) {
		echo '<p>Anteprima con dati di esempio. I collegamenti personali saranno generati all’invio.</p>';
		if ( empty( $draft['subject'] ) ) echo '<h4>' . esc_html( $preview['oggetto'] ) . '</h4>';
		echo $preview['html'];
	} else echo '<p role="alert">Anteprima non disponibile per questo evento.</p>';
}
echo '<form class="mi-communication-test" method="post"><input type="hidden" name="mi_portal_action" value="prepare_communication"><input type="hidden" name="communication_token" value="' . esc_attr( $token ) . '"><input type="hidden" name="communication_test" value="1"><input type="hidden" name="communication_test_request" value="' . esc_attr( bin2hex( random_bytes( 16 ) ) ) . '">';
wp_nonce_field( 'mi_portal_prepare_communication', 'mi_portal_nonce' );
echo '<label>Email a cui inviare la prova<input type="email" name="communication_test_recipient" maxlength="254" value="' . esc_attr( $test_recipient ) . '" required></label><small>Per la prova viene usato un campione anonimizzato. L’email non viene inviata agli iscritti.</small><button class="mi-secondary" type="submit">Invia email di prova</button></form>';
echo '<form class="mi-communication-send" method="post"><input type="hidden" name="mi_portal_action" value="prepare_communication"><input type="hidden" name="communication_token" value="' . esc_attr( $token ) . '">';
wp_nonce_field( 'mi_portal_prepare_communication', 'mi_portal_nonce' );
$send_label = 'publish' !== get_post_status( $draft['event_id'] ) || 'ANTEPRIMA' === $draft['mode'] ? 'Conferma preparazione senza invio' : ( 'OPERATIVO' === $draft['mode'] ? 'Conferma invio ai destinatari reali' : 'Conferma invio di prova' );
if ( 'OPERATIVO' === $display_mode ) echo '<label>Programma invio <small>Ora italiana. Lascia vuoto per inviare subito.</small><input type="datetime-local" name="communication_start" max="9999-12-31T23:59"></label>';
if ( ! empty( $draft['recipient_options'] ) ) {
	echo '<details><summary>Escludi singole iscrizioni da questo invio</summary>';
	foreach ( $draft['recipient_options'] as $code => $email ) echo '<label><input type="checkbox" name="omit_orders[]" value="' . esc_attr( $code ) . '"> Escludi ' . esc_html( $email . ' · ' . $code ) . '</label>';
	echo '</details><input type="hidden" name="selection_complete" value="1">';
}
echo '<button class="mi-primary" type="submit">' . esc_html( $send_label ) . '</button></form><a href="' . esc_url( add_query_arg( array( 'mi_portal_view' => 'communications', 'mi_comm_edit' => $token ), self::base_url() ) ) . '">Torna alla composizione</a></section>';

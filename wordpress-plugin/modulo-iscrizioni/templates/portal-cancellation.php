<?php
defined( 'ABSPATH' ) || exit;

if ( is_wp_error( $participant ) ) return '<section class="mi-portal mi-portal-empty"><h1>Collegamento non disponibile</h1><p>' . esc_html( $participant->get_error_message() ) . '</p></section>';
if ( 'CANCELLED' === $participant['status'] ) return '<section class="mi-portal mi-portal-empty"><h1>Partecipazione già annullata</h1><p>Non è necessaria alcuna altra operazione.</p></section>';
ob_start();
?>
<section class="mi-portal mi-cancel-confirm">
	<span class="mi-portal-eyebrow">Conferma richiesta</span>
	<h1>Annullare questa partecipazione?</h1>
	<p>Buongiorno,<br>ci dispiace non possa più partecipare.</p>
	<p><strong><?php echo esc_html( get_the_title( (int) $participant['event_id'] ) ); ?></strong><br>Partecipante: <?php echo esc_html( $participant_name ); ?></p>
	<p>Dopo la conferma, questa partecipazione sarà annullata.<?php if ( ! $is_free ) : ?> Se hai già effettuato un pagamento, contatta la segreteria per ricevere informazioni sull’eventuale rimborso.<?php endif; ?></p>
	<form method="post">
		<input type="hidden" name="mi_portal_action" value="cancel_participant_public">
		<input type="hidden" name="participant_id" value="<?php echo esc_attr( $participant_id ); ?>">
		<input type="hidden" name="cancel_token" value="<?php echo esc_attr( $token ); ?>">
		<?php wp_nonce_field( 'mi_cancel_participant_public_' . $participant_id, 'mi_portal_nonce' ); ?>
		<button class="mi-danger" type="submit">Sì, annulla la partecipazione</button>
	</form>
</section>
<?php
return ob_get_clean();

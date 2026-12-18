<?php
defined( 'ABSPATH' ) || exit;

if ( ! $contact ) return '<main class="mi-portal"><section class="mi-portal-notice mi-portal-error"><h1>Link non valido o già utilizzato</h1><p>Il consenso potrebbe essere già stato revocato. Se continui a ricevere messaggi, contatta il gruppo.</p></section></main>';
$nonce_action = 'mi_group_contact_revocation_' . hash( 'sha256', $token );
ob_start(); ?>
<main class="mi-portal mi-public-status"><section class="mi-portal-login"><span class="mi-portal-eyebrow">Preferenze di comunicazione</span><h1>Vuoi revocare il consenso?</h1><p>Confermando, non riceverai più inviti a eventi simili del gruppo <strong><?php echo esc_html( $contact['title'] ?: 'selezionato' ); ?></strong>. La revoca non annulla eventuali iscrizioni agli eventi.</p><form method="post"><input type="hidden" name="mi_portal_action" value="revoke_group_contact_consent"><input type="hidden" name="revocation_token" value="<?php echo esc_attr( $token ); ?>"><?php wp_nonce_field( $nonce_action, 'mi_portal_nonce' ); ?><button class="mi-danger" type="submit">Conferma la revoca</button></form><p class="mi-portal-muted">Se hai aperto il link per errore, puoi semplicemente chiudere questa pagina.</p></section></main>
<?php return ob_get_clean();

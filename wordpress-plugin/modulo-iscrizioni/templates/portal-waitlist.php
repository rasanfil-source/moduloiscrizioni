<?php
defined( 'ABSPATH' ) || exit;

if ( ! is_wp_error( $offer ) && isset( $offer['eligible_people'] ) ) {
	$together = 'together' === sanitize_key( wp_unslash( $_GET['mi_offer_choice'] ?? '' ) );
	ob_start(); ?>
	<main class="mi-portal mi-public-status mi-waitlist-offer"><section class="mi-portal-login">
	<h1><?php echo $together ? 'Attendi 2 posti insieme' : 'Scegli chi partecipa'; ?></h1>
    <?php if ( ! empty( $offer['reserved_accommodation_label'] ) ) : ?>
    <p>Sistemazione riservata: <?php echo esc_html( $offer['reserved_accommodation_label'] ); ?></p>
    <?php endif; ?>
	<p><?php echo esc_html( $offer['event_title'] . ' · Rispondi entro ' . $offer['expires_label'] ); ?></p>
	<form method="post" data-mi-waitlist-decision>
	<input type="hidden" name="mi_portal_action" value="waitlist_offer_decision">
	<input type="hidden" name="registration_id" value="<?php echo esc_attr( $registration_id ); ?>">
	<input type="hidden" name="offer_token" value="<?php echo esc_attr( $token ); ?>">
	<?php wp_nonce_field( 'mi_waitlist_offer_' . $registration_id, 'mi_portal_nonce' ); ?>
	<?php if ( $together ) : ?>
	<p>Il posto disponibile passerà alla richiesta successiva. Entrambi conserverete la priorità originaria.</p>
	<button class="mi-primary" name="decision" value="TOGETHER">Conferma l’attesa di 2 posti</button>
	<?php else : ?>
	<fieldset><legend>A chi assegnare il posto disponibile?</legend>
	<?php foreach ( $offer['eligible_people'] as $person ) : ?>
	<label><input type="radio" name="participant_id" value="<?php echo esc_attr( $person['id'] ); ?>" required> <?php echo esc_html( $person['first_name'] . ' ' . $person['last_name'] ); ?></label>
	<?php endforeach; ?></fieldset>
	<p>L’altra persona conserverà la priorità in lista d’attesa.</p>
	<button class="mi-primary" name="decision" value="ACCEPT">Conferma il posto per la persona scelta</button>
	<?php endif; ?>
	<div role="status" data-mi-waitlist-progress></div></form></section></main>
	<?php return ob_get_clean();
}
if ( is_wp_error( $offer ) ) return '<main class="mi-portal mi-public-status mi-waitlist-offer"><section class="mi-portal-login"><span class="mi-portal-eyebrow">Lista d’attesa</span><h1>Proposta non disponibile</h1><p>' . esc_html( $offer->get_error_message() ) . '</p></section></main>';
ob_start(); ?>
<main class="mi-portal mi-public-status mi-waitlist-offer"><section class="mi-portal-login"><span class="mi-portal-eyebrow">Posto disponibile</span><h1>Vuoi accettare il posto?</h1><p><strong><?php echo esc_html( $offer['buyer_first_name'] . ' ' . $offer['buyer_last_name'] ); ?></strong>, i posti richiesti per <strong><?php echo esc_html( $offer['event_title'] ); ?></strong> sono riservati fino a <strong><?php echo esc_html( $offer['expires_label'] ); ?></strong>.</p><p>Scegli ora. Se l’evento prevede un pagamento, riceverai istruzioni e scadenza soltanto dopo l’accettazione.</p><form method="post" data-mi-waitlist-decision><input type="hidden" name="mi_portal_action" value="waitlist_offer_decision"><input type="hidden" name="registration_id" value="<?php echo esc_attr( $registration_id ); ?>"><input type="hidden" name="offer_token" value="<?php echo esc_attr( $token ); ?>"><?php wp_nonce_field( 'mi_waitlist_offer_' . $registration_id, 'mi_portal_nonce' ); ?><div class="mi-booking-detail__actions"><button class="mi-primary" type="submit" name="decision" value="ACCEPT">Accetta il posto</button><button class="mi-danger" type="submit" name="decision" value="DECLINE">Rinuncia</button></div><div role="status" data-mi-waitlist-progress></div></form></section></main>
<?php return ob_get_clean();

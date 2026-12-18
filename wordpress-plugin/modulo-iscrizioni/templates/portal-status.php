<?php
defined( 'ABSPATH' ) || exit;

$render_search_form = static function () use ( $balance_view, $event_id, $free_result, $first_name, $last_name ) {
	ob_start(); ?>
	<form class="mi-public-status__search-form" method="post" action="<?php echo esc_url( add_query_arg( array_filter( array( 'mi_status' => $balance_view ? 'balance' : '1', 'evento' => $event_id ) ), home_url( '/' ) ) ); ?>">
		<input type="hidden" name="mi_portal_action" value="public_status_lookup">
		<input type="hidden" name="mi_status_nonce" value="<?php echo esc_attr( wp_create_nonce( 'mi_public_status' ) ); ?>">
		<label>Cognome<input name="last_name" value="<?php echo esc_attr( $last_name ); ?>" maxlength="100" autocomplete="family-name" required></label>
		<label>Nome<input name="first_name" value="<?php echo esc_attr( $first_name ); ?>" maxlength="100" autocomplete="given-name"></label>
		<button class="mi-primary" type="submit"><?php echo $free_result ? 'Controlla iscrizione' : 'Controlla stato e saldo'; ?></button>
	</form>
	<?php
	return ob_get_clean();
};
ob_start(); ?>
<main class="mi-portal mi-public-status">
	<section class="mi-portal-login">
		<?php if ( ! is_array( $result ) ) : ?><span class="mi-portal-eyebrow">Consultazione dell’iscrizione</span><?php endif; ?>
		<h1>La tua iscrizione</h1>
		<?php if ( ! is_array( $result ) ) : ?><p>Inserisci il cognome; se più persone hanno lo stesso cognome, indica anche il nome.</p><?php endif; ?>
		<?php if ( is_array( $result ) ) : ?>
			<div class="mi-status-result">
				<header class="mi-status-result__header">
					<div class="mi-status-result__identity">
						<h2 class="mi-status-event"><?php echo esc_html( $result['event_title'] ); ?></h2>
						<p class="mi-booking-detail__code"><span>Codice iscrizione</span> <code><?php echo esc_html( $result['order_code'] ); ?></code></p>
					</div>
					<div class="mi-status-result__states" aria-label="Stato dell’iscrizione">
						<span class="mi-status-pill <?php echo esc_attr( $primary_status_class ); ?>"><?php echo esc_html( $primary_status ); ?></span>
						<?php if ( $show_booking_status ) : ?><span class="mi-status-pill is-success-subtle">Iscrizione confermata</span><?php elseif ( $payment_due && ! in_array( $booking_status, array( 'Confermata', 'Da pagare' ), true ) ) : ?><span class="mi-status-pill is-info"><?php echo esc_html( 'Iscrizione: ' . $booking_status ); ?></span><?php endif; ?>
					</div>
				</header>
				<?php if ( $payment_due && 'Pagamento ancora da completare' !== $result['payment_status'] ) : ?><p class="mi-status-result__detail"><?php echo esc_html( $result['payment_status'] ); ?></p><?php elseif ( ! $payment_due && ! $free_result && ! $hide_amounts && ! empty( $result['payment_status'] ) && empty( $result['collectible'] ) ) : ?><p class="mi-status-result__detail"><?php echo esc_html( $result['payment_status'] ); ?></p><?php endif; ?>
				<?php if ( ! $free_result && ! $hide_amounts ) : ?>
					<section class="mi-status-amounts" aria-label="Situazione dei pagamenti">
						<?php if ( ! $pending_amount ) : ?><p><span>Totale iscrizione</span><strong><?php echo esc_html( self::format_money( $result['total_cents'] ) ); ?></strong></p><?php endif; ?>
						<p><span>Già versato</span><strong><?php echo esc_html( self::format_money( $result['paid_cents'] ) ); ?></strong></p>
						<?php if ( ! $pending_amount ) : ?><p class="mi-status-amounts__total"><span><?php echo ! empty( $result['collectible'] ) ? 'Importo ancora da versare' : 'Differenza contabile (non richiesta di pagamento)'; ?></span><strong><?php echo esc_html( self::format_money( $result['balance_cents'] ) ); ?></strong></p><?php endif; ?>
					</section>
				<?php endif; ?>
				<?php if ( ! $hide_amounts && ! empty( $result['payment_deadline'] ) ) : ?><p class="mi-status-deadline"><span class="mi-status-deadline__icon" aria-hidden="true">◷</span><span>Pagamento entro il <strong><?php echo esc_html( self::format_utc_date_long( $result['payment_deadline'] ) ); ?></strong></span></p><?php endif; ?>
			</div>
			<?php if ( $hide_amounts && ! empty( $result['collectible'] ) ) : ?><p class="mi-status-phone-check"><a class="mi-primary" href="<?php echo esc_url( add_query_arg( array( 'mi_status' => 'balance', 'evento' => $event_id ), home_url( '/' ) ) ); ?>">Verifica il telefono per consultare il saldo</a></p><?php endif; ?>
			<?php if ( $payment_due ) : ?>
				<p class="mi-status-payment__notice"><span aria-hidden="true">i</span><span><strong>Hai già pagato?</strong> Non ripetere il versamento. Il saldo si aggiorna quando la segreteria registra il pagamento. Riceverai un’email di conferma.</span></p>
				<section class="mi-status-payment" aria-labelledby="mi-status-payment-heading">
					<h2 id="mi-status-payment-heading">Come pagare</h2>
					<?php if ( in_array( 'BANK_TRANSFER', $payment_methods, true ) ) : ?>
						<div class="mi-status-payment__option mi-status-payment__option--bank">
							<h3>Bonifico bancario</h3>
							<div class="mi-payment-data-row"><span class="mi-payment-data-row__label">Intestatario</span><strong class="mi-payment-data-row__value"><?php echo esc_html( $payment_config['holder'] ?: 'Chiedi i dati alla segreteria' ); ?></strong></div>
							<div class="mi-payment-data-row" data-mi-payment-copy-group><span class="mi-payment-data-row__label">IBAN</span><?php if ( ! empty( $payment_config['iban'] ) ) : ?><strong class="mi-payment-data-row__value" data-mi-payment-copy-value><?php echo esc_html( $payment_config['iban'] ); ?></strong><button class="mi-secondary" type="button" data-mi-payment-copy data-mi-payment-copy-label="Copia IBAN" data-mi-payment-copy-duration="2200" data-mi-payment-copy-success="IBAN copiato.">Copia IBAN</button><span class="mi-payment-data-row__status" role="status" aria-live="polite"></span><?php else : ?><strong class="mi-payment-data-row__value">Chiedi l’IBAN alla segreteria</strong><?php endif; ?></div>
							<div class="mi-payment-data-row" data-mi-payment-copy-group><span class="mi-payment-data-row__label">Causale</span><strong class="mi-payment-data-row__value" data-mi-payment-copy-value><?php echo esc_html( $payment_causale ); ?></strong><button class="mi-secondary" type="button" data-mi-payment-copy data-mi-payment-copy-label="Copia causale" data-mi-payment-copy-duration="2200" data-mi-payment-copy-success="Causale copiata.">Copia causale</button><span class="mi-payment-data-row__status" role="status" aria-live="polite"></span></div>
							<p class="mi-status-payment__caption">Il codice dell’iscrizione è già incluso nella causale.</p>
						</div>
					<?php endif; ?>
					<?php if ( in_array( 'CARD', $payment_methods, true ) ) : ?>
						<div class="mi-status-payment__option mi-status-payment__option--card">
							<h3>Pagamento con carta</h3>
							<?php if ( ! empty( $payment_config['cardUrl'] ) ) : ?><a class="mi-status-payment__cta" href="<?php echo esc_url( $payment_config['cardUrl'] ); ?>" target="_blank" rel="noopener noreferrer">Paga online con carta <span aria-hidden="true">→</span></a><?php else : ?><p>Per ricevere il collegamento al pagamento online, contatta la segreteria.</p><?php endif; ?>
						</div>
					<?php endif; ?>
					<?php if ( in_array( 'CASH', $payment_methods, true ) ) : ?><p class="mi-status-payment__cash">Contanti presso <?php echo esc_html( $payment_config['cashDetails'] ?? $payment_config['cashPlace'] ?? 'la segreteria' ); ?>.</p><?php endif; ?>
					<?php if ( empty( array_intersect( array( 'BANK_TRANSFER', 'CARD', 'CASH' ), $payment_methods ) ) ) : ?><p>Per conoscere le modalità di versamento, contatta la segreteria.</p><?php endif; ?>
				</section>
			<?php endif; ?>
		<?php elseif ( is_wp_error( $result ) ) : ?><div class="mi-portal-notice mi-portal-error" role="status"><?php echo esc_html( $result->get_error_message() ); ?></div><?php endif; ?>
		<?php if ( is_array( $result ) ) : ?><details class="mi-public-status__search-again"><summary>Cerca un’altra iscrizione</summary><?php echo $render_search_form(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- form output uses escaped dynamic values. ?></details><?php else : ?><?php echo $render_search_form(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- form output uses escaped dynamic values. ?><?php endif; ?>
	</section>
</main><?php
return ob_get_clean();

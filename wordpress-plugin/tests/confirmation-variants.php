<?php
define( 'MI_PLUGIN_URL', 'https://example.invalid/plugin/' );
ob_start(); require __DIR__ . '/email-newlines.php'; ob_end_clean();

$GLOBALS['email_meta'][42] = array();
$values = MI_Modello_Email::valori_ordine( array( 'title' => 'Festa' ), 'TEST', 'Confermata', 1, 'Anna Rossi', array() );
$default_email = MI_Modello_Email::crea_conferma_iscrizione( 42, $values );
expect( str_contains( MI_Modello_Email::componi_html( $default_email ), 'src="https://example.invalid/plugin/assets/email-banner-default.png"' ), 'Banner parrocchiale PNG mancante' );
foreach ( array( 'FIXED', 'ZERO' ) as $pricing ) {
	$GLOBALS['email_meta'][42] = array( '_mi_pricing_mode' => $pricing );
	$settings = MI_Modello_Email::impostazioni( 42 );
	expect( true === MI_Modello_Email::salva_testo_portale( 42, wp_slash( $settings['subject'] ), wp_slash( $settings['text'] ) ), 'Salvataggio modello predefinito' );
	expect( ! empty( MI_Modello_Email::crea_conferma_iscrizione( 42, $values )['conferma_iscrizione'] ), 'Modello predefinito salvato dal wizard riconosciuto come personalizzato' );
}
$GLOBALS['email_meta'][42] = array( '_mi_email_template' => array( 'subject' => 'Oggetto personalizzato', 'text' => 'Testo personalizzato' ) );
expect( empty( MI_Modello_Email::crea_conferma_iscrizione( 42, $values )['conferma_iscrizione'] ), 'Modello personalizzato sovrascritto' );
$GLOBALS['email_meta'][42] = array();
$multiday = MI_Modello_Email::valori_ordine( array( 'title' => 'Campo', 'event_starts_at' => '2027-12-31T08:00', 'event_ends_at' => '2028-01-02T18:00' ), 'DUR', 'Confermata', 1, 'Anna Rossi', array() );
$multiday_text = MI_Modello_Email::componi_testo( MI_Modello_Email::crea_conferma_iscrizione( 42, $multiday ) );
expect( str_contains( $multiday_text, "Quando: 31 dicembre 2027 – 2 gennaio 2028\nInizio: 31 dicembre 2027, ore 08:00" ), 'Durata a cavallo dell’anno e orario di inizio' );
expect( ! str_contains( $multiday_text, 'Ritrovo:' ), 'L’orario di inizio è stato presentato come ritrovo' );
$GLOBALS['email_meta'][42]['_mi_email_style'] = array( 'banner_url' => 'https://example.invalid/banner.jpg', 'logo_url' => 'https://example.invalid/logo.png', 'logo_enabled' => true );
$branded = MI_Modello_Email::componi_html( MI_Modello_Email::crea_conferma_iscrizione( 42, $multiday ) );
expect( str_contains( $branded, 'alt="Campo" width="600" style="display:block;width:100%;max-width:600px;height:auto;' ) && ! str_contains( $branded, 'background-image:' ), 'Banner senza alternativa testuale o dipendente dallo sfondo' );
if ( getenv( 'MI_CONFIRMATION_PREVIEW_DIR' ) ) file_put_contents( getenv( 'MI_CONFIRMATION_PREVIEW_DIR' ) . '/banner-email.html', $branded );
expect( str_contains( $branded, 'src="https://example.invalid/banner.jpg"' ) && str_contains( $branded, 'src="https://example.invalid/logo.png"' ), 'Il modello standard usa banner e logo configurati' );
$GLOBALS['email_meta'][42] = array();
$previews = MI_Modello_Email::anteprime_conferma( 42 );
expect( 3 === count( $previews ), 'Tre anteprime attese' );
foreach ( $previews as $label => $snapshot ) {
	foreach ( array( MI_Modello_Email::componi_html( $snapshot ), MI_Modello_Email::componi_testo( $snapshot ) ) as $body ) {
		$pending = 'Evento gratuito' !== $label;
		expect( str_contains( $body, 'Il posto sarà confermato quando la segreteria' ) === $pending, $label . ': requisito del versamento iniziale' );
		expect( str_contains( $body, 'La partecipazione è confermata.' ) === ! $pending, $label . ': stato del posto' );
	}
	$html = MI_Modello_Email::componi_html( $snapshot );
	foreach ( array( $html, $branded, MI_Modello_Email::componi_html( $default_email ) ) as $document ) {
		expect( ! preg_match( '/<td\b[^>]*>\s*<tr\b/i', $document ), 'Riga direttamente nella cella' );
		foreach ( array( 'tr', 'td', 'table' ) as $tag ) expect( substr_count( $document, '<' . $tag ) === substr_count( $document, '</' . $tag . '>' ), 'Tag email sbilanciato ' . $tag );
	}
	$text = MI_Modello_Email::componi_testo( $snapshot );
	foreach ( array( $html, $text ) as $output ) {
		foreach ( array( 'Quando', 'Dove', 'Codice prenotazione', 'Annullare la partecipazione di Anna Rossi', 'Pagina dell’evento', 'Un saluto,' ) as $part ) {
			expect( str_contains( $output, $part ), $label . ': manca ' . $part );
		}
		expect( strpos( $output, 'Annullare la partecipazione' ) < strpos( $output, 'Pagina dell’evento' ), $label . ': ordine dei link' );
		expect( strpos( $output, 'Pagina dell’evento' ) < strpos( $output, 'Un saluto,' ), $label . ': ordine della firma' );
		expect( ! str_contains( $output, 'Se il pagamento con carta è andato a buon fine' ), $label . ': nota mostrata senza clic' );
	}
	expect( str_contains( $html, 'text-align:left;' ), $label . ': firma allineata a sinistra' );
	expect( preg_match( '~<strong>Codice prenotazione:</strong> <code style="white-space:nowrap;[^"]*">' . preg_quote( $snapshot['conferma_dati']['codice'], '~' ) . '</code>~', $html ), $label . ': codice su una riga' );
	expect( preg_match( '~Pagina dell’evento\nhttps://[^\n]+\n\nUn saluto,~u', $text ) === 1, $label . ': URL su riga autonoma' );
	if ( 'Evento gratuito' === $label ) {
		expect( ! preg_match( '~€|Quota e saldo|Modalità di pagamento~u', $html . $text . $snapshot['preheader'] ), 'Termini economici nell’email gratuita' );
	} else {
		$has_status_link = 'Caparra e saldo' === $label;
		expect( $has_status_link === str_contains( $text, 'Quota e saldo' ) && $has_status_link === str_contains( $html, 'Quota e saldo' ), $label . ': visibilità della consultazione' );
		$next = $has_status_link ? 'Quota e saldo' : 'Quando';
		expect( strpos( $text, 'Quando' ) < strpos( $text, 'Pagare ' ) && ( ! $has_status_link || strpos( $text, 'Pagare ' ) < strpos( $text, $next ) ), $label . ': ordine delle azioni' );
		expect( str_contains( $text, 'Intestatario' ) && str_contains( $text, 'IBAN' ) && str_contains( $text, 'Causale' ), $label . ': istruzioni incomplete' );
		expect( str_contains( $html, '<strong>IBAN:</strong><br>' ) && str_contains( $html, '<strong>Causale:</strong><br>' ), $label . ': etichette del bonifico' );
		expect( str_contains( $text, "IBAN:\nDEMO 0000 0000 0000 0000 0000 000\nCausale:\n" ), $label . ': IBAN o causale da copiare' );
		expect( str_contains( $html, 'padding:11px 0;line-height:22px;margin-top:8px;' ), $label . ': separazione dei link di annullamento' );
	}
	if ( 'Caparra e saldo' === $label ) {
		expect( str_contains( $text, "La caparra è di 60,00 € complessivi per le due persone iscritte.\nDa versare entro il 10 maggio 2027, ore 22:00." ), 'Importo della caparra prima della scadenza' );
		expect( str_contains( $html, '<strong>Quando:</strong> 12–13 giugno 2027' ), 'Durata dell’evento nell’HTML' );
		expect( str_contains( $text, "Quando: 12–13 giugno 2027\nRitrovo: 12 giugno 2027, ore 08:00" ), 'Durata dell’evento e ritrovo separati' );
		expect( str_contains( $text, 'Il saldo andrà versato entro l’1º giugno 2027, ore 22:00. Il saldo sarà calcolato in base ai servizi scelti da ciascuno.' ), 'Termine del saldo' );
		expect( ! str_contains( $text, '200,00 €' ) && ! str_contains( $text, '140,00 €' ), 'Il primo invio anticipa il saldo' );
	}
	if ( getenv( 'MI_CONFIRMATION_PREVIEW_DIR' ) ) {
		$file = getenv( 'MI_CONFIRMATION_PREVIEW_DIR' ) . '/' . str_replace( ' ', '-', strtolower( $label ) );
		file_put_contents( $file . '.html', $html );
		file_put_contents( $file . '.txt', $text );
	}
}
$full = $previews['Quota unica'];
$full['conferma_dati']['pagamento']['card_attempted'] = true;
$card_text = MI_Modello_Email::componi_testo( $full );
expect( str_contains( $card_text, 'Se il pagamento con carta è andato a buon fine' ) && str_contains( $card_text, "Quota e saldo\n" . $full['status_url'] ), 'Link citato nella nota carta mancante' );
expect( str_contains( MI_Modello_Email::componi_html( $full ), 'href="' . esc_url( $full['status_url'] ) . '"' ), 'Link HTML di consultazione per la carta mancante' );
$full['conferma_dati']['pagamento']['card_attempted'] = false;
$full['conferma_dati']['pagamento']['paid'] = 3000;
$full['conferma_dati']['pagamento']['due'] = 7000;
expect( str_contains( MI_Modello_Email::componi_testo( $full ), "Quota e saldo\n" . $full['status_url'] ), 'Link mancante con quota unica parzialmente versata' );

$deposit = $previews['Caparra e saldo'];
$deposit['conferma_dati']['pagamento']['card_attempted'] = true;
$deposit['conferma_dati']['pagamento']['extended'] = true;
expect( str_contains( MI_Modello_Email::componi_testo( $deposit ), 'è stato prorogato' ), 'Proroga non indicata' );
expect( str_contains( MI_Modello_Email::componi_testo( $deposit ), 'Se il pagamento con carta è andato a buon fine' ), 'Nota dopo il clic non mostrata' );
$deposit['conferma_dati']['pagamento']['stage'] = 'balance';
$deposit['conferma_dati']['pagamento']['due'] = 14000;
$deposit['conferma_dati']['pagamento']['deadline'] = '1º giugno 2027, ore 22:00';
expect( str_contains( MI_Modello_Email::componi_testo( $deposit ), 'Pagare il saldo con carta · 140,00 €' ), 'Azione del saldo successivo' );
$preheader = new ReflectionMethod( MI_Modello_Email::class, 'anteprima_pagamento_conferma' );
$data = $deposit['conferma_dati'];
expect( $preheader->invoke( null, $data, $data['pagamento'] ) === 'Saldo di 140,00 € da versare entro l’1º giugno 2027, ore 22:00', 'Anteprima del saldo successivo' );
$deposit['conferma_dati']['pagamento']['due'] = 0;
$deposit['conferma_dati']['pagamento']['paid'] = true;
$text = MI_Modello_Email::componi_testo( $deposit );
expect( str_contains( $text, 'Pagamento registrato' ) && str_contains( $text, 'Non resta nulla da versare' ), 'Saldo estinto' );
expect( ! str_contains( $text, 'Pagamento della caparra' ) && ! str_contains( $text, 'Pagare ' ) && ! str_contains( $text, 'ore 22:00' ), 'Azioni o scadenze a residuo zero' );
$zero_html = MI_Modello_Email::componi_html( $deposit );
expect( ! str_contains( $zero_html, 'Modalità di pagamento' ) && ! str_contains( $zero_html, 'IBAN:' ), 'Istruzioni HTML a residuo zero' );
expect( ! str_contains( $zero_html, 'Quota e saldo' ) && ! str_contains( $text, 'Quota e saldo' ), 'Consultazione superflua a residuo zero' );
if ( getenv( 'MI_CONFIRMATION_PREVIEW_DIR' ) ) {
	file_put_contents( getenv( 'MI_CONFIRMATION_PREVIEW_DIR' ) . '/residuo-zero.html', $zero_html );
}

require_once __DIR__ . '/../modulo-iscrizioni/includes/class-mi-portal.php';
class MI_Public_Balance {
	const DEFAULT_CASH_PAYMENT_PLACE = 'Segreteria';
	public static function payment_config( $event ) { return array(); }
}

$initial = $previews['Caparra e saldo'];
$settled_position = array(
	'event_id' => 42, 'status' => 'Confermata', 'next_payment_stage' => 'balance', 'next_payment_cents' => 0,
	'paid_cents' => 6000, 'balance_cents' => 0, 'payment_deadline' => '',
	'payment_methods' => array(), 'final_balance' => true,
);
expect( MI_Registration_Service::balance_awaits_definition( 'DEPOSIT_BALANCE', 'PENDING', 8000, 0 ), 'Saldo provvisorio positivo' );
expect( MI_Registration_Service::balance_awaits_definition( 'DEPOSIT_BALANCE', 'PENDING', 0, 0 ), 'Saldo provvisorio a zero' );
expect( MI_Registration_Service::balance_awaits_definition( 'DEPOSIT_BALANCE', '', 0, 0 ), 'Zero storico senza stato esplicito' );
expect( ! MI_Registration_Service::balance_awaits_definition( 'DEPOSIT_BALANCE', 'DEFINED', 0, 0 ), 'Zero definitivo' );
expect( ! MI_Registration_Service::balance_awaits_definition( 'DEPOSIT_BALANCE', 'PENDING', 8000, 2000 ), 'Caparra ancora dovuta' );
expect( ! MI_Registration_Service::balance_awaits_definition( 'FULL_PAYMENT', '', 0, 0 ), 'Quota unica saldata' );

$pending = MI_Modello_Email::aggiorna_pagamento_conferma( $initial, array_replace( $settled_position, array( 'balance_pending' => true, 'final_balance' => false ) ), 'test' );
expect( 'Abbiamo ricevuto la caparra. Il saldo sarà calcolato in base ai servizi scelti da ciascuno.' === $pending['preheader'], 'Anteprima dopo la registrazione della caparra' );
foreach ( array( MI_Modello_Email::componi_html( $pending ), MI_Modello_Email::componi_testo( $pending ) ) as $output ) {
	expect( str_contains( $output, 'Abbiamo ricevuto la caparra.' ) && str_contains( $output, 'Il saldo sarà calcolato in base ai servizi scelti da ciascuno.' ) && ! str_contains( $output, 'Non resta nulla da versare' ) && ! str_contains( $output, 'Pagare ' ), 'Dicitura e azioni dopo l’incasso della caparra' );
	expect( str_contains( $output, 'Quota e saldo' ), 'Link mancante mentre il saldo è in definizione' );
}
$pending_unpaid = MI_Modello_Email::aggiorna_pagamento_conferma( $initial, array_replace( $settled_position, array( 'balance_pending' => true, 'paid_cents' => 0 ) ), 'test' );
expect( 'Il saldo sarà calcolato in base ai servizi scelti da ciascuno.' === $pending_unpaid['preheader'] && ! str_contains( MI_Modello_Email::componi_testo( $pending_unpaid ), 'Abbiamo ricevuto la caparra' ), 'Caparra dichiarata incassata senza un versamento' );
$due = MI_Modello_Email::aggiorna_pagamento_conferma( $initial, array_replace( $settled_position, array( 'next_payment_cents' => 8000, 'balance_cents' => 8000, 'payment_deadline' => '2027-06-01 20:00:00' ) ), 'test' );
expect( 'Saldo di 80,00 € da versare entro l’1º giugno 2027, ore 22:00' === $due['preheader'], 'Anteprima del saldo definitivo dovuto' );
expect( str_contains( MI_Modello_Email::componi_testo( $due ), 'Saldo da versare' ), 'Saldo definitivo dovuto' );
foreach ( array( $due, $pending ) as $confirmed ) {
	foreach ( array( MI_Modello_Email::componi_html( $confirmed ), MI_Modello_Email::componi_testo( $confirmed ) ) as $body ) {
		expect( str_contains( $body, 'La partecipazione è confermata.' ) && ! str_contains( $body, 'Il posto sarà confermato' ), 'Posto già confermato dopo la caparra' );
	}
}
$settled = MI_Modello_Email::aggiorna_pagamento_conferma( $initial, $settled_position, 'test' );
expect( 'Pagamento registrato · Non resta nulla da versare' === $settled['preheader'], 'Anteprima del saldo azzerato da un versamento' );
$waived = MI_Modello_Email::aggiorna_pagamento_conferma( $initial, array_replace( $settled_position, array( 'paid_cents' => 0 ) ), 'test' );
expect( 'Non resta nulla da versare' === $waived['preheader'] && ! str_contains( MI_Modello_Email::componi_testo( $waived ), 'Pagamento registrato' ), 'Zero definitivo senza un versamento' );
if ( getenv( 'MI_CONFIRMATION_PREVIEW_DIR' ) ) {
	foreach ( array( 'saldo-da-determinare' => $pending, 'saldo-definitivo' => $settled ) as $name => $case ) {
		file_put_contents( getenv( 'MI_CONFIRMATION_PREVIEW_DIR' ) . '/' . $name . '.html', MI_Modello_Email::componi_html( $case ) );
	}
}

echo "Tre anteprime HTML e testo semplice verificate.\n";

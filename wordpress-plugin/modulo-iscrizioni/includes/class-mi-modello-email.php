<?php

defined( 'ABSPATH' ) || exit;

final class MI_Modello_Email {
	const OPZIONE_STILE_DEFAULT = 'mi_email_stile_default';
	const EMAIL_SEGRETERIA = 'info@parrocchiasanteugenio.it';
	const NOME_SEGRETERIA = 'Segreteria parrocchiale S. Eugenio';
	private const FIRMA_PAGINA_EVENTO = 'Segreteria parrocchiale Sant’Eugenio';

	/** Token sempre disponibili: le configurazioni di gruppo ed evento contengono solo override. */
	public static function stile_default() {
		$defaults = array(
			'identity_name'   => get_bloginfo( 'name' ) ?: 'Parrocchia Sant’Eugenio',
			'identity_detail' => 'Viale delle Belle Arti 10, Roma',
			'contact_email'   => self::EMAIL_SEGRETERIA,
			'sender_email'    => self::EMAIL_SEGRETERIA,
			'logo_url'        => '',
			'logo_enabled'    => false,
			'banner_url'      => defined( 'MI_PLUGIN_URL' ) ? MI_PLUGIN_URL . 'assets/email-banner-default.svg' : '',
			'primary_color'   => '#151b38',
			'secondary_color' => '#337ab7',
			'signature'       => self::NOME_SEGRETERIA,
		);
		$saved = get_option( self::OPZIONE_STILE_DEFAULT, array() );
		return self::sanitizza_stile( array_merge( $defaults, is_array( $saved ) ? $saved : array() ), false );
	}

	public static function sanitizza_stile( $style, $overrides_only = true ) {
		$style = is_array( $style ) ? $style : array();
		$clean = array();
		foreach ( array( 'identity_name' => 120, 'identity_detail' => 180, 'signature' => 240 ) as $key => $limit ) {
			$value = self::pulisci_riga( $style[ $key ] ?? '', $limit );
			if ( ! $overrides_only || '' !== $value ) $clean[ $key ] = $value;
		}
		$email = sanitize_email( $style['contact_email'] ?? '' );
		if ( ! $overrides_only || $email ) $clean['contact_email'] = $email;
		$sender = trim( (string) ( $style['sender_email'] ?? '' ) );
		if ( is_email( $sender ) ) $clean['sender_email'] = sanitize_email( $sender );
		foreach ( array( 'logo_url', 'banner_url' ) as $key ) {
			$url = esc_url_raw( (string) ( $style[ $key ] ?? '' ), array( 'https' ) );
			if ( ! $overrides_only || $url ) $clean[ $key ] = $url;
		}
		foreach ( array( 'primary_color', 'secondary_color' ) as $key ) {
			$color = sanitize_hex_color( $style[ $key ] ?? '' );
			if ( ! $overrides_only || $color ) $clean[ $key ] = $color;
		}
		if ( array_key_exists( 'logo_enabled', $style ) || ! $overrides_only ) $clean['logo_enabled'] = ! empty( $style['logo_enabled'] );
		return $clean;
	}

	/** I controlli assenti nel modulo aperto conservano l'impostazione esplicita del logo. */
	public static function logo_override( array $style, $mode, $previous = array() ) {
		if ( 'SHOW' === $mode || 'HIDE' === $mode ) $style['logo_enabled'] = 'SHOW' === $mode;
		elseif ( 'INHERIT' === $mode ) unset( $style['logo_enabled'] );
		elseif ( is_array( $previous ) && array_key_exists( 'logo_enabled', $previous ) ) $style['logo_enabled'] = ! empty( $previous['logo_enabled'] );
		return $style;
	}

	public static function stile_risolto( $event_id ) {
		$event_id = absint( $event_id );
		$group_id = $event_id ? absint( get_post_meta( $event_id, '_mi_activity_id', true ) ) : 0;
		$group = $group_id ? self::sanitizza_stile( get_post_meta( $group_id, '_mi_email_style', true ) ) : array();
		foreach ( array( 'primary_color', 'secondary_color' ) as $color ) {
			$fallback = sanitize_hex_color( get_post_meta( $group_id, '_mi_' . $color, true ) );
			if ( ! isset( $group[$color] ) && $fallback ) $group[$color] = $fallback;
		}
		$event = $event_id ? self::sanitizza_stile( get_post_meta( $event_id, '_mi_email_style', true ) ) : array();
		// L’indirizzo per gli iscritti appartiene al gruppo e non può essere sostituito dal gestore del singolo evento.
		unset( $event['contact_email'], $event['sender_email'] );
		$style = array_merge( self::stile_default(), $group, $event );
		// Contatti e Reply-To seguono la stessa regola delle notifiche agli organizzatori.
		$style['contact_email'] = MI_Spedizione_Email::destinatario_evento( $event_id );
		$group_logo_id = $group_id ? get_post_thumbnail_id( $group_id ) : 0;
		$group_cover_id = $group_id ? absint( get_post_meta( $group_id, '_mi_group_cover_image_id', true ) ) : 0;
		$event_image = $event_id ? (string) get_the_post_thumbnail_url( $event_id, 'medium_large' ) : '';
		$group_banner = $group_cover_id ? (string) wp_get_attachment_image_url( $group_cover_id, 'medium_large' ) : (string) get_post_meta( $group_id, '_mi_group_cover_image_url', true );
		$group_logo = $group_logo_id ? (string) wp_get_attachment_image_url( $group_logo_id, 'medium' ) : (string) get_post_meta( $group_id, '_mi_group_logo_url', true );
		if ( empty( $event['logo_url'] ) && empty( $group['logo_url'] ) && $group_logo ) $style['logo_url'] = esc_url_raw( $group_logo, array( 'https' ) );
		if ( $group_logo && ! array_key_exists( 'logo_enabled', $event ) && ! array_key_exists( 'logo_enabled', $group ) ) $style['logo_enabled'] = true;
		if ( empty( $style['logo_enabled'] ) ) $style['logo_url'] = '';
		// Un override esplicito resta possibile; altrimenti l'immagine evento è automatica.
		if ( empty( $event['banner_url'] ) ) $style['banner_url'] = $event_image ?: ( ! empty( $group['banner_url'] ) ? $group['banner_url'] : ( $group_banner ?: $style['banner_url'] ) );
		$style['banner_url'] = self::optimized_banner_url( $style['banner_url'] ?? '' );
		$style['source'] = ( $event || $event_image ) ? 'event' : ( ( $group || $group_logo || $group_banner ) ? 'group' : 'default' );
		$style['group_id'] = $group_id;
		return $style;
	}
	/** Crea una copia per email senza modificare l'immagine originale. */
	public static function optimized_banner_url( $url ) {
		$url = esc_url_raw( (string) $url, array( 'https' ) );
		if ( ! $url || preg_match( '/\.svg(?:\?|$)/i', $url ) || ! function_exists( 'wp_get_image_editor' ) || ! function_exists( 'wp_upload_dir' ) ) return $url;
		static $resolved = array();
		if ( isset( $resolved[ $url ] ) ) return $resolved[ $url ];
		$source = '';
		$temporary = '';
		$attachment = function_exists( 'attachment_url_to_postid' ) ? attachment_url_to_postid( $url ) : 0;
		if ( ! $attachment && function_exists( 'attachment_url_to_postid' ) ) $attachment = attachment_url_to_postid( preg_replace( '/-\d+x\d+(?=\.(?:jpe?g|png|webp)(?:\?|$))/i', '', $url ) );
		if ( $attachment ) $source = (string) get_attached_file( $attachment );
		$key = 'mi_email_banner_' . hash( 'sha256', 'v1|' . $url . ( $source && is_file( $source ) ? '|' . filemtime( $source ) . '|' . filesize( $source ) : '' ) );
		$cached = get_transient( $key );
		if ( is_array( $cached ) && ( empty( $cached['file'] ) || is_file( $cached['file'] ) ) ) return $resolved[ $url ] = $cached['url'];
		try {
			if ( ! $source || ! is_file( $source ) ) {
				if ( ! function_exists( 'wp_safe_remote_get' ) || ! function_exists( 'wp_tempnam' ) ) return $resolved[ $url ] = $url;
				$response = wp_safe_remote_get( $url, array( 'timeout' => 8, 'redirection' => 3, 'limit_response_size' => 8 * 1024 * 1024 + 1 ) );
				if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
					set_transient( $key, array( 'url' => $url ), 5 * MINUTE_IN_SECONDS );
					return $resolved[ $url ] = $url;
				}
				$body = wp_remote_retrieve_body( $response );
				if ( ! $body || strlen( $body ) > 8 * 1024 * 1024 ) return $resolved[ $url ] = $url;
				$temporary = wp_tempnam( 'mi-email-banner' );
				if ( ! $temporary || false === file_put_contents( $temporary, $body ) ) return $resolved[ $url ] = $url;
				$source = $temporary;
			}
			$info = wp_getimagesize( $source );
			$mime = $info['mime'] ?? '';
			if ( ! in_array( $mime, array( 'image/jpeg', 'image/png', 'image/webp' ), true ) || $info[0] * $info[1] > 40000000 ) return $resolved[ $url ] = $url;
			if ( filesize( $source ) <= 180 * 1024 && $info[0] <= 960 && $info[1] <= 640 ) {
				set_transient( $key, array( 'url' => $url ), WEEK_IN_SECONDS );
				return $resolved[ $url ] = $url;
			}
			$editor = wp_get_image_editor( $source );
			if ( is_wp_error( $editor ) ) return $resolved[ $url ] = $url;
			$uploads = wp_upload_dir();
			$directory = trailingslashit( $uploads['basedir'] ) . 'mi-email-banners';
			if ( ! empty( $uploads['error'] ) || ! wp_mkdir_p( $directory ) ) return $resolved[ $url ] = $url;
			$extension = array( 'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp' )[ $mime ];
			$filename = substr( hash( 'sha256', $key ), 0, 32 ) . '.' . $extension;
			$editor->set_quality( 78 );
			if ( ( $info[0] > 960 || $info[1] > 640 ) && is_wp_error( $editor->resize( 960, 640, false ) ) ) return $resolved[ $url ] = $url;
			$saved = $editor->save( $directory . '/' . $filename, $mime );
			if ( is_wp_error( $saved ) ) return $resolved[ $url ] = $url;
			if ( filesize( $saved['path'] ) > 200 * 1024 ) {
				$editor->set_quality( 65 );
				$size = $editor->get_size();
				if ( $size['width'] > 600 || $size['height'] > 400 ) $editor->resize( 600, 400, false );
				$smaller = $editor->save( $directory . '/' . $filename, $mime );
				if ( ! is_wp_error( $smaller ) ) $saved = $smaller;
			}
			$optimized = trailingslashit( $uploads['baseurl'] ) . 'mi-email-banners/' . $filename;
			if ( filesize( $saved['path'] ) >= filesize( $source ) ) $optimized = $url;
			set_transient( $key, array( 'url' => $optimized, 'file' => $optimized === $url ? '' : $saved['path'] ), WEEK_IN_SECONDS );
			return $resolved[ $url ] = $optimized;
		} catch ( Throwable $error ) { return $resolved[ $url ] = $url; }
		finally { if ( $temporary && is_file( $temporary ) ) wp_delete_file( $temporary ); }
	}

	public static function avvia() {
		add_action( 'add_meta_boxes', array( __CLASS__, 'aggiungi_riquadro' ) );
		add_action( 'save_post_' . MI_Event_Post_Type::EVENT_TYPE, array( __CLASS__, 'salva' ), 20, 2 );
		add_action( 'admin_notices', array( __CLASS__, 'mostra_avviso' ) );
	}

	public static function segnaposto_ammessi() {
		return array(
			'{{evento.titolo}}',
			'{{evento.data}}',
			'{{evento.luogo}}',
			'{{attivita.nome}}',
			'{{ordine.codice}}',
			'{{ordine.stato}}',
			'{{ordine.partecipanti}}',
			'{{ordine.riepilogo}}',
			'{{ordine.riepilogo_economico}}',
			'{{ordine.totale}}',
			'{{sottoscrittore.nome_completo}}',
			'{{sottoscrittore.nome}}',
			'{{pagamento.importo_dovuto}}',
			'{{pagamento.saldo}}',
			'{{pagamento.riepilogo}}',
			'{{pagamento.scelta}}',
			'{{pagamento.metodi}}',
			'{{pagamento.istruzioni}}',
			'{{pagamento.scadenza}}',
			'{{pagamento.causale}}',
			'{{pagamento.link_carta}}',
			'{{legale.privacy_url}}',
		);
	}

	public static function aggiungi_riquadro() {
		add_meta_box( 'mi_modello_email', 'Email di conferma — anteprima', array( __CLASS__, 'mostra_riquadro' ), MI_Event_Post_Type::EVENT_TYPE, 'normal', 'default' );
	}

	public static function impostazioni( $event_id ) {
		$legacy_html = '<p style="margin:0 0 16px;">Buongiorno {{sottoscrittore.nome_completo}}.</p><p style="margin:0 0 20px;">L’iscrizione a <strong>{{evento.titolo}}</strong> è stata registrata.</p><p style="margin:0 0 20px;"><strong>Quando:</strong> {{evento.data}}<br><strong>Dove:</strong> {{evento.luogo}}<br><strong>Stato:</strong> {{ordine.stato}}<br><strong>Partecipazione:</strong> {{ordine.riepilogo}}</p><p style="margin:0 0 20px;"><strong>Situazione economica:</strong><br>{{ordine.riepilogo_economico}}</p><p style="margin:0 0 20px;"><strong>Indicazioni per il pagamento:</strong><br>{{pagamento.istruzioni}}<br><strong>Scadenza:</strong> {{pagamento.scadenza}}<br><strong>Causale:</strong> {{pagamento.causale}}</p>';
		$legacy_text = "Buongiorno {{sottoscrittore.nome_completo}}.\n\nL’iscrizione a {{evento.titolo}} è stata registrata.\n\nQuando: {{evento.data}}\nDove: {{evento.luogo}}\nStato: {{ordine.stato}}\nPartecipazione: {{ordine.riepilogo}}\n\nSituazione economica: {{ordine.riepilogo_economico}}\nIndicazioni per il pagamento: {{pagamento.istruzioni}}\nScadenza: {{pagamento.scadenza}}\nCausale: {{pagamento.causale}}";
		$defaults = array(
			'enabled'   => '1',
			'sender_name' => self::NOME_SEGRETERIA,
			'reply_to'    => self::EMAIL_SEGRETERIA,
			'internal_recipients' => array(),
			'subject'   => 'Iscrizione confermata — {{evento.titolo}}',
			'preheader' => 'La sua iscrizione è stata registrata. Qui trova quota, scadenze e modalità di pagamento.',
			'html'      => '<p style="margin:0 0 16px;">Buongiorno {{sottoscrittore.nome}},</p><p style="margin:0 0 20px;">la sua iscrizione al <strong>{{evento.titolo}}</strong> è stata registrata. Siamo felici che abbia scelto di partecipare.</p><p style="margin:0 0 20px;"><strong>Quando:</strong> {{evento.data}}<br><strong>Destinazione:</strong> {{evento.luogo}}</p><p style="margin:0 0 20px;">{{pagamento.riepilogo}}</p><p style="margin:0 0 20px;">{{pagamento.scelta}}</p><p style="margin:0 0 20px;">{{pagamento.istruzioni}}</p><p style="margin:0 0 20px;"><strong>Scadenze:</strong> {{pagamento.scadenza}}<br><strong>Causale:</strong> {{pagamento.causale}}</p><p style="margin:0 0 20px;"><a href="{{pagamento.link_carta}}" style="color:#294c6a;text-decoration:underline;">Paga con carta su Banca Profilo</a></p><p style="margin:0 0 20px;">Per consultare i dettagli dell’iniziativa, usi il collegamento alla pagina dell’evento qui sotto.</p><p style="margin:0 0 20px;">Se i suoi programmi dovessero cambiare, può annullare la sua iscrizione usando il collegamento qui sotto.</p><p style="margin:0 0 20px;">Le consigliamo di conservare questa email per ritrovare facilmente i collegamenti.</p>',
			'text'      => "Buongiorno {{sottoscrittore.nome}},\n\nla sua iscrizione al {{evento.titolo}} è stata registrata. Siamo felici che abbia scelto di partecipare.\n\nQuando: {{evento.data}}\nDestinazione: {{evento.luogo}}\n\n{{pagamento.riepilogo}}\n\n{{pagamento.scelta}}\n\n{{pagamento.istruzioni}}\n\nScadenze: {{pagamento.scadenza}}\nCausale: {{pagamento.causale}}\n\nPaga con carta su Banca Profilo: {{pagamento.link_carta}}\n\nPer consultare i dettagli dell’iniziativa: Visita la pagina dell’evento.\n\nSe i suoi programmi dovessero cambiare, può annullare la sua iscrizione.\n\nLe consigliamo di conservare questa email per ritrovare facilmente i collegamenti.",
			'footer'    => 'A presto,',
		);
		$saved = get_post_meta( $event_id, '_mi_email_template', true );
		if ( is_array( $saved ) ) {
			$uses_standard = false;
			if ( isset( $saved['html'] ) && $legacy_html === $saved['html'] ) { $saved['html'] = $defaults['html']; $uses_standard = true; }
			if ( isset( $saved['text'] ) && $legacy_text === $saved['text'] ) { $saved['text'] = $defaults['text']; $uses_standard = true; }
			if ( $uses_standard && empty( $saved['footer'] ) ) $saved['footer'] = $defaults['footer'];
		}
		$settings = self::aggiorna_segnaposto( array_merge( $defaults, is_array( $saved ) ? $saved : array() ) );
		if ( empty( $settings['sender_name'] ) ) $settings['sender_name'] = self::NOME_SEGRETERIA;
		if ( empty( $settings['reply_to'] ) || 'wordpress@parrocchiasanteugenio.it' === strtolower( $settings['reply_to'] ) ) $settings['reply_to'] = self::EMAIL_SEGRETERIA;
		$settings = self::ripara_modello_testuale( $settings );
		foreach ( array( 'subject', 'preheader', 'html', 'text', 'footer' ) as $field ) $settings[$field] = self::uniforma_testo_comunicazione( $settings[$field], 'html' === $field );
		$settings['html'] = self::rimuovi_frase_riferimenti( $settings['html'], true );
		$settings['text'] = self::rimuovi_frase_riferimenti( $settings['text'] );
		$settings['html'] = self::uniforma_grafica_corpo( $settings['html'] );
		return $settings;
	}

	/** Elimina solo la vecchia frase standard, conservando eventuali riferimenti personalizzati. */
	private static function rimuovi_frase_riferimenti( $text, $html = false ) {
		$is_standard = static function ( $line ) {
			$line = trim( preg_replace( '/\s+/u', ' ', html_entity_decode( strip_tags( $line ), ENT_QUOTES, 'UTF-8' ) ) );
			return in_array( $line, array(
				'Riferimenti dell’iscrizione: questa email contiene i riferimenti utili per l’iscrizione.',
				'Riferimenti dell’iscrizione: contiene i riferimenti utili per l’iscrizione.',
				'Conserva questa email: contiene i riferimenti utili per la tua iscrizione.',
				'Conserva questa email: contiene i riferimenti utili per l’iscrizione.',
			), true );
		};
		if ( $html ) return preg_replace_callback( '#<p\b[^>]*>.*?</p>#is', static function ( $match ) use ( $is_standard ) { return $is_standard( $match[0] ) ? '' : $match[0]; }, $text );
		return trim( implode( "\n", array_filter( explode( "\n", $text ), static function ( $line ) use ( $is_standard ) { return ! $is_standard( $line ); } ) ) );
	}

	/** Uniforma la grafica dei modelli senza modificare il testo personalizzato. */

	/** Aggiorna soltanto formulazioni standard note, lasciando intatti markup e URL personalizzati. */
	public static function uniforma_testo_comunicazione( $text, $html = false ) {
		$replace = static function ( $part ) {
			$part = strtr( $part, array(
				'Ti ricordiamo che per la tua iscrizione' => 'Per l’iscrizione',
				'Se i tuoi programmi sono cambiati, puoi aggiornare la tua partecipazione.' => 'In caso di variazioni è possibile aggiornare la partecipazione.',
				'Conserva questa email:' => 'Riferimenti dell’iscrizione:',
				'i posti disponibili per l’iniziativa stanno per esaurirsi.' => 'I posti disponibili per l’iniziativa stanno per esaurirsi.',
				'chiediamo cortesemente di **annullare la relativa iscrizione**' => 'si chiede cortesemente di **annullare la relativa iscrizione**',
				'Potremo così offrire il posto a chi è in lista d’attesa.' => 'Sarà così possibile offrire il posto a chi è in lista d’attesa.',
			) );
			$part = strtr( $part, array(
				'La tua iscrizione' => 'L’iscrizione',
				'la tua iscrizione' => 'l’iscrizione',
				'la tua richiesta' => 'la richiesta',
				'la tua prenotazione' => 'la prenotazione',
				'alla tua prenotazione' => 'alla prenotazione',
				'la tua partecipazione' => 'la partecipazione',
				'per la tua partecipazione' => 'per la partecipazione',
				'con la tua richiesta' => 'con la richiesta',
				'Qui trovi il riepilogo' => 'Di seguito il riepilogo',
				'per la tua iscrizione' => 'per l’iscrizione',
				'Conserva questa email: contiene' => 'Riferimenti dell’iscrizione: questa email contiene',
				'Per ora non devi pagare né fare altro.' => 'Al momento non sono richiesti pagamenti né altre azioni.',
				'Per ora non devi fare altro.' => 'Al momento non sono richieste altre azioni.',
				'Per ora non devi fare nulla.' => 'Al momento non sono richieste azioni.',
				'riceverai un’altra email' => 'sarà inviata un’altra email',
				'Li abbiamo riservati per te fino a ' => 'Li abbiamo riservati fino alla seguente data: ',
				'Apri il collegamento e scegli' => 'Basta aprire il collegamento e scegliere',
				'Se non rispondi entro il termine' => 'Se non si risponde entro il termine',
				'Non effettuare pagamenti prima di aver accettato.' => 'Il pagamento potrà essere effettuato soltanto dopo l’accettazione.',
				'Accetta o rinuncia entro ' => 'Accettazione o rinuncia entro ',
				'Rispondi alla proposta' => 'Rispondi alla proposta',
				'Scegli chi partecipa oppure attendi due posti insieme entro ' => 'Scelta del partecipante o attesa di due posti insieme entro ',
				'si è liberato 1 dei 2 posti che hai richiesto.' => 'si è liberato 1 dei 2 posti richiesti.',
				'Se vuoi accettare il posto, scegli chi parteciperà.' => 'Per accettare il posto è necessario scegliere chi parteciperà.',
				'Se preferite partecipare insieme, scegli di attendere due posti. Entrambi resterete in lista' => 'Per partecipare insieme è possibile scegliere di attendere due posti. Entrambe le persone resteranno in lista',
				'Accetta 1 posto e scegli chi partecipa' => 'Accettazione di 1 posto e scelta del partecipante',
				'Attendi 2 posti insieme' => 'Attesa di 2 posti insieme',
				'Ti ricordiamo che l’evento si avvicina. Leggi con attenzione le indicazioni aggiornate qui sotto e contatta l’organizzazione se hai domande.' => 'L’evento si avvicina. Si raccomanda di leggere con attenzione le indicazioni aggiornate riportate di seguito. Per chiarimenti è possibile contattare l’organizzazione.',
				'Ti ricordiamo che per l’iscrizione' => 'Per l’iscrizione',
				'Ti chiediamo di effettuare il pagamento' => 'Il pagamento deve essere effettuato',
				'usa il collegamento personale qui sotto' => 'è possibile utilizzare il collegamento personale riportato di seguito',
				'Se i tuoi programmi sono cambiati, puoi aggiornare la partecipazione.' => 'In caso di variazioni è possibile aggiornare la partecipazione.',
				'ti informiamo che ' => 'Si comunica che ',
				'Ti informiamo che ' => 'Si comunica che ',
				'Ti confermiamo che ' => 'Si conferma che ',
				'La segreteria ti contatterà separatamente se sono necessari rimborsi o altri adempimenti.' => 'Se saranno necessari rimborsi o altri adempimenti, seguirà una comunicazione separata della segreteria.',
				'Per maggiori ragguagli, scrivi a' => 'Per maggiori informazioni, scrivere a',
				'Se desideri chiarimenti, puoi contattare la segreteria scrivendo a' => 'Per chiarimenti è possibile contattare la segreteria scrivendo a',
				'Controlla l’importo e la scadenza.' => 'Importo e scadenza del pagamento.',
				'Congratulazioni! Il tuo evento è stato pubblicato.' => 'L’evento è stato pubblicato.',
				'Apri prenotazione' => 'Dettagli della prenotazione',
				'Apri elenco iscritti' => 'Elenco iscritti',
				'Apri l’evento' => 'Pagina dell’evento',
				'Gestisci iscrizioni' => 'Gestione iscrizioni',
				'Contatta l’organizzazione' => 'Da verificare con l’organizzazione',
				'Per domande o variazioni, rispondi direttamente a questa email.' => 'È possibile rispondere direttamente a questa email.',
				'Annulla la tua iscrizione' => 'Annullamento dell’iscrizione',
				'Annulla l’iscrizione di ' => 'Annullamento dell’iscrizione di ',
				'puoi provare la conferma di cancellazione.' => 'è possibile provare la conferma di cancellazione.',
				'Controlla stato e saldo' => 'Stato e saldo',
				'Se il pulsante non funziona, apri:' => 'Se il pulsante non funziona, è possibile utilizzare questo collegamento:',
				'Ciao {{sottoscrittore.nome_completo}},' => 'Buongiorno {{sottoscrittore.nome_completo}}.',
				'Gentile {{sottoscrittore.nome_completo}},' => 'Buongiorno {{sottoscrittore.nome_completo}}.',
				'Ciao {{sottoscrittore.nome}},' => 'Buongiorno {{sottoscrittore.nome_completo}}.',
				'Gentile {{sottoscrittore.nome}},' => 'Buongiorno {{sottoscrittore.nome_completo}}.',
			) );
			return $part;
		};
		if ( ! $html ) return $replace( (string) $text );
		$parts = preg_split( '/(<[^>]*>)/s', (string) $text, -1, PREG_SPLIT_DELIM_CAPTURE );
		foreach ( $parts as $index => $part ) if ( 0 === $index % 2 ) $parts[$index] = $replace( $part );
		return implode( '', $parts );
	}

	private static function uniforma_grafica_corpo( $html ) {
		$html = (string) $html;
		$etichette = 'Quando:|Dove:|Codice iscrizione:|Stato:|Partecipazione:';
		$html = (string) preg_replace( '#(?<!<strong>)(' . $etichette . ')(?!</strong>)#u', '<strong>$1</strong>', $html );
		return (string) preg_replace_callback( '#<p\b([^>]*)>(.*?)</p>#is', static function ( $match ) {
			$attributes = $match[1];
			$margin = false !== stripos( $match[2], 'Riferimenti dell’iscrizione:' ) || false !== stripos( $match[2], 'Conserva questa email:' ) ? '24px 0 0' : '0 0 16px';
			if ( preg_match( '/\bstyle=([\'\"])(.*?)\1/is', $attributes ) ) {
				$attributes = (string) preg_replace_callback( '/\bstyle=([\'\"])(.*?)\1/is', static function ( $style ) use ( $margin ) {
					$declarations = preg_match( '/(?:^|;)\s*margin\s*:/i', $style[2] )
						? preg_replace( '/(?:^|;)\s*margin\s*:[^;]*/i', ';margin:' . $margin, $style[2], 1 )
						: rtrim( $style[2], '; ' ) . ';margin:' . $margin . ';';
					return 'style=' . $style[1] . ltrim( $declarations, '; ' ) . $style[1];
				}, $attributes, 1 );
			} else {
				$attributes .= ' style="margin:' . $margin . ';"';
			}
			return '<p' . $attributes . '>' . $match[2] . '</p>';
		}, $html );
	}

	private static function aggiorna_segnaposto( $settings ) {
		foreach ( $settings as $key => $value ) {
			if ( is_string( $value ) ) $settings[ $key ] = str_replace( array( '{{referente.nome_completo}}', '{{iscrivente.nome_completo}}' ), '{{sottoscrittore.nome_completo}}', $value );
		}
		return $settings;
	}

	public static function mostra_riquadro( $post ) {
		$settings = self::impostazioni( $post->ID );
		$email_style = self::sanitizza_stile( get_post_meta( $post->ID, '_mi_email_style', true ) );
		$resolved_style = self::stile_risolto( $post->ID );
		$identity_override = ! empty( array_intersect_key( $email_style, array_flip( array( 'identity_name', 'identity_detail', 'contact_email', 'signature' ) ) ) );
		$color_override = ! empty( array_intersect_key( $email_style, array_flip( array( 'primary_color', 'secondary_color' ) ) ) );
		wp_nonce_field( 'mi_salva_modello_email', 'mi_modello_email_nonce' );
		$example = array(
			'{{evento.titolo}}'           => $post->post_title ?: 'Evento dimostrativo',
			'{{evento.data}}'             => '12 settembre 2026, ore 09:30',
			'{{evento.luogo}}'            => 'Oratorio parrocchiale',
			'{{attivita.nome}}'           => 'Attività dimostrativa',
			'{{ordine.codice}}'           => 'MI-ESEMPIO-0001',
			'{{ordine.stato}}'            => 'Confermata',
			'{{ordine.partecipanti}}'     => '2',
			'{{ordine.riepilogo}}'        => '2 × Quota ordinaria',
			'{{ordine.riepilogo_economico}}' => 'Totale: 40,00 € · Importo da versare: 20,00 € · Saldo: 20,00 €',
			'{{ordine.totale}}'           => '40,00 €',
			'{{sottoscrittore.nome_completo}}' => 'Persona Esempio',
			'{{sottoscrittore.nome}}' => 'Persona',
			'{{pagamento.importo_dovuto}}' => '20,00 €',
			'{{pagamento.saldo}}'         => '20,00 €',
			'{{pagamento.riepilogo}}'     => 'Quota totale: 40,00 €. Caparra da versare: 20,00 €. Saldo successivo: 20,00 €.',
			'{{pagamento.scelta}}'        => 'Ha scelto di versare subito la caparra.',
			'{{pagamento.metodi}}'        => 'Bonifico',
			'{{pagamento.istruzioni}}'    => 'Bonifico: inserire IBAN e intestatario configurati per l’evento.',
			'{{pagamento.scadenza}}'      => '5 settembre 2026, ore 23:59',
			'{{pagamento.causale}}'       => 'MI-ESEMPIO-0001',
			'{{pagamento.link_carta}}'    => 'https://example.invalid/pagamento',
			'{{legale.privacy_url}}'      => 'https://example.invalid/privacy',
		);
		$synthetic_snapshot = self::crea_istantanea( $post->ID, $example );
		?>
		<h3>Aspetto email</h3>
		<label>Logo nelle email<select name="mi_email_event_logo_mode"><option value="INHERIT" <?php selected( ! array_key_exists( 'logo_enabled', $email_style ) , true ); ?>>Automatico / eredita</option><option value="SHOW" <?php selected( array_key_exists( 'logo_enabled', $email_style ) && ! empty( $email_style['logo_enabled'] ) , true ); ?>>Mostra</option><option value="HIDE" <?php selected( array_key_exists( 'logo_enabled', $email_style ) && empty( $email_style['logo_enabled'] ) , true ); ?>>Nascondi</option></select></label>
		<p><strong><?php echo $email_style ? 'Override evento attivi' : 'Usa lo stile ereditato'; ?></strong> · <?php echo esc_html( 'group' === $resolved_style['source'] ? 'Gruppo: ' . get_the_title( $resolved_style['group_id'] ) : ( 'event' === $resolved_style['source'] ? 'Evento' : 'Default parrocchia' ) ); ?></p>
		<p class="description"><?php echo get_post_thumbnail_id( $post->ID ) ? 'Banner email: immagine dell’evento.' : 'Banner email: gruppo/default, salvo override esplicito.'; ?></p>
		<p><label><input type="checkbox" name="mi_email_event_identity_enabled" value="1" <?php checked( $identity_override ); ?>> Personalizza identità e firma</label></p>
		<div class="mi-admin-grid"><p><label>Nome visualizzato<input class="widefat" name="mi_email_event_identity_name" maxlength="120" value="<?php echo esc_attr( $email_style['identity_name'] ?? '' ); ?>"></label></p><p><label>Dettaglio istituzionale<input class="widefat" name="mi_email_event_identity_detail" maxlength="180" value="<?php echo esc_attr( $email_style['identity_detail'] ?? '' ); ?>"></label></p><p><label>Contatto del gruppo<input class="widefat" type="email" readonly value="<?php echo esc_attr( $resolved_style['contact_email'] ); ?>"></label></p><p><label>Firma<input class="widefat" name="mi_email_event_signature" maxlength="240" value="<?php echo esc_attr( $email_style['signature'] ?? '' ); ?>"></label></p></div>
		<p><label><input type="checkbox" name="mi_email_event_colors_enabled" value="1" <?php checked( $color_override ); ?>> Personalizza colori</label></p>
		<div class="mi-admin-grid"><p><label>Colore principale<input type="color" name="mi_email_event_primary" value="<?php echo esc_attr( $email_style['primary_color'] ?? $resolved_style['primary_color'] ); ?>"></label></p><p><label>Colore CTA<input type="color" name="mi_email_event_secondary" value="<?php echo esc_attr( $email_style['secondary_color'] ?? $resolved_style['secondary_color'] ); ?>"></label></p></div>
		<p><label><input type="checkbox" name="mi_email_event_banner_enabled" value="1" <?php checked( ! empty( $email_style['banner_url'] ) ); ?>> Sostituisci solo il banner</label><br><input class="widefat" type="url" name="mi_email_event_banner" value="<?php echo esc_attr( $email_style['banner_url'] ?? '' ); ?>" placeholder="https://…"></p><hr>
		<p><label><input type="checkbox" name="mi_email_enabled" value="1" <?php checked( '1', $settings['enabled'] ); ?>> Modello attivo per l’email di conferma</label></p>
		<div class="mi-admin-grid">
		<p><label for="mi_email_sender_name"><strong>Nome visualizzato del mittente</strong></label><br><input class="widefat" id="mi_email_sender_name" readonly maxlength="120" value="<?php echo esc_attr( $resolved_style['identity_name'] ); ?>"></p>
		<p><label for="mi_email_reply_to"><strong>Indirizzo per le risposte</strong></label><br><input class="widefat" id="mi_email_reply_to" readonly type="email" value="<?php echo esc_attr( $resolved_style['contact_email'] ); ?>"></p>
		</div>
		<p><label for="mi_email_internal_recipients"><strong>Indirizzi interni per le email di prova</strong></label><br><textarea class="widefat" id="mi_email_internal_recipients" name="mi_email_internal_recipients" rows="2" placeholder="Un indirizzo per riga, massimo 10"><?php echo esc_textarea( implode( "\n", (array) $settings['internal_recipients'] ) ); ?></textarea></p>
		<p class="description">Sono gli indirizzi interni riservati alle prove. In modalità Anteprima nessuna email viene inviata; gli indirizzi vengono soltanto validati e conservati nella configurazione riservata.</p>
		<p><label for="mi_email_subject"><strong>Oggetto</strong></label><br><input class="widefat" id="mi_email_subject" name="mi_email_subject" maxlength="180" value="<?php echo esc_attr( $settings['subject'] ); ?>"></p>
		<p><label for="mi_email_preheader"><strong>Preheader</strong></label><br><input class="widefat" id="mi_email_preheader" name="mi_email_preheader" maxlength="240" value="<?php echo esc_attr( $settings['preheader'] ); ?>"></p>
		<p><label for="mi_email_html"><strong>Corpo HTML</strong></label><br><textarea class="widefat" id="mi_email_html" name="mi_email_html" rows="8"><?php echo esc_textarea( $settings['html'] ); ?></textarea></p>
		<p><label for="mi_email_text"><strong>Testo semplice</strong></label><br><textarea class="widefat" id="mi_email_text" name="mi_email_text" rows="7"><?php echo esc_textarea( $settings['text'] ); ?></textarea></p>
		<p><label for="mi_email_footer"><strong>Footer</strong></label><br><textarea class="widefat" id="mi_email_footer" name="mi_email_footer" rows="3"><?php echo esc_textarea( $settings['footer'] ); ?></textarea></p>
		<p class="description"><strong>Segnaposto ammessi:</strong> <?php echo implode( ', ', array_map( static function ( $placeholder ) { return '<code>' . esc_html( $placeholder ) . '</code>'; }, self::segnaposto_ammessi() ) ); ?>.</p>
		<div class="mi-field-preview" data-mi-email-preview data-mi-email-values="<?php echo esc_attr( wp_json_encode( $example ) ); ?>"><strong>Anteprima con dati sintetici</strong><p><strong data-mi-email-preview-subject><?php echo esc_html( self::renderizza( $settings['subject'], $example ) ); ?></strong></p><p data-mi-email-preview-preheader><?php echo esc_html( self::renderizza( $settings['preheader'], $example ) ); ?></p><div><?php echo self::sanitizza_html_email( self::componi_html( $synthetic_snapshot ) ); ?></div><h4>Testo semplice</h4><pre data-mi-email-preview-text style="white-space:pre-wrap"><?php echo esc_html( self::renderizza( $settings['text'], $example ) ); ?></pre><hr><p data-mi-email-preview-footer><?php echo nl2br( esc_html( self::renderizza( $settings['footer'], $example ) ) ); ?></p><p class="notice-inline notice-error" data-mi-email-placeholder-error hidden></p></div>
		<p class="description">Questa schermata non invia email e usa esclusivamente dati di esempio.</p>
		<?php
	}

	public static function crea_istantanea( $event_id, $values ) {
		$settings = self::impostazioni( $event_id );
		$free = ! empty( $values['_payment_required'] ) ? false : (
			array_key_exists( '_payment_expected', $values )
				? empty( $values['_payment_expected'] )
				: in_array( strtoupper( (string) get_post_meta( $event_id, '_mi_pricing_mode', true ) ), array( 'NONE', 'ZERO' ), true )
		);
		if ( $free ) {
			$settings['html'] = self::rimuovi_riferimenti_pagamento_gratuito( $settings['html'], true );
			$settings['text'] = self::rimuovi_riferimenti_pagamento_gratuito( $settings['text'] );
		}
		if ( empty( $values['{{pagamento.link_carta}}'] ) ) {
			$settings['html'] = (string) preg_replace( '#<p\b[^>]*>\s*<a\s+href="\{\{pagamento\.link_carta\}\}"[^>]*>Paga con carta su (?:Banca Profilo|Tinaba)</a>\s*</p>#iu', '', $settings['html'] );
			$settings['text'] = (string) preg_replace( '/^Paga con carta su (?:Banca Profilo|Tinaba):[\t ]*\{\{pagamento\.link_carta\}\}[\t ]*(?:\r?\n)?/imu', '', $settings['text'] );
		}
		$confirmed = 'Confermata' === ( $values['{{ordine.stato}}'] ?? '' );
		$pending_payment = 'Da pagare' === ( $values['{{ordine.stato}}'] ?? '' );
		if ( $pending_payment && 'Iscrizione confermata — {{evento.titolo}}' === $settings['subject'] ) {
			$settings['subject'] = 'DEPOSIT_BALANCE' === ( $values['_economic_mode'] ?? '' )
				? 'Caparra da versare — {{evento.titolo}}'
				: 'Quota da versare — {{evento.titolo}}';
			$settings['html'] = str_replace(
				'L’iscrizione a <strong>{{evento.titolo}}</strong> è stata registrata.',
				'L’iscrizione a <strong>{{evento.titolo}}</strong> è stata registrata. Il posto sarà confermato dopo il versamento richiesto.',
				$settings['html']
			);
			$settings['text'] = str_replace(
				'L’iscrizione a {{evento.titolo}} è stata registrata.',
				'L’iscrizione a {{evento.titolo}} è stata registrata. Il posto sarà confermato dopo il versamento richiesto.',
				$settings['text']
			);
		}
		$participation = trim( (string) ( $values['{{ordine.riepilogo}}'] ?? '' ) );
		$hide_participation = in_array( $participation, array( '', 'Iscrizione', '1 partecipante' ), true );
		$place = trim( (string) ( $values['{{evento.luogo}}'] ?? '' ) );
		$title = trim( (string) ( $values['{{evento.titolo}}'] ?? '' ) );
		$hide_place = '' === $place || 'Da definire' === $place || 0 === strcasecmp( $title, $place )
			|| preg_match( '/^(?:viaggio|gita|visita|pellegrinaggio)\s+(?:a|ad|al|alla|in)\s+' . preg_quote( $place, '/' ) . '$/iu', $title );
		foreach ( array(
			'Stato' => array( $confirmed || $pending_payment, '{{ordine.stato}}' ),
			'Partecipazione' => array( $hide_participation, '{{ordine.riepilogo}}' ),
			'Dove' => array( $hide_place, '{{evento.luogo}}' ),
		) as $label => list( $hide, $placeholder ) ) {
			if ( ! $hide ) continue;
			$settings['html'] = preg_replace( '~<br\s*/?>\s*(?:<strong>)?' . $label . ':(?:</strong>)?\s*' . preg_quote( $placeholder, '~' ) . '~iu', '', $settings['html'] );
			foreach ( array( $label . ': ', '**' . $label . ':** ' ) as $prefix ) {
				$settings['text'] = str_replace( "\n" . $prefix . $placeholder, '', $settings['text'] );
			}
		}
		$participant_management = isset( $values['_participant_management'] ) && is_array( $values['_participant_management'] ) ? $values['_participant_management'] : array();
		unset( $values['_participant_management'] );
		$snapshot = array( 'attivo' => '1' === $settings['enabled'], 'preserve_free_code' => true );
		foreach ( array( 'subject' => 'oggetto', 'preheader' => 'preheader', 'html' => 'html', 'text' => 'testo', 'footer' => 'footer' ) as $source => $destination ) {
			$snapshot[ $destination ] = 'html' === $source ? self::renderizza_html( $settings[ $source ], $values ) : self::renderizza( $settings[ $source ], $values );
		}
		$activity_id = absint( get_post_meta( $event_id, '_mi_activity_id', true ) );
		$style = self::stile_risolto( $event_id );
		$snapshot['identita'] = array(
			'nome_attivita' => $activity_id ? get_the_title( $activity_id ) : '',
			'nome'          => $style['identity_name'],
			'dettaglio'     => $style['identity_detail'],
			'contatto'      => $style['contact_email'],
			'firma'         => $style['signature'],
			'logo_url'      => $style['logo_url'],
			'logo_alt'      => $style['identity_name'],
			'primary_color' => $style['primary_color'],
			'secondary_color' => $style['secondary_color'],
			'primary_text_color' => self::colore_testo_contrasto( $style['primary_color'] ),
			'secondary_text_color' => self::colore_testo_contrasto( $style['secondary_color'] ),
			'origine_stile' => $style['source'],
		);
		$snapshot['evento'] = array(
			'titolo' => sanitize_text_field( (string) ( $values['{{evento.titolo}}'] ?? get_the_title( $event_id ) ) ),
			'url'     => self::url_pubblica_evento( $event_id ),
			'cover_url' => esc_url_raw( (string) $style['banner_url'], array( 'https' ) ),
		);
		$snapshot['identita_email'] = array(
			'nome_mittente'        => $style['identity_name'] ?: ( $settings['sender_name'] ?: self::NOME_SEGRETERIA ),
			'indirizzo_mittente'   => $style['sender_email'] ?? self::EMAIL_SEGRETERIA,
			'indirizzo_risposte'   => $style['contact_email'] ?: self::EMAIL_SEGRETERIA,
			'destinatari_interni'  => array_values( (array) $settings['internal_recipients'] ),
		);
		$snapshot['identificativo'] = array(
			'modalita' => 'NONE',
			'codice'   => (string) ( $values['{{ordine.codice}}'] ?? '' ),
			'payload_qr' => 'modulo-iscrizioni|evento:' . absint( $event_id ) . '|ordine:' . sanitize_text_field( (string) ( $values['{{ordine.codice}}'] ?? '' ) ),
		);
		$snapshot['gestione_partecipanti'] = array_values( array_filter( array_map( static function ( $item ) {
			$name = sanitize_text_field( (string) ( $item['name'] ?? '' ) );
			$url = esc_url_raw( (string) ( $item['url'] ?? '' ) );
			return $name && $url ? array( 'nome' => $name, 'url' => $url ) : null;
		}, $participant_management ) ) );
		$snapshot['revisione'] = hash( 'sha256', wp_json_encode( $settings ) );
		// Normalizza i separatori espliciti prima dell'accodamento.
		return self::ripara_istantanea_codifica( $snapshot );
	}

	/** Comunicazione dedicata: la richiesta è in coda e non richiede azioni o pagamenti. */
	public static function crea_istantanea_lista_attesa( $event_id, $values ) {
		$snapshot = self::crea_istantanea( $event_id, $values );
		$snapshot['attivo'] = true;
		$name = sanitize_text_field( (string) ( $values['{{sottoscrittore.nome_completo}}'] ?? '' ) );
		$title = sanitize_text_field( (string) ( $values['{{evento.titolo}}'] ?? get_the_title( $event_id ) ) );
		$summary = sanitize_text_field( (string) ( $values['{{ordine.riepilogo}}'] ?? '' ) );
		$snapshot['oggetto'] = 'Richiesta in lista d’attesa — ' . $title;
		$next_step = ! empty( $values['_payment_expected'] ) ? 'Al momento non sono richiesti pagamenti né altre azioni.' : 'Al momento non sono richieste altre azioni.';
		$snapshot['preheader'] = 'La richiesta è stata registrata. Al momento non sono richieste azioni.';
		$snapshot['html'] = '<p>Buongiorno ' . esc_html( $name ) . '.</p><p>La richiesta per <strong>' . esc_html( $title ) . '</strong> è stata inserita in lista d’attesa.</p>' . ( $summary ? '<p><strong>Partecipazione:</strong> ' . esc_html( $summary ) . '</p>' : '' ) . '<p>Il posto non è ancora confermato. ' . esc_html( $next_step ) . '</p><p>Se si libereranno posti compatibili con la richiesta, sarà inviata un’altra email con il termine entro cui accettare o rinunciare.</p>';
		$snapshot['testo'] = "Buongiorno {$name}.\n\nLa richiesta per {$title} è stata inserita in lista d’attesa.\n\nIl posto non è ancora confermato. {$next_step}\n\nSe si libereranno posti compatibili con la richiesta, sarà inviata un’altra email con il termine entro cui accettare o rinunciare.";
		$snapshot['identificativo'] = array( 'modalita' => 'NONE', 'codice' => '', 'payload_qr' => '' );
		$snapshot['gestione_partecipanti'] = array();
		$snapshot['status_url'] = '';
		return $snapshot;
	}

	/** Comunicazione dedicata: il posto è riservato fino alla scadenza indicata. */
	public static function crea_istantanea_offerta_lista_attesa( $event_id, $values, $offer_url, $expires_label ) {
		$snapshot = self::crea_istantanea( $event_id, $values );
		$snapshot['attivo'] = true;
		$name = sanitize_text_field( (string) ( $values['{{sottoscrittore.nome_completo}}'] ?? '' ) );
		$title = sanitize_text_field( (string) ( $values['{{evento.titolo}}'] ?? get_the_title( $event_id ) ) );
		$expires_label = sanitize_text_field( (string) $expires_label );
		$single = 1 === absint( $values['{{ordine.partecipanti}}'] ?? 1 );
		$availability = $single ? 'Si è liberato il posto richiesto per ' : 'Si sono liberati i posti richiesti per ';
		$reservation = $single ? 'Il posto è riservato fino alla seguente data: ' : 'I posti sono riservati fino alla seguente data: ';
		$expiry = $single ? 'il posto passerà' : 'i posti passeranno';
		$snapshot['oggetto'] = ( $single ? 'Si è liberato un posto — ' : 'Si sono liberati i posti richiesti — ' ) . $title;
		$payment_note = ! empty( $values['_payment_expected'] ) ? 'Il pagamento potrà essere effettuato soltanto dopo l’accettazione.' : '';
		$snapshot['preheader'] = 'Accettazione o rinuncia entro ' . $expires_label . '.';

		$snapshot['html'] = '<p>Buongiorno ' . esc_html( $name ) . '.</p><p>' . esc_html( $availability ) . '<strong>' . esc_html( $title ) . '</strong>. ' . esc_html( $reservation ) . '<strong>' . esc_html( $expires_label ) . '</strong>.</p><p>' . self::pulsante_email( 'Rispondi alla proposta', $offer_url ) . '</p><p>Nel collegamento è possibile scegliere <strong>Accetta il posto</strong> oppure <strong>Rinuncia</strong>. Scaduto il termine, ' . esc_html( $expiry ) . ' alla richiesta successiva.</p>' . ( $payment_note ? '<p>' . esc_html( $payment_note ) . '</p>' : '' );
		$snapshot['testo'] = "Buongiorno {$name}.\n\n{$availability}{$title}. {$reservation}{$expires_label}.\n\nRispondi alla proposta: {$offer_url}\n\nNel collegamento è possibile scegliere Accetta il posto oppure Rinuncia. Scaduto il termine, {$expiry} alla richiesta successiva." . ( $payment_note ? "\n\n" . $payment_note : '' );
		$snapshot['inline_action'] = true;
		$snapshot['identificativo'] = array( 'modalita' => 'NONE', 'codice' => '', 'payload_qr' => '' );
		$snapshot['gestione_partecipanti'] = array();
		$snapshot['status_url'] = '';
		$snapshot['action_url'] = esc_url_raw( (string) $offer_url );
		$snapshot['action_label'] = 'Rispondi alla proposta';
		$snapshot['chiusura_sobria'] = true;
		if ( 'A presto!' === $snapshot['footer'] ) $snapshot['footer'] = '';
		return $snapshot;
	}

	/** Evidenzia la durata effettiva, anche se limitata dalla scadenza comune. */
	public static function avviso_coda_rapida( $snapshot, $hours ) {
		$hours_label = str_replace( '.', ',', (string) max( 0.01, round( $hours, 2 ) ) );
		$urgent = 'Hai solo ' . $hours_label . ' ore per poter accettare il posto.';
		$snapshot['html'] = '<p style="color:#b91c1c"><strong>' . esc_html( $urgent ) . '</strong></p>' . $snapshot['html'];
		$snapshot['testo'] = $urgent . "\n\n" . $snapshot['testo'];
		return $snapshot;
	}

	/** Proposta parziale per una coppia. I collegamenti aprono la conferma pubblica. */
	public static function crea_offerta_un_posto_per_due( $event_id, $values, $offer_url, $expires_label ) {
		$mail = self::crea_istantanea_offerta_lista_attesa( $event_id, $values, $offer_url, $expires_label );
		$title = sanitize_text_field( $values['{{evento.titolo}}'] ?? get_the_title( $event_id ) );
		$name = sanitize_text_field( $values['{{sottoscrittore.nome_completo}}'] ?? '' );
		$mail['oggetto'] = 'Si è liberato 1 dei 2 posti richiesti per ' . $title;
		$mail['preheader'] = 'Scelta del partecipante o attesa di due posti insieme entro ' . $expires_label . '.';
		$paragraphs = array(
			"Buongiorno {$name}.",
			"Per {$title} si è liberato 1 dei 2 posti richiesti. È riservato alla prenotazione fino a {$expires_label}.",
			'Per accettare il posto è necessario scegliere chi parteciperà. L’altra persona resterà in lista d’attesa con la priorità originaria.',
			'Per partecipare insieme è possibile scegliere di attendere due posti. Entrambe le persone resteranno in lista con la priorità originaria e il posto disponibile verrà offerto alla richiesta successiva.',
			"La risposta deve pervenire entro {$expires_label}. Se entro la scadenza non viene scelta nessuna delle due opzioni, la proposta scadrà ed entrambe le persone perderanno la posizione in lista d’attesa.",
		);
		$buttons = array( 2 => array( 'choose', 'Accettazione di 1 posto e scelta del partecipante' ), 3 => array( 'together', 'Attesa di 2 posti insieme' ) );
		$html = ''; $text = array();
		foreach ( $paragraphs as $index => $paragraph ) {
			$html .= '<p>' . esc_html( $paragraph ) . '</p>';
			$text[] = $paragraph;
			if ( isset( $buttons[$index] ) ) {
				list( $action, $label ) = $buttons[$index];
				$url = add_query_arg( 'mi_offer_choice', $action, $offer_url );
				$html .= '<p>' . self::pulsante_email( $label, $url ) . '</p>';
				$text[] = $label . ': ' . $url;
			}
		}
		$mail['html'] = $html;
		unset( $mail['inline_action'] );
		$mail['testo'] = implode( "\n\n", $text );
		unset( $mail['action_url'], $mail['action_label'] );
		return $mail;
	}

	/** Accetta una selezione limitata di formattazione sicura e rifiuta l'HTML non elaborato. */
	public static function formatta_comunicazione( $text ) {
		$lines = explode( "\n", str_replace( "\r", '', (string) $text ) );
		$html = ''; $list = false;
		foreach ( $lines as $line ) {
			$is_item = 0 === strpos( $line, '- ' );
			if ( $is_item && ! $list ) { $html .= '<ul>'; $list = true; }
			if ( ! $is_item && $list ) { $html .= '</ul>'; $list = false; }
			$safe = esc_html( $is_item ? substr( $line, 2 ) : $line );
			$safe = self::formatta_inline( $safe );
			$html .= $is_item ? '<li>' . $safe . '</li>' : $safe . '<br>';
		}
		return $html . ( $list ? '</ul>' : '' );
	}

	/** Il testo e gia escapato: URL e frammenti generati restano fuori dalla conversione dell'enfasi. */
	private static function formatta_inline( $text, $links = true ) {
		$tokens = array();
		if ( $links ) $text = preg_replace_callback( '/\[([^\]\r\n]+)\]\((https?:\/\/[^\s)]+)\)/u', static function ( $m ) use ( &$tokens ) {
			$url = esc_url( html_entity_decode( $m[2], ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
			if ( ! $url ) return $m[1];
			$key = "\x1A" . count( $tokens ) . "\x1A";
			$tokens[$key] = '<a href="' . $url . '">' . self::formatta_inline( $m[1], false ) . '</a>';
			return $key;
		}, $text );
		$text = preg_replace( '/(?<!\*)\*\*\*(?=\S)([^\r\n]+?)\*\*\*(?!\*)/u', '<strong><em>$1</em></strong>', $text );
		$text = preg_replace( '/(?<!\*)\*\*(?!\*)(?=\S)([^\r\n]+?)\*\*(?!\*)/u', '<strong>$1</strong>', $text );
		$text = preg_replace( '/(?<![\w*])\*(?=\S)([^*\r\n]*?\S|\S)\*(?![\w*])/u', '<em>$1</em>', $text );
		return $tokens ? strtr( $text, $tokens ) : $text;
	}

	public static function default_communication_message( $template_type ) {
		$defaults = array(
			'TRAVEL_DRIVER_SUMMARY' => 'Grazie per i posti messi a disposizione in auto per {{evento.titolo}}. Di seguito il riepilogo delle persone che viaggeranno con ogni conducente. Per eventuali variazioni è possibile consultare la scheda di viaggio.',
			'SIMILAR_EVENTS_INVITE' => "Buongiorno,\n\nin fase di prenotazione per {{evento.titolo}} è stato espresso il desiderio di ricevere notizie su eventi simili. Ci fa quindi piacere segnalare [nuova iniziativa o rassegna].\n\nIl prossimo appuntamento sarà [giorno e data] alle ore [ora], presso [luogo], con [titolo o breve descrizione].\n\nA presto!",
			'PRE_DEPARTURE_REMINDER' => 'L’evento si avvicina. Si raccomanda di leggere con attenzione le indicazioni aggiornate riportate di seguito. Per chiarimenti è possibile contattare l’organizzazione.',
			'PARTICIPATION_CANCELLATION_REMINDER' => "I posti disponibili per l’iniziativa stanno per esaurirsi.\n\nSe qualcuno non potrà partecipare, si chiede cortesemente di **annullare la relativa iscrizione** tramite il **collegamento personale riportato qui sotto**. Sarà così possibile offrire il posto a chi è in lista d’attesa.\n\nGrazie per la collaborazione.",
			'BALANCE_REMINDER' => 'Per l’iscrizione a {{evento.titolo}} resta da versare il saldo di {{pagamento.saldo}}. Il pagamento deve essere effettuato entro {{pagamento.scadenza}}, indicando questa causale: {{pagamento.causale}}. Per consultare il riepilogo e le modalità di pagamento, è possibile utilizzare il collegamento personale riportato di seguito. Grazie per la collaborazione.',
			'DEPOSIT_REMINDER' => 'Per l’iscrizione a {{evento.titolo}} resta da versare una caparra di {{pagamento.importo_dovuto}}. Il pagamento deve essere effettuato entro {{pagamento.scadenza}}, indicando questa causale: {{pagamento.causale}}. Grazie per la collaborazione.',
		);
		return (string) ( $defaults[ strtoupper( (string) $template_type ) ] ?? '' );
	}

	public static function default_communication_help( $template_type ) {
		if ( 'TRAVEL_DRIVER_SUMMARY' === $template_type ) return 'Destinato solo alle prenotazioni con conducenti che offrono posti. Il riepilogo di accompagnatori, passeggeri confermati e proposte in attesa è aggiunto automaticamente dai dati del viaggio. Il testo introduttivo è modificabile; la prova usa dati dimostrativi.';
		if ( 'SIMILAR_EVENTS_INVITE' === $template_type ) return 'Completa i dettagli tra parentesi quadre. Il nome dell’evento selezionato sostituisce {{evento.titolo}}. Per una locandina online puoi aggiungere [Consulta la locandina](https://…).';
		if ( 'BALANCE_REMINDER' === strtoupper( (string) $template_type ) ) return 'Il saldo, la scadenza e la causale vengono compilati per ciascun destinatario. Puoi modificare il testo e conservare i segnaposto {{evento.titolo}}, {{pagamento.saldo}}, {{pagamento.scadenza}} e {{pagamento.causale}}. Il pulsante di riepilogo viene aggiunto automaticamente.';
		if ( 'PARTICIPATION_CANCELLATION_REMINDER' === strtoupper( (string) $template_type ) ) return 'Il testo è modificabile. I collegamenti personali per annullare le singole partecipazioni vengono aggiunti automaticamente nell’invio operativo.';
		return 'Testo iniziale modificabile. Personalizza il messaggio con orari, luogo e indicazioni utili.';
	}

	public static function cancellation_demo_url() {
		return add_query_arg( array( 'mi_portal' => '1', 'mi_cancel_demo' => '1' ), home_url( '/' ) );
	}

	public static function crea_istantanea_operativa( $event_id, $values, $template_type, $message, $status_url, $participant_management = array(), $live_participant_links = false, $demo_participant_links = false, $revocation_url = '' ) {
		$snapshot = self::crea_istantanea( $event_id, $values );
		// Le comunicazioni esplicite sono indipendenti dall'abilitazione della conferma automatica.
		$snapshot['attivo'] = true;
		$snapshot['identificativo']['modalita'] = 'NONE';
		$snapshot['gestione_partecipanti'] = array();
		$snapshot['status_url'] = esc_url_raw( (string) $status_url );
		$event_title = sanitize_text_field( (string) ( $values['{{evento.titolo}}'] ?? get_the_title( $event_id ) ) );
		$buyer_name = sanitize_text_field( (string) ( $values['{{sottoscrittore.nome_completo}}'] ?? '' ) );
		if ( 'PARTICIPATION_CANCELLATION_REMINDER' === $template_type ) {
			$snapshot['cancellation_before_event'] = true;
			$demo = $demo_participant_links && ! $live_participant_links;
			if ( $demo ) {
				$participant_management = array( array( 'name' => 'Persona di prova', 'url' => self::cancellation_demo_url() ) );
				$snapshot['cancellation_demo'] = true;
			}
			$snapshot['oggetto'] = 'Un gentile promemoria per l’evento — ' . $event_title;
			$snapshot['titolo'] = 'Un promemoria per la partecipazione';
			$snapshot['preheader'] = 'In caso di variazioni è possibile aggiornare la partecipazione.';
			$clean_message = trim( self::uniforma_testo_comunicazione( sanitize_textarea_field( (string) $message ) ) ) ?: self::default_communication_message( $template_type );
			if ( ! $live_participant_links && ! $demo ) $clean_message = preg_replace( '/tramite il (?:\*\*)?collegamento personale(?: riportato)? qui sotto(?:\*\*)?/u', 'contattando l’organizzazione', $clean_message );
			$clean_message = self::renderizza( $clean_message, $values );
			$recipient_name = $buyer_name;
			if ( $live_participant_links ) {
				$names = array_values( array_filter( array_map( static function ( $item ) { return sanitize_text_field( (string) ( $item['name'] ?? '' ) ); }, (array) $participant_management ) ) );
				if ( $names ) $recipient_name = count( $names ) > 1 ? implode( ', ', array_slice( $names, 0, -1 ) ) . ' e ' . end( $names ) : $names[0];
			}
			$greeting = 'Buongiorno' . ( $recipient_name ? ' ' . $recipient_name : '' ) . '.';
			$text_style = 'font-family:Arial,Helvetica,sans-serif;font-size:17px;line-height:1.68;';
			$body = '<p style="' . $text_style . 'margin:0 0 16px;">' . esc_html( $greeting ) . '</p><div style="' . $text_style . '">' . self::formatta_comunicazione( $clean_message ) . '</div>';
			$snapshot['html'] = $body;
			$snapshot['testo'] = $greeting . "\n\n" . $clean_message;
			$snapshot['gestione_partecipanti'] = array_values( array_filter( array_map( static function ( $item ) {
				$name = sanitize_text_field( (string) ( $item['name'] ?? '' ) );
				$url = esc_url_raw( (string) ( $item['url'] ?? '' ) );
				return $name && $url ? array( 'nome' => $name, 'url' => $url ) : null;
			}, (array) $participant_management ) ) );
			$snapshot['status_url'] = '';
		} elseif ( 'TRAVEL_DRIVER_SUMMARY' === $template_type ) {
			$clean_message = self::renderizza( trim( $message ) ?: self::default_communication_message( $template_type ), $values );
			$snapshot['oggetto'] = 'Riepilogo dei passaggi condivisi — ' . $event_title;
			$snapshot['titolo'] = 'Riepilogo dei passaggi condivisi';
			$snapshot['preheader'] = 'Accompagnatori, passeggeri e partenza per il viaggio in auto.';
			$snapshot['html'] = '<p>Buongiorno ' . esc_html( $buyer_name ) . '.</p>' . self::formatta_comunicazione( $clean_message );
			$snapshot['testo'] = 'Buongiorno ' . $buyer_name . ".\n\n" . $clean_message;
			$snapshot['status_url'] = '';
		} elseif ( 'SIMILAR_EVENTS_INVITE' === $template_type ) {
			$body = self::renderizza( trim( $message ) ?: self::default_communication_message( $template_type ), $values );
			$revocation_url = esc_url_raw( (string) $revocation_url );
			$revocation = 'Revoca il consenso per ricevere informazioni su eventi simili di questo gruppo';
			$snapshot['oggetto'] = 'Un nuovo appuntamento dopo ' . $event_title;
			$snapshot['titolo'] = 'Invito eventi simili';
			$snapshot['preheader'] = 'Un nuovo appuntamento in programma.';
			if ( $revocation_url ) {
				$snapshot['html'] = self::formatta_comunicazione( $body ) . '<p style="margin-top:24px;padding-top:16px;border-top:1px solid #d8dee8;"><a href="' . esc_url( $revocation_url ) . '">' . esc_html( $revocation ) . '</a></p>';
				$snapshot['testo'] = $body . "\n\n" . $revocation . ': ' . $revocation_url;
			} else {
				$preview_note = 'Nell’invio operativo sarà presente un collegamento personale per revocare il consenso.';
				$snapshot['html'] = self::formatta_comunicazione( $body ) . '<p>' . esc_html( $preview_note ) . '</p>';
				$snapshot['testo'] = $body . "\n\n" . $preview_note;
			}
			$snapshot['status_url'] = '';
			$snapshot['evento']['url'] = '';
		} elseif ( 'EVENT_CANCELLATION' === $template_type ) {
			$clean_message = self::renderizza( self::uniforma_testo_comunicazione( sanitize_textarea_field( (string) $message ) ), $values );
			$snapshot['oggetto'] = 'Evento annullato — ' . $event_title;
			$snapshot['preheader'] = 'Comunicazione importante relativa all’iscrizione.';
			$follow_up = ! empty( $values['_payment_expected'] ) ? 'Se saranno necessari rimborsi o altri adempimenti, seguirà una comunicazione separata della segreteria.' : 'Per eventuali ulteriori adempimenti seguirà una comunicazione separata della segreteria.';
			$snapshot['html'] = '<p>Buongiorno ' . esc_html( $buyer_name ) . '.</p><p>Si comunica che <strong>' . esc_html( $event_title ) . '</strong> è stato annullato.</p>' . ( $clean_message ? '<p><strong>Motivo comunicato:</strong><br>' . nl2br( esc_html( $clean_message ) ) . '</p>' : '' ) . '<p>' . esc_html( $follow_up ) . '</p>';
			$snapshot['testo'] = "Buongiorno {$buyer_name}.\n\nL’evento {$event_title} è stato annullato." . ( $clean_message ? "\n\nMotivo comunicato:\n{$clean_message}" : '' ) . "\n\n" . $follow_up;
			if ( class_exists( 'MI_Travel' ) && ! empty( MI_Travel::config( $event_id )['enabled'] ) ) {
				$travel_note = 'Sono annullati anche i passaggi in auto organizzati per questo evento. Non occorre rispondere alle proposte ricevute.';
				$snapshot['html'] .= '<p>' . esc_html( $travel_note ) . '</p>';
				$snapshot['testo'] .= "\n\n" . $travel_note;
			}
			$contact = MI_Spedizione_Email::destinatario_evento( $event_id );


			$snapshot['identita_email']['indirizzo_risposte'] = $contact;
			$snapshot['titolo'] = 'Evento annullato';
			$snapshot['chiusura_sobria'] = true;
			$snapshot['footer'] = '';
			$snapshot['status_url'] = '';
		} elseif ( in_array( $template_type, array( 'DEPOSIT_REMINDER', 'BALANCE_REMINDER' ), true ) ) {
			$is_deposit = 'DEPOSIT_REMINDER' === $template_type;
			$full_payment = 'FULL_PAYMENT' === ( $values['_economic_mode'] ?? '' );
			$amount = (string) ( $values[ $is_deposit ? '{{pagamento.importo_dovuto}}' : '{{pagamento.saldo}}' ] ?? '' );
			$label = $is_deposit ? ( $full_payment ? 'pagamento' : 'caparra' ) : 'saldo';
			$snapshot['oggetto'] = 'Promemoria ' . $label . ' — ' . $event_title;
			$snapshot['titolo'] = 'Promemoria ' . $label;
			$snapshot['preheader'] = 'Importo e scadenza del pagamento.';
			$clean_message = trim( self::uniforma_testo_comunicazione( sanitize_textarea_field( (string) $message ) ) ) ?: self::default_communication_message( $template_type );
			if ( $is_deposit && $full_payment && '' === trim( (string) $message ) ) $clean_message = str_replace( 'una caparra di', 'un pagamento di', $clean_message );
			$rendered_message = self::renderizza( $clean_message, $values );
			$snapshot['html'] = '<p>Buongiorno ' . esc_html( $buyer_name ) . '.</p><div>' . self::formatta_comunicazione( $rendered_message ) . '</div>';
			$snapshot['testo'] = "Buongiorno {$buyer_name}.\n\n{$rendered_message}";
		} elseif ( 'REGISTRATION_CANCELLATION' === $template_type ) {
			$snapshot['oggetto'] = 'Iscrizione cancellata — ' . $event_title; $snapshot['titolo'] = 'Iscrizione cancellata';
			$snapshot['preheader'] = 'La cancellazione è stata registrata.';
			$snapshot['html'] = '<p>Buongiorno ' . esc_html( $buyer_name ) . '.</p><p>La cancellazione dell’iscrizione a <strong>' . esc_html( $event_title ) . '</strong> è stata registrata.</p>';
			$snapshot['testo'] = "Buongiorno {$buyer_name}.\n\nLa cancellazione dell’iscrizione a {$event_title} è stata registrata.";
			$snapshot['status_url'] = '';
		} else {
			$clean_message = self::renderizza( self::uniforma_testo_comunicazione( sanitize_textarea_field( (string) $message ) ), $values );
			$snapshot['oggetto'] = ( 'MATERIAL_DELIVERY' === $template_type ? 'Materiale' : 'Informazioni utili' ) . ' — ' . $event_title;
			$snapshot['titolo'] = 'MATERIAL_DELIVERY' === $template_type ? 'Materiale per l’evento' : 'Comunicazione';
			$custom_types = get_option( 'mi_custom_communication_types', array() );
			if ( 0 === strpos( $template_type, 'CUSTOM_' ) && is_array( $custom_types ) && ! empty( $custom_types[$template_type] ) ) {
				$label = sanitize_text_field( $custom_types[$template_type] );
				$snapshot['oggetto'] = $label . ' — ' . $event_title;
				$snapshot['titolo'] = $label;
				$snapshot['preheader'] = $label;
				$snapshot['html'] = '<p>Buongiorno ' . esc_html( $buyer_name ) . '.</p>' . self::formatta_comunicazione( $clean_message );
				$snapshot['testo'] = "Buongiorno {$buyer_name}.\n\n{$clean_message}";
				return $snapshot;
			}
			$snapshot['preheader'] = 'Indicazioni operative prima dell’evento.';
			$snapshot['html'] = '<p>Buongiorno ' . esc_html( $buyer_name ) . '.</p>' . self::formatta_comunicazione( $clean_message );
			$snapshot['testo'] = "Buongiorno {$buyer_name}.\n\n{$clean_message}";
		}
		return $snapshot;
	}

	/** Aggiorna un promemoria già pronto con i dati correnti, conservando il testo approvato in coda. */
	public static function aggiorna_promemoria_pagamento( array $snapshot, $template_type, $message, array $values ) {
		if ( ! in_array( $template_type, array( 'DEPOSIT_REMINDER', 'BALANCE_REMINDER' ), true ) ) return $snapshot;
		$buyer_name = sanitize_text_field( (string) ( $values['{{sottoscrittore.nome_completo}}'] ?? '' ) );
		$clean_message = trim( self::uniforma_testo_comunicazione( sanitize_textarea_field( (string) $message ) ) ) ?: self::default_communication_message( $template_type );
		if ( 'DEPOSIT_REMINDER' === $template_type && 'FULL_PAYMENT' === ( $values['_economic_mode'] ?? '' ) && '' === trim( (string) $message ) ) $clean_message = str_replace( 'una caparra di', 'un pagamento di', $clean_message );
		$rendered_message = self::renderizza( $clean_message, $values );
		$snapshot['html'] = '<p>Buongiorno ' . esc_html( $buyer_name ) . '.</p><div>' . self::formatta_comunicazione( $rendered_message ) . '</div>';
		$snapshot['testo'] = "Buongiorno {$buyer_name}.\n\n{$rendered_message}";
		return $snapshot;
	}

	/** Notifica interna che accompagna ogni nuova iscrizione senza riutilizzare il testo rivolto all'iscritto. */
	public static function crea_istantanea_nuova_iscrizione_segreteria( $event_id, $values, $registration_id = 0 ) {
		$event_title = sanitize_text_field( (string) ( $values['{{evento.titolo}}'] ?? get_the_title( $event_id ) ) );
		$order_code = sanitize_text_field( (string) ( $values['{{ordine.codice}}'] ?? '' ) );
		$buyer_name = sanitize_text_field( (string) ( $values['{{sottoscrittore.nome_completo}}'] ?? '' ) );
		$status = sanitize_text_field( (string) ( $values['{{ordine.stato}}'] ?? '' ) );
		$quantity = absint( $values['{{ordine.partecipanti}}'] ?? 0 );
		$subject = 'Nuova prenotazione — ' . $event_title;
		$body = '<p><strong>' . esc_html( $buyer_name ) . '</strong></p><table style="width:100%;border-collapse:collapse;"><tr><td style="padding:9px 0;border-bottom:1px solid #e0e5e9;">Stato</td><td style="padding:9px 0;border-bottom:1px solid #e0e5e9;text-align:right;"><strong>' . esc_html( $status ) . '</strong></td></tr><tr><td style="padding:9px 0;border-bottom:1px solid #e0e5e9;">Partecipanti</td><td style="padding:9px 0;border-bottom:1px solid #e0e5e9;text-align:right;"><strong>' . $quantity . '</strong></td></tr></table>';
		$text = "È stata registrata una nuova prenotazione per {$event_title}.\n\nPrenotazione a nome di: {$buyer_name}\nStato: {$status}\nPartecipanti: {$quantity}";
		$actions = array();
		if ( absint( $registration_id ) && class_exists( 'MI_Portal_Management' ) ) {
			$actions[] = array( 'label' => 'Apri la prenotazione', 'url' => MI_Portal_Management::url( $event_id, $order_code ) );
			$actions[] = array( 'label' => 'Elenco iscritti', 'url' => MI_Portal_Management::url( $event_id ) );
		}
		return self::crea_istantanea_istituzionale( $event_id, $subject, 'Una nuova prenotazione è stata registrata.', $body, $text, $actions );
	}

	/** Informa chi si è iscritto quando la segreteria annulla l’intera prenotazione. */
	public static function crea_istantanea_annullamento_iscrizione_iscritto( $event_id, $buyer_name, $order_code ) {
		$event_title = sanitize_text_field( get_the_title( absint( $event_id ) ) );
		$buyer_name = sanitize_text_field( (string) $buyer_name );
		$order_code = sanitize_text_field( (string) $order_code );
		$contact = sanitize_email( (string) ( self::stile_risolto( $event_id )['contact_email'] ?? self::EMAIL_SEGRETERIA ) );
		if ( ! is_email( $contact ) ) $contact = self::EMAIL_SEGRETERIA;
		$subject = 'Iscrizione annullata — ' . $event_title;
		$body = '<p>Buongiorno ' . esc_html( $buyer_name ) . '.</p><p>Si comunica che l’iscrizione a <strong>' . esc_html( $event_title ) . '</strong> è stata annullata dalla segreteria.</p>';
		$text = "Buongiorno {$buyer_name}.\n\nSi comunica che l’iscrizione a {$event_title} è stata annullata dalla segreteria.";
		$snapshot = self::crea_istantanea_istituzionale( $event_id, $subject, 'La segreteria ha annullato l’iscrizione.', $body, $text, array(), true );
		$snapshot['identita_email']['indirizzo_risposte'] = $contact;
		$style = self::stile_risolto( $event_id );
		$snapshot['identita_email']['nome_mittente'] = $style['identity_name'];
		$snapshot['identita_email']['indirizzo_mittente'] = $style['sender_email'] ?? self::EMAIL_SEGRETERIA;
		return $snapshot;
	}

	/** Conferma al sottoscrittore la cancellazione della singola persona. */
	private static function motivo_scadenza_passaggio( $travel ) {
		switch ( $travel['state'] ?? '' ) {
			case 'DECLINED': return 'La proposta di passaggio è stata rifiutata e il termine delle assegnazioni è trascorso.';
			case 'OFFERED':
			case 'EXPIRED': return 'La proposta di passaggio è scaduta senza accettazione.';
			case 'WAITING':
				if ( ! empty( $travel['decision_deadline_at'] ) ) return 'Il termine per confermare il viaggio con mezzi propri è scaduto senza conferma.';
		}
		return 'Entro il termine non è stato assegnato il passaggio richiesto.';
	}
	public static function crea_istantanea_annullamento_partecipazione_iscritto( $event_id, $participant_name, $actor = '', $other_participants = 0, $buyer_name = '', $payment_expected = true, $assigned_ride = false, $seat_url = '', $first_name = '', $travel = array() ) {
		$event_title = sanitize_text_field( get_the_title( absint( $event_id ) ) );
		$participant_name = sanitize_text_field( (string) $participant_name );
		$buyer_name = trim( sanitize_text_field( (string) $buyer_name ) );
		$is_own_participation = '' !== $buyer_name && 0 === strcasecmp( $buyer_name, $participant_name );
		$participation_html = $is_own_participation ? 'la sua partecipazione' : 'la partecipazione di <strong>' . esc_html( $participant_name ) . '</strong>';
		$participation_text = $is_own_participation ? 'la sua partecipazione' : 'la partecipazione di ' . $participant_name;
		$intro = '' !== $buyer_name ? 'le confermiamo che ' : 'Le confermiamo che ';
		$body = '<p>' . $intro . $participation_html . ' a <strong>' . esc_html( $event_title ) . '</strong> è stata annullata.</p>';
		$text = $intro . "{$participation_text} a {$event_title} è stata annullata.";
		if ( $assigned_ride ) {
			$ride_note = $is_own_participation ? 'È stato annullato anche il passaggio in auto che le era stato assegnato.' : 'È stato annullato anche il passaggio in auto assegnato a ' . $participant_name . '.';
			$body .= '<p>' . esc_html( $ride_note ) . '</p>';
			$text .= "\n\n" . $ride_note;
		}
		if ( '' !== $buyer_name ) {
			$greeting = 'Buongiorno ' . $buyer_name . ',';
			$body = '<p>' . esc_html( $greeting ) . '</p>' . $body;
			$text = $greeting . "\n\n" . $text;
		}
		if ( (int) $other_participants > 0 ) {
			$note = 'È stata annullata soltanto la partecipazione di ' . $participant_name . '.';
			$body .= '<p>' . esc_html( $note ) . '</p>';
			$text .= "\n\n" . $note;
		}
		if ( 'TRAVEL_DEADLINE' === $actor ) {
			$reason = 'L’annullamento è avvenuto automaticamente. ' . self::motivo_scadenza_passaggio( $travel );
			if ( $payment_expected ) $reason .= ' Le quote già versate non vengono rimborsate automaticamente: per verificare un eventuale rimborso, è possibile contattare la segreteria.';
			$body .= '<p>' . esc_html( $reason ) . '</p>';
			$text .= "\n\n" . $reason;
		}
		$actions = array();
		if ( $seat_url ) {
			$condition = 'Se ' . ( sanitize_text_field( $first_name ) ?: $participant_name ) . ' doveva viaggiare nella sua auto';
			$question = ', desidera offrire un posto in più a chi cerca un passaggio?';
			$body .= '<p><strong>' . esc_html( $condition ) . '</strong>' . $question . '</p>';
			$text .= "\n\n" . $condition . $question;
			$actions[] = array( 'label' => 'Offri un posto in più', 'url' => $seat_url );
		}
		$body .= '<p>Cordiali saluti.</p>';
		$text .= "\n\nCordiali saluti.";
		$snapshot = self::crea_istantanea_istituzionale( $event_id, 'Partecipazione annullata — ' . $event_title, 'Conferma della cancellazione della partecipazione.', $body, $text, $actions, true );
		$style = self::stile_risolto( $event_id );
		$snapshot['identita_email']['nome_mittente'] = $style['identity_name'];
		$snapshot['identita_email']['indirizzo_mittente'] = $style['sender_email'] ?? self::EMAIL_SEGRETERIA;
		return $snapshot;
	}

	/** Avvisa la segreteria quando una persona annulla autonomamente la propria partecipazione. */
	public static function crea_istantanea_annullamento_partecipazione_segreteria( $event_id, $participant_name, $order_code, $actor = '', $driver_name = '', array $lost_passengers = array(), $travel = array() ) {
		$event_title = sanitize_text_field( get_the_title( absint( $event_id ) ) );
		$participant_name = sanitize_text_field( (string) $participant_name );
		$order_code = sanitize_text_field( (string) $order_code );
		$mail_title = $event_title;
		$subject = 'Annullamento iscrizione – ' . $mail_title;
		$is_trip = 0 === strpos( $mail_title, 'Gita ' );
		$event_phrase = $is_trip ? lcfirst( $mail_title ) : $mail_title;
		$join = $is_trip ? ' alla ' : ' all’evento ';
		$body = '<p>È stata annullata l’iscrizione di <strong>' . esc_html( $participant_name ) . '</strong>' . $join . '<strong>' . esc_html( $event_phrase ) . '</strong>.</p>';
		$text = "È stata annullata l’iscrizione di {$participant_name}{$join}{$event_phrase}.";
		foreach ( $lost_passengers as $person ) {
			$line = trim( $person['first_name'] . ' ' . $person['last_name'] ) . ' ha perso il passaggio con ' . $participant_name . '. ';
			if ( 'OFFERED' === ( $person['previous'] ?? '' ) ) $line = trim( $person['first_name'] . ' ' . $person['last_name'] ) . ': la proposta con ' . $participant_name . ' è stata ritirata. ';
			if ( 'COMPANION' === ( $person['previous'] ?? '' ) ) $line = trim( $person['first_name'] . ' ' . $person['last_name'] ) . ' viaggiava come accompagnatore di ' . $participant_name . '. Il trasferimento risulta ora autonomo. ';
			if ( 'OFFERED' === $person['state'] ) $line .= 'È già disponibile una nuova proposta, in attesa di risposta.';
			elseif ( 'WAITING' === $person['state'] && empty( $person['decision_deadline_at'] ) ) $line .= 'È ancora in attesa di un altro passaggio.';
			elseif ( 'WAITING' === $person['state'] ) $line .= 'Il tempo per una nuova proposta è terminato. Si attende la scelta sul viaggio autonomo.';
			else $line .= 'Non risultano nuove proposte di passaggio.';
			$body .= '<p>' . esc_html( $line ) . '</p>';
			$text .= "\n\n" . $line;
		}
		$driver_name = trim( sanitize_text_field( $driver_name ) );
		if ( '' !== $driver_name ) {
			$body .= '<p>Si è liberato un posto nell’auto di <strong>' . esc_html( $driver_name ) . '</strong>.</p>';
			$text .= "\n\nSi è liberato un posto nell’auto di {$driver_name}.";
		}
		if ( 'TRAVEL_DEADLINE' === $actor ) {
			$reason = 'Cancellazione automatica. ' . self::motivo_scadenza_passaggio( $travel ) . ' Verificare eventuali importi già versati e gestire manualmente gli eventuali rimborsi.';
			$body .= '<p>' . esc_html( $reason ) . '</p>';
			$text .= "\n\n" . $reason;
		}
		$snapshot = self::crea_istantanea_istituzionale( $event_id, $subject, '', $body, $text );
		$snapshot['titolo'] = 'Partecipazione annullata — ' . $event_title;
		return $snapshot;
	}

	/** La pubblicazione usa la veste istituzionale con logo e banner risolti dell'evento. */
	public static function crea_istantanea_pubblicazione_evento( $event_id ) {
		$subject = 'L’evento è stato pubblicato.';
		$date = self::formatta_data_locale( get_post_meta( $event_id, '_mi_event_starts_at', true ) ) ?: 'Da definire';
		$place = sanitize_text_field( get_post_meta( $event_id, '_mi_event_location', true ) ) ?: 'Da definire';
		$body = '<p><strong>Data di inizio:</strong> ' . esc_html( $date ) . '<br><strong>Luogo:</strong> ' . esc_html( $place ) . '</p>';
		$snapshot = self::crea_istantanea_istituzionale( $event_id, $subject, $subject, $body, "Data di inizio: {$date}\nLuogo: {$place}", array( array( 'label' => 'Pagina dell’evento', 'url' => MI_Shortcode::url_iscrizione( $event_id ) ), array( 'label' => 'Gestione iscrizioni', 'url' => MI_Portal_Management::url( $event_id ) ) ) );
		return $snapshot;
	}

	/** Le notifiche alla parrocchia non devono mai ereditare asset o colori dell'evento. */
	public static function crea_istantanea_istituzionale( $event_id, $subject, $preheader, $body_html, $body_text, $actions = array(), $participant = false ) {
		$event_title = sanitize_text_field( get_the_title( absint( $event_id ) ) );
		$snapshot = array(
			'attivo' => true,
			'layout' => 'INSTITUTIONAL',
			'oggetto' => sanitize_text_field( $subject ),
			'titolo' => sanitize_text_field( $subject ),
			'preheader' => sanitize_text_field( $preheader ),
			'html' => self::sanitizza_html_email( $body_html ),
			'testo' => sanitize_textarea_field( $body_text ),
			'evento' => array( 'titolo' => $event_title ),
			'azioni' => array_values( array_filter( array_map( static function ( $action ) {
				$url = esc_url_raw( (string) ( $action['url'] ?? '' ), array( 'https' ) );
				$label = sanitize_text_field( (string) ( $action['label'] ?? '' ) );
				return $url && $label ? array( 'url' => $url, 'label' => $label ) : null;
			}, (array) $actions ) ) ),
			'identita_email' => array( 'nome_mittente' => self::NOME_SEGRETERIA, 'indirizzo_mittente' => self::EMAIL_SEGRETERIA, 'indirizzo_risposte' => MI_Spedizione_Email::destinatario_evento( $event_id ) ),
			'identificativo' => array( 'modalita' => 'NONE', 'codice' => '', 'payload_qr' => '' ),
		);
		if ( $participant ) {
			$base = self::crea_istantanea( $event_id, array() );
			$snapshot['layout'] = 'PARTICIPANT_NOTICE';
			$snapshot['evento'] = $base['evento'];
			unset( $snapshot['evento']['url'] );
			$snapshot['identita'] = $base['identita'];
			$snapshot['identita_email'] = $base['identita_email'];
		}
		return $snapshot;
	}

	public static function valori_ordine( $event, $order_code, $status_label, $quantity, $buyer_name, $economic_summary, $items = array(), $buyer_first_name = '' ) {
		$summary_lines = array();
		foreach ( (array) $items as $item ) {
			$name = sanitize_text_field( (string) ( $item['name'] ?? $item['code'] ?? '' ) );
			$item_quantity = absint( $item['quantity'] ?? 0 );
			if ( $name && $item_quantity ) {
				$summary_lines[] = 1 === $item_quantity ? $name : $item_quantity . ' partecipanti — ' . $name;
			}
		}
		if ( ! $summary_lines ) {
			$summary_lines[] = absint( $quantity ) . ( 1 === absint( $quantity ) ? ' partecipante' : ' partecipanti' );
		}
		$total = max( 0, (int) ( $economic_summary['total_cents'] ?? 0 ) );
		$due = max( 0, (int) ( $economic_summary['initial_due_cents'] ?? 0 ) );
		$economic_mode = (string) ( $economic_summary['mode'] ?? $event['economic_mode'] ?? '' );
		if ( 'FULL_PAYMENT' === $economic_mode && 0 === $due ) $due = $total;
		$balance = max( 0, (int) ( $economic_summary['balance_cents'] ?? 0 ) );
		$method_codes = array_values( array_intersect( array( 'BANK_TRANSFER', 'CARD', 'CASH' ), (array) ( $economic_summary['payment_methods'] ?? array() ) ) );
		$method_labels = array( 'BANK_TRANSFER' => 'Bonifico', 'CARD' => 'Carta', 'CASH' => 'Contanti' );
		$payment_config = class_exists( 'MI_Public_Balance' ) ? MI_Public_Balance::payment_config( absint( $event['id'] ?? 0 ) ) : array();
		$default_cash_place = class_exists( 'MI_Public_Balance' ) ? MI_Public_Balance::DEFAULT_CASH_PAYMENT_PLACE : 'la segreteria parrocchiale (Viale delle Belle Arti, 10, Roma)';
		$iban = strtoupper( preg_replace( '/\\s+/', '', sanitize_text_field( (string) ( $payment_config['iban'] ?? '' ) ) ) );
		$holder = sanitize_text_field( (string) ( $payment_config['holder'] ?? '' ) );
		$card_url = esc_url_raw( (string) ( $payment_config['cardUrl'] ?? '' ), array( 'https' ) );
		$methods = array_map( static function ( $code ) use ( $method_labels ) { return $method_labels[ $code ]; }, $method_codes );
		$payment_required = $due > 0 || $balance > 0;
		$payment_choice = 'PAY_NOW' === strtoupper( (string) ( $economic_summary['payment_choice'] ?? 'PAY_LATER' ) ) ? 'PAY_NOW' : 'PAY_LATER';
		$instructions = array();
		if ( $payment_required && in_array( 'BANK_TRANSFER', $method_codes, true ) ) {
			$instructions[] = $iban && $holder
				? 'Per il bonifico usi l’IBAN ' . $iban . ', intestato a ' . $holder . '. Indichi come causale ' . sanitize_text_field( (string) $order_code ) . '.'
				: 'Bonifico: per le coordinate bancarie, contatti la segreteria prima di effettuare il versamento.';
		}
		if ( $payment_required && in_array( 'CARD', $method_codes, true ) ) {
			$instructions[] = $card_url ? 'Per pagare con carta, apra il collegamento indicato qui sotto.' : 'Per pagare con carta, chieda il collegamento alla segreteria.';
		}
		if ( $payment_required && in_array( 'CASH', $method_codes, true ) ) {
			$cash_place = sanitize_text_field( (string) ( $payment_config['cashPlace'] ?? $default_cash_place ) );
			$instructions[] = 'In contanti, può consegnare la quota presso ' . ( $cash_place ?: $default_cash_place ) . ', negli orari di apertura: ogni giorno feriale dalle 9 alle 12.';
		}
		if ( ! $payment_required ) {
			$methods = array( 'Nessun pagamento previsto' );
			$instructions = array( 'Per questa iscrizione non è previsto un pagamento.' );
		}
		$event_date = self::formatta_data_locale( $event['event_starts_at'] ?? '' );
		$deadline = 'Non applicabile';
		if ( $payment_required && 'DEPOSIT_BALANCE' === $economic_mode ) {
			$deposit_deadline = self::formatta_data_locale( $event['payment_deadline_deposit_at'] ?? $event['payment_deadline_at'] ?? '' ) ?: 'da concordare con la segreteria';
			$balance_deadline = self::formatta_data_locale( $event['payment_deadline_balance_at'] ?? '' ) ?: 'da concordare con la segreteria';
			$deadline = 'Caparra entro ' . $deposit_deadline . '; saldo entro ' . $balance_deadline . '.';
		} elseif ( $payment_required ) {
			$deadline = self::formatta_data_locale( $event['payment_deadline_full_at'] ?? $event['payment_deadline_at'] ?? '' ) ?: 'da concordare con la segreteria';
		}
		$total_label = self::formatta_importo( $total );
		$due_label = self::formatta_importo( $due );
		$balance_label = self::formatta_importo( $balance );
		$payment_summary = 'Quota totale: ' . $total_label . '.';
		if ( 'DEPOSIT_BALANCE' === $economic_mode ) $payment_summary .= ' Caparra da versare: ' . $due_label . '. Saldo successivo: ' . $balance_label . '.';
		elseif ( $payment_required ) $payment_summary .= ' Importo da versare in un’unica soluzione: ' . $due_label . '.';
		$choice_text = '';
		if ( $payment_required ) {
			$choice_text = 'PAY_NOW' === $payment_choice
				? 'Ha scelto di pagare subito con carta. Per ora abbiamo registrato l’iscrizione; quando la segreteria riceverà conferma del pagamento e avrà registrato il versamento, le invieremo un’email di aggiornamento.'
				: 'Ha scelto di versare la quota in seguito. Trova qui sotto l’importo, la scadenza e le modalità di pagamento. Le invieremo un aggiornamento quando il versamento sarà stato registrato.';
		}

		return array(
			'_economic_mode'               => $economic_mode,
			// La lista d'attesa sospende il dovuto corrente, ma può prevedere una quota all'ammissione.
			'_payment_expected'            => $total > 0 && in_array( $economic_mode, array( 'FULL_PAYMENT', 'DEPOSIT_BALANCE' ), true ),
			'_payment_required'            => $payment_required,
			'{{evento.titolo}}'              => sanitize_text_field( (string) ( $event['title'] ?? '' ) ),
			'{{evento.data}}'                => $event_date ?: 'Da definire',
			'{{evento.luogo}}'               => sanitize_text_field( (string) ( $event['event_location'] ?? '' ) ) ?: 'Da definire',
			'{{attivita.nome}}'              => sanitize_text_field( (string) ( $event['activity'] ?? '' ) ),
			'{{ordine.codice}}'              => sanitize_text_field( (string) $order_code ),
			'{{ordine.stato}}'               => sanitize_text_field( (string) $status_label ),
			'{{ordine.partecipanti}}'        => (string) absint( $quantity ),
			'{{ordine.riepilogo}}'           => implode( ' · ', $summary_lines ),
			'{{ordine.riepilogo_economico}}' => 'Totale: ' . $total_label . ' · Importo da versare: ' . $due_label . ' · Saldo: ' . $balance_label,
			'{{ordine.totale}}'              => $total_label,
			'{{sottoscrittore.nome_completo}}' => sanitize_text_field( (string) $buyer_name ),
			'{{sottoscrittore.nome}}'         => sanitize_text_field( (string) ( $buyer_first_name ?: strtok( trim( (string) $buyer_name ), ' ' ) ) ),
			'{{pagamento.importo_dovuto}}'   => $due_label,
			'{{pagamento.saldo}}'            => $balance_label,
			'{{pagamento.riepilogo}}'        => $payment_summary,
			'{{pagamento.scelta}}'           => $choice_text,
			'{{pagamento.metodi}}'           => implode( ', ', $methods ),
			'{{pagamento.istruzioni}}'       => implode( ' ', $instructions ),
			'{{pagamento.scadenza}}'         => $deadline,
			'{{pagamento.causale}}'          => $payment_required ? sanitize_text_field( (string) $order_code ) : 'Non applicabile',
			'{{pagamento.link_carta}}'       => $payment_required && in_array( 'CARD', $method_codes, true ) ? $card_url : '',
			'{{legale.privacy_url}}'         => esc_url_raw( $event['privacy_url'] ?? '' ),
		);
	}

	public static function sanitizza_html_email( $html ) {
		$allowed = wp_kses_allowed_html( 'post' );
		// Applichiamo direttamente l'elenco consentito per le email: un passaggio tramite
		// wp_kses_post() eliminerebbe gli attributi prima che possano essere autorizzati qui.
		$allowed['table'] = array_merge( $allowed['table'] ?? array(), array( 'role' => true, 'width' => true, 'cellpadding' => true, 'cellspacing' => true, 'border' => true, 'bgcolor' => true, 'style' => true ) );
		$allowed['td'] = array_merge( $allowed['td'] ?? array(), array( 'role' => true, 'width' => true, 'align' => true, 'valign' => true, 'bgcolor' => true, 'style' => true ) );
		$allowed['tr'] = array_merge( $allowed['tr'] ?? array(), array( 'role' => true, 'bgcolor' => true, 'style' => true ) );
		return wp_kses( (string) $html, $allowed );
	}

	/** Stile inline del corpo, al maggiore formato presente (minimo 17 px), esclusi i titoli. */
	private static function uniforma_tipografia_corpo( $html ) {
		$parts = preg_split( '/(<(?:"[^"]*"|\'[^\']*\'|[^\'">])*>)/u', (string) $html, -1, PREG_SPLIT_DELIM_CAPTURE );
		if ( false === $parts ) return (string) $html;
		$size = 17; $nodes = array(); $in_heading = false;
		$units = array( 'px' => 1, 'pt' => 96 / 72, 'pc' => 16, 'in' => 96, 'cm' => 96 / 2.54, 'mm' => 96 / 25.4, 'rem' => 16, 'em' => 17, '%' => 0.17 );
		foreach ( $parts as $index => $part ) {
			if ( preg_match( '#^</?h[1-6]\b#i', $part ) ) { $in_heading = 0 !== strpos( $part, '</' ); continue; }
			if ( $in_heading || ! preg_match( '#^<(p|div|td|th|li|span|small|a|code|blockquote|ul|ol|strong|em|b|i)\b(.*)>$#is', $part, $tag ) ) continue;
			if ( 'a' === strtolower( $tag[1] ) && preg_match( '/\sclass=["\x27]mi-email-button["\x27]/i', $tag[2] ) ) continue;
			$style = preg_match( '/\sstyle\s*=\s*([\'\"])(.*?)\1/is', $tag[2], $match ) ? html_entity_decode( $match[2], ENT_QUOTES | ENT_HTML5, 'UTF-8' ) : '';
			if ( preg_match_all( '/(?:^|;)\s*font(?:-size)?\s*:\s*([^;]+)/i', $style, $declarations ) ) {
				foreach ( $declarations[1] as $declaration ) {
					if ( preg_match( '/(\d+(?:\.\d+)?)\s*(px|pt|pc|in|cm|mm|rem|em|%)/i', $declaration, $value ) ) $size = max( $size, (float) $value[1] * $units[ strtolower( $value[2] ) ] );
				}
			}
			$nodes[$index] = array( $tag[1], $tag[2], $style );
		}
		// Arrotonda verso l'alto: la normalizzazione non riduce il formato rilevato.
		$size = ceil( round( $size * 100, 6 ) ) / 100;
		$text_style = 'font-family:Arial,Helvetica,sans-serif;font-size:' . $size . 'px;line-height:1.68;';
		foreach ( $nodes as $index => $node ) {
			list( $tag, $attributes, $style ) = $node;
			$remaining = trim( (string) preg_replace( '/(?:^|;)\s*(?:font-family|font-size|line-height)\s*:[^;]*/i', '', $style ), '; ' );
			// Un eventuale shorthand importante conserva peso/corsivo, ma non prevale sulle dimensioni uniformi.
			$inline = preg_match( '/(?:^|;)\s*font\s*:[^;]*!important/i', $remaining ) ? str_replace( ';', ' !important;', $text_style ) : $text_style;
			$inline = ( $remaining ? $remaining . ';' : '' ) . $inline;
			if ( preg_match( '/\sstyle\s*=\s*([\'\"])(.*?)\1/is', $attributes ) ) {
				$attributes = preg_replace_callback( '/\sstyle\s*=\s*([\'\"])(.*?)\1/is', static function () use ( $inline ) { return ' style="' . esc_attr( $inline ) . '"'; }, $attributes, 1 );
			} else $attributes .= ' style="' . esc_attr( $inline ) . '"';
			$parts[$index] = '<' . $tag . $attributes . '>';
		}
		$body = implode( '', $parts );
		return preg_match( '/<(?:html|body)\b/i', (string) $html ) ? $body : '<div style="' . esc_attr( $text_style ) . '">' . $body . '</div>';
	}

	public static function pulsante_email( $label, $url ) {
		$url = esc_url( $url );
		if ( ! $url ) return '';

		return '<a class="mi-email-button" href="' . $url . '" style="display:inline-block;max-width:100%;box-sizing:border-box;overflow-wrap:anywhere;padding:12px 19px;font-family:Arial,Helvetica,sans-serif;font-size:16px;line-height:22px;color:#ffffff;background-color:#151b38;text-decoration:none;font-weight:700;border-radius:8px;">' . esc_html( $label ) . '</a>';
	}

	private static function affianca_pulsanti_email( $first, $second ) {
		return '<div style="margin:20px 0 10px;">'
			. '<span style="display:inline-block;margin:0 10px 10px 0;vertical-align:top;">' . $first . '</span> '
			. '<span style="display:inline-block;margin:0 0 10px;vertical-align:top;">' . $second . '</span>'
			. '</div>';
	}

	public static function componi_html( $istantanea, $codice_html = '' ) {
		if ( 'PUBLIC_BALANCE' === ( $istantanea['layout'] ?? '' ) ) return self::uniforma_tipografia_corpo( (string) ( $istantanea['html'] ?? '' ) );
		if ( 'INSTITUTIONAL' === ( $istantanea['layout'] ?? '' ) ) return self::componi_html_istituzionale( $istantanea );
		$identity = isset( $istantanea['identita'] ) && is_array( $istantanea['identita'] ) ? $istantanea['identita'] : array();
		$email_identity = isset( $istantanea['identita_email'] ) && is_array( $istantanea['identita_email'] ) ? $istantanea['identita_email'] : array();
		$event = isset( $istantanea['evento'] ) && is_array( $istantanea['evento'] ) ? $istantanea['evento'] : array();
		$primary = sanitize_hex_color( $identity['primary_color'] ?? '' ) ?: '#151b38';
		$primary_text = in_array( $identity['primary_text_color'] ?? '', array( '#ffffff', '#000000' ), true ) ? $identity['primary_text_color'] : self::colore_testo_contrasto( $primary );
		$title = sanitize_text_field( (string) ( $event['titolo'] ?? '' ) );
		$communication_title = sanitize_text_field( (string) ( $istantanea['titolo'] ?? $istantanea['oggetto'] ?? $title ) );
		$suffix = ' — ' . $title;
		if ( $title && substr( $communication_title, -strlen( $suffix ) ) === $suffix ) $communication_title = substr( $communication_title, 0, -strlen( $suffix ) );
		$preheader = ! empty( $istantanea['preheader'] ) ? '<div style="display:none;max-height:0;overflow:hidden;opacity:0;color:transparent;mso-hide:all;">' . esc_html( $istantanea['preheader'] ) . '</div>' : '';
		$travel_confirmation = ! empty( $istantanea['travel_confirmation_buttons'] ) || ! empty( $istantanea['travel_driver_confirmation'] );
		$event_button_style = 'display:inline-block;max-width:100%;box-sizing:border-box;overflow-wrap:anywhere;padding:12px 19px;font-family:Arial,Helvetica,sans-serif;font-size:16px;line-height:22px;color:#ffffff;background-color:#151b38;text-decoration:none;font-weight:700;border-radius:8px;';
		$management_button_style = $event_button_style;
		$logo = '';
		if ( ! empty( $identity['logo_url'] ) ) {
			$logo = '<img src="' . esc_url( $identity['logo_url'] ) . '" alt="' . esc_attr( $identity['logo_alt'] ?: ( $identity['nome_attivita'] ?? '' ) ) . '" width="44" height="44" style="display:block;width:44px;height:44px;border:2px solid #ffffff;border-radius:50%;object-fit:cover;background:#ffffff;">';
		}
		$event_banner = ! empty( $event['cover_url'] ) ? '<tr><td background="' . esc_url( $event['cover_url'] ) . '" style="height:210px;background-color:#e4e8ef;background-image:url(\'' . esc_url( $event['cover_url'] ) . '\');background-position:center;background-size:cover;background-repeat:no-repeat;"></td></tr>' : '';
		$event_url = ! empty( $event['url'] ) ? esc_url( $event['url'] ) : '';

		$cta_link = '<a href="' . $event_url . '" style="display:inline-block;padding:8px 0;color:#294c6a;text-decoration:underline;font-family:Arial,Helvetica,sans-serif;font-size:15px;">Visita la pagina dell’evento</a>';
		$cta = $event_url ? '<p style="margin-top:20px;">' . $cta_link . '</p>' : '';
		$reply_to = ! empty( $email_identity['indirizzo_risposte'] ) && is_email( $email_identity['indirizzo_risposte'] ) ? sanitize_email( $email_identity['indirizzo_risposte'] ) : '';
		$assistance = $reply_to ? '<span style="white-space:nowrap;">scrivere a:</span> <a href="mailto:' . esc_attr( $reply_to ) . '" style="color:' . esc_attr( $primary ) . ';text-decoration:none;font-weight:700;">' . esc_html( $reply_to ) . '</a>.' : 'è possibile rispondere direttamente a questa email.';
		$activity_name = sanitize_text_field( (string) ( $identity['nome_attivita'] ?? '' ) );
		$footer_contact = trim( (string) ( $identity['contatto'] ?? '' ) );
		if ( 0 === strcasecmp( $reply_to, $footer_contact ) ) $footer_contact = '';
		$body_html = self::rimuovi_frase_riferimenti( $istantanea['html'] ?? '', true );
		$body = self::uniforma_tipografia_corpo( self::evidenzia_titolo_evento( self::sanitizza_html_email( $body_html ), $title ) );
		
		$management_html = '';
		$management_links = array();
		$management_demo_html = '';
		if ( ! empty( $istantanea['gestione_partecipanti'] ) && is_array( $istantanea['gestione_partecipanti'] ) ) {
			$single_management = 1 === count( $istantanea['gestione_partecipanti'] );
			$management_html = '<table role="presentation" cellspacing="0" cellpadding="0" border="0" style="margin-top:18px;"><tr><td>';
			$shared_car = ! empty( $istantanea['shared_car_confirmation'] );
			if ( $shared_car ) $management_html = '<p>Per annullare una singola partecipazione:</p><ul>';
			foreach ( $istantanea['gestione_partecipanti'] as $item ) {
			$management_label = $single_management ? 'Annulla l’iscrizione' : ( $shared_car ? 'Annulli l’iscrizione di ' : 'Annullamento dell’iscrizione di ' ) . sanitize_text_field( $item['nome'] ?? '' );
				if ( $shared_car ) {
					$management_html .= '<li><a href="' . esc_url( $item['url'] ) . '">' . esc_html( $management_label ) . '</a></li>';
					continue;
				}
				$management_link = $travel_confirmation ? self::pulsante_email( $management_label, $item['url'] ?? '' ) : '<a href="' . esc_url( $item['url'] ?? '' ) . '" style="' . esc_attr( $management_button_style ) . '">' . esc_html( $management_label ) . '</a>';
				if ( '' === $management_link ) continue;
				$management_links[] = $management_link;
				$management_html .= '<table role="presentation" cellspacing="0" cellpadding="0" border="0" style="margin:7px 0;"><tr><td bgcolor="#151b38" style="border-radius:8px;">' . $management_link . '</td></tr></table>';
			}
			$management_html .= $shared_car ? '</ul>' : '</td></tr></table>';
			if ( ! empty( $istantanea['cancellation_demo'] ) ) $management_demo_html = '<p style="font-size:14px;line-height:1.5;">Collegamento dimostrativo: è possibile provare la conferma di cancellazione. Nessuna iscrizione reale verrà modificata.</p>';
			$management_html .= $management_demo_html;
		}
		if ( $travel_confirmation && $event_url && 1 === count( $management_links ) ) {
			$management_html = self::affianca_pulsanti_email( $cta_link, $management_links[0] ) . $management_demo_html;
			$cta = '';
		}
		$status_html = ! empty( $istantanea['status_url'] ) ? '<table role="presentation" cellspacing="0" cellpadding="0" border="0" style="margin-top:20px;"><tr><td bgcolor="#151b38" style="border-radius:12px;"><a href="' . esc_url( $istantanea['status_url'] ) . '" style="' . esc_attr( $event_button_style ) . '">Consulta quota e saldo</a></td></tr></table>' : '';
		$action_url = ! empty( $istantanea['action_url'] ) ? esc_url( $istantanea['action_url'] ) : '';
		$action_label = sanitize_text_field( (string) ( $istantanea['action_label'] ?? 'Collegamento' ) );
		$action_html = $action_url && empty( $istantanea['inline_action'] ) ? '<table role="presentation" cellspacing="0" cellpadding="0" border="0" style="margin-top:20px;"><tr><td bgcolor="#151b38" style="border-radius:12px;"><a href="' . $action_url . '" style="' . esc_attr( $event_button_style ) . '">' . esc_html( $action_label ) . '</a></td></tr></table>' : '';
		$participant_links = empty( $istantanea['cancellation_before_event'] ) ? $cta . $management_html : $management_html . $cta;
		$buttons_html = $action_html . $status_html . $participant_links;
		$actions = array();
		foreach ( (array) ( $istantanea['azioni'] ?? array() ) as $action ) {
			$action_label = 'Pagina dell’evento' === $action['label'] ? 'Visita la pagina dell’evento' : $action['label'];
			$actions[] = 'Pagina dell’evento' === $action['label'] ? '<a href="' . esc_url( $action['url'] ) . '" style="color:#294c6a;text-decoration:underline;">' . esc_html( $action_label ) . '</a>' : self::pulsante_email( $action_label, $action['url'] );
		}
		if ( $travel_confirmation && 2 === count( $actions ) && 'Pagina dell’evento' === $istantanea['azioni'][0]['label'] ) {
			$buttons_html .= self::affianca_pulsanti_email( $actions[0], $actions[1] );
		} else {
			foreach ( $actions as $action_html ) $buttons_html .= '<p>' . $action_html . '</p>';
		}
		$closing = self::chiusura_email( $istantanea );
		$visible_body = html_entity_decode( strip_tags( $body ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		if ( $closing && substr( trim( $visible_body ), -strlen( $closing ) ) === $closing ) $closing = '';
		if ( preg_match( '~A presto!\s*$~u', trim( $visible_body ) ) && 0 === strpos( $closing, "A presto!\n" ) ) $closing = substr( $closing, strlen( "A presto!\n" ) );
		$footer = nl2br( self::testo_identita_html( $closing, $identity ) );
		$code = (string) $codice_html;

		return '<!doctype html><html lang="it"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>' . esc_html( $title ?: 'Comunicazione iscrizione' ) . '</title></head><body style="margin:0;padding:0;background:#f6f8fc;">' . $preheader
			. '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" bgcolor="#f6f8fc" style="width:100%;background:#f6f8fc;"><tr><td align="center" style="padding:24px 12px;">'
			. '<table role="presentation" width="600" cellspacing="0" cellpadding="0" border="0" bgcolor="#ffffff" style="width:100%;max-width:600px;background:#ffffff;border-radius:16px;overflow:hidden;border:1px solid #e4e8ef;">'
			. $event_banner . '<tr><td bgcolor="' . esc_attr( $primary ) . '" style="background:' . esc_attr( $primary ) . ';padding:20px;color:' . esc_attr( $primary_text ) . ';font-family:Arial,Helvetica,sans-serif;">'
			. '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0"><tr>'
			. ( $logo ? '<td width="60" valign="top" style="width:60px;padding-right:12px;">' . $logo . '</td>' : '' )
			 . '<td valign="top">' . ( ! empty( $identity['nome'] ) ? '<div style="font-size:13px;font-weight:700;line-height:1.4;margin-bottom:16px;">' . self::testo_identita_html( $identity['nome'], $identity ) . '</div>' : '' ) . '<div style="font-size:15px;line-height:1.4;opacity:0.9;">' . esc_html( $title ) . '</div>'
			. '<div style="font-family:Georgia,serif;font-size:30px;font-weight:400;line-height:1.18;margin-top:5px;">' . esc_html( $communication_title ?: 'Comunicazione iscrizione' ) . '</div>'
			. ( $activity_name ? '<div style="font-size:13px;line-height:1.4;margin-top:5px;opacity:0.9;">' . esc_html( $activity_name ) . '</div>' : '' )
			. '</td></tr></table></td></tr><tr><td style="padding:26px 22px;background:#ffffff;font-family:Arial,Helvetica,sans-serif;color:#111827;font-size:17px;line-height:1.68;">'
			. $body . $code . $buttons_html
			. '<div style="border-top:1px solid #dbe1e7;margin-top:22px;padding-top:16px;font:14px/1.65 Arial,Helvetica,sans-serif;color:#46556a;">'
			. ( $footer ? '<div style="text-align:right;"><strong>' . $footer . '</strong></div>' : '' )
			. ( ! empty( $identity['dettaglio'] ) ? esc_html( $identity['dettaglio'] ) . '<br>' : '' )
			. ( $footer_contact ? '<a href="mailto:' . esc_attr( $footer_contact ) . '">' . esc_html( $footer_contact ) . '</a><br>' : '' )
			. '<div style="margin-top:12px;"><span>Per assistenza</span> ' . $assistance . '</div>'
			. '</div></td></tr></table>'
			. '</td></tr></table></body></html>';
	}

	private static function componi_html_istituzionale( $snapshot ) {
		$title = sanitize_text_field( (string) ( $snapshot['titolo'] ?? $snapshot['oggetto'] ?? 'Comunicazione di segreteria' ) );
		$event = sanitize_text_field( (string) ( $snapshot['evento']['titolo'] ?? '' ) );
		$body = self::uniforma_tipografia_corpo( self::sanitizza_html_email( $snapshot['html'] ?? '' ) );
		
		$suffix = ' — ' . $event;
		if ( $event && substr( $title, -strlen( $suffix ) ) === $suffix ) $title = substr( $title, 0, -strlen( $suffix ) );
		$actions = '';
		$travel_links = array();
		$travel_confirmation = ! empty( $snapshot['travel_confirmation_buttons'] );
		foreach ( (array) ( $snapshot['azioni'] ?? array() ) as $action ) {
			$url = esc_url( $action['url'] ?? '' ); $label = sanitize_text_field( $action['label'] ?? '' );
			if ( $url && in_array( $label, array( 'Elenco iscritti', 'Pagina dell’evento' ), true ) ) {
				$travel_links[] = '<a href="' . $url . '" style="color:#294c6a;text-decoration:underline;">' . esc_html( $label ) . '</a>';
				continue;
			}
			if ( $url && $label ) {
				if ( $travel_confirmation ) {
					$travel_links[] = self::pulsante_email( $label, $action['url'] );
					continue;
				}
				if ( $actions ) $actions .= '<td width="12" aria-hidden="true" style="width:12px;font-size:0;">&nbsp;</td>';
				$actions .= '<td bgcolor="#151b38" align="center" valign="middle" style="border-radius:7px;"><a href="' . $url . '" style="display:inline-block;max-width:100%;box-sizing:border-box;overflow-wrap:anywhere;padding:12px 19px;font-family:Arial,Helvetica,sans-serif;color:#FFFFFF;text-decoration:none;font-size:16px;line-height:22px;font-weight:700;">' . esc_html( $label ) . '</a></td>';
			}
		}
		if ( $actions ) $actions = '<table role="presentation" cellspacing="0" cellpadding="0" border="0" style="margin-top:14px;"><tr>' . $actions . '</tr></table>';
		if ( 2 === count( $travel_links ) && self::ha_azione_pagina_evento( $snapshot ) ) {
			$actions = self::affianca_pulsanti_email( $travel_links[0], $travel_links[1] );
		} else {
			foreach ( $travel_links as $link ) $actions .= '<div style="margin-top:12px;">' . $link . '</div>';
		}
		
		$preheader = sanitize_text_field( (string) ( $snapshot['preheader'] ?? '' ) );
		return '<!doctype html><html lang="it"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>' . esc_html( $title ) . '</title></head><body style="margin:0;padding:0;background:#F3F4F6;">'
			. ( $preheader ? '<div style="display:none;max-height:0;overflow:hidden;opacity:0;color:transparent;mso-hide:all;">' . esc_html( $preheader ) . '</div>' : '' )
			. '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="background:#F3F4F6;"><tr><td align="center" style="padding:24px 12px;"><table role="presentation" width="600" cellspacing="0" cellpadding="0" border="0" style="width:100%;max-width:600px;background:#FFFFFF;border:1px solid #D1D5DB;border-radius:10px;overflow:hidden;"><tr><td bgcolor="#E5E7EB" style="padding:22px 24px;border-bottom:1px solid #D1D5DB;"><div style="font-family:Arial,Helvetica,sans-serif;color:#374151;font-size:12px;line-height:1.4;font-weight:700;letter-spacing:1.4px;text-transform:uppercase;">Segreteria parrocchiale · Avviso interno</div>' . ( $event ? '<div style="font-family:Arial,Helvetica,sans-serif;color:#4B5563;font-size:14px;line-height:1.5;margin-top:7px;">Evento: ' . esc_html( $event ) . '</div>' : '' ) . '<h1 style="font-family:Arial,Helvetica,sans-serif;color:#111827;font-family:Georgia,serif;font-size:30px;line-height:1.18;margin:7px 0 0;font-weight:400;">' . esc_html( $title ) . '</h1>' . '</td></tr>' . '<tr><td style="padding:24px;font-family:Arial,Helvetica,sans-serif;color:#111827;font-size:17px;line-height:1.68;">' . $body . $actions . '</td></tr></table><div style="font-family:Arial,Helvetica,sans-serif;color:#6B7280;font-size:12px;line-height:1.6;margin-top:14px;text-align:center;">Parrocchia di S. Eugenio · Viale delle Belle Arti 10, Roma</div></td></tr></table></body></html>';
	}

	public static function componi_testo( $istantanea ) {
		if ( 'INSTITUTIONAL' === ( $istantanea['layout'] ?? '' ) ) {
			$parts = array( sanitize_text_field( $istantanea['oggetto'] ?? '' ), ! empty( $istantanea['evento']['titolo'] ) ? 'Evento: ' . sanitize_text_field( $istantanea['evento']['titolo'] ) : '', sanitize_textarea_field( $istantanea['testo'] ?? '' ) );
			
			foreach ( (array) ( $istantanea['azioni'] ?? array() ) as $action ) if ( ! empty( $action['label'] ) && ! empty( $action['url'] ) ) $parts[] = sanitize_text_field( $action['label'] ) . ': ' . esc_url_raw( $action['url'] );
			return html_entity_decode( implode( "\n\n", array_filter( $parts ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		}
		$identity = isset( $istantanea['identita'] ) && is_array( $istantanea['identita'] ) ? $istantanea['identita'] : array();
		$email_identity = isset( $istantanea['identita_email'] ) && is_array( $istantanea['identita_email'] ) ? $istantanea['identita_email'] : array();
		$event = isset( $istantanea['evento'] ) && is_array( $istantanea['evento'] ) ? $istantanea['evento'] : array();
		$action_lines = array();
		foreach ( (array) ( $istantanea['azioni'] ?? array() ) as $action ) $action_lines[] = ( 'Pagina dell’evento' === ( $action['label'] ?? '' ) ? 'Visita la pagina dell’evento' : sanitize_text_field( $action['label'] ) ) . ': ' . esc_url_raw( $action['url'] );
		$management_lines = array();
		$management_items = (array) ( $istantanea['gestione_partecipanti'] ?? array() );
		$single_management = 1 === count( $management_items );
		$shared_car = ! empty( $istantanea['shared_car_confirmation'] );
		foreach ( $management_items as $item ) if ( ! empty( $item['nome'] ) && ! empty( $item['url'] ) ) $management_lines[] = ( $single_management ? 'Annullamento dell’iscrizione' : ( $shared_car ? 'Annulli l’iscrizione di ' : 'Annullamento dell’iscrizione di ' ) . sanitize_text_field( $item['nome'] ) ) . ': ' . esc_url_raw( $item['url'] );
		if ( $shared_car && $management_lines ) array_unshift( $management_lines, 'Per annullare una singola partecipazione:' );
		$body = sanitize_textarea_field( self::rimuovi_frase_riferimenti( (string) ( $istantanea['testo'] ?? '' ) ) );
		$event_url = esc_url_raw( $event['url'] ?? '' );
		$plain_closing = self::chiusura_email( $istantanea );
		if ( $plain_closing && substr( trim( $body ), -strlen( $plain_closing ) ) === $plain_closing ) $plain_closing = '';
		if ( preg_match( '~A presto!\s*$~u', trim( $body ) ) && 0 === strpos( $plain_closing, "A presto!\n" ) ) $plain_closing = substr( $plain_closing, strlen( "A presto!\n" ) );
		$parts = array_filter( array(
			sanitize_text_field( (string) ( $event['titolo'] ?? '' ) ),
			sanitize_text_field( (string) ( $identity['nome_attivita'] ?? '' ) ),
			$body,
			empty( $istantanea['cancellation_before_event'] ) && ! empty( $event['url'] ) ? 'Visita la pagina dell’evento: ' . esc_url_raw( $event['url'] ) : '',
			implode( "\n", $action_lines ),
			$management_lines ? implode( "\n", $management_lines ) : '',
			$management_lines && ! empty( $istantanea['cancellation_demo'] ) ? 'Collegamento dimostrativo: nessuna iscrizione reale verrà modificata.' : '',
			! empty( $istantanea['cancellation_before_event'] ) && ! empty( $event['url'] ) ? 'Visita la pagina dell’evento: ' . esc_url_raw( $event['url'] ) : '',
			! empty( $istantanea['status_url'] ) ? 'Consulta quota e saldo: ' . esc_url_raw( $istantanea['status_url'] ) : '',
			! empty( $istantanea['action_url'] ) && empty( $istantanea['inline_action'] ) ? sanitize_text_field( (string) ( $istantanea['action_label'] ?? 'Collegamento' ) ) . ': ' . esc_url_raw( $istantanea['action_url'] ) : '',
			$plain_closing,
			! empty( $email_identity['indirizzo_risposte'] ) ? 'Per assistenza scrivere a: ' . sanitize_email( $email_identity['indirizzo_risposte'] ) . '.' : 'Per assistenza è possibile rispondere direttamente a questa email.',
		) );
		return html_entity_decode( implode( "\n\n", $parts ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	}

	private static function ha_azione_pagina_evento( array $snapshot ) {
		foreach ( (array) ( $snapshot['azioni'] ?? array() ) as $action ) {
			if ( 'Pagina dell’evento' === ( $action['label'] ?? '' ) && ! empty( $action['url'] ) ) return true;
		}
		return false;
	}

	/** Un collegamento esplicito evita che il client interpreti il nome come un indirizzo geografico. */
	private static function testo_identita_html( $testo, $identity ) {
		$nome = (string) ( $identity['nome'] ?? '' );
		$contatto = (string) ( $identity['contatto'] ?? '' );
		if ( '' === $nome || ! is_email( $contatto ) ) return esc_html( $testo );
		$link = '<a href="mailto:' . esc_attr( $contatto ) . '" style="color:inherit;text-decoration:none;">' . esc_html( $nome ) . '</a>';
		return implode( $link, array_map( 'esc_html', explode( $nome, (string) $testo ) ) );
	}

	/** Il saluto del modello non sostituisce la firma risolta da evento/gruppo. */
	private static function chiusura_email( $istantanea ) {
		$footer = sanitize_textarea_field( (string) ( $istantanea['footer'] ?? '' ) );
		$firma = sanitize_textarea_field( (string) ( $istantanea['identita']['firma'] ?? '' ) );
		$footer = str_replace( self::NOME_SEGRETERIA, self::FIRMA_PAGINA_EVENTO, $footer );
		if ( self::NOME_SEGRETERIA === $firma ) $firma = self::FIRMA_PAGINA_EVENTO;
		if ( $firma && substr( $footer, -strlen( $firma ) ) === $firma ) $firma = '';

		return implode( "\n", array_unique( array_filter( array( $footer, $firma ), static function ( $value ) { return '' !== $value; } ) ) );
	}

	/** Normalizza interruzioni di riga e Markdown nelle istantanee delle email. */
	public static function ripara_istantanea_codifica( $istantanea ) {
		$istantanea = is_array( $istantanea ) ? $istantanea : array();
		foreach ( array( 'html', 'footer' ) as $field ) $istantanea[ $field ] = self::normalizza_interruzioni( $istantanea[ $field ] ?? '' );
		$originale = (string) ( $istantanea['testo'] ?? '' );
		$testo = self::ripara_interruzioni_testo( $originale );
		$markup = false !== strpos( $testo, '**' ) || preg_match( '/\[[^\]]+\]\(https?:\/\/[^)]+\)/u', $testo );
		$html_originale = (string) ( $istantanea['html'] ?? '' );
		$html_corrotto = false !== strpos( $html_originale, '**' );
		$html_ricco = (bool) preg_match( '/<\s*[a-z][^>]*>/i', $html_originale );
		if ( ! $html_ricco && ( $html_corrotto || $markup || $testo !== $originale ) ) {
			$istantanea['html'] = self::testo_email_in_html( $testo );
		} else {
			// Un marcatore spaiato non rende invalido il resto dell'HTML. Il testo
			// semplice puo essere gia stato ripulito: ricostruirlo perderebbe i grassetti.
			$html = self::sanitizza_html_email( $html_originale );
			if ( $html_corrotto || false !== strpos( $html, '[' ) || false !== strpos( $html, '*' ) ) $html = self::ripara_markdown_html( $html );
			$istantanea['html'] = self::uniforma_grafica_corpo( $html );
		}
		$istantanea['testo'] = self::rimuovi_markdown_testo( $testo );
		// Nasconde solo la riga che contiene esattamente il codice ordine interno.
		// Il testo libero dell’organizzatore può legittimamente iniziare con “Codice:”;
		// Il confronto esatto limita la rimozione al codice, senza interpretare lettere n o altre parole.
		$order_code = trim( (string) ( $istantanea['identificativo']['codice'] ?? '' ) );
		if ( empty( $istantanea['preserve_free_code'] ) && '' !== $order_code ) {
			$plain_code = preg_quote( $order_code, '/' );
			$istantanea['testo'] = (string) preg_replace( '/^Codice(?: iscrizione)?:[\t ]*' . $plain_code . '[\t ]*(?:\r?\n)?/imu', '', $istantanea['testo'] );
			$html_code = preg_quote( esc_html( $order_code ), '#' );
			$istantanea['html'] = (string) preg_replace( '#(?:<br\s*/?>)?\s*(?:<strong>)?Codice(?: iscrizione)?:(?:</strong>)?\s*' . $html_code . '\s*(?=<br\s*/?>|</p>)#iu', '', $istantanea['html'] );
		}
		// Le vecchie istantanee possono non avere metadati identificativi. Rimuovi
		// comunque l'etichetta non ambigua "Codice iscrizione", mai il generico "Codice".
		if ( empty( $istantanea['preserve_free_code'] ) ) {
			$istantanea['testo'] = (string) preg_replace( '/^Codice iscrizione:[\t ]*[^\r\n]*(?:\r?\n)?/imu', '', $istantanea['testo'] );
			$istantanea['html'] = (string) preg_replace( '#(?:<br\s*/?>)?\s*(?:<strong>)?Codice iscrizione:(?:</strong>)?[^<]*(?=<br\s*/?>|</p>)#iu', '', $istantanea['html'] );
		}
		return $istantanea;
	}

	private static function ripara_modello_testuale( $settings ) {
		foreach ( array( 'html', 'text', 'footer' ) as $field ) {
			$settings[ $field ] = self::normalizza_interruzioni( $settings[ $field ] ?? '' );
		}
		$originale = (string) ( $settings['text'] ?? '' );
		$testo = self::ripara_interruzioni_testo( $originale );
		$markup = false !== strpos( $testo, '**' ) || preg_match( '/\[[^\]]+\]\(https?:\/\/[^)]+\)/u', $testo );
		$html = (string) ( $settings['html'] ?? '' );
		$html_ricco = (bool) preg_match( '/<\s*[a-z][^>]*>/i', $html );
		$html_corrotto = false !== strpos( $html, '**' );
		if ( ! $html_ricco && ( $html_corrotto || $markup || $testo !== $originale ) ) $settings['html'] = self::testo_email_in_html( $testo );
		elseif ( $html_corrotto ) $settings['html'] = self::ripara_markdown_html( self::sanitizza_html_email( $html ) );
		$settings['text'] = $testo;
		return $settings;
	}

	/** Normalizza solo separatori espliciti, senza interpretare le lettere n nelle parole. */
	private static function normalizza_interruzioni( $testo ) {
		$testo = str_replace( array( "\r\n", "\r", "\\r\\n", "\\n", "\\r" ), "\n", (string) $testo );
		// Hard break Markdown: una barra seguita da un vero LF, mai lettere n nude.
		return str_replace( "\\\n", "\n", $testo );
	}

	private static function ripara_interruzioni_testo( $testo ) {
		$testo = html_entity_decode( $testo, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$testo = self::normalizza_interruzioni( $testo );
		$testo = str_replace( array( "\xC2\xA0", "\xE2\x80\x8B" ), array( ' ', '' ), $testo );
		return trim( $testo );
	}

	private static function testo_email_in_html( $testo ) {
		$html = self::formatta_inline( esc_html( (string) $testo ) );
		return self::sanitizza_html_email( wpautop( $html ) );
	}

	private static function rimuovi_markdown_testo( $testo ) {
		$testo = (string) preg_replace( '/(?<!\*)\*\*\*(?=\S)([^\r\n]+?)\*\*\*(?!\*)/u', '$1', (string) $testo );
		$testo = (string) preg_replace( '/(?<!\*)\*\*(?!\*)(?=\S)([^\r\n]+?)\*\*(?!\*)/u', '$1', $testo );
		$testo = (string) preg_replace( '/(?<![\w*])\*(?=\S)([^*\r\n]*?\S|\S)\*(?![\w*])/u', '$1', $testo );
		return (string) preg_replace( '/\[([^\]]+)\]\((https?:\/\/[^)]+)\)/u', '$1: $2', $testo );
	}

	/** Converte solo i nodi di testo: tag, attributi e formattazione esistenti restano intatti. */
	private static function ripara_markdown_html( $html ) {
		$parts = preg_split( '/(<(?:"[^"]*"|\'[^\']*\'|[^\'">])*>)/u', (string) $html, -1, PREG_SPLIT_DELIM_CAPTURE );
		if ( false === $parts ) return (string) $html;
		$anchor = false;
		foreach ( $parts as &$part ) {
			if ( '' === $part ) continue;
			if ( '<' === $part[0] ) { if ( preg_match( '#^</?a\b#i', $part ) ) $anchor = 0 !== strpos( $part, '</' ); continue; }
			$part = self::formatta_inline( $part, ! $anchor );
		}
		unset( $part );
		return implode( '', $parts );
	}

	private static function evidenzia_titolo_evento( $html, $title ) {
		$title = self::ripara_interruzioni_testo( (string) $title );
		if ( '' === $title ) return (string) $html;
		// Confronta il testo visibile, senza sostituire titoli dentro attributi o URL.
		$parts = preg_split( '/(<[^>]+>)/u', (string) $html, -1, PREG_SPLIT_DELIM_CAPTURE );
		$bold_depth = 0;
		foreach ( $parts as &$part ) {
			if ( isset( $part[0] ) && '<' === $part[0] ) {
				if ( preg_match( '/^<(strong|b)(?:\s|>)/i', $part ) ) ++$bold_depth;
				if ( preg_match( '/^<\/(strong|b)\s*>/i', $part ) ) $bold_depth = max( 0, $bold_depth - 1 );
				continue;
			}
			if ( $bold_depth ) continue;
			$text = html_entity_decode( $part, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
			$text = str_replace( array( "\xC2\xA0", "\xE2\x80\x8B" ), array( ' ', '' ), $text );
			if ( false === strpos( $text, $title ) ) continue;
			$part = implode( '<strong style="font-weight:700;">' . esc_html( $title ) . '</strong>', array_map( 'esc_html', explode( $title, $text ) ) );
		}
		unset( $part );
		return implode( '', $parts );
	}

	private static function url_pubblica_evento( $event_id ) {
		static $resolved = array();
		$event_id = absint( $event_id );
		if ( ! $event_id ) {
			return '';
		}
		if ( array_key_exists( $event_id, $resolved ) ) return $resolved[ $event_id ];
		$page_id = absint( get_post_meta( $event_id, '_mi_registration_page_id', true ) );
		if ( $page_id && 'publish' === get_post_status( $page_id ) ) return $resolved[ $event_id ] = esc_url_raw( get_permalink( $page_id ) );
		return $resolved[ $event_id ] = esc_url_raw( MI_Shortcode::url_iscrizione( $event_id ) );
	}

	public static function salva( $post_id, $post ) {
		if ( ! isset( $_POST['mi_modello_email_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['mi_modello_email_nonce'] ) ), 'mi_salva_modello_email' ) ) {
			return;
		}
		if ( wp_is_post_autosave( $post_id ) || wp_is_post_revision( $post_id ) || ! current_user_can( 'mi_manage_events' ) || ! MI_Access::can_access_event( $post_id ) ) {
			return;
		}
		$input = wp_unslash( $_POST );
		$raw_reply_to = sanitize_text_field( $input['mi_email_reply_to'] ?? '' );
		$raw_recipients = sanitize_textarea_field( $input['mi_email_internal_recipients'] ?? '' );
		$recipient_candidates = array_values( array_filter( array_map( 'trim', preg_split( '/[\r\n,;]+/', $raw_recipients ) ) ) );
		$recipients = array_values( array_filter( array_map( 'sanitize_email', $recipient_candidates ), 'is_email' ) );
		if ( ( $raw_reply_to && ! is_email( $raw_reply_to ) ) || count( $recipient_candidates ) !== count( $recipients ) || count( $recipients ) > 10 ) {
			set_transient( 'mi_email_identity_error_' . get_current_user_id(), '1', MINUTE_IN_SECONDS );
			return;
		}
		$settings = array(
			'enabled'   => isset( $input['mi_email_enabled'] ) ? '1' : '0',
			'sender_name' => self::pulisci_riga( $input['mi_email_sender_name'] ?? '', 120 ),
			'reply_to'    => $raw_reply_to ? sanitize_email( $raw_reply_to ) : '',
			'internal_recipients' => $recipients,
			'subject'   => self::pulisci_riga( $input['mi_email_subject'] ?? '', 180 ),
			'preheader' => self::pulisci_riga( $input['mi_email_preheader'] ?? '', 240 ),
			'html'      => self::uniforma_grafica_corpo( self::sanitizza_html_email( $input['mi_email_html'] ?? '' ) ),
			'text'      => sanitize_textarea_field( $input['mi_email_text'] ?? '' ),
			'footer'    => sanitize_textarea_field( $input['mi_email_footer'] ?? '' ),
		);
		$email_style = array();
		if ( ! empty( $input['mi_email_event_identity_enabled'] ) ) $email_style = array( 'identity_name' => $input['mi_email_event_identity_name'] ?? '', 'identity_detail' => $input['mi_email_event_identity_detail'] ?? '', 'contact_email' => $input['mi_email_event_contact'] ?? '', 'signature' => $input['mi_email_event_signature'] ?? '' );
		if ( ! empty( $input['mi_email_event_colors_enabled'] ) ) $email_style = array_merge( $email_style, array( 'primary_color' => $input['mi_email_event_primary'] ?? '', 'secondary_color' => $input['mi_email_event_secondary'] ?? '' ) );
		if ( ! empty( $input['mi_email_event_banner_enabled'] ) ) $email_style['banner_url'] = $input['mi_email_event_banner'] ?? '';
		$email_style = self::logo_override( $email_style, $input['mi_email_event_logo_mode'] ?? null, get_post_meta( $post_id, '_mi_email_style', true ) );
		$email_style = self::sanitizza_stile( $email_style );
		$settings = self::aggiorna_segnaposto( $settings );
		$unknown = self::trova_segnaposto_non_ammessi( $settings );
		if ( $unknown ) {
			set_transient( 'mi_email_placeholder_error_' . get_current_user_id(), implode( ', ', $unknown ), MINUTE_IN_SECONDS );
			return;
		}
		if ( $email_style ) update_post_meta( $post_id, '_mi_email_style', wp_slash( $email_style ) ); else delete_post_meta( $post_id, '_mi_email_style' );
		foreach ( array( 'html', 'text', 'footer' ) as $field ) $settings[ $field ] = self::normalizza_interruzioni( $settings[ $field ] );
		// update_post_meta applica wp_unslash: proteggere i dati già decodificati.
		update_post_meta( $post_id, '_mi_email_template', wp_slash( $settings ) );
	}

	public static function valida_testo_portale( $event_id, $subject, $text, $pricing_mode = '' ) {
		$settings = self::prepara_testo_portale( $event_id, $subject, $text, $pricing_mode );
		return is_wp_error( $settings ) ? $settings : true;
	}

	/** Salva dalla procedura guidata soltanto oggetto e testo, conservando le altre impostazioni email. */
	public static function salva_testo_portale( $event_id, $subject, $text ) {
		$settings = self::prepara_testo_portale( $event_id, $subject, $text );
		if ( is_wp_error( $settings ) ) return $settings;
		update_post_meta( $event_id, '_mi_email_template', wp_slash( $settings ) );
		return true;
	}

	private static function prepara_testo_portale( $event_id, $subject, $text, $pricing_mode = '' ) {
		$settings = self::impostazioni( $event_id );
		$saved = get_post_meta( $event_id, '_mi_email_template', true );
		$saved = is_array( $saved ) ? $saved : array();
		$saved_text = self::ripara_interruzioni_testo( (string) ( $saved['text'] ?? '' ) );
		$saved_html = (string) ( $saved['html'] ?? '' );
		$generated_saved_html = self::uniforma_grafica_corpo( self::testo_email_in_html( $saved_text ) );
		$html_is_custom = '' !== trim( $saved_html ) && $saved_html !== $generated_saved_html;
		$settings['enabled'] = '1';
		$settings['subject'] = self::pulisci_riga( wp_unslash( $subject ), 180 );
		$settings['text'] = mb_substr( sanitize_textarea_field( wp_unslash( $text ) ), 0, 5000 );
		$settings['text'] = self::ripara_interruzioni_testo( $settings['text'] );
		$saved_pricing_mode = $pricing_mode ?: get_post_meta( $event_id, '_mi_pricing_mode', true );
		if ( 'ZERO' === strtoupper( (string) $saved_pricing_mode ) ) $settings['text'] = self::rimuovi_riferimenti_pagamento_gratuito( $settings['text'] );
		// La procedura guidata espone solo oggetto e testo. Conserva l'HTML ricco configurato
		// nell'editor; rigenera il corpo soltanto per i modelli gestiti dal wizard.
		if ( ! $html_is_custom ) $settings['html'] = self::uniforma_grafica_corpo( self::testo_email_in_html( $settings['text'] ) );
		if ( ! $settings['subject'] || ! $settings['text'] ) return new WP_Error( 'mi_email_vuota', 'Oggetto e testo dell’email non possono essere vuoti.' );
		$settings = self::aggiorna_segnaposto( $settings );
		$unknown = self::trova_segnaposto_non_ammessi( $settings );
		if ( $unknown ) return new WP_Error( 'mi_email_segnaposto', 'Elimina i segnaposto non riconosciuti: ' . implode( ', ', $unknown ) . '.' );
		return $settings;
	}

	/** Nei gratuiti i blocchi economici non devono raggiungere né l’email né la sua anteprima. */
	public static function rimuovi_riferimenti_pagamento_gratuito( $template, $html = false ) {
		$placeholders = array( '{{ordine.riepilogo_economico}}', '{{pagamento.istruzioni}}', '{{pagamento.scadenza}}', '{{pagamento.causale}}', '{{pagamento.saldo}}', '{{pagamento.importo_dovuto}}', '{{pagamento.riepilogo}}', '{{pagamento.scelta}}', '{{pagamento.link_carta}}' );
		$template = self::normalizza_interruzioni( $template );
		if ( $html ) {
			return (string) preg_replace_callback( '#<p\\b[^>]*>.*?</p>#is', static function ( $match ) use ( $placeholders ) {
				foreach ( $placeholders as $placeholder ) if ( false !== strpos( $match[0], $placeholder ) ) return '';
				return $match[0];
			}, $template );
		}
		$lines = preg_split( '/\\r?\\n/', $template );
		$lines = array_filter( $lines, static function ( $line ) use ( $placeholders ) {
			foreach ( $placeholders as $placeholder ) if ( false !== strpos( $line, $placeholder ) ) return false;
			return true;
		} );
		// Separatore reale: "\\n" letterale perde la barra nel salvataggio WordPress.
		return trim( preg_replace( "/\n{3,}/", "\n\n", implode( "\n", $lines ) ) );
	}

	public static function mostra_avviso() {
		$identity_key = 'mi_email_identity_error_' . get_current_user_id();
		if ( get_transient( $identity_key ) ) {
			delete_transient( $identity_key );
			echo '<div class="notice notice-error"><p>Identità email non aggiornata: controlla l’indirizzo per le risposte e i destinatari interni, fino a un massimo di 10 indirizzi validi.</p></div>';
		}
		$key = 'mi_email_placeholder_error_' . get_current_user_id();
		$unknown = get_transient( $key );
		if ( ! $unknown ) {
			return;
		}
		delete_transient( $key );
		echo '<div class="notice notice-error"><p>Modello email non aggiornato: segnaposto non ammessi: <code>' . esc_html( $unknown ) . '</code>.</p></div>';
	}

	private static function pulisci_riga( $value, $maximum ) {
		$value = sanitize_text_field( $value );
		return function_exists( 'mb_substr' ) ? mb_substr( $value, 0, $maximum ) : substr( $value, 0, $maximum );
	}

	private static function trova_segnaposto_non_ammessi( $settings ) {
		$found = array();
		foreach ( $settings as $value ) {
			if ( is_string( $value ) && preg_match_all( '/{{[^{}]+}}/', $value, $matches ) ) {
				$found = array_merge( $found, $matches[0] );
			}
		}
		return array_values( array_diff( array_unique( $found ), self::segnaposto_ammessi() ) );
	}

	private static function renderizza( $template, $values ) {
		$clean_values = array_map(
			static function ( $value ) {
				return sanitize_text_field( (string) $value );
			},
			$values
		);
		return strtr( (string) $template, $clean_values );
	}

	private static function renderizza_html( $template, $values ) {
		$escaped_values = array_map(
			static function ( $value ) {
				return esc_html( sanitize_text_field( (string) $value ) );
			},
			$values
		);
		return strtr( (string) $template, $escaped_values );
	}

	private static function colore_testo_contrasto( $background ) {
		$hex = ltrim( (string) sanitize_hex_color( $background ), '#' );
		if ( 6 !== strlen( $hex ) ) {
			return '#ffffff';
		}
		$channels = array( hexdec( substr( $hex, 0, 2 ) ), hexdec( substr( $hex, 2, 2 ) ), hexdec( substr( $hex, 4, 2 ) ) );
		$channels = array_map( static function ( $channel ) {
			$value = $channel / 255;
			return $value <= 0.03928 ? $value / 12.92 : pow( ( $value + 0.055 ) / 1.055, 2.4 );
		}, $channels );
		$luminance = 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
		$white_contrast = 1.05 / ( $luminance + 0.05 );
		return $white_contrast >= 4.5 ? '#ffffff' : '#000000';
	}

	private static function formatta_importo( $cents ) {
		return number_format( max( 0, (int) $cents ) / 100, 2, ',', '.' ) . ' €';
	}

	private static function formatta_data_locale( $value ) {
		if ( ! $value || ! preg_match( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', (string) $value ) ) {
			return '';
		}
		$date = DateTimeImmutable::createFromFormat( '!Y-m-d\TH:i', (string) $value, wp_timezone() );
		return $date ? wp_date( 'd/m/Y, H:i', $date->getTimestamp(), wp_timezone() ) : '';
	}
}

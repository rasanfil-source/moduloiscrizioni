<?php

defined( 'ABSPATH' ) || exit;

/** Methods retain the scope of the hosting class. */
trait MI_Email_Html_Composition {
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
		$text_style = 'font-family:Arial,Helvetica,sans-serif;font-size:17px;line-height:1.68;';
		$in_heading = false;
		foreach ( $parts as $index => $part ) {
			if ( preg_match( '#^</?h[1-6]\b#i', $part ) ) { $in_heading = 0 !== strpos( $part, '</' ); continue; }
			if ( $in_heading || ! preg_match( '#^<(p|div|td|th|li|span|small|a|code|blockquote|ul|ol)\b(.*)>$#is', $part, $tag ) ) continue;
			if ( in_array( strtolower( $tag[1] ), array( 'a', 'td' ), true ) && preg_match( '/\sclass=["\x27]mi-email-button["\x27]/i', $tag[2] ) ) continue;
			$style = preg_match( '/\sstyle\s*=\s*([\'\"])(.*?)\1/is', $tag[2], $match ) ? html_entity_decode( $match[2], ENT_QUOTES | ENT_HTML5, 'UTF-8' ) : '';
			list( , $tag, $attributes ) = $tag;
			$inline_style = $text_style;
			if ( 'small' === strtolower( $tag ) ) $inline_style = 'font-family:Arial,Helvetica,sans-serif;font-size:15px;line-height:1.5;';
			if ( 'code' === strtolower( $tag ) ) $inline_style = 'font-family:Consolas,monospace;font-size:16px;line-height:1.5;overflow-wrap:anywhere;word-break:break-all;';
			$remaining = trim( (string) preg_replace( '/(?:^|;)\s*(?:font-family|font-size|line-height)\s*:[^;]*/i', '', $style ), '; ' );
			// Un eventuale shorthand importante conserva peso/corsivo, ma non prevale sulle dimensioni uniformi.
			$inline = preg_match( '/(?:^|;)\s*font\s*:[^;]*!important/i', $remaining ) ? str_replace( ';', ' !important;', $inline_style ) : $inline_style;
			$inline = ( $remaining ? $remaining . ';' : '' ) . $inline;
			if ( preg_match( '/\sstyle\s*=\s*([\'\"])(.*?)\1/is', $attributes ) ) {
				$attributes = preg_replace_callback( '/\sstyle\s*=\s*([\'\"])(.*?)\1/is', static function () use ( $inline ) { return ' style="' . esc_attr( $inline ) . '"'; }, $attributes, 1 );
			} else $attributes .= ' style="' . esc_attr( $inline ) . '"';
			$parts[$index] = '<' . $tag . $attributes . '>';
		}
		$body = implode( '', $parts );
		return preg_match( '/<(?:html|body)\b/i', (string) $html ) ? $body : '<div style="' . esc_attr( $text_style ) . '">' . $body . '</div>';
	}

	public static function riepilogo_email( array $rows ) {
		$html = '<table width="100%" cellspacing="0" cellpadding="0" style="border-collapse:collapse;table-layout:fixed;margin:12px 0;color:#111827;background-color:#f0f3f7;">';
		foreach ( $rows as $label => $value ) {
			$html .= '<tr><th scope="row" style="padding:8px;text-align:left;overflow-wrap:anywhere;">' . esc_html( $label ) . '</th><td style="padding:8px;text-align:right;overflow-wrap:anywhere;">' . str_replace( ' €', '&nbsp;€', esc_html( $value ) ) . '</td></tr>';
		}
		return $html . '</table>';
	}

	public static function pulsante_email( $label, $url, $color = '' ) {
		$url = esc_url( $url );
		if ( ! $url ) return '';

		$color = sanitize_hex_color( $color ) ?: '#151b38';
		return '<table role="presentation" cellspacing="0" cellpadding="0" border="0" style="margin:12px 0;"><tr><td class="mi-email-button" bgcolor="' . esc_attr( $color ) . '" style="padding:12px 19px;border-radius:8px;background-color:' . esc_attr( $color ) . ';">'
			. '<a class="mi-email-button" href="' . $url . '" style="display:block;overflow-wrap:anywhere;font-family:Arial,Helvetica,sans-serif;font-size:16px;line-height:22px;color:' . self::colore_testo_contrasto( $color ) . ';text-decoration:none;font-weight:700;">' . str_replace( ' €', '&nbsp;€', esc_html( $label ) ) . '</a></td></tr></table>';
	}

	private static function affianca_pulsanti_email( $first, $second ) {
		return '<div style="margin:20px 0 10px;">'
			. '<div style="display:inline-block;margin:0 10px 10px 0;vertical-align:top;">' . $first . '</div> '
			. '<div style="display:inline-block;margin:0 0 10px;vertical-align:top;">' . $second . '</div>'
			. '</div>';
	}

	public static function componi_html( $istantanea, $codice_html = '' ) {
		if ( isset( $istantanea['html'] ) ) $istantanea['html'] = MI_Email_Copy::dopo_saluto( $istantanea['html'] );
		if ( 'PUBLIC_BALANCE' === ( $istantanea['layout'] ?? '' ) && preg_match( '/<(?:html|body)\b/i', $istantanea['html'] ?? '' ) ) return self::uniforma_tipografia_corpo( $istantanea['html'] );
		if ( 'INSTITUTIONAL' === ( $istantanea['layout'] ?? '' ) ) return self::componi_html_istituzionale( $istantanea );
		$identity = isset( $istantanea['identita'] ) && is_array( $istantanea['identita'] ) ? $istantanea['identita'] : array();
		$confirmation = ! empty( $istantanea['conferma_iscrizione'] );
		$email_identity = isset( $istantanea['identita_email'] ) && is_array( $istantanea['identita_email'] ) ? $istantanea['identita_email'] : array();
		$event = isset( $istantanea['evento'] ) && is_array( $istantanea['evento'] ) ? $istantanea['evento'] : array();
		$primary = sanitize_hex_color( $identity['primary_color'] ?? '' ) ?: '#151b38';
		$primary_text = in_array( $identity['primary_text_color'] ?? '', array( '#ffffff', '#000000' ), true ) ? $identity['primary_text_color'] : self::colore_testo_contrasto( $primary );
		$title = sanitize_text_field( (string) ( $event['titolo'] ?? '' ) );
		$communication_title = sanitize_text_field( (string) ( $istantanea['titolo'] ?? $istantanea['oggetto'] ?? $title ) );
		$suffix = ' — ' . $title;
		if ( $title && substr( $communication_title, -strlen( $suffix ) ) === $suffix ) $communication_title = substr( $communication_title, 0, -strlen( $suffix ) );
		$preheader = $istantanea['preheader'] ?? '';
		$travel_confirmation = ! empty( $istantanea['travel_confirmation_buttons'] ) || ! empty( $istantanea['travel_driver_confirmation'] );
		$cta_color = sanitize_hex_color( $identity['secondary_color'] ?? '' ) ?: '#151b38';

		$management_button_style = 'display:block;padding:10px 0;font-size:16px;color:#294c6a;text-decoration:underline;';
		$logo = '';
		if ( ! empty( $identity['logo_url'] ) ) {
			$logo = '<img src="' . esc_url( $identity['logo_url'] ) . '" alt="' . esc_attr( $identity['logo_alt'] ?: ( $identity['nome_attivita'] ?? '' ) ) . '" width="44" style="display:block;width:44px;height:auto;border:2px solid #ffffff;border-radius:50%;object-fit:cover;background:#ffffff;">';
		}
		if ( defined( 'MI_PLUGIN_URL' ) && ( $event['cover_url'] ?? '' ) === MI_PLUGIN_URL . 'assets/email-banner-default.svg' ) {
			$event['cover_url'] = MI_PLUGIN_URL . 'assets/email-banner-default.png';
		}
		$event_banner = ! empty( $event['cover_url'] ) ? '<tr><td><img src="' . esc_url( $event['cover_url'] ) . '" alt="' . esc_attr( $title ) . '" width="600" style="display:block;width:100%;max-width:600px;height:auto;border:0;"></td></tr>' : '';
		$event_url = ! empty( $event['url'] ) ? esc_url( $event['url'] ) : '';

		$cta_link = '<a href="' . $event_url . '" style="display:inline-block;padding:8px 0;color:#294c6a;text-decoration:underline;font-family:Arial,Helvetica,sans-serif;font-size:15px;">Visitare la pagina dell’evento</a>';
		$cta = $event_url ? '<p style="margin-top:20px;">' . $cta_link . '</p>' : '';
		$reply_to = ! empty( $email_identity['indirizzo_risposte'] ) && is_email( $email_identity['indirizzo_risposte'] ) ? sanitize_email( $email_identity['indirizzo_risposte'] ) : '';
		$assistance = $reply_to ? '<span style="overflow-wrap:anywhere;">scrivere a:</span> <a href="mailto:' . esc_attr( $reply_to ) . '" style="color:#294c6a;text-decoration:none;font-weight:700;">' . esc_html( $reply_to ) . '</a>.' : 'è possibile rispondere direttamente a questa email.';
		$activity_name = sanitize_text_field( (string) ( $identity['nome_attivita'] ?? '' ) );
		$footer_contact = trim( (string) ( $identity['contatto'] ?? '' ) );
		if ( ! is_email( $footer_contact ) || 0 === strcasecmp( $reply_to, $footer_contact ) ) $footer_contact = '';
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
				$management_label = $single_management ? 'Annullare l’iscrizione' : 'Annullare la partecipazione di ' . sanitize_text_field( $item['nome'] ?? '' );
				if ( $shared_car ) {
					$management_html .= '<li><a href="' . esc_url( $item['url'] ) . '">' . esc_html( $management_label ) . '</a></li>';
					continue;
				}
				$management_link = '<a href="' . esc_url( $item['url'] ?? '' ) . '" style="' . esc_attr( $management_button_style ) . '">' . esc_html( $management_label ) . '</a>';
				if ( '' === $management_link ) continue;
				$management_links[] = $management_link;
				$management_html .= $management_link;
			}
			$management_html .= $shared_car ? '</ul>' : '</td></tr></table>';
			if ( ! empty( $istantanea['cancellation_demo'] ) ) $management_demo_html = '<p style="font-size:14px;line-height:1.5;">Collegamento dimostrativo: è possibile provare la conferma di cancellazione. Nessuna iscrizione reale verrà modificata.</p>';
			$management_html .= $management_demo_html;
		}
		if ( $travel_confirmation && $event_url && 1 === count( $management_links ) ) {
			$management_html = self::affianca_pulsanti_email( $cta_link, $management_links[0] ) . $management_demo_html;
			$cta = '';
		}
		$status_html = ! empty( $istantanea['status_url'] ) ? self::pulsante_email( 'Consultare quota e saldo', $istantanea['status_url'], $cta_color ) : '';
		$action_url = ! empty( $istantanea['action_url'] ) ? esc_url( $istantanea['action_url'] ) : '';
		$action_label = sanitize_text_field( (string) ( $istantanea['action_label'] ?? 'Collegamento' ) );
		$action_html = $action_url && empty( $istantanea['inline_action'] ) ? self::pulsante_email( $action_label, $istantanea['action_url'], $cta_color ) : '';
		$participant_links = empty( $istantanea['cancellation_before_event'] ) ? $cta . $management_html : $management_html . $cta;
		$buttons_html = $action_html . $status_html . $participant_links;
		$actions = array();
		foreach ( (array) ( $istantanea['azioni'] ?? array() ) as $action ) {
			$action_label = 'Pagina dell’evento' === $action['label'] ? 'Visitare la pagina dell’evento' : $action['label'];
			$actions[] = ( 'Pagina dell’evento' === $action['label'] || str_starts_with( $action_label, 'Annulla' ) ) ? '<a href="' . esc_url( $action['url'] ) . '" style="color:#294c6a;text-decoration:underline;">' . esc_html( $action_label ) . '</a>' : self::pulsante_email( $action_label, $action['url'], $cta_color );
		}
		if ( $travel_confirmation && 2 === count( $actions ) && 'Pagina dell’evento' === $istantanea['azioni'][0]['label'] ) {
			$buttons_html .= self::affianca_pulsanti_email( $actions[0], $actions[1] );
		} else {
			foreach ( $actions as $action_html ) $buttons_html .= '<div>' . $action_html . '</div>';
		}
		$closing = self::chiusura_email( $istantanea );
		$visible_body = html_entity_decode( strip_tags( $body ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		if ( $closing && substr( trim( $visible_body ), -strlen( $closing ) ) === $closing ) $closing = '';
		if ( preg_match( '~A presto!\s*$~u', trim( $visible_body ) ) && 0 === strpos( $closing, "A presto!\n" ) ) $closing = substr( $closing, strlen( "A presto!\n" ) );
		$footer = nl2br( self::testo_identita_html( $closing, $identity ) );
		$code = (string) $codice_html;
		if ( $confirmation ) {
			$body = ( $istantanea['avviso_prova_html'] ?? '' ) . self::uniforma_tipografia_corpo( self::blocchi_conferma( $istantanea, true ) ) . $body;
			$buttons_html = self::collegamenti_conferma( $istantanea, true );
			$footer = nl2br( esc_html( self::chiusura_email( $istantanea ) ) );
			if ( $reply_to ) $footer .= '<br><a href="mailto:' . esc_attr( $reply_to ) . '" style="color:#294c6a;text-decoration:underline;">' . esc_html( $reply_to ) . '</a>';
			$footer_contact = '';
		}

			$header = '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0"><tr>'
			. ( $logo ? '<td width="60" valign="top" style="width:60px;padding-right:12px;">' . $logo . '</td>' : '' )
			 . '<td valign="top">' . ( ! empty( $identity['nome'] ) ? '<div style="font-size:13px;font-weight:700;line-height:1.4;margin-bottom:16px;">' . self::testo_identita_html( $identity['nome'], $identity, $primary_text ) . '</div>' : '' ) . ( $confirmation ? '' : '<div style="font-size:15px;line-height:1.4;">' . esc_html( $title ) . '</div>' )
			. '<h1 style="font-family:Georgia,serif;font-size:24px;font-weight:400;line-height:1.18;margin:5px 0 0;">' . esc_html( $communication_title ?: 'Comunicazione iscrizione' ) . '</h1>'
			. ( $activity_name ? '<div style="font-size:13px;line-height:1.4;margin-top:5px;">' . esc_html( $activity_name ) . '</div>' : '' )
			. '</td></tr></table>';
			$closing = '<div style="border-top:1px solid #dbe1e7;margin-top:22px;padding-top:16px;font:14px/1.65 Arial,Helvetica,sans-serif;color:#46556a;">'
			. ( $footer ? ( $confirmation ? '<div style="text-align:left;">' . $footer . '</div>' : '<div style="text-align:left;"><strong>' . $footer . '</strong></div>' ) : '' )
			. ( ! $confirmation && ! empty( $identity['dettaglio'] ) ? esc_html( $identity['dettaglio'] ) . '<br>' : '' )
			. ( $footer_contact ? '<a href="mailto:' . esc_attr( $footer_contact ) . '">' . esc_html( $footer_contact ) . '</a><br>' : '' )
			. ( $confirmation ? '' : '<div style="margin-top:12px;"><span>Per assistenza</span> ' . $assistance . '</div>' )
			. '</div>';
		return self::email_document( $title, $preheader, $header, $body . $code, $buttons_html, $closing, $event_banner, $primary, $primary_text );
	}

	private static function componi_html_istituzionale( $snapshot ) {
		$cta_color = sanitize_hex_color( $snapshot['identita']['secondary_color'] ?? '' ) ?: '#151b38';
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
			if ( $url && ( str_starts_with( $label, 'Annulla' ) || in_array( $label, array( 'Elenco iscritti', 'Pagina dell’evento' ), true ) ) ) {
				$travel_links[] = '<a href="' . $url . '" style="color:#294c6a;text-decoration:underline;">' . esc_html( $label ) . '</a>';
				continue;
			}
			if ( $url && $label ) {
				if ( $travel_confirmation ) {
					$travel_links[] = self::pulsante_email( $label, $action['url'], $cta_color );
					continue;
				}
				if ( $actions ) $actions .= '<td width="12" aria-hidden="true" style="width:12px;font-size:0;">&nbsp;</td>';
				$actions .= '<td align="center" valign="middle">' . self::pulsante_email( $label, $action['url'], $cta_color ) . '</td>';
			}
		}
		if ( $actions ) $actions = '<table role="presentation" cellspacing="0" cellpadding="0" border="0" style="margin-top:14px;"><tr>' . $actions . '</tr></table>';
		if ( 2 === count( $travel_links ) && self::ha_azione_pagina_evento( $snapshot ) ) {
			$actions .= self::affianca_pulsanti_email( $travel_links[0], $travel_links[1] );
		} else {
			foreach ( $travel_links as $link ) $actions .= '<div style="margin-top:12px;">' . $link . '</div>';
		}
		
		$header = '<div style="font-size:13px;font-weight:700;">Segreteria parrocchiale · Avviso interno</div>'
			. ( $event ? '<div style="margin-top:7px;">Evento: ' . esc_html( $event ) . '</div>' : '' )
			. '<h1 style="font-family:Georgia,serif;font-size:24px;font-weight:400;margin:7px 0 0;">' . esc_html( $title ) . '</h1>';
		$closing = '<div style="border-top:1px solid #dbe1e7;margin-top:22px;padding-top:16px;font-size:14px;color:#46556a;">'
			. ( ! empty( $snapshot['footer'] ) ? '<p>' . esc_html( $snapshot['footer'] ) . '</p>' : '' )
			. esc_html( MI_Organization::value( 'name' ) . ' · ' . MI_Organization::value( 'address' ) ) . '</div>';
		return self::email_document( $title, $snapshot['preheader'] ?? '', $header, $body, $actions, $closing, '', '#e5e7eb', '#111827' );
	}

	private static function email_document( $title, $preheader, $header, $body, $actions, $closing, $banner, $primary, $primary_text ) {
		$preview = $preheader ? '<div style="display:none;max-height:0;overflow:hidden;opacity:0;color:transparent;mso-hide:all;">' . esc_html( $preheader ) . '</div>' : '';
		return '<!doctype html><html lang="it"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>' . esc_html( $title ?: 'Comunicazione iscrizione' ) . '</title></head><body style="margin:0;padding:0;background:#f6f8fc;">' . $preview
			. '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" bgcolor="#f6f8fc"><tr><td align="center" style="padding:24px 12px;">'
			. '<table role="presentation" width="600" cellspacing="0" cellpadding="0" border="0" bgcolor="#ffffff" style="width:100%;max-width:600px;table-layout:fixed;background:#ffffff;border-radius:16px;overflow:hidden;border:1px solid #e4e8ef;">'
			. $banner . '<tr><td bgcolor="' . esc_attr( $primary ) . '" style="background:' . esc_attr( $primary ) . ';padding:20px;color:' . esc_attr( $primary_text ) . ';font-family:Arial,Helvetica,sans-serif;">' . $header . '</td></tr>'
			. '<tr><td style="padding:26px 22px;background:#ffffff;font-family:Arial,Helvetica,sans-serif;color:#111827;font-size:17px;line-height:1.68;">'
			. $body . $actions . $closing . '</td></tr></table></td></tr></table></body></html>';
	}

	public static function componi_testo( $istantanea ) {
		if ( isset( $istantanea['testo'] ) ) $istantanea['testo'] = MI_Email_Copy::dopo_saluto( $istantanea['testo'] );
		if ( ! empty( $istantanea['conferma_iscrizione'] ) ) {
			$closing = self::chiusura_email( $istantanea );
			$contact = sanitize_email( $istantanea['identita_email']['indirizzo_risposte'] ?? '' );
			if ( $contact ) $closing .= "\n" . $contact;
			$parts = array( $istantanea['avviso_prova_testo'] ?? '', $istantanea['titolo'] ?? 'Iscrizione registrata', self::blocchi_conferma( $istantanea, false ), $istantanea['testo'] ?? '', self::collegamenti_conferma( $istantanea, false ), $closing );
			return html_entity_decode( implode( "\n\n", array_filter( $parts ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		}
		if ( 'INSTITUTIONAL' === ( $istantanea['layout'] ?? '' ) ) {
			$parts = array( sanitize_text_field( $istantanea['oggetto'] ?? '' ), ! empty( $istantanea['evento']['titolo'] ) ? 'Evento: ' . sanitize_text_field( $istantanea['evento']['titolo'] ) : '', sanitize_textarea_field( $istantanea['testo'] ?? '' ) );
			
			foreach ( (array) ( $istantanea['azioni'] ?? array() ) as $action ) if ( ! empty( $action['label'] ) && ! empty( $action['url'] ) ) $parts[] = sanitize_text_field( $action['label'] ) . ': ' . esc_url_raw( $action['url'] );
			$parts[] = sanitize_textarea_field( $istantanea['footer'] ?? '' );
			return html_entity_decode( implode( "\n\n", array_filter( $parts ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		}
		$identity = isset( $istantanea['identita'] ) && is_array( $istantanea['identita'] ) ? $istantanea['identita'] : array();
		$email_identity = isset( $istantanea['identita_email'] ) && is_array( $istantanea['identita_email'] ) ? $istantanea['identita_email'] : array();
		$event = isset( $istantanea['evento'] ) && is_array( $istantanea['evento'] ) ? $istantanea['evento'] : array();
		$action_lines = array();
		foreach ( (array) ( $istantanea['azioni'] ?? array() ) as $action ) $action_lines[] = ( 'Pagina dell’evento' === ( $action['label'] ?? '' ) ? 'Visitare la pagina dell’evento' : sanitize_text_field( $action['label'] ) ) . ': ' . esc_url_raw( $action['url'] );
		$management_lines = array();
		$management_items = (array) ( $istantanea['gestione_partecipanti'] ?? array() );
		$single_management = 1 === count( $management_items );
		$shared_car = ! empty( $istantanea['shared_car_confirmation'] );
		foreach ( $management_items as $item ) if ( ! empty( $item['nome'] ) && ! empty( $item['url'] ) ) $management_lines[] = ( $single_management ? 'Annullare l’iscrizione' : 'Annullare la partecipazione di ' . sanitize_text_field( $item['nome'] ) ) . ': ' . esc_url_raw( $item['url'] );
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
			empty( $istantanea['cancellation_before_event'] ) && ! empty( $event['url'] ) ? 'Visitare la pagina dell’evento: ' . esc_url_raw( $event['url'] ) : '',
			implode( "\n", $action_lines ),
			$management_lines ? implode( "\n", $management_lines ) : '',
			$management_lines && ! empty( $istantanea['cancellation_demo'] ) ? 'Collegamento dimostrativo: nessuna iscrizione reale verrà modificata.' : '',
			! empty( $istantanea['cancellation_before_event'] ) && ! empty( $event['url'] ) ? 'Visitare la pagina dell’evento: ' . esc_url_raw( $event['url'] ) : '',
			! empty( $istantanea['status_url'] ) ? 'Consultare quota e saldo: ' . esc_url_raw( $istantanea['status_url'] ) : '',
			! empty( $istantanea['action_url'] ) && empty( $istantanea['inline_action'] ) ? sanitize_text_field( (string) ( $istantanea['action_label'] ?? 'Collegamento' ) ) . ': ' . esc_url_raw( $istantanea['action_url'] ) : '',
			$plain_closing,
			! empty( $email_identity['indirizzo_risposte'] ) ? 'Per assistenza scrivere a: ' . sanitize_email( $email_identity['indirizzo_risposte'] ) . '.' : 'Per assistenza è possibile rispondere direttamente a questa email.',
		) );
		return html_entity_decode( implode( "\n\n", $parts ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	}

	private static function collegamenti_conferma( array $snapshot, $html ) {
		$links = $snapshot['azioni'] ?? array();
		foreach ( $snapshot['gestione_partecipanti'] ?? array() as $item ) {
			$links[] = array( 'label' => 'Annullare la partecipazione di ' . $item['nome'], 'url' => $item['url'], 'participant_cancellation' => true );
		}
		$parts = array();
		$has_cancellation = false;
		foreach ( $links as $link ) {
			if ( empty( $link['url'] ) || 'Pagina dell’evento' === $link['label'] ) continue;
			if ( ! $html ) {
				$parts[] = $link['label'] . "\n" . esc_url_raw( $link['url'] );
				continue;
			}
			$style = 'color:#294c6a;text-decoration:underline;';
			if ( ! empty( $link['participant_cancellation'] ) ) {
				$style .= 'display:block;padding:11px 0;line-height:22px;' . ( $has_cancellation ? 'margin-top:8px;' : '' );
				$has_cancellation = true;
			}
			$parts[] = '<div><a href="' . esc_url( $link['url'] ) . '" style="' . esc_attr( $style ) . '">' . esc_html( $link['label'] ) . '</a></div>';
		}
		$url = $snapshot['evento']['url'] ?? '';
		if ( $url ) {
			$label = 'Pagina dell’evento';
			$parts[] = ! $html ? $label . "\n" . esc_url_raw( $url ) : '<div style="margin-top:18px;">' . ( empty( $snapshot['viaggio_auto']['url'] ) && empty( $snapshot['conferma_dati']['pagamento']['expected'] )
				? self::pulsante_email( $label, $url, $snapshot['identita']['secondary_color'] ?? '' )
				: '<a href="' . esc_url( $url ) . '" style="color:#294c6a;text-decoration:underline;">' . esc_html( $label ) . '</a>' ) . '</div>';
		}
		return implode( $html ? '' : "\n\n", $parts );
	}

	private static function ha_azione_pagina_evento( array $snapshot ) {
		foreach ( (array) ( $snapshot['azioni'] ?? array() ) as $action ) {
			if ( 'Pagina dell’evento' === ( $action['label'] ?? '' ) && ! empty( $action['url'] ) ) return true;
		}
		return false;
	}

	/** Un collegamento esplicito evita che il client interpreti il nome come un indirizzo geografico. */
	private static function testo_identita_html( $testo, $identity, $color = '#294c6a' ) {
		$nome = (string) ( $identity['nome'] ?? '' );
		$contatto = (string) ( $identity['contatto'] ?? '' );
		if ( '' === $nome || ! is_email( $contatto ) ) return esc_html( $testo );
		$link = '<a href="mailto:' . esc_attr( $contatto ) . '" style="color:' . esc_attr( $color ) . ';text-decoration:none;">' . esc_html( $nome ) . '</a>';
		return implode( $link, array_map( 'esc_html', explode( $nome, (string) $testo ) ) );
	}

	/** Il saluto del modello non sostituisce la firma risolta da evento/gruppo. */
	private static function chiusura_email( $istantanea ) {
		$footer = sanitize_textarea_field( (string) ( $istantanea['footer'] ?? '' ) );
		if ( in_array( $footer, array( 'A presto!', 'A presto,' ), true ) ) $footer = empty( $istantanea['chiusura_sobria'] ) ? 'Un saluto,' : '';
		$firma = sanitize_textarea_field( (string) ( $istantanea['identita']['firma'] ?? '' ) );
		// Normalizza solo la vecchia firma standard, mai il testo di una firma personalizzata.
        $footer = str_replace( self::NOME_SEGRETERIA, self::FIRMA_PAGINA_EVENTO, $footer );
        if ( self::NOME_SEGRETERIA === $firma ) $firma = self::FIRMA_PAGINA_EVENTO;
		if ( $firma && substr( $footer, -strlen( $firma ) ) === $firma ) $firma = '';

		return implode( "\n", array_unique( array_filter( array( $footer, $firma ), static function ( $value ) { return '' !== $value; } ) ) );
	}

	private static function colore_testo_contrasto( $background ) {
		$hex = ltrim( (string) sanitize_hex_color( $background ), '#' );
		if ( 3 === strlen( $hex ) ) $hex = str_repeat( $hex[0], 2 ) . str_repeat( $hex[1], 2 ) . str_repeat( $hex[2], 2 );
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

	public static function data_conferma( $value, $utc = false, $include_time = true ) {
		if ( ! $value ) return '';
		$format = $utc ? 'Y-m-d H:i:s' : 'Y-m-d\TH:i';
		$date = DateTimeImmutable::createFromFormat( '!' . $format, $value, $utc ? new DateTimeZone( 'UTC' ) : wp_timezone() );
		if ( ! $date || $date->format( $format ) !== $value ) return '';
		$date = $date->setTimezone( wp_timezone() );
		return MI_Email_Date::format( $date, $include_time );
	}

	private static function formatta_data_locale( $value ) {
		if ( ! $value || ! preg_match( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', (string) $value ) ) {
			return '';
		}
		$date = DateTimeImmutable::createFromFormat( '!Y-m-d\TH:i', (string) $value, wp_timezone() );
		return $date ? self::data_conferma( $value ) : '';
	}
}

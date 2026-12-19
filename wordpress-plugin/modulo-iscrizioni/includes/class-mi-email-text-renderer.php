<?php

defined( 'ABSPATH' ) || exit;

/** Text, Markdown and email-body formatting helpers for email snapshots. */
final class MI_Email_Text_Renderer {
	public static function format_message( $text ) {
		$lines = explode( "\n", str_replace( "\r", '', (string) $text ) );
		$html = '';
		$list = false;
		foreach ( $lines as $line ) {
			$is_item = 0 === strpos( $line, '- ' );
			if ( $is_item && ! $list ) {
				$html .= '<ul>';
				$list = true;
			}
			if ( ! $is_item && $list ) {
				$html .= '</ul>';
				$list = false;
			}
			$safe = esc_html( $is_item ? substr( $line, 2 ) : $line );
			$safe = self::format_inline( $safe );
			$html .= $is_item ? '<li>' . $safe . '</li>' : $safe . '<br>';
		}
		return $html . ( $list ? '</ul>' : '' );
	}

	/** Input is escaped; generated links and emphasis markup stay outside escaping. */
	public static function format_inline( $text, $links = true ) {
		$tokens = array();
		if ( $links ) {
			$text = preg_replace_callback( '/\[([^\]\r\n]+)\]\((https?:\/\/[^\s)]+)\)/u', static function ( $match ) use ( &$tokens ) {
				$url = esc_url( html_entity_decode( $match[2], ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
				if ( ! $url ) {
					return $match[1];
				}
				$key = "\x1A" . count( $tokens ) . "\x1A";
				$tokens[ $key ] = '<a href="' . $url . '">' . self::format_inline( $match[1], false ) . '</a>';
				return $key;
			}, $text );
		}
		$text = preg_replace( '/(?<!\*)\*\*\*(?=\S)([^\r\n]+?)\*\*\*(?!\*)/u', '<strong><em>$1</em></strong>', $text );
		$text = preg_replace( '/(?<!\*)\*\*(?!\*)(?=\S)([^\r\n]+?)\*\*(?!\*)/u', '<strong>$1</strong>', $text );
		$text = preg_replace( '/(?<![\w*])\*(?=\S)([^*\r\n]*?\S|\S)\*(?![\w*])/u', '<em>$1</em>', $text );
		return $tokens ? strtr( $text, $tokens ) : $text;
	}

	public static function normalize_body_graphics( $html ) {
		$html = (string) $html;
		$labels = 'Quando:|Dove:|Codice iscrizione:|Stato:|Partecipazione:';
		$html = (string) preg_replace( '#(?<!<strong>)(' . $labels . ')(?!</strong>)#u', '<strong>$1</strong>', $html );
		return (string) preg_replace_callback( '#<p\b([^>]*)>(.*?)</p>#is', static function ( $match ) {
			$attributes = $match[1];
			$margin = false !== stripos( $match[2], 'Riferimenti dell’iscrizione:' ) || false !== stripos( $match[2], 'Conserva questa email:' ) ? '24px 0 0' : '0 0 16px';
			if ( preg_match( '/\bstyle=([\'"])(.*?)\1/is', $attributes ) ) {
				$attributes = (string) preg_replace_callback( '/\bstyle=([\'"])(.*?)\1/is', static function ( $style ) use ( $margin ) {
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

	public static function repair_snapshot( $snapshot ) {
		$snapshot = is_array( $snapshot ) ? $snapshot : array();
		foreach ( array( 'html', 'footer' ) as $field ) {
			$snapshot[ $field ] = self::normalize_line_breaks( $snapshot[ $field ] ?? '' );
		}
		$original = (string) ( $snapshot['testo'] ?? '' );
		$text = self::repair_plain_text( $original );
		$has_markup = false !== strpos( $text, '**' ) || preg_match( '/\[[^\]]+\]\(https?:\/\/[^)]+\)/u', $text );
		$original_html = (string) ( $snapshot['html'] ?? '' );
		$corrupt_html = false !== strpos( $original_html, '**' );
		$rich_html = (bool) preg_match( '/<\s*[a-z][^>]*>/i', $original_html );
		if ( ! $rich_html && ( $corrupt_html || $has_markup || $text !== $original ) ) {
			$snapshot['html'] = self::plain_text_to_html( $text );
		} else {
			// Un marcatore spaiato non invalida il resto dell'HTML personalizzato.
			$html = MI_Modello_Email::sanitizza_html_email( $original_html );
			if ( $corrupt_html || false !== strpos( $html, '[' ) || false !== strpos( $html, '*' ) ) {
				$html = self::repair_html_markdown( $html );
			}
			$snapshot['html'] = self::normalize_body_graphics( $html );
		}
		$snapshot['testo'] = self::remove_markdown( $text );
		// Rimuove solo la riga che contiene esattamente il codice ordine interno.
		$order_code = trim( (string) ( $snapshot['identificativo']['codice'] ?? '' ) );
		if ( empty( $snapshot['preserve_free_code'] ) && '' !== $order_code ) {
			$plain_code = preg_quote( $order_code, '/' );
			$snapshot['testo'] = (string) preg_replace( '/^Codice(?: iscrizione)?:[\t ]*' . $plain_code . '[\t ]*(?:\r?\n)?/imu', '', $snapshot['testo'] );
			$html_code = preg_quote( esc_html( $order_code ), '#' );
			$snapshot['html'] = (string) preg_replace( '#(?:<br\s*/?>)?\s*(?:<strong>)?Codice(?: iscrizione)?:(?:</strong>)?\s*' . $html_code . '\s*(?=<br\s*/?>|</p>)#iu', '', $snapshot['html'] );
		}
		// Vecchie istantanee possono non avere identificativi: rimuove solo l'etichetta non ambigua.
		if ( empty( $snapshot['preserve_free_code'] ) ) {
			$snapshot['testo'] = (string) preg_replace( '/^Codice iscrizione:[\t ]*[^\r\n]*(?:\r?\n)?/imu', '', $snapshot['testo'] );
			$snapshot['html'] = (string) preg_replace( '#(?:<br\s*/?>)?\s*(?:<strong>)?Codice iscrizione:(?:</strong>)?[^<]*(?=<br\s*/?>|</p>)#iu', '', $snapshot['html'] );
		}
		return $snapshot;
	}

	public static function repair_template( $settings ) {
		foreach ( array( 'html', 'text', 'footer' ) as $field ) {
			$settings[ $field ] = self::normalize_line_breaks( $settings[ $field ] ?? '' );
		}
		$original = (string) ( $settings['text'] ?? '' );
		$text = self::repair_plain_text( $original );
		$has_markup = false !== strpos( $text, '**' ) || preg_match( '/\[[^\]]+\]\(https?:\/\/[^)]+\)/u', $text );
		$html = (string) ( $settings['html'] ?? '' );
		$rich_html = (bool) preg_match( '/<\s*[a-z][^>]*>/i', $html );
		$corrupt_html = false !== strpos( $html, '**' );
		if ( ! $rich_html && ( $corrupt_html || $has_markup || $text !== $original ) ) {
			$settings['html'] = self::plain_text_to_html( $text );
		} elseif ( $corrupt_html ) {
			$settings['html'] = self::repair_html_markdown( MI_Modello_Email::sanitizza_html_email( $html ) );
		}
		$settings['text'] = $text;
		return $settings;
	}

	public static function normalize_line_breaks( $text ) {
		$text = str_replace( array( "\r\n", "\r", "\\r\\n", "\\n", "\\r" ), "\n", (string) $text );
		return str_replace( "\\\n", "\n", $text );
	}

	public static function repair_plain_text( $text ) {
		$text = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$text = self::normalize_line_breaks( $text );
		$text = str_replace( array( "\xC2\xA0", "\xE2\x80\x8B" ), array( ' ', '' ), $text );
		return trim( $text );
	}

	public static function plain_text_to_html( $text ) {
		$html = self::format_inline( esc_html( (string) $text ) );
		return MI_Modello_Email::sanitizza_html_email( wpautop( $html ) );
	}

	public static function remove_markdown( $text ) {
		$text = (string) preg_replace( '/(?<!\*)\*\*\*(?=\S)([^\r\n]+?)\*\*\*(?!\*)/u', '$1', (string) $text );
		$text = (string) preg_replace( '/(?<!\*)\*\*(?!\*)(?=\S)([^\r\n]+?)\*\*(?!\*)/u', '$1', $text );
		$text = (string) preg_replace( '/(?<![\w*])\*(?=\S)([^*\r\n]*?\S|\S)\*(?![\w*])/u', '$1', $text );
		return (string) preg_replace( '/\[([^\]]+)\]\((https?:\/\/[^)]+)\)/u', '$1: $2', $text );
	}

	public static function repair_html_markdown( $html ) {
		$parts = preg_split( '/(<(?:"[^"]*"|\'[^\']*\'|[^\'">])*>)/u', (string) $html, -1, PREG_SPLIT_DELIM_CAPTURE );
		if ( false === $parts ) {
			return (string) $html;
		}
		$anchor = false;
		foreach ( $parts as &$part ) {
			if ( '' === $part ) {
				continue;
			}
			if ( '<' === $part[0] ) {
				if ( preg_match( '#^</?a\b#i', $part ) ) {
					$anchor = 0 !== strpos( $part, '</' );
				}
				continue;
			}
			$part = self::format_inline( $part, ! $anchor );
		}
		unset( $part );
		return implode( '', $parts );
	}

	public static function emphasize_event_title( $html, $title ) {
		$title = self::repair_plain_text( (string) $title );
		if ( '' === $title ) {
			return (string) $html;
		}
		$parts = preg_split( '/(<[^>]+>)/u', (string) $html, -1, PREG_SPLIT_DELIM_CAPTURE );
		$bold_depth = 0;
		foreach ( $parts as &$part ) {
			if ( isset( $part[0] ) && '<' === $part[0] ) {
				if ( preg_match( '/^<(strong|b)(?:\s|>)/i', $part ) ) {
					++$bold_depth;
				}
				if ( preg_match( '/^<\/(strong|b)\s*>/i', $part ) ) {
					$bold_depth = max( 0, $bold_depth - 1 );
				}
				continue;
			}
			if ( $bold_depth ) {
				continue;
			}
			$text = html_entity_decode( $part, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
			$text = str_replace( array( "\xC2\xA0", "\xE2\x80\x8B" ), array( ' ', '' ), $text );
			if ( false === strpos( $text, $title ) ) {
				continue;
			}
			$part = implode( '<strong style="font-weight:700;">' . esc_html( $title ) . '</strong>', array_map( 'esc_html', explode( $title, $text ) ) );
		}
		unset( $part );
		return implode( '', $parts );
	}
}

<?php
defined( 'ABSPATH' ) || exit;

final class MI_Email_Copy {
	public const SALDO_SERVIZI = 'Il saldo sarà calcolato in base ai servizi scelti da ciascuno.';

	/** Solo incipit comuni dopo il saluto. Nomi propri, sigle e attributi HTML restano intatti. */
	public static function dopo_saluto( $body ) {
		$greeting = '(?:Buongiorno|Buonasera|Salve|Gentile|Gentili|Caro|Cara|Cari|Care)\b[^<,\r\n]{0,180},';
		$break = '(?:\s|&nbsp;|</?(?:p|br|div|span|b|strong|em|i)\b[^>]*>)+';
		$words = 'Abbiamo|Aggiornamento|Con|Desideriamo|È|Grazie|I|Il|In|La|Le|L|Lo|Gli|Nel|Nella|Offerta|Per|Può|Ricordiamo|Rinuncia|Resta|Restano|Si|Sono|Un|Una|Vi|Ti|Ci|Siamo|Trova|Come|Ecco|Confermiamo|Comunichiamo|Informiamo|Invitiamo|Questa|Questo';
		return preg_replace_callback(
			'~(?:^|[>\r\n])\h*' . $greeting . $break . '\K(?:' . $words . ')\b~u',
			static function ( $match ) { return mb_strtolower( $match[0], 'UTF-8' ); },
			(string) $body
		) ?? $body;
	}
}


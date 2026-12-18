<?php
defined( 'ABSPATH' ) || exit;

/** Installation defaults. Event, group and saved email settings take precedence. */
final class MI_Organization {
	const NAME = 'Parrocchia Sant’Eugenio';
	const ADDRESS = 'Viale delle Belle Arti 10, Roma';
	const EMAIL = 'info@parrocchiasanteugenio.it';
	const SECRETARIAT = 'Segreteria parrocchiale S. Eugenio';
	const EVENT_SIGNATURE = 'Segreteria parrocchiale Sant’Eugenio';
	const CASH_HOURS = 'ogni giorno feriale dalle 9 alle 12';
	const CASH_PLACE = 'la segreteria parrocchiale (Viale delle Belle Arti, 10, Roma)';

	public static function fields() {
        return array(
            'name' => array( 'Nome organizzazione', self::NAME ),
            'address' => array( 'Indirizzo', self::ADDRESS ),
            'secretariat' => array( 'Nome della segreteria', self::SECRETARIAT ),
            'email' => array( 'Email di contatto e risposta', self::EMAIL ),
            'sender' => array( 'Email mittente autorizzata in Google Workspace', self::EMAIL ),
            'signature' => array( 'Firma delle comunicazioni', self::EVENT_SIGNATURE ),
            'cash_hours' => array( 'Orari predefiniti per i contanti', self::CASH_HOURS ),
        );
    }

    public static function settings() {
        $values = get_option( 'mi_organization', array() );
        return is_array( $values ) ? $values : array();
    }

    public static function value( $key, $fallback = '' ) {
        $fields = self::fields();
        if ( ! isset( $fields[$key] ) ) return '';
        $value = self::settings()[$key] ?? '';
        $value = is_string( $value ) ? trim( $value ) : '';
        if ( in_array( $key, array( 'email', 'sender' ), true ) && $value && ! is_email( $value ) ) $value = '';
        return '' !== $value ? $value : ( $fallback ?: $fields[$key][1] );
    }

    public static function sanitize( $raw ) {
        if ( ! is_array( $raw ) ) return new WP_Error( 'mi_organization_invalid', 'Dati organizzazione non validi.' );
        $clean = self::settings();
        foreach ( self::fields() as $key => $field ) {
            if ( ! array_key_exists( $key, $raw ) ) continue;
            if ( ! is_string( $raw[$key] ) ) return new WP_Error( 'mi_organization_invalid', 'Controlla il campo ' . $field[0] . '.' );
            $value = trim( $raw[$key] );
            if ( in_array( $key, array( 'email', 'sender' ), true ) && '' !== $value && ! is_email( $value ) ) {
                return new WP_Error( 'mi_organization_email', 'Indirizzo non valido per ' . $field[0] . '.' );
            }
            $clean[$key] = sanitize_text_field( $value );
        }
        $sender = $clean['sender'] ?? '';
        if ( $sender && 0 !== strcasecmp( $sender, self::EMAIL ) && 0 !== strcasecmp( $sender, self::value( 'sender' ) ) ) {
            $check = MI_Workspace_Client::request( 'STATO_CANALE_EMAIL', array( 'indirizzo_mittente' => $sender ) );
            if ( is_wp_error( $check ) || ( $check['checked_sender'] ?? '' ) !== strtolower( $sender ) || true !== ( $check['authorized'] ?? false ) ) {
                return new WP_Error( 'mi_organization_sender', 'Impossibile confermare il mittente. Verifica gli alias autorizzati e la connessione a MODULI AUTONOMO.' );
            }
        }
        return $clean;
    }

    public static function cash_hours( $place ) {
        $hours = self::settings()['cash_hours'] ?? '';
        if ( $place === self::cash_place() && is_string( $hours ) && '' !== trim( $hours ) ) return trim( $hours );
        return self::CASH_PLACE === $place ? self::CASH_HOURS : '';
    }

    public static function cash_place() {
		$place = trim( (string) get_option( 'mi_organization_cash_place', '' ) );
		return '' !== $place ? $place : self::CASH_PLACE;
	}
}

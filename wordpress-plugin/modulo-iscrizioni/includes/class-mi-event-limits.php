<?php
defined( 'ABSPATH' ) || exit;
require_once __DIR__ . '/class-mi-amount.php';
require_once __DIR__ . '/class-mi-option-rules.php';

final class MI_Event_Limits {
	/** Both amounts are expressed in cents. */
	public static function valid_fixed_deposit( $deposit, $maximum ) {
		return is_numeric( $deposit ) && $deposit > 0 && $deposit < $maximum;
	}

	/** Conserva percentuale e importo fisso quando il campo è disabilitato o omesso. */
	public static function resolve_deposit_meta( $event_id, array $request, $percentage_key, $fixed_key, $fixed_cents, $economic_mode = '', $deposit_mode = '' ) {
		$stored_percentage = $event_id ? absint( get_post_meta( $event_id, '_mi_deposit_percentage', true ) ) : 0;
		$stored_percentage = $stored_percentage > 0 ? min( 99, max( 1, $stored_percentage ) ) : 30;
		$stored_fixed = $event_id ? max( 0, (int) get_post_meta( $event_id, '_mi_deposit_fixed_cents', true ) ) : 0;
		$percentage_submitted = array_key_exists( $percentage_key, $request ) && '' !== trim( (string) $request[ $percentage_key ] );
		$fixed_submitted = array_key_exists( $fixed_key, $request ) && '' !== trim( (string) $request[ $fixed_key ] );
		$active = 'DEPOSIT_BALANCE' === strtoupper( (string) $economic_mode );
		$active_percentage = $active && 'PERCENTAGE' === strtoupper( (string) $deposit_mode );
		$active_fixed = $active && 'FIXED' === strtoupper( (string) $deposit_mode );
		if ( $percentage_submitted ) {
			$raw_percentage = trim( (string) $request[ $percentage_key ] );
			$parsed_percentage = absint( $raw_percentage );
			if ( $active_percentage && ( ! preg_match( '/^\d+$/', $raw_percentage ) || $parsed_percentage < 1 || $parsed_percentage > 99 ) ) {
				return new WP_Error( 'mi_deposit_percentage', 'La percentuale della caparra deve essere un numero intero da 1 a 99.' );
			}
			$percentage = ( $parsed_percentage >= 1 && $parsed_percentage <= 99 ) ? $parsed_percentage : $stored_percentage;
		} else {
			$percentage = $stored_percentage;
		}
		if ( $fixed_submitted ) {
			$fixed_valid = ! is_wp_error( $fixed_cents ) && null !== $fixed_cents && (int) $fixed_cents > 0;
			if ( $active_fixed && ! $fixed_valid ) {
				return new WP_Error( 'mi_deposit_fixed', 'Indica un importo fisso valido per la caparra.' );
			}
			$fixed = $fixed_valid ? max( 0, (int) $fixed_cents ) : $stored_fixed;
		} else {
			$fixed = $stored_fixed;
		}
		return array( $percentage, $fixed );
	}

	/**
	 * Distingue lo spegnimento esplicito del checkbox dall’assenza del campo.
	 * Il flag `{chiave}_present` indica che il modulo includeva il controllo.
	 */
	public static function resolve_waitlist_fast( $event_id, $waitlist_enabled, array $request, $key ) {
		if ( array_key_exists( $key, $request ) ) return empty( $request[ $key ] ) ? '0' : '1';
		$form_included_control = ! empty( $request[ $key . '_present' ] );
		if ( $waitlist_enabled && $form_included_control ) return '0';
		return '1' === (string) get_post_meta( $event_id, '_mi_waitlist_fast', true ) ? '1' : '0';
	}

	/** Conserva un intero già salvato se il campo non è stato inviato; i predefiniti valgono solo senza valore precedente. */
	public static function resolve_stored_int( $event_id, $meta_key, array $request, $request_key, $min, $max, $default ) {
		if ( array_key_exists( $request_key, $request ) && '' !== trim( (string) $request[ $request_key ] ) ) {
			return min( $max, max( $min, absint( $request[ $request_key ] ) ) );
		}
		$stored = $event_id ? absint( get_post_meta( $event_id, $meta_key, true ) ) : 0;
		if ( $stored ) return min( $max, max( $min, $stored ) );
		return (int) $default;
	}

	/** Conserva la quota fissa inattiva quando la modalità non è FIXED. */
	public static function resolve_fixed_price_cents( $event_id, $pricing_mode, $submitted_cents, $submitted ) {
		$stored = $event_id ? max( 0, (int) get_post_meta( $event_id, '_mi_fixed_price_cents', true ) ) : 0;
		if ( 'FIXED' !== strtoupper( (string) $pricing_mode ) ) return $stored;
		if ( $submitted && ! is_wp_error( $submitted_cents ) && null !== $submitted_cents ) return max( 0, (int) $submitted_cents );
		return $stored;
	}

	/**
	 * Iscrizione dimostrativa: evento CREATED con actor_label admin_demo.
	 * Attiva se lo stato è PENDING_PAYMENT, CONFIRMED, TRAVEL_PENDING, WAITLISTED o WAITLIST_OFFERED.
	 */
	public static function active_demo_registration_count( $event_id ) {
		global $wpdb;
		$event_id = absint( $event_id );
		if ( ! $event_id || ! isset( $wpdb ) || ! is_object( $wpdb ) || ! method_exists( $wpdb, 'get_var' ) ) return 0;
		$count = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}mi_registrations r WHERE r.event_id=%d AND r.status IN ('PENDING_PAYMENT','CONFIRMED','TRAVEL_PENDING','WAITLISTED','WAITLIST_OFFERED') AND EXISTS (SELECT 1 FROM {$wpdb->prefix}mi_registration_events a WHERE a.registration_id=r.id AND a.event_type='CREATED' AND a.actor_label='admin_demo')", $event_id ) );
		if ( $wpdb->last_error ) return new WP_Error( 'mi_demo_read', 'Elenco delle iscrizioni dimostrative non disponibile. Riprova.' );
		return max( 0, (int) $count );
	}

	public static function demo_publication_error( $event_id ) {
		$count = self::active_demo_registration_count( $event_id );
		if ( is_wp_error( $count ) ) return $count;
		if ( $count < 1 ) return null;
		$label = 1 === $count ? 'iscrizione dimostrativa ancora attiva' : 'iscrizioni dimostrative ancora attive';
		return new WP_Error( 'mi_demo_registrations', sprintf( 'Pubblicazione sospesa. Questo evento contiene %d %s. Prima di pubblicarlo, verifica e rimuovi le iscrizioni di prova.', $count, $label ) );
	}

	public static function validate_capacity_change( $event_id, $capacity, $waitlist_enabled = null, $previous_capacity = null ) {
		$event_id = absint( $event_id );
		if ( ! $event_id ) return true;
		$was_waitlist_enabled = '1' === (string) get_post_meta( $event_id, '_mi_waitlist_enabled', true );
		$will_disable_waitlist = false === $waitlist_enabled && ( $was_waitlist_enabled || null === $previous_capacity );
		$will_reduce_capacity = null === $previous_capacity || $capacity < (int) $previous_capacity;
		if ( ! $will_reduce_capacity && ! $will_disable_waitlist ) return true;
		global $wpdb;
		$counter = $wpdb->get_row( $wpdb->prepare( "SELECT confirmed_count,waitlisted_count FROM {$wpdb->prefix}mi_event_counters WHERE event_id=%d", $event_id ), ARRAY_A );
		if ( $wpdb->last_error ) return new WP_Error( 'mi_capacity_unavailable', 'Non è stato possibile verificare capienza e lista d’attesa. Riprova senza salvare.' );
		$confirmed = max( 0, (int) ( $counter['confirmed_count'] ?? 0 ) );
		$waitlisted = max( 0, (int) ( $counter['waitlisted_count'] ?? 0 ) );
		if ( $capacity < $confirmed && $will_reduce_capacity ) {
			return new WP_Error( 'mi_capacity_below_confirmed', sprintf( 'La capienza proposta è inferiore ai %d posti già assegnati. Aumenta la capienza o libera prima dei posti.', $confirmed ) );
		}
		if ( $will_disable_waitlist && $waitlisted > 0 ) {
			return new WP_Error( 'mi_waitlist_has_entries', sprintf( 'Non puoi disattivare la lista d’attesa: ci sono %d richieste in attesa. Gestiscile prima oppure lascia attiva la lista.', $waitlisted ) );
		}
		return true;
	}

	public static function maximum_price( array $tickets, array $options ) {
		$maximum = max( array_merge( array( 0 ), array_column( $tickets, 'price_cents' ) ) );
		$exclusive = array();
		foreach ( $options as $option ) {
			$amount = (int) $option['price_cents'] * max( 1, (int) ( $option['max_quantity'] ?? 1 ) );
			$group = MI_Option_Rules::choice_group( $option );
			if ( $group ) $exclusive[$group] = max( $exclusive[$group] ?? 0, $amount );
			else $maximum += $amount;
		}
		return $maximum + array_sum( $exclusive );
	}

	public static function editor_error( $id, array $input ) {
		$codes = array();
		foreach ( (array) ( $input['mi_option_code'] ?? array() ) as $index => $code ) {
			if ( '' === trim( (string) $code ) && empty( $input['mi_option_name'][$index] ) ) continue;
			$codes[] = array( 'code' => sanitize_title( $code ) );
		}
		$options = self::validate_options( $codes );
		if ( is_wp_error( $options ) ) return $options;
		if ( isset( $input['mi_capacity'] ) || isset( $input['mi_waitlist_enabled'] ) || ! empty( $input['mi_waitlist_enabled_present'] ) ) {
			$previous = (int) get_post_meta( $id, '_mi_capacity', true );
			$capacity = min( 10000, max( 1, absint( $input['mi_capacity'] ?? $previous ) ) );
			$enabled = isset( $input['mi_waitlist_enabled'] ) || ! empty( $input['mi_waitlist_enabled_present'] )
				? ! empty( $input['mi_waitlist_enabled'] )
				: '1' === (string) get_post_meta( $id, '_mi_waitlist_enabled', true );
			$result = self::validate_capacity_change( $id, $capacity, $enabled, $previous );
			if ( is_wp_error( $result ) ) return $result;
		}
		if ( 'DEPOSIT_BALANCE' === strtoupper( (string) ( $input['mi_economic_mode'] ?? '' ) ) && 'PERCENTAGE' === strtoupper( (string) ( $input['mi_deposit_mode'] ?? 'PERCENTAGE' ) ) && isset( $input['mi_deposit_percentage'] ) && '' !== trim( (string) $input['mi_deposit_percentage'] ) ) {
			$raw_percentage = trim( (string) $input['mi_deposit_percentage'] );
			$parsed_percentage = absint( $raw_percentage );
			if ( ! preg_match( '/^\d+$/', $raw_percentage ) || $parsed_percentage < 1 || $parsed_percentage > 99 ) {
				return new WP_Error( 'mi_deposit_percentage', 'La percentuale della caparra deve essere un numero intero da 1 a 99.' );
			}
		}
		if ( 'DEPOSIT_BALANCE' === strtoupper( (string) ( $input['mi_economic_mode'] ?? '' ) ) && 'FIXED' === strtoupper( (string) ( $input['mi_deposit_mode'] ?? '' ) ) && isset( $input['mi_deposit_fixed'] ) && '' !== trim( (string) $input['mi_deposit_fixed'] ) ) {
			$fixed_cents = MI_Amount::cents( $input['mi_deposit_fixed'] );
			if ( is_wp_error( $fixed_cents ) || null === $fixed_cents || (int) $fixed_cents < 1 ) {
				return new WP_Error( 'mi_deposit_fixed', 'Indica un importo fisso valido per la caparra.' );
			}
		}
		if ( 'DEPOSIT_BALANCE' !== strtoupper( (string) ( $input['mi_economic_mode'] ?? '' ) ) || 'FIXED' !== strtoupper( (string) ( $input['mi_deposit_mode'] ?? '' ) ) ) return null;
		$pricing = strtoupper( (string) ( $input['mi_pricing_mode'] ?? '' ) );
		if ( 'FIXED' === $pricing ) $maximum = MI_Amount::cents( $input['mi_fixed_price'] ?? '' );
		elseif ( 'CALCULATED' === $pricing ) {
			$tickets = array();
			foreach ( (array) ( $input['mi_ticket_price'] ?? array() ) as $price ) $tickets[] = array( 'price_cents' => MI_Amount::cents( $price ) );
			$previous = array_column( (array) get_post_meta( $id, '_mi_options', true ), null, 'code' );
			$options = array();
			foreach ( (array) ( $input['mi_option_code'] ?? array() ) as $i => $code ) {
				if ( ! $code || empty( $input['mi_option_name'][$i] ) ) continue;
				$options[] = array( 'code' => $code, 'price_cents' => MI_Amount::cents( $input['mi_option_price'][$i] ?? '' ), 'max_quantity' => min( 20, max( 1, absint( $input['mi_option_max'][$i] ?? 1 ) ) ) ) + ( $previous[$code] ?? array() );
			}
			$maximum = self::maximum_price( $tickets, $options );
		} else return null;
		$deposit = MI_Amount::cents( $input['mi_deposit_fixed'] ?? '' );
		if ( ! self::valid_fixed_deposit( $deposit, $maximum ) ) return new WP_Error( 'mi_deposit_limit', 'La caparra fissa deve essere positiva e inferiore alla quota massima selezionabile.' );
		return null;
	}

	public static function validate_options( array $options ) {
		$seen = array();
		foreach ( $options as $option ) {
			$code = sanitize_key( $option['code'] ?? '' );
			if ( '' === $code || isset( $seen[$code] ) ) return new WP_Error( 'mi_option_code', 'Ogni opzione deve avere un codice distinto e non vuoto.' );
			$seen[$code] = true;
		}
		return true;
	}

	public static function validate_publication( $id, array $config ) {
		$options = self::validate_options( $config['options'] ?? array() );
		if ( is_wp_error( $options ) ) return $options;
		return self::validate_capacity_change( $id, $config['capacity'], ! empty( $config['waitlist_enabled'] ) );
	}
}

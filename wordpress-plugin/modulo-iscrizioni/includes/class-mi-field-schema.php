<?php

defined( 'ABSPATH' ) || exit;

final class MI_Field_Schema {
	public static function normalize_phone( $value ) {
		$value  = trim( (string) $value );
		$digits = preg_replace( '/\D+/', '', $value );
		if ( '+' !== substr( $value, 0, 1 ) && preg_match( '/^3\d{9}$/', $digits ) ) {
			return '+39 ' . substr( $digits, 0, 3 ) . ' ' . substr( $digits, 3 );
		}
		if ( '+' !== substr( $value, 0, 1 ) && preg_match( '/^(?:39|0039)3\d{9}$/', $digits ) ) {
			$mobile = preg_replace( '/^(?:0039|39)/', '', $digits );
			return '+39 ' . substr( $mobile, 0, 3 ) . ' ' . substr( $mobile, 3 );
		}
		return preg_replace( '/[^0-9+().\s-]/', '', $value );
	}

	public static function catalog() {
		return array(
			'email' => array(
				'key'          => 'email',
				'label'        => 'Email',
				'type'         => 'email',
				'max_length'   => 254,
				'autocomplete' => 'email',
				'help'         => '',
			),
			'phone' => array(
				'key'          => 'phone',
				'label'        => 'Cellulare',
				'type'         => 'tel',
				'max_length'   => 32,
				'autocomplete' => 'tel',
				'help'         => '',
			),
			'birth_date' => array(
				'key'          => 'birth_date',
				'label'        => 'Data di nascita',
				'type'         => 'date',
				'autocomplete' => 'bday',
				'help'         => 'Raccogli soltanto se necessaria per l’evento.',
				'high_impact'  => true,
			),
			'nationality' => array(
				'key'          => 'nationality',
				'label'        => 'Nazionalità',
				'type'         => 'text',
				'max_length'   => 80,
				'autocomplete' => 'country-name',
				'help'         => 'Non sostituisce i dati di un documento di viaggio.',
				'high_impact'  => true,
			),
			'document_type' => array(
				'key' => 'document_type', 'label' => 'Tipo di documento', 'type' => 'select',
				'options' => array( 'Carta di identità', 'Passaporto' ), 'help' => 'Non caricare fotografie o scansioni.', 'high_impact' => true, 'retention' => 'SHEETS_ONLY',
			),
			'document_number' => array(
				'key' => 'document_number', 'label' => 'Numero del documento', 'type' => 'text', 'max_length' => 80,
				'help' => 'Disponibile ai gestori autorizzati nel registro e nel foglio evento.', 'high_impact' => true, 'retention' => 'SHEETS_ONLY',
			),
			'document_issue_date' => array(
				'key' => 'document_issue_date', 'label' => 'Data rilascio documento identità', 'type' => 'date',
				'help' => 'Disponibile ai gestori autorizzati nel registro e nel foglio evento.', 'high_impact' => true, 'retention' => 'SHEETS_ONLY',
			),
			'document_country' => array(
				'key' => 'document_country', 'label' => 'Paese di rilascio del documento', 'type' => 'text', 'max_length' => 80,
				'help' => 'Disponibile ai gestori autorizzati nel registro e nel foglio evento.', 'high_impact' => true, 'retention' => 'SHEETS_ONLY',
			),
			'document_expiry' => array(
				'key' => 'document_expiry', 'label' => 'Scadenza del documento', 'type' => 'date', 'date_rule' => 'future',
				'help' => 'Disponibile ai gestori autorizzati nel registro e nel foglio evento.', 'high_impact' => true, 'retention' => 'SHEETS_ONLY',
			),
			'postal_address' => array(
				'key'          => 'postal_address',
				'label'        => 'Indirizzo di residenza',
				'type'         => 'textarea',
				'max_length'   => 300,
				'autocomplete' => 'street-address',
				'help'         => 'Via, numero civico, CAP, comune e provincia.',
			),
			'tshirt_size' => array(
				'key'        => 'tshirt_size',
				'label'      => 'Taglia maglietta',
				'type'       => 'select',
				'options'    => array( 'XS', 'S', 'M', 'L', 'XL', 'XXL', 'XXXL' ),
				'help'       => 'Usa una scelta controllata invece di testo libero.',
			),
		);
	}

	public static function profiles() {
		return array(
			'MINIMAL' => array(
				'label'    => 'Minimo',
				'enabled'  => array(),
				'required' => array(),
			),
			'STANDARD' => array(
				'label'    => 'Standard',
				'enabled'  => array( 'birth_date' ),
				'required' => array( 'birth_date' ),
			),
			'TRAVEL' => array(
				'label'    => 'Viaggio',
				'enabled'  => array( 'birth_date', 'nationality', 'postal_address' ),
				'required' => array( 'birth_date', 'nationality' ),
			),
			'CUSTOM' => array(
				'label'    => 'Personalizzato',
				'enabled'  => array(),
				'required' => array(),
			),
		);
	}

	/** Configurazione completa usata per la proiezione Google, anche quando l'evento non ha iscrizioni. */
	public static function workspace_event_schema( $event_id ) {
		$schema = array(
			'fields' => array_merge( self::public_fields( self::event_configuration( $event_id ) ), self::sanitize_custom_fields( get_post_meta( $event_id, '_mi_custom_participant_fields', true ) ) ),
			'options' => array_values( (array) get_post_meta( $event_id, '_mi_options', true ) ),
			'room' => '1' === get_post_meta( $event_id, '_mi_overnight_enabled', true ) || (bool) array_filter( (array) get_post_meta( $event_id, '_mi_options', true ), static function ( $option ) { return 0 === strpos( (string) ( $option['code'] ?? '' ), 'alloggio-' ); } ),
			'transport' => '1' === get_post_meta( $event_id, '_mi_bus_assignment_enabled', true ),
			'special_requests' => '1' === get_post_meta( $event_id, '_mi_special_requests_enabled', true ),
			'pricing' => strtoupper( (string) get_post_meta( $event_id, '_mi_pricing_mode', true ) ),
		);
		if ( class_exists( 'MI_Travel' ) && MI_Travel::config( $event_id )['enabled'] ) $schema['travel'] = true;
		if ( '1' === get_post_meta( $event_id, '_mi_registration_timestamps', true ) ) $schema['registration_timestamps'] = true;
		return $schema;
	}

	public static function resolved_operational_profile( $event_id ) {
		$stored = self::sanitize_operational_profile( get_post_meta( $event_id, '_mi_operational_profile', true ) );
		if ( 'AUTOMATICO' !== $stored ) return $stored;
		$fields = array_map( 'sanitize_key', (array) get_post_meta( $event_id, '_mi_participant_fields', true ) );
		$document_fields = array( 'birth_date', 'document_type', 'document_number', 'document_issue_date', 'document_expiry_date', 'document_expiry', 'document_country', 'nationality' );
		$options = get_post_meta( $event_id, '_mi_options', true );
		$options = is_array( $options ) ? $options : array();
		$has_room_option = (bool) array_filter( $options, static function ( $option ) { return 0 === strpos( (string) ( $option['code'] ?? '' ), 'alloggio-' ); } );
		if ( array_intersect( $fields, $document_fields ) || '1' === get_post_meta( $event_id, '_mi_overnight_enabled', true ) || $has_room_option ) return 'VIAGGIO_COMPLESSO';
		$pricing = strtoupper( (string) get_post_meta( $event_id, '_mi_pricing_mode', true ) );
		$has_transport = '1' === get_post_meta( $event_id, '_mi_bus_assignment_enabled', true );
		if ( $options || $has_transport ) return 'SERVIZI_MULTIPLI';
		if ( in_array( $pricing, array( 'FIXED', 'CALCULATED' ), true ) ) return 'QUOTA_UNICA';
		return 'MINIMO';
	}

	public static function operational_profiles() {
		return array(
			'AUTOMATICO'       => 'Automatico in base ai dati e alle quote',
			'MINIMO'           => 'Elenco minimo: nominativo e cellulare',
			'QUOTA_UNICA'      => 'Quota unica con dettaglio degli incassi',
			'SERVIZI_MULTIPLI' => 'Più servizi: per esempio pullman e pranzo',
			'VIAGGIO_COMPLESSO'=> 'Viaggio complesso: documenti, servizi, sistemazioni e rate',
		);
	}

	public static function sanitize_operational_profile( $profile ) {
		$profile = strtoupper( sanitize_key( (string) $profile ) );
		return isset( self::operational_profiles()[ $profile ] ) ? $profile : 'AUTOMATICO';
	}

	public static function event_configuration( $event_id ) {
		$profiles = self::profiles();
		$profile = strtoupper( (string) get_post_meta( $event_id, '_mi_data_profile', true ) );
		if ( ! isset( $profiles[ $profile ] ) ) {
			$profile = 'MINIMAL';
		}

		$enabled = get_post_meta( $event_id, '_mi_participant_fields', true );
		$required = get_post_meta( $event_id, '_mi_participant_required_fields', true );
		if ( ! is_array( $enabled ) ) {
			$enabled = $profiles[ $profile ]['enabled'];
		}
		if ( ! is_array( $required ) ) {
			$required = $profiles[ $profile ]['required'];
		}

		return self::sanitize_configuration( $profile, $enabled, $required );
	}

	public static function sanitize_configuration( $profile, $enabled, $required ) {
		$profiles = self::profiles();
		$catalog = self::catalog();
		$profile = strtoupper( sanitize_key( (string) $profile ) );
		if ( ! isset( $profiles[ $profile ] ) ) {
			$profile = 'CUSTOM';
		}
		$enabled = array_values( array_unique( array_filter( array_map( 'sanitize_key', (array) $enabled ), static function ( $key ) use ( $catalog ) {
			return isset( $catalog[ $key ] );
		} ) ) );
		$required = array_values( array_unique( array_filter( array_map( 'sanitize_key', (array) $required ), static function ( $key ) use ( $enabled ) {
			return in_array( $key, $enabled, true );
		} ) ) );
		return array( 'profile' => $profile, 'enabled' => $enabled, 'required' => $required );
	}

	public static function public_fields( $configuration ) {
		$catalog = self::catalog();
		$fields = array();
		foreach ( $configuration['enabled'] as $key ) {
			if ( ! isset( $catalog[ $key ] ) ) {
				continue;
			}
			$field = $catalog[ $key ];
			$field['required'] = in_array( $key, $configuration['required'], true );
			$fields[] = $field;
		}
		return $fields;
	}

	public static function choice_options( $options ) {
		if ( ! is_array( $options ) ) $options = preg_split( '/[\r\n|]+/', (string) $options );
		$options = array_values( array_unique( array_filter( array_map( 'sanitize_text_field', $options ), static function ( $option ) { return '' !== $option; } ) ) );
		return array_slice( $options, 0, 30 );
	}

	/**
	 * Stessa regola del wizard: una domanda a scelta richiede almeno due opzioni distinte.
	 * Una riga completamente vuota si ignora. Una riga parziale senza testo si respinge.
	 *
	 * @return array{code:string,field:string,message:string}
	 */
	public static function choice_question_error( $label, $type, $options, $index, $require_label = false ) {
		$ok = array( 'code' => '', 'field' => '', 'message' => '' );
		if ( 'select' !== (string) $type ) return $ok;
		$label = sanitize_text_field( $label );
		$parsed = self::choice_options( $options );
		if ( '' === $label && ! $parsed ) return $ok;
		if ( '' === $label ) {
			return array(
				'code'    => 'mi_choice_label_missing',
				'field'   => 'label',
				'message' => 'Inserisci il testo della domanda a scelta.',
			);
		}
		if ( count( $parsed ) < 2 ) {
			return array(
				'code'    => 'mi_choice_options_invalid',
				'field'   => 'options',
				'message' => sprintf( 'Domanda %d: inserisci almeno due opzioni diverse, una per riga.', 1 + (int) $index ),
			);
		}
		return $ok;
	}

	public static function sanitize_custom_fields( $raw_fields ) {
		$result = array();
		$seen = array();
		$fields = array_slice( (array) $raw_fields, 0, 20 );
		$reserved = array();
		foreach ( $fields as $raw ) {
			$key = sanitize_key( $raw['key'] ?? '' );
			if ( $key ) $reserved[ 'custom_' . preg_replace( '/^custom_/', '', $key ) ] = true;
		}
		foreach ( $fields as $index => $raw ) {
			if ( ! is_array( $raw ) ) continue;
			$label = mb_substr( sanitize_text_field( $raw['label'] ?? '' ), 0, 120 );
			$key = sanitize_key( $raw['key'] ?? '' );
			$automatic = ! $key;
			$key = $key ? 'custom_' . preg_replace( '/^custom_/', '', $key ) : 'custom_domanda_' . ( $index + 1 );
			$type = in_array( $raw['type'] ?? '', array( 'text', 'textarea', 'date', 'select', 'yesno', 'email', 'tel' ), true ) ? $raw['type'] : 'text';
			if ( '' === $label ) continue;
			if ( isset( $seen[ $key ] ) || ( $automatic && isset( $reserved[ $key ] ) ) ) {
				$number = 1;
				do { $key = 'custom_domanda_' . $number++; } while ( isset( $reserved[ $key ] ) || isset( $seen[ $key ] ) );
			}
			$seen[ $key ] = true;
			$retention = 'SHEETS_ONLY' === strtoupper( sanitize_key( $raw['retention'] ?? '' ) ) ? 'SHEETS_ONLY' : 'STANDARD';
			$field = array( 'key' => $key, 'label' => $label, 'type' => $type, 'required' => ! empty( $raw['required'] ), 'max_length' => 'textarea' === $type ? 1000 : ( 'email' === $type ? 254 : 180 ), 'help' => '', 'retention' => $retention );
			if ( 'date' === $type ) $field['date_rule'] = 'any';
			if ( 'yesno' === $type ) {
				$field['options'] = array( 'Sì', 'No' );
				$field['help'] = 'Scegli la risposta appropriata.';
			} elseif ( 'select' === $type ) {
				$options = $raw['options'] ?? array();
				$options = self::choice_options( $options );
				if ( count( $options ) < 2 ) continue;
				$field['options'] = $options;
			}
			$result[] = $field;
		}
		return $result;
	}

	// Senza indicatore di elenco completo, una modifica parziale aggiorna le righe sul posto.
	// L'elenco di tutte le righe esistenti, anche senza indicatore, resta un riordino esplicito.
	public static function merge_partial_configuration( array $submitted, array $prior, $id_key ) {
		$submitted_by = array();
		$submitted_ids = array();
		foreach ( $submitted as $row ) {
			if ( ! is_array( $row ) ) continue;
			$id = (string) ( $row[ $id_key ] ?? '' );
			if ( '' === $id || isset( $submitted_by[ $id ] ) ) continue;
			$submitted_by[ $id ] = $row;
			$submitted_ids[] = $id;
		}
		$prior_ids = array();
		foreach ( $prior as $old ) {
			if ( is_array( $old ) && '' !== (string) ( $old[ $id_key ] ?? '' ) ) $prior_ids[] = (string) $old[ $id_key ];
		}
		if ( $prior_ids && ! array_diff( $prior_ids, $submitted_ids ) ) {
			$merged = array();
			foreach ( $submitted as $row ) {
				if ( is_array( $row ) && '' !== (string) ( $row[ $id_key ] ?? '' ) ) $merged[] = $row;
			}
			return $merged;
		}
		$merged = array();
		$seen = array();
		foreach ( $prior as $old ) {
			if ( ! is_array( $old ) ) continue;
			$id = (string) ( $old[ $id_key ] ?? '' );
			if ( '' !== $id && isset( $submitted_by[ $id ] ) ) {
				$merged[] = $submitted_by[ $id ];
				$seen[ $id ] = true;
			} else {
				$merged[] = $old;
			}
		}
		foreach ( $submitted as $row ) {
			if ( ! is_array( $row ) ) continue;
			$id = (string) ( $row[ $id_key ] ?? '' );
			if ( '' === $id || empty( $seen[ $id ] ) ) {
				$merged[] = $row;
				if ( '' !== $id ) $seen[ $id ] = true;
			}
		}
		return $merged;
	}

	public static function has_high_impact_fields( $configuration ) {
		$catalog = self::catalog();
		foreach ( (array) ( $configuration['enabled'] ?? array() ) as $key ) {
			if ( ! empty( $catalog[ $key ]['high_impact'] ) ) {
				return true;
			}
		}
		return false;
	}

	public static function validate_answers( $raw, $fields, $participant_position = null ) {
		$raw = is_array( $raw ) ? $raw : array();
		$answers = array();
		foreach ( $fields as $field ) {
			$key = $field['key'];
			$value = $raw[ $key ] ?? '';
			$context = array( 'status' => 400, 'field' => $key );
			$prefix = ( $field['label'] ?? $key ) . ' — ';
			if ( null !== $participant_position ) {
				$context['participant_index'] = $participant_position;
				$prefix = sprintf( 'Partecipante %d, ', $participant_position + 1 ) . $prefix;
			}
			if ( is_array( $value ) ) {
				return new WP_Error( 'mi_participant_field_invalid', $prefix . 'Inserisci un valore valido.', $context );
			}
			$value = trim( (string) $value );
			if ( '' === $value ) {
				if ( ! empty( $field['required'] ) ) {
					return new WP_Error( 'mi_participant_field_required', $prefix . 'Questo campo è obbligatorio.', $context );
				}
				continue;
			}
			if ( 'email' === $field['type'] ) {
				$value = sanitize_email( $value );
				if ( ! is_email( $value ) ) return new WP_Error( 'mi_participant_email_invalid', $prefix . 'Inserisci un indirizzo email valido.', $context );
				$answers[ $key ] = $value;
			} elseif ( 'tel' === $field['type'] ) {
				$value = self::normalize_phone( $value );
				if ( ! preg_match( '/^\+[1-9][0-9().\s-]{6,30}$/', $value ) ) return new WP_Error( 'mi_participant_phone_invalid', $prefix . 'Inserisci un numero di telefono valido.', $context );
				$answers[ $key ] = $value;
			} elseif ( 'date' === $field['type'] ) {
				$date = DateTimeImmutable::createFromFormat( '!Y-m-d', $value, wp_timezone() );
				$today = new DateTimeImmutable( 'today', wp_timezone() );
				$oldest = $today->modify( '-120 years' );
				// I campi personalizzati già pubblicati possono non avere una regola esplicita.
				$date_rule = $field['date_rule'] ?? ( str_starts_with( $key, 'custom_' ) ? 'any' : 'past' );
				$future_rule = 'future' === $date_rule;
				$invalid_date = ! $date || $date->format( 'Y-m-d' ) !== $value || ( 'any' !== $date_rule && ( $future_rule ? $date < $today || $date > $today->modify( '+20 years' ) : $date > $today || $date < $oldest ) );
				if ( $invalid_date ) {
					return new WP_Error( 'mi_participant_date_invalid', $prefix . 'Controlla la data inserita.', $context );
				}
				$answers[ $key ] = $value;
			} elseif ( in_array( $field['type'], array( 'select', 'yesno' ), true ) ) {
				if ( ! in_array( $value, $field['options'], true ) ) {
					return new WP_Error( 'mi_participant_choice_invalid', $prefix . 'Seleziona una delle opzioni disponibili.', $context );
				}
				$answers[ $key ] = $value;
			} else {
				$value = sanitize_textarea_field( $value );
				if ( mb_strlen( $value, 'UTF-8' ) > (int) ( $field['max_length'] ?? 300 ) ) {
					return new WP_Error( 'mi_participant_text_invalid', $prefix . 'Accorcia il testo inserito.', $context );
				}
				$answers[ $key ] = $value;
			}
		}
		return $answers;
	}

	public static function relay_only_keys( $fields ) {
		return array_values( array_map( static function ( $field ) { return $field['key']; }, array_filter( (array) $fields, static function ( $field ) { return 'SHEETS_ONLY' === ( $field['retention'] ?? 'STANDARD' ); } ) ) );
	}
}

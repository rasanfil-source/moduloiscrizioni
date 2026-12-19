<?php

defined( 'ABSPATH' ) || exit;

/** Methods retain the scope of the hosting class. */
trait MI_Travel_Presentation {
	public static function pending_email( $event_id, array $participant_management = array(), $order_code = '', array $economic = array() ) {
		$message = 'Il posto all’evento resta riservato in attesa della conferma del passaggio richiesto. Durante l’attesa non è richiesto alcun pagamento.';
		if ( $order_code ) $message .= ' Prenotazione ' . sanitize_text_field( $order_code ) . '.';
		if ( isset( $economic['total_cents'] ) ) $message .= ' Quota prevista per la prenotazione: ' . number_format( (int) $economic['total_cents'] / 100, 2, ',', '.' ) . ' €.';
		$html = '<p>' . esc_html( $message ) . '</p>';
		$actions = array( array( 'label' => 'Pagina dell’evento', 'url' => MI_Shortcode::url_iscrizione( $event_id ) ) );
		$single_participant = 1 === count( $participant_management );
		foreach ( $participant_management as $person ) {
			$participant_id = absint( $person['participant_id'] ?? 0 );
			$cancel_url = esc_url_raw( (string) ( $person['url'] ?? '' ), array( 'https' ) );
			if ( ! $participant_id || ! $cancel_url ) continue;
			$name = sanitize_text_field( (string) ( $person['name'] ?? '' ) );
			$label = ! $single_participant && $name ? ' di ' . $name : '';
			$actions[] = array( 'label' => 'Annullare la partecipazione' . $label, 'url' => $cancel_url );
		}
		// La scheda personale viene aggiunta da booking_cards, come nelle altre conferme.
		$snapshot = MI_Modello_Email::crea_istantanea_istituzionale( $event_id, 'Partecipazione in attesa di passaggio — ' . get_the_title( $event_id ), $message, $html, $message, $actions, true );
		$snapshot['travel_confirmation_buttons'] = true;
		return $snapshot;
	}

	/** Riepilogo nella conferma, letto dai viaggi effettivamente registrati. */
	public static function participant_summary( array $person, array $people ) {
		$by_id = array_column( $people, null, 'participant_id' );
		$companion = $by_id[$person['companion_of'] ?? 0] ?? null;
		if ( 'OWN' === $person['mode'] && $companion && ( ! isset( $companion['person_status'] ) || self::admitted( $companion ) ) ) return 'Viaggio in auto con ' . trim( $companion['first_name'] . ' ' . $companion['last_name'] );
		if ( 'DRIVER' === $person['mode'] ) return 'Viaggio con auto propria' . ( $person['seats'] > 0 ? ' · Posti offerti: ' . (int) $person['seats'] : ' · Nessun posto offerto' );
		if ( 'OWN' === $person['mode'] ) return 'Trasferimento autonomo';
		$line = self::state_label( $person['state'] );
		$driver = $by_id[$person['driver_id'] ?? 0] ?? null;
		if ( $driver ) $line .= ' · Con ' . trim( $driver['first_name'] . ' ' . $driver['last_name'] );
		return $line . ( ! empty( $person['required_ride'] ) ? ' · Partecipa solo con passaggio' : ' · Partecipa anche senza passaggio' );
	}

	/** Equipaggi letti solo nel contesto gestionale autorizzato. */
	public static function management_crews( $event_id ) {
		if ( ! MI_Portal_Management::allowed() || ! MI_Access::can_access_event( $event_id ) ) return array();
		$rows = self::rows( $event_id ); $crews = array(); $needs_attention = array();
		$by_id = array_column( $rows, null, 'participant_id' );
		$without_seats = array();
		$independent = array();
		$waiting = array();
		foreach ( $rows as $driver ) {
			if ( ! self::admitted( $driver ) && ! self::historical_driver( $driver ) ) continue;
			if ( 'NEED' === $driver['mode'] && 'WAITING' === $driver['state'] ) {
				$waiting[ (int) $driver['required_ride'] ][] = trim( $driver['first_name'] . ' ' . $driver['last_name'] );
				continue;
			}
			$offer_elapsed = 'OFFERED' === $driver['state'] && ! empty( $driver['offer_expires_at'] ) && strtotime( $driver['offer_expires_at'] . ' UTC' ) <= time();
			if ( 'NEED' === $driver['mode'] && ( in_array( $driver['state'], array( 'DECLINED', 'EXPIRED' ), true ) || $offer_elapsed ) ) {
				$needs_attention[] = array( 'participant_id' => (int) $driver['participant_id'], 'registration_id' => (int) $driver['registration_id'], 'driver_id' => 0, 'source_driver_id' => (int) ( $driver['driver_id'] ?? 0 ), 'offer_expires_at' => $driver['offer_expires_at'] ?? '', 'mode' => $driver['mode'], 'state' => $driver['state'], 'economic_mode' => $driver['economic_mode'] ?? '', 'name' => trim( $driver['first_name'] . ' ' . $driver['last_name'] ), 'status' => 'DECLINED' === $driver['state'] ? 'Proposta rifiutata' : 'Proposta scaduta' );
				continue;
			}
			if ( 'OWN' === $driver['mode'] && empty( $driver['companion_of'] ) ) {
				$id = $driver['registration_id'];
				$independent[$id]['multiple'] = (int) ( $driver['booking_quantity'] ?? 0 ) > 1;
				$independent[$id]['names'][] = trim( $driver['first_name'] . ' ' . $driver['last_name'] );
				$independent[$id]['people'][] = array( 'participant_id' => (int) $driver['participant_id'], 'registration_id' => (int) $id, 'economic_mode' => $driver['economic_mode'] ?? '', 'name' => trim( $driver['first_name'] . ' ' . $driver['last_name'] ), 'mode' => 'OWN', 'state' => 'NONE', 'movable' => ! self::booking_expired( $driver ) && is_email( $driver['buyer_email'] ) );
			}
			if ( 'OWN' === $driver['mode'] && ! empty( $driver['companion_of'] ) ) {
				$linked_driver = $by_id[$driver['companion_of']] ?? null;
				if ( ! self::crew_driver( $linked_driver ) ) $needs_attention[] = array( 'participant_id' => (int) $driver['participant_id'], 'registration_id' => (int) $driver['registration_id'], 'mode' => $driver['mode'], 'state' => $driver['state'], 'economic_mode' => $driver['economic_mode'] ?? '', 'companion_of' => (int) $driver['companion_of'], 'name' => trim( $driver['first_name'] . ' ' . $driver['last_name'] ), 'status' => 'Accompagnatore senza auto assegnata' );
			}
			if ( 'DRIVER' !== $driver['mode'] ) continue;
			$members = array(); $reserved = 0; $assigned = 0;
			foreach ( $rows as $person ) {
				if ( ! self::admitted( $person ) ) continue;
				$kind = '';
				if ( (int) ( $person['companion_of'] ?? 0 ) === (int) $driver['participant_id'] ) $kind = 'Accompagnatore già a bordo';
				elseif ( (int) $person['driver_id'] === (int) $driver['participant_id'] && 'ASSIGNED' === $person['state'] ) { $kind = 'Passaggio confermato'; ++$assigned; }
				elseif ( (int) $person['driver_id'] === (int) $driver['participant_id'] && 'OFFERED' === $person['state'] && strtotime( $person['offer_expires_at'] . ' UTC' ) > time() ) { $kind = 'In attesa di risposta'; ++$reserved; }
				if ( $kind ) $members[] = array( 'participant_id' => (int) $person['participant_id'], 'registration_id' => (int) $person['registration_id'], 'driver_id' => (int) ( $person['driver_id'] ?? 0 ), 'mode' => $person['mode'], 'state' => $person['state'], 'economic_mode' => $person['economic_mode'] ?? '', 'offer_expires_at' => $person['offer_expires_at'] ?? '', 'name' => trim( $person['first_name'] . ' ' . $person['last_name'] ), 'status' => $kind );
			}
			if ( ! self::admitted( $driver ) && ! $members ) continue;
			$crews[] = array( 'driver' => trim( $driver['first_name'] . ' ' . $driver['last_name'] ), 'booking_quantity' => (int) $driver['booking_quantity'], 'origin' => $driver['origin'], 'departure' => $driver['departure_at'] ? wp_date( 'd/m/Y H:i', strtotime( $driver['departure_at'] . ' UTC' ), wp_timezone() ) : 'Da definire', 'phone' => (string) $driver['buyer_phone'], 'email' => (string) $driver['buyer_email'], 'price_cents' => (int) $driver['price_cents'], 'seats' => (int) $driver['seats'], 'available' => self::driver_bookable( $driver ) ? self::free_seats( $driver, $rows ) : 0, 'assigned' => $assigned, 'reserved' => $reserved, 'members' => $members );
			$crews[count( $crews ) - 1]['driver_id'] = (int) $driver['participant_id'];
			if ( (int) $driver['seats'] <= 0 ) $without_seats[] = array_pop( $crews );
		}
		$result = array_merge( $crews, $without_seats );
		foreach ( $waiting as $required => $names ) $result[] = array( 'waiting' => $names, 'required' => (bool) $required );
		if ( $independent ) $result[] = array( 'independent' => array_values( $independent ) );
		if ( $needs_attention ) $result[] = array( 'needs_attention' => $needs_attention );
		return $result;
	}

	public static function management_details( $event_id, $registration_id, &$forms = null ) {
		$config = is_array( $forms ) ? self::config( $event_id ) : array();
		$rows = self::rows( $event_id ); $result = array();
		$rides = is_array( $forms ) ? self::available_rides( $rows ) : array();
		foreach ( $rows as $row ) {
			if ( (int) $row['registration_id'] !== (int) $registration_id ) continue;
			if ( is_array( $forms ) ) $forms[$row['participant_id']] = self::mode_form( $row, $config, false, $rides, $rows );
			$lines = array( self::participant_summary( $row, $rows ) );
			if ( 'DRIVER' === $row['mode'] ) foreach ( $rows as $passenger ) {
				if ( ! self::admitted( $passenger ) ) continue;
				$name = trim( $passenger['first_name'] . ' ' . $passenger['last_name'] );
				if ( (int) ( $passenger['companion_of'] ?? 0 ) === (int) $row['participant_id'] ) $lines[] = 'Accompagnatore: ' . $name;
				elseif ( (int) $passenger['driver_id'] === (int) $row['participant_id'] && 'ASSIGNED' === $passenger['state'] ) $lines[] = $name . ': ' . self::state_label( $passenger['state'] );
				elseif ( (int) $passenger['driver_id'] === (int) $row['participant_id'] && 'OFFERED' === $passenger['state'] && ! empty( $passenger['offer_expires_at'] ) && strtotime( $passenger['offer_expires_at'] . ' UTC' ) > time() ) $lines[] = $name . ': ' . self::state_label( $passenger['state'] );
			}
			$driver = array_column( $rows, null, 'participant_id' )[$row['driver_id'] ?? $row['companion_of'] ?? 0] ?? $row;
			if ( isset( $driver['person_status'] ) && ! self::admitted( $driver ) && ! self::historical_driver( $driver ) ) $driver = array();
			if ( ! empty( $driver['origin'] ) ) $lines[] = 'Partenza: ' . $driver['origin'];
			if ( ! empty( $driver['departure_at'] ) ) $lines[] = 'Orario: ' . MI_Email_Date::utc( $driver['departure_at'] );
			if ( 'OWN' !== $row['mode'] ) $lines[] = 'Contributo A/R: ' . number_format( $row['price_cents'] / 100, 2, ',', '.' ) . ' €';
			if ( 'OFFERED' === $row['state'] && ! empty( $row['offer_expires_at'] ) ) $lines[] = 'Risposta entro: ' . wp_date( 'd/m/Y H:i', strtotime( $row['offer_expires_at'] . ' UTC' ), wp_timezone() );
			$result[(int) $row['participant_id']] = $lines;
		}
		return $result;
	}

	public static function confirmation_email( array $snapshot, array $event, $registration_id ) {
		if ( empty( $event['travel']['enabled'] ) ) return $snapshot;
		global $wpdb;
		$people = $wpdb->get_results( $wpdb->prepare( "SELECT t.*,p.first_name,p.last_name FROM {$wpdb->prefix}mi_travel t JOIN {$wpdb->prefix}mi_participants p ON p.id=t.participant_id WHERE t.registration_id=%d AND t.event_id=%d AND p.status='ACTIVE' ORDER BY t.participant_id", $registration_id, $event['id'] ), ARRAY_A );
		self::check();
		$lines = array();
		foreach ( $people as $person ) {
			if ( 'DRIVER' === $person['mode'] ) {
				$seats = (int) $person['seats'];
				$line = 'Trasferimento con auto propria' . ( $seats > 0 ? ' e offerta di ' . $seats . ( 1 === $seats ? ' posto' : ' posti' ) : '' );
			} elseif ( 'OWN' === $person['mode'] ) {
				$line = 'Trasferimento autonomo';
			} elseif ( 'NEED' === $person['mode'] ) {
				if ( 'WAITING' === $person['state'] ) $line = ! empty( $person['required_ride'] ) ? 'In attesa di passaggio necessario per partecipare' : 'In attesa di passaggio';
				else $line = self::state_label( $person['state'] );
			} else continue;
			if ( ! empty( $person['companion_of'] ) ) $line = self::participant_summary( $person, $people );
			if ( '' === $line ) continue;
			$lines[] = ( count( $people ) > 1 ? trim( $person['first_name'] . ' ' . $person['last_name'] ) . ': ' : '' ) . $line;
		}
		if ( ! $lines ) return $snapshot;
		$snapshot['html'] .= '<p><strong>Spostamenti:</strong><br>' . implode( '<br>', array_map( 'esc_html', $lines ) ) . '</p>';
		$snapshot['testo'] .= "\n\nSpostamenti:\n" . implode( "\n", $lines );
		return $snapshot;
	}

	/** Recapiti personali correnti, con ripiego sui recapiti della prenotazione. */
	private static function person_contacts( array $person ) {
		$extra = json_decode( (string) ( $person['extra_json'] ?? '' ), true );
		$extra = is_array( $extra ) ? $extra : array();
		$email = ''; $phone = '';
		foreach ( array( 'participant_email', 'email' ) as $key ) {
			$value = $extra[$key] ?? '';
			if ( is_string( $value ) && is_email( $value ) ) { $email = sanitize_email( $value ); break; }
		}
		foreach ( array( 'participant_phone', 'phone' ) as $key ) {
			$value = $extra[$key] ?? '';
			if ( is_string( $value ) && strlen( preg_replace( '/\D/', '', $value ) ) >= 6 ) { $phone = MI_Field_Schema::normalize_phone( $value ); break; }
		}
		$personal_email = '' !== $email;
		$personal_phone = '' !== $phone;
		if ( ! $email ) {
			$fallback = sanitize_email( $person['buyer_email'] ?? '' );
			$email = is_email( $fallback ) ? $fallback : '';
		}
		if ( ! $phone ) $phone = MI_Field_Schema::normalize_phone( (string) ( $person['buyer_phone'] ?? '' ) );
		return array( 'email' => $email, 'phone' => $phone, 'personal_email' => $personal_email, 'personal_phone' => $personal_phone );
	}

	public static function booking_cards( array $snapshot, array $event, $registration_id, $drivers_only = false, $demo = false, $include_links = true ) {
		if ( empty( $event['travel']['enabled'] ) ) return $snapshot;
		$rows = self::rows( $event['id'] );
		$config = self::config( $event['id'] );
		if ( $demo ) {
			$registration_id = 1;
			$driver = array( 'participant_id' => 1, 'registration_id' => 1, 'event_id' => $event['id'], 'first_name' => 'Conducente', 'last_name' => 'di prova', 'mode' => 'DRIVER', 'state' => 'NONE', 'seats' => 2, 'price_cents' => 0, 'origin' => 'Punto di ritrovo dimostrativo', 'departure_at' => null, 'required_ride' => 0, 'driver_id' => 0, 'companion_of' => 0, 'decision_deadline_at' => null, 'person_status' => 'ACTIVE', 'booking_status' => 'CONFIRMED', 'booking_expires_at' => null, 'capacity_released_at' => null, 'booking_total_cents' => 0, 'buyer_email' => 'conducente@example.invalid', 'buyer_phone' => '060000000' );
			$passenger = array_replace( $driver, array( 'participant_id' => 2, 'registration_id' => 2, 'first_name' => 'Passeggero', 'mode' => 'NEED', 'state' => 'ASSIGNED', 'driver_id' => 1, 'buyer_email' => 'passeggero@example.invalid' ) );
			$rows = array( $driver, $passenger );
			$config['instructions'] = '';
			$config['deadline'] = '';
		}
		$html = '';
		$text = '';
		$participants = array_filter( $rows, static function ( $person ) use ( $registration_id, $drivers_only ) {
			return (int) $person['registration_id'] === (int) $registration_id && 'ACTIVE' === $person['person_status'] && ( ! $drivers_only || self::driver_active( $person ) );
		} );
		if ( ! $drivers_only && count( $participants ) > 1 ) {
			$drivers = array_filter( $participants, array( self::class, 'crew_driver' ) );
			if ( count( $drivers ) === 1 ) {
				$driver = reset( $drivers );
				$companions = array_filter( $participants, static function ( $person ) use ( $driver ) {
					return (int) ( $person['companion_of'] ?? 0 ) === (int) $driver['participant_id'];
				} );
				if ( count( $companions ) === count( $participants ) - 1 ) {
					return self::shared_car_confirmation( $snapshot, $event, $driver, $participants, $config, $include_links, $rows );
				}
			}
		}
		foreach ( $participants as $person ) {
			$name = trim( $person['first_name'] . ' ' . $person['last_name'] );
			$url = '';
			if ( $include_links ) $url = $demo ? MI_Shortcode::url_iscrizione( $event['id'] ) . '#riepilogo-dimostrativo' : self::url( $person['participant_id'] );
			if ( 'OWN' === $person['mode'] && empty( $person['companion_of'] ) ) {
				$label = 'Gestione degli spostamenti di ' . $name;
				$html .= '<p><a href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a></p>';
				$text .= $label . ': ' . $url . "\n";
				continue;
			}
			$driver_offer = 'DRIVER' === $person['mode'] && (int) $person['seats'] > 0 && self::driver_active( $person );
			if ( $driver_offer || 'NEED' === $person['mode'] ) $snapshot['travel_confirmation_buttons'] = true;
			$intro_html = '';
			$intro_text = '';
			if ( $driver_offer && ! $drivers_only ) {
				$offered = (int) $person['seats'];
				$free = self::free_seats( $person, $rows );
				$occupied = max( 0, $offered - $free );
				$thanks = 1 === $offered ? 'Siamo grati per il posto messo a disposizione in auto.' : 'Siamo grati per i ' . $offered . ' posti messi a disposizione in auto.';
				if ( self::departed( $person ) ) {
					$availability = 'La partenza dell’auto è già avvenuta. Non sono disponibili nuovi posti per questo viaggio.';
				} elseif ( $free === $offered ) {
					$availability = 1 === $offered ? 'Al momento è ancora libero l’unico posto offerto.' : 'Al momento sono ancora liberi tutti e ' . $offered . ' i posti offerti.';
				} elseif ( 0 === $free ) {
					$availability = 1 === $offered ? 'Il posto offerto è già assegnato o impegnato in una proposta.' : 'Tutti i ' . $offered . ' posti offerti sono già assegnati o impegnati in una proposta.';
				} else {
					$free_label = 1 === $free ? 'È ancora libero 1 posto su ' . $offered : 'Sono ancora liberi ' . $free . ' posti su ' . $offered;
					$occupied_label = 1 === $occupied ? 'l’altro è già assegnato o impegnato in una proposta.' : 'gli altri ' . $occupied . ' sono già assegnati o impegnati in una proposta.';
					$availability = $free_label . '; ' . $occupied_label;
				}
				$intro_html = '<p>' . esc_html( $thanks ) . '</p><p>' . esc_html( $availability ) . '</p>';
				$intro_text = $thanks . "\n\n" . $availability . "\n\n";
			}
			$travel = $person;
			$external = false;
			ob_start();
			$heading = $drivers_only || count( $participants ) > 1 ? 'Viaggio di ' . $name : ( $driver_offer ? 'Ecco il riepilogo del viaggio' : 'Riepilogo del viaggio' );
			self::render_summary( $travel, $rows, $config, $external, false, $heading, $driver_offer );
			$card = str_replace( array( '<h2>', '<h3>' ), array( '<h2 style="font-family:Arial,Helvetica,sans-serif;font-size:18px;line-height:1.35;margin:0 0 16px;">', '<h3 style="font-family:Arial,Helvetica,sans-serif;font-size:17px;margin:20px 0 10px;">' ), ob_get_clean() );
			$html .= '<div style="border-top:1px solid #dbe1e7;margin-top:24px;padding-top:20px">' . $intro_html . $card
				. ( $driver_offer && ! $drivers_only ? '<p>Per maggiori dettagli può consultare la scheda di viaggio.</p>' : '' )
				. ( $url ? MI_Modello_Email::pulsante_email( count( $participants ) > 1 ? 'Aprire la scheda di viaggio di ' . $name : 'Aprire la scheda di viaggio', $url, $snapshot['identita']['secondary_color'] ?? '' ) : '' ) . '</div>';
			$text .= $intro_text . wp_strip_all_tags( str_replace( array( '</p>', '</li>', '</h2>', '</h3>', '<br>' ), "\n", $card ) ) . "\n";
			if ( $driver_offer && ! $drivers_only ) $text .= "Per maggiori dettagli può consultare la scheda di viaggio.\n";
			if ( $url ) $text .= 'Aprire la scheda di viaggio: ' . $url . "\n";
		}
		$snapshot['html'] .= $html;
		$snapshot['testo'] .= "\n\n" . $text;
		return $snapshot;
	}

	private static function shared_car_confirmation( $snapshot, $event, $driver, $participants, $config, $include_links, $rows = array() ) {
		$standard = ! empty( $snapshot['conferma_iscrizione'] );
		$custom_html = $custom_text = $standard;
		if ( ! $standard ) {
			$count = count( $participants );
			$names = array_map( static function ( $person ) { return trim( $person['first_name'] . ' ' . $person['last_name'] ); }, $participants );
			$list = '<ul><li>' . implode( '</li><li>', array_map( 'esc_html', $names ) ) . '</li></ul>';
			$text_list = "\n- " . implode( "\n- ", $names );
			$title = $event['title'] ?? get_the_title( $event['id'] );
			// I modelli salvati dal wizard conservano integralmente introduzione e dettagli.
			$saved = get_post_meta( $event['id'], '_mi_email_template', true );
			$custom_html = ! empty( $saved['html'] );
			$custom_text = ! empty( $saved['text'] );
			$html = preg_replace( '~(<p\b[^>]*>Buongiorno [^<>]+)\.</p>~u', '$1,</p>', $snapshot['html'], 1 );
			$text = preg_replace( '~^(Buongiorno [^\r\n]+)\.(?=\s|$)~u', '$1,', $snapshot['testo'], 1 );
			$html = preg_replace_callback( '~(?:[Ll]’iscrizione a|la sua iscrizione al|la sua iscrizione all’evento) <strong>' . preg_quote( esc_html( $title ), '~' ) . '</strong> è stata registrata\.(?: Siamo felici che abbia scelto di partecipare\.)?</p>~u', static function () use ( $title, $count, $list ) {
				return 'la sua iscrizione all’evento <strong>' . esc_html( $title ) . '</strong> è stata registrata. Siamo felici che abbia scelto di partecipare. Sono incluse <strong>' . $count . ' persone</strong>:</p>' . $list;
			}, $html, 1, $html_matches );
			$text = preg_replace_callback( '~(?:[Ll]’iscrizione a|la sua iscrizione al|la sua iscrizione all’evento) ' . preg_quote( $title, '~' ) . ' è stata registrata\.(?: Siamo felici che abbia scelto di partecipare\.)?(?=\r?\n|$)~u', static function () use ( $title, $count, $text_list ) {
				return 'la sua iscrizione all’evento ' . $title . ' è stata registrata. Siamo felici che abbia scelto di partecipare. Sono incluse ' . $count . ' persone:' . $text_list;
			}, $text, 1, $text_matches );
			if ( ! $html_matches ) $html .= '<p><strong>Persone che viaggiano nella stessa auto</strong></p>' . $list;
			if ( ! $text_matches ) $text .= "\n\nPersone che viaggiano nella stessa auto:" . $text_list;
			$html = preg_replace( '~<br\s*/?>\s*<strong>Partecipazione:</strong>\s*' . $count . ' partecipanti(?: — Iscrizione)?(?=</p>|<br)~u', '', $html );
			$text = preg_replace( '~\r?\nPartecipazione: ' . $count . ' partecipanti(?: — Iscrizione)?(?=\r?\n|$)~u', '', $text );
			$html = str_replace( '<strong>Dove:</strong>', '<strong>Destinazione:</strong>', $html );
			$text = str_replace( "\nDove: ", "\nDestinazione: ", $text );
		}
		$departure = empty( $driver['departure_at'] ) ? false : strtotime( $driver['departure_at'] . ' UTC' );
		$instructions = trim( $config['instructions'] );
		$origin = $driver['origin'];
		// In alcune prenotazioni storiche il ritrovo compare solo nelle istruzioni.
		if ( ! $departure && preg_match( '/^Appuntamento (?:a|alla|presso) ([^\r\n]+?) alle (?:ore )?(\d{1,2})[.:](\d{2})(?: in punto)?\.?$/iu', $instructions, $match ) ) {
			$start = self::local_timestamp( $event['event_starts_at'] ?? '' );
			if ( $start && wp_date( 'H:i', $start, wp_timezone() ) === sprintf( '%02d:%02d', $match[2], $match[3] ) ) {
				$departure = $start;
				if ( '' === $origin ) $origin = $match[1];
			}
		}
		if ( ! $standard && $custom_html ) $html = $snapshot['html'] . '<p><strong>Persone che viaggiano nella stessa auto</strong></p>' . $list;
		if ( ! $standard && $custom_text ) $text = $snapshot['testo'] . "\n\nPersone che viaggiano nella stessa auto:" . $text_list;
		$details = array();
		if ( $departure ) {
			$short_date = array( self::travel_date( $departure ), wp_date( 'd/m/Y, H:i', $departure, wp_timezone() ) );
			foreach ( $short_date as $date ) {
				if ( ! $custom_html ) $html = str_replace( '<strong>Quando:</strong> ' . $date . '<br>', '', $html );
				if ( ! $custom_text ) $text = str_replace( "\nQuando: " . $date . "\n", "\n", $text );
			}
			$remaining = self::additional_departure_instructions( $instructions, $origin, wp_date( 'H:i', $departure, wp_timezone() ) );
			$precise = $remaining !== $instructions && preg_match( '/in punto/iu', $instructions );
			$meeting = trim( $origin . ', ' . self::travel_date( $departure ), ', ' );
			$details[] = '<strong>Appuntamento:</strong> ' . esc_html( $meeting ) . ( $precise ? ' in punto' : '' );
			$instructions = $remaining;
		}
		if ( $instructions !== '' ) $details[] = nl2br( esc_html( $instructions ) );
		$details[] = '<strong>Trasferimento:</strong> in auto con ' . esc_html( trim( $driver['first_name'] . ' ' . $driver['last_name'] ) );
		if ( (int) $driver['seats'] > 0 ) {
			$details[] = 'Posti offerti ad altri iscritti: ' . (int) $driver['seats'] . '.';
			foreach ( $rows as $passenger ) {
				if ( (int) ( $passenger['driver_id'] ?? 0 ) !== (int) $driver['participant_id'] || ! self::admitted( $passenger ) ) continue;
				$assigned = 'ASSIGNED' === $passenger['state'];
				if ( ! $assigned && ( 'OFFERED' !== $passenger['state'] || strtotime( $passenger['offer_expires_at'] . ' UTC' ) <= time() ) ) continue;
				$details[] = ( $assigned ? 'Posto confermato per ' : 'Posto riservato in attesa di risposta per ' ) . esc_html( trim( $passenger['first_name'] . ' ' . $passenger['last_name'] ) ) . '.';
			}
			$details[] = 'Posti ancora liberi: ' . self::free_seats( $driver, $rows ) . '.';
		}
		if ( (int) $driver['seats'] > 0 && (int) $driver['price_cents'] > 0 ) $details[] = 'Rimborso previsto per ogni posto offerto: ' . number_format( $driver['price_cents'] / 100, 2, ',', '.' ) . ' € per l’intero viaggio di andata e ritorno.';
		if ( $standard ) {
			$snapshot['viaggio_auto'] = array(
				'righe' => array_map( static function ( $line ) {
					return html_entity_decode( strip_tags( $line ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
				}, $details ),
				'url' => $include_links ? self::url( $driver['participant_id'] ) : '',
			);
			return $snapshot;
		}
		$html .= '<p>' . implode( '<br>', $details ) . '</p>';
		$text .= "\n\n" . html_entity_decode( strip_tags( implode( "\n", $details ) ), ENT_QUOTES, 'UTF-8' );
		if ( $include_links ) {
			$url = self::url( $driver['participant_id'] );
			$html .= MI_Modello_Email::pulsante_email( 'Aprire la scheda di viaggio', $url, $snapshot['identita']['secondary_color'] ?? '' );
			$text .= "\n\nAprire la scheda di viaggio: " . $url;
		}
		$snapshot['html'] = $html;
		$snapshot['testo'] = $text;
		$snapshot['shared_car_confirmation'] = true;
		$snapshot['cancellation_before_event'] = true;
		return $snapshot;
	}

	private static function render_summary( $row, $rows, $config, &$has_external_passages, $show_booking = true, $heading = 'Riepilogo del viaggio', $driver_offer_email = false ) {
		$id = (int) $row['participant_id'];
		$deadline = self::local_timestamp( $config['deadline'] );
		$deadline_passed = ! $deadline || $deadline <= time();
		$decision_deadline = empty( $row['decision_deadline_at'] ) ? false : strtotime( $row['decision_deadline_at'] . ' UTC' );
		$assigned = array();
		echo '<section class="travel-summary" aria-label="Riepilogo del trasferimento"><h2>' . esc_html( $heading ) . '</h2>';
		if ( $show_booking && ! in_array( $row['booking_status'], array( 'CONFIRMED', 'TRAVEL_PENDING' ), true ) ) echo '<p><strong>Iscrizione: ' . esc_html( array( 'CONFIRMED' => 'Confermata', 'PENDING_PAYMENT' => 'Pagamento atteso', 'TRAVEL_PENDING' => 'In attesa di passaggio', 'CANCELLED' => 'Annullata', 'EXPIRED' => 'Scaduta', 'WAITLISTED' => 'In lista d’attesa', 'WAITLIST_OFFERED' => 'Posto proposto' )[$row['booking_status']] ?? $row['booking_status'] ) . '</strong></p>';
		if ( ! $decision_deadline && 'OFFERED' !== $row['state'] && 'DRIVER' !== $row['mode'] && trim( $config['instructions'] ) !== '' ) echo '<p>' . nl2br( esc_html( $config['instructions'] ) ) . '</p>';
		if ( ! $deadline_passed && in_array( $row['state'], array( 'WAITING', 'DECLINED', 'EXPIRED' ), true ) ) {
			$now = time();
			$start = self::local_timestamp( (string) get_post_meta( $row['event_id'], '_mi_event_starts_at', true ) );
			list( $cutoff, $reopens, $last ) = self::offer_windows( $deadline, $start, $now );
			if ( ! $decision_deadline && self::admitted( $row ) ) echo self::participation_outcome( $row, $deadline );
			if ( $now >= $cutoff && $reopens && ! $decision_deadline ) {
				echo '<p>La lista riaprirà dal <strong>' . esc_html( wp_date( 'd/m/Y H:i', $reopens, wp_timezone() ) ) . '</strong> fino al <strong>' . esc_html( wp_date( 'd/m/Y H:i', $last, wp_timezone() ) ) . '</strong>. ' . ( 'WAITING' === $row['state'] ? 'La richiesta resta in lista.' : 'Durante questo intervallo sarà possibile rientrare in lista.' ) . '</p>';
			} elseif ( $now >= $cutoff && 'WAITING' === $row['state'] && ! $decision_deadline ) {
				echo '<p>Il tempo per nuove proposte automatiche è terminato.</p>';
			}
		}
		if ( 'DRIVER' === $row['mode'] && ! $deadline_passed && $deadline - time() < self::event_offer_window_for( $row['event_id'] ) ) echo '<p>Al momento è possibile ridurre o ritirare i posti. Per aumentarli occorre una finestra completa di risposta.</p>';
		if ( 'WAITING' === $row['state'] && $decision_deadline > time() ) {
			echo '<p><strong>' . ucfirst( self::lost_ride_description( self::previous_lost_ride_state( $row ) ) ) . ' non è più disponibile.</strong> Non c’è più tempo per proporle un altro passaggio.</p>';
			echo self::loss_decision_html( $row, $show_booking );
		}
		elseif ( false !== $decision_deadline && $decision_deadline <= time() && ! empty( $row['required_ride'] ) && 'WAITING' === $row['state'] ) echo '<p>Il termine per scegliere è trascorso; la cancellazione automatica della partecipazione è in elaborazione. Può ancora annullare la partecipazione da questa pagina.</p>';
		$labels = array( 'WAITING' => 'In lista d’attesa per un passaggio', 'OFFERED' => 'Passaggio proposto: risponda entro la scadenza indicata', 'ASSIGNED' => 'Passaggio assegnato', 'DECLINED' => 'Proposta rifiutata', 'EXPIRED' => 'Proposta scaduta', 'CLOSED' => 'Passaggio chiuso', 'NONE' => 'Viaggio autonomo' );
		$companion_driver = empty( $row['companion_of'] ) ? null : ( array_column( $rows, null, 'participant_id' )[$row['companion_of']] ?? null );
		if ( $companion_driver && self::admitted( $row ) && self::crew_driver( $companion_driver ) ) {
			$driver_name = trim( $companion_driver['first_name'] . ' ' . $companion_driver['last_name'] );
			echo '<p><strong>In auto con ' . esc_html( $driver_name ) . '</strong></p>';
		} elseif ( 'OFFERED' !== $row['state'] && 'DRIVER' !== $row['mode'] && ! ( 'WAITING' === $row['state'] && $decision_deadline ) ) {
			echo '<p><strong>' . esc_html( $labels[$row['state']] ?? $row['state'] ) . '</strong></p>';
		}
		if ( $show_booking && 'TRAVEL_PENDING' === $row['booking_status'] && ( ! $row['required_ride'] || 'ASSIGNED' === $row['state'] ) ) echo '<p>La prenotazione resta in attesa della conferma di un passaggio per chi ne ha bisogno.</p>';
		if ( in_array( $row['booking_status'], array( 'WAITLISTED', 'WAITLIST_OFFERED' ), true ) ) echo '<p>Occorre prima completare l’ammissione all’evento; i passaggi saranno cercati successivamente.</p>';
		if ( in_array( $row['state'], array( 'ASSIGNED', 'OFFERED' ), true ) ) {
			if ( 'ASSIGNED' === $row['state'] ) echo '<p>' . esc_html( self::describe( $row ) ) . '</p>';
			if ( 'OFFERED' === $row['state'] ) {
				$departure = strtotime( $row['departure_at'] . ' UTC' );
				echo '<p><strong>Ritrovo:</strong> ' . esc_html( $row['origin'] ) . '.';
				if ( trim( $config['instructions'] ) !== '' ) echo '<br>' . nl2br( esc_html( trim( $config['instructions'] ) ) );
				echo '<br><strong>Partenza:</strong> ' . esc_html( wp_date( 'j F Y', $departure, wp_timezone() ) . ', ore ' . wp_date( 'H:i', $departure, wp_timezone() ) ) . '.';
				echo '<br><strong>Rimborso spese:</strong> ' . ( (int) $row['price_cents'] > 0 ? '€' . number_format( $row['price_cents'] / 100, 2, ',', '.' ) . ' a persona per l’intero viaggio di andata e ritorno, da versare direttamente al conducente.' : 'Non è previsto alcun rimborso.' ) . '</p>';
				$warning = self::late_offer_warning( $row, $deadline );
				if ( $warning ) echo '<p><strong>' . esc_html( $warning ) . '</strong></p>';
				else {
					$decision = 'Può accettare o rifiutare il passaggio entro il ';
					echo '<p><strong>' . $decision . esc_html( self::travel_date( strtotime( $row['offer_expires_at'] . ' UTC' ) ) ) . '.</strong></p><p>' . 'Il posto in auto è riservato per lei fino a quella scadenza. Se non risponde, tornerà disponibile.' . '</p>';
					if ( ! $deadline_passed && ! $decision_deadline ) echo self::participation_outcome( $row, $deadline );
				}
			}
			$driver = array_column( $rows, null, 'participant_id' )[$row['driver_id']] ?? null;
			if ( $driver ) echo '<p>' . self::driver_contact_html( $driver ) . '</p>';
		}
		if ( 'DRIVER' === $row['mode'] ) {
			if ( ! (int) $row['seats'] ) echo '<p>Viaggerà con la propria auto.</p>';
			$reserved = array(); $companions = array();
			foreach ( $rows as $passenger ) {
				if ( ! self::admitted( $passenger ) ) continue;
				$name = trim( $passenger['first_name'] . ' ' . $passenger['last_name'] );
				$contacts = self::person_contacts( $passenger );
				$contact_line = implode( ' · ', array_filter( array( esc_html( $name ), $contacts['phone'] ? ( $contacts['personal_phone'] ? '' : 'telefono del referente ' ) . self::phone_link( $contacts['phone'] ) : '', $contacts['email'] ? ( $contacts['personal_email'] ? '' : 'email del referente ' ) . '<a href="mailto:' . esc_attr( $contacts['email'] ) . '">' . esc_html( $contacts['email'] ) . '</a>' : '' ) ) );
				if ( (int) ( $passenger['companion_of'] ?? 0 ) === $id ) $companions[] = $contact_line;
				elseif ( (int) $passenger['driver_id'] === $id ) {
					if ( 'ASSIGNED' === $passenger['state'] ) {
						$assigned[] = $contact_line;
					} elseif ( 'OFFERED' === $passenger['state'] && strtotime( $passenger['offer_expires_at'] . ' UTC' ) > time() ) {
						$reserved[] = array( $name, wp_date( 'd/m/Y H:i', strtotime( $passenger['offer_expires_at'] . ' UTC' ), wp_timezone() ) );
					} else {
						continue;
					}
					if ( (int) $passenger['registration_id'] !== (int) $row['registration_id'] ) $has_external_passages = true;
				}
			}
			foreach ( array( 'Accompagnatori della prenotazione' => $companions, 'Passeggeri confermati' => $assigned, 'Proposte in attesa di risposta' => $reserved ) as $heading => $names ) {
				if ( ! $names ) continue;
				echo '<h3>' . esc_html( $heading ) . '</h3><ul>';
				foreach ( $names as $entry ) {
					if ( is_array( $entry ) ) echo '<li>' . esc_html( $entry[0] ) . ' · <strong>Risposta entro il ' . esc_html( $entry[1] ) . '</strong></li>';
					else echo '<li>' . $entry . '</li>';
				}
				echo '</ul>';
			}
			if ( self::driver_bookable( $row ) ) echo '<p><strong>Posti ancora liberi:</strong> ' . self::free_seats( $row, $rows ) . '</p>';
			$departure = $row['departure_at'] ? wp_date( 'd/m/Y H:i', strtotime( $row['departure_at'] . ' UTC' ), wp_timezone() ) : '';
			if ( $departure || $row['origin'] ) {
				echo '<p><strong>Partenza:</strong> ' . esc_html( implode( ' · ', array_filter( array( $row['origin'], $departure ) ) ) ) . '</p>';
			} elseif ( (int) $row['seats'] > 0 ) {
				echo '<p><strong>Partenza:</strong> Da definire</p>';
			}
			$instructions = self::additional_departure_instructions( $config['instructions'], $row['origin'], $departure );
			if ( '' !== $instructions ) echo '<p>' . nl2br( esc_html( $instructions ) ) . '</p>';
			if ( (int) $row['seats'] > 0 && (int) $row['price_cents'] > 0 ) {
				$amount = esc_html( number_format( $row['price_cents'] / 100, 2, ',', '.' ) ) . ' €';
				echo $driver_offer_email
					? '<p>È previsto che ogni persona accolta in auto versi direttamente al conducente un contributo totale di ' . $amount . ' (per andata e ritorno)'
					: '<p><strong>Contributo per persona, andata e ritorno:</strong> ' . $amount . ' da versare direttamente al conducente';
				if ( (int) $row['booking_total_cents'] > 0 ) echo ', separatamente dalle quote dell’evento';
				echo '.</p>';
			} elseif ( $driver_offer_email ) {
				echo '<p>Il passaggio non prevede contributi da parte delle persone accolte in auto.</p>';
			}
		}
		echo '</section>';
	}

	private static function mode_form( $row, $config, $personal, array $rides, array $rows = array() ) {
		if ( self::booking_expired( $row ) ) return '';
		if ( 'ASSIGNED' === $row['state'] && self::departed( array_column( $rows, null, 'participant_id' )[$row['driver_id']] ?? $row ) ) return '';
		if ( ! empty( $row['companion_of'] ) ) return '<p>È già previsto come accompagnatore nella stessa prenotazione. Per modificare questa organizzazione, contatti la segreteria.</p>';
		if ( $config['enabled'] && self::admitted( $row ) && 'DRIVER' === $row['mode'] && 0 === (int) $row['seats'] && ! self::departed( $row ) && ! get_post_meta( $row['event_id'], '_mi_event_cancelled_at', true ) ) {
			return '<details class="travel-edit"><summary>Mi organizzo diversamente</summary><form method="post" data-travel-mode>' . ( $personal ? wp_nonce_field( 'mi_travel_' . $row['participant_id'], '_wpnonce', true, false ) : '' ) . '<input type="hidden" name="travel_action" value="own"><p>Anche gli accompagnatori della prenotazione risulteranno autonomi. Potrà poi richiedere un passaggio, se il termine è ancora aperto.</p><button type="submit">Confermi il trasferimento autonomo</button></form></details>';
		}
		if ( empty( $config['enabled'] ) || ! self::admitted( $row ) || ! in_array( $row['mode'], array( 'OWN', 'NEED' ), true ) || get_post_meta( $row['event_id'], '_mi_event_cancelled_at', true ) || get_post_meta( $row['event_id'], '_mi_event_cancellation_job', true ) ) return '';
		$need = 'OWN' === $row['mode'];
		$deadline = self::local_timestamp( $config['deadline'] );
		if ( $need && time() >= $deadline - self::event_offer_window_for( $row['event_id'] ) ) {
			$start = self::local_timestamp( (string) get_post_meta( $row['event_id'], '_mi_event_starts_at', true ) );
			list( , $reopens, $last ) = self::offer_windows( $deadline, $start, time() );
			if ( $reopens ) return '<p>Può richiedere un passaggio alla riapertura, dal <strong>' . esc_html( wp_date( 'd/m/Y H:i', $reopens, wp_timezone() ) ) . '</strong> fino al <strong>' . esc_html( wp_date( 'd/m/Y H:i', $last, wp_timezone() ) ) . '</strong>.</p>';
			return '<p>Il termine per richiedere un nuovo passaggio è trascorso.</p>';
		}
		if ( $personal && 'WAITING' === $row['state'] && ! empty( $row['decision_deadline_at'] ) && strtotime( $row['decision_deadline_at'] . ' UTC' ) > time() ) {
			$optional = empty( $row['required_ride'] );
			$intro = $optional ? '<p>Se lo desidera, può comunicarci che arriverà con mezzi propri.</p>' : '';
			$button_class = $optional ? ' class="travel-optional-action"' : '';
			return $intro . '<form method="post">' . wp_nonce_field( 'mi_travel_' . $row['participant_id'], '_wpnonce', true, false ) . '<input type="hidden" name="travel_action" value="own"><button type="submit"' . $button_class . '>Confermo che arriverò con mezzi propri</button></form>';
		}
		$edit_summary = $personal && 'NEED' === $row['mode'] && 'OFFERED' === $row['state'] ? 'Modifichi la richiesta di passaggio' : 'Modifichi il trasferimento';
		$html = '<details class="travel-edit"' . ( $personal && ! $need ? ' id="travel-own"' : '' ) . '><summary>' . esc_html( $edit_summary ) . '</summary><form method="post" data-travel-mode>';
		$driver_form = '';
		if ( ! $personal && $need ) {
			$driver_form = '<details class="travel-edit"><summary>Vado in auto e offro posti</summary><form method="post" data-travel-mode><input type="hidden" name="travel_action" value="driver"><label>Posti offerti per altri iscritti, esclusi conducente e accompagnatori già previsti<input type="number" name="seats" min="1" max="8" step="1" required></label><label>Località e punto di partenza<input name="origin" maxlength="180" required></label><label>Data e ora effettiva di partenza (gg/mm/aaaa hh:mm)<input name="departure" data-travel-departure placeholder="gg/mm/aaaa hh:mm" maxlength="16" required></label>';
			$driver_form .= '<p>Indichi il luogo e l’orario effettivi di partenza, dopo il termine dei passaggi e non oltre l’inizio dell’evento.</p>';
			$companions = self::driver_conversion_companions( $row, $rows );
			if ( $companions ) {
				$names = array_map( static function ( $person ) { return trim( $person['first_name'] . ' ' . $person['last_name'] ); }, $companions );
				$driver_form .= '<label><input type="checkbox" name="extend_booking" value="1">Estenda il cambio alle altre persone della prenotazione con viaggio autonomo: ' . esc_html( implode( ', ', $names ) ) . '.</label><p>Viaggeranno nella stessa auto come accompagnatori già a bordo. I posti offerti restano quelli disponibili per altri iscritti, esclusi questi accompagnatori.</p>';
			}
			if ( 'FIXED' === $config['price_mode'] ) $driver_form .= '<p>Contributo per persona, andata e ritorno: ' . esc_html( number_format( $config['price_cents'] / 100, 2, ',', '.' ) ) . ' € (stabilito per tutti dall’organizzatore).</p>';
			else $driver_form .= '<label>Contributo per persona, andata e ritorno (€)<input name="price" inputmode="decimal" value="0" required></label>';
			$driver_form .= '<p>La partenza deve essere successiva al termine dei passaggi e non oltre l’inizio dell’evento.</p><button type="submit">Confermi: Vado in auto e offro posti</button></form></details>';
		}
		if ( $personal ) $html .= wp_nonce_field( 'mi_travel_' . $row['participant_id'], '_wpnonce', true, false );
		$html .= '<input type="hidden" name="travel_action" value="' . ( $need ? 'need' : 'own' ) . '">';
		if ( $need ) {
			if ( $rides ) {
				$html .= '<label>Partenze disponibili<select name="ride" required><option value="">' . ( $personal ? 'Scelga il passaggio che desidera ricevere' : 'Scelga il passaggio per questa persona' ) . '</option>';
				foreach ( $rides as $ride ) {
					$label = $ride['origin'] . ' · ' . $ride['departure'] . ' · ' . $ride['seats'] . ( 1 === $ride['seats'] ? ' posto libero' : ' posti liberi' ) . ' · ' . ( $ride['price_cents'] ? number_format( $ride['price_cents'] / 100, 2, ',', '.' ) . ' € A/R' : 'gratuito' );
					$html .= '<option value="' . esc_attr( $ride['id'] . ':' . $ride['route_key'] ) . '">' . esc_html( $label ) . '</option>';
				}
				$html .= '<option value="queue">Qualsiasi partenza · proposta automatica</option></select></label>';
				if ( $personal ) $html .= '<p>Se sceglie una partenza, il posto viene assegnato quando conferma. Con «Qualsiasi partenza» riceverà una proposta da accettare.</p>';
			} else {
				$html .= '<p>Al momento non ci sono posti liberi. Può entrare in lista d’attesa per ricevere una proposta.</p><input type="hidden" name="ride" value="queue">';
			}
			$html .= '<label>Se manca il passaggio<select name="fallback" required><option value="">Scelga</option><option value="ANYWAY">Partecipo anche senza passaggio</option><option value="REQUIRED">Partecipo solo se trovo un passaggio</option></select></label>';
		} else {
			$html .= '<p>Con il viaggio autonomo uscirà dalla lista passaggi.</p>';
			if ( in_array( $row['state'], array( 'OFFERED', 'ASSIGNED' ), true ) ) {
				$html .= '<input type="hidden" name="driver_id" value="' . (int) $row['driver_id'] . '"><input type="hidden" name="expected_state" value="' . esc_attr( $row['state'] ) . '"><input type="hidden" name="offer_revision" value="' . (int) ( $row['offer_revision'] ?? 0 ) . '"><input type="hidden" name="offer_expires_at" value="' . esc_attr( $row['offer_expires_at'] ) . '"><label><input type="checkbox" name="confirm_release" value="1" required>Confermo di liberare il posto ' . ( 'OFFERED' === $row['state'] ? 'proposto' : 'assegnato' ) . ' e avvisare il conducente.</label>';
			}
		}
		return $html . '<button type="submit">Confermi: ' . ( $need ? 'Cerco un passaggio' : 'Viaggio autonomo' ) . '</button></form></details>' . $driver_form;
	}

	private static function cancellation_seat_page( $id, $token, $cancellation_id, $event_id ) {
		$message = '';
		$confirmed_notice = 'Ha già offerto un posto in più per questa disiscrizione.';
		if ( 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) && isset( $_POST['confirm_seat'] ) ) {
			check_admin_referer( 'mi_cancellation_seat_' . $id . '_' . $cancellation_id );
			$result = self::decide( $id, $token, 'cancellation_seat', 0, '', 0, array( 'cancellation_id' => $cancellation_id, 'price' => sanitize_text_field( wp_unslash( $_POST['price'] ?? '' ) ) ) );
			$message = is_wp_error( $result ) ? $result->get_error_message() : ( true === $result ? 'Grazie, ha offerto un posto in più.' : $confirmed_notice );
		}
		try {
			$invite = self::cancellation_invitation( $id, $cancellation_id );
			if ( ! $message && ! empty( $invite['confirmed'] ) ) $message = $confirmed_notice;
			if ( ! $message ) {
				$driver = array_column( self::rows( $event_id ), null, 'participant_id' )[$id] ?? null;
				if ( ! $invite || ! $driver || ! self::can_offer_cancellation_seat( $driver ) ) {
					$message = 'Non è più possibile offrire questo posto.';
				} else {
					global $wpdb;
					$name = $wpdb->get_var( $wpdb->prepare( "SELECT CONCAT_WS(' ', first_name, last_name) FROM {$wpdb->prefix}mi_participants WHERE id=%d AND registration_id=%d AND status='CANCELLED'", $invite['participant_id'], $invite['registration_id'] ) );
					self::check();
					if ( ! $name ) $message = 'Proposta non disponibile.';
				}
			}
		} catch ( Throwable $error ) { $message = 'Verifica temporaneamente non disponibile. Riprovi.'; }
		echo '<!doctype html><html lang="it"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Offerta di un posto in auto</title><style>';
		readfile( __DIR__ . '/../assets/ui-tokens.css' );
		readfile( __DIR__ . '/../assets/travel-page.css' );
		echo '</style></head><body><main class="mi-travel-page"><h1>' . esc_html( get_the_title( $event_id ) ) . '</h1>';
		if ( $message ) echo '<p role="status">' . esc_html( $message ) . '</p>';
		else {
			echo '<form method="post"><p>La partecipazione di <strong>' . esc_html( $name ) . '</strong> è stata annullata. Conferma di voler mettere a disposizione un posto in più nella sua auto?</p>';
			wp_nonce_field( 'mi_cancellation_seat_' . $id . '_' . $cancellation_id );
			if ( 0 === (int) $driver['seats'] ) {
				$config = self::config( $event_id );
				if ( 'FIXED' === $config['price_mode'] ) echo '<p>' . self::ride_reimbursement_html( $config['price_cents'] ) . '</p>';
				else echo '<label>Contributo per persona, andata e ritorno (€) <input name="price" type="number" step="0.01" min="0" max="1000000" required></label>';
			}
			echo '<button type="submit" name="confirm_seat" value="1">Conferma l’offerta</button> · <a href="' . esc_url( self::url( $id ) ) . '">Annulla</a></form>';
		}
		echo '</main></body></html>';
		exit;
	}

	public static function render_config( $event_id, $copy = false ) {
		$c = self::config( $event_id );
		if ( $copy ) $c['deadline'] = '';
		echo '<div class="mi-travel-settings"><label class="mi-check"><input type="checkbox" name="travel_enabled" value="1" ' . checked( $c['enabled'], true, false ) . '> Attiva i passaggi condivisi in auto</label><div data-mi-travel-settings-details><p>I partecipanti potranno offrire o chiedere passaggi.</p><details class="mi-travel-waitlist-rules"><summary>Come funziona l’attesa di un passaggio?</summary><p>Dopo l’ammissione all’evento, il sistema propone automaticamente i passaggi disponibili alle persone in attesa. Il passaggio viene assegnato quando la persona accetta la proposta. Se una persona può partecipare solo trovando un passaggio, il posto all’evento resta riservato. Se il passaggio non si trova entro il termine, la partecipazione della persona viene annullata.</p></details><label>Indicazioni di viaggio e ritrovo<textarea name="travel_instructions" maxlength="3000" placeholder="Luogo e ora del ritrovo">' . esc_textarea( $c['instructions'] ) . '</textarea></label><label>Contributo per il passaggio<select name="travel_price_mode"><option value="FIXED" ' . selected( $c['price_mode'], 'FIXED', false ) . '>Importo fisso stabilito per tutti dall’organizzatore</option><option value="DRIVER" ' . selected( $c['price_mode'], 'DRIVER', false ) . '>Importo stabilito dal conducente</option></select></label><label>Contributo per persona (€), andata e ritorno<input name="travel_price" inputmode="decimal" value="' . esc_attr( number_format( $c['price_cents'] / 100, 2, ',', '' ) ) . '"></label><p>Se non si vuol chiedere nulla, lasciare a zero. Il contributo viene versato direttamente al conducente e non entra negli eventuali pagamenti previsti per l’evento.</p><label>Entro quando si può sperare in un passaggio?<input name="travel_deadline" placeholder="gg/mm/aaaa hh:mm" value="' . esc_attr( $c['deadline'] ? wp_date( 'd/m/Y H:i', self::local_timestamp( $c['deadline'] ), wp_timezone() ) : '' ) . '"></label><p>Ogni proposta riserva un posto auto per 24 ore, ridotte a 12 quando mancano al massimo 3 giorni all’inizio dell’evento. L’ultima proposta deve lasciare tutto il tempo per rispondere prima del termine dei passaggi. Le proposte già inviate mantengono la scadenza comunicata.</p></div></div>';
	}

	public static function render_management( $event_id ) {
		if ( ! MI_Access::can_access_event( $event_id ) || ! self::config( $event_id )['enabled'] || get_post_meta( $event_id, '_mi_event_cancelled_at', true ) ) return;
		echo '<details class="mi-travel-management"><summary>Spostamenti e passaggi in auto</summary><p>Contributi versati direttamente ai conducenti. Per modifiche operative apra il viaggio del partecipante.</p><div style="overflow-x:auto"><table><thead><tr><th>Partecipante</th><th>Viaggio</th><th>Località</th><th>Posti offerti</th><th>Stato</th><th>Contributo A/R</th><th>Gestione</th></tr></thead><tbody>';
		foreach ( array_filter( self::rows( $event_id ), array( self::class, 'admitted' ) ) as $row ) echo '<tr><td>' . esc_html( $row['first_name'] . ' ' . $row['last_name'] ) . '</td><td>' . esc_html( array( 'OWN' => 'Autonomo', 'DRIVER' => 'Conducente', 'NEED' => 'Cerca passaggio' )[$row['mode']] ?? '' ) . '</td><td>' . esc_html( $row['origin'] ) . '</td><td>' . esc_html( $row['seats'] ) . '</td><td>' . esc_html( self::state_label( $row['state'] ) . ( $row['required_ride'] ? ' · partecipa solo con passaggio' : '' ) ) . '</td><td>' . esc_html( number_format( $row['price_cents'] / 100, 2, ',', '.' ) . ' €' ) . '</td><td>Bacheca equipaggi</td></tr>';
		echo '</tbody></table></div></details>';
	}
}

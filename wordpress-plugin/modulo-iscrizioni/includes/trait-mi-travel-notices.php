<?php

defined( 'ABSPATH' ) || exit;

/** Methods retain the scope of the hosting class. */
trait MI_Travel_Notices {
	protected static function notice_paragraphs( $message ) {
		return implode( '', array_map( static function ( $paragraph ) {
			$html = preg_replace( '~\b(?:\d{2}/\d{2}/\d{4} |\d{1,2}º? \p{L}+ \d{4}(?: alle ore |, ore ))\d{2}:\d{2}\b~u', '<strong>$0</strong>', esc_html( $paragraph ) );
			return '<p>' . nl2br( $html, false ) . '</p>';
		}, preg_split( '/\n\s*\n/', trim( (string) $message ) ) ) );
	}

	protected static function notify_locked( array $row, $subject, $message, array $management = array(), $secretariat = false, $html = null ) {
		if ( ! $secretariat && empty( $row['buyer_email'] ) ) return;
		global $wpdb;
		if ( ! $management && ! $secretariat ) $management = array( array( 'participant_id' => (int) $row['participant_id'], 'name' => '' ) );
		$html = $html ?? self::notice_paragraphs( $message );
		$text = $message;
		$actions = array();
		foreach ( $management as $person ) {
			$name = trim( (string) ( $person['name'] ?? '' ) );
			$label = trim( (string) ( $person['label'] ?? '' ) );
			if ( ( isset( $person['offer'] ) && '' === $label ) || 'Passaggio disponibile' === $subject || 'È disponibile un nuovo passaggio' === $subject ) {
				$label = 'Rispondere alla proposta per ' . ( $name ?: trim( ( $row['first_name'] ?? '' ) . ' ' . ( $row['last_name'] ?? '' ) ) );
			}
			$actions[] = array( 'label' => $label ? $label : ( $name ? $name . ' – gestione degli spostamenti' : 'Gestione degli spostamenti' ), 'url' => self::url( $person['participant_id'] ) );
		}
		$event_id = ! empty( $row['event_id'] ) ? (int) $row['event_id'] : (int) $wpdb->get_var( $wpdb->prepare( "SELECT event_id FROM {$wpdb->prefix}mi_registrations WHERE id=%d", $row['registration_id'] ) ); self::check();
		$snapshot = MI_Modello_Email::crea_istantanea_istituzionale( $event_id, $subject, $subject, $html, $text, $actions, ! $secretariat );
		foreach ( $management as $person ) {
			if ( isset( $person['offer'] ) ) $snapshot['travel_offers'][] = $person['offer'];
			if ( isset( $person['assignment'] ) ) $snapshot['travel_assignments'][] = array_merge( $person['assignment'], array( 'url' => self::url( $person['participant_id'] ) ) );
		}
		if ( empty( $snapshot['travel_offers'] ) && 'Passaggio disponibile' === $subject && 'OFFERED' === ( $row['state'] ?? '' ) )
			$snapshot['travel_offers'][] = self::offer_block( $row, $message, $html );
		if ( 'ASSIGNED' === ( $row['state'] ?? '' ) && ! empty( $row['driver_id'] ) && ( in_array( $subject, array( 'Passaggio assegnato', 'Posto in auto assegnato' ), true ) || 0 === strpos( $subject, 'Richiesta di passaggio – ' ) ) ) {
			$snapshot['travel_assignments'][] = self::offer_block( $row, $message, $html );
		}
		self::enqueue_notice_locked( $row, $event_id, $snapshot, $secretariat );
	}

	private static function enqueue_notice_locked( $row, $event_id, $snapshot, $secretariat ) {
		global $wpdb;
		if ( get_post_meta( $event_id, '_mi_event_cancellation_job', true ) || get_post_meta( $event_id, '_mi_event_cancelled_at', true ) ) return;
		$status = MI_Spedizione_Email::stato_nuova_email( $snapshot );
		$recipient = $secretariat ? MI_Spedizione_Email::destinatario_evento( $event_id ) : $row['buyer_email'];
		if ( null !== self::$batched_notices ) {
			$key = ( $secretariat ? 'office|' : 'participant|' ) . strtolower( trim( $recipient ) );
			if ( isset( self::$batched_notices[$key] ) ) {
				$combined = &self::$batched_notices[$key]['snapshot'];
				if ( ! isset( $combined['travel_notices'] ) ) $combined['travel_notices'] = array( self::notice_content( $combined ) );
				$combined['travel_notices'][] = self::notice_content( $snapshot );
				$combined['travel_offers'] = array_merge( $combined['travel_offers'] ?? array(), $snapshot['travel_offers'] ?? array() );
				$combined['travel_assignments'] = array_merge( $combined['travel_assignments'] ?? array(), $snapshot['travel_assignments'] ?? array() );
				$combined['html'] .= '<hr>' . $snapshot['html'];
				$combined['testo'] .= "\n\n" . $snapshot['testo'];
				$combined['azioni'] = array_values( array_column( array_merge( $combined['azioni'] ?? array(), $snapshot['azioni'] ?? array() ), null, 'url' ) );
				$combined['oggetto'] = $combined['titolo'] = $combined['preheader'] = 'Aggiornamento dei passaggi';
			} else {
				self::$batched_notices[$key] = compact( 'row', 'snapshot', 'secretariat' );
			}
			return;
		}
		self::check( $wpdb->insert( $wpdb->prefix . 'mi_email_outbox', array( 'registration_id' => $row['registration_id'], 'recipient' => $recipient, 'template_type' => 'TRAVEL_UPDATE', 'payload_json' => wp_json_encode( array( 'email_preview' => $snapshot ) ), 'status' => $status, 'created_at' => current_time( 'mysql', true ) ) ) );
	}

	private static function notify_ride_request_locked( $event_id, $id, $requested_origin, $pause_reason, $withdrawn_driver_id = 0 ) {
		$rows = self::rows( $event_id, true );
		$people = array_column( $rows, null, 'participant_id' );
		$row = $people[$id];
		$title = sanitize_text_field( get_the_title( $event_id ) );
		$trip = 0 === strpos( $title, 'Gita ' );
		$origin = str_replace( "'", '’', $requested_origin );
		$departure = $origin ? ' con partenza da <strong>' . esc_html( $origin ) . '</strong>' : '';
		$intro = '<strong>' . esc_html( trim( $row['first_name'] . ' ' . $row['last_name'] ) ) . '</strong> ha richiesto un passaggio' . $departure
			. ( $trip ? ' per la ' : ' per l’evento ' ) . '<strong>' . esc_html( $trip ? lcfirst( $title ) : $title ) . '</strong>.';
		$name = esc_html( $row['first_name'] );
		if ( 'OFFERED' === $row['state'] ) {
			$outcome = 'È stato proposto un passaggio ' . ( preg_match( '/^a/iu', $row['first_name'] ) ? 'ad ' : 'a ' ) . $name . '.';
		} elseif ( 'ASSIGNED' === $row['state'] ) {
			$driver = $people[$row['driver_id']];
			$outcome = ( preg_match( '/^a/iu', $row['first_name'] ) ? 'Ad ' : 'A ' ) . $name . ' è stato assegnato un posto offerto da <strong>' . esc_html( trim( $driver['first_name'] . ' ' . $driver['last_name'] ) ) . '</strong> (prenotazione <strong>' . esc_html( $driver['order_code'] ) . '</strong>).';
		} elseif ( in_array( $row['booking_status'], array( 'WAITLISTED', 'WAITLIST_OFFERED' ), true ) ) {
			$outcome = 'Per proporre un passaggio occorre prima confermare il posto in lista d’attesa per l’evento.';
		} elseif ( $pause_reason ) {
			$outcome = $pause_reason;
		} elseif ( ! self::admitted( $row ) ) {
			$outcome = 'La partecipazione all’evento non è attiva e non consente di proporre un passaggio.';
		} else {
			$from = $origin ? ' con partenza da ' . esc_html( $origin ) : '';
			$outcome = 'Al momento nessuno ha offerto un passaggio' . $from . '.';
			foreach ( $rows as $driver ) {
				if ( self::driver_bookable( $driver ) && ( ! $origin || 0 === strcasecmp( $requested_origin, $driver['origin'] ) ) ) {
					$outcome = 'I posti offerti' . $from . ' sono già tutti assegnati o riservati.';
					break;
				}
			}
		}
		$subject = 'Richiesta di passaggio – ' . $title;
		if ( $withdrawn_driver_id ) {
			$message = 'Richiesta di ' . trim( $row['first_name'] . ' ' . $row['last_name'] ) . '.';
		} else {
			$message = 'L’iscrizione di ' . trim( $row['first_name'] . ' ' . $row['last_name'] ) . ' prevedeva il viaggio con mezzi propri. Ora include una richiesta di passaggio' . ( $origin ? ' con partenza da ' . $origin : '' ) . '.';
		}
		if ( in_array( $row['state'], array( 'OFFERED', 'ASSIGNED' ), true ) ) {
			$driver = $people[$row['driver_id']];
			$message .= "\n\n" . ( 'OFFERED' === $row['state'] ? 'È disponibile un posto' : 'Il posto è assegnato' ) . ' in auto con ' . trim( $driver['first_name'] . ' ' . $driver['last_name'] ) . '. ' . self::describe( $row ) . '.' . self::driver_contact_text( $driver );
			if ( 'OFFERED' === $row['state'] ) $message .= ' Apra la scheda di viaggio per accettare o rifiutare entro il ' . MI_Email_Date::utc( $row['offer_expires_at'] ) . '.';
		} elseif ( 'WAITING' === $row['state'] ) {
			$message .= "\n\nLa richiesta è in attesa. " . html_entity_decode( strip_tags( $outcome ), ENT_QUOTES, 'UTF-8' );
		} else {
			$message .= "\n\n" . html_entity_decode( strip_tags( $outcome ), ENT_QUOTES, 'UTF-8' );
		}
		$message .= ! empty( $row['required_ride'] )
			? "\n\nIl passaggio è necessario per partecipare." . ( 'WAITING' === $row['state'] || 'OFFERED' === $row['state'] ? ' Se entro il termine non viene assegnato un posto, la partecipazione viene annullata.' : '' )
			: "\n\nIl passaggio è facoltativo. È possibile partecipare anche raggiungendo l’evento con mezzi propri.";
		if ( 'WAITING' === $row['state'] ) {
			$config = self::config( $event_id );
			$deadline = self::local_timestamp( $config['deadline'] );
			if ( $deadline ) $message .= "\n\nTermine delle assegnazioni: " . self::travel_date( $deadline ) . '.';
		}

		$html = null;
		if ( 'OFFERED' === $row['state'] ) list( $message, $html ) = self::offer_message( $row, $people[$row['driver_id']] );
		if ( 'PENDING_PAYMENT' === $row['booking_status'] ) self::append_payment_details( $row, $message, $html );
		self::notify_locked( $row, 'OFFERED' === $row['state'] ? 'Passaggio disponibile' : $subject, $message, array(), false, $html );
		$text = html_entity_decode( strip_tags( $intro . "\n\n" . $outcome ), ENT_QUOTES, 'UTF-8' );
		if ( $withdrawn_driver_id ) {
			$intro = '<strong>' . esc_html( trim( $row['first_name'] . ' ' . $row['last_name'] ) ) . '</strong>';
			$text = wp_strip_all_tags( $intro . ': ' . $outcome );
		}
		$snapshot = MI_Modello_Email::crea_istantanea_istituzionale( $event_id, $subject, '', '<p>' . $intro . '</p><p>' . $outcome . '</p>', $text );
		self::enqueue_notice_locked( $row, $event_id, $snapshot, true );
	}

	private static function queue_update( array &$queue, array $row, $subject, $message, $html = null ) {
		$key = (int) $row['registration_id'];
		if ( ! isset( $queue[$key] ) ) $queue[$key] = array( 'row' => $row, 'subject' => $subject, 'messages' => array(), 'management' => array() );
		elseif ( $queue[$key]['subject'] !== $subject ) $queue[$key]['subject'] = 'Aggiornamento dei passaggi';
		$name = trim( (string) ( $row['first_name'] ?? '' ) . ' ' . (string) ( $row['last_name'] ?? '' ) );
		if ( null !== $html ) $queue[$key]['html'][$message] = $html;
		$queue[$key]['messages'][] = ( $name && 'Passaggio disponibile' !== $subject && null === $html ? $name . ': ' : '' ) . $message;
		$queue[$key]['management'][(int) $row['participant_id']] = array( 'participant_id' => (int) $row['participant_id'], 'name' => $name );
		if ( 'OFFERED' === ( $row['state'] ?? '' ) && $html ) $queue[$key]['management'][(int) $row['participant_id']]['offer'] = self::offer_block( $row, $message, $html );
	}

	protected static function offer_block( $row, $text, $html ) {
		return array_intersect_key( $row, array_flip( array( 'participant_id', 'driver_id', 'offer_revision', 'offer_expires_at' ) ) ) + array( 'text' => sanitize_textarea_field( $text ), 'html' => MI_Modello_Email::sanitizza_html_email( $html ), 'url' => self::url( $row['participant_id'] ) );
	}

	private static function notice_content( $snapshot ) {
		return array_intersect_key( $snapshot, array_flip( array( 'html', 'testo', 'azioni', 'travel_offers', 'travel_assignments' ) ) );
	}

	private static function shared_offer_details( &$notices ) {
		if ( count( $notices ) < 2 ) return;
		foreach ( $notices as $notice ) {
			if ( 1 !== substr_count( $notice['html'], 'è disponibile un passaggio per ' ) ) return;
		}
		preg_match_all( '~<p>(?:Buongiorno|Partenza da |Per concordare i dettagli del viaggio|Il posto è riservato fino alla scadenza).*?</p>~su', $notices[0]['html'], $matches );
		$shared_html = array();
		$shared_text = array();
		foreach ( $matches[0] as $paragraph ) {
			$text = html_entity_decode( strip_tags( str_replace( '<br>', "\n", $paragraph ) ), ENT_QUOTES, 'UTF-8' );
			foreach ( $notices as $notice ) {
				if ( 1 !== substr_count( $notice['html'], $paragraph ) || 1 !== substr_count( $notice['testo'], $text ) ) continue 2;
			}
			$greeting = 0 === strpos( $paragraph, '<p>Buongiorno' );
			foreach ( $notices as $index => &$notice ) {
				if ( $greeting && 0 === $index ) continue;
				$notice['html'] = str_replace( $paragraph, '', $notice['html'] );
				$notice['testo'] = trim( preg_replace( "/\n{3,}/", "\n\n", str_replace( $text, '', $notice['testo'] ) ) );
			}
			unset( $notice );
			if ( ! $greeting ) {
				$shared_html[] = $paragraph;
				$shared_text[] = $text;
			}
		}
		if ( $shared_html ) {
			$notices[] = array( 'html' => '<p><strong>Per tutte le proposte</strong></p>' . implode( '', $shared_html ), 'testo' => "Per tutte le proposte\n\n" . implode( "\n\n", $shared_text ) );
		}
	}

	public static function refresh_offer_blocks( &$snapshot, $event_id, $people = null ) {
		if ( ! empty( $snapshot['travel_notices'] ) ) {
			$people = array_column( self::rows( $event_id ), null, 'participant_id' );
			$remaining = array();
			$actions = array();
			foreach ( $snapshot['travel_notices'] as $notice ) {
				if ( ! self::refresh_offer_blocks( $notice, $event_id, $people ) ) continue;
				$remaining[] = $notice;
				foreach ( $notice['azioni'] ?? array() as $action ) $actions[$action['url']] = $action;
			}
			self::shared_offer_details( $remaining );
			$snapshot['html'] = implode( '<hr>', array_column( $remaining, 'html' ) );
			$snapshot['testo'] = implode( "\n\n", array_column( $remaining, 'testo' ) );
			$snapshot['azioni'] = array_values( $actions );
			unset( $snapshot['travel_notices'], $snapshot['travel_assignments'], $snapshot['travel_offers'] );
			return (bool) $remaining;
		}
		if ( empty( $snapshot['travel_offers'] ) && empty( $snapshot['travel_assignments'] ) ) return true;
		$people = $people ?? array_column( self::rows( $event_id ), null, 'participant_id' );
		$blocks = $snapshot['travel_offers'] ?? array();
		foreach ( $snapshot['travel_assignments'] ?? array() as $assignment ) $blocks[] = $assignment + array( 'assigned' => true );
		foreach ( $blocks as $block ) {
			$row = $people[$block['participant_id']] ?? null;
			$driver = $people[$block['driver_id']] ?? null;
			if ( ! empty( $block['assigned'] ) && $row && $driver && self::admitted( $row ) && self::crew_driver( $driver ) && 'ASSIGNED' === $row['state'] && (int) $row['driver_id'] === (int) $block['driver_id'] && (int) $row['offer_revision'] === (int) $block['offer_revision'] ) continue;
			if ( empty( $block['assigned'] ) && $row && $driver && self::admitted( $row ) && self::driver_bookable( $driver ) && 'OFFERED' === $row['state'] && (int) $row['driver_id'] === (int) $block['driver_id'] && (int) $row['offer_revision'] === (int) $block['offer_revision'] && $row['offer_expires_at'] === $block['offer_expires_at'] && strtotime( $row['offer_expires_at'] . ' UTC' ) > time() ) continue;
			if ( false === strpos( $snapshot['html'], $block['html'] ) || false === strpos( $snapshot['testo'], $block['text'] ) ) return false;
			$snapshot['html'] = str_replace( $block['html'], '', $snapshot['html'] );
			$snapshot['testo'] = str_replace( $block['text'], '', $snapshot['testo'] );
			$snapshot['azioni'] = array_values( array_filter( $snapshot['azioni'] ?? array(), static function ( $action ) use ( $block ) { return $action['url'] !== $block['url']; } ) );
		}
		unset( $snapshot['travel_offers'], $snapshot['travel_assignments'] );
		return '' !== trim( $snapshot['testo'] );
	}

	private static function flush_updates( array $queue, array $lost_rides = array() ) {
		foreach ( $lost_rides as $loss ) {
			$row = $loss['row'];
			$required = ! empty( $row['required_ride'] );
			$status = $required ? 'La sua partecipazione all’evento resta riservata' : 'La sua iscrizione all’evento resta attiva';
			if ( self::event_requires_payment( $row ) ) $status .= $required ? ' e il pagamento rimane sospeso' : ' e le scadenze di pagamento restano invariate';
			$previous = $loss['assigned'] ? 'ASSIGNED' : 'OFFERED';
			$ride = $loss['assigned'] ? 'il passaggio che lei aveva accettato' : self::lost_ride_description( $previous );
			$notice = empty( $loss['unavailable_driver'] ) ? 'il conducente ha ritirato ' . $ride : 'Il passaggio di ' . esc_html( trim( $row['first_name'] . ' ' . $row['last_name'] ) ) . ' con ' . esc_html( $loss['unavailable_driver'] ) . ' non è più disponibile';
			$html = '<p>Buongiorno ' . esc_html( trim( $row['first_name'] . ' ' . $row['last_name'] ) ) . ',</p><p>' . $notice . ' per <strong>' . esc_html( get_the_title( $row['event_id'] ) ) . '</strong>.';
			if ( ! empty( $row['decision_deadline_at'] ) ) {
				$html .= ' Non c’è più tempo per proporle un altro passaggio.</p>' . self::loss_decision_html( $row, false );
				if ( self::event_requires_payment( $row ) ) $html .= '<p>' . ( $required ? 'Il pagamento rimane sospeso in attesa della sua scelta.' : 'Le scadenze di pagamento restano invariate.' ) . '</p>';
			} else {
				$html .= '</p><p>' . esc_html( $status ) . '.</p><p>Al momento non ci sono altri posti disponibili. Continueremo a cercare fino al termine delle assegnazioni' . ( ( $term = self::local_timestamp( self::config( $row['event_id'] )['deadline'] ) ) ? ' del <strong>' . esc_html( self::travel_date( $term ) ) . '</strong>' : '' ) . '. ' . ( $required ? 'Senza un passaggio assegnato entro quel termine la partecipazione sarà annullata.' : 'Senza un passaggio potrà partecipare con mezzi propri.' ) . ' Se troveremo un posto per lei, riceverà una nuova proposta.</p>';
			}
			$message = trim( html_entity_decode( strip_tags( str_replace( '</p>', "\n\n", $html ) ), ENT_QUOTES, 'UTF-8' ) );
			$buyer = trim( ( $row['buyer_first_name'] ?? '' ) . ' ' . ( $row['buyer_last_name'] ?? '' ) );
			$name = trim( $row['first_name'] . ' ' . $row['last_name'] );
			if ( $buyer && $buyer !== $name ) {
				$html = strtr( $html, array(
					'che le avevamo proposto' => 'precedentemente proposto',
					'che arriverà con mezzi propri' => 'che ' . esc_html( $name ) . ' arriverà con mezzi propri',
					'Può raggiungere il luogo' => esc_html( $name ) . ' può raggiungere il luogo',
					'proporle un altro passaggio' => 'proporre un altro passaggio a ' . esc_html( $name ),
					'Senza un passaggio potrà' => 'Senza un passaggio ' . esc_html( $name ) . ' potrà',
				) );
				$html = str_replace( array( 'Buongiorno ' . esc_html( $name ) . ',', 'il conducente ha ritirato', 'che lei aveva accettato', 'per lei' ), array( 'Buongiorno ' . esc_html( $buyer ) . ',', 'per ' . esc_html( $name ) . ' il conducente ha ritirato', 'precedentemente accettato', 'per ' . esc_html( $name ) ), $html );
				$html = strtr( $html, array( 'La sua partecipazione' => 'La partecipazione di ' . esc_html( $name ), 'la sua partecipazione' => 'la partecipazione di ' . esc_html( $name ), 'La sua iscrizione' => 'L’iscrizione di ' . esc_html( $name ), 'il suo posto' => 'il posto di ' . esc_html( $name ), 'della sua scelta' => 'della risposta' ) );
				$message = trim( html_entity_decode( strip_tags( str_replace( '</p>', "\n\n", $html ) ), ENT_QUOTES, 'UTF-8' ) );
			}
			self::queue_update( $queue, $row, self::lost_ride_subject( $previous ), $message, $html );
		}
		foreach ( $queue as $notice ) {
			$management = array_values( $notice['management'] );
			$messages = array_unique( $notice['messages'] );
			$name = 1 === count( $management ) ? $management[0]['name'] : '';
			if ( 'Posto auto liberato' === $notice['subject'] && '' !== $name ) {
				$prefix = $name . ': ';
				$messages = array_map( static function ( $message ) use ( $prefix ) {
					return 0 === strpos( $message, $prefix ) ? substr( $message, strlen( $prefix ) ) : $message;
				}, $messages );
				array_unshift( $messages, 'Buongiorno ' . $name . ',' );
			}
			$html = null;
			if ( ! empty( $notice['html'] ) ) {
				$html = '';
				foreach ( $messages as $message ) $html .= $notice['html'][$message] ?? self::notice_paragraphs( $message );
			}
			self::notify_locked( $notice['row'], $notice['subject'], implode( "\n", $messages ), $management, false, $html );
		}
	}

	private static function additional_departure_instructions( $instructions, $origin, $departure ) {
		$instructions = trim( $instructions );
		if ( ! $origin || ! $departure ) return $instructions;

		// Ometti solo una riga che ripete luogo e ora. Conserva indirizzi, eccezioni e altre indicazioni.
		$normalize_place = static function ( $place ) {
			$place = preg_replace( '/[’‘]/u', "'", trim( $place ) );
			return strtolower( preg_replace( '/^parrocchia\s+/iu', '', $place ) );
		};
		$lines = preg_split( '/\R/u', $instructions );
		foreach ( $lines as $key => $line ) {
			if ( ! preg_match( '/^\s*(?:appuntamento|ritrovo|partenza)\s+(?:a|alla|presso)\s+(.+?)\s+alle\s+(?:ore\s+)?(\d{1,2})[.:](\d{2})(?:\s+in punto)?\s*\.?\s*$/iu', $line, $matches ) ) continue;
			$time = sprintf( '%02d:%02d', (int) $matches[2], (int) $matches[3] );
			if ( $time === substr( $departure, -5 ) && $normalize_place( $matches[1] ) === $normalize_place( $origin ) ) unset( $lines[$key] );
		}
		return trim( implode( "\n", $lines ) );
	}

	protected static function describe( array $row ) {
		return $row['origin'] . ' · ' . MI_Email_Date::utc( $row['departure_at'] ) . ( (int) $row['price_cents'] > 0 ? ' · ' . number_format( (int) $row['price_cents'] / 100, 2, ',', '.' ) . ' € per persona, andata e ritorno, direttamente al conducente' : '' );
	}

	protected static function late_offer_warning( $row, $deadline ) {
		if ( ! $deadline || $deadline > time() || empty( $row['required_ride'] ) || 'OFFERED' !== $row['state'] || 'TRAVEL_PENDING' !== $row['booking_status'] ) return '';
		$name = trim( $row['first_name'] . ' ' . $row['last_name'] );
		return 'Per mantenere la partecipazione di ' . $name . ', accetti il passaggio entro il ' . self::travel_date( strtotime( $row['offer_expires_at'] . ' UTC' ) ) . '. Se rifiuta o non risponde entro la scadenza, la partecipazione di ' . $name . ' sarà annullata automaticamente.';
	}

	protected static function travel_date( $timestamp ) {
		return MI_Email_Date::utc( gmdate( 'Y-m-d H:i:s', $timestamp ) );
	}

	private static function offer_message( array $row, array $driver ) {
		$departure = self::travel_date( strtotime( $row['departure_at'] . ' UTC' ) );
		$expires = self::travel_date( strtotime( $row['offer_expires_at'] . ' UTC' ) );
		$name = trim( $row['first_name'] . ' ' . $row['last_name'] );
		$buyer = trim( ( $row['buyer_first_name'] ?? '' ) . ' ' . ( $row['buyer_last_name'] ?? '' ) );
		$html = '<p>Buongiorno' . ( $buyer ? ' ' . esc_html( $buyer ) : '' ) . ',</p>'
			. '<p>Per <strong>' . esc_html( $name ) . '</strong> è disponibile un passaggio per ' . esc_html( get_the_title( $row['event_id'] ) ) . ( trim( ( $driver['first_name'] ?? '' ) . ' ' . ( $driver['last_name'] ?? '' ) ) ? ' con ' . esc_html( trim( $driver['first_name'] . ' ' . $driver['last_name'] ) ) : '' ) . '.</p>'
			. '<p><strong>Può accettare o rifiutare il passaggio entro il ' . esc_html( $expires ) . '</strong>.</p>'
			. '<p>Partenza da <strong>' . esc_html( $row['origin'] . ', il ' . $departure ) . '</strong>.</p>'
			. '<p>' . self::ride_reimbursement_html( $row['price_cents'] ) . '</p>';
		$contacts = array();
		$email = sanitize_email( $driver['buyer_email'] ?? '' );
		if ( $email ) $contacts[] = '<strong>Email:</strong> <a href="' . esc_url( 'mailto:' . $email ) . '">' . esc_html( $email ) . '</a>';
		if ( ! empty( $driver['buyer_phone'] ) ) $contacts[] = '<strong>Telefono:</strong> ' . self::phone_link( $driver['buyer_phone'] );
		if ( $contacts ) $html .= '<p>Per concordare i dettagli del viaggio, può contattare il referente della prenotazione:<br>' . implode( '<br>', $contacts ) . '</p>';
		$html .= '<p>Il posto è riservato fino alla scadenza. Senza risposta tornerà disponibile.</p>';
		$config = self::config( $row['event_id'] );
		$html .= self::participation_outcome( $row, self::local_timestamp( $config['deadline'] ), $buyer && $buyer !== $name ? $name : '' );
		$text = trim( html_entity_decode( strip_tags( str_replace( array( '</p>', '<br>' ), array( "\n\n", "\n" ), $html ) ), ENT_QUOTES, 'UTF-8' ) );
		return array( $text, $html );
	}

	private static function participation_outcome( array $row, $deadline, $participant = '' ) {
		if ( ! empty( $row['required_ride'] ) ) {
			$intro = 'Poiché ha indicato che il passaggio è necessario per partecipare, <strong>il suo posto all’evento resta riservato in attesa della conferma del passaggio</strong>.';
			$outcome = 'la sua partecipazione all’evento sarà annullata';
		} else {
			$intro = 'Poiché ha indicato di poter partecipare anche senza un passaggio, <strong>la sua iscrizione all’evento resta attiva</strong>.';
			$outcome = 'dovrà raggiungere il luogo dell’evento con mezzi propri';
		}
		if ( '' !== $participant ) {
			$person = esc_html( $participant );
			$intro = ! empty( $row['required_ride'] ) ? 'Per ' . $person . ' il passaggio è necessario. <strong>Il posto all’evento resta riservato in attesa della conferma del passaggio</strong>.' : '<strong>L’iscrizione di ' . $person . ' resta attiva</strong> anche senza passaggio.';
			$outcome = ! empty( $row['required_ride'] ) ? 'la partecipazione di ' . $person . ' all’evento sarà annullata' : $person . ' dovrà raggiungere il luogo dell’evento con mezzi propri';
		}
		$when = $deadline ? 'entro il <strong>' . esc_html( self::travel_date( $deadline ) ) . '</strong>, termine delle assegnazioni,' : 'al termine delle assegnazioni';
		return '<p>' . $intro . '</p><p>Se ' . $when . ' non avrà un passaggio confermato, <strong>' . $outcome . '</strong>.</p>';
	}

	private static function ride_reimbursement_html( $cents ) {
		return (int) $cents > 0
			? 'È previsto un rimborso spese di <strong>' . number_format( $cents / 100, 2, ',', '.' ) . ' € a persona per l’intero viaggio di andata e ritorno</strong>, da versare direttamente al conducente.'
			: 'Per questo passaggio non è previsto alcun rimborso spese.';
	}

	private static function append_payment_details( $row, &$message, &$html ) {
		global $wpdb;
		$id = (int) $row['registration_id'];
		$registration = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}mi_registrations WHERE id=%d FOR UPDATE", $id ), ARRAY_A );
		self::check();
		if ( ! $registration || 'PENDING_PAYMENT' !== $registration['status'] ) return;
		$payments = self::check( MI_Payment_History::for_registration( $id ) );
		$position = MI_Payment_People::read( $registration, $payments );
		$note = 'Il pagamento della prenotazione è aperto.';
		if ( ! empty( $position['ready'] ) ) {
			$active = array_filter( $position['people'], static function ( $person ) { return $person['active']; } );
			$due = array_sum( array_column( $active, 'DEPOSIT_BALANCE' === $registration['economic_mode'] ? 'deposit_missing' : 'balance' ) );
			$note .= ' Importo ancora da versare: ' . number_format( $due / 100, 2, ',', '.' ) . ' €.';
		}
		if ( ! empty( $registration['payment_deadline_at'] ) ) $note .= ' Pagamento entro il ' . self::travel_date( strtotime( $registration['payment_deadline_at'] . ' UTC' ) ) . '.';
		$url = MI_Portal::status_url( $id, $registration['order_code'], $registration['buyer_email'] );
		$html = ( $html ?? self::notice_paragraphs( $message ) ) . '<p>' . esc_html( $note ) . ' <a href="' . esc_url( $url ) . '">Riepilogo e pagamento</a></p>';
		$message .= "\n\n" . $note . ' Riepilogo e pagamento: ' . $url;
	}

	private static function buyer_name( $row ) {
		$name = trim( ( $row['buyer_first_name'] ?? '' ) . ' ' . ( $row['buyer_last_name'] ?? '' ) );
		return $name ?: trim( $row['first_name'] . ' ' . $row['last_name'] );
	}

	private static function notify_accepted_ride_locked( array $row, $status ) {
		$departure = MI_Email_Date::utc( $row['departure_at'] );
		$outcome = 'CONFIRMED' === $status ? 'Il suo posto in auto e la sua partecipazione all’evento sono confermati.' : 'Il suo posto in auto è confermato.';
		$paragraphs = array(
			'Buongiorno ' . esc_html( trim( $row['first_name'] . ' ' . $row['last_name'] ) ) . ',',
			'abbiamo registrato la sua accettazione del passaggio per <strong>' . esc_html( get_the_title( $row['event_id'] ) ) . '</strong>. <strong>' . $outcome . '</strong>',
			'La partenza è prevista da <strong>' . esc_html( $row['origin'] . ' il ' . $departure ) . '</strong>.',
			self::ride_reimbursement_html( $row['price_cents'] ),
		);
		$person = trim( $row['first_name'] . ' ' . $row['last_name'] );
		$buyer = trim( ( $row['buyer_first_name'] ?? '' ) . ' ' . ( $row['buyer_last_name'] ?? '' ) );
		if ( $buyer && $buyer !== $person ) {
			$paragraphs[0] = 'Buongiorno ' . esc_html( $buyer ) . ',';
			$paragraphs[1] = 'Il passaggio per ' . esc_html( $person ) . ' è confermato per ' . esc_html( get_the_title( $row['event_id'] ) ) . '.' . ( 'CONFIRMED' === $status ? ' Anche la partecipazione all’evento è confermata.' : '' );
		}
		if ( 'TRAVEL_PENDING' === $status ) {
			global $wpdb;
			$waiting = $wpdb->get_col( $wpdb->prepare( "SELECT CONCAT_WS(' ',p.first_name,p.last_name) FROM {$wpdb->prefix}mi_travel t JOIN {$wpdb->prefix}mi_participants p ON p.id=t.participant_id WHERE t.registration_id=%d AND p.status='ACTIVE' AND t.required_ride=1 AND t.state<>'ASSIGNED' ORDER BY p.id", $row['registration_id'] ) );
			self::check();
			if ( $waiting ) $paragraphs[] = 'Si attende ancora la conferma del passaggio per ' . esc_html( implode( ', ', $waiting ) ) . '.';
		}
		$drivers = array_column( self::rows( $row['event_id'] ), null, 'participant_id' );
		if ( isset( $drivers[$row['driver_id']] ) ) $paragraphs[] = self::driver_contact_html( $drivers[$row['driver_id']] );
		$paragraphs[] = 'Può consultare il riepilogo del viaggio e i contatti del conducente nella pagina <strong>Gestione degli spostamenti</strong>.';
		$html = '<p>' . implode( '</p><p>', $paragraphs ) . '</p>';
		$text = html_entity_decode( strip_tags( implode( "\n\n", $paragraphs ) ), ENT_QUOTES, 'UTF-8' );
		if ( 'PENDING_PAYMENT' === $status ) self::append_payment_details( $row, $text, $html );
		self::notify_locked( $row, 'Passaggio assegnato', $text, array(), false, $html );
	}

	private static function queue_replacement_offer( array &$queue, array $row, array $driver, $assigned ) {
		$departure = MI_Email_Date::utc( $row['departure_at'] );
		$expiry = strtotime( $row['offer_expires_at'] . ' UTC' );
		$name = trim( $row['first_name'] . ' ' . $row['last_name'] );
		$paragraphs = array(
			'Buongiorno ' . esc_html( $name ) . ',',
			self::lost_ride_description( $assigned ? 'ASSIGNED' : 'OFFERED' ) . ' per <strong>' . esc_html( get_the_title( $row['event_id'] ) ) . '</strong> non è più disponibile.',
			'<strong>Abbiamo trovato un altro passaggio per lei</strong>, con partenza da <strong>' . esc_html( $row['origin'] . ' il ' . $departure ) . '</strong>.',
			self::ride_reimbursement_html( $row['price_cents'] ),
		);
		$contacts = array();
		$email = sanitize_email( $driver['buyer_email'] ?? '' );
		if ( $email ) $contacts[] = 'email <a href="' . esc_url( 'mailto:' . $email ) . '">' . esc_html( $email ) . '</a>';
		if ( ! empty( $driver['buyer_phone'] ) ) $contacts[] = 'telefono ' . self::phone_link( $driver['buyer_phone'] );
		if ( $contacts ) $paragraphs[] = 'Per concordare i dettagli del viaggio, può contattare il referente della prenotazione: ' . implode( ' · ', $contacts ) . '.';
		$paragraphs[] = '<strong>Risposta entro il ' . esc_html( self::travel_date( $expiry ) ) . '.</strong> Può accettare o rifiutare nella pagina Gestione degli spostamenti. Il posto nella nuova auto è riservato per lei fino a quella scadenza.';
		$paid_event = self::event_requires_payment( $row );
		if ( empty( $row['required_ride'] ) ) {
			$paragraphs[] = $paid_event
				? 'La sua iscrizione all’evento resta attiva e le scadenze di pagamento restano invariate.'
				: 'La sua iscrizione all’evento resta attiva.';
		} else {
			$paragraphs[] = $paid_event
				? 'La sua partecipazione all’evento resta riservata e il pagamento rimane sospeso in attesa della sua decisione sul nuovo passaggio.'
				: 'La sua partecipazione all’evento resta riservata in attesa della sua decisione sul nuovo passaggio.';
		}
		$buyer = trim( ( $row['buyer_first_name'] ?? '' ) . ' ' . ( $row['buyer_last_name'] ?? '' ) );
		if ( $buyer && $buyer !== $name ) {
			$paragraphs[0] = 'Buongiorno ' . esc_html( $buyer ) . ',';
			$paragraphs[1] = 'Il precedente passaggio di ' . esc_html( $name ) . ' non è più disponibile.';
			foreach ( $paragraphs as &$paragraph ) $paragraph = strtr( $paragraph, array( 'per lei' => 'per ' . esc_html( $name ), 'La sua iscrizione' => 'L’iscrizione di ' . esc_html( $name ), 'La sua partecipazione' => 'La partecipazione di ' . esc_html( $name ), 'della sua decisione' => 'della risposta' ) );
			unset( $paragraph );
		}

		$html = '<p>' . implode( '</p><p>', $paragraphs ) . '</p>';
		$text = html_entity_decode( strip_tags( implode( "\n\n", $paragraphs ) ), ENT_QUOTES, 'UTF-8' );
		self::queue_update( $queue, $row, 'È disponibile un nuovo passaggio', $text, $html );
	}

	private static function driver_contact_html( $driver ) {
		return 'Conducente: ' . esc_html( $driver['first_name'] . ' ' . $driver['last_name'] ) . ( ! empty( $driver['buyer_email'] ) || ! empty( $driver['buyer_phone'] ) ? ' · Contatto del referente: ' . implode( ' · ', array_filter( array( ! empty( $driver['buyer_email'] ) ? '<a href="mailto:' . esc_attr( $driver['buyer_email'] ) . '">' . esc_html( $driver['buyer_email'] ) . '</a>' : '', ! empty( $driver['buyer_phone'] ) ? self::phone_link( $driver['buyer_phone'] ) : '' ) ) ) : '' );
	}

	private static function phone_link( $phone ) {
		return '<a href="tel:' . esc_attr( preg_replace( '/[^+0-9]/', '', $phone ) ) . '">' . esc_html( $phone ) . '</a>';
	}

	protected static function driver_contact_text( array $driver ) {
		$details = array();
		if ( ! empty( $driver['buyer_email'] ) ) $details[] = 'email ' . sanitize_email( $driver['buyer_email'] );
		if ( ! empty( $driver['buyer_phone'] ) ) $details[] = 'telefono ' . sanitize_text_field( $driver['buyer_phone'] );
		return $details ? ' Per concordare i dettagli del viaggio, può contattare il referente della prenotazione: ' . implode( ' · ', $details ) . '.' : '';
	}

	private static function close_optional_requests_locked( array $rows, $deadline, array &$notifications ) {
		foreach ( $rows as $row ) {
			if ( ! self::admitted( $row ) || 'NEED' !== $row['mode'] || ! empty( $row['required_ride'] ) ) continue;
			$expired_offer = 'OFFERED' === $row['state'] && strtotime( $row['offer_expires_at'] . ' UTC' ) <= time();
			if ( ! $expired_offer && ! in_array( $row['state'], array( 'WAITING', 'DECLINED', 'EXPIRED' ), true ) ) continue;
			$decision_deadline = ! empty( $row['decision_deadline_at'] ) ? strtotime( $row['decision_deadline_at'] . ' UTC' ) : false;
			$decision_expired = false !== $decision_deadline && $decision_deadline <= time();
			$travel_deadline_reached = $deadline && time() >= $deadline && false === $decision_deadline;
			if ( ! $decision_expired && ! $travel_deadline_reached ) continue;
			$previous_state = $row['state'];
			self::write( $row['participant_id'], array( 'mode' => 'OWN', 'state' => 'NONE', 'required_ride' => 0, 'driver_id' => null, 'offer_expires_at' => null, 'decision_deadline_at' => null, 'origin' => '', 'departure_at' => null, 'price_cents' => 0 ) );
			$closed_row = array_merge( $row, array( 'mode' => 'OWN', 'state' => 'NONE', 'required_ride' => 0, 'driver_id' => null, 'offer_expires_at' => null, 'decision_deadline_at' => null, 'origin' => '', 'departure_at' => null, 'price_cents' => 0 ) );
			self::audit_locked( $closed_row, 'TRAVEL_AUTONOMOUS', array( 'previous_state' => $previous_state, 'reason' => $decision_expired ? 'DECISION_WINDOW_EXPIRED' : 'TRAVEL_DEADLINE' ), 'SYSTEM' );
			self::queue_update( $notifications, $closed_row, 'Nessun passaggio assegnato', 'Non è stato assegnato un passaggio. L’iscrizione resta attiva. Il luogo dell’evento dovrà essere raggiunto con mezzi autonomi.' );
		}
	}

	private static function offer_windows( $deadline, $start, $now ) {
		$ordinary = $deadline - self::OFFER_SECONDS;
		if ( ! $start ) return array( $ordinary, 0, $ordinary );
		$short_start = $start - 3 * DAY_IN_SECONDS;
		$short_end = $deadline - 12 * HOUR_IN_SECONDS;
		if ( $short_start >= $short_end ) return array( $ordinary, 0, $ordinary );
		if ( $now >= $short_start || $short_start <= $ordinary ) return array( $short_end, 0, $short_end );
		return array( $ordinary, $short_start, $short_end );
	}

	private static function offer_followup_message( array $row, $deadline, $start, $now ) {
		$format = static function ( $timestamp ) {
			return MI_Email_Date::utc( gmdate( 'Y-m-d H:i:s', $timestamp ) );
		};
		list( $cutoff, $reopens, $last ) = self::offer_windows( $deadline, $start, $now );
		$later_window = $reopens ? "\n\nRiapertura della lista: dal " . $format( $reopens ) . ' fino alla chiusura del ' . $format( $last ) . '.' : '';
		$title = sanitize_text_field( get_the_title( $row['event_id'] ) );
		$person = trim( $row['first_name'] . ' ' . $row['last_name'] );
		$buyer = trim( ( $row['buyer_first_name'] ?? '' ) . ' ' . ( $row['buyer_last_name'] ?? '' ) );
		$other = $buyer && $buyer !== $person;
		$message = 'Buongiorno ' . ( $buyer ?: $person ) . ",\n\n";
		$message .= 'DECLINED' === ( $row['state'] ?? '' )
			? 'abbiamo registrato il rifiuto del passaggio proposto' . ( $other ? ' a ' . $person : '' ) . ' per ' . $title . '.'
			: 'il termine per accettare il passaggio proposto' . ( $other ? ' a ' . $person : '' ) . ' per ' . $title . ' è scaduto.';
		$message .= ' Il posto in auto è di nuovo disponibile per altre persone.';
		if ( ! $deadline ) return $message . ' Per le scadenze delle assegnazioni può rivolgersi alla segreteria.';
		if ( $now >= $deadline ) {
			$message .= ' Il termine delle assegnazioni è trascorso il ' . $format( $deadline ) . '. ';
			$participation = $other ? 'la partecipazione di ' . $person : 'la sua partecipazione';
			$registration = $other ? 'L’iscrizione di ' . $person : 'La sua iscrizione';
			return $message . ( ! empty( $row['required_ride'] ) ? 'Senza un passaggio assegnato, ' . $participation . ' sarà annullata automaticamente.' : $registration . ' resta attiva e dovrà raggiungere l’evento con mezzi propri.' );
		}
		if ( $now < $cutoff ) {
			$message .= "\n\nSe desidera ancora un passaggio, apra Gestione degli spostamenti e selezioni «Rientri in lista d’attesa auto» prima della chiusura del " . $format( $cutoff ) . '. Riceverà una nuova proposta se si renderà disponibile un posto.';
		} else {
			$message .= $later_window ? "\n\nAl momento la lista per un passaggio è chiusa." : "\n\nIl termine per rientrare nella lista dei passaggi è scaduto.";
		}
		$message .= $later_window . "\n\nIl termine delle assegnazioni è il " . $format( $deadline ) . ".\n\nPuò scegliere il viaggio autonomo prima di quel termine in Gestione degli spostamenti.";
		$message .= ! empty( $row['required_ride'] )
			? ' Se non fa nulla, al termine delle assegnazioni la sua partecipazione sarà annullata automaticamente perché ha indicato di poter partecipare solo con un passaggio.'
			: ' Se non fa nulla, la sua iscrizione resterà attiva e dovrà raggiungere l’evento con mezzi propri.';
		if ( $other ) $message = strtr( $message, array( 'la sua partecipazione' => 'la partecipazione di ' . $person, 'la sua iscrizione' => 'l’iscrizione di ' . $person ) );
		return $message;
	}
}

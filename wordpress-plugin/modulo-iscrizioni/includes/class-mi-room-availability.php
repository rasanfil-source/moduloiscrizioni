<?php
defined( 'ABSPATH' ) || exit;
require_once __DIR__ . '/class-mi-transaction.php';

/**
 * Motore centralizzato per inventario fisico camere, calcolo disponibilità reale
 * con vincoli di sistemazione congiunta, configurazione doppie (D/DM/DS)
 * e protezione transazionale di modifiche e dichiarazioni tardive.
 */
final class MI_Room_Availability {
	const META_MANAGEMENT     = '_mi_accommodation_management';
	const META_INVENTORY_MODE = '_mi_accommodation_inventory_mode'; // KNOWN | DEFERRED | LEGACY
	const META_QUANTITIES     = '_mi_accommodation_quantities';     // ['SINGOLA' => int, 'DOPPIA' => int, 'TRIPLA' => int, 'MULTIPLA_BEDS' => int]
	const META_DOUBLE_CONFIGS = '_mi_double_room_configs';          // ['D1' => ''|'DM'|'DS', ...]

	const OPTION_TO_GROUP = array(
		'alloggio-singola'             => 'SINGOLA',
		'alloggio-doppia-separati'     => 'DOPPIA',
		'alloggio-doppia-matrimoniale' => 'DOPPIA',
		'alloggio-tripla'              => 'TRIPLA',
		'alloggio-multipla'            => 'MULTIPLA',
	);

	const OPTION_LABELS = array(
		'alloggio-singola'             => 'Singola',
		'alloggio-doppia-separati'     => 'Doppia con letti separati',
		'alloggio-doppia-matrimoniale' => 'Doppia matrimoniale',
		'alloggio-tripla'              => 'Tripla',
		'alloggio-multipla'            => 'Multipla',
	);

	public static function inventory_keys( $event_id ) {
        $keys = array();
        foreach ( (array) get_post_meta( $event_id, '_mi_options', true ) as $option ) {
            $group = self::OPTION_TO_GROUP[ $option['code'] ?? '' ] ?? '';
            if ( $group ) $keys[] = 'MULTIPLA' === $group ? 'MULTIPLA_BEDS' : $group;
        }
        return array_values( array_unique( $keys ) );
    }

    public static function config( $event_id ) {
		$event_id   = absint( $event_id );
		$overnight  = '1' === (string) get_post_meta( $event_id, '_mi_overnight_enabled', true );
		$management = strtoupper( (string) get_post_meta( $event_id, self::META_MANAGEMENT, true ) );
		if ( ! in_array( $management, array( 'PREBOOKED', 'ON_DEMAND' ), true ) ) {
			$management = 'ON_DEMAND';
		}
		$mode = strtoupper( (string) get_post_meta( $event_id, self::META_INVENTORY_MODE, true ) );
		if ( 'PREBOOKED' !== $management ) {
			$mode = 'NONE';
		} elseif ( ! in_array( $mode, array( 'KNOWN', 'DEFERRED' ), true ) ) {
			$mode = 'LEGACY';
		}
		$raw_qty    = get_post_meta( $event_id, self::META_QUANTITIES, true );
		$quantities = self::sanitize_quantities( is_array( $raw_qty ) ? $raw_qty : array() );

		return array(
			'overnight'      => $overnight,
            'required' => $overnight && in_array( $mode, array( 'KNOWN', 'DEFERRED' ), true ) && '1' === get_post_meta( $event_id, '_mi_room_required', true ),
			'management'     => $management,
			'inventory_mode' => $mode,
			'enforced'       => $overnight && 'PREBOOKED' === $management && 'KNOWN' === $mode,
			'deferred'       => $overnight && 'PREBOOKED' === $management && 'DEFERRED' === $mode,
			'quantities'     => $quantities,
		);
	}

	public static function sanitize_quantities( array $raw ) {
		$clean = array();
		foreach ( array( 'SINGOLA', 'DOPPIA', 'TRIPLA', 'MULTIPLA_BEDS' ) as $key ) {
			if ( ! array_key_exists( $key, $raw ) || '' === $raw[ $key ] || null === $raw[ $key ] ) {
				continue;
			}
			$val = filter_var( $raw[ $key ], FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 0, 'max_range' => 10000 ) ) );
			if ( false !== $val ) {
				$clean[ $key ] = (int) $val;
			}
		}
		return $clean;
	}

	public static function option_label( $option_code ) {
		$option_code = sanitize_key( (string) $option_code );
		return '' === $option_code ? 'Senza alloggio' : ( self::OPTION_LABELS[ $option_code ] ?? $option_code );
	}

	public static function double_configs( $event_id ) {
		$raw = get_post_meta( absint( $event_id ), self::META_DOUBLE_CONFIGS, true );
		if ( ! is_array( $raw ) ) {
			return array();
		}
		$clean = array();
		foreach ( $raw as $code => $cfg ) {
			$code = (string) $code;
			$cfg  = strtoupper( (string) $cfg );
			if ( preg_match( '/^(?:D|DM|DS)[1-9][0-9]*$/D', $code ) && in_array( $cfg, array( '', 'DM', 'DS' ), true ) ) {
				$clean[ $code ] = $cfg;
			}
		}
		return $clean;
	}

	public static function room_config( $event_id, $code, $configs = null ) {
		$code = (string) $code;
		if ( ! preg_match( '/^(?:D|DM|DS)[1-9][0-9]*$/D', $code ) ) {
			return '';
		}
		$configs = is_array( $configs ) ? $configs : self::double_configs( $event_id );
		if ( array_key_exists( $code, $configs ) ) {
			return $configs[ $code ];
		}
		if ( preg_match( '/^(DM|DS)[1-9][0-9]*$/D', $code, $m ) ) {
			return $m[1];
		}
		return '';
	}

	public static function set_room_config( $event_id, $code, $config ) {
		$event_id = absint( $event_id );
		$code     = (string) $code;
		$config   = strtoupper( (string) $config );
		if ( ! preg_match( '/^(?:D|DM|DS)[1-9][0-9]*$/D', $code ) || ! in_array( $config, array( '', 'DM', 'DS' ), true ) ) {
			throw new InvalidArgumentException( 'Configurazione camera doppia non valida.' );
		}
		$configs          = self::double_configs( $event_id );
		$configs[ $code ] = $config;
		self::save_meta_locked( $event_id, self::META_DOUBLE_CONFIGS, $configs );
	}

	public static function delete_room_config( $event_id, $code ) {
		$event_id = absint( $event_id );
		$configs  = self::double_configs( $event_id );
		if ( ! array_key_exists( $code, $configs ) ) {
			return;
		}
		unset( $configs[ $code ] );
		self::save_meta_locked( $event_id, self::META_DOUBLE_CONFIGS, $configs );
	}

	public static function is_matrimonial_room( $event_id, $code ) {
		return 'DM' === self::room_config( $event_id, $code );
	}

	public static function room_code_kind( $code, array $configs = array() ) {
		$code = (string) $code;
		if ( preg_match( '/^(?:D|DM|DS)[1-9][0-9]*$/D', $code ) ) {
			if ( array_key_exists( $code, $configs ) ) {
				return '' === $configs[ $code ] ? 'D' : $configs[ $code ];
			}
			if ( preg_match( '/^(DM|DS)[1-9][0-9]*$/D', $code, $m ) ) {
				return $m[1];
			}
			return 'D';
		}
		if ( preg_match( '/^S[1-9][0-9]*$/D', $code ) ) return 'SINGOLA';
		if ( preg_match( '/^T[1-9][0-9]*$/D', $code ) ) return 'TRIPLA';
		if ( preg_match( '/^M[1-9][0-9]*$/D', $code ) ) return 'MULTIPLA';
		return '';
	}

	public static function extract_accommodation_code( $options_json ) {
		$options = is_array( $options_json ) ? $options_json : json_decode( (string) $options_json, true );
		if ( ! is_array( $options ) ) {
			return '';
		}
		foreach ( $options as $opt ) {
			$code = sanitize_key( $opt['code'] ?? '' );
			if ( isset( self::OPTION_TO_GROUP[ $code ] ) && (int) ( $opt['quantity'] ?? 0 ) > 0 ) {
				return $code;
			}
		}
		return '';
	}

	private static function option_default_kind( $option_code ) {
		return array(
			'alloggio-singola'             => 'SINGOLA',
			'alloggio-doppia-matrimoniale' => 'DM',
			'alloggio-doppia-separati'     => 'DS',
			'alloggio-tripla'              => 'TRIPLA',
			'alloggio-multipla'            => 'MULTIPLA',
		)[ $option_code ] ?? '';
	}

	private static function kind_default_capacity( $kind ) {
		return array( 'SINGOLA' => 1, 'D' => 2, 'DM' => 2, 'DS' => 2, 'TRIPLA' => 3, 'MULTIPLA' => 1 )[ $kind ] ?? 1;
	}

	private static function save_meta_locked( $event_id, $meta_key, $value ) {
		global $wpdb;
		wp_cache_delete( $event_id, 'post_meta' );
		$exists  = metadata_exists( 'post', $event_id, $meta_key );
		$current = $exists ? get_post_meta( $event_id, $meta_key, true ) : null;
		if ( $exists && maybe_serialize( $current ) === maybe_serialize( $value ) ) {
			return;
		}
		$updated = update_post_meta( $event_id, $meta_key, $value );
		if ( $wpdb->last_error || false === $updated ) {
			throw new RuntimeException( 'Salvataggio configurazione camere non riuscito (' . $meta_key . ').' );
		}
	}

	private static function delete_meta_locked( $event_id, $meta_key ) {
		global $wpdb;
		wp_cache_delete( $event_id, 'post_meta' );
		if ( ! metadata_exists( 'post', $event_id, $meta_key ) ) {
			return;
		}
		$deleted = delete_post_meta( $event_id, $meta_key );
		if ( $wpdb->last_error || false === $deleted ) {
			throw new RuntimeException( 'Rimozione configurazione camere non riuscita (' . $meta_key . ').' );
		}
	}

	/**
	 * Legge il dettaglio dell'ultima offerta parziale WAITLIST_OFFERED per le prenotazioni indicate.
	 */
	public static function partial_offer_details( array $registration_ids ) {
		global $wpdb;
		$ids = array_values( array_unique( array_filter( array_map( 'absint', $registration_ids ) ) ) );
		if ( ! $ids ) {
			return array();
		}
		$in   = implode( ',', $ids );
		$rows = $wpdb->get_results(
			"SELECT a.registration_id, a.detail_json
			 FROM {$wpdb->prefix}mi_registration_events a
			 WHERE a.registration_id IN ({$in})
			   AND a.event_type = 'waitlist_offered'
			   AND a.id = (
			     SELECT MAX(b.id)
			     FROM {$wpdb->prefix}mi_registration_events b
			     WHERE b.registration_id = a.registration_id AND b.event_type = 'waitlist_offered'
			   )",
			ARRAY_A
		);
		if ( $wpdb->last_error ) {
			throw new RuntimeException( 'Impossibile verificare i dettagli della proposta in lista d’attesa.' );
		}
		$result = array();
		foreach ( (array) $rows as $row ) {
			$detail = json_decode( (string) ( $row['detail_json'] ?? '{}' ), true );
			if ( is_array( $detail ) ) {
				$result[ (int) $row['registration_id'] ] = $detail;
			}
		}
		return $result;
	}

	/**
	 * Snapshot dello stato camere fisiche, occupazioni e richieste non assegnate per gruppo.
	 * Passare $for_update = true dentro transazione + lock evento per verifiche atomiche.
	 */
	public static function snapshot( $event_id, $for_update = false, $exclude_registration_id = 0, array $exclude_participant_ids = array() ) {
		global $wpdb;
		$event_id                = absint( $event_id );
		$exclude_registration_id = absint( $exclude_registration_id );
		$exclude_pid_map         = array_fill_keys( array_map( 'absint', $exclude_participant_ids ), true );
		$config                  = self::config( $event_id );
		$double_configs          = self::double_configs( $event_id );
		$lock_sql                = $for_update ? ' FOR UPDATE' : '';

		$room_rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT code, name, capacity FROM {$wpdb->prefix}mi_rooms WHERE event_id = %d ORDER BY code{$lock_sql}",
				$event_id
			),
			ARRAY_A
		);
		if ( $wpdb->last_error ) {
			throw new RuntimeException( 'Impossibile leggere l’inventario camere.' );
		}

		// La scadenza avvia la verifica del pagamento. Fino al rilascio effettivo
		// restano impegnati anche i posti attivi ancora privi di camera assegnata.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT p.id, p.registration_id, p.ticket_type_code, p.first_name, p.last_name, p.room_code, p.options_json,
				        r.order_code, r.status AS booking_status, r.waitlist_partial_type, r.created_at
				 FROM {$wpdb->prefix}mi_participants p
				 INNER JOIN {$wpdb->prefix}mi_registrations r ON r.id = p.registration_id
				 WHERE r.event_id = %d
				   AND p.status = 'ACTIVE'
				   AND r.capacity_released_at IS NULL
				   AND r.status IN ('CONFIRMED', 'TRAVEL_PENDING', 'WAITLIST_OFFERED', 'PENDING_PAYMENT')
				 ORDER BY r.created_at ASC, p.id ASC{$lock_sql}",
				$event_id
			),
			ARRAY_A
		);
		if ( $wpdb->last_error ) {
			throw new RuntimeException( 'Impossibile verificare la disponibilità delle camere.' );
		}

		$physical_rooms = array();
		foreach ( (array) $room_rows as $r ) {
			$physical_rooms[ $r['code'] ] = array(
				'code'     => $r['code'],
				'name'     => $r['name'],
				'capacity' => max( 1, (int) $r['capacity'] ),
				'occupied' => 0,
				'kind'     => self::room_code_kind( $r['code'], $double_configs ),
			);
		}

		$missing = array();
		$nonstandard = array();
		foreach ( $physical_rooms as $code => $room ) {
			if ( ! $room['kind'] ) $nonstandard[] = $code;
		}
		$partial_reg_ids = array();
		foreach ( (array) $rows as $row ) {
			$assigned = trim( (string) ( $row['room_code'] ?? '' ) );
			if ( '' !== $assigned && ! isset( $physical_rooms[$assigned] ) ) $missing[$assigned] = true;
			$rid = (int) $row['registration_id'];
			if ( 'WAITLIST_OFFERED' === $row['booking_status'] && ! empty( $row['waitlist_partial_type'] ) && $rid !== $exclude_registration_id ) {
				$partial_reg_ids[] = $rid;
			}
		}
		$partial_details      = self::partial_offer_details( $partial_reg_ids );
		$partial_handled_regs = array();

		$committed_by_option  = array();
		$unassigned_by_option = array();
		$unassigned_by_reg    = array(); // reg_id => [opt_code => count]
		$participants_by_opt  = array();

		foreach ( (array) $rows as $row ) {
			$pid = (int) $row['id'];
			$rid = (int) $row['registration_id'];
			if ( ( $exclude_registration_id && $rid === $exclude_registration_id ) || isset( $exclude_pid_map[ $pid ] ) ) {
				continue;
			}

			// Proposta parziale in lista d'attesa: impegna esattamente 1 solo posto
			// sulla singola sistemazione riservata (partial_reserved_option).
			if ( 'WAITLIST_OFFERED' === $row['booking_status'] && ! empty( $row['waitlist_partial_type'] ) ) {
				if ( isset( $partial_handled_regs[ $rid ] ) ) {
					continue;
				}
				$detail = $partial_details[ $rid ] ?? array();
				if ( array_key_exists( 'partial_reserved_option', $detail ) ) {
					$partial_handled_regs[ $rid ] = true;
					$reserved_opt = sanitize_key( (string) $detail['partial_reserved_option'] );
					if ( '' !== $reserved_opt && isset( self::OPTION_TO_GROUP[ $reserved_opt ] ) ) {
						$committed_by_option[ $reserved_opt ]    = ( $committed_by_option[ $reserved_opt ] ?? 0 ) + 1;
						$unassigned_by_option[ $reserved_opt ]   = ( $unassigned_by_option[ $reserved_opt ] ?? 0 ) + 1;
						$unassigned_by_reg[ 'po_' . $rid ][ $reserved_opt ] = 1;
					}
					continue;
				}
				// Fallback per offerte parziali storiche prive di partial_reserved_option.
				if ( $row['ticket_type_code'] !== $row['waitlist_partial_type'] ) {
					continue;
				}
				$partial_handled_regs[ $rid ] = true;
			}

			$option_code = self::extract_accommodation_code( $row['options_json'] ?? '[]' );
			if ( '' === $option_code ) {
				continue;
			}
			$committed_by_option[ $option_code ] = ( $committed_by_option[ $option_code ] ?? 0 ) + 1;
			$participants_by_opt[ $option_code ][] = array(
				'id'         => $pid,
				'order_code' => $row['order_code'],
				'name'       => trim( $row['last_name'] . ' ' . $row['first_name'] ),
				'room_code'  => trim( (string) ( $row['room_code'] ?? '' ) ),
				'option'     => $option_code,
				'created_at' => $row['created_at'],
			);
			$room = trim( (string) ( $row['room_code'] ?? '' ) );
			if ( '' === $room ) {
				$unassigned_by_option[ $option_code ]      = ( $unassigned_by_option[ $option_code ] ?? 0 ) + 1;
				$unassigned_by_reg[ $rid ][ $option_code ] = ( $unassigned_by_reg[ $rid ][ $option_code ] ?? 0 ) + 1;
			} else {
				if ( ! isset( $physical_rooms[ $room ] ) ) {
					$kind = self::room_code_kind( $room, $double_configs ) ?: self::option_default_kind( $option_code );
					$physical_rooms[ $room ] = array(
						'code'     => $room,
						'name'     => $room,
						'capacity' => self::kind_default_capacity( $kind ),
						'occupied' => 0,
						'kind'     => $kind,
					);
				}
				if ( 'D' === $physical_rooms[ $room ]['kind'] ) {
					$inferred = self::option_default_kind( $option_code );
					if ( in_array( $inferred, array( 'DM', 'DS' ), true ) ) {
						$physical_rooms[ $room ]['kind'] = $inferred;
					}
				}
				$physical_rooms[ $room ]['occupied']++;
                $owners[ $room ][ $rid ] = $option_code;
			}
		}

		$occupied_rooms   = array( 'SINGOLA' => 0, 'DM' => 0, 'DS' => 0, 'TRIPLA' => 0 );
		$partial_slots    = array( 'ds_1' => 0, 't_free_2' => 0, 't_free_1' => 0 );
		$physical_doubles = array( 'DM' => 0, 'DS' => 0, 'D' => 0 );

		foreach ( $physical_rooms as $room ) {
            // Complete existing groups virtually before allocating new rooms.
            foreach ( $owners[ $room['code'] ] ?? array() as $rid => $option ) {
                $fill = min( max( 0, $room['capacity'] - $room['occupied'] ), $unassigned_by_reg[$rid][$option] ?? 0 );
                if ( $fill ) {
                    $unassigned_by_reg[$rid][$option] -= $fill;
                    $room['occupied'] += $fill;
                }
            }
            $kind = $room['kind'];
			if ( in_array( $kind, array( 'DM', 'DS', 'D' ), true ) ) {
				$physical_doubles[ $kind ]++;
			}
			if ( $room['occupied'] <= 0 ) {
				continue;
			}
			if ( isset( $occupied_rooms[ $kind ] ) ) {
				$occupied_rooms[ $kind ]++;
			}
			$free = max( 0, $room['capacity'] - $room['occupied'] );
			// Le matrimoniali parzialmente occupate non offrono mai posti liberi a terzi.
			if ( 'DS' === $kind && $free >= 1 ) {
				$partial_slots['ds_1'] += $free;
			} elseif ( 'TRIPLA' === $kind ) {
				if ( $free >= 2 ) {
					$partial_slots['t_free_2']++;
				} elseif ( 1 === $free ) {
					$partial_slots['t_free_1']++;
				}
			}
		}

		$unassigned_groups = array(
			'singola'    => 0,
			'dm_rooms'   => 0,
			'ds_pairs'   => 0,
			'ds_singles' => 0,
			't_trios'    => 0,
			't_pairs'    => 0,
			't_singles'  => 0,
		);
		foreach ( $unassigned_by_reg as $reg_opts ) {
			$unassigned_groups['singola'] += (int) ( $reg_opts['alloggio-singola'] ?? 0 );
			$dm_cnt = (int) ( $reg_opts['alloggio-doppia-matrimoniale'] ?? 0 );
			if ( $dm_cnt > 0 ) {
				$unassigned_groups['dm_rooms'] += (int) ceil( $dm_cnt / 2 );
			}
			$ds_cnt = (int) ( $reg_opts['alloggio-doppia-separati'] ?? 0 );
			if ( $ds_cnt > 0 ) {
				$unassigned_groups['ds_pairs']   += intdiv( $ds_cnt, 2 );
				$unassigned_groups['ds_singles'] += ( $ds_cnt % 2 );
			}
			$t_cnt = (int) ( $reg_opts['alloggio-tripla'] ?? 0 );
			if ( $t_cnt > 0 ) {
				$unassigned_groups['t_trios'] += intdiv( $t_cnt, 3 );
				$rem = $t_cnt % 3;
				if ( 2 === $rem ) {
					$unassigned_groups['t_pairs']++;
				} elseif ( 1 === $rem ) {
					$unassigned_groups['t_singles']++;
				}
			}
		}

		return array(
			'config'               => $config,
			'double_configs'       => $double_configs,
			'physical_rooms'       => $physical_rooms,
			'missing_room_codes'   => array_keys( $missing ),
			'nonstandard_codes'    => $nonstandard,
			'physical_doubles'     => $physical_doubles,
			'occupied_rooms'       => $occupied_rooms,
			'partial_slots'        => $partial_slots,
			'unassigned_groups'    => $unassigned_groups,
			'committed_by_option'  => $committed_by_option,
			'unassigned_by_option' => $unassigned_by_option,
			'participants_by_opt'  => $participants_by_opt,
		);
	}

	/**
	 * Calcolo generale delle camere necessarie rispettando:
	 * - occupazioni fisiche esistenti;
	 * - divieto di condividere matrimoniali parziali con terzi;
	 * - sistemazione congiunta per coppie/terzetti della stessa prenotazione (DM, DS, T);
	 * - condivisione ammessa 1+2 e 2+1 in tripla (senza spezzare la coppia su due triple diverse).
	 */
	public static function required_by_group( array $snapshot, array $requested_options = array() ) {
		$added   = array_count_values( array_filter( $requested_options ) );
		$occ     = $snapshot['occupied_rooms'];
		$partial = $snapshot['partial_slots'];
		$ug      = $snapshot['unassigned_groups'];
		$comm    = $snapshot['committed_by_option'];

		// Singole
		$req_singola = (int) $occ['SINGOLA'] + (int) $ug['singola'] + (int) ( $added['alloggio-singola'] ?? 0 );

		// Doppie (pool comune DM + DS)
		$add_dm     = (int) ( $added['alloggio-doppia-matrimoniale'] ?? 0 );
		$add_ds     = (int) ( $added['alloggio-doppia-separati'] ?? 0 );
		$req_dm     = (int) $occ['DM'] + (int) $ug['dm_rooms'] + (int) ceil( $add_dm / 2 );
		$ds_pairs   = (int) $ug['ds_pairs'] + intdiv( $add_ds, 2 );
		$ds_singles = (int) $ug['ds_singles'] + ( $add_ds % 2 );
		$extra_ds   = $ds_pairs + (int) ceil( max( 0, $ds_singles - (int) $partial['ds_1'] ) / 2 );
		$req_ds     = (int) $occ['DS'] + $extra_ds;
		$req_doppia = $req_dm + $req_ds;

		// Triple (1+2 ammesso nella stessa tripla; coppia mai spezzata su due t_free_1)
		$add_t          = (int) ( $added['alloggio-tripla'] ?? 0 );
		$t_trios        = (int) $ug['t_trios'] + intdiv( $add_t, 3 );
		$rem_t          = $add_t % 3;
		$t_pairs        = (int) $ug['t_pairs'] + ( 2 === $rem_t ? 1 : 0 );
		$t_singles      = (int) $ug['t_singles'] + ( 1 === $rem_t ? 1 : 0 );
		$used_f2        = min( $t_pairs, (int) $partial['t_free_2'] );
		$rem_pairs      = $t_pairs - $used_f2;
		$rem_f2         = (int) $partial['t_free_2'] - $used_f2;
		$avail_t_single = (int) $partial['t_free_1'] + ( $rem_f2 * 2 ) + $rem_pairs;
		$rem_t_singles  = max( 0, $t_singles - $avail_t_single );
		$req_tripla     = (int) $occ['TRIPLA'] + $t_trios + $rem_pairs + (int) ceil( $rem_t_singles / 3 );

		// Multiple (posti letto complessivi)
		$req_multipla = (int) ( $comm['alloggio-multipla'] ?? 0 ) + (int) ( $added['alloggio-multipla'] ?? 0 );

		return array(
			'SINGOLA'       => $req_singola,
			'DOPPIA'        => $req_doppia,
			'DM'            => $req_dm,
			'DS'            => $req_ds,
			'TRIPLA'        => $req_tripla,
			'MULTIPLA_BEDS' => $req_multipla,
		);
	}

	/**
	 * Verifica la regola organizzativa sulla matrimoniale (iscrizione congiunta di 2 persone
	 * nel modulo pubblico) e, se l'inventario è attivo, la capienza effettiva.
	 */
	public static function validate_request( array $snapshot, array $requested_options, $allow_single_matrimonial = false ) {
		if ( empty( $requested_options ) ) {
			return true;
		}
		$config = $snapshot['config'] ?? array();
		$pair_required = ! empty( $config['matrimonial_requires_pair'] ) || ! empty( $config['enforced'] ) || ! empty( $config['deferred'] );
		$added  = array_count_values( array_filter( $requested_options ) );
		$add_dm = (int) ( $added['alloggio-doppia-matrimoniale'] ?? 0 );
		if ( $pair_required && ! $allow_single_matrimonial && ( $add_dm % 2 !== 0 ) ) {
			return new WP_Error(
				'mi_matrimonial_pair_required',
				'La camera matrimoniale richiede l’iscrizione congiunta di 2 persone nella stessa prenotazione.',
				array( 'status' => 400, 'option' => 'alloggio-doppia-matrimoniale' )
			);
		}

		$config = $snapshot['config'];
		if ( empty( $config['enforced'] ) ) {
			return true;
		}
		$qty = $config['quantities'];
		$req = self::required_by_group( $snapshot, $requested_options );

		if ( ! empty( $added['alloggio-singola'] ) && $req['SINGOLA'] > (int) ( $qty['SINGOLA'] ?? 0 ) ) {
			return new WP_Error( 'mi_room_unavailable', 'Non ci sono abbastanza camere singole disponibili per questa iscrizione.', array( 'status' => 409, 'option' => 'alloggio-singola' ) );
		}
		if ( ( $add_dm > 0 || ! empty( $added['alloggio-doppia-separati'] ) ) && $req['DOPPIA'] > (int) ( $qty['DOPPIA'] ?? 0 ) ) {
			$msg = ( $add_dm >= 2 || (int) ( $added['alloggio-doppia-separati'] ?? 0 ) >= 2 )
				? 'Non è disponibile una camera doppia intera per entrambe le persone. Verifica le altre sistemazioni disponibili.'
				: 'Nel frattempo, la sistemazione scelta è diventata indisponibile. Verifica le altre possibilità di alloggio.';
			return new WP_Error( 'mi_room_unavailable', $msg, array( 'status' => 409, 'option' => $add_dm > 0 ? 'alloggio-doppia-matrimoniale' : 'alloggio-doppia-separati' ) );
		}
		if ( ! empty( $added['alloggio-tripla'] ) && $req['TRIPLA'] > (int) ( $qty['TRIPLA'] ?? 0 ) ) {
			return new WP_Error( 'mi_room_unavailable', 'Non ci sono abbastanza camere triple disponibili per questa iscrizione.', array( 'status' => 409, 'option' => 'alloggio-tripla' ) );
		}
		if ( ! empty( $added['alloggio-multipla'] ) && $req['MULTIPLA_BEDS'] > (int) ( $qty['MULTIPLA_BEDS'] ?? 0 ) ) {
			return new WP_Error( 'mi_room_unavailable', 'Non ci sono abbastanza posti disponibili in camera multipla.', array( 'status' => 409, 'option' => 'alloggio-multipla' ) );
		}
		return true;
	}

	/**
	 * Distingue prima dichiarazione tardiva (DEFERRED -> KNOWN, eccedenze ammesse)
	 * da riduzione successiva di disponibilità già dichiarate (KNOWN -> KNOWN, bloccata sotto gli impegni).
	 */
	public static function validate_inventory_change( $event_id, $new_mode, array $new_quantities, $for_update = false, $locked = null ) {
		$event_id = absint( $event_id );
		if ( ! $event_id || 'KNOWN' !== $new_mode ) {
			return true;
		}
		$current = self::config( $event_id );
		if ( 'KNOWN' !== $current['inventory_mode'] ) {
			return true;
		}
		$snapshot = $locked ?? self::snapshot( $event_id, $for_update );
		$req      = self::required_by_group( $snapshot );
		$labels   = array(
			'SINGOLA'       => 'camere singole',
			'DOPPIA'        => 'camere doppie',
			'TRIPLA'        => 'camere triple',
			'MULTIPLA_BEDS' => 'posti in camera multipla',
		);
		foreach ( $labels as $key => $label ) {
			$old_val = (int) ( $current['quantities'][ $key ] ?? 0 );
			$new_val = (int) ( $new_quantities[ $key ] ?? 0 );
			if ( $new_val < $old_val && $new_val < (int) $req[ $key ] ) {
				return new WP_Error(
					'mi_room_reduction_blocked',
					sprintf(
						'Non puoi ridurre le %1$s a %2$d: ne risultano già impegnate %3$d dalle iscrizioni attive o dalle assegnazioni esistenti.',
						$label,
						$new_val,
						(int) $req[ $key ]
					)
				);
			}
		}
		return true;
	}

	/**
	 * Applica atomicamente pernottamento, modalità gestione, inventario, quantità e righe mi_rooms
	 * dentro una sola transazione usando gli stessi lock delle iscrizioni.
	 */
	public static function apply_inventory_change( $event_id, $overnight, $management, $inv_mode, array $quantities, $required = null, $parent = false ) {
		global $wpdb;
		$event_id   = absint( $event_id );
		$overnight  = '1' === (string) $overnight ? '1' : '0';
		$management = 'PREBOOKED' === strtoupper( (string) $management ) ? 'PREBOOKED' : 'ON_DEMAND';
		$inv_mode   = strtoupper( (string) $inv_mode );
		if ( ! $event_id ) {
			return new WP_Error( 'mi_room_inventory_event', 'Evento non valido.' );
		}

		$owns_lease = false;
		if ( class_exists( 'MI_Event_Deletion' ) ) {
			$already_held = MI_Event_Deletion::has_lease( $event_id );
			$lease        = MI_Event_Deletion::enter( $event_id );
			$owns_lease   = ! $already_held && MI_Event_Deletion::has_lease( $event_id );
			if ( is_wp_error( $lease ) ) {
				if ( $owns_lease ) {
					MI_Event_Deletion::release( $event_id );
				}
				return $lease;
			}
		}

		$tx_started = false;
		$sync = true;
		$locked = null;
		try {
			if ( false !== $parent ) {
				if ( ! ( $parent instanceof MI_Transaction ) ) throw new RuntimeException( 'session' );
				$parent->expect( true );
			}
			$tx = new MI_Transaction();
			$nested = $tx->active();
			if ( false !== $parent && ! $nested ) throw new RuntimeException( 'session' );
			$point = 'mi_inventory_' . bin2hex( random_bytes( 12 ) );
			$tx->control( $nested ? "SAVEPOINT $point" : 'START TRANSACTION', $nested, true );
			$tx_started = true;
			$cancel = static function () use ( $tx, $nested, $point ) {
				$tx->control( $nested ? "ROLLBACK TO SAVEPOINT $point" : 'ROLLBACK', true, $nested );
				if ( $nested ) $tx->control( "RELEASE SAVEPOINT $point", true, true );
			};
			if ( ! class_exists( 'MI_Management_Service' ) ) throw new RuntimeException( 'Servizio camere non disponibile.' );
			{
				MI_Management_Service::lock_room_event( $event_id );
                wp_cache_delete( $event_id, 'post_meta' );
                $old = self::config( $event_id );
                $locked = self::snapshot( $event_id, true );
                if ( $old['enforced'] && ( '1' !== $overnight || 'PREBOOKED' !== $management || 'KNOWN' !== $inv_mode ) && array_sum( $locked['committed_by_option'] ) ) {
                    throw new RuntimeException( 'Sono presenti impegni. Mantieni le camere dichiarate.' );
                }
				// I dati virtuali servono al conteggio C29, mai alla ricostruzione del registro.
				$known = '1' === $overnight && 'PREBOOKED' === $management && 'KNOWN' === $inv_mode;
				$defaults = array_fill_keys( array( 'SINGOLA', 'DOPPIA', 'TRIPLA', 'MULTIPLA_BEDS' ), 0 );
				$sync = ! ( $known && $old['enforced'] && $locked['physical_rooms'] && array_replace( $defaults, $old['quantities'] ) === array_replace( $defaults, $quantities ) );
				if ( $sync && ( $known || $old['enforced'] ) && ( $locked['missing_room_codes'] || $locked['nonstandard_codes'] ) ) {
					throw new RuntimeException( 'Inventario non riconciliato. Verifica i codici nella diagnostica camere prima di cambiare le quantità o la modalità.' );
				}
                if ( null !== $required ) self::save_meta_locked( $event_id, '_mi_room_required', $required ? '1' : '0' );
			}

			if ( '1' === $overnight && 'PREBOOKED' === $management && 'KNOWN' === $inv_mode ) {
				$check = self::validate_inventory_change( $event_id, 'KNOWN', $quantities, true, $locked );
				if ( is_wp_error( $check ) ) {
					$cancel();
					$tx_started = false;
					wp_cache_delete( $event_id, 'post_meta' );
					return $check;
				}
			}

			self::save_meta_locked( $event_id, '_mi_overnight_enabled', $overnight );
			self::save_meta_locked( $event_id, self::META_MANAGEMENT, $management );

			if ( '1' === $overnight && 'PREBOOKED' === $management ) {
				if ( 'KNOWN' === $inv_mode ) {
					if ( $sync ) self::sync_inventory_rooms_locked( $event_id, $quantities + $defaults, $locked );
					self::save_meta_locked( $event_id, self::META_INVENTORY_MODE, 'KNOWN' );
					self::save_meta_locked( $event_id, self::META_QUANTITIES, $quantities );
				} elseif ( 'DEFERRED' === $inv_mode ) {
					self::save_meta_locked( $event_id, self::META_INVENTORY_MODE, 'DEFERRED' );
				}
			} else {
				self::delete_meta_locked( $event_id, self::META_INVENTORY_MODE );
			}

			if ( 1 !== $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->prefix}mi_management_state SET revision = revision + 1 WHERE event_id = %d", $event_id ) ) ) {
				throw new RuntimeException( 'Impossibile aggiornare la versione dell’inventario.' );
			}
			$closing = true;
			$tx->control( $nested ? "RELEASE SAVEPOINT $point" : 'COMMIT', true, $nested );
			$tx_started = false;
			wp_cache_delete( $event_id, 'post_meta' );
			return true;
		} catch ( Throwable $error ) {
			if ( $tx_started ) {
				try {
					$cancel();
				} catch ( Throwable $ignored ) {
					$closing = true;
				}
			}
			wp_cache_delete( $event_id, 'post_meta' );
			if ( ! empty( $closing ) ) return new WP_Error( 'mi_room_uncertain', 'Esito incerto. Ricarica e verifica lo stato prima di riprovare.' );
			if ( $error instanceof mysqli_sql_exception || 'session' === $error->getMessage() ) return new WP_Error( 'mi_room_session', 'Stato della transazione non verificabile. Ricarica e verifica i dati.' );
			return new WP_Error( 'mi_room_inventory_save', $error->getMessage() );
		} finally {
			if ( $owns_lease && class_exists( 'MI_Event_Deletion' ) ) {
				MI_Event_Deletion::release( $event_id );
			}
		}
	}

	/**
	 * Sincronizza mi_rooms dentro transazione già aperta con lock evento.
	 * Verifica l'esito di ogni scrittura SQL; in caso di fallimento lancia eccezione per rollback integrale.
	 */
	private static function sync_inventory_rooms_locked( $event_id, array $quantities, $locked = null ) {
		global $wpdb;
		$snapshot = $locked ?? self::snapshot( $event_id, true );
		$rooms    = $snapshot['physical_rooms'];
		$configs  = $snapshot['double_configs'];
		$table    = $wpdb->prefix . 'mi_rooms';

		$sync_fixed = static function ( $prefixes, $create_prefix, $target_count, $capacity, $label_prefix ) use ( $wpdb, $table, $event_id, &$rooms, &$configs ) {
			$matching = array();
			$max_num  = 0;
			foreach ( $rooms as $code => $room ) {
				if ( preg_match( '/^(?:' . implode( '|', $prefixes ) . ')([1-9][0-9]*)$/D', $code ) ) {
					$matching[ $code ] = $room;
					if ( preg_match( '/^' . $create_prefix . '([1-9][0-9]*)$/D', $code, $cm ) ) {
						$max_num = max( $max_num, (int) $cm[1] );
					}
				}
			}
			$count = count( $matching );
			while ( $count < $target_count ) {
				do {
					$max_num++;
					$code = $create_prefix . $max_num;
				} while ( isset( $rooms[ $code ] ) );
				$name     = $label_prefix ? $label_prefix . ' ' . $max_num : $code;
				$inserted = $wpdb->insert(
					$table,
					array( 'event_id' => $event_id, 'code' => $code, 'name' => $name, 'capacity' => $capacity ),
					array( '%d', '%s', '%s', '%d' )
				);
				if ( 1 !== $inserted || $wpdb->last_error ) {
					throw new RuntimeException( 'Creazione camera ' . $code . ' non riuscita.' );
				}
				$rooms[ $code ] = array( 'code' => $code, 'name' => $name, 'capacity' => $capacity, 'occupied' => 0, 'kind' => self::room_code_kind( $code, $configs ) );
				if ( 'D' === $create_prefix ) {
					$configs[ $code ] = '';
				}
				$count++;
			}
			if ( $count > $target_count ) {
				$removable = array_filter( $matching, static function ( $r ) { return 0 === (int) $r['occupied']; } );
				uksort( $removable, static function ( $a, $b ) use ( $rooms ) {
					$a_unconf = 'D' === ( $rooms[ $a ]['kind'] ?? '' ) ? 1 : 0;
					$b_unconf = 'D' === ( $rooms[ $b ]['kind'] ?? '' ) ? 1 : 0;
					if ( $a_unconf !== $b_unconf ) return $b_unconf <=> $a_unconf;
					return strnatcmp( $b, $a );
				} );
				foreach ( array_keys( $removable ) as $code ) {
					if ( $count <= $target_count ) break;
					$deleted = $wpdb->delete( $table, array( 'event_id' => $event_id, 'code' => $code ), array( '%d', '%s' ) );
					if ( 1 !== $deleted || $wpdb->last_error ) {
						throw new RuntimeException( 'Rimozione camera vuota ' . $code . ' non riuscita.' );
					}
					unset( $rooms[ $code ], $configs[ $code ] );
					$count--;
				}
			}
		};

		if ( isset( $quantities['SINGOLA'] ) ) {
			$sync_fixed( array( 'S' ), 'S', (int) $quantities['SINGOLA'], 1, '' );
		}
		if ( isset( $quantities['DOPPIA'] ) ) {
			$sync_fixed( array( 'DM', 'DS', 'D' ), 'D', (int) $quantities['DOPPIA'], 2, 'Doppia' );
			foreach ( array_keys( $configs ) as $cfg_code ) {
				if ( ! isset( $rooms[ $cfg_code ] ) ) {
					unset( $configs[ $cfg_code ] );
				}
			}
			self::save_meta_locked( $event_id, self::META_DOUBLE_CONFIGS, $configs );
		}
		if ( isset( $quantities['TRIPLA'] ) ) {
			$sync_fixed( array( 'T' ), 'T', (int) $quantities['TRIPLA'], 3, '' );
		}
		if ( isset( $quantities['MULTIPLA_BEDS'] ) ) {
			$beds  = (int) $quantities['MULTIPLA_BEDS'];
			$multi = array_filter( $rooms, static function ( $r ) { return 'MULTIPLA' === $r['kind']; } );
			if ( $beds > 0 && empty( $multi ) ) {
				$inserted = $wpdb->insert(
					$table,
					array( 'event_id' => $event_id, 'code' => 'M1', 'name' => 'Multipla', 'capacity' => $beds ),
					array( '%d', '%s', '%s', '%d' )
				);
				if ( 1 !== $inserted || $wpdb->last_error ) {
					throw new RuntimeException( 'Creazione camera multipla non riuscita.' );
				}
			} elseif ( 1 === count( $multi ) && isset( $multi['M1'] ) && $beds >= (int) $multi['M1']['occupied'] ) {
				if ( $beds > 0 ) {
					$updated = $wpdb->update( $table, array( 'capacity' => $beds ), array( 'event_id' => $event_id, 'code' => 'M1' ), array( '%d' ), array( '%d', '%s' ) );
					if ( false === $updated || $wpdb->last_error ) {
						throw new RuntimeException( 'Aggiornamento posti camera multipla non riuscito.' );
					}
				} elseif ( 0 === (int) $multi['M1']['occupied'] ) {
					$deleted = $wpdb->delete( $table, array( 'event_id' => $event_id, 'code' => 'M1' ), array( '%d', '%s' ) );
					if ( 1 !== $deleted || $wpdb->last_error ) {
						throw new RuntimeException( 'Rimozione camera multipla vuota non riuscita.' );
					}
				}
			}
		}
	}

	public static function public_summary( $event_id, $enabled = null ) {
		$snapshot = self::snapshot( $event_id );
		$config   = $snapshot['config'];
		$requires_pair = ! empty( $config['enforced'] ) || ! empty( $config['deferred'] );
		$options  = array();
		foreach ( array_keys( self::OPTION_TO_GROUP ) as $code ) {
			if ( is_array( $enabled ) && ! in_array( $code, array_column( $enabled, 'code' ), true ) ) continue;
            $probe = 'alloggio-doppia-matrimoniale' === $code && $requires_pair ? array( $code, $code ) : array( $code );
			$check = self::validate_request( $snapshot, $probe, false );
			$options[ $code ] = array(
				'available' => ! is_wp_error( $check ),
				'committed' => (int) ( $snapshot['committed_by_option'][ $code ] ?? 0 ),
			);
		}
		return array(
			'required' => $config['required'],
            'enforced'                  => $config['enforced'],
			'deferred'                  => $config['deferred'],
			'inventory_mode'            => $config['inventory_mode'],
			'matrimonial_requires_pair' => $requires_pair,
			'quantities'                => $config['quantities'],
			'occupied_rooms'            => $snapshot['occupied_rooms'],
			'partial_slots'             => $snapshot['partial_slots'],
			'unassigned_groups'         => $snapshot['unassigned_groups'],
			'committed_by_option'       => $snapshot['committed_by_option'],
			'options'                   => $options,
			'all_sold_out'              => $config['enforced'] && ! array_filter( array_column( $options, 'available' ) ),
		);
	}

	public static function admin_summary( $event_id ) {
		$snapshot   = self::snapshot( $event_id );
		$config     = $snapshot['config'];
		$enforced   = ! empty( $config['enforced'] );
		$qty        = $config['quantities'];
		$committed  = $snapshot['committed_by_option'];
		$unassigned = $snapshot['unassigned_by_option'];
		$req        = self::required_by_group( $snapshot );

		$mat_people  = (int) ( $committed['alloggio-doppia-matrimoniale'] ?? 0 );
		$twin_people = (int) ( $committed['alloggio-doppia-separati'] ?? 0 );
		$dbl_booked  = $enforced ? (int) ( $qty['DOPPIA'] ?? 0 ) : null;
		$dbl_unconf  = $enforced ? max( 0, $dbl_booked - (int) $req['DM'] - (int) $req['DS'] ) : null;

		$deficits      = array();
		$excess_people = array();
		if ( $enforced ) {
			$checks = array(
				'SINGOLA'       => array( 'label' => 'Singola', 'unit' => 'camere', 'booked' => (int) ( $qty['SINGOLA'] ?? 0 ), 'needed' => (int) $req['SINGOLA'], 'opts' => array( 'alloggio-singola' ), 'cap' => 1 ),
				'DOPPIA'        => array( 'label' => 'Doppia', 'unit' => 'camere', 'booked' => $dbl_booked, 'needed' => (int) $req['DOPPIA'], 'opts' => array( 'alloggio-doppia-matrimoniale', 'alloggio-doppia-separati' ), 'cap' => 2 ),
				'TRIPLA'        => array( 'label' => 'Tripla', 'unit' => 'camere', 'booked' => (int) ( $qty['TRIPLA'] ?? 0 ), 'needed' => (int) $req['TRIPLA'], 'opts' => array( 'alloggio-tripla' ), 'cap' => 3 ),
				'MULTIPLA_BEDS' => array( 'label' => 'Multipla', 'unit' => 'posti', 'booked' => (int) ( $qty['MULTIPLA_BEDS'] ?? 0 ), 'needed' => (int) $req['MULTIPLA_BEDS'], 'opts' => array( 'alloggio-multipla' ), 'cap' => 1 ),
			);
			foreach ( $checks as $key => $info ) {
				$missing = max( 0, $info['needed'] - $info['booked'] );
				if ( $missing <= 0 ) {
					continue;
				}
				$deficits[ $key ] = array(
					'label'   => $info['label'],
					'unit'    => $info['unit'],
					'booked'  => $info['booked'],
					'needed'  => $info['needed'],
					'missing' => $missing,
				);
				$pool = array();
				foreach ( $info['opts'] as $opt_code ) {
					$pool = array_merge( $pool, $snapshot['participants_by_opt'][ $opt_code ] ?? array() );
				}
				usort( $pool, static function ( $a, $b ) {
					$ua = '' === $a['room_code'] ? 0 : 1;
					$ub = '' === $b['room_code'] ? 0 : 1;
					if ( $ua !== $ub ) return $ua <=> $ub;
					return strcmp( (string) $b['created_at'], (string) $a['created_at'] );
				} );
				$excess_slots = max( 1, count( $pool ) - ( $info['booked'] * $info['cap'] ) );
				$deficits[$key]['people'] = max( $excess_slots, $missing );
            }
        }

        $s_rooms = $enforced ? (int) ( $qty['SINGOLA'] ?? 0 ) : null;
		$t_rooms = $enforced ? (int) ( $qty['TRIPLA'] ?? 0 ) : null;
		$m_beds  = $enforced ? (int) ( $qty['MULTIPLA_BEDS'] ?? 0 ) : null;
		$partial_matrimonials = array();
		$mat_participants = $snapshot['participants_by_opt']['alloggio-doppia-matrimoniale'] ?? array();
		$orders = array();
        foreach ( $mat_participants as $mp ) $orders[$mp['order_code']][] = $mp;
        foreach ( $orders as $order_code => $occupants ) {
            if ( count( $occupants ) % 2 ) {
                $partial_matrimonials[] = array(
                    'room_code' => count( $occupants ) === 1 ? $occupants[0]['room_code'] : '',
                    'order_code' => $order_code,
                    'name' => count( $occupants ) === 1 ? $occupants[0]['name'] : 'Verificare il gruppo',
                );
            }
        }
        $bookable = array();
        if ( $enforced ) {
            foreach ( (array) get_post_meta( $event_id, '_mi_options', true ) as $option ) {
                $code = $option['code'] ?? '';
                if ( ! isset( self::OPTION_TO_GROUP[$code] ) ) continue;
                // Separate requests may share a twin or triple, never a double bed.
                $people = (int) ( $committed[$code] ?? 0 );
                switch ( $code ) {
                    case 'alloggio-singola': $n = $s_rooms - $people; break;
                    case 'alloggio-multipla': $n = $m_beds - $people; break;
                    case 'alloggio-tripla': $n = $req['TRIPLA'] > $t_rooms ? 0 : 3 * $t_rooms - $people; break;
                    case 'alloggio-doppia-matrimoniale': $n = 2 * ( $dbl_booked - $req['DOPPIA'] ); break;
                    default: $n = $req['DOPPIA'] > $dbl_booked ? 0 : 2 * ( $dbl_booked - $req['DM'] ) - $people;
                }
                $bookable[] = array( 'label' => self::option_label( $code ), 'places' => max( 0, $n ) );
            }
        }
        return array(
			'config'           => $config,
			'bookable' => $bookable,
            'keys' => self::inventory_keys( $event_id ),
            'physical_doubles' => $snapshot['physical_doubles'],
			'required'         => $req,
			'groups'           => array(
				'SINGOLA'  => array(
					'rooms'      => $s_rooms,
					'beds'       => $s_rooms,
					'committed'  => (int) ( $committed['alloggio-singola'] ?? 0 ),
					'free_beds'  => $enforced ? max( 0, $s_rooms - (int) ( $committed['alloggio-singola'] ?? 0 ) ) : null,
					'unassigned' => (int) ( $unassigned['alloggio-singola'] ?? 0 ),
				),
				'DOPPIA'   => array(
					'rooms'      => $dbl_booked,
					'beds'       => $enforced ? $dbl_booked * 2 : null,
					'committed'  => $mat_people + $twin_people,
					'free_beds'  => $enforced ? max( 0, ( $dbl_booked * 2 ) - ( $mat_people + $twin_people ) ) : null,
					'unassigned' => (int) ( $unassigned['alloggio-doppia-matrimoniale'] ?? 0 ) + (int) ( $unassigned['alloggio-doppia-separati'] ?? 0 ),
				),
				'TRIPLA'   => array(
					'rooms'      => $t_rooms,
					'beds'       => $enforced ? $t_rooms * 3 : null,
					'committed'  => (int) ( $committed['alloggio-tripla'] ?? 0 ),
					'free_beds'  => $enforced ? max( 0, ( $t_rooms * 3 ) - (int) ( $committed['alloggio-tripla'] ?? 0 ) ) : null,
					'unassigned' => (int) ( $unassigned['alloggio-tripla'] ?? 0 ),
				),
				'MULTIPLA' => array(
					'rooms'      => null,
					'beds'       => $m_beds,
					'committed'  => (int) ( $committed['alloggio-multipla'] ?? 0 ),
					'free_beds'  => $enforced ? max( 0, $m_beds - (int) ( $committed['alloggio-multipla'] ?? 0 ) ) : null,
					'unassigned' => (int) ( $unassigned['alloggio-multipla'] ?? 0 ),
				),
			),
			'doubles'          => array(
				'matrimonial_people' => $mat_people,
				'matrimonial_rooms'  => (int) $req['DM'],
				'twin_people'        => $twin_people,
				'twin_rooms'         => (int) $req['DS'],
				'unconfigured_rooms' => $dbl_unconf,
				'total_booked'       => $dbl_booked,
				'deficit_rooms'      => $enforced ? max( 0, (int) $req['DOPPIA'] - $dbl_booked ) : 0,
			),
			'deficits'         => $deficits,
			'excess_people'    => $excess_people,
			'partial_matrimonials' => $partial_matrimonials,
		);
	}
}

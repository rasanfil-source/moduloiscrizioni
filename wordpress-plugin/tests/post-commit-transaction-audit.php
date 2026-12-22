<?php
/** Regression tests for transactional boundaries and post-commit fault isolation. */
if ( ! defined( 'ABSPATH' ) ) define( 'ABSPATH', __DIR__ . '/' );
if ( ! defined( 'ARRAY_A' ) ) define( 'ARRAY_A', 'ARRAY_A' );
if ( ! defined( 'MI_VERSION' ) ) define( 'MI_VERSION', 'test' );
if ( ! defined( 'DAY_IN_SECONDS' ) ) define( 'DAY_IN_SECONDS', 86400 );
if ( ! defined( 'HOUR_IN_SECONDS' ) ) define( 'HOUR_IN_SECONDS', 3600 );

class WP_Error {
	public $code;
	public $message;
	public $data;
	public function __construct( $code, $message = '', $data = null ) {
		$this->code = $code;
		$this->message = $message;
		$this->data = $data;
	}
	public function get_error_code() { return $this->code; }
	public function get_error_message() { return $this->message; }
	public function get_error_data() { return $this->data; }
}
function is_wp_error( $v ) { return $v instanceof WP_Error; }
function absint( $v ) { return abs( (int) $v ); }
function sanitize_key( $v ) { return strtolower( preg_replace( '/[^a-zA-Z0-9_-]/', '', (string) $v ) ); }
function sanitize_text_field( $v ) { return trim( (string) $v ); }
function sanitize_textarea_field( $v ) { return trim( (string) $v ); }
function sanitize_email( $v ) { return trim( (string) $v ); }
function is_email( $v ) { return false !== filter_var( (string) $v, FILTER_VALIDATE_EMAIL ); }
function wp_json_encode( $v ) { return json_encode( $v ); }
function wp_timezone() { return new DateTimeZone( 'Europe/Rome' ); }
function current_time( ...$args ) { return gmdate( 'Y-m-d H:i:s' ); }
function get_the_title( $id ) { return 'Evento Audit'; }
function esc_html( $v ) { return htmlspecialchars( (string) $v, ENT_QUOTES, 'UTF-8' ); }
function get_post_status( $id ) { return 'publish'; }
function get_post( $id ) { return (object) array( 'ID' => (int) $id, 'post_type' => 'event', 'post_status' => 'publish' ); }
function wp_list_pluck( $rows, $key ) { return array_column( $rows, $key ); }
function get_post_meta( $id, $key = '', ...$args ) {
	if ( '_mi_event_starts_at' === $key ) return '2030-01-10T10:00';
	if ( '_mi_payment_deadline_at' === $key ) return '2029-12-31T23:59';
	if ( '_mi_economic_mode' === $key ) return 'FULL_PAYMENT';
	if ( '_mi_waitlist_enabled' === $key ) return '0';
	return '';
}
function wp_next_scheduled( ...$args ) { return false; }
function wp_unschedule_event( ...$args ) { return true; }
function wp_schedule_single_event( ...$args ) {
	if ( ! empty( $GLOBALS['postcommit_fail_cron'] ) ) {
		throw new RuntimeException( 'Injected post-commit cron failure' );
	}
	return true;
}
function wp_cache_delete( $key, $group = '' ) { return true; }
function get_option( $key, $default = false ) { return $default; }
function get_transient( $key ) { return 0; }
function set_transient( ...$args ) { return true; }

require_once __DIR__ . '/../modulo-iscrizioni/includes/class-mi-field-schema.php';
class MI_Event_Post_Type { const EVENT_TYPE = 'event'; }
class MI_Portal {
	public static function participant_cancel_url( ...$args ) { return 'https://example.invalid/cancel'; }
	public static function status_url( ...$args ) { return 'https://example.invalid/status'; }
	public static function group_contact_revocation_url( ...$args ) { return 'https://example.invalid/revoke'; }
}
class MI_Modello_Email {
	const EMAIL_SEGRETERIA = 'segreteria@example.invalid';
	public static function crea_istantanea_annullamento_iscrizione_iscritto( ...$args ) { return array( 'attivo' => true, 'oggetto' => 'Annullata', 'testo' => 'Annullata' ); }
	public static function crea_istantanea_annullamento_partecipazione_iscritto( ...$args ) { return array( 'attivo' => true, 'oggetto' => 'Annullata', 'testo' => 'Annullata' ); }
	public static function crea_istantanea_annullamento_partecipazione_segreteria( ...$args ) { return array( 'attivo' => true, 'oggetto' => 'Annullata', 'testo' => 'Annullata' ); }
	public static function crea_istantanea_istituzionale( ...$args ) { return array( 'attivo' => true, 'oggetto' => 'Avviso', 'testo' => 'Avviso' ); }
}
class MI_Spedizione_Email {
	public static function stato_nuova_email( $v ) { return 'PENDING'; }
	public static function destinatario_evento( $id ) { return 'segreteria@example.invalid'; }
	public static function email_da_spedire( $v ) {
		if ( ! empty( $GLOBALS['postcommit_fail_email_check'] ) ) {
			throw new RuntimeException( 'Injected post-commit email_da_spedire failure' );
		}
		return 'PENDING' === $v;
	}
	public static function tenta_spedizione_immediata() {
		if ( ! empty( $GLOBALS['postcommit_fail_immediate_mail'] ) ) {
			throw new RuntimeException( 'Injected post-commit immediate mail failure' );
		}
	}
	public static function pianifica_spedizione() {
		if ( ! empty( $GLOBALS['postcommit_fail_mail_plan'] ) ) {
			throw new RuntimeException( 'Injected post-commit mail schedule failure' );
		}
	}
}
class MI_Sheet_Open {
	public static function enqueue( $event_id ) {
		if ( ! empty( $GLOBALS['postcommit_fail_sheet_open'] ) ) {
			throw new RuntimeException( 'Injected post-commit sheet_open failure' );
		}
	}
}
class MI_Travel {
	public static function local_timestamp( $s ) { return strtotime( (string) $s ); }
	public static function maintain_locked( $event_id ) { return true; }
	public static function maintain( $event_id ) {
		if ( ! empty( $GLOBALS['postcommit_fail_travel'] ) ) {
			throw new RuntimeException( 'Injected post-commit travel failure' );
		}
	}
}
class MI_Workspace_Client {
	public static function request( $action, $payload ) {
		if ( ! empty( $GLOBALS['postcommit_fail_workspace'] ) ) {
			throw new RuntimeException( 'Injected post-commit workspace failure' );
		}
		return array( 'sheet_id' => '12345678901234567890' );
	}
}

require_once __DIR__ . '/../modulo-iscrizioni/includes/class-mi-payment-people.php';
require_once __DIR__ . '/../modulo-iscrizioni/includes/class-mi-registration-service.php';
require_once __DIR__ . '/../modulo-iscrizioni/includes/class-mi-group-contacts.php';

class PostCommitMockDb {
	public $prefix = 'wp_';
	public $last_error = '';
	public $last_query = '';
	public $before_rollback_query = '';
	public $insert_id = 1;
	public $commits = 0;
	public $rollbacks = 0;
	public $post_commit_rollbacks = 0;
	public $in_tx = false;
	public $fail_pre_commit = false;
	public $registration;
	public $participants = array();
	public $items = array();
	public $payments = array();
	public $outbox = array();
	public $events = array();
	public $confirmed_count = 1;
	public $group_contacts = array( 10 => array( 'id' => 10, 'group_id' => 5 ) );

	public function reset( array $reg, array $parts, array $items ) {
		$this->last_error = '';
		$this->commits = 0;
		$this->rollbacks = 0;
		$this->post_commit_rollbacks = 0;
		$this->in_tx = false;
		$this->fail_pre_commit = false;
		$this->registration = $reg;
		$this->participants = $parts;
		$this->items = $items;
		$this->payments = array();
		$this->outbox = array();
		$this->events = array();
		$this->confirmed_count = count( $parts );
	}

	public function prepare( $query, ...$args ) {
		if ( 1 === count( $args ) && is_array( $args[0] ) ) $args = $args[0];
		foreach ( $args as $arg ) {
			$rep = is_int( $arg ) || is_float( $arg ) ? (string) $arg : "'" . addslashes( (string) $arg ) . "'";
			$query = preg_replace( '/%[dfs]/', $rep, $query, 1 );
		}
		return $query;
	}

	public function query( $sql ) {
		$trim = trim( $sql );
		if ( 'ROLLBACK' === $trim ) {
			$this->before_rollback_query = $this->last_query;
		}
		$this->last_query = $sql;
		if ( 'START TRANSACTION' === $trim ) {
			$this->in_tx = true;
			return true;
		}
		if ( 'COMMIT' === $trim ) {
			$this->in_tx = false;
			$this->commits++;
			return true;
		}
		if ( 'ROLLBACK' === $trim ) {
			if ( ! $this->in_tx && $this->commits > 0 ) {
				$this->post_commit_rollbacks++;
			}
			$this->in_tx = false;
			$this->rollbacks++;
			return true;
		}
		if ( false !== strpos( $sql, 'mi_event_counters' ) && false !== strpos( $sql, 'confirmed_count' ) ) {
			if ( $this->fail_pre_commit ) throw new RuntimeException( 'Injected pre-commit SQL failure' );
			if ( preg_match( '/confirmed_count\s*-\s*(\d+)/', $sql, $m ) ) {
				$this->confirmed_count -= (int) $m[1];
			}
			return 1;
		}
		if ( false !== strpos( $sql, 'mi_participants' ) && false !== strpos( $sql, "status='CANCELLED'" ) ) {
			foreach ( $this->participants as &$p ) {
				if ( 'ACTIVE' === $p['status'] ) {
					$p['status'] = 'CANCELLED';
					return 1;
				}
			}
			return 0;
		}
		if ( false !== strpos( $sql, 'mi_ticket_counters' ) && false !== strpos( $sql, 'confirmed_count' ) ) {
			return 1;
		}
		return 1;
	}

	public function get_var( $sql ) {
		$this->last_query = $sql;
		if ( false !== strpos( $sql, 'mi_registration_events' ) && false !== strpos( $sql, 'WAITLIST_ACCEPTED' ) ) return null;
		if ( false !== strpos( $sql, 'mi_group_contacts' ) ) {
			return isset( $this->group_contacts[10] ) ? 10 : null;
		}
		if ( false !== strpos( $sql, 'mi_group_contact_revocation_tokens' ) ) {
			return isset( $this->group_contacts[10] ) ? 10 : null;
		}
		if ( false !== strpos( $sql, 'MIN(id)' ) && false !== strpos( $sql, 'mi_participants' ) ) {
			return (int) ( $this->participants[0]['id'] ?? 0 );
		}
		if ( false !== strpos( $sql, 'COUNT(*)' ) && false !== strpos( $sql, 'mi_participants' ) && false !== strpos( $sql, 'id<>' ) ) {
			return 0;
		}
		if ( false !== strpos( $sql, 'COUNT(*)' ) && false !== strpos( $sql, 'mi_participants' ) ) {
			return count( array_filter( $this->participants, static function( $p ) { return 'ACTIVE' === $p['status']; } ) );
		}
		if ( false !== strpos( $sql, 'mi_registrations' ) && false !== strpos( $sql, 'event_id' ) ) {
			return (int) ( $this->registration['event_id'] ?? 91 );
		}
		if ( false !== strpos( $sql, 'mi_participants' ) && false !== strpos( $sql, 'r.event_id' ) ) {
			return (int) ( $this->registration['event_id'] ?? 91 );
		}
		return null;
	}

	public function get_row( $sql, $output = ARRAY_A ) {
		$this->last_query = $sql;
		if ( false !== strpos( $sql, 'FROM wp_mi_travel' ) ) return null;
		if ( false !== strpos( $sql, 'mi_registrations' ) ) return $this->registration;
		if ( false !== strpos( $sql, 'mi_participants' ) ) return $this->participants[0] ?? null;
		if ( false !== strpos( $sql, 'mi_event_counters' ) ) return array( 'event_id' => 91, 'confirmed_count' => $this->confirmed_count, 'waitlisted_count' => 0 );
		if ( false !== strpos( $sql, 'mi_ticket_counters' ) ) return array( 'event_id' => 91, 'ticket_type_code' => 'standard', 'confirmed_count' => $this->confirmed_count, 'waitlisted_count' => 0 );
		if ( false !== strpos( $sql, 'mi_group_contact_revocation_tokens' ) ) return array( 'group_id' => 5, 'contact_id' => 10 );
		return null;
	}

	public function get_results( $sql, $output = ARRAY_A ) {
		$this->last_query = $sql;
		if ( false !== strpos( $sql, 'GROUP BY ticket_type_code' ) ) {
			$active = array_filter( $this->participants, static function( $p ) { return 'ACTIVE' === $p['status']; } );
			return $active ? array( array( 'ticket_type_code' => 'standard', 'quantity' => count( $active ) ) ) : array();
		}
		if ( false !== strpos( $sql, 'mi_participants' ) && false !== strpos( $sql, "status='ACTIVE'" ) ) {
			return array_values( array_filter( $this->participants, static function( $p ) { return 'ACTIVE' === $p['status']; } ) );
		}
		if ( false !== strpos( $sql, 'mi_participants' ) ) return $this->participants;
		if ( false !== strpos( $sql, 'mi_registration_items' ) ) return $this->items;
		if ( false !== strpos( $sql, 'mi_payments' ) ) return $this->payments;
		return array();
	}

	public function update( $table, $data, $where, ...$args ) {
		$this->last_query = 'UPDATE ' . $table;
		if ( false !== strpos( $table, 'mi_registrations' ) ) {
			if ( isset( $where['status'] ) && $this->registration['status'] !== $where['status'] ) return 0;
			$this->registration = array_merge( $this->registration, $data );
			return 1;
		}
		if ( false !== strpos( $table, 'mi_participants' ) ) {
			foreach ( $this->participants as &$p ) {
				if ( (int) $p['id'] === (int) $where['id'] ) {
					$p = array_merge( $p, $data );
					return 1;
				}
			}
			return 0;
		}
		return 1;
	}

	public function insert( $table, $data, ...$args ) {
		$this->insert_id++;
		if ( false !== strpos( $table, 'mi_email_outbox' ) ) {
			$this->outbox[] = $data;
		} elseif ( false !== strpos( $table, 'mi_registration_events' ) ) {
			$this->events[] = $data;
		}
		return 1;
	}

	public function delete( $table, $where, ...$args ) {
		if ( false !== strpos( $table, 'mi_group_contacts' ) ) {
			unset( $this->group_contacts[ (int) ( $where['id'] ?? 0 ) ] );
			return 1;
		}
		return 1;
	}
}

$failures = 0;
function assert_true( $cond, $label, $extra = '' ) {
	global $failures;
	if ( $cond ) {
		echo "PASS: {$label}\n";
	} else {
		echo "FAIL: {$label}" . ( '' !== $extra ? " ({$extra})" : '' ) . "\n";
		$failures++;
	}
}

global $wpdb;
$wpdb = new PostCommitMockDb();

$base_reg = array(
	'id' => 101,
	'event_id' => 91,
	'order_code' => 'ORD-101',
	'status' => 'PENDING_PAYMENT',
	'buyer_first_name' => 'Mario',
	'buyer_last_name' => 'Rossi',
	'buyer_email' => 'mario@example.invalid',
	'total_qty' => 1,
	'economic_mode' => 'FULL_PAYMENT',
	'total_cents' => 10000,
	'initial_due_cents' => 10000,
	'balance_cents' => 0,
	'expires_at' => '2020-01-01 00:00:00',
	'payment_deadline_at' => '2020-01-01 00:00:00',
	'capacity_released_at' => null,
	'quote_adjustments_json' => '{}',
	'order_options_json' => '[]',
	'snapshot_json' => '{"event":{"payment_deadline_at":"2029-12-31T23:59","reservation_minutes":30}}',
	'workspace_status' => 'SYNCED',
	'workspace_revision' => 1,
);
$base_parts = array(
	array( 'id' => 201, 'registration_id' => 101, 'ticket_type_code' => 'standard', 'ticket_index' => 1, 'first_name' => 'Mario', 'last_name' => 'Rossi', 'extra_json' => '{}', 'options_json' => '[]', 'status' => 'ACTIVE', 'deposit_due_cents' => 10000 ),
);
$base_items = array(
	array( 'id' => 1, 'registration_id' => 101, 'ticket_type_code' => 'standard', 'ticket_type_name' => 'Standard', 'quantity' => 1, 'unit_price_cents' => 10000, 'options_json' => '[]' ),
);

$transition = new ReflectionMethod( MI_Registration_Service::class, 'transition_registration_status' );
$transition->setAccessible( true );

// 1. Pre-commit failure in transition_registration_status(EXPIRED) -> clean ROLLBACK
$wpdb->reset( $base_reg, $base_parts, $base_items );
$wpdb->fail_pre_commit = true;
$res = $transition->invoke( null, 101, 'EXPIRED', 'SYSTEM_CRON' );
assert_true( is_wp_error( $res ) && 'mi_status_transition_failed' === $res->get_error_code(), 'pre-commit expiry failure returns mi_status_transition_failed', json_encode( $res ) );
assert_true( 0 === $wpdb->commits && 1 === $wpdb->rollbacks && 0 === $wpdb->post_commit_rollbacks, 'pre-commit expiry failure rolls back cleanly without commit' );

// 2. Post-commit failure in expire_unpaid_participants_locked() (via MI_Sheet_Open throwing) -> COMMIT preserved, NO post-commit ROLLBACK, returns EXPIRED, idempotent retry
$wpdb->reset( $base_reg, $base_parts, $base_items );
$GLOBALS['postcommit_fail_sheet_open'] = true;
$GLOBALS['postcommit_fail_immediate_mail'] = true;
$res = $transition->invoke( null, 101, 'EXPIRED', 'SYSTEM_CRON' );
assert_true( 'EXPIRED' === $res, 'post-commit failure in expire_unpaid_participants_locked preserves EXPIRED return instead of mi_status_transition_failed', json_encode( $res ) );
assert_true( 1 === $wpdb->commits && 0 === $wpdb->rollbacks && 0 === $wpdb->post_commit_rollbacks, 'post-commit expiry failure does not attempt ROLLBACK after COMMIT' );
assert_true( 'EXPIRED' === $wpdb->registration['status'] && 0 === $wpdb->confirmed_count, 'DB state is committed as EXPIRED with counter decremented' );
$retry = $transition->invoke( null, 101, 'EXPIRED', 'SYSTEM_CRON' );
assert_true( 'EXPIRED' === $retry && 0 === $wpdb->confirmed_count && count( $wpdb->outbox ) === 2, 'subsequent retry on EXPIRED registration is idempotent (no double decrement or duplicate outbox)' );
$GLOBALS['postcommit_fail_sheet_open'] = false;
$GLOBALS['postcommit_fail_immediate_mail'] = false;

// 3. Post-commit failure in transition_registration_status(CANCELLED) -> COMMIT preserved, NO post-commit ROLLBACK, returns CANCELLED
$wpdb->reset( $base_reg, $base_parts, $base_items );
$GLOBALS['postcommit_fail_travel'] = true;
$GLOBALS['postcommit_fail_sheet_open'] = true;
$GLOBALS['postcommit_fail_immediate_mail'] = true;
$res = MI_Registration_Service::cancel_registration( 101, 'ADMIN', true, true );
assert_true( 'CANCELLED' === $res, 'post-commit failure in cancel_registration preserves CANCELLED return' );
assert_true( 1 === $wpdb->commits && 0 === $wpdb->rollbacks && 0 === $wpdb->post_commit_rollbacks, 'post-commit cancel failure does not attempt ROLLBACK after COMMIT' );
assert_true( 'CANCELLED' === $wpdb->registration['status'] && 0 === $wpdb->confirmed_count, 'DB state is committed as CANCELLED' );
$GLOBALS['postcommit_fail_travel'] = false;
$GLOBALS['postcommit_fail_sheet_open'] = false;
$GLOBALS['postcommit_fail_immediate_mail'] = false;

// 4. Post-commit failure in cancel_participant() (via email_da_spedire throwing) -> COMMIT preserved, NO post-commit ROLLBACK, returns CANCELLED
$wpdb->reset( $base_reg, $base_parts, $base_items );
$GLOBALS['postcommit_fail_email_check'] = true;
$res = MI_Registration_Service::cancel_participant( 201, 'ADMIN' );
assert_true( 'CANCELLED' === $res, 'post-commit failure in cancel_participant preserves CANCELLED return', json_encode( $res ) );
assert_true( 1 === $wpdb->commits && 0 === $wpdb->rollbacks && 0 === $wpdb->post_commit_rollbacks, 'post-commit cancel_participant failure does not attempt ROLLBACK after COMMIT', 'c=' . $wpdb->commits . ' r=' . $wpdb->rollbacks . ' before_rb=' . $wpdb->before_rollback_query );
$GLOBALS['postcommit_fail_email_check'] = false;

// 5. Post-commit failure in respond_waitlist_offer(DECLINE) -> COMMIT preserved, NO post-commit ROLLBACK, returns DECLINED
$tok = str_repeat( 'b', 64 );
$offer_reg = array_merge( $base_reg, array( 'status' => 'WAITLIST_OFFERED', 'waitlist_offer_token_hash' => hash( 'sha256', $tok ), 'waitlist_offer_expires_at' => '2030-01-01 00:00:00' ) );
$wpdb->reset( $offer_reg, $base_parts, $base_items );
$GLOBALS['postcommit_fail_immediate_mail'] = true;
$res = MI_Registration_Service::respond_waitlist_offer( 101, $tok, 'DECLINE' );
assert_true( 'DECLINED' === $res, 'post-commit failure in respond_waitlist_offer preserves DECLINED return', json_encode( $res ) );
assert_true( 1 === $wpdb->commits && 0 === $wpdb->rollbacks && 0 === $wpdb->post_commit_rollbacks, 'post-commit waitlist decline failure does not attempt ROLLBACK after COMMIT', 'c=' . $wpdb->commits . ' r=' . $wpdb->rollbacks . ' before_rb=' . $wpdb->before_rollback_query );
$GLOBALS['postcommit_fail_immediate_mail'] = false;

// 6. Post-commit failure in MI_Group_Contacts::revoke_by_token() -> COMMIT preserved, NO post-commit ROLLBACK
$wpdb->reset( $base_reg, $base_parts, $base_items );
$GLOBALS['postcommit_fail_workspace'] = true;
$res = MI_Group_Contacts::revoke_by_token( str_repeat( 'a', 64 ) );
assert_true( is_array( $res ) && 'revoked' === ( $res['status'] ?? '' ) && false === ( $res['sheet_synced'] ?? true ), 'post-commit failure in MI_Group_Contacts::revoke_by_token returns revoked with sheet_synced=false' );
assert_true( 1 === $wpdb->commits && 0 === $wpdb->rollbacks && 0 === $wpdb->post_commit_rollbacks, 'post-commit group revoke failure does not attempt ROLLBACK after COMMIT' );
$GLOBALS['postcommit_fail_workspace'] = false;

exit( $failures ? 1 : 0 );

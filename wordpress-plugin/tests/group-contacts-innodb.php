<?php
require __DIR__ . '/innodb-fixture.php';
function is_email( $value ) { return false !== filter_var( (string) $value, FILTER_VALIDATE_EMAIL ); }
function sanitize_email( $value ) { return filter_var( (string) $value, FILTER_SANITIZE_EMAIL ); }
function get_the_title( $id ) { return 'Gruppo sintetico ' . (int) $id; }
class MI_Field_Schema {
	static function normalize_phone( $value ) {
		$value = trim( (string) $value );
		$digits = preg_replace( '/\D+/', '', $value );
		if ( '+' !== substr( $value, 0, 1 ) && preg_match( '/^3\d{9}$/', $digits ) ) return '+39 ' . substr( $digits, 0, 3 ) . ' ' . substr( $digits, 3 );
		return $value;
	}
}
require __DIR__ . '/../modulo-iscrizioni/includes/class-mi-group-contacts.php';

function gc_check( $ok, $message ) { if ( ! $ok ) throw new RuntimeException( $message ); }
if ( ! function_exists( 'pcntl_fork' ) ) throw new RuntimeException( 'pcntl is required for the concurrent consent test.' );
$prefix = 'gc_test_' . bin2hex( random_bytes( 4 ) ) . '_';
$wpdb = new DatabaseAdapter();
$wpdb->db->select_db( 'mi_ledger_test' );
$wpdb->prefix = $prefix;
$group_table = $prefix . 'mi_contact_groups';
$contact_table = $prefix . 'mi_group_contacts';
$token_table = $prefix . 'mi_group_contact_revocation_tokens';
$wpdb->query( "CREATE TABLE {$group_table} (group_id bigint unsigned NOT NULL,revision bigint unsigned NOT NULL DEFAULT 0,synced bigint unsigned NOT NULL DEFAULT 0,sheet_id varchar(120) NOT NULL DEFAULT '',PRIMARY KEY (group_id)) ENGINE=InnoDB" );
$wpdb->query( "CREATE TABLE {$contact_table} (id bigint unsigned NOT NULL AUTO_INCREMENT,group_id bigint unsigned NOT NULL,identity_hash char(64) NOT NULL,name varchar(255) NOT NULL,email varchar(254) NOT NULL,phone varchar(64) NOT NULL,event_title text NOT NULL,accepted_at datetime NOT NULL,PRIMARY KEY (id),UNIQUE KEY group_identity (group_id,identity_hash),KEY group_phone (group_id,phone)) ENGINE=InnoDB" );
$wpdb->query( "CREATE TABLE {$token_table} (token_hash char(64) NOT NULL,group_id bigint unsigned NOT NULL,contact_id bigint unsigned NOT NULL,created_at datetime NOT NULL,PRIMARY KEY (token_hash),KEY contact (group_id,contact_id)) ENGINE=InnoDB" );
$wpdb->db->close();

$children = array();
for ( $worker = 0; $worker < 3; $worker++ ) {
	$pid = pcntl_fork();
	if ( -1 === $pid ) throw new RuntimeException( 'Could not fork consent worker.' );
	if ( 0 === $pid ) {
		try {
			$wpdb = new DatabaseAdapter();
			$wpdb->db->select_db( 'mi_ledger_test' );
			$wpdb->prefix = $prefix;
			if ( false === $wpdb->query( 'START TRANSACTION' ) ) throw new RuntimeException( $wpdb->last_error );
			MI_Group_Contacts::record( 501, array( 'first_name' => 'Persona', 'last_name' => 'Condivisa ' . $worker, 'email' => 'persona' . $worker . '@example.invalid', 'phone' => '+39 333 1234567' ), 'Evento concorrente', gmdate( 'Y-m-d H:i:s' ) );
			if ( false === $wpdb->query( 'COMMIT' ) ) throw new RuntimeException( $wpdb->last_error );
			exit( 0 );
		} catch ( Throwable $error ) {
			fwrite( STDERR, $error->getMessage() . ' MySQL: ' . $wpdb->last_error . "\n" );
			exit( 2 );
		}
	}
	$children[] = $pid;
}
foreach ( $children as $pid ) {
	pcntl_waitpid( $pid, $status );
	gc_check( pcntl_wifexited( $status ) && 0 === pcntl_wexitstatus( $status ), 'Concurrent first consent failed or deadlocked.' );
}

$wpdb = new DatabaseAdapter();
$wpdb->db->select_db( 'mi_ledger_test' );
$wpdb->prefix = $prefix;
gc_check( 3 === (int) $wpdb->get_var( "SELECT revision FROM {$group_table} WHERE group_id=501" ), 'Revision must increment exactly once per concurrent contact.' );
gc_check( 3 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$contact_table} WHERE group_id=501" ), 'Distinct emails sharing one phone must remain separate contacts.' );
MI_Group_Contacts::record( 501, array( 'first_name' => 'Persona', 'last_name' => 'Aggiornata', 'email' => 'persona0@example.invalid', 'phone' => '+39 333 1234567' ), 'Secondo evento', gmdate( 'Y-m-d H:i:s' ) );
gc_check( 3 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$contact_table} WHERE group_id=501" ), 'Repeated signup with the same email created a duplicate contact.' );

$children = array();
for ( $worker = 0; $worker < 3; $worker++ ) {
	$pid = pcntl_fork();
	if ( -1 === $pid ) throw new RuntimeException( 'Could not fork duplicate consent worker.' );
	if ( 0 === $pid ) {
		try {
			$wpdb = new DatabaseAdapter();
			$wpdb->db->select_db( 'mi_ledger_test' );
			$wpdb->prefix = $prefix;
			if ( false === $wpdb->query( 'START TRANSACTION' ) ) throw new RuntimeException( $wpdb->last_error );
			MI_Group_Contacts::record( 506, array( 'first_name' => 'Persona', 'last_name' => 'Unica', 'email' => 'unica@example.invalid', 'phone' => '+39 333 7654321' ), 'Evento concorrente', gmdate( 'Y-m-d H:i:s' ) );
			$visible = $wpdb->get_results( "SELECT group_id,id,identity_hash,email FROM {$contact_table} WHERE email='unica@example.invalid' ORDER BY id", ARRAY_A );
			$revision = $wpdb->get_var( "SELECT revision FROM {$group_table} WHERE group_id=506" );
			fwrite( STDERR, 'Worker ' . $worker . ' sees revision=' . $revision . ' contacts=' . json_encode( $visible ) . "\n" );
			if ( false === $wpdb->query( 'COMMIT' ) ) throw new RuntimeException( $wpdb->last_error );
			exit( 0 );
		} catch ( Throwable $error ) {
			fwrite( STDERR, $error->getMessage() . ' MySQL: ' . $wpdb->last_error . "\n" );
			exit( 2 );
		}
	}
	$children[] = $pid;
}
foreach ( $children as $pid ) {
	pcntl_waitpid( $pid, $status );
	gc_check( pcntl_wifexited( $status ) && 0 === pcntl_wexitstatus( $status ), 'Concurrent duplicate consent failed or deadlocked.' );
}
$duplicate_count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$contact_table} WHERE group_id=506" );
if ( 1 !== $duplicate_count ) {
	$duplicate_rows = $wpdb->get_results( "SELECT id,identity_hash,email,phone FROM {$contact_table} WHERE group_id=506 ORDER BY id", ARRAY_A );
	$group_state = $wpdb->get_results( "SELECT group_id,revision FROM {$group_table} WHERE group_id=506", ARRAY_A );
	$any_matching = $wpdb->get_results( "SELECT group_id,id,identity_hash,email FROM {$contact_table} WHERE email='unica@example.invalid' ORDER BY id", ARRAY_A );
	throw new RuntimeException( 'Concurrent signups with one email created ' . $duplicate_count . ' group contacts in group 506: ' . json_encode( array( 'state' => $group_state, 'group_contacts' => $duplicate_rows, 'email_contacts' => $any_matching ) ) );
}
gc_check( 3 === (int) $wpdb->get_var( "SELECT revision FROM {$group_table} WHERE group_id=506" ), 'Concurrent duplicate signups did not increment the group revision.' );

MI_Group_Contacts::record( 502, array( 'first_name' => 'Mario', 'last_name' => 'Rossi', 'email' => 'mario@example.invalid', 'phone' => '+39 333 0000000' ), 'Evento', gmdate( 'Y-m-d H:i:s' ) );
MI_Group_Contacts::record( 502, array( 'first_name' => 'Lucia', 'last_name' => 'Rossi', 'email' => 'lucia@example.invalid', 'phone' => '+39 333 0000000' ), 'Evento', gmdate( 'Y-m-d H:i:s' ) );
MI_Group_Contacts::record( 502, array( 'first_name' => 'Altro', 'last_name' => 'Rossi', 'email' => '', 'phone' => '+39 333 0000000' ), 'Evento', gmdate( 'Y-m-d H:i:s' ) );
gc_check( 2 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$contact_table} WHERE group_id=502" ), 'Shared phone caused an ambiguous third contact.' );

MI_Group_Contacts::record( 503, array( 'first_name' => 'Mario', 'last_name' => 'Rossi', 'email' => 'mario503@example.invalid', 'phone' => '+39 333 0000001' ), 'Evento', gmdate( 'Y-m-d H:i:s' ) );
MI_Group_Contacts::record( 503, array( 'first_name' => 'Lucia', 'last_name' => 'Rossi', 'email' => '', 'phone' => '+39 333 0000001' ), 'Evento', gmdate( 'Y-m-d H:i:s' ) );
$name = $wpdb->get_var( "SELECT name FROM {$contact_table} WHERE group_id=503" );
gc_check( 'Mario Rossi' === $name, 'Phone-only consent overwrote the name for an email identity.' );

MI_Group_Contacts::record( 504, array( 'first_name' => 'Persona', 'last_name' => 'Prova', 'email' => '', 'phone' => '+39 333 0000002' ), 'Evento', gmdate( 'Y-m-d H:i:s' ) );
MI_Group_Contacts::record( 504, array( 'first_name' => 'Persona', 'last_name' => 'Prova', 'email' => 'persona504@example.invalid', 'phone' => '+39 333 0000002' ), 'Evento', gmdate( 'Y-m-d H:i:s' ) );
gc_check( 1 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$contact_table} WHERE group_id=504" ), 'Email was not merged into the unique phone-only identity.' );

MI_Group_Contacts::record( 507, array( 'first_name' => 'Persona', 'last_name' => 'Stale', 'email' => 'stale@example.invalid', 'phone' => '+39 333 0000004' ), 'Evento', gmdate( 'Y-m-d H:i:s' ) );
$wpdb->query( "UPDATE {$group_table} SET synced=revision WHERE group_id=507" );
$wpdb->query( "DELETE FROM {$contact_table} WHERE group_id=507" );
gc_check( true === MI_Group_Contacts::purge_group( 507, false ), 'Deleting an empty contact group did not preserve its projection tombstone.' );
gc_check( 2 === (int) $wpdb->get_var( "SELECT revision FROM {$group_table} WHERE group_id=507" ), 'Deleting an empty contact group did not advance its sheet revision.' );

try {
	MI_Group_Contacts::record( 505, array( 'first_name' => 'Persona', 'last_name' => 'Errata', 'email' => 'persona errata@example.invalid', 'phone' => '+39 333 0000003' ), 'Evento', gmdate( 'Y-m-d H:i:s' ) );
	throw new RuntimeException( 'Malformed email was stored in the group contacts table.' );
} catch ( RuntimeException $error ) {
	gc_check( 'Indirizzo email del consenso non valido.' === $error->getMessage(), 'Malformed consent email was not rejected explicitly.' );
}

$wpdb->query( "DROP TABLE {$token_table}" );
$wpdb->query( "DROP TABLE {$contact_table}" );
$wpdb->query( "DROP TABLE {$group_table}" );
echo "PASS InnoDB: concurrent first consents, group revisions, email/phone deduplication and validated identities.\n";

<?php
// Regressione permanente per il rilievo 04: risposte di sincronizzazione contatti fuori ordine,
// modifiche durante l'invio e recupero delle revisioni pendenti.
define( 'ABSPATH', __DIR__ . '/../modulo-iscrizioni/' );
if ( ! defined( 'ARRAY_A' ) ) define( 'ARRAY_A', 'ARRAY_A' );

function absint( $value ) { return abs( (int) $value ); }
function is_wp_error( $value ) { return false; }

class MI_Workspace_Client {
	public static $handler;
	public static function request( $action, array $payload ) {
		return ( self::$handler )( $action, $payload );
	}
}

class MI_Group_Contacts_Test_DB {
	public $prefix = 'wp_';
	public $last_error = '';
	public $rows = array();

	public function prepare( $sql, ...$args ) {
		$i = 0;
		return preg_replace_callback( '/%[ds]/', static function ( $m ) use ( &$i, $args ) {
			$v = $args[ $i++ ];
			return '%d' === $m[0] ? (string) (int) $v : "'" . addslashes( (string) $v ) . "'";
		}, $sql );
	}

	public function get_row( $sql, $mode = ARRAY_A ) {
		$this->last_error = '';
		if ( preg_match( '/group_id=(\d+)/', $sql, $m ) ) {
			$id = (int) $m[1];
			return isset( $this->rows[ $id ] ) ? $this->rows[ $id ] : null;
		}
		return null;
	}

	public function get_results( $sql, $mode = ARRAY_A ) {
		$this->last_error = '';
		$out = array();
		foreach ( $this->rows as $row ) {
			if ( false === strpos( $sql, 'synced<revision' ) || (int) $row['synced'] < (int) $row['revision'] ) {
				$out[] = $row;
			}
		}
		return $out;
	}

	public function query( $sql ) {
		$this->last_error = '';
		if ( preg_match( "/UPDATE\s+\S+\s+SET\s+synced=GREATEST\(synced,(\d+)\),sheet_id='([^']*)'\s+WHERE\s+group_id=(\d+)\s+AND\s+synced<=(\d+)/", $sql, $m ) ) {
			$new_synced = (int) $m[1];
			$sheet_id   = stripslashes( $m[2] );
			$group_id   = (int) $m[3];
			$guard      = (int) $m[4];
			if ( ! isset( $this->rows[ $group_id ] ) ) return 0;
			if ( (int) $this->rows[ $group_id ]['synced'] > $guard ) return 0;
			$this->rows[ $group_id ]['synced']   = max( (int) $this->rows[ $group_id ]['synced'], $new_synced );
			$this->rows[ $group_id ]['sheet_id'] = $sheet_id;
			return 1;
		}
		throw new RuntimeException( 'Query non supportata nel doppio DB: ' . $sql );
	}
}

require_once ABSPATH . 'includes/class-mi-group-contacts.php';

$failed = 0;
function check_contacts( $label, $expected, $actual ) {
	global $failed;
	if ( $expected === $actual ) {
		echo "OK $label\n";
		return;
	}
	echo "FAIL $label\n  expected: " . json_encode( $expected ) . "\n  actual:   " . json_encode( $actual ) . "\n";
	$failed++;
}

$sheet1 = 'SHEET_0000000000000001';
$sheet2 = 'SHEET_0000000000000002';

// 1. Modifica durante invio + recupero revisione pendente.
$wpdb = new MI_Group_Contacts_Test_DB();
$wpdb->rows[7] = array( 'group_id' => 7, 'revision' => 1, 'synced' => 0, 'sheet_id' => '' );
MI_Workspace_Client::$handler = static function ( $action, array $payload ) use ( &$wpdb, $sheet1 ) {
	$wpdb->rows[7]['revision'] = 2; // nuova modifica mentre la rev 1 è in volo
	return array( 'sheet_id' => $sheet1 );
};
$ok1 = MI_Group_Contacts::sync_group( 7 );
check_contacts( 'modifica durante invio lascia revisione pendente', false, $ok1 );
check_contacts( 'stato dopo modifica durante invio', array( 'group_id' => 7, 'revision' => 2, 'synced' => 1, 'sheet_id' => $sheet1 ), $wpdb->rows[7] );

// Recupero tramite sync()
MI_Workspace_Client::$handler = static function ( $action, array $payload ) use ( $sheet2 ) {
	return array( 'sheet_id' => $sheet2 );
};
MI_Group_Contacts::sync();
check_contacts( 'recupero sincronizza revisione 2', array( 'group_id' => 7, 'revision' => 2, 'synced' => 2, 'sheet_id' => $sheet2 ), $wpdb->rows[7] );

// 2. Risposta fuori ordine (rev 2 arriva prima, poi rev 1 tardiva).
$wpdb = new MI_Group_Contacts_Test_DB();
$wpdb->rows[8] = array( 'group_id' => 8, 'revision' => 1, 'synced' => 0, 'sheet_id' => '' );
MI_Workspace_Client::$handler = static function ( $action, array $payload ) use ( &$wpdb, $sheet1, $sheet2 ) {
	if ( 1 === (int) $payload['revision'] ) {
		// Simula la rev 2 completata da un worker concorrente prima che torni la risposta di rev 1.
		$wpdb->rows[8]['revision'] = 2;
		$wpdb->rows[8]['synced']   = 2;
		$wpdb->rows[8]['sheet_id'] = $sheet2;
		return array( 'sheet_id' => $sheet1 );
	}
	return array( 'sheet_id' => $sheet2 );
};
$ok_late = MI_Group_Contacts::sync_group( 8 );
check_contacts( 'risposta tardiva non sovrascrive sheet_id della revisione 2', $sheet2, $wpdb->rows[8]['sheet_id'] );
check_contacts( 'risposta tardiva conserva synced=2', 2, $wpdb->rows[8]['synced'] );
check_contacts( 'risposta tardiva ritorna stato aggiornato', true, $ok_late );

// 3. Riparazione sheet_id mancante a revisione già allineata.
$wpdb = new MI_Group_Contacts_Test_DB();
$wpdb->rows[9] = array( 'group_id' => 9, 'revision' => 1, 'synced' => 1, 'sheet_id' => '' );
MI_Workspace_Client::$handler = static function () use ( $sheet1 ) {
	return array( 'sheet_id' => $sheet1 );
};
$ok_repair = MI_Group_Contacts::sync_group( 9 );
check_contacts( 'riparazione sheet_id mancante riesce', true, $ok_repair );
check_contacts( 'riparazione sheet_id mancante salva ID', $sheet1, $wpdb->rows[9]['sheet_id'] );

exit( $failed > 0 ? 1 : 0 );

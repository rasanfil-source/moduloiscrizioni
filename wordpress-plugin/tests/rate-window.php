<?php
define( 'ABSPATH', __DIR__ );

$GLOBALS['rate_window_use_cache'] = false;
$GLOBALS['rate_window_cache'] = array();

function absint( $value ) { return abs( (int) $value ); }
function wp_using_ext_object_cache() { return $GLOBALS['rate_window_use_cache']; }
function wp_json_encode( $value ) { return json_encode( $value ); }
function wp_cache_get( $key, $group = '', $force = false ) { return $GLOBALS['rate_window_cache'][$group][$key] ?? false; }
function wp_cache_set( $key, $value, $group = '', $expire = 0 ) { $GLOBALS['rate_window_cache'][$group][$key] = $value; return true; }

class RateWindowDatabase {
	public $before_lock;
	public $options = 'wp_options';
	public $last_error = '';
	public $rows = array();

	public function prepare( $query, ...$args ) { return array( $query, $args ); }
	public function get_var( $prepared ) {
		list( $query, $args ) = $prepared;
		if ( false !== strpos( $query, 'GET_LOCK' ) && $this->before_lock ) {
			$callback = $this->before_lock;
			$this->before_lock = null;
			$callback();
		}
		if ( false !== strpos( $query, 'GET_LOCK' ) || false !== strpos( $query, 'RELEASE_LOCK' ) ) return 1;
		if ( false !== strpos( $query, 'SELECT option_value' ) ) return $this->rows[$args[0]] ?? null;
		throw new RuntimeException( 'Query di lettura non prevista.' );
	}
	public function query( $prepared ) {
		list( $query, $args ) = $prepared;
		if ( false !== strpos( $query, 'INSERT INTO wp_options' ) ) {
			$this->rows[$args[0]] = $args[1];
			if ( isset( $args[2], $args[3] ) ) $this->rows[$args[2]] = $args[3];
			return 1;
		}
		throw new RuntimeException( 'Query di scrittura non prevista.' );
	}
}

require __DIR__ . '/../modulo-iscrizioni/includes/class-mi-rate-window.php';

function assert_rate_window( $condition, $message ) {
	if ( ! $condition ) throw new RuntimeException( $message );
}

$wpdb = new RateWindowDatabase();
$start = 2000000000000;
assert_rate_window( MI_Rate_Window::consume( 'public-balance', 300, 3, $start ), 'Prima richiesta ammessa.' );
assert_rate_window( MI_Rate_Window::consume( 'public-balance', 300, 3, $start + 1 ), 'Seconda richiesta ammessa.' );
assert_rate_window( MI_Rate_Window::consume( 'public-balance', 300, 3, $start + 2 ), 'Terza richiesta ammessa.' );
assert_rate_window( ! MI_Rate_Window::consume( 'public-balance', 300, 3, $start + 3 ), 'Il limite mobile è superabile.' );

assert_rate_window( MI_Rate_Window::consume( 'window-edge', 60, 1, $start ), 'Prima richiesta al bordo ammessa.' );
assert_rate_window( ! MI_Rate_Window::consume( 'window-edge', 60, 1, $start + 59999 ), 'La finestra mobile ammette una raffica anticipata.' );
assert_rate_window( MI_Rate_Window::consume( 'window-edge', 60, 1, $start + 60000 ), 'La richiesta scaduta non viene conteggiata.' );

$GLOBALS['rate_window_use_cache'] = true;
assert_rate_window( MI_Rate_Window::consume( 'cached', 300, 2, $start ), 'Prima richiesta cache ammessa.' );
assert_rate_window( MI_Rate_Window::consume( 'cached', 300, 2, $start + 1 ), 'Seconda richiesta cache ammessa.' );
assert_rate_window( ! MI_Rate_Window::consume( 'cached', 300, 2, $start + 2 ), 'Il percorso cache non applica il limite.' );

$repository_source = file_get_contents( __DIR__ . '/../modulo-iscrizioni/includes/class-mi-registration-repository.php' );
$travel_source = file_get_contents( __DIR__ . '/../modulo-iscrizioni/includes/class-mi-travel.php' );
assert_rate_window( false !== strpos( $repository_source, "SELECT GET_LOCK(%s, 5)" ), 'Le richieste di iscrizione devono attendere il lock rate limit fino a cinque secondi.' );
assert_rate_window( false !== strpos( $travel_source, 'self::repository()->acquire( $lock )' ) && false !== strpos( $travel_source, 'self::repository()->release( $lock )' ), 'Disponibilità: acquisizione e rilascio del lock.' );
$travel_repository = file_get_contents( __DIR__ . '/../modulo-iscrizioni/includes/class-mi-travel-repository.php' );
assert_rate_window( false !== strpos( $travel_repository, "SELECT GET_LOCK(%s, 5)" ), 'Le richieste disponibilità devono attendere il lock rate limit fino a cinque secondi.' );

// A starts first, but B acquires the same lock and commits before A enters.
foreach ( array( false, true ) as $use_cache ) {
	$GLOBALS['rate_window_use_cache'] = $use_cache;
	$base = $use_cache ? 'inversion-cache' : 'inversion-db';
	$wpdb->before_lock = static function () use ( $base ) {
		usleep( 20000 );
		assert_rate_window( MI_Rate_Window::consume( $base, 60, 1 ), 'B deve entrare per prima.' );
	};
	assert_rate_window( ! MI_Rate_Window::consume( $base, 60, 1 ), 'A ha perso la registrazione di B: ' . $base );
}
echo "PASS: soglie mobili, bordo temporale, inversione, archivio opzioni e cache esterna.\n";

<?php
defined( 'ABSPATH' ) || exit;

/** Inspect only the actual writer socket. No reconnect/replay during a probe. */
final class MI_Transaction {
	private $socket;
	private $id;
	private $marker;
	private $report_mode;
	private $writer_filter;

	/**
	 * wpdb retries a failed statement on error 2006, including INSERT and
	 * UPDATE. Raise the driver exception before that retry can run on a new
	 * autocommit socket. Keep the driver's prior flags outside our scope.
	 */
	private function pin_writer() {
		if ( ! ( $this->socket instanceof mysqli ) || null !== $this->report_mode ) return;
		$socket = $this->socket;
		$id = $this->id;
		$this->report_mode = ( new mysqli_driver() )->report_mode;
		$strict = $this->report_mode | MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT;
		$this->writer_filter = static function ( $sql ) use ( $socket, $id, $strict ) {
			global $wpdb;
			if ( $wpdb->dbh !== $socket || $socket->thread_id !== $id ) throw new RuntimeException( 'session' );
			mysqli_report( $strict );
			return $sql;
		};
		mysqli_report( $strict );
		add_filter( 'query', $this->writer_filter, PHP_INT_MAX - 1 );
	}

	private function unpin_writer() {
		if ( null === $this->report_mode ) return;
		mysqli_report( $this->report_mode );
		$this->report_mode = null;
		remove_filter( 'query', $this->writer_filter, PHP_INT_MAX - 1 );
		$this->writer_filter = null;
	}

	public function __destruct() {
		$this->unpin_writer();
	}

	public function __construct() {
		global $wpdb;
		$this->socket = $wpdb->dbh;
		if ( ! is_object( $this->socket ) ) throw new RuntimeException( 'session' );
		$this->id = $this->socket->thread_id;
		$this->identity();
	}

	private function identity() {
		global $wpdb;
		if ( ! $this->id || $wpdb->dbh !== $this->socket || $this->socket->thread_id !== $this->id ) {
			throw new RuntimeException( 'session' );
		}
	}

	private function session() {
		$this->identity();
		$result = $this->socket->query( 'SELECT CONNECTION_ID(), @@session.autocommit, @@session.completion_type' );
		if ( ! $result ) throw new RuntimeException( 'session' );
		$row = $result->fetch_row();
		$result->free();
		$this->identity();
		if ( ! $row || (string) $this->id !== (string) $row[0] || '1' !== (string) $row[1]
			|| ! in_array( (string) $row[2], array( '0', 'NO_CHAIN' ), true ) ) throw new RuntimeException( 'session' );
	}

	public function active() {
		try {
			return $this->probe();
		} catch ( Throwable $e ) {
			throw new RuntimeException( 'session', 0, $e );
		}
	}

	private function probe() {
		$this->session();
		$db = $this->socket;
		if ( false !== stripos( $db->server_info, 'MariaDB' ) ) {
			$r = $db->query( 'SELECT @@session.in_transaction' );
			if ( ! $r ) throw new RuntimeException( 'session' );
			$row = $r->fetch_row();
			$r->free();
			$this->identity();
			if ( ! $row || ! in_array( (string) $row[0], array( '0', '1' ), true ) ) throw new RuntimeException( 'session' );
			return '1' === (string) $row[0];
		}

		// In autocommit MySQL accepts SAVEPOINT but retains it only inside a transaction.
		// Only the matching ER_SP_DOES_NOT_EXIST on this fresh marker is expected.
		$name = 'mi_probe_' . bin2hex( random_bytes( 16 ) );
		if ( true !== $db->query( "SAVEPOINT $name" ) ) throw new RuntimeException( 'session' );
		try {
			$ok = @$db->query( "RELEASE SAVEPOINT $name" );
		} catch ( mysqli_sql_exception $e ) {
			if ( 1305 !== $e->getCode() ) throw $e;
			$ok = false;
		}
		if ( true === $ok ) {
			$this->identity();
			return true;
		}
		if ( false !== $ok || 1305 !== $db->errno || '42000' !== $db->sqlstate || false === strpos( $db->error, $name ) ) {
			throw new RuntimeException( 'session' );
		}
		$this->session();
		return false;
	}

	// A fresh probe only checks the current state. This marker belongs to
	// the transaction we started, and disappears on COMMIT or ROLLBACK.
	private function renew() {
		$this->identity();
		if ( ! $this->marker ) throw new RuntimeException( 'session' );
		try {
			if ( true !== @$this->socket->query( 'RELEASE SAVEPOINT ' . $this->marker ) ||
				true !== $this->socket->query( 'SAVEPOINT ' . $this->marker ) ) throw new RuntimeException( 'session' );
		} catch ( Throwable $e ) {
			throw new RuntimeException( 'session', 0, $e );
		}
	}

	public function expect( $active ) {
		if ( $this->active() !== $active ) throw new RuntimeException( 'session' );
		if ( $active && $this->marker ) $this->renew();
	}

	public function control( $sql, $before, $after ) {
		$start = 'START TRANSACTION' === $sql;
		$done = false;
		try {
			if ( $start ) $this->pin_writer();
			$this->dispatch( $sql, $before, $after );
			$done = true;
		} finally {
			if ( ( $start && ! $done ) || 'ROLLBACK' === $sql || ( 'COMMIT' === $sql && $done ) ) {
				$this->unpin_writer();
			}
		}
	}

	private function dispatch( $sql, $before, $after ) {
		global $wpdb;
		$this->expect( $before );
		$guard = function ( $query ) use ( $sql ) {
			if ( $query !== $sql ) throw new RuntimeException( 'session' );
			if ( 'START TRANSACTION' === $sql ) $this->expect( false );
			else $this->renew();
			return $query;
		};
		// Check again after callbacks on wpdb's query filter, immediately before dispatch.
		$watch = 'START TRANSACTION' === $sql || $this->marker;
		if ( $watch ) add_filter( 'query', $guard, PHP_INT_MAX );
		try {
			if ( false === $wpdb->query( $sql ) || $wpdb->last_query !== $sql ) throw new RuntimeException( 'session' );
		} catch ( Throwable $failure ) {
			// A filter can interrupt ROLLBACK. Reconfirm ownership on the same
			// socket before cleanup. Never retry COMMIT or finish a foreign txn.
			if ( 'ROLLBACK' === $sql && $this->marker ) {
				$this->expect( true );
				if ( ! $this->socket->rollback() ) throw new RuntimeException( 'session' );
				$this->expect( false );
				$this->marker = null;
			}
			throw $failure;
		} finally {
			if ( $watch ) remove_filter( 'query', $guard, PHP_INT_MAX );
		}
		try {
			$this->expect( $after );
			if ( 'START TRANSACTION' === $sql ) {
				$this->marker = 'mi_owner_' . bin2hex( random_bytes( 16 ) );
				if ( true !== $this->socket->query( 'SAVEPOINT ' . $this->marker ) ) throw new RuntimeException( 'session' );
			} elseif ( ! $after ) {
				$this->marker = null;
			}
		} catch ( Throwable $e ) {
			// Acknowledged START on a previously idle session. Never roll back
			// a caller's outer transaction or a replacement connection.
			if ( 'START TRANSACTION' === $sql && ! $before ) {
				$this->identity();
				$this->socket->rollback();
			}
			throw $e;
		}
	}
}

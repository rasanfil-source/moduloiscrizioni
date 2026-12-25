<?php
/** Socket over the existing in-memory database for the transactional unit tests. */
final class MI_Test_Socket {
	public $server_info = 'MariaDB';
	private $db;
	public function __construct( $db ) { $this->db = $db; }
	public function __get( $key ) {
		if ( 'thread_id' !== $key ) throw new LogicException( $key );
		return $this->db->get_var( 'SELECT CONNECTION_ID()' );
	}
	public function query( $sql ) {
		if ( preg_match( '/^(RELEASE )?SAVEPOINT mi_owner_[a-f0-9]{32}$/D', $sql ) ) return '1' === (string) $this->db->get_var( 'SELECT @@in_transaction' );
		if ( 'SELECT CONNECTION_ID(), @@session.autocommit, @@session.completion_type' === $sql ) {
			$row = array( $this->thread_id, '1', 'NO_CHAIN' );
		} elseif ( 'SELECT @@session.in_transaction' === $sql ) {
			$row = array( $this->db->get_var( 'SELECT @@in_transaction' ) );
		} else {
			throw new LogicException( $sql );
		}
		return new class( $row ) {
			private $row;
			public function __construct( $row ) { $this->row = $row; }
			public function fetch_row() { return $this->row; }
			public function free() {}
		};
	}
}

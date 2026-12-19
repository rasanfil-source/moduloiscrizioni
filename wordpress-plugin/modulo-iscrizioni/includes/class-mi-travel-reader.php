<?php
defined( 'ABSPATH' ) || exit;

interface MI_Travel_Rows {
	public function rows( $event_id, $lock = false, $availability_only = false );
}

/** La lettura rapida non contiene gli snapshot necessari per i legami storici. */
final class MI_Travel_Reader {
	private $source;
	private $restore;

	public function __construct( MI_Travel_Rows $source, callable $restore ) {
		$this->source = $source;
		$this->restore = $restore;
	}

	public function rows( $event_id, $lock = false, $availability_only = false ) {
		$rows = $this->source->rows( $event_id, $lock, $availability_only );
		return $availability_only ? $rows : ( $this->restore )( $rows );
	}
}

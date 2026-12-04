<?php

defined( 'ABSPATH' ) || exit;

final class MI_Rate_Window {
	public static function key( $base, $seconds, $timestamp = null ) {
		return $base . '_' . intdiv( $timestamp ?? time(), $seconds );
	}
}

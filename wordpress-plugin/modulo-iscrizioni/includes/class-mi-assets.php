<?php
defined( 'ABSPATH' ) || exit;

final class MI_Assets {
	public static function url( $name ) {
		$original = MI_PLUGIN_URL . 'assets/' . $name;
		if ( defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG ) return $original;
		static $manifest = null, $urls = array();
		if ( isset( $urls[$name] ) ) return $urls[$name];
		if ( null === $manifest ) {
			$file = MI_PLUGIN_DIR . 'assets/min/manifest.json';
			$manifest = is_readable( $file ) ? json_decode( file_get_contents( $file ), true ) : array();
		}
		$entry = $manifest[$name] ?? null;
		$minified = MI_PLUGIN_DIR . 'assets/min/' . $name;
		// Gli hash vengono verificati durante generazione e confezionamento. Ricalcolarli
		// a ogni richiesta aggiungerebbe I/O senza aumentare la sicurezza: il manifest
		// e i file minificati vengono generati insieme.
		if ( ! is_array( $entry ) || empty( $entry['hash'] ) || ! preg_match( '/^[a-f0-9]{64}$/D', (string) $entry['hash'] ) || ! is_readable( $minified ) ) return $urls[$name] = $original;
		return $urls[$name] = MI_PLUGIN_URL . 'assets/min/' . $name . '?mi_asset=' . substr( $entry['hash'], 0, 16 );
	}

	// Il browser risolve il percorso rispetto allo script di gestione, anche su CDN.
	public static function crew_version( $extension ) {
		$url = self::url( 'crew-board.' . $extension );
		return preg_match( '/[?]mi_asset=([a-f0-9]{16})$/D', $url, $match ) ? 'mi_asset=' . $match[1] : 'ver=' . MI_VERSION;
	}

	public static function filter_url( $url ) {
		$prefix = MI_PLUGIN_URL . 'assets/';
		if ( 0 !== strpos( $url, $prefix ) ) return $url;
		$parts = explode( '?', substr( $url, strlen( $prefix ) ), 2 );
		if ( ! preg_match( '/^[a-z0-9][a-z0-9.-]*\.(js|css)$/D', $parts[0] ) ) return $url;
		$result = self::url( $parts[0] );
		return isset( $parts[1] ) ? $result . ( false === strpos( $result, '?' ) ? '?' : '&' ) . $parts[1] : $result;
	}
}

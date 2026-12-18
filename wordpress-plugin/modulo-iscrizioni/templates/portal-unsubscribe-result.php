<?php
defined( 'ABSPATH' ) || exit;

return '<main class="mi-portal"><section class="mi-portal-notice mi-portal-' . esc_attr( $message[0] ) . '"><h1>' . esc_html( $message[1] ) . '</h1><p>' . esc_html( $message[2] ) . '</p></section></main>';

<?php
require __DIR__ . '/confirmation-variants.php';
$defaults = MI_Modello_Email::stile_default();
$media = array( 'event_image' => '', 'group_banner' => '', 'group_logo' => '', 'has_group_logo' => false );
$resolved = MI_Email_Style::resolve( $defaults, array(), array(), $media, 'office@example.invalid', 0 );
expect( 'default' === $resolved['source'] && $defaults['signature'] === $resolved['signature'], 'Organizzazione' );
$media['event_image'] = 'https://example.invalid/photo.png';
$override = array( 'banner_url' => 'https://example.invalid/override.png' );
$resolved = MI_Email_Style::resolve( $defaults, $override, array(), $media, 'office@example.invalid', 9 );
expect( $media['event_image'] === $resolved['banner_url'], 'Foto evento prima del banner gruppo' );
$resolved = MI_Email_Style::resolve( $defaults, array(), $override, $media, 'office@example.invalid', 9 );
expect( $override['banner_url'] === $resolved['banner_url'], 'Banner evento prima della foto' );
$GLOBALS['email_meta'][42] = array( '_mi_activity_id' => 9 );
$GLOBALS['email_meta'][9] = array(
	'_mi_primary_color' => '#112233',
	'_mi_group_cover_image_url' => 'https://example.invalid/cover.png',
	'_mi_group_logo_url' => 'https://example.invalid/logo.png',
);
$group = &$GLOBALS['email_meta'][9]['_mi_email_style'];
$event = &$GLOBALS['email_meta'][42]['_mi_email_style'];
$group = array( 'signature' => 'Firma gruppo', 'sender_email' => 'group@example.invalid' );
$event = array( 'sender_email' => 'event@example.invalid', 'contact_email' => 'event@example.invalid' );
$style = MI_Modello_Email::stile_risolto( 42 );
expect( 'group' === $style['source'] && '#112233' === $style['primary_color'], 'Gruppo storico' );
expect( 'group@example.invalid' === $style['sender_email'] && 'event@example.invalid' !== $style['contact_email'], 'Indirizzi' );
expect( 'https://example.invalid/cover.png' === $style['banner_url'], 'Copertina gruppo' );
$group['banner_url'] = 'https://example.invalid/group.png';
$group['primary_color'] = '#334455';
$style = MI_Modello_Email::stile_risolto( 42 );
expect( $group['banner_url'] === $style['banner_url'] && '#334455' === $style['primary_color'], 'Stile gruppo' );
$event += array( 'primary_color' => '#abcdef', 'signature' => 'Firma evento', 'logo_enabled' => false );
$style = MI_Modello_Email::stile_risolto( 42 );
expect( 'event' === $style['source'] && '#abcdef' === $style['primary_color'] && '' === $style['logo_url'], 'Evento senza logo' );
expect( 'Firma evento' === $style['signature'] && $group['banner_url'] === $style['banner_url'], 'Firma e banner ereditato' );
$event['banner_url'] = 'https://example.invalid/event.png';
$output = array( $branded );
foreach ( MI_Modello_Email::anteprime_conferma( 42 ) as $label => $snapshot ) {
	$html = MI_Modello_Email::componi_html( $snapshot );
	expect( false !== strpos( $html, $event['banner_url'] ) && false === strpos( $html, 'logo.png' ), $label );
	$output[$label] = array( $html, MI_Modello_Email::componi_testo( $snapshot ) );
}
echo hash( 'sha256', serialize( $output ) ) . PHP_EOL;
if ( in_array( '--benchmark', $argv, true ) ) {
	$times = array();
	for ( $i = 0; $i < 32; ++$i ) {
		$start = hrtime( true );
		for ( $n = 0; $n < 300; ++$n ) MI_Modello_Email::stile_risolto( 42 );
		if ( $i >= 2 ) $times[] = ( hrtime( true ) - $start ) / 1e6;
	}
	sort( $times );
	printf( "Median %.3f ms, peak %d bytes\n", ( $times[14] + $times[15] ) / 2, memory_get_peak_usage( true ) );
}

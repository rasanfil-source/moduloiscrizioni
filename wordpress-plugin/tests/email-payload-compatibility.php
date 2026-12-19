<?php
// Usa i modelli reali e prepara solo i dati della richiesta, senza rete.
require __DIR__ . '/email-template-matrix.php';
require_once __DIR__ . '/../modulo-iscrizioni/includes/class-mi-spedizione-email.php';
$prepare = new ReflectionMethod( MI_Spedizione_Email::class, 'invia_istantanea' );
if ( PHP_VERSION_ID < 80100 ) $prepare->setAccessible( true );
$GLOBALS['email_meta'][42]['_mi_email_template'] = array(
	'confirmation_mode' => 'custom',
	'subject' => 'Promemoria {{evento.titolo}}',
	'text' => 'Benvenuta {{sottoscrittore.nome}}',
	'html' => '<p>Benvenuta {{sottoscrittore.nome}}</p>',
);
$cases['personalizzato'] = MI_Modello_Email::crea_istantanea( 42, $values );
$saved = $GLOBALS['email_meta'][42]['_mi_email_template'];
foreach ( array( 'standard' => false, 'custom' => true, 'legacy' => true, 'unknown' => true ) as $mode => $expected ) {
	$template = $saved;
	$template['confirmation_mode'] = $mode;
	if ( 'legacy' === $mode ) unset( $template['confirmation_mode'] );
	$template['subject'] = 'Avviso {{referente.nome_completo}}';
	$GLOBALS['email_meta'][42]['_mi_email_template'] = $template;
	$settings = MI_Modello_Email::impostazioni( 42 );
	expect( $expected === $settings['custom_confirmation'], 'Scelta modello ' . $mode );
	expect( 'Avviso {{sottoscrittore.nome_completo}}' === $settings['subject'], 'Segnaposto ' . $mode );
	expect( $template === $GLOBALS['email_meta'][42]['_mi_email_template'], 'Modello modificato in lettura' );
}
$GLOBALS['email_meta'][42]['_mi_email_template'] = $saved;
$build = in_array( '--build-custom', $argv, true );
$times = array();
$runs = in_array( '--benchmark', $argv, true ) ? 32 : 1;
for ( $i = 0; $i < $runs; ++$i ) {
	$start = hrtime( true );
	if ( $build ) {
		for ( $n = 0; $n < 10; ++$n ) $custom = MI_Modello_Email::crea_istantanea( 42, $values );
	}
	foreach ( $cases as $type => $snapshot ) {
		$payloads[$type] = $prepare->invoke( null, 'test@example.invalid', $snapshot, 'key-' . $type, true, 'PROVA_PUNTUALE', true );
	}
	if ( $i >= 2 ) $times[] = ( hrtime( true ) - $start ) / 1e6;
}
foreach ( $payloads as $type => $payload ) {
	expect( is_array( $payload ) && $payload['test_only'] && 'key-' . $type === $payload['delivery_key'], $type );
}
expect( false !== strpos( $payloads['personalizzato']['html'], 'Benvenuta Elena' ), 'Corpo personalizzato' );
echo hash( 'sha256', serialize( $payloads ) ) . PHP_EOL;
if ( $times ) {
	sort( $times );
	printf( "Median %.3f ms, peak %d bytes\n", ( $times[14] + $times[15] ) / 2, memory_get_peak_usage( true ) );
}

<?php
define( 'ABSPATH', __DIR__ );
require __DIR__ . '/../modulo-iscrizioni/includes/class-mi-email-template-compatibility.php';
function check_compatibility( $ok, $case ) {
	if ( ! $ok ) throw new RuntimeException( $case );
}
$original = array(
	'subject' => 'Ciao {{referente.nome_completo}}',
	'text' => '{{iscrivente.nome_completo}} / {{evento.titolo}}',
	'enabled' => false,
	'id' => 42,
);
$converted = MI_Email_Template_Compatibility::upgrade_placeholders( $original );
check_compatibility( 'Ciao {{sottoscrittore.nome_completo}}' === $converted['subject'], 'Oggetto' );
check_compatibility( '{{sottoscrittore.nome_completo}} / {{evento.titolo}}' === $converted['text'], 'Corpo' );
check_compatibility( false === $converted['enabled'] && 42 === $converted['id'], 'Tipi' );
check_compatibility( $converted === MI_Email_Template_Compatibility::upgrade_placeholders( $converted ), 'Seconda lettura' );
$prefix = '<a title="Controlla stato e saldo" href="https://example.invalid/?a=1&amp;b=2">';
check_compatibility( $prefix . 'Stato e saldo</a>' === MI_Email_Template_Compatibility::normalize_wording( $prefix . 'Controlla stato e saldo</a>', true ), 'Attributi HTML' );
$reference = 'Conserva questa email: contiene i riferimenti utili per la tua iscrizione.';
$custom = $reference . ' Porta anche il documento.';
check_compatibility( $custom === MI_Email_Template_Compatibility::remove_standard_reference( $reference . "\n" . $custom ), 'Testo personalizzato' );
check_compatibility( "<p>$custom</p>" === MI_Email_Template_Compatibility::remove_standard_reference( "<p>$reference</p><p>$custom</p>", true ), 'Paragrafo personalizzato' );
echo "PASS compatibilità modelli storici\n";

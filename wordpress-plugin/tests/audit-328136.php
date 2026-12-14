<?php
require __DIR__ . '/php-behavior.php';
require_once __DIR__ . '/../modulo-iscrizioni/includes/class-mi-admin.php';
require_once __DIR__ . '/../modulo-iscrizioni/includes/class-mi-spedizione-email.php';

$rows = MI_Field_Schema::sanitize_custom_fields([
 ['label'=>'Rimasta','key'=>'domanda_2'],
 ['label'=>'Nuova','type'=>'yesno','required'=>true],
 ['label'=>'Preesistente','key'=>'custom_domanda_1'],
 ['label'=>'Altro codice','key'=>'domanda_2'],
]);
expect(count(array_unique(array_column($rows,'key')))===4 && $rows[0]['key']==='custom_domanda_2' && $rows[2]['key']==='custom_domanda_1','Collisione codici personalizzati');
$demo = new ReflectionMethod(MI_Admin::class, 'demo_participant_fields');
$answers = $demo->invoke(null, $rows, 1, 'demo@example.invalid', '3330000000');
expect($answers[$rows[1]['key']]==='Sì' && !is_wp_error(MI_Field_Schema::validate_answers($answers,$rows)), 'Demo Sì/No obbligatorio');
$test = new ReflectionMethod(MI_Spedizione_Email::class, 'prepara_istantanea_prova');
$mail = $test->invoke(null,['testo'=>'Messaggio campione','html'=>'<p>Messaggio campione</p>'],'',true);
foreach(['testo','html'] as $format) expect(substr_count($mail[$format],'Messaggio campione')===1,'Corpo duplicato in '.$format);
echo "PASS codici, demo e prova puntuale.\n";

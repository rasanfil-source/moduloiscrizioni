<?php
// Solo dati sintetici: nessun database o invio.
define('ABSPATH', __DIR__);
define('DAY_IN_SECONDS', 86400);
function absint($value) { return abs((int) $value); }
function wp_timezone() { return new DateTimeZone('Europe/Rome'); }
require __DIR__ . '/../modulo-iscrizioni/includes/class-mi-registration-service.php';
require __DIR__ . '/../modulo-iscrizioni/includes/class-mi-modello-email.php';
function esc_html($value) { return htmlspecialchars($value, ENT_QUOTES, 'UTF-8'); }
function check_fast($condition, $message) { if (!$condition) throw new RuntimeException($message); }
foreach ([48=>'48 ore',24=>'24 ore',12=>'12 ore',1=>'1 ora'] as $hours=>$expected) check_fast(MI_Registration_Service::waitlist_deadline_label('18 novembre 2026, ore 14:37',$hours)==='18 Novembre 2026, ore 14:37 ('.$expected.')','Durata email errata');
check_fast(MI_Registration_Service::waitlist_deadline_label('18 novembre 2026, ore 14:37',1.5)==='18 Novembre 2026, ore 14:37 (1,5 ore)','Frazione errata');
$event = ['waitlist_fast'=>true, 'waitlist_offer_hours'=>48, 'event_starts_at'=>'2026-11-25T10:00'];
$start = (new DateTimeImmutable($event['event_starts_at'], wp_timezone()))->getTimestamp();
foreach ([8*86400=>48, 7*86400+1=>48, 7*86400=>24, 3*86400+1=>24, 3*86400=>12, 86400=>12] as $remaining=>$expected) {
    check_fast(MI_Registration_Service::waitlist_offer_hours($event, $start-$remaining)===$expected, 'Soglia errata: '.$remaining);
}
$event['waitlist_offer_hours']=1;
check_fast(MI_Registration_Service::waitlist_offer_hours($event, $start-86400)===0.25, 'Un’ora deve diventare 15 minuti');
$event['waitlist_fast']=false;
check_fast(MI_Registration_Service::waitlist_offer_hours($event, $start-86400)===1, 'Opzione disattivata');
$event['waitlist_fast']=true;
$event['event_starts_at']='data non valida';
check_fast(MI_Registration_Service::waitlist_offer_hours($event, $start-86400)===1, 'Data non valida');
$deadline = '18 novembre 2026, ore 14:37';
$urgent = 'Risponda entro il ' . $deadline;
$mail = MI_Modello_Email::avviso_coda_rapida(['html'=>'<p>Buongiorno.</p><p>Dettagli</p>', 'testo'=>"Buongiorno.\n\nDettagli", 'action_url'=>'https://example.invalid'], $deadline, 'Assisi');
check_fast($mail['oggetto'] === $urgent . ' — Assisi' && str_starts_with($mail['preheader'], $urgent), 'Scadenza assente dall’oggetto o dall’anteprima');
foreach (['html','testo'] as $format) check_fast(strpos($mail[$format], 'Buongiorno.') < strpos($mail[$format], $urgent) && str_contains($mail[$format], 'Dettagli'), 'Ordine dei contenuti errato');
check_fast($mail['action_url']==='https://example.invalid', 'Collegamento alterato');
echo "PASS: coda rapida, soglie e scadenza effettiva nella proposta.\n";

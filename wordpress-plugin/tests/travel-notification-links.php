<?php
ob_start(); require __DIR__.'/email-newlines.php'; ob_end_clean();
define('ARRAY_A','ARRAY_A');
function home_url($path=''){return 'https://example.invalid'.$path;}
function add_query_arg($args,$url){return $url.'?'.http_build_query($args);}
function current_time(...$args){return '2026-11-17 12:00:00';}
require __DIR__.'/../modulo-iscrizioni/includes/class-mi-travel.php';
$wpdb=new class {
 public $prefix='wp_',$last_error='',$saved;
 function prepare($sql,...$args){return $sql;}
 function get_var($sql){return str_repeat('a',64);}
 function insert($table,$data){$this->saved=$data;return 1;}
};
$notify=new ReflectionMethod('MI_Travel','notify_locked');
foreach([[],[['participant_id'=>1,'name'=>'Ada Esempio'],['participant_id'=>2,'name'=>'Bruno Esempio']]] as $people){
 $notify->invoke(null,['participant_id'=>1,'registration_id'=>9,'event_id'=>42,'buyer_email'=>'demo@example.invalid'],'Nuovi passeggeri','Persona Esempio ha scelto un posto.',$people);
 $snapshot=json_decode($wpdb->saved['payload_json'],true)['email_preview'];
 $html=MI_Modello_Email::componi_html($snapshot);$text=MI_Modello_Email::componi_testo($snapshot);
 $expected=max(1,count($people));
 expect(count($snapshot['azioni'])===$expected,'Missing travel actions');
 foreach($snapshot['azioni'] as $action){
  expect(substr_count(html_entity_decode($html),$action['url'])===1,'HTML duplicate URL');
  expect(substr_count($text,$action['url'])===1,'Text duplicate URL');
 }
 expect(!str_contains($snapshot['html'],'<a '),'Inline duplicate remains');
}
if (!in_array('--render-offer',$argv,true)) echo "PASS: single and multiple travel notifications keep one link per person in HTML and text.\n";
$passenger = ['participant_id'=>1, 'registration_id'=>9, 'event_id'=>42, 'buyer_email'=>'demo@example.invalid',
 'first_name'=>'Ada', 'last_name'=>'Esempio', 'origin'=>'Piazza A & B', 'departure_at'=>'2026-12-05 06:30:00',
 'offer_expires_at'=>gmdate('Y-m-d H:i:s',time()+12*3600), 'required_ride'=>1, 'price_cents'=>1000];
$GLOBALS['email_meta'][42]['_mi_travel'] = ['enabled'=>true,'deadline'=>'2030-12-20T12:00'];
foreach ([1,0] as $required) {
 $passenger['required_ride']=$required;
 [$offer,$offerHtml]=(new ReflectionMethod('MI_Travel','offer_message'))->invoke(null,$passenger,['buyer_email'=>'auto@example.invalid']);
 $notify->invoke(null,$passenger,'Passaggio disponibile',$offer,[],false,$offerHtml);
 $notice=json_decode($wpdb->saved['payload_json'],true)['email_preview'];
 $expiry=(new ReflectionMethod('MI_Travel','travel_date'))->invoke(null,strtotime($passenger['offer_expires_at'].' UTC'));
 $term=(new ReflectionMethod('MI_Travel','travel_date'))->invoke(null,MI_Travel::local_timestamp('2030-12-20T12:00'));
 foreach (['html','testo'] as $format) {
  $plain=strip_tags($notice[$format]);
  expect(str_contains($plain,'il passaggio entro il '.$expiry) && str_contains($plain,$term.', termine delle assegnazioni'),'Scadenze della proposta incomplete');
  expect(str_contains($plain,$required?'partecipazione all’evento sarà annullata':'iscrizione all’evento resta attiva'),'Esito della partecipazione errato');
 }
 expect(str_contains($notice['html'],'<strong>Può accettare o rifiutare il passaggio entro il '.$expiry.'</strong>') && str_contains($notice['html'],'<strong>'.$term.'</strong>'),'Scadenze senza evidenza');
 if (in_array('--render-offer',$argv,true) && $required) { echo MI_Modello_Email::componi_html($notice); exit; }
}
$replacement = new ReflectionMethod('MI_Travel','queue_replacement_offer');
$reserved = 'La sua partecipazione all’evento resta riservata in attesa della sua decisione sul nuovo passaggio.';
$suspended = 'La sua partecipazione all’evento resta riservata e il pagamento rimane sospeso in attesa della sua decisione sul nuovo passaggio.';
$active = 'La sua iscrizione all’evento resta attiva.';
$active_paid = 'La sua iscrizione all’evento resta attiva e le scadenze di pagamento restano invariate.';
foreach ([
 [1, 'REGISTRATION_ONLY', 'ZERO', $reserved],
 [1, 'FULL_PAYMENT', 'ZERO', $reserved],
 [1, 'FULL_PAYMENT', 'FIXED', $suspended],
 [1, 'DEPOSIT_BALANCE', 'CALCULATED', $suspended],
 [0, 'REGISTRATION_ONLY', 'ZERO', $active],
 [0, 'FULL_PAYMENT', 'ZERO', $active],
 [0, 'FULL_PAYMENT', 'FIXED', $active_paid],
 [0, 'DEPOSIT_BALANCE', 'CALCULATED', $active_paid],
] as [$required, $mode, $pricing, $closing]) {
$GLOBALS['email_meta'][42]['_mi_pricing_mode'] = $pricing;
$passenger['economic_mode'] = $mode;
$passenger['required_ride'] = $required;
$queue = [];
$replacement->invokeArgs(null,[&$queue,$passenger,['buyer_email'=>'auto@example.invalid'],true]);
(new ReflectionMethod('MI_Travel','flush_updates'))->invoke(null,$queue);
$snapshot=json_decode($wpdb->saved['payload_json'],true)['email_preview'];
foreach (['html','testo'] as $format) {
 $body=html_entity_decode(strip_tags($snapshot[$format]),ENT_QUOTES,'UTF-8');
 foreach (['Buongiorno Ada Esempio,','che lei aveva accettato','un altro passaggio per lei','Piazza A & B',', ore 07:30','10,00 €','auto@example.invalid','Risposta entro il ','Il posto nella nuova auto è riservato per lei fino a quella scadenza.',$closing] as $expected)
  expect(str_contains($body,$expected),'Proposta sostitutiva incompleta: '.$expected);
 expect(!str_contains($body,'cerchiamo'),'Ricerca annunciata dopo la proposta sostitutiva');
 expect(str_contains($body,'pagamento') === in_array($closing, [$suspended, $active_paid], true),'Indicazione sul pagamento incoerente con evento o passaggio');
}
expect($snapshot['azioni'][0]['label']==='Rispondere alla proposta per Ada Esempio','Azione personale persa');
foreach ([null, '2026-12-03 04:30:00'] as $deadline) {
 $passenger['decision_deadline_at'] = $deadline;
 (new ReflectionMethod('MI_Travel','flush_updates'))->invoke(null,[],[['row'=>$passenger,'assigned'=>true]]);
 $loss=json_decode($wpdb->saved['payload_json'],true)['email_preview'];
 foreach (['html','testo'] as $format) {
  $body=html_entity_decode(strip_tags($loss[$format]),ENT_QUOTES,'UTF-8');
  expect(str_contains($body,'pagamento')===in_array($closing,[$active_paid,$suspended],true),'Pagamento errato dopo la perdita del passaggio');
  expect(str_contains($body,'Continueremo a cercare')===($deadline===null),'Ricerca annunciata nel momento sbagliato');
  if ($deadline) {
   expect(str_contains($body,', ore 05:30') === (bool)$required,'Scadenza obbligatoria incoerente con la scelta del passeggero');
   expect(str_contains($body,$required?'Se non conferma entro la scadenza, la sua partecipazione sarà annullata automaticamente':'La sua iscrizione all’evento resta attiva anche senza risposta'),'Conseguenza errata per il passeggero');
  }
 }
}
}

foreach ([true, false] as $assigned) {
 (new ReflectionMethod('MI_Travel','flush_updates'))->invoke(null,[],[['row'=>$passenger,'assigned'=>$assigned]]);
 $loss=json_decode($wpdb->saved['payload_json'],true)['email_preview'];
 expect($loss['oggetto']===($assigned?'Il passaggio confermato non è più disponibile':'Il passaggio proposto non è più disponibile'),'Oggetto incoerente con lo stato precedente');
}
$members = [
 ['participant_id'=>11,'first_name'=>'Ada','last_name'=>'Esempio','origin'=>'Parrocchia Sant’Eugenio','departure_at'=>'2026-12-05 06:30:00','seats'=>0],
 ['participant_id'=>12,'first_name'=>'Bruno','last_name'=>'Rossi'],
 ['participant_id'=>13,'first_name'=>'Carla','last_name'=>'Verdi'],
];
$management = [];
foreach ($members as $member) $management[] = ['name'=>$member['first_name'].' '.$member['last_name'],'url'=>'https://example.invalid/cancel/'.$member['participant_id']];
$snapshot = MI_Modello_Email::crea_istantanea(512, [
 '{{sottoscrittore.nome_completo}}'=>'Ada Esempio', '{{sottoscrittore.nome}}'=>'Ada', '{{evento.titolo}}'=>'Gita dimostrativa', '{{evento.luogo}}'=>'Santuario',
 '{{evento.data}}'=>'05/12/2026, 07:30', '{{ordine.stato}}'=>'Confermata', '{{ordine.riepilogo}}'=>'3 partecipanti — Iscrizione',
 '_payment_expected'=>false, '_participant_management'=>$management,
]);
$group = (new ReflectionMethod('MI_Travel','shared_car_confirmation'))->invoke(null,$snapshot,['id'=>512,'title'=>'Gita dimostrativa'],$members[0],$members,['instructions'=>"Appuntamento a Sant'Eugenio alle ore 7.30 in punto"],true);
foreach ([MI_Modello_Email::componi_html($group),MI_Modello_Email::componi_testo($group)] as $body) {
 $visible = html_entity_decode(strip_tags($body),ENT_QUOTES,'UTF-8');
 foreach (['Buongiorno Ada,','la sua iscrizione all’evento Gita dimostrativa è stata registrata. Siamo felici che abbia scelto di partecipare. Sono incluse 3 persone','Destinazione: Santuario','Trasferimento: in auto con Ada Esempio','07:30 in punto','Per annullare una singola partecipazione:'] as $phrase) expect(str_contains($visible,$phrase),'Conferma comune incompleta: '.$phrase);
 expect(substr_count($body,'mi_travel=11')===1 && substr_count($visible,'07:30')===1 && !str_contains($visible,'3 partecipanti — Iscrizione'),'Riepilogo comune duplicato');
 foreach ($management as $item) expect(substr_count($body,$item['url'])===1 && str_contains($visible,'Annullare la partecipazione di '.$item['name']),'Annullamento individuale errato');
}

$standard = MI_Modello_Email::crea_conferma_iscrizione(512, [
 '{{sottoscrittore.nome_completo}}'=>'Ada Esempio', '{{sottoscrittore.nome}}'=>'Ada', '{{evento.titolo}}'=>'Gita dimostrativa', '{{evento.luogo}}'=>'Santuario',
 '{{evento.data}}'=>'5 dicembre 2026, ore 09:00', '{{ordine.stato}}'=>'Confermata', '{{ordine.partecipanti}}'=>3, '{{ordine.codice}}'=>'MON-1000',
 '_confirmation_names'=>'Ada Esempio, Bruno Rossi, Carla Verdi', '_payment_expected'=>false, '_participant_management'=>$management,
], true);
$standard = (new ReflectionMethod('MI_Travel','shared_car_confirmation'))->invoke(null,$standard,['id'=>512,'title'=>'Gita dimostrativa'],$members[0],$members,['instructions'=>'Ritrovo in piazza'],true);
foreach ([MI_Modello_Email::componi_html($standard),MI_Modello_Email::componi_testo($standard)] as $body) {
 // Il preheader è separato dal corpo visibile.
 $visible = preg_replace('~<div style="display:none;[^"]*">.*?</div>~s','',$body);
 expect(substr_count($body,'mi_travel=11')===1 && substr_count($visible,'Ada Esempio, Bruno Rossi, Carla Verdi')===1 && !str_contains($body,'Persone che viaggiano nella stessa auto'),'Conferma standard con viaggio duplicato');
 foreach ($management as $item) expect(substr_count($body,$item['url'])===1,'Link individuale perso nella conferma standard');
}

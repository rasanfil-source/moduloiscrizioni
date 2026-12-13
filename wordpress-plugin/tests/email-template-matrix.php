<?php
require __DIR__ . '/email-approved-style.php';
$GLOBALS['email_meta'][42]['_mi_email_style'] = ['banner_url'=>'https://example.invalid/evento.jpg'];
function add_query_arg($key,$value,$url){return $url.'?'.http_build_query([$key=>$value]);}
$values += ['{{sottoscrittore.nome}}'=>'Elena','{{ordine.partecipanti}}'=>'Elena Rossi','{{evento.data}}'=>'4 dicembre','{{evento.luogo}}'=>'Roma','{{ordine.codice}}'=>'DEMO'];
foreach (['riepilogo','scelta','istruzioni','scadenza','causale'] as $field) $values['{{pagamento.'.$field.'}}']='Prova '.$field;
$url = 'https://example.invalid/azione';
$expires = '4 dicembre alle 18:00';
$cases = [
 'conferma'=>MI_Modello_Email::crea_conferma_iscrizione(42,$values),
 'iscrizione'=>MI_Modello_Email::crea_istantanea(42,$values),
 'attesa'=>MI_Modello_Email::crea_istantanea_lista_attesa(42,$values),
 'offerta'=>MI_Modello_Email::crea_istantanea_offerta_lista_attesa(42,$values,$url,$expires),
 'posto'=>MI_Modello_Email::crea_offerta_un_posto_per_due(42,$values,$url,$expires),
 'annullamento'=>MI_Modello_Email::crea_istantanea_annullamento_iscrizione_iscritto(42,'Elena','DEMO'),
 'partecipazione'=>MI_Modello_Email::crea_istantanea_annullamento_partecipazione_iscritto(42,'Elena'),
];
foreach (['PRE_DEPARTURE_REMINDER','PARTICIPATION_CANCELLATION_REMINDER','TRAVEL_DRIVER_SUMMARY','SIMILAR_EVENTS_INVITE','EVENT_CANCELLATION','DEPOSIT_REMINDER','BALANCE_REMINDER','REGISTRATION_CANCELLATION','MATERIAL_DELIVERY','CUSTOM_PROVA'] as $type) {
 $cases[$type]=MI_Modello_Email::crea_istantanea_operativa(42,$values,$type,'Messaggio di prova',$url);
}
foreach ($cases as $type=>$snapshot) {
 $html=MI_Modello_Email::componi_html($snapshot);
 $plain=MI_Modello_Email::componi_testo($snapshot);
 expect(substr_count($html,'evento.jpg')===1 && !str_contains($html,'gruppo.jpg'),$type.' banner');
 expect($snapshot['identita_email']['indirizzo_mittente']==='mittente@example.invalid',$type.' mittente');
 expect($snapshot['identita_email']['indirizzo_risposte']==='gruppo@example.invalid',$type.' risposte');
 expect(trim($plain)!=='' && !str_contains($plain.$html,'{{'),$type.' segnaposto');
 foreach (['table','tr','td'] as $tag) expect(preg_match_all('/<'.$tag.'\b/i',$html)===substr_count($html,'</'.$tag.'>'),$type.' '.$tag);
 if (in_array($type,['offerta','posto'],true)) foreach ([$plain,$html] as $body) {
  expect(str_contains(strip_tags($body),$expires) && substr_count($body,$url)===($type==='posto'?2:1),$type.' scadenza o azione');
 }
}
echo count($cases)." modelli verificati.\n";

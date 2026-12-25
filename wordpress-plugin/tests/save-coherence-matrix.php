<?php
// Le sentinelle tecniche provano la non interferenza, non simulano un aggiornamento Workspace.
require __DIR__.'/save-coherence-fixture.php';
$wpdb=new class {
 public $prefix='lab_', $last_error='', $waiting=0;
 function prepare($sql,...$args){return $sql;}
 function get_var($sql){return 0;}
 function get_row($sql,$mode){return ['confirmed_count'=>2,'waitlisted_count'=>$this->waiting];}
};
$keys=file(__DIR__.'/save-coherence-fields.txt',FILE_IGNORE_NEW_LINES|FILE_SKIP_EMPTY_LINES);
if(count(array_unique($keys))!==100)throw new RuntimeException('Inventario incompleto');
$complete=$_POST;
$complete+=['mi_ticket_capacity'=>[18],'mi_marketing_enabled'=>1,'mi_special_requests_enabled'=>1,
 'mi_cash_payment_place'=>'Atrio','mi_event_qr_enabled'=>1,'mi_cash_payment_hours'=>'14-16',
 'mi_event_ends_at'=>'2027-06-02T18:00','mi_deposit_percentage'=>41,'mi_operational_profile'=>'STANDARD',
 'mi_option_code'=>['pranzo'],'mi_option_name'=>['Pranzo'],'mi_option_price'=>['12'],'mi_option_max'=>[4],'mi_option_scope'=>['TICKET']];
$complete['mi_waitlist_capacity']=37;
$complete['mi_waitlist_offer_hours']=72;
$failures=[];
function exercise($label,$seed,$input,$changes=[],$reject=false){
 global $failures;
 $GLOBALS['meta'][42]=$seed;
 $GLOBALS['transients']=[];
 $place='Sede '.$label;
 if(strpos($label,'omesso-')!==0&&$label!=='sezioni')$input+=['mi_event_starts_at'=>$seed['_mi_event_starts_at']];
 $_POST=$input+['mi_event_nonce'=>'synthetic','mi_event_location'=>$place];
 $expected=$reject?$seed:array_replace($seed,$changes,['_mi_event_location'=>$place]);
 MI_Event_Post_Type::save_event(42,(object)['post_status'=>'draft']);
 $actual=$GLOBALS['meta'][42];
 $diff=[];
 foreach(array_unique(array_merge(array_keys($expected),array_keys($actual))) as $k){
  if(!array_key_exists($k,$actual)||!array_key_exists($k,$expected)||$expected[$k]!==$actual[$k])$diff[]=$k;
 }
 $error=$GLOBALS['transients']['mi_publication_error_1']??'';
 if($reject!==($error!==''))$diff[]='esito:'.$error;
 if($diff)$failures[]=$label;
 echo json_encode([$label,!$diff,$diff],JSON_UNESCAPED_UNICODE)."\n";
}
$GLOBALS['meta'][42]=[];
$GLOBALS['transients']=[];
$_POST=$complete;
MI_Event_Post_Type::save_event(42,(object)['post_status'=>'draft']);
$seed=$GLOBALS['meta'][42];
if(!empty($GLOBALS['transients'])||($seed['_mi_event_location']??'')!=='Completo'||count($seed['_mi_custom_participant_fields'])!==7||$seed['_mi_ticket_types'][0]['max_per_order']!==5)throw new RuntimeException('Creazione non persistita');
$seed['_mi_deposit_percentage']=41;
$seed['_mi_fixed_price_cents']=7500;
$seed['_mi_deposit_deadline_at']='2027-05-22T11:00';
$seed['_mi_balance_deadline_at']='2027-05-30T12:00';
foreach($keys as $k)if($k[0]==='_'&&!array_key_exists($k,$seed))$seed[$k]='sentinel-'.$k;
exercise('tecnici',$seed,['mi_event_starts_at'=>$seed['_mi_event_starts_at']]);
// Una seconda fixture senza il campo obsoleto rende leggibili anche le differenze indipendenti.
unset($seed['_mi_reservation_minutes']);
unset($complete['mi_event_location']);
exercise('sezioni',$seed,[]);
foreach($complete as $k=>$v){
 if(in_array($k,['mi_event_nonce','mi_waitlist_fast_present'],true))continue;
 $req=$complete;
 unset($req[$k]);
 if($k==='mi_waitlist_fast')unset($req['mi_waitlist_fast_present']);
 exercise('omesso-'.$k,$seed,$req,[],$k==='mi_event_starts_at');
}
foreach(['marketing_enabled','special_requests_enabled','event_qr_enabled','waitlist_enabled'] as $item){
 exercise('off-'.$item,$seed,['mi_'.$item.'_present'=>1],['_mi_'.$item=>'0']);
 exercise('zero-'.$item,$seed,['mi_'.$item=>0],['_mi_'.$item=>'0']);
}
exercise('vuoto',$seed,['mi_cash_payment_hours'=>''],['_mi_cash_payment_hours'=>'']);
exercise('prezzo-invalido',$seed,['mi_ticket_code'=>['standard'],'mi_ticket_price'=>['err']],[],true);
exercise('cancella-domande',$seed,['mi_custom_fields_present'=>1],['_mi_custom_participant_fields'=>[]]);
$a=$seed['_mi_ticket_types'][0];
$b=['code'=>'ridotto','name'=>'Ridotto','price_cents'=>1200,'max_per_order'=>3,'capacity'=>11,'other'=>'test'];
$multi=array_replace($seed,['_mi_ticket_types'=>[$a,$b]]);
exercise('riordino',$multi,['mi_ticket_code'=>['ridotto','standard']],['_mi_ticket_types'=>[$b,$a]]);
exercise('rimozione',$multi,['mi_tickets_present'=>1,'mi_ticket_code'=>['ridotto']],['_mi_ticket_types'=>[$b]]);
exercise('modifica',$multi,['mi_ticket_code'=>['standard'],'mi_ticket_capacity'=>[0],'mi_ticket_max'=>[6]],['_mi_ticket_types'=>[array_replace($a,['capacity'=>0,'max_per_order'=>6]),$b]]);
foreach([null,'','2027-05-23T12:00'] as $n=>$value){
 $case=$seed;
 if($value===null)unset($case['_mi_deposit_deadline_at']);else $case['_mi_deposit_deadline_at']=$value;
 exercise('inattiva-'.$n,$case,['mi_economic_mode'=>'FULL_PAYMENT','mi_deposit_payment_deadline_at'=>'']);
}
$pay=['mi_pricing_mode'=>'CALCULATED','mi_event_starts_at'=>$seed['_mi_event_starts_at'],'mi_payment_methods'=>['CASH']];
$delta=['_mi_economic_mode'=>'DEPOSIT_BALANCE','_mi_payment_deadline_at'=>$seed['_mi_deposit_deadline_at']];
exercise('caparra',$seed,$pay+['mi_economic_mode'=>'DEPOSIT_BALANCE','mi_deposit_payment_deadline_at'=>$seed['_mi_deposit_deadline_at'],'mi_balance_payment_deadline_at'=>$seed['_mi_balance_deadline_at']],$delta);
exercise('intero',array_replace($seed,$delta),$pay+['mi_economic_mode'=>'FULL_PAYMENT','mi_full_payment_deadline_at'=>$seed['_mi_full_payment_deadline_at']],array_intersect_key($seed,$delta));
$wpdb->waiting=2;
exercise('attesa-protetta',$seed,['mi_waitlist_enabled_present'=>1],[],true);
exercise('incompleta',$multi,['mi_ticket_code'=>['standard','ridotto'],'mi_ticket_max'=>[7]],[],true);
exercise('duplicato',$multi,['mi_ticket_code'=>['standard','standard']],[],true);
exercise('opzioni-rimosse',$seed,['mi_options_present'=>1],['_mi_options'=>[],'_mi_overnight_enabled'=>'0']);
exercise('scadenza-errata',$seed,$pay+['mi_economic_mode'=>'FULL_PAYMENT','mi_full_payment_deadline_at'=>'2032-02-31T11:00'],[],true);
exercise('sconto',$seed,['mi_ticket_code'=>['standard'],'mi_ticket_price'=>['12,50']],['_mi_ticket_types'=>[array_replace($a,['price_cents'=>1250])]]);
exercise('zero-prezzo',$seed,['mi_ticket_code'=>['standard'],'mi_ticket_price'=>['0']],['_mi_ticket_types'=>[array_replace($a,['price_cents'=>0])]]);
exercise('modifica-capienza',$seed,['mi_capacity'=>51],['_mi_capacity'=>51]);
exercise('orario',$seed,['mi_cash_payment_hours'=>'18-19'],['_mi_cash_payment_hours'=>'18-19']);
exercise('richieste',$seed,['mi_special_requests_enabled_present'=>1],['_mi_special_requests_enabled'=>'0']);
if($failures)exit(1);


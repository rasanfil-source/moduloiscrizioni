<?php
function get_post_status($id){return $GLOBALS['audit_status']??'publish';}
function get_post($id){return (object)['post_status'=>get_post_status($id),'post_title'=>'Titolo precedente','post_content'=>'Contenuto precedente','post_excerpt'=>'Estratto precedente'];}
function wp_slash($value){return addslashes($value);}
require __DIR__.'/audit-confirmed-admin.php';
$GLOBALS['meta'][42]['_mi_capacity']=50;
$_POST=['mi_event_nonce'=>'synthetic','mi_activity_id'=>5,'mi_capacity'=>77,'mi_registration_closes_at'=>'2099-01-01T10:00','mi_pricing_mode'=>'CALCULATED','mi_economic_mode'=>'PRICE_ONLY','mi_ticket_code'=>['standard'],'mi_ticket_name'=>['Standard'],'mi_ticket_price'=>['100'],'mi_option_code'=>['pranzo'],'mi_option_name'=>['Pranzo'],'mi_option_scope'=>['TICKET'],'mi_option_price'=>[''],'mi_option_max'=>[1]];
$guard=MI_Admin::guard_publication(['post_type'=>MI_Event_Post_Type::EVENT_TYPE,'post_status'=>'publish'],['ID'=>42]);
MI_Event_Post_Type::save_event(42,(object)$guard);
expect($guard['post_status']==='publish','Published event demoted after invalid metadata');
expect($guard['post_title']==='Titolo precedente'&&$guard['post_content']==='Contenuto precedente','Testo pubblicato mescolato a metadati precedenti');
MI_Event_Post_Type::publish_revision(42,(object)$guard); // Deve uscire prima di chiamare il servizio revisioni.
expect(get_post_meta(42,'_mi_capacity')===50,'Rifiuto metadati non riprodotto');
echo json_encode(['case'=>'2.1-empty-option-price','requested_capacity'=>77,'stored_capacity'=>get_post_meta(42,'_mi_capacity'),'post_status'=>$guard['post_status']])."\n";

$GLOBALS['audit_status']='draft';
$guard=MI_Admin::guard_publication(['post_type'=>MI_Event_Post_Type::EVENT_TYPE,'post_status'=>'publish'],['ID'=>42]);
expect($guard['post_status']==='draft','Invalid new event published');
foreach(['','wrong','-1','1.001x']as $price){$_POST['mi_option_price']=[$price];expect(!MI_Amount::valid_event_prices($_POST),'Invalid price accepted');}
$_POST['mi_option_price']=['0'];expect(MI_Amount::valid_event_prices($_POST),'Explicit free option rejected');
$_POST['mi_pricing_mode']='FIXED';$_POST['mi_fixed_price']='';expect(!MI_Amount::valid_event_prices($_POST),'Empty fixed price accepted');
echo "PASS rejected metadata preserves published state and prior capacity; draft remains protected.\n";

$_POST['mi_fixed_price']='100';
$_POST['mi_economic_mode']='FULL_PAYMENT';
$_POST['mi_payment_methods']=['CASH'];
$_POST['mi_event_starts_at']='2099-01-03T10:00';
$_POST['mi_registration_opens_at']='2098-01-01T10:00';
$_POST['mi_full_payment_deadline_at']='2099-01-02T10:00';
$valid=$_POST;
$publish=static fn()=> MI_Admin::guard_publication(['post_type'=>MI_Event_Post_Type::EVENT_TYPE,'post_status'=>'publish'],['ID'=>42]);
expect($publish()['post_status']==='publish','Scadenza ammessa rifiutata');
foreach ([
 ['mi_full_payment_deadline_at'=>'2099-01-04T10:00'],
 ['mi_full_payment_deadline_at'=>'2098-01-01T10:00'],
 ['mi_maps_place_alias'=>'errato!','mi_maps_place_url'=>''],
 ['mi_economic_mode'=>'DEPOSIT_BALANCE','mi_deposit_percentage'=>30,'mi_deposit_payment_deadline_at'=>'2099-01-02T10:00','mi_balance_payment_deadline_at'=>'2099-01-04T10:00']
] as $change) {
 $_POST=array_replace($valid,$change);
 $GLOBALS['audit_status']='draft';
 expect($publish()['post_status']==='draft','Bozza non valida pubblicata');
 $GLOBALS['audit_status']='publish';
 $guard=$publish();
 expect($guard['post_status']==='publish' && $guard['post_title']==='Titolo precedente','Aggiornamento non valido pubblicato');
 MI_Event_Post_Type::save_event(42,(object)$guard);
 expect(get_post_meta(42,'_mi_capacity')===50,'Metadati modificati nonostante il rifiuto');
}
echo "PASS controlli preventivi sulle scadenze e sul luogo.\n";

if (!class_exists('MI_Travel')) {
 class MI_Travel {
  static function validate_event_start($id,$start) {return new WP_Error('mi_travel_departure','Partenza successiva');}
 }
 $_POST=$valid;
 $GLOBALS['audit_status']='draft';
 expect($publish()['post_status']==='draft','Pubblicazione con partenza successiva');
}

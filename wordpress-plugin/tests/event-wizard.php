<?php
if (!function_exists('wp_json_encode')) { function wp_json_encode($value){return json_encode($value);} }

function get_option($key,$default=false){return $default;}
function admin_url($path=''){return '/wp-admin/'.$path;}
define('ABSPATH',__DIR__);
function absint($v){return abs((int)$v);}function sanitize_key($v){return preg_replace('/[^a-z0-9_-]/','',strtolower($v));}
function get_post($id){return $id===42?(object)['ID'=>42,'post_type'=>'mi_event','post_status'=>'publish','post_title'=>'Modello','post_content'=>'']:(in_array($id,[12,13,14],true)?(object)['ID'=>$id,'post_type'=>'mi_activity','post_title'=>'Gruppo '.$id]:null);}
function get_posts($args){
 if(isset($args['meta_query'])){
  $query=$args['meta_query'][0];
  $alias=get_post_meta(42,$query['key'],true);
  return $alias!=='' && $alias===($query['value']??$alias)?[42]:[];
 }
 return $args['post_type']==='mi_event'?[get_post(42)]:[get_post(12),get_post(13),get_post(14)];
}
function get_post_meta($id,$key,$single){return $GLOBALS['meta'][$id][$key]??'';}
function metadata_exists($type,$id,$key){return array_key_exists($key,$GLOBALS['meta'][$id]??[]);}
function current_user_can($cap){return false;}function current_time($format,...$args){return $format==='timestamp'?time():date($format);}
function is_user_logged_in(){return true;}function get_current_user_id(){return 1;}function get_transient($key){return false;}function delete_transient($key){return true;}function wp_unslash($v){return $v;}
function wp_timezone(){return new DateTimeZone('Europe/Rome');}function wp_nonce_field(...$args){}
function wp_date($format,$timestamp=null,$zone=null){return (new DateTimeImmutable('@'.($timestamp??time())))->setTimezone($zone??wp_timezone())->format($format);}
function esc_attr($v){return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}function esc_html($v){return esc_attr($v);}function esc_url($v){return esc_attr($v);}function esc_textarea($v){return esc_attr($v);}
function selected($a,$b,$echo=true){$s=(string)$a===(string)$b?'selected':'';if($echo)echo $s;return $s;}function checked($a,$b=true,$echo=true){$s=$a==$b?'checked':'';if($echo)echo $s;return $s;}function disabled($a,$b=true,$echo=true){$s=$a==$b?'disabled':'';if($echo)echo $s;return $s;}
function home_url($path=''){return 'https://example.test'.$path;}function get_the_title($id){return 'Gruppo';}function get_post_thumbnail_id($id){return 0;}
class MI_Event_Post_Type {
 const EVENT_TYPE='mi_event';
 const ACTIVITY_TYPE='mi_activity';
 static function balance_definition_field($definition,$field){echo '<select name="'.esc_attr($field).'"></select>';}
}
class MI_Access {static function is_suspended(){return false;}static function can_access_event($id){return $id===42;}static function activity_ids(){return 'ALL';}}
class MI_Field_Schema {static function catalog(){return ['email'=>['label'=>'Email']];}}
class MI_Extra_Services {static function render($options){}}
class MI_Modello_Email{static function scelta_modello($settings){echo '<select name="mi_confirmation_mode"></select>';}static function mostra_anteprime_conferma($id){} static function impostazioni($id){return ['subject'=>$id?'Oggetto copiato':'Oggetto nuovo','text'=>'Testo'];}static function stile_risolto($id){return self::stile_default();}static function stile_default(){return ['primary_color'=>'#123456','secondary_color'=>'#654321'];}}
require __DIR__.'/../modulo-iscrizioni/includes/class-mi-travel.php';
require __DIR__.'/../modulo-iscrizioni/includes/class-mi-group-links.php';
require __DIR__.'/../modulo-iscrizioni/includes/class-mi-place-links.php';
require __DIR__.'/../modulo-iscrizioni/includes/class-mi-portal.php';
$GLOBALS['meta']=[42=>['_mi_reopened_payment_hours'=>72,'_mi_waitlist_offer_hours'=>2,'_mi_capacity'=>77,'_mi_ticket_types'=>[['max_per_order'=>8,'price_cents'=>4200]],'_mi_custom_participant_fields'=>[['key'=>'custom_allergie','label'=>'Allergie','type'=>'text']], '_mi_pricing_mode'=>'CALCULATED','_mi_registration_opens_at'=>'2026-12-01T12:00','_mi_registration_closes_at'=>'2027-01-01T12:00','_mi_event_starts_at'=>'2027-01-02T12:00','_mi_event_ends_at'=>'2027-01-02T18:00','_mi_full_payment_deadline_at'=>'2026-12-15T12:00','_mi_deposit_deadline_at'=>'2026-12-15T12:00','_mi_balance_deadline_at'=>'2026-12-20T12:00','_mi_participant_extra_scope'=>'ALL','_mi_accommodation_management'=>'PREBOOKED']];
$GLOBALS['meta'][12]['_mi_group_links']=['incontri'=>['label'=>'Incontri','enabled'=>true],'gite'=>['label'=>'Gite','enabled'=>true]];
$GLOBALS['meta'][13]['_mi_group_links']=['unico'=>['label'=>'Unica categoria','enabled'=>true]];
if (in_array('--standard-ticket',$argv,true)) $GLOBALS['meta'][42]['_mi_ticket_types'][0]['code']='standard';
if (in_array('--transport-model',$argv,true)) {
 $GLOBALS['meta'][42]['_mi_activity_id']=12;
 $GLOBALS['meta'][42]['_mi_group_link']='gite';
 $GLOBALS['meta'][42]['_mi_options']=[['code'=>'pullman-roma','name'=>'Pullman - Roma','price_cents'=>1500]];
 $GLOBALS['meta'][42]['_mi_travel']=['enabled'=>true,'price_mode'=>'DRIVER','instructions'=>'Ritrovo in piazza','deadline'=>'2027-11-01T10:00'];
}
$_GET['mi_copy_from']=isset($argv[1])?(int)$argv[1]:42;
$render=new ReflectionMethod(MI_Portal::class,'create_view');ob_start();$render->invoke(null);$html=ob_get_clean();
if(in_array('--html',$argv,true)){echo $html;exit;}
function check_wizard($ok,$msg){if(!$ok)throw new RuntimeException($msg);}
check_wizard(strpos($html,'name="mi_maps_place_url"')>strpos($html,'2 di 9') && strpos($html,'name="mi_maps_place_url"')<strpos($html,'3 di 9'),'Maps fields must appear on step 2');
check_wizard(str_contains($html,'name="capacity" value="77"'),'Capacity not copied');
check_wizard(str_contains($html,'name="max_per_order" min="2" max="20" value="8"'),'Multiple limit not copied');
check_wizard(str_contains($html,'value="Allergie"')&&str_contains($html,'value="42,00"'),'Questions or price not copied');
check_wizard(str_contains($html,'>Iscrizione senza quote nel modulo</option>')&&str_contains($html,'>Quota uguale per tutti</option>')&&str_contains($html,'>Quote in base ai servizi scelti</option>'),'Pricing modes not rendered with the requested labels');
check_wizard(str_contains($html,'name="participation_price"')&&str_contains($html,'name="fixed_price"'),'Per-person pricing fields are missing');
check_wizard(str_contains($html,'name="travel_enabled"')&&str_contains($html,'name="travel_price_mode"')&&str_contains($html,'name="travel_deadline"'),'Travel configuration is missing from event wizard');
preg_match_all('/<span class="mi-portal-eyebrow">(\d+) di 9<\/span>/', $html, $numbers);
check_wizard($numbers[1]===['1','2','3','4','5','6','7','8','9'],'Wizard numbering is inconsistent');
$services_step='';
if(preg_match_all('/<section class="mi-wizard-step"[^>]*>.*?<\/section>/s',$html,$wizard_steps)){
 foreach($wizard_steps[0] as $step) if(str_contains($step,'<h2>Spostamenti')&&str_contains($step,'name="bus_route_code[]"')){$services_step=$step;break;}
}
check_wizard(strpos($html,'data-mi-transport-step')>strpos($html,'name="capacity"')&&$services_step!=='','Event dates must precede shared rides; organized transfers belong in Transport');
check_wizard(strpos($html,'name="group_link"')>strpos($html,'8 di 9')&&strpos($html,'name="group_link"')<strpos($html,'name="public_slug"'),'Group link must be beside the individual event link');
check_wizard(substr_count($html,'name="travel_enabled"')===1&&substr_count($html,'data-mi-bus-routes>')===1,'Transport controls duplicated');
check_wizard(str_contains($html,'value="Oggetto copiato"'),'Email not copied');
foreach(['opens_at','closes_at','starts_at','ends_at','full_payment_deadline_at','deposit_payment_deadline_at','balance_payment_deadline_at'] as $date_field){
 check_wizard(preg_match('/name="'.preg_quote($date_field,'/').'"[^>]*value=""/',$html)===1,'Event model date copied: '.$date_field);
}
check_wizard(str_contains($html,'name="event_id" value="0"'),'Source event edited');
foreach (['data-mi-accommodation-management>', 'data-mi-accommodation-inventory>', 'name="room_required"', '<template data-mi-inventory-row>', 'data-mi-inventory-rows>'] as $marker) {
  check_wizard(substr_count($html, $marker) === 1, 'Missing or duplicate inventory control '.$marker);
 }
check_wizard(str_contains($html,'data-mi-accommodation-management-mode="PREBOOKED"'),'Accommodation mode not copied');
check_wizard(str_contains($html,'name="reopened_payment_hours" min="1" max="168" value="72"'),'Dedicated payment window not copied from model');
$GLOBALS['meta'][42]['_mi_pricing_mode']='FIXED';$GLOBALS['meta'][42]['_mi_fixed_price_cents']=4200;ob_start();$render->invoke(null);$fixed_html=ob_get_clean();
check_wizard(str_contains($fixed_html,'name="fixed_price" data-mi-fixed-price-input value="42,00"'),'Fixed per-person quota not loaded');
check_wizard(str_contains($fixed_html,'value="FIXED" selected'),'Fixed pricing mode not selected');
$_GET['mi_copy_from']=99;ob_start();$render->invoke(null);$denied=ob_get_clean();
check_wizard(!str_contains($denied,'value="Allergie"')&&str_contains($denied,'data-mi-participant-scope hidden disabled'),'Foreign model read or single scope visible');
check_wizard(str_contains($denied,'name="reopened_payment_hours" min="1" max="168" value="48"'),'Default payment window is not 48 hours');
echo "Event wizard: model prefill, new identity, blank dates, questions, prices, email, multiple limit and access isolation passed.\n";

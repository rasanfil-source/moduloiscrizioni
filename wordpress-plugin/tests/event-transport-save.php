<?php
// Salvataggio reale del wizard su metadati sintetici; nessun servizio o database esterno.
define('ABSPATH',__DIR__);
define('HOUR_IN_SECONDS', 3600);
function update_option($k,$value,$autoload=null){$GLOBALS['test_options'][$k]=$value;return true;}
function get_option($k,$default=false){return $GLOBALS['test_options'][$k]??$default;}
class WP_Error { function __construct(public $code,public $message){} function get_error_message(){return $this->message;} }
class TransportSaved extends RuntimeException {}
class TransportRejected extends RuntimeException {}
$GLOBALS['mi_test_filters']=[];
$GLOBALS['mi_test_in_tx']=false;
$GLOBALS['mi_test_tx_snap']=null;
require_once __DIR__ . '/transaction-socket.php';
$GLOBALS['wpdb']=new class {
	public $dbh, $last_query;
	public function __construct() { $this->dbh = new MI_Test_Socket( $this ); }
 public $prefix='wp_';
 public $posts='wp_posts';
 public $postmeta='wp_postmeta';
 public $options='wp_options';
 public $last_error='';
 function prepare($query,...$args){return $query;}
 function get_var($query){
  if(str_contains($query,'@@in_transaction')&&str_contains($query,'CONNECTION_ID'))return $GLOBALS['mi_test_in_tx']?7:0;
  if(str_contains($query,'@@in_transaction'))return $GLOBALS['mi_test_in_tx']?'1':'0';
  if(str_contains($query,'information_schema.TABLES'))return 6;
  if(str_contains($query,'CONNECTION_ID()'))return 7;
  if(str_contains($query,'SELECT post_status'))return $GLOBALS['transport_post_status']??'draft';
  if(str_contains($query,'FROM wp_options'))return null;
  return 0;
 }
 function get_row($query,$output=null){
 if(str_contains($query,'mi_event_counters')){
  $counter=['confirmed_count'=>0,'waitlisted_count'=>0];
  return (defined('ARRAY_A')&&ARRAY_A===$output)?$counter:(object)$counter;
 }
 return (object)['post_status'=>$GLOBALS['transport_post_status']??'draft','post_type'=>'mi_event'];
}
 function get_col($query){return isset($GLOBALS['transport_meta']['_mi_portal_edit_version'])?[(string)$GLOBALS['transport_meta']['_mi_portal_edit_version']]:[];}
 function get_results($query){
  $rows=[];
  foreach(($GLOBALS['transport_meta']??[]) as $k=>$v){$rows[]=(object)['meta_key'=>$k,'meta_value'=>(string)maybe_serialize($v)];}
  return $rows;
 }
 function query($sql){
		$this->last_query = $sql;
  if($sql==='START TRANSACTION'){$GLOBALS['mi_test_in_tx']=true;$GLOBALS['mi_test_tx_snap']=$GLOBALS['transport_meta']??[];return 1;}
  if($sql==='COMMIT'){$GLOBALS['mi_test_in_tx']=false;$GLOBALS['mi_test_tx_snap']=null;return 1;}
  if($sql==='ROLLBACK'){$GLOBALS['mi_test_in_tx']=false;if(is_array($GLOBALS['mi_test_tx_snap']))$GLOBALS['transport_meta']=$GLOBALS['mi_test_tx_snap'];$GLOBALS['mi_test_tx_snap']=null;return 1;}
  return 1;
 }
};
function add_filter($tag,$cb,$priority=10,$args=1){$GLOBALS['mi_test_filters'][$tag][]=$cb;return true;}
function remove_filter($tag,$cb,$priority=10){$GLOBALS['mi_test_filters'][$tag]=array_values(array_filter($GLOBALS['mi_test_filters'][$tag]??[],fn($item)=>$item!==$cb));return true;}
function wp_cache_delete($key,$group=''){return true;}
function sanitize_title($title){return sanitize_key(str_replace(' ','-',(string)$title));}
function maybe_serialize($data){return is_array($data)||is_object($data)?serialize($data):$data;}
function is_wp_error($v){return $v instanceof WP_Error;}
function absint($v){return abs((int)$v);}
function sanitize_key($v){return preg_replace('/[^a-z0-9_-]/','',strtolower((string)$v));}
function sanitize_text_field($v){return trim(strip_tags((string)$v));}
function sanitize_textarea_field($v){return sanitize_text_field($v);}
function wp_unslash($v){return $v;}
function wp_timezone(){return new DateTimeZone('Europe/Rome');}
function current_time($format){return (new DateTimeImmutable('now',wp_timezone()))->format($format);}
function wp_date($format,$timestamp=null,$zone=null){return (new DateTimeImmutable('@'.($timestamp??time())))->setTimezone($zone??wp_timezone())->format($format);}
function current_user_can($cap){return true;}
function get_current_user_id(){return 1;}
function set_transient($key,$value,$ttl=0){$GLOBALS['transients'][$key]=$value;return true;}
function get_transient($key){return $GLOBALS['transients'][$key]??false;}
function delete_transient($key){unset($GLOBALS['transients'][$key]);return true;}
if(!defined('MINUTE_IN_SECONDS'))define('MINUTE_IN_SECONDS',60);
function has_action(...$args){return false;}
function remove_action(...$args){return true;}
function add_action(...$args){return true;}
function is_user_logged_in(){return true;}
function check_admin_referer(...$args){}
function wp_die($message,...$args){throw new RuntimeException($message);}
function get_post($id){return (object)['ID'=>$id,'post_type'=>'mi_event','post_status'=>$GLOBALS['transport_post_status']??'draft','post_title'=>'Prova'];}
function get_post_type($id){return 'mi_activity';}
function get_post_meta($id,$key,$single=true){return $GLOBALS['transport_meta'][$key]??'';}
function update_post_meta($id,$key,$value){
 foreach($GLOBALS['mi_test_filters']['update_post_metadata']??[] as $cb){$cb(null,$id,$key,$value);}
 $GLOBALS['transport_meta'][$key]=$value;
 return true;
}
function delete_post_meta($id,$key){
 foreach($GLOBALS['mi_test_filters']['delete_post_metadata']??[] as $cb){$cb(null,$id,$key,'');}
 unset($GLOBALS['transport_meta'][$key]);
 return true;
}
function wp_update_post($data,...$args){
 $GLOBALS['transport_writes']++;
 if(isset($GLOBALS['transport_update_error']))return $GLOBALS['transport_update_error'];
 if(defined('MI_QUICK_UPDATE_FIXTURE')) MI_Event_Post_Type::publish_revision($data['ID'], (object)['post_status'=>'publish']);
 return $data['ID'];
}
function get_post_field(...$args){return 0;}
function get_users(...$args){return [];}
function wp_generate_uuid4(){static $counter=0;return sprintf('12345678-1234-4234-8234-%012d',++$counter);}
function get_posts(...$args){return [];}
function home_url($path=''){return 'https://example.invalid'.$path;}
function add_query_arg($args,$url=null,$base=null){return is_array($args)?$url.'?'.http_build_query($args):$base.'?'.$args.'='.$url;}
function wp_safe_redirect($url){
 parse_str(parse_url($url,PHP_URL_QUERY),$query);
 $GLOBALS['rejected_field']=$query['mi_wizard_field']??'';
 $token=$query['mi_portal_notice']??'';
 $flash=$token?get_transient('mi_portal_notice_'.get_current_user_id().'_'.$token):false;
 $message=is_array($flash)?($flash['message']??$url):$url;
 $error=is_array($flash)&&!empty($flash['error']);
 if(!defined('MI_QUICK_UPDATE_FIXTURE')&&!$error&&($query['mi_portal_status']??'')!=='error'&&!isset($query['mi_wizard_field']))throw new TransportSaved($message);
 throw new TransportRejected($message);
}
if(defined('MI_QUICK_UPDATE_FIXTURE')) require __DIR__.'/../modulo-iscrizioni/includes/class-mi-event-post-type.php';
else { class MI_Event_Post_Type {const EVENT_TYPE='mi_event';const GROUP_TYPE='mi_activity';} }
if (!defined('MI_QUICK_UPDATE_FIXTURE')) { class MI_Registration_Service {static function validate_event_end(...$args){return true;}static function validate_payment_deadlines(...$args){return true;}static function ensure_published_revision($id,...$args){update_post_meta($id,'_mi_published_revision_id',1);return ['id'=>1];}} }
class MI_Access {static function can_access_event(...$args){return true;}static function can_access_activity(...$args){return true;}}
class MI_Extra_Services {static function parse($raw){return [];}}
class MI_Shortcode {static function validate_public_slug(...$args){return '';}static function save_public_slug(...$args){return true;}}
class MI_Modello_Email {static function valida_testo_portale(...$args){return true;}static function salva_testo_portale(...$args){return true;}}
require_once __DIR__.'/../modulo-iscrizioni/includes/class-mi-field-schema.php';
require_once __DIR__.'/../modulo-iscrizioni/includes/class-mi-amount.php';
require __DIR__.'/../modulo-iscrizioni/includes/class-mi-portal.php';
require __DIR__.'/../modulo-iscrizioni/includes/class-mi-group-links.php';
function transport_check($ok,$message){if(!$ok)throw new RuntimeException($message);}
function transport_save($mode,$enabled=true,$overrides=[], $tickets=[], $priorMode=null){
 $GLOBALS['transport_writes']=0;
 $GLOBALS['transport_meta']=['_mi_activity_id'=>12,'_mi_custom_participant_fields'=>[],'_mi_options'=>[
  ['code'=>'pullman-old','name'=>'Pullman precedente','category'=>'pullman','scope'=>'TICKET','price_cents'=>9900],
  ['code'=>'external','name'=>'Opzione avanzata','scope'=>'TICKET','price_cents'=>300]
 ]];
 $GLOBALS['transport_meta']['_mi_ticket_types']=$tickets;
 if($priorMode!==null)$GLOBALS['transport_meta']['_mi_pricing_mode']=$priorMode;
 $start=(new DateTimeImmutable('+4 days',wp_timezone()))->format('d/m/Y H:i');
 $close=(new DateTimeImmutable('+1 day',wp_timezone()))->format('d/m/Y H:i');
 $paymentDeadline=in_array($mode,['FIXED','CALCULATED'],true)?(new DateTimeImmutable('+2 days',wp_timezone()))->format('d/m/Y H:i'):'';
 $_SERVER['REQUEST_METHOD']='POST';
 $_POST=array_replace(['mi_portal_action'=>'create_event','event_id'=>42,'event_edit_version'=>absint(get_post_meta(42,'_mi_portal_edit_version',true)),'activity_id'=>12,'title'=>'Prova trasporti','starts_at'=>$start,'closes_at'=>$close,'pricing_mode'=>$mode,'economic_mode'=>'FULL_PAYMENT','payment_methods'=>['CASH'],'full_payment_deadline_at'=>$paymentDeadline,'fixed_price'=>'40','transport_settings_present'=>'1','bus_enabled'=>$enabled?'1':'','bus_route_code'=>['Roma'],'bus_route_id'=>['pullman-roma'],'bus_route_price'=>['15,00'],'bus_assignment_enabled'=>'1'], $overrides);
 if(isset($overrides['event_link_mode']))$GLOBALS['transport_meta']['_mi_group_links']=['corso'=>['enabled'=>true,'label'=>'Corso']];
 try {MI_Portal::handle_actions();throw new RuntimeException('Salvataggio non intercettato');}catch(TransportSaved $done){}
 return array_column($GLOBALS['transport_meta']['_mi_options'],null,'code');
}
if (defined('MI_QUICK_UPDATE_FIXTURE')||defined('MI_SAVE_COHERENCE_FIXTURE')) return;
foreach (["Uno", "Uno\nUno", " \nUno\n "] as $options) {
 try { transport_save('ZERO',false,['custom_question_label'=>['Nome','Preferenza'],'custom_question_type'=>['text','select'],'custom_question_options'=>[1=>$options]]); throw new RuntimeException('Domanda incompleta salvata'); }
 catch (TransportRejected $error) { transport_check(!$GLOBALS['transport_writes'] && $GLOBALS['rejected_field']==='custom_question_options[1]', 'La domanda deve essere respinta prima della scrittura e identificata per indice'); }
}
transport_save('ZERO',false,['custom_question_label'=>['Scelta'],'custom_question_type'=>['select'],'custom_question_options'=>["Uno\nDue"]]);
transport_check($GLOBALS['transport_meta']['_mi_custom_participant_fields'][0]['options']===['Uno','Due'],'Le opzioni distinte devono essere salvate');
$tiers=[['code'=>'adulto','price_cents'=>4000],['code'=>'ridotto','price_cents'=>1500]];
foreach(['ZERO','FIXED','CALCULATED'] as $mode){
 transport_save($mode,true,['participation_price'=>'40'],$tiers);
 transport_check($GLOBALS['transport_meta']['_mi_ticket_types']===$tiers,'Tariffe multiple sovrascritte: '.$mode);
 $saved=transport_save($mode);
 if('CALCULATED'!==$mode){transport_check(isset($saved['pullman-old'],$saved['external'])&&!isset($saved['pullman-roma']),'Opzioni gestite da WP alterate senza controlli trasporto attivi: '.$mode);continue;}
 transport_check(isset($saved['pullman-roma'],$saved['external'])&&!isset($saved['pullman-old']),'Tratte rimosse o opzioni avanzate gestite male: '.$mode.' '.json_encode($saved));
 transport_check($saved['pullman-roma']['price_cents']===($mode==='CALCULATED'?1500:0),'Supplemento pullman errato: '.$mode);
 transport_check($GLOBALS['transport_meta']['_mi_pricing_mode']===$mode,'Modalità quote modificata dal pullman: '.$mode);
 $saved=transport_save($mode,false);
 transport_check(array_keys($saved)===['external']&&$GLOBALS['transport_meta']['_mi_bus_assignment_enabled']==='0','Pullman disattivato ancora presente: '.$mode);
}
$changed=transport_save('FIXED',true,[],[],'CALCULATED');
transport_check(isset($changed['external'])&&!isset($changed['pullman-old']),'La modifica esplicita da quota calcolata non ha rimosso la tratta del wizard');
$saved=transport_save('CALCULATED',true,['bus_route_code'=>[''],'bus_route_id'=>[''],'bus_route_price'=>['0']]);
transport_check(count($saved)===2&&count(array_filter($saved,fn($o)=>($o['name']??'')==='Pullman'))===1,'Tratta gratuita senza descrizione non salvata');
foreach(['','-1','abc'] as $price){
 try{transport_save('CALCULATED',true,['bus_route_price'=>[$price]]);throw new RuntimeException('Quota non valida accettata');}
 catch(TransportRejected $e){transport_check($GLOBALS['transport_writes']===0&&str_contains($e->getMessage(),'quota valida'),'Errore quote dopo una scrittura');}
}
transport_save('ZERO',true,['event_link_mode'=>'INDIVIDUAL','group_link'=>'corso']);
transport_check($GLOBALS['transport_meta']['_mi_group_link']==='','Link individuale deve consentire di non associare categorie');
transport_save('ZERO',true,['event_link_mode'=>'PERMANENT','group_link'=>'corso']);
transport_check($GLOBALS['transport_meta']['_mi_group_link']==='corso','Link permanente esistente non associato');
try{transport_save('ZERO',true,['event_link_mode'=>'PERMANENT','group_link'=>'']);throw new RuntimeException('Categoria obbligatoria assente accettata');}
catch(TransportRejected $e){transport_check($GLOBALS['transport_writes']===0,'Categoria respinta dopo una scrittura');}
$midnight=(new DateTimeImmutable('+4 days',wp_timezone()))->setTime(0,15);
transport_save('ZERO',true,['closes_at'=>'','starts_at'=>$midnight->format('d/m/Y H:i')]);
transport_check($GLOBALS['transport_meta']['_mi_registration_closes_at']===$midnight->modify('-30 minutes')->format('Y-m-d\TH:i')&&$GLOBALS['transport_meta']['_mi_registration_closes_auto']==='1','Chiusura automatica errata nel cambio di giorno');
transport_save('ZERO',true,['closes_at'=>'','starts_at'=>$midnight->modify('+1 day')->format('d/m/Y H:i')]);
transport_check($GLOBALS['transport_meta']['_mi_registration_closes_at']===$midnight->modify('+1 day -30 minutes')->format('Y-m-d\TH:i'),'Chiusura non segue la nuova data');
transport_save('ZERO');transport_check($GLOBALS['transport_meta']['_mi_registration_closes_auto']==='0','Scadenza esplicita trattata come automatica');
$resume=new ReflectionMethod(MI_Portal::class,'draft_initial_step');
$GLOBALS['transport_meta']=['_mi_capacity'=>30];transport_check($resume->invoke(null,42)===2,'Bozza incompleta non ripresa da Date e posti');
$GLOBALS['transport_meta']+=['_mi_event_starts_at'=>'2027-11-02T12:00','_mi_registration_closes_at'=>'2027-11-01T12:00'];
transport_check($resume->invoke(null,42)===8,'Bozza completa non ripresa dal controllo finale');
echo "PASS transport save: free/fixed/calculated bus pricing, explicit removal, preserved advanced options, anonymous free route, validation before writes and draft resume.\n";

$directed = transport_save('CALCULATED', true, ['bus_route_direction'=>['return']]);
if (($directed['pullman-roma']['direction'] ?? '') !== 'return') throw new RuntimeException('Direzione della tratta persa al salvataggio');

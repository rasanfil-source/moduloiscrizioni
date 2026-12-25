<?php
// Rimozione esplicita delle domande del wizard e conservazione delle configurazioni parziali.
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
  if($sql==='ROLLBACK'){$GLOBALS['mi_test_in_tx']=false;if(is_array($GLOBALS['transport_meta']))$GLOBALS['transport_meta']=$GLOBALS['mi_test_tx_snap'];$GLOBALS['mi_test_tx_snap']=null;return 1;}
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
 if(!$error&&($query['mi_portal_status']??'')!=='error'&&!isset($query['mi_wizard_field']))throw new TransportSaved($message);
 throw new TransportRejected($message);
}
class MI_Event_Post_Type {const EVENT_TYPE='mi_event';const GROUP_TYPE='mi_activity';}
class MI_Registration_Service {static function validate_event_end(...$args){return true;}static function validate_payment_deadlines(...$args){return true;}static function ensure_published_revision($id,...$args){update_post_meta($id,'_mi_published_revision_id',1);return ['id'=>1];}}
class MI_Access {static function can_access_event(...$args){return true;}static function can_access_activity(...$args){return true;}}
class MI_Extra_Services {static function parse($raw){return [];}}
class MI_Shortcode {static function validate_public_slug(...$args){return '';}static function save_public_slug(...$args){return true;}}
class MI_Modello_Email {static function valida_testo_portale(...$args){return true;}static function salva_testo_portale(...$args){return true;}}
require_once __DIR__.'/../modulo-iscrizioni/includes/class-mi-field-schema.php';
require_once __DIR__.'/../modulo-iscrizioni/includes/class-mi-amount.php';
require __DIR__.'/../modulo-iscrizioni/includes/class-mi-portal.php';
require __DIR__.'/../modulo-iscrizioni/includes/class-mi-group-links.php';

function question_fail($message){fwrite(STDERR,"FAIL: {$message}\n");exit(1);}
function question_rows($count){
	$rows=array();
	for($i=1;$i<=$count;$i++){
		$rows[]=array('key'=>'custom_q'.$i,'label'=>'Domanda '.$i,'type'=>5===$i?'select':'text','options'=>5===$i?array('A','B'):array(),'required'=>5===$i,'retention'=>'STANDARD','max_length'=>180,'help'=>'');
	}
	return $rows;
}
function question_keys($rows){return array_column($rows,'key');}
function question_labels($rows){return array_column($rows,'label');}
function wizard_save($questions, $overrides=array()){
	$GLOBALS['transport_writes']=0;
	$GLOBALS['transport_meta']=array(
		'_mi_activity_id'=>12,
		'_mi_custom_participant_fields'=>$questions,
		'_mi_options'=>array(),
		'_mi_pricing_mode'=>'ZERO',
		'_mi_economic_mode'=>'REGISTRATION_ONLY',
		'_mi_event_starts_at'=>'2027-06-15T10:00',
		'_mi_registration_closes_at'=>'2027-06-15T09:30',
		'_mi_capacity'=>30,
		'_mi_portal_edit_version'=>1,
	);
	$start='15/06/2027 10:00';
	$_SERVER['REQUEST_METHOD']='POST';
	$_POST=array_replace(array(
		'mi_portal_action'=>'create_event',
		'event_id'=>42,
		'event_edit_version'=>1,
		'activity_id'=>12,
		'title'=>'Prova domande',
		'starts_at'=>$start,
		'closes_at'=>'',
		'pricing_mode'=>'ZERO',
		'capacity'=>30,
	), $overrides);
	try { MI_Portal::handle_actions(); throw new RuntimeException('Salvataggio non intercettato'); }
	catch (TransportSaved $done) {}
	catch (TransportRejected $error) { question_fail('Salvataggio respinto: '.$error->getMessage()); }
	return get_post_meta(42,'_mi_custom_participant_fields');
}
function wizard_questions_payload($questions, $removed_indexes=array(), $label_overrides=array()){
	$payload=array(
		'custom_question_label'=>array(),
		'custom_question_key'=>array(),
		'custom_question_type'=>array(),
		'custom_question_required'=>array(),
		'custom_question_removed'=>array(),
		'custom_question_retired_key'=>array(),
	);
	for($i=0;$i<4;$i++){
		$row=$questions[$i]??array();
		$removed=in_array($i,$removed_indexes,true);
		$payload['custom_question_label'][$i]=$removed?'':($label_overrides[$i]??($row['label']??''));
		$payload['custom_question_key'][$i]=$row['key']??'';
		$payload['custom_question_type'][$i]=$row['type']??'text';
		$payload['custom_question_required'][$i]=!empty($row['required'])?'1':'0';
		$payload['custom_question_removed'][$i]=$removed?'1':'0';
		$payload['custom_question_retired_key'][$i]='';
		if('select'===($row['type']??''))$payload['custom_question_options'][$i]=implode("\n",(array)($row['options']??array()));
	}
	return $payload;
}

$wizard=file_get_contents(__DIR__.'/../modulo-iscrizioni/templates/portal-wizard.php');
$js=file_get_contents(__DIR__.'/../modulo-iscrizioni/assets/portal.js');
if(false!==strpos($wizard,'custom_questions_present')) question_fail('Il wizard non deve introdurre custom_questions_present come unica distinzione.');
if(false===strpos($wizard,'custom_question_removed')) question_fail('Il wizard deve continuare a inviare custom_question_removed.');
if(false===strpos($wizard,'custom_question_retired_key')) question_fail('Il wizard deve inviare la chiave ritirata quando una domanda rimossa viene sostituita nello stesso riquadro.');
if(false===strpos($js,'data-mi-question-removed')) question_fail('Il JavaScript del portale deve continuare a marcare la rimozione esplicita.');
if(false===strpos($js,'data-mi-question-retired-key')) question_fail('Il JavaScript del portale deve ritirare la chiave precedente quando si riscrive una domanda rimossa.');

$one=question_rows(1);
$saved=wizard_save($one, wizard_questions_payload($one, array(0)));
if($saved) question_fail('La rimozione dell’unica domanda deve cancellarla.');

$three=question_rows(3);
$saved=wizard_save($three, wizard_questions_payload($three, array(1)));
if(question_keys($saved)!==array('custom_q1','custom_q3') || question_labels($saved)!==array('Domanda 1','Domanda 3')) question_fail('La rimozione della seconda di tre domande deve conservare ordine e identificativi delle rimanenti.');

$four=question_rows(4);
$saved=wizard_save($four, wizard_questions_payload($four, array(3)));
if(question_keys($saved)!==array('custom_q1','custom_q2','custom_q3')) question_fail('La rimozione dell’ultima di quattro domande non è stata applicata.');

$seven=question_rows(7);
$saved=wizard_save($seven, wizard_questions_payload($seven, array(1)));
if(question_keys($saved)!==array('custom_q1','custom_q3','custom_q4','custom_q5','custom_q6','custom_q7')) question_fail('La rimozione della seconda di sette domande deve lasciare le altre sei, comprese quelle oltre la quarta.');
if(($saved[3]['options']??null)!==array('A','B') || empty($saved[3]['required'])) question_fail('La quinta domanda deve conservare opzioni e obbligatorietà dopo la rimozione della seconda.');

$saved=wizard_save($seven, wizard_questions_payload($seven, array(0,1,2,3)));
if(question_keys($saved)!==array('custom_q5','custom_q6','custom_q7')) question_fail('La rimozione di tutte le domande visibili deve conservare quelle oltre la quarta.');

$payload=wizard_questions_payload($three, array(1));
$payload['custom_question_label'][3]='Domanda nuova';
$payload['custom_question_key'][3]='';
$saved=wizard_save($three, $payload);
if(question_labels($saved)!==array('Domanda 1','Domanda 3','Domanda nuova')) question_fail('Rimuovere una domanda e aggiungerne una nuova deve conservare le rimanenti e accodare la nuova.');
if(in_array('custom_q2', question_keys($saved), true)) question_fail('La domanda rimossa non deve essere ripristinata quando se ne aggiunge una nuova.');
if('custom_q1'!==($saved[0]['key']??'') || 'custom_q3'!==($saved[1]['key']??'')) question_fail('Gli identificativi delle domande rimaste devono restare invariati.');

$saved=wizard_save($three, wizard_questions_payload($three));
if(question_keys($saved)!==array('custom_q1','custom_q2','custom_q3')) question_fail('Un salvataggio che reinvia tutte le domande deve conservarle.');

$saved=wizard_save($seven, array('title'=>'Solo titolo'));
if(question_keys($saved)!==question_keys($seven) || question_labels($saved)!==question_labels($seven)) question_fail('Un salvataggio parziale che omette la sezione domande deve conservare tutte e sette le domande.');

$payload=wizard_questions_payload($seven);
unset($payload['custom_question_label'][1], $payload['custom_question_key'][1], $payload['custom_question_removed'][1]);
$payload['custom_question_label']=array_values($payload['custom_question_label']);
$payload['custom_question_key']=array_values($payload['custom_question_key']);
$saved=wizard_save($seven, $payload);
if(!in_array('custom_q2', question_keys($saved), true)) question_fail('L’omissione accidentale di una domanda senza marcatura di rimozione deve conservarla.');

$saved=wizard_save($three, wizard_questions_payload($three, array(), array(1=>'Domanda 2 aggiornata')));
if(($saved[1]['key']??'')!=='custom_q2' || ($saved[1]['label']??'')!=='Domanda 2 aggiornata') question_fail('La sola modifica dell’etichetta deve conservare la chiave originale.');

$payload=wizard_questions_payload($three);
$payload['custom_question_label'][1]='Domanda sostituta';
$payload['custom_question_key'][1]='';
$payload['custom_question_removed'][1]='0';
$payload['custom_question_retired_key'][1]='custom_q2';
$saved=wizard_save($three, $payload);
if(in_array('custom_q2', question_keys($saved), true)) question_fail('Una nuova domanda nello stesso riquadro non deve ereditare la chiave della domanda rimossa.');
if(question_labels($saved)!==array('Domanda 1','Domanda sostituta','Domanda 3')) question_fail('La sostituzione nello stesso riquadro deve conservare le altre domande e inserire la nuova.');
if(($saved[0]['key']??'')!=='custom_q1' || ($saved[2]['key']??'')!=='custom_q3') question_fail('Le domande non sostituite devono conservare gli identificativi.');
$replacement_key=$saved[1]['key']??'';
if(!$replacement_key || $replacement_key==='custom_q2' || !preg_match('/^custom_[a-z0-9_-]+$/', $replacement_key)) question_fail('La domanda sostitutiva deve ricevere una chiave nuova.');

$payload=wizard_questions_payload($three);
$payload['custom_question_label'][1]='Domanda sostituta';
$payload['custom_question_key'][1]='custom_q2';
$payload['custom_question_removed'][1]='0';
$payload['custom_question_retired_key'][1]='custom_q2';
$saved=wizard_save($three, $payload);
if(in_array('custom_q2', question_keys($saved), true)) question_fail('Anche se la chiave ritirata viene reinviata, la nuova domanda non deve riusarla.');

$after_remove=question_rows(3);
array_splice($after_remove, 1, 1);
$payload=wizard_questions_payload($after_remove);
$payload['custom_question_label'][2]='Domanda sostituta';
$payload['custom_question_key'][2]='';
$saved=wizard_save($after_remove, $payload);
if(question_labels($saved)!==array('Domanda 1','Domanda 3','Domanda sostituta')) question_fail('Dopo un salvataggio intermedio la nuova domanda deve accodarsi senza recuperare quella rimossa.');
if(in_array('custom_q2', question_keys($saved), true) || ($saved[2]['key']??'')==='custom_q2') question_fail('Dopo il salvataggio intermedio la nuova domanda non deve usare la chiave storica.');

$payload=wizard_questions_payload($three, array(1));
if($payload['custom_question_removed'][1]!=='1' || $payload['custom_question_key'][1]!=='custom_q2') question_fail('La rimozione deve marcare il riquadro e conservare la chiave finché non viene riscritto.');
$saved=wizard_save($three, $payload);
if(question_keys($saved)!==array('custom_q1','custom_q3')) question_fail('Un nuovo salvataggio dopo la rimozione deve applicare i flag di rimozione.');

echo "PASS rimozione domande del portale: rimozione esplicita, domande oltre la quarta e salvataggio parziale.\n";

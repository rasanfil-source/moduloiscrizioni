<?php
define('ABSPATH', __DIR__); define('ARRAY_A','ARRAY_A'); define('MINUTE_IN_SECONDS',60);
class Redirected extends Exception {}
function is_user_logged_in(){return true;}
function current_user_can($cap){return array_key_exists($cap,$GLOBALS['test_caps']??[])?$GLOBALS['test_caps'][$cap]:($GLOBALS['test_cap_default']??true);}
function check_admin_referer($a,$b){if(empty($GLOBALS['nonce']))throw new Exception('nonce');}
function sanitize_key($s){return strtolower(preg_replace('/[^a-zA-Z0-9_-]/','',$s));}
function sanitize_textarea_field($s){return strip_tags($s);}
function sanitize_text_field($s){return strip_tags($s);}
function sanitize_email($s){return filter_var($s,FILTER_SANITIZE_EMAIL);}
function is_email($s){return filter_var($s,FILTER_VALIDATE_EMAIL);}
function esc_html($s){return htmlspecialchars($s,ENT_QUOTES,'UTF-8');}
function wp_unslash($v){return $v;}
function absint($v){return abs((int)$v);}
function get_current_user_id(){return 7;}
function get_user_by($field,$id){return (object)['ID'=>$id,'roles'=>$GLOBALS['test_roles']??[]];}
function get_transient($k){return $GLOBALS['transients'][$k]??false;}
function set_transient($k,$v,$ttl){$GLOBALS['transients'][$k]=$v;return true;}
function delete_transient($k){unset($GLOBALS['transients'][$k]);}
function get_option($k,$default=[]){return $default;}
function get_post_status($id){return $GLOBALS['audit_post_status'] ?? 'publish';}
function wp_generate_password(){return 'testtoken';}
function wp_json_encode($v){return json_encode($v);}
function add_query_arg(...$args){return 'https://example.invalid/?'.http_build_query(is_array($args[0])?$args[0]:[$args[0]=>$args[1]]);}
function get_permalink(){return 'https://example.invalid/';}
function get_posts($query=[]){$GLOBALS['event_query']=$query;return $GLOBALS['fixture_events']??[];}
function home_url(){return 'https://example.invalid/';}
function wp_safe_redirect($u){throw new Redirected($u);}
function is_wp_error($v){return false;}
class MI_Access{static function is_suspended(){return false;}static function can_access_event($id){return true;}static function can_access_activity($id,$user=0){return in_array((int)$id,$GLOBALS['assigned_groups']??[],true);}static function activity_ids(){return $GLOBALS['assigned_groups']??[];}static function event_ids(){return 'ALL';}}
class MI_Payment_Ledger{static function positions($rows){return [1=>['paid'=>0,'balance'=>100,'effective_paid'=>0,'effective_balance'=>100,'managed'=>true]];}}
class MI_Spedizione_Email{
 static $calls=[]; static $mode='OPERATIVO';
 static function modalita(){return self::$mode;}
 static function accoda_comunicazione_operativa($p){self::$calls[]=$p;return ['count'=>1,'mode'=>self::$mode,'outbox_id'=>99];}
 static function spedisci_coda($id){throw new Exception('HTTP request must never wait for Google');}
 static function stato_nuova_email($s){return 'TEST_PENDING';}
 static function destinatario_evento($id){return 'group@example.invalid';}
}
class MI_Email_Jobs {
 static function render_scheduled(){}
 static function enqueue($p){$r=MI_Spedizione_Email::accoda_comunicazione_operativa($p);$r['job_id']=str_repeat('b',64);return $r;}
 static function render_progress($id){}
}
class FakeDB{public $prefix='wp_',$last_error='';public $email='a@example.invalid';function prepare($s,...$args){return $s;}function get_row(){return ['status'=>'SENT','last_error'=>''];}function get_results(){return [['id'=>1,'order_code'=>'A','buyer_email'=>$this->email,'total_cents'=>100,'economic_mode'=>'MANAGED']];}}
$wpdb=new FakeDB();$nonce=true;$transients=[];
require __DIR__.'/../modulo-iscrizioni/includes/class-mi-portal.php';
require __DIR__.'/../modulo-iscrizioni/includes/class-mi-modello-email.php';
$handler=new ReflectionMethod('MI_Portal','handle_communication_action');
function run_action(){global $handler;try{$handler->invoke(null);}catch(Redirected $e){}}
$_POST=['event_id'=>1,'template_type'=>'PRE_DEPARTURE_REMINDER','message'=>'**Ore 8**','subject'=>'Ritrovo aggiornato'];
run_action(); if(MI_Spedizione_Email::$calls)throw new Exception('Preview sent mail');
$draft=$transients['mi_comm_7_testtoken'];
if(($draft['subject']??'')!=='Ritrovo aggiornato')throw new Exception('Subject lost while creating preview');
$_POST=['communication_token'=>'testtoken']; run_action();
if(count(MI_Spedizione_Email::$calls)!==1 || !MI_Spedizione_Email::$calls[0]['allow_operational'] || MI_Spedizione_Email::$calls[0]['subject']!=='Ritrovo aggiornato')throw new Exception('Confirmation failed or subject lost');
run_action();if(count(MI_Spedizione_Email::$calls)!==1)throw new Exception('Replay accepted');
$transients['mi_comm_7_testtoken']=$draft;$wpdb->email='changed@example.invalid';run_action();
if(count(MI_Spedizione_Email::$calls)!==1)throw new Exception('Changed recipients accepted');
$wpdb->email='a@example.invalid';MI_Spedizione_Email::$mode='PROVA';run_action();
if(count(MI_Spedizione_Email::$calls)!==1)throw new Exception('Changed mode accepted');
$nonce=false;try{run_action();throw new Exception('Invalid nonce accepted');}catch(Exception $e){if($e->getMessage()!=='nonce')throw $e;}
$html=MI_Modello_Email::formatta_comunicazione("**Ore 8**\n*puntuali*\n- acqua\n- pranzo\n<script>alert(1)</script>");
foreach(['<strong>Ore 8</strong>','<em>puntuali</em>','<ul><li>acqua</li><li>pranzo</li></ul>','&lt;script&gt;'] as $part)if(!str_contains($html,$part))throw new Exception('Formatting failed: '.$part);
if(str_contains($html,'<script>'))throw new Exception('Unsafe HTML');
echo "PASS: preview does not send; confirmation; replay; recipient/mode changes; nonce; safe formatting.\n";
$nonce=true;MI_Spedizione_Email::$mode='OPERATIVO';$transients['mi_comm_7_testtoken']=$draft;MI_Spedizione_Email::$calls=[];
$_POST=['communication_token'=>'testtoken','communication_test'=>'1','communication_test_request'=>str_repeat('a',32),'communication_test_recipient'=>'chosen@example.invalid'];
for($i=0;$i<2;$i++){
 try{$handler->invoke(null);}catch(Redirected $e){if(!str_contains($e->getMessage(),'mi_comm_preview=testtoken'))throw new Exception('Test lost preview');}
}
if(!isset($transients['mi_comm_7_testtoken'])||$transients['mi_comm_7_testtoken']['subject']!=='Ritrovo aggiornato')throw new Exception('Test consumed draft or lost subject');
if(count(MI_Spedizione_Email::$calls)!==2||MI_Spedizione_Email::$calls[0]['communication_id']!==MI_Spedizione_Email::$calls[1]['communication_id']||MI_Spedizione_Email::$calls[0]['subject']!=='Ritrovo aggiornato')throw new Exception('Duplicate POST changed idempotency key or lost subject');
if(MI_Spedizione_Email::$calls[0]['allow_operational']||!MI_Spedizione_Email::$calls[0]['test_only']||count(MI_Spedizione_Email::$calls[0]['recipients'])!==1)throw new Exception('Test scope escaped');
echo "PASS: test preserves preview and draft; duplicate POST retains queue key; targeted test only.\n";
function esc_attr($s){return esc_html($s);}
function esc_url($s){return $s;}
function esc_textarea($s){return esc_html($s);}
function get_the_title($id){return 'Evento di prova';}
function get_post_meta($id,$key,$single=true){return $key==='_mi_event_starts_at'?'2099-12-31T12:00':($key==='_mi_activity_id'?12:'');}
function wp_date($format){return '2026-11-09';}
function wp_timezone(){return new DateTimeZone('Europe/Rome');}
function current_time(...$args){return 1794182400;}
function wp_nonce_field(...$args){}
function wp_create_nonce(...$args){return 'nonce';}
function admin_url($path){return 'https://example.invalid/wp-admin/'.$path;}
function selected($a,$b,$echo=false){return (string)$a===(string)$b?'selected="selected"':'';}
class MI_Event_Post_Type{const EVENT_TYPE='mi_event';const GROUP_TYPE='mi_activity';}
$fixture_events=[(object)['ID'=>1,'post_title'=>'Evento di prova']];
$transients['mi_comm_7_testtoken']['template_type']='BALANCE_REMINDER';
$transients['mi_comm_7_testtoken']['message']='Testo personalizzato da conservare';
$_GET=['mi_comm_edit'=>'testtoken'];
$view=new ReflectionMethod('MI_Portal','communications_view');ob_start();$view->invoke(null);$html=ob_get_clean();
if(!str_contains($html,'Testo personalizzato da conservare</textarea>')||!preg_match('/value="BALANCE_REMINDER"[^>]*selected="selected"/',$html)||!str_contains($html,'name="subject" maxlength="180" value="Ritrovo aggiornato"')||preg_match('/<label data-mi-communication-subject hidden>/',$html))throw new Exception('Editing lost type, subject or message');
if(isset($event_query['meta_query'])||empty($event_query['update_post_meta_cache'])||str_contains($html,'data-mi-event-period="past"'))throw new Exception('Heavy metadata joins or eagerly rendered history');
$_GET=['mi_comm_preview'=>'testtoken'];ob_start();$view->invoke(null);$html=ob_get_clean();
if(!str_contains($html,'mi_comm_edit=testtoken')||!str_contains($html,'communication_test_request')||!str_contains($html,'Oggetto: Ritrovo aggiornato'))throw new Exception('Preview lacks editing/request identity or subject');
if(!str_contains($html,'name="communication_start" max="9999-12-31T23:59"'))throw new Exception('Missing four-digit year limit');
$before_calls=count(MI_Spedizione_Email::$calls);
$_POST=['communication_token'=>'testtoken','communication_start'=>'202699-11-24T18:00'];
run_action();
if(count(MI_Spedizione_Email::$calls)!==$before_calls || !isset($transients['mi_comm_7_testtoken']))throw new Exception('Invalid year queued or consumed draft');
echo "PASS: editing preserves event, type and custom text; history deferred; preview links to same draft.\n";
$GLOBALS['audit_post_status']='draft';
ob_start();$view->invoke(null);$html=ob_get_clean();
if(str_contains($html,'<strong>Invio ai destinatari reali</strong>')||!str_contains($html,'<strong>Solo preparazione, senza invio</strong>'))throw new Exception('Draft preview announces real delivery');
echo "PASS: draft preview consistently announces preparation without delivery.\n";
// The actual Messages form and preview must show the same neutral presets as delivery.
$_GET=[];ob_start();$view->invoke(null);$form=ob_get_clean();
if(!str_contains($form,'<label data-mi-communication-subject>Oggetto dell’email')||str_contains($form,'data-mi-communication-subject hidden'))throw new Exception('Subject field not available for the selected message');
preg_match_all('/<option value="(PRE_DEPARTURE_REMINDER|PARTICIPATION_CANCELLATION_REMINDER|BALANCE_REMINDER)"[^>]*data-mi-message="([^"]*)"/', $form, $presets, PREG_SET_ORDER);
if(count($presets)!==3)throw new Exception('Messages presets missing');
foreach($presets as $preset){
 $text=html_entity_decode($preset[2],ENT_QUOTES|ENT_HTML5,'UTF-8');
 if($text!==MI_Modello_Email::default_communication_message($preset[1])||preg_match('/\b(tua|tuo|ti|puoi|leggi|contatta)\b/iu',$text))throw new Exception('Messages preset differs or uses familiar tone: '.$preset[1]);
}
$legacy='Ti ricordiamo che per la tua iscrizione a {{evento.titolo}} resta da versare il saldo.';
$transients['mi_comm_7_testtoken']['message']=$legacy;
$_GET=['mi_comm_edit'=>'testtoken'];ob_start();$view->invoke(null);$form=ob_get_clean();
if(!str_contains($form,'Per l’iscrizione a {{evento.titolo}} resta da versare il saldo.</textarea>'))throw new Exception('Legacy draft still shown with familiar tone');
$_GET=['mi_comm_preview'=>'testtoken'];ob_start();$view->invoke(null);$preview=ob_get_clean();
if(!str_contains($preview,'Per l’iscrizione a {{evento.titolo}} resta da versare il saldo.')||str_contains($preview,'Ti ricordiamo'))throw new Exception('Legacy preview differs from neutral draft');
if($transients['mi_comm_7_testtoken']['message']!==$legacy)throw new Exception('Rendering overwrote stored draft');
echo "PASS: Messaggi, tre testi precompilati impersonali, bozze storiche e anteprima coerenti senza sovrascrittura.\n";
$transients['mi_comm_7_testtoken']=array_merge($draft,['template_type'=>'SIMILAR_EVENTS_INVITE','recipient_source'=>'group','future_only'=>false,'message'=>'Invito di prova','event_id'=>1]);
$_GET=['mi_comm_edit'=>'testtoken'];ob_start();$view->invoke(null);$form=ob_get_clean();
preg_match('/<select name="future_only">(.*?)<\/select>/s',$form,$audienceSelect);
preg_match_all('/<option value="(?:0|1|group)"[^>]*selected="selected"/',$audienceSelect[1]??'',$selectedAudiences);
if(count($selectedAudiences[0])!==1||!preg_match('/<option value="0"[^>]*disabled/',$audienceSelect[1]??'')||!str_contains($form,'Senza filtro (non disponibile per inviti)')||!str_contains($form,'Tutti gli interessati del gruppo'))throw new Exception('Destinatari invito non hanno un’unica scelta o le opzioni non sono chiare');
$transients['mi_comm_7_testtoken']=array_merge($draft,['template_type'=>'SIMILAR_EVENTS_INVITE','recipient_source'=>'event','future_only'=>true,'message'=>'Invito di prova','event_id'=>1]);
$_GET=['mi_comm_preview'=>'testtoken'];ob_start();$view->invoke(null);$preview=ob_get_clean();
if(!str_contains($preview,'collegamento personale per revocare il consenso'))throw new Exception('Anteprima invito omette la nota automatica di revoca');
$auth=new ReflectionMethod('MI_Portal','can_manage_group_contacts');$auth->setAccessible(true);$GLOBALS['test_cap_default']=false;$GLOBALS['test_caps']=[];
$GLOBALS['test_roles']=['mi_assigned_event_manager'];$GLOBALS['assigned_groups']=[12];if($auth->invoke(null,12))throw new Exception('Gestore evento può accedere alla rubrica completa');
$GLOBALS['test_roles']=['mi_group_manager'];if(!$auth->invoke(null,12)||$auth->invoke(null,13))throw new Exception('Gestore gruppo esce dal proprio ambito assegnato');
$GLOBALS['test_roles']=['mi_registration_manager'];$GLOBALS['test_caps']=['mi_manage_groups'=>true];if(!$auth->invoke(null,13))throw new Exception('Gestore iscrizioni non può gestire i contatti globali');
$GLOBALS['test_cap_default']=true;$GLOBALS['test_caps']=[];$GLOBALS['test_roles']=[];
echo "PASS: audience inviti, nota di revoca in anteprima e permessi rubrica limitati al gruppo assegnato.\n";

<?php
// Simula errori nel servizio applicativo delle iscrizioni, senza servizi remoti o dati personali.
define('ABSPATH', __DIR__); define('ARRAY_A', 'ARRAY_A'); define('MI_VERSION', 'test');
define('DAY_IN_SECONDS',86400); define('HOUR_IN_SECONDS',3600);
class WP_Error { public function __construct(public $code, public $message, public $data=null) {} }
function is_wp_error($v){return $v instanceof WP_Error;}
function absint($v){return abs((int)$v);}
function sanitize_key($v){return strtolower((string)$v);}
function sanitize_text_field($v){return trim((string)$v);}
function sanitize_textarea_field($v){return trim((string)$v);}
function sanitize_email($v){return $v;}
function is_email($v){return str_contains($v,'@');}
function wp_json_encode($v){return json_encode($v);}
function wp_salt($scheme='auth'){return 'synthetic-registration-test-only-'.$scheme;}
function wp_timezone(){return new DateTimeZone('Europe/Rome');}
function current_time(...$args){return gmdate('Y-m-d H:i:s');}
function get_the_title($id){return 'Evento sintetico';}
function get_option($key,$default=false){return $GLOBALS['test_options'][$key]??$default;}
function update_option($key,$value,$autoload=false){$GLOBALS['test_options'][$key]=$value;return true;}
function esc_html($v){return htmlspecialchars($v,ENT_QUOTES,'UTF-8');}
function get_post_status($id){return 'publish';}
function get_post($id){return (object)['post_type'=>((int)$id===9?'activity':'event'),'post_status'=>'publish'];}
function get_post_type($id){return (int)$id===9?'activity':'event';}
function wp_list_pluck($rows,$key){return array_column($rows,$key);}
function get_post_meta($id,$key,...$args){if($key==='_mi_event_starts_at')return $GLOBALS['event_start_test']??'';if($key==='_mi_activity_id')return $GLOBALS['test_activity_id']??'';return $key==='_mi_event_cancellation_job'&&!empty($GLOBALS['cancellation_pending'])?['recipients'=>[]]:'';}
function wp_next_scheduled(...$args){return false;}
function get_transient($key){return 0;}
function set_transient(...$args){return true;}
function wp_schedule_single_event(...$args){if($GLOBALS['fail_schedule'])throw new RuntimeException('cron unavailable');}
class MI_Event_Post_Type {const EVENT_TYPE='event';const GROUP_TYPE='activity';}
class MI_Group_Contacts {
 static $token_creations=0;
 static function consent_text($activity){return 'Consenso per '.$activity;}
 static function enqueue_registration(...$args){return true;}
 static function process_pending(...$args){return 0;}
 static function reactivation_token_for_registration(...$args){if(empty($GLOBALS['test_marketing_suppressed']))return '';self::$token_creations++;return str_repeat('r',64);}
 static function add_reactivation_link($snapshot,$token){$url='https://example.invalid/?mi_group_reactivate='.$token;$snapshot['html']=($snapshot['html']??'').$url;$snapshot['testo']=($snapshot['testo']??'').$url;return $snapshot;}
}
class MI_Travel {
 static function local_timestamp($start){return strtotime($start);}
 static function config($id){return ['enabled'=>false,'instructions'=>'','price_mode'=>'FIXED','price_cents'=>0,'deadline'=>''];}
 static function validate_people($event,$people,$raw,$email,$booking=null){return $people;}
 static function pending_people($people){return false;}
 static function needs_ride_locked($registration){return false;}
 static function accepting_requests($event){return false;}
 static function save_locked($event,$registration,$people){return true;}
 static function booking_cards($snapshot,$event,$registration){return $snapshot;}
 static function confirmation_email($snapshot,$event,$registration){return $snapshot;}
 static function maintain_locked($id){return true;}
 static function maintain($id){if(!empty($GLOBALS['fail_post_commit_travel']))throw new RuntimeException('post-commit travel failure');}
}
class MI_Field_Schema {
 static function relay_only_keys($fields){return [];}
 static function validate_answers(...$args){return [];}
 static function normalize_phone($value){return $value;}
}
class MI_Portal {static function participant_cancel_url(...$args){return 'https://example.invalid/cancel';}}
class MI_Modello_Email {
 static function stile_risolto(...$args){return [];}
 static function valori_ordine(...$args){return [];}
 static function crea_istantanea(...$args){return [];}
 static function crea_istantanea_lista_attesa(...$args){return [];}
 static function crea_istantanea_nuova_iscrizione_segreteria(...$args){return [];}
 static function crea_istantanea_annullamento_partecipazione_segreteria(...$args){return [];}
 static function crea_istantanea_annullamento_partecipazione_iscritto(...$args){$GLOBALS['cancellation_email_args']=$args;return ['attivo'=>true,'testo'=>'Conferma singola partecipazione'];}
 static function crea_istantanea_annullamento_iscrizione_iscritto(...$args){return [];}
 static function crea_istantanea_istituzionale(...$args){return [];}
}
class MI_Spedizione_Email {
 static $new_status='PENDING';
 static function stato_nuova_email($v){return self::$new_status;}
 static function destinatario_evento($id){return 'test@example.invalid';}
 static function email_da_spedire($v){return $v==='PENDING';}
 static function pianifica_spedizione(){if($GLOBALS['fail_schedule'])throw new RuntimeException('mail cron unavailable');}
}
require __DIR__.'/../modulo-iscrizioni/includes/class-mi-payment-people.php';
require __DIR__.'/../modulo-iscrizioni/includes/class-mi-registration-service.php';

class FaultDatabase {
 public $prefix='wp_', $last_error='', $insert_id=0, $failure='', $commits=0, $writes=0, $registration=null, $snapshot=null, $outboxRows=[], $lockEvents=[];
 public $eventConfirmed=0, $typeConfirmed=0, $waitlisted=2;
 function prepare($sql,...$args){foreach($args as $v)$sql=preg_replace('/%[ds]/',is_int($v)?(string)$v:"'".$v."'",$sql,1);return $sql;}
 function query($sql){
  $this->last_error='';
  if(in_array($sql,['START TRANSACTION','COMMIT','ROLLBACK'],true))$this->lockEvents[]=$sql;
  if($sql===$this->failure){$this->last_error='injected';return false;}
  if($sql==='START TRANSACTION')$this->snapshot=[$this->registration,$this->writes];
  elseif($sql==='ROLLBACK'&&$this->snapshot!==null){[$this->registration,$this->writes]=$this->snapshot;$this->snapshot=null;}
  elseif($sql==='COMMIT'){$this->commits++;$this->snapshot=null;}
  elseif(str_starts_with($sql,'UPDATE'))$this->writes++;
  return 1;
 }
 function get_row($sql,$mode){
  $this->last_error='';
  if(str_contains($sql,'mi_event_revisions'))return ['id'=>1,'revision_number'=>1,'config_hash'=>'test','config_json'=>json_encode($GLOBALS['event'])];
  if($this->failure==='public_event_count' && str_contains($sql,'mi_event_counters')){$this->last_error='injected';return null;}
  if(str_contains($sql,'mi_booking_codes'))return ['prefix'=>'TEST','sequence'=>0];
  if($this->failure==='concurrent'&&str_contains($sql,'mi_event_counters')&&str_contains($sql,'FOR UPDATE')){
   $this->registration=['id'=>7,'order_code'=>'TEST7','status'=>'CONFIRMED','workspace_status'=>'SYNCED','economic_mode'=>'REGISTRATION_ONLY','total_cents'=>0,'initial_due_cents'=>0,'balance_cents'=>0,'payment_methods_json'=>'[]'];
   $hash=(new ReflectionMethod(MI_Registration_Service::class,'registration_request_hash'))->invoke(null,$GLOBALS['payload']);
   $this->registration['snapshot_json']=json_encode(['request_hash'=>$hash]);
   $this->snapshot=[$this->registration,0];
   return ['confirmed_count'=>10,'waitlisted_count'=>0];
  }
  if($this->failure==='event_lock'&&str_contains($sql,'mi_event_counters')&&str_contains($sql,'FOR UPDATE')){$this->last_error='injected';return null;}
  if(str_contains($sql,'mi_ticket_counters')&&str_contains($sql,'FOR UPDATE')&&$this->failure==='ticket_lock'){$this->last_error='injected';return null;}
  if(str_contains($sql,'mi_event_counters')||str_contains($sql,'mi_ticket_counters'))return ['event_id'=>42,'confirmed_count'=>str_contains($sql,'mi_event_counters')?$this->eventConfirmed:$this->typeConfirmed,'waitlisted_count'=>$this->waitlisted];
  if(str_contains($sql,'mi_travel'))return null;
  if(str_contains($sql,'mi_participants'))return ['id'=>1,'registration_id'=>1,'ticket_type_code'=>'a','first_name'=>'Persona','last_name'=>'Test','status'=>'ACTIVE'];
  if(str_contains($sql,'mi_registrations'))return $this->registration;
  throw new RuntimeException('Unexpected row query: '.$sql);
 }
 function get_results($sql,$mode){
  $this->last_error='';
  if(str_contains($sql,'SELECT participant_id,state,companion_of FROM wp_mi_travel'))return [];
  if($this->failure==='public_ticket_count' && str_contains($sql,'mi_ticket_counters')){$this->last_error='injected';return [];}
  if(str_contains($sql,'mi_ticket_counters')){if($this->failure==='type_read'&&str_contains($sql,'FOR UPDATE'))$this->last_error='injected';return [];}
  if(str_contains($sql,'mi_registrations')){if($this->failure==='candidate_read')$this->last_error='injected';return [];}
  if(str_contains($sql,'mi_participants')){
   if($this->failure==='people_read'){$this->last_error='injected';return [];}
   return [['ticket_type_code'=>'a','quantity'=>2]];
  }
  throw new RuntimeException('Unexpected list query: '.$sql);
 }
 function get_var($sql){
  $this->last_error='';
  if(str_contains($sql,'GET_LOCK')){$this->lockEvents[]='GET_LOCK';return 1;}
  if(str_contains($sql,'RELEASE_LOCK')){$this->lockEvents[]='RELEASE_LOCK';return 1;}
  if(str_contains($sql,'COUNT(*)')){if($this->failure==='people_count'){$this->last_error='injected';return null;}return 1;}
  if(str_contains($sql,'waitlist_partial_type IS NOT NULL'))return null;
  return 42;
 }
 function get_col($sql){$this->last_error='';return [];}
 function insert($table,$data,...$args){if($table==='wp_mi_email_outbox'&&strlen($data['template_type'])>40)return false;if($this->failure==='outbox'&&$table==='wp_mi_email_outbox')return false;$this->writes++;$this->insert_id++;if($table==='wp_mi_email_outbox')$this->outboxRows[]=$data;
  if($table==='wp_mi_registrations')$this->registration=$data+['id'=>$this->insert_id,'workspace_status'=>'PENDING'];return 1;
 }
 function delete($table,$where,...$args){$this->last_error='';return 1;}
 function update($table,$data,...$args){$this->last_error='';$this->writes++;if($table==='wp_mi_registrations')$this->registration=array_replace($this->registration,$data);return 1;}
}
$event=['id'=>42,'title'=>'Evento sintetico','capacity'=>10,'opens_at'=>'','closes_at'=>'2099-01-01T12:00','pricing_mode'=>'ZERO','economic_mode'=>'REGISTRATION_ONLY','waitlist_enabled'=>false,'ticket_types'=>[['code'=>'a','name'=>'Quota','price_cents'=>0,'max_per_order'=>4,'capacity'=>10]],'participant_fields'=>[],'options'=>[],'privacy_url'=>'https://example.invalid/privacy','privacy_policy_version'=>'1','privacy_consent_id'=>'privacy-test'];
$payload=['tickets'=>['a'=>1],'participants'=>[['ticket_type_code'=>'a','ticket_index'=>1,'first_name'=>'Persona','last_name'=>'Test']],'buyer'=>['first_name'=>'Persona','last_name'=>'Test','email'=>'test@example.invalid','phone'=>'+39 3330000000'],'privacy_accepted'=>true];
$stored=['id'=>1,'event_id'=>42,'status'=>'WAITLISTED','capacity_released_at'=>null,'total_qty'=>2,'total_cents'=>0,'economic_mode'=>'REGISTRATION_ONLY','order_code'=>'TEST1','buyer_first_name'=>'Persona','buyer_last_name'=>'Test','buyer_email'=>'test@example.invalid'];
$failures=[];
function check_case($condition,$label){global $failures;if(!$condition)$failures[]=$label;echo ($condition?'PASS: ':'FAIL: ').$label."\n";}
foreach(['public_event_count','public_ticket_count'] as $failure){
 $wpdb=new FaultDatabase();$wpdb->failure=$failure;
 $result=MI_Registration_Service::public_event(42);
 check_case(is_wp_error($result)&&$result->code==='mi_availability_unavailable'&&$result->data['status']===503,$failure);
}
foreach(['START TRANSACTION','COMMIT','ticket_lock','scheduler','none'] as $failure){
 $wpdb=new FaultDatabase();$wpdb->failure=$failure;$GLOBALS['fail_schedule']=$failure==='scheduler';
 $result=MI_Registration_Service::create(42,$payload,'synthetic-request-0001',false,'TEST',true);
 $success=in_array($failure,['scheduler','none'],true);
 check_case($success?!is_wp_error($result)&&$wpdb->commits===1:is_wp_error($result)&&$wpdb->writes===0,'create '.$failure.(is_wp_error($result)?' ['.$result->code.']':''));
}
$transition=new ReflectionMethod(MI_Registration_Service::class,'transition_registration_status');
$wpdb=new FaultDatabase();$wpdb->failure='concurrent';$GLOBALS['fail_schedule']=false;
$result=MI_Registration_Service::create(42,$payload,'synthetic-request-0001',false,'TEST',true);
check_case(!is_wp_error($result)&&!empty($result['replayed'])&&$result['order_code']==='TEST7'&&$wpdb->writes===0,'concurrent replay after last seat was committed');
foreach(['START TRANSACTION','COMMIT','people_read','event_lock','ticket_lock','scheduler','none','post_commit_travel'] as $failure){
 $wpdb=new FaultDatabase();$wpdb->registration=$stored;$wpdb->failure=$failure;$GLOBALS['fail_schedule']=$failure==='scheduler';
 $GLOBALS['fail_post_commit_travel']=$failure==='post_commit_travel';
 $result=$transition->invoke(null,1,'CANCELLED','TEST',false);
 $success=in_array($failure,['scheduler','none','post_commit_travel'],true);
 check_case($success?$result==='CANCELLED'&&$wpdb->commits===1:is_wp_error($result)&&$wpdb->writes===0,'cancel booking '.$failure);
}
$GLOBALS['fail_post_commit_travel']=false;
foreach(['START TRANSACTION','COMMIT','people_count','event_lock','ticket_lock','scheduler','none'] as $failure){
 $wpdb=new FaultDatabase();$wpdb->registration=$stored;$wpdb->failure=$failure;$GLOBALS['fail_schedule']=$failure==='scheduler';
 $result=MI_Registration_Service::cancel_participant(1,'TEST');
 $success=in_array($failure,['scheduler','none'],true);
 check_case($success?$result==='CANCELLED'&&$wpdb->commits===1:is_wp_error($result)&&$wpdb->writes===0,'cancel participant '.$failure);
}
foreach(['START TRANSACTION','COMMIT','people_read','scheduler','none'] as $failure){
 $token=str_repeat('a',64);
 $wpdb=new FaultDatabase();$wpdb->registration=array_replace($stored,['status'=>'WAITLIST_OFFERED','waitlist_offer_expires_at'=>'2099-01-01 12:00:00','waitlist_offer_token_hash'=>hash('sha256',$token)]);
 $wpdb->failure=$failure;$GLOBALS['fail_schedule']=$failure==='scheduler';
 $result=MI_Registration_Service::respond_waitlist_offer(1,$token,'DECLINE');
 $success=in_array($failure,['scheduler','none'],true);
 check_case($success?$result==='DECLINED'&&$wpdb->commits===1:is_wp_error($result)&&$wpdb->writes===0,'waitlist decline '.$failure);
}
$wpdb=new FaultDatabase();$wpdb->registration=$stored;$wpdb->failure='outbox';$GLOBALS['fail_schedule']=false;
$result=MI_Registration_Service::cancel_registration(1,'TEST',false,true);
check_case(is_wp_error($result)&&$wpdb->writes===0&&$wpdb->registration['status']==='WAITLISTED','cancellation outbox failure rolls back before commit');
$wpdb=new FaultDatabase();$wpdb->registration=$stored;
$result=MI_Registration_Service::cancel_registration(1,'TEST',false,true);$writes=$wpdb->writes;
check_case($result==='CANCELLED'&&MI_Registration_Service::cancel_registration(1,'TEST',false,true)==='CANCELLED'&&$writes===$wpdb->writes,'cancellation and notifications commit once');
$event['waitlist_enabled']=true;
foreach(['type_read','candidate_read'] as $failure){
 $wpdb=new FaultDatabase();$wpdb->failure=$failure;$caught=false;
 try{(new ReflectionMethod(MI_Registration_Service::class,'promote_waitlisted_locked'))->invoke(null,42,current_time('mysql'));}catch(RuntimeException $e){$caught=true;}
 check_case($caught&&$wpdb->writes===0,'waitlist promotion rejects '.$failure);
}
$GLOBALS['cancellation_pending']=true;$wpdb=new FaultDatabase();
$result=MI_Registration_Service::create(42,$payload,'synthetic-request-0001',false,'TEST',true);
check_case(is_wp_error($result)&&$result->code==='mi_event_cancelled'&&$wpdb->writes===0,'pending cancellation blocks new registrations');
$wpdb->registration=$stored;
$result=$transition->invoke(null,1,'EXPIRED','SYSTEM_CRON');
check_case(is_wp_error($result)&&$wpdb->writes===0,'pending cancellation prevents expiry from losing recipients');
$result=(new ReflectionMethod(MI_Registration_Service::class,'promote_waitlisted_locked'))->invoke(null,42,current_time('mysql'));
check_case($result===[]&&$wpdb->writes===0,'pending cancellation blocks waitlist promotions');
$GLOBALS['cancellation_pending']=false;
class ParticipantCancellationDatabase extends FaultDatabase {
 public $personalEmail=null, $referenceId=1, $emails=[], $cancelled=false, $cancelSnapshot, $remaining=0, $historicalOthers=null, $failConfirmation=false;
 function query($sql){
  if($sql==='START TRANSACTION')$this->cancelSnapshot=[$this->emails,$this->cancelled];
  $result=parent::query($sql);
  if($sql==='ROLLBACK')[$this->emails,$this->cancelled]=$this->cancelSnapshot;
  if(str_starts_with($sql,'UPDATE wp_mi_participants SET status=')&&$result!==false)$this->cancelled=true;
  return $result;
 }
 function get_row($sql,$mode){$row=parent::get_row($sql,$mode);if($row && str_contains($sql,'mi_participants'))$row['extra_json']=json_encode(['email'=>$this->personalEmail]);if(str_contains($sql,'mi_participants')&&$this->cancelled)$row['status']='CANCELLED';return $row;}
 function get_var($sql){if(str_contains($sql,'MIN(id)'))return $this->referenceId;if(str_contains($sql,'AND id<>'))return $this->historicalOthers??$this->remaining;return str_contains($sql,'COUNT(*)')?$this->remaining:parent::get_var($sql);}
 function insert($table,$data,...$args){
  if($table==='wp_mi_email_outbox'&&$data['template_type']==='PARTICIPANT_CANCEL_CONFIRMATION'&&$this->failConfirmation)return false;
  $result=parent::insert($table,$data,...$args);
  if($table==='wp_mi_email_outbox'&&$result!==false)$this->emails[]=$data;
  return $result;
 }
}
foreach (['PARTICIPANT_LINK','ADMIN'] as $actor) {
 foreach ([[2,'giulia@example.invalid',2],[2,'TEST@EXAMPLE.INVALID',1],[2,'',1],[2,'invalid',1],[1,'giulia@example.invalid',1]] as [$id,$email,$expected]) {
  $wpdb=new ParticipantCancellationDatabase();$wpdb->registration=$stored;$wpdb->remaining=1;$wpdb->personalEmail=$email;
  check_case(MI_Registration_Service::cancel_participant($id,$actor)==='CANCELLED','Cancellation source '.$actor);
  $addresses=array_column(array_filter($wpdb->emails,fn($msg)=>$msg['template_type']==='PARTICIPANT_CANCEL_CONFIRMATION'),'recipient');
  check_case($addresses===($expected===2?[$stored['buyer_email'],$email]:[$stored['buyer_email']]),'Cancellation recipients '.$actor.' '.$id.' '.$email);
 }
}
foreach([0,1] as $remaining){
 $wpdb=new ParticipantCancellationDatabase();$wpdb->registration=$stored;$wpdb->remaining=$remaining;$GLOBALS['fail_schedule']=false;
 $result=MI_Registration_Service::cancel_participant(1,'PARTICIPANT_LINK');
 $confirmations=array_values(array_filter($wpdb->emails,fn($r)=>$r['template_type']==='PARTICIPANT_CANCEL_CONFIRMATION'));
 check_case($result==='CANCELLED'&&count($wpdb->emails)===2&&count($confirmations)===1&&$confirmations[0]['recipient']===$stored['buyer_email'],'participant cancellation queues buyer and organizer, remaining '.$remaining);
 check_case($wpdb->registration['status']===($remaining?'WAITLISTED':'CANCELLED'),'partial cancellation preserves booking status');
 check_case($GLOBALS['cancellation_email_args'][3]===$remaining,'cancellation email receives actual booking composition');
 MI_Registration_Service::cancel_participant(1,'PARTICIPANT_LINK');
 check_case(count($wpdb->emails)===2,'repeated cancellation does not duplicate email');
}
$wpdb=new ParticipantCancellationDatabase();$wpdb->registration=$stored;$wpdb->remaining=0;$wpdb->historicalOthers=1;
$result=MI_Registration_Service::cancel_participant(1,'PARTICIPANT_LINK');
check_case($result==='CANCELLED'&&$GLOBALS['cancellation_email_args'][3]===1,'last cancellation retains historical multiple-booking distinction');
$wpdb=new ParticipantCancellationDatabase();$wpdb->registration=$stored;$wpdb->failConfirmation=true;
$result=MI_Registration_Service::cancel_participant(1,'PARTICIPANT_LINK');
check_case(is_wp_error($result)&&!$wpdb->cancelled&&$wpdb->emails===[]&&$wpdb->registration===$stored,'buyer outbox failure rolls back cancellation and organizer email');
// La decisione pubblica usa i contatori bloccati: mai inserire automaticamente il gruppo in attesa.
$payload['form_start_token']=MI_Registration_Service::create_registration_start_token(42);usleep(2100000);
$GLOBALS['fail_schedule']=false;$event['waitlist_enabled']=true;$event['waitlist_capacity']=5;
$group=$payload;$group['started_at']=time()-5;$group['tickets']['a']=2;
$group['participants'][]=array_replace($group['participants'][0],['ticket_index'=>2,'first_name'=>'Seconda']);
foreach([null,false,'true',true] as $consent){
 $wpdb=new FaultDatabase();$wpdb->eventConfirmed=9;$request=$group;
 if($consent!==null)$request['waitlist_accepted']=$consent;
 $result=MI_Registration_Service::create(42,$request,'public-waitlist-choice-01');
 if($consent===true){
  check_case(!is_wp_error($result)&&$result['status']==='WAITLISTED'&&$wpdb->commits===1,'explicit public acceptance creates whole group in waitlist');
  $commit_at=array_search('COMMIT',$wpdb->lockEvents,true);$first_release=array_search('RELEASE_LOCK',$wpdb->lockEvents,true);
  check_case(2===count(array_filter($wpdb->lockEvents,static function($event){return $event==='GET_LOCK';}))&&$commit_at!==false&&$first_release>$commit_at&&2===count(array_filter($wpdb->lockEvents,static function($event){return $event==='RELEASE_LOCK';})),'rate-limit locks remain held through commit and release afterward');
  check_case(json_decode($wpdb->registration['snapshot_json'],true)['waitlist_accepted']===true,'waitlist acceptance recorded in snapshot');
  $writes=$wpdb->writes;$retry=$request;unset($retry['waitlist_accepted']);
  $replay=MI_Registration_Service::create(42,$retry,'public-waitlist-choice-01');
  check_case(!is_wp_error($replay)&&$replay['replayed']&&$wpdb->writes===$writes,'lost response replay preserves existing booking without duplicate');
 }else check_case(is_wp_error($result)&&$result->code==='mi_waitlist_confirmation_required'&&$result->data['availability']['remaining']===1&&$wpdb->writes===0&&$wpdb->commits===0,'missing or nonboolean choice creates nothing: '.json_encode($consent));
}
$wpdb=new FaultDatabase();$wpdb->eventConfirmed=9;$single=$payload;$single['started_at']=time()-5;
$result=MI_Registration_Service::create(42,$single,'public-reduced-choice-01');
check_case(!is_wp_error($result)&&$result['status']==='CONFIRMED','reduced group occupies available seat');
$wpdb=new FaultDatabase();$wpdb->typeConfirmed=9;
$result=MI_Registration_Service::create(42,$group,'public-type-choice-0001');
check_case(is_wp_error($result)&&$result->code==='mi_waitlist_confirmation_required'&&$result->data['availability']['ticket_types']['a']['remaining']===1&&$wpdb->writes===0,'type cap requires choice even with global availability');
$wpdb=new FaultDatabase();$wpdb->eventConfirmed=9;$wpdb->waitlisted=4;$group['waitlist_accepted']=true;
$result=MI_Registration_Service::create(42,$group,'public-queue-full-00001');
check_case(is_wp_error($result)&&$result->code==='mi_waitlist_full'&&$result->data['availability']['waitlist_remaining']===1&&$wpdb->writes===0,'full queue cannot accept group despite consent');
$wpdb=new FaultDatabase();$wpdb->eventConfirmed=9;$event['waitlist_enabled']=false;
$result=MI_Registration_Service::create(42,$group,'public-no-queue-000001');
check_case(is_wp_error($result)&&$result->code==='mi_sold_out'&&$result->data['availability']['remaining']===1&&$wpdb->writes===0,'disabled queue returns availability without booking');
$wpdb=new FaultDatabase();$wpdb->eventConfirmed=10;
$result=MI_Registration_Service::create(42,$group,'public-sold-out-000001');
check_case(is_wp_error($result)&&$result->code==='mi_sold_out'&&$result->data['availability']['remaining']===0&&$wpdb->writes===0,'last seat taken returns updated capacity under lock');
$wpdb=new FaultDatabase();$wpdb->eventConfirmed=9;$event['waitlist_enabled']=true;unset($group['waitlist_accepted']);
$result=MI_Registration_Service::create(42,$group,'operator-waitlist-0001',false,'TEST',true);
check_case(!is_wp_error($result)&&$result['status']==='WAITLISTED','authorized operator flow remains available');
$wpdb=new FaultDatabase();
$GLOBALS['event_start_test']='2000-01-01T10:00';
$promote=new ReflectionMethod(MI_Registration_Service::class,'promote_waitlisted_locked');
check_case($promote->invoke(null,42,current_time('mysql'))===[] && !$wpdb->writes,'nessuna proposta dopo inizio evento');
$wpdb->registration=array_replace($stored,['status'=>'WAITLIST_OFFERED','waitlist_offer_expires_at'=>'2099-01-01 12:00:00','waitlist_offer_token_hash'=>hash('sha256',$token)]);
$result=MI_Registration_Service::respond_waitlist_offer(1,$token,'ACCEPT');
check_case($result==='EXPIRED' && $wpdb->registration['status']==='EXPIRED','proposta precedente chiusa anche se accettata dopo inizio');
unset($GLOBALS['event_start_test']);
$wpdb=new FaultDatabase();
$event['waitlist_enabled']=false;
$request=$payload;
$request['started_at']=time()+3600;
$request['elapsed_seconds']=6;
$result=MI_Registration_Service::create(42,$request,'elapsed-clock-skew-0001');
check_case(!is_wp_error($result),'durata valida con orologio anticipato');
foreach ([300,900,3600] as $seconds) {
 $base='event_ip';
 check_case(MI_Rate_Window::key($base,$seconds,10*$seconds) === MI_Rate_Window::key($base,$seconds,11*$seconds-1)
  && MI_Rate_Window::key($base,$seconds,11*$seconds-1) !== MI_Rate_Window::key($base,$seconds,11*$seconds),'nuova finestra dopo traffico continuo, durata '.$seconds);
}
$event['marketing_enabled']=true;$event['marketing_consent_id']='marketing-42';$event['activity_id']=9;$event['activity']='Gruppo sintetico';$GLOBALS['test_activity_id']=9;
$marketing_payload=$payload;$marketing_payload['marketing_accepted']=true;$GLOBALS['test_marketing_suppressed']=true;
foreach(['PROVA','ANTEPRIMA'] as $mode){
 $wpdb=new FaultDatabase();MI_Group_Contacts::$token_creations=0;MI_Spedizione_Email::$new_status=$mode;
 $result=MI_Registration_Service::create(42,$marketing_payload,'suppressed-reactivation-'.$mode,false,'TEST',true);
 $confirmation=null;foreach($wpdb->outboxRows as $row)if($row['template_type']==='REGISTRATION_CONFIRMATION')$confirmation=$row;
	$safe=!is_wp_error($result)&&MI_Group_Contacts::$token_creations===0&&$confirmation&&$confirmation['status']===$mode&&!str_contains($confirmation['payload_json'],'mi_group_reactivate');
	check_case($safe,'nessun token personale in email '.$mode.' per contatto soppresso');
}
MI_Spedizione_Email::$new_status='PENDING';unset($GLOBALS['test_marketing_suppressed']);
exit($failures?1:0);

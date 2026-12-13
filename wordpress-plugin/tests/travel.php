<?php
if (($argv[1]??'')==='seat-worker') ob_start();
/** Validazione e, con MI_TRAVEL_TEST_PORT, integrazione su MariaDB locale sintetico. */
define('ABSPATH', dirname(__DIR__,2).'/.tmp/travel-wp/'); define('ARRAY_A','ARRAY_A'); define('MI_VERSION','test-travel');
define('DAY_IN_SECONDS',86400); define('HOUR_IN_SECONDS',3600);
class WP_Error { function __construct(public $code,public $message,public $data=null){} function get_error_message(){return $this->message;} }
class WP_REST_Response { function __construct(public $data){} function header(...$args){} }
function is_wp_error($v){return $v instanceof WP_Error;}
function absint($v){return abs((int)$v);}
function sanitize_key($v){return strtolower(preg_replace('/[^a-zA-Z0-9_-]/','',(string)$v));}
function sanitize_text_field($v){return trim(strip_tags((string)$v));}
function sanitize_textarea_field($v){return sanitize_text_field($v);}
function wp_strip_all_tags($v){return strip_tags((string)$v);}
function sanitize_email($v){return $v;}
function sanitize_hex_color($v){return preg_match('/^#(?:[a-f0-9]{3}|[a-f0-9]{6})$/i',$v)?$v:'';}
function is_email($v){return (bool)filter_var($v,FILTER_VALIDATE_EMAIL);}
function wp_json_encode($v){return json_encode($v,JSON_UNESCAPED_UNICODE);}
function wp_timezone(){return new DateTimeZone('Europe/Rome');}
function wp_date($format,$time=null,$zone=null){return (new DateTimeImmutable('@'.($time??time())))->setTimezone($zone??wp_timezone())->format($format);}
function current_time($format='mysql',$utc=false){return $format==='mysql'?gmdate('Y-m-d H:i:s'):wp_date($format);}
function remove_accents($text){return iconv('UTF-8','ASCII//TRANSLIT',$text);}
function wp_salt($key){return 'synthetic-travel-test-only';}
function home_url($path=''){return 'https://example.invalid'.$path;}
function add_query_arg($args,$url,$base=null){
 if ($base!==null){$args=[$args=>$url];$url=$base;}
 return $url.(str_contains($url,'?')?'&':'?').http_build_query($args);
}
function esc_html($v){return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
function esc_attr($v){return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
function esc_url($v){return esc_html($v);}
function esc_url_raw($v,...$args){return $v;}
function get_the_title($id){return 'Evento sintetico';}
function get_post($id){return (object)['post_type'=>'event','post_status'=>'publish','post_title'=>'Evento sintetico'];}
function get_post_status($id){return 'publish';}
function get_post_meta($id,$key,...$args){return $GLOBALS['meta'][$id][$key]??'';}
function update_post_meta($id,$key,$value){$GLOBALS['meta'][$id][$key]=$value;return true;}
function get_option($key,$default=null){return $GLOBALS["travelOptions"][$key]??$default;}
function add_option($key,$value,...$args){if(isset($GLOBALS["travelOptions"][$key]))return false;$GLOBALS["travelOptions"][$key]=$value;return true;}
function update_option(...$args){return true;}
function set_transient(...$args){return true;}
function get_transient(...$args){return 0;}
function wp_next_scheduled(...$args){return false;}
$GLOBALS['scheduledEvents']=[];
function wp_schedule_single_event(...$args){$GLOBALS['scheduledEvents'][]=$args;return true;}
function wp_list_pluck($rows,$key){return array_column($rows,$key);}
class MI_Event_Post_Type {const EVENT_TYPE='event';}
class MI_REST_Controller {const NAMESPACE='modulo-iscrizioni/v1';}
class MI_Field_Schema {static function validate_answers(...$args){return [];}static function relay_only_keys(...$args){return [];}static function normalize_phone($v){return $v;}}
class MI_Management_Service {
 static function lock_room_event($id){global $wpdb;if(false===$wpdb->query("INSERT INTO wp_mi_management_state (event_id) VALUES ($id) ON DUPLICATE KEY UPDATE event_id=$id"))throw new RuntimeException('lock');}
 static function auto_assign_rooms_locked($id){} static function room_types(){return [];}
}
class MI_Portal {static function participant_cancel_url($id,$token){return 'https://example.invalid/cancel/'.$id;}static function status_url(...$args){return 'https://example.invalid/status';}static function waitlist_offer_url($id,$token){return 'https://example.invalid/offer/'.$id;}}
class MI_Shortcode {static function url_iscrizione($id){return 'https://example.invalid/event/'.$id;}}
class MI_Modello_Email {
 static function sanitizza_html_email($html){return $html;}
 static function pulsante_email($label,$url){return '<a href="'.esc_url($url).'">'.esc_html($label).'</a>';}
 static function crea_istantanea_istituzionale($event,$subject,$preheader,$html,$text,$actions=[]){foreach($actions as $action)$html.=self::pulsante_email($action['label'],$action['url']);return ['attivo'=>true,'oggetto'=>$subject,'html'=>$html,'testo'=>$text,'azioni'=>$actions];}
 static function valori_ordine(...$args){return [];}
 static function crea_istantanea(...$args){return ['attivo'=>true,'html'=>'','testo'=>''];}
 static function crea_istantanea_lista_attesa(...$args){return ['attivo'=>true];}
 static function crea_istantanea_nuova_iscrizione_segreteria(...$args){return ['attivo'=>true,'html'=>'','testo'=>''];}
 static function crea_istantanea_annullamento_partecipazione_iscritto(...$args){return ['attivo'=>true,'addressee'=>$args[4],'seat_url'=>$args[7]??''];}
 static function crea_istantanea_annullamento_partecipazione_segreteria(...$args){return ['attivo'=>true];}
 static function crea_istantanea_annullamento_iscrizione_iscritto(...$args){return ['attivo'=>true];}
 static function crea_istantanea_offerta_lista_attesa(...$args){return ['attivo'=>true];}
 static function crea_offerta_un_posto_per_due(...$args){return ['attivo'=>true];}
}
class MI_Spedizione_Email {static function stato_nuova_email($snapshot){return $snapshot['attivo']?'PENDING':'PREVIEW';}static function pianifica_spedizione(){}static function tenta_spedizione_immediata(){}static function email_da_spedire($v){return $v==='PENDING';}static function destinatario_evento($id){return 'segreteria@example.invalid';}}
require __DIR__.'/../modulo-iscrizioni/includes/class-mi-amount.php';
require __DIR__.'/../modulo-iscrizioni/includes/class-mi-travel.php';
require __DIR__.'/../modulo-iscrizioni/includes/class-mi-registration-service.php';
function check_travel($condition,$message){if(!$condition)throw new RuntimeException($message);}
$deadline=wp_date('Y-m-d\TH:i',time()+4*86400);
$start=wp_date('Y-m-d\TH:i',time()+5*86400);
$clock=1800000000;$boundaryStart=wp_date('Y-m-d\TH:i',$clock+3*86400);
check_travel(MI_Travel::offer_seconds($boundaryStart,$clock-1)===86400,'More than three days must allow 24 hours');
check_travel(MI_Travel::offer_seconds($boundaryStart,$clock)===43200&&MI_Travel::offer_seconds($boundaryStart,$clock+1)===43200,'Last three days must allow 12 hours including boundary');
$event=['id'=>42,'title'=>'Evento sintetico','event_starts_at'=>$start,'travel'=>['enabled'=>true,'price_mode'=>'FIXED','price_cents'=>1200,'deadline'=>$deadline]];
$person=['ticket_type_code'=>'standard','ticket_index'=>1,'first_name'=>'Ada','last_name'=>'Esempio'];
$party=[$person,array_replace($person,['ticket_index'=>2,'first_name'=>'Luca'])];
$togetherChoice=['mode'=>'DRIVER','seats'=>0,'origin'=>'Roma','departure'=>wp_date('d/m/Y H:i',time()+4*86400+7200)];
$together=MI_Travel::validate_people($event,$party,[],'',$togetherChoice);
check_travel(!is_wp_error($together)&&$together[1]['travel']['companion_key']==='standard:1'&&$together[1]['travel']['seats']===0&&$together[1]['travel']['driver_id']===null&&!empty($together[0]['travel']['departure_at']),'Companion must keep a recorded departure without reserving seats');
check_travel(is_wp_error(MI_Travel::validate_people($event,$party,[],'',['mode'=>'DRIVER','seats'=>0,'origin'=>'Roma'])),'Accompanied driver without departure accepted');
$separate=MI_Travel::validate_people($event,$party,[],'',['mode'=>'OWN','companion_key'=>'forged']);
check_travel(!is_wp_error($separate)&&!isset($separate[1]['travel']['companion_key']),'Forged companion accepted');
function validated_travel($choice,$email='ada@example.invalid'){global $event,$person;return MI_Travel::validate_people($event,[$person],[array_merge($person,['travel'=>$choice])],$email);}
check_travel(is_wp_error(validated_travel([])),'Missing mode accepted');
check_travel(!is_wp_error(validated_travel(['mode'=>'OWN'],'')),'Own travel should not require email');
check_travel(is_wp_error(validated_travel(['mode'=>'PUBLIC'],'')),'Removed public transport mode was accepted');
check_travel(is_wp_error(validated_travel(['mode'=>'DRIVER','seats'=>-1])),'Negative seats accepted');
check_travel(!is_wp_error(validated_travel(['mode'=>'DRIVER','seats'=>0])),'Zero seats should not require route or price');
check_travel(is_wp_error(validated_travel(['mode'=>'DRIVER','seats'=>9])),'Nine seats accepted');
$driverChoice=['mode'=>'DRIVER','seats'=>1,'origin'=>'Roma, Piazza Esempio','departure'=>wp_date('d/m/Y H:i',time()+4*86400+7200),'price'=>'99'];
$driver=validated_travel($driverChoice);check_travel(!is_wp_error($driver)&&$driver[0]['travel']['price_cents']===1200,'Fixed contribution is not authoritative');
check_travel(is_wp_error(validated_travel(array_replace($driverChoice,['departure'=>'31/02/2027 09:00']))),'Invalid departure silently replaced');
check_travel(is_wp_error(validated_travel(array_replace($driverChoice,['origin'=>'']))),'Event destination was silently used as car origin');
check_travel(is_wp_error(validated_travel(array_replace($driverChoice,['departure'=>'']))),'Event start was silently used as car departure');
$event['travel']['price_mode']='DRIVER';$driver=validated_travel(array_replace($driverChoice,['price'=>'8,50']));check_travel($driver[0]['travel']['price_cents']===850,'Driver contribution not parsed exactly');
check_travel(is_wp_error(validated_travel(array_replace($driverChoice,['price'=>'-1']))),'Negative contribution accepted');
$event['travel']['price_mode']='FIXED';
$needChoice=['mode'=>'NEED','fallback'=>'REQUIRED','driver_id'=>0,'waitlist'=>true];
$need=validated_travel($needChoice);check_travel(!is_wp_error($need)&&MI_Travel::pending_people($need),'Conditional travel was confirmed');
check_travel(!MI_Travel::pending_people(validated_travel(array_replace($needChoice,['fallback'=>'ANYWAY']))),'Independent participant suspended');
check_travel(is_wp_error(validated_travel(array_replace($needChoice,['waitlist'=>false]))),'Silent waitlist enrollment');
check_travel(is_wp_error(validated_travel($needChoice,'')),'Waitlist without email accepted');
check_travel(is_wp_error(validated_travel(['mode'=>[]])),'Nested travel data accepted');
check_travel(false===MI_Travel::local_timestamp('31/02/2027 09:00'),'Invalid calendar date accepted');
$fixed=MI_Travel::validate_config(['travel_enabled'=>1,'travel_price_mode'=>'FIXED','travel_price'=>'0','travel_deadline'=>$deadline],$start);check_travel(!is_wp_error($fixed)&&$fixed['price_cents']===0,'Free ride rejected');
$economic=MI_Registration_Service::riepilogo_economico(['economic_mode'=>'FULL_PAYMENT','payment_methods'=>['CASH']],9000,'TRAVEL_PENDING');check_travel($economic['initial_due_cents']===0,'Payment requested during travel wait');
$hashMethod=new ReflectionMethod(MI_Registration_Service::class,'registration_request_hash');
$hashBase=['tickets'=>['standard'=>1],'participants'=>[['ticket_type_code'=>'standard','ticket_index'=>1,'travel'=>['mode'=>'OWN']]],'travel_booking'=>['mode'=>'OWN']];
$hashOwn=$hashMethod->invoke(null,$hashBase);$hashRide=$hashMethod->invoke(null,array_replace($hashBase,['travel_booking'=>['mode'=>'NEED','fallback'=>'REQUIRED']]));
check_travel($hashOwn!==$hashRide,'Replay hash ignores the travel_booking choice used by validation');
$event['travel']['deadline']=wp_date('Y-m-d\TH:i',time()-60);
check_travel(!is_wp_error(validated_travel(['mode'=>'OWN'],'')),'Deadline must allow independent travel');
check_travel(is_wp_error(validated_travel($needChoice)),'Ride request after deadline accepted');
$event['travel']['deadline']=$deadline;
$party=[$person,array_replace($person,['ticket_index'=>2]),array_replace($person,['ticket_index'=>3])];
$group=MI_Travel::validate_people($event,$party,[],'ada@example.invalid',array_replace($driverChoice,['seats'=>2]));
check_travel(!is_wp_error($group)&&array_column(array_column($group,'travel'),'mode')===['DRIVER','OWN','OWN'],'First booking participant should be the internal default driver');
check_travel(array_sum(array_column(array_column($group,'travel'),'seats'))===2,'Offered seats duplicated per person');
$groupWithInjectedDriver=MI_Travel::validate_people($event,$party,[],'ada@example.invalid',array_replace($driverChoice,['driver_key'=>'standard:3','seats'=>2]));
check_travel(!is_wp_error($groupWithInjectedDriver)&&array_column(array_column($groupWithInjectedDriver,'travel'),'mode')===['DRIVER','OWN','OWN'],'Client-supplied driver should not override first participant');
$group=MI_Travel::validate_people($event,$party,[],'ada@example.invalid',$needChoice);
check_travel(!is_wp_error($group)&&count(array_filter($group,fn($p)=>$p['travel']['required_ride']===1))===3,'Not all booking members request a ride');
$splitChoice=array_replace($needChoice,['assignments'=>[['driver_id'=>101,'seats'=>1,'price_cents'=>1200],['driver_id'=>102,'seats'=>1,'price_cents'=>1200],['driver_id'=>103,'seats'=>1,'price_cents'=>1200]]]);
$splitGroup=MI_Travel::validate_people($event,$party,[],'ada@example.invalid',$splitChoice);
check_travel(!is_wp_error($splitGroup)&&array_column(array_column($splitGroup,'travel'),'driver_id')===[101,102,103],'Three single-seat offers should distribute across a booking of three');
$splitWithoutFallback=$splitChoice;unset($splitWithoutFallback['fallback']);$splitWithoutFallback=MI_Travel::validate_people($event,$party,[],'ada@example.invalid',$splitWithoutFallback);
check_travel(is_wp_error($splitWithoutFallback),'Assigned rides were accepted without an explicit fallback choice');
$splitAnyway=MI_Travel::validate_people($event,$party,[],'ada@example.invalid',array_replace($splitChoice,['fallback'=>'ANYWAY']));
check_travel(!is_wp_error($splitAnyway)&&count(array_filter($splitAnyway,fn($p)=>$p['travel']['required_ride']===1))===0,'Explicit autonomous fallback was not respected for already selected rides');
$partialGroup=MI_Travel::validate_people($event,$party,[],'ada@example.invalid',array_replace($needChoice,['assignments'=>[['driver_id'=>101,'seats'=>1,'price_cents'=>1200]]]));
check_travel(!is_wp_error($partialGroup)&&array_column(array_column($partialGroup,'travel'),'driver_id')===[101,null,null]&&count(array_filter($partialGroup,fn($p)=>$p['travel']['required_ride']===1))===3,'One selected seat should be assigned while the other booking members wait');
echo "PASS travel validation: modes, zero seats, fixed/driver contributions, consent, conditional payment and deadlines.\n";

$nextDriver = new ReflectionMethod(MI_Travel::class, 'next_driver');
$cars = [['participant_id'=>10,'seats'=>4], ['participant_id'=>11,'seats'=>2], ['participant_id'=>12,'seats'=>1]];
$occupied = [10=>1];
foreach ([11,12,10,11,10,10] as $expected) {
 $selected = $nextDriver->invoke(null, $cars, $occupied);
 check_travel($selected['participant_id'] === $expected, 'Incorrect order of new ride proposals');
 $occupied[$expected] = ($occupied[$expected] ?? 0) + 1;
}
check_travel($nextDriver->invoke(null, $cars, $occupied) === null, 'A full car received a new proposal');
$expiredMessage = new ReflectionMethod('MI_Travel','offer_followup_message');
$testDeadline = MI_Travel::local_timestamp('2026-12-05T07:30');
foreach ([[120,48,24],[24,18,12],[24,8,0],[84,36,24]] as [$hoursToEventAfterDeadline,$hoursLeft,$cutoffHours]) {
 $message = $expiredMessage->invoke(null,['first_name'=>'Ada','last_name'=>'Esempio','event_id'=>42,'required_ride'=>1],$testDeadline,$testDeadline+$hoursToEventAfterDeadline*3600,$testDeadline-$hoursLeft*3600);
 check_travel(str_contains($message,'Il termine delle assegnazioni è il '.wp_date('j F Y',$testDeadline).' alle ore 07:30') && str_contains($message,'sarà annullata automaticamente'),'Final assignment deadline or cancellation missing');
 check_travel(str_contains($message,'«Rientri in lista d’attesa auto»') === ($cutoffHours>0),'Wrong rejoin action after expiry');
 if ($cutoffHours) {
  $cutoff=$testDeadline-$cutoffHours*3600;
  check_travel(str_contains($message,'chiusura del '.wp_date('j F Y',$cutoff).' alle ore '.wp_date('H:i',$cutoff)),'Wrong rejoin deadline after expiry');
 }
}
if(!getenv('MI_TRAVEL_TEST_PORT'))exit;
mysqli_report(MYSQLI_REPORT_ERROR|MYSQLI_REPORT_STRICT);
class TravelDatabase {
 public $prefix='wp_',$last_error='',$insert_id=0; public $db;
 function __construct(){ $this->db=new mysqli('127.0.0.1','root',getenv('MI_TRAVEL_TEST_PASSWORD') ?: '',null,(int)getenv('MI_TRAVEL_TEST_PORT'));$this->db->query('CREATE DATABASE IF NOT EXISTS mi_travel_synthetic');$this->db->select_db('mi_travel_synthetic');$this->db->set_charset('utf8mb4'); }
 function get_charset_collate(){return 'DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci';}
 function prepare($sql,...$args){foreach($args as $v)$sql=preg_replace_callback('/%[ds]/',fn($m)=>$m[0]==='%d'?(string)(int)$v:"'".$this->db->real_escape_string((string)$v)."'",$sql,1);return $sql;}
 function query($sql){$this->last_error='';try{$result=$this->db->query($sql);$this->insert_id=$this->db->insert_id;return $result===true?$this->db->affected_rows:$result;}catch(Throwable $e){$this->last_error=$e->getMessage();return false;}}
 function get_results($sql,$format=null){$r=$this->query($sql);return $r instanceof mysqli_result?$r->fetch_all(MYSQLI_ASSOC):[];}
 function get_row($sql,$format=null){return $this->get_results($sql)[0]??null;}
 function get_var($sql){$row=$this->get_row($sql);return $row?array_values($row)[0]:null;}
 function get_col($sql){return array_map(fn($r)=>array_values($r)[0],$this->get_results($sql));}
 function insert($table,$data,$formats=null){$keys=implode(',',array_keys($data));$values=implode(',',array_map(fn($v)=>$v===null?'NULL':"'".$this->db->real_escape_string((string)$v)."'",array_values($data)));return $this->query("INSERT INTO $table ($keys) VALUES ($values)");}
 function update($table,$data,$where,...$args){$set=implode(',',array_map(fn($key)=>$key.'='.($data[$key]===null?'NULL':"'".$this->db->real_escape_string((string)$data[$key])."'"),array_keys($data)));$filter=implode(' AND ',array_map(fn($key)=>$key."='".$this->db->real_escape_string((string)$where[$key])."'",array_keys($where)));return $this->query("UPDATE $table SET $set WHERE $filter");}
 function delete($table,$where,...$args){$filter=implode(' AND ',array_map(fn($key)=>$key."='".$this->db->real_escape_string((string)$where[$key])."'",array_keys($where)));return $this->query("DELETE FROM $table WHERE $filter");}
}
$wpdb=new TravelDatabase();
if (($argv[1]??'')==='seat-worker') {
 $id=(int)$argv[2];$eventId=(int)$argv[3];$cancellationId=(int)$argv[4];
 $config=json_decode($wpdb->get_var("SELECT config_json FROM wp_mi_event_revisions WHERE event_id=$eventId LIMIT 1"),true);
 $GLOBALS['meta'][$eventId]=['_mi_travel'=>$config['travel'],'_mi_event_starts_at'=>$config['event_starts_at']];
 function nocache_headers(){}
 function wp_unslash($value){return $value;}
 function wp_nonce_field($key){echo '<input type="hidden" name="_wpnonce" value="'.esc_attr($key).'">';}
 function check_admin_referer($key){check_travel(($_POST['_wpnonce']??'')===$key,'Invalid test nonce');}
 $_GET=['mi_travel'=>$id,'travel_token'=>travel_link_token($id),'mi_cancellation_seat'=>$cancellationId];
 $_SERVER['REQUEST_METHOD']=$argv[5];
 if ($argv[5]==='POST') $_POST=['confirm_seat'=>'1','_wpnonce'=>"mi_cancellation_seat_{$id}_{$cancellationId}"];
 if (isset($argv[6])) {
  $_POST['price']=$argv[6];
  fwrite(STDERR,"READY\n");
  check_travel(trim(fgets(STDIN))==='GO','Missing concurrent start signal');
 }
 MI_Travel::route();exit;
}
if(($argv[1]??'')==='worker'){
 $event=json_decode($wpdb->get_var('SELECT config_json FROM wp_mi_event_revisions WHERE event_id=42 LIMIT 1'),true);
 $GLOBALS['meta'][42]=['_mi_published_revision_id'=>1,'_mi_travel'=>$event['travel']];
 // I worker concorrenti usano la route key della corsa già selezionata: non
 // passano dall'endpoint pubblico, che applica un lock di rate limit condiviso.
 $driver=$wpdb->get_row($wpdb->prepare('SELECT * FROM wp_mi_travel WHERE participant_id=%d',(int)$argv[2]));
 $routeKey=(new ReflectionMethod(MI_Travel::class,'route_key'))->invoke(null,$driver);
 $payload=['buyer'=>['first_name'=>'Test','last_name'=>'Esempio','email'=>'test@example.invalid','phone'=>'+390000000000'],'tickets'=>['standard'=>1],'participants'=>[array_merge($person,['travel'=>['mode'=>'NEED','fallback'=>'ANYWAY','route_key'=>$routeKey,'driver_id'=>(int)$argv[2],'price_cents'=>1200]])],'privacy_accepted'=>true];
 $result=MI_Registration_Service::create(42,$payload,bin2hex(random_bytes(16)),false,'CONCURRENT_TEST',true);
 echo json_encode(['worker_success'=>!is_wp_error($result),'message'=>is_wp_error($result)?$result->message:''])."\n";exit;
}
function dbDelta($sql){global $wpdb;if(false===$wpdb->query($sql))throw new RuntimeException($wpdb->last_error);}
// This database is dedicated to this test. Never connect the harness to a user database.
foreach($wpdb->get_col('SHOW TABLES')as$table)$wpdb->query("DROP TABLE `$table`");
if(!is_dir(ABSPATH.'wp-admin/includes'))mkdir(ABSPATH.'wp-admin/includes',0777,true);
file_put_contents(ABSPATH.'wp-admin/includes/upgrade.php',"<?php\n");
require __DIR__.'/../modulo-iscrizioni/includes/class-mi-group-contacts.php';
require __DIR__.'/../modulo-iscrizioni/includes/class-mi-activator.php';
(new ReflectionMethod(MI_Activator::class,'create_tables'))->invoke(null);
$record_contact = static function($group,$email,$phone,$title) use ($wpdb) {
 $wpdb->query('START TRANSACTION');
 MI_Group_Contacts::record($group,['first_name'=>'Ada','last_name'=>'Test','email'=>$email,'phone'=>$phone],$title,'2026-12-05 10:00:00');
 $wpdb->query('COMMIT');
};
$record_contact(71,'','','Ignorato');
$record_contact(71,'','0039 333 1234567','Primo');
$record_contact(71,' Ada@Example.invalid ','+393331234567','Secondo');
$record_contact(71,'ada@example.invalid','','Terzo');
$record_contact(72,'ada@example.invalid','','Altro gruppo');
$contacts = MI_Group_Contacts::snapshot(71)['contacts'];
check_travel(count($contacts)===1 && $contacts[0]['email']==='ada@example.invalid' && $contacts[0]['phone']==='+393331234567' && $contacts[0]['event_title']==='Terzo','Unione e aggiornamento contatti');
check_travel(!MI_Group_Contacts::revoke(72,$contacts[0]['id']),'Revoca fuori gruppo');
check_travel(MI_Group_Contacts::revoke(71,$contacts[0]['id']) && !MI_Group_Contacts::snapshot(71)['contacts'] && count(MI_Group_Contacts::snapshot(72)['contacts'])===1,'Revoca per gruppo');
echo "PASS MariaDB consensi per gruppo, unione recapiti e revoca.\n";
$event+=['capacity'=>50,'waitlist_enabled'=>true,'options'=>[],'participant_fields'=>[],'participant_extra_scope'=>'ALL','pricing_mode'=>'FIXED','fixed_price_cents'=>2000,'economic_mode'=>'FULL_PAYMENT','payment_methods'=>['CASH'],'deposit_percentage'=>30,'opens_at'=>'','closes_at'=>wp_date('Y-m-d\TH:i',time()+3*86400),'privacy_url'=>'https://example.invalid/privacy','privacy_policy_version'=>'test','privacy_consent_id'=>'test','ticket_types'=>[['code'=>'standard','name'=>'Partecipazione','price_cents'=>2000,'max_per_order'=>20,'capacity'=>0]]];
$wpdb->insert('wp_mi_event_revisions',['event_id'=>42,'revision_number'=>1,'config_hash'=>str_repeat('a',64),'config_json'=>json_encode($event),'created_at'=>gmdate('Y-m-d H:i:s')]);
$GLOBALS['meta'][42]=['_mi_published_revision_id'=>$wpdb->insert_id,'_mi_travel'=>$event['travel'],'_mi_capacity'=>50,'_mi_waitlist_enabled'=>'1','_mi_event_starts_at'=>$start];
function create_travel_booking($choice,$index=1,$event_id=42){global $person;$payload=['buyer'=>['first_name'=>'Ada','last_name'=>'Esempio','email'=>'ada@example.invalid','phone'=>'+390000000000'],'tickets'=>['standard'=>1],'participants'=>[array_merge($person,['first_name'=>'Persona'.$index,'travel'=>$choice])],'privacy_accepted'=>true];$result=MI_Registration_Service::create($event_id,$payload,bin2hex(random_bytes(16)),false,'TEST',true);check_travel(!is_wp_error($result),'Create failed: '.(is_wp_error($result)?$result->message:''));return $result;}
function offer_route_version($participantId) {
 global $wpdb;
 $row=$wpdb->get_row($wpdb->prepare("SELECT * FROM wp_mi_travel WHERE participant_id=%d",$participantId));
 return (new ReflectionMethod(MI_Travel::class,'route_key'))->invoke(null,$row);
}
function ride_key($eventId,$id){$availability=MI_Travel::availability(['id'=>$eventId]);return array_column($availability->data['rides'],'route_key','id')[$id]??'';}
function travel_link_token($id){parse_str(parse_url(MI_Travel::url($id),PHP_URL_QUERY),$args);return $args['travel_token'];}
function get_current_user_id(){return 71;}
function release_choice($row){return ['offer_revision'=>$row['offer_revision'],'driver_id'=>$row['driver_id'],'offer_expires_at'=>(string)$row['offer_expires_at'],'expected_state'=>$row['state'],'confirm_release'=>'1'];}
function travel_row($order){global $wpdb;return $wpdb->get_row($wpdb->prepare('SELECT t.* FROM wp_mi_travel t JOIN wp_mi_registrations r ON r.id=t.registration_id WHERE r.order_code=%s',$order['order_code']));}

// Quote storiche dei cancellati conservate, con importi di ammissione calcolati sui soli attivi.
$historyEvent=array_replace($event,['id'=>162,'travel'=>['enabled'=>false],'capacity'=>1,'waitlist_capacity'=>5,'pricing_mode'=>'FIXED','fixed_price_cents'=>2000,'economic_mode'=>'FULL_PAYMENT','options'=>[['code'=>'common','name'=>'Servizio comune','scope'=>'ORDER','price_cents'=>1000,'max_quantity'=>1]],'ticket_types'=>[['code'=>'standard','name'=>'Partecipazione','price_cents'=>2000,'max_per_order'=>20,'capacity'=>0]]]);
$wpdb->insert('wp_mi_event_revisions',['event_id'=>162,'revision_number'=>1,'config_hash'=>str_repeat('f',64),'config_json'=>json_encode($historyEvent),'created_at'=>gmdate('Y-m-d H:i:s')]);
$GLOBALS['meta'][162]=['_mi_published_revision_id'=>$wpdb->insert_id,'_mi_capacity'=>1,'_mi_waitlist_enabled'=>'1','_mi_event_starts_at'=>$start,'_mi_travel'=>$historyEvent['travel']];
$makeHistoryPayload=static function($count,$waitlisted=false,$label='Persona')use($person){$people=[];for($i=1;$i<=$count;$i++)$people[]=array_replace($person,['ticket_index'=>$i,'first_name'=>$label.$i]);$payload=['buyer'=>['first_name'=>'Ada','last_name'=>'Esempio','email'=>'ada@example.invalid','phone'=>'+390000000000'],'tickets'=>['standard'=>$count],'participants'=>$people,'privacy_accepted'=>true,'started_at'=>time()-5];if($waitlisted)$payload['waitlist_accepted']=true;return $payload;};
$historySeat=MI_Registration_Service::create(162,$makeHistoryPayload(1,false,'Occupante'),bin2hex(random_bytes(16)));
$historyPayload=$makeHistoryPayload(3,true,'Attesa');$historyPayload['order_options']=['common'=>1];
$historyGroup=MI_Registration_Service::create(162,$historyPayload,bin2hex(random_bytes(16)));
check_travel(!is_wp_error($historySeat)&&$historySeat['status']==='PENDING_PAYMENT'&&!is_wp_error($historyGroup)&&$historyGroup['status']==='WAITLISTED','Invalid historical quote fixture');
$historyParentId=(int)$wpdb->get_var($wpdb->prepare('SELECT id FROM wp_mi_registrations WHERE order_code=%s',$historyGroup['order_code']));
$historyCancelledId=(int)$wpdb->get_var($wpdb->prepare('SELECT id FROM wp_mi_participants WHERE registration_id=%d ORDER BY id LIMIT 1',$historyParentId));
check_travel(MI_Registration_Service::cancel_participant($historyCancelledId,'TEST')==='CANCELLED','Could not preserve a cancelled participant in the waiting group');
check_travel(MI_Registration_Service::cancel_registration((int)$wpdb->get_var($wpdb->prepare('SELECT id FROM wp_mi_registrations WHERE order_code=%s',$historySeat['order_code'])),'TEST',true,false)==='CANCELLED','Could not free the first seat');
$historyOffer=$wpdb->get_row($wpdb->prepare('SELECT * FROM wp_mi_registrations WHERE id=%d',$historyParentId));
check_travel($historyOffer['status']==='WAITLIST_OFFERED'&&$historyOffer['waitlist_partial_type']==='standard','Historical participant blocked a partial offer');
$historyToken=bin2hex(random_bytes(32));$wpdb->update('wp_mi_registrations',['waitlist_offer_token_hash'=>hash('sha256',$historyToken)],['id'=>$historyParentId]);
$historyEligible=$wpdb->get_col($wpdb->prepare("SELECT id FROM wp_mi_participants WHERE registration_id=%d AND status='ACTIVE' ORDER BY id",$historyParentId));
check_travel(count($historyEligible)===2&&MI_Registration_Service::respond_waitlist_offer($historyParentId,$historyToken,'ACCEPT',false,(int)$historyEligible[1])==='ACCEPTED','Partial offer failed with historical participant');
$historyParent=$wpdb->get_row($wpdb->prepare('SELECT * FROM wp_mi_registrations WHERE id=%d',$historyParentId));
$historyPosition=MI_Payment_People::read($historyParent,[]);
$activeHistory=array_values(array_filter($historyPosition['people'],static fn($p)=>!empty($p['active'])));
check_travel($historyParent['status']==='WAITLISTED'&&$historyPosition['quotes_known']&&count($activeHistory)===1&&array_sum(array_column($activeHistory,'total'))===2333,'Remaining active quote was not retained after split');
$historyChildId=(int)$wpdb->get_var($wpdb->prepare('SELECT registration_id FROM wp_mi_participants WHERE id=%d',(int)$historyEligible[1]));
check_travel($historyChildId!==$historyParentId&&MI_Registration_Service::cancel_registration($historyChildId,'TEST',true,false)==='CANCELLED','Could not free the next seat');
$historyParent=$wpdb->get_row($wpdb->prepare('SELECT * FROM wp_mi_registrations WHERE id=%d',$historyParentId));
check_travel($historyParent['status']==='WAITLIST_OFFERED','Remaining active participant was not offered the next seat');
$historyToken=bin2hex(random_bytes(32));$wpdb->update('wp_mi_registrations',['waitlist_offer_token_hash'=>hash('sha256',$historyToken)],['id'=>$historyParentId]);
check_travel(MI_Registration_Service::respond_waitlist_offer($historyParentId,$historyToken,'ACCEPT')==='ACCEPTED','Remaining participant offer failed');
$historyParent=$wpdb->get_row($wpdb->prepare('SELECT * FROM wp_mi_registrations WHERE id=%d',$historyParentId));
$historyPosition=MI_Payment_People::read($historyParent,[]);
check_travel($historyParent['status']==='PENDING_PAYMENT'&&(int)$historyParent['initial_due_cents']===2333&&$historyPosition['quotes_known'],'Accepted active participant was charged a cancelled person’s historical quote');
check_travel((int)$historyParent['total_cents'] === (int)$historyParent['initial_due_cents'] + (int)$historyParent['balance_cents'], 'Totale dopo annullamento parziale e ammissione');
$nextWaiting = MI_Registration_Service::create(162,$makeHistoryPayload(1,true),bin2hex(random_bytes(16)));
check_travel($nextWaiting['status']==='WAITLISTED','Preparazione lista di attesa su evento pieno');
$historyEvent['capacity'] = 2;
$wpdb->insert('wp_mi_event_revisions',['event_id'=>162,'revision_number'=>2,'config_hash'=>str_repeat('1',64),'config_json'=>json_encode($historyEvent),'created_at'=>gmdate('Y-m-d H:i:s')]);
$capacityRevisionId=(int)$wpdb->insert_id;
$publishCapacityRevision=new ReflectionMethod(MI_Registration_Service::class,'publish_capacity_revision');
$publishCapacityRevision->invoke(null,162,$historyEvent,$capacityRevisionId);
check_travel((int)$GLOBALS['meta'][162]['_mi_published_revision_id']===$capacityRevisionId && count(array_filter($GLOBALS['scheduledEvents'],static fn($scheduled)=>($scheduled[1]??'')==='mi_promote_available_places'&&($scheduled[2][0]??0)===162))===1,'Increasing published capacity did not schedule promotion');
MI_Registration_Service::promote_available_places(162,false);
$previousStatus = $wpdb->get_var($wpdb->prepare('SELECT status FROM wp_mi_registrations WHERE order_code=%s',$nextWaiting['order_code']));
check_travel($previousStatus==='WAITLIST_OFFERED','An existing compatible waiter was not promoted after capacity publication');
$incoming = MI_Registration_Service::create(162,$makeHistoryPayload(1,true,'Nuovo'),bin2hex(random_bytes(16)));
check_travel($incoming['status']==='WAITLISTED','Il nuovo posto spetta al candidato compatibile già in coda');
$pastDue=gmdate('Y-m-d H:i:s',time()-300);
$expiredSnapshot=json_decode($historyParent['snapshot_json'],true);
$expiredSnapshot['event']['reservation_minutes']=60;
$wpdb->update('wp_mi_registrations',['expires_at'=>$pastDue,'payment_deadline_at'=>$pastDue,'snapshot_json'=>json_encode($expiredSnapshot)],['id'=>$historyParentId]);
$wpdb->insert('wp_mi_payments',['registration_id'=>$historyParentId,'effective_at'=>$pastDue,'amount_cents'=>500,'payment_source'=>'CASH','participant_allocations_json'=>json_encode([['participant_id'=>$activeHistory[0]['id'],'amount_cents'=>500]]),'created_at'=>$pastDue]);
MI_Registration_Service::expire_due_registrations();
MI_Registration_Service::expire_due_registrations();
$expiryNotices=$wpdb->get_results($wpdb->prepare("SELECT recipient,payload_json FROM wp_mi_email_outbox WHERE registration_id=%d AND template_type IN ('PAYMENT_EXPIRY_BUYER','PAYMENT_EXPIRY_OFFICE')",$historyParentId));
check_travel(count($expiryNotices)===2 && count(array_unique(array_column($expiryNotices,'recipient')))===2 && str_contains(json_decode($expiryNotices[0]['payload_json'],true)['email_preview']['testo'],'5,00 €'),'Avvisi di decadenza con versamento parziale, una volta per destinatario');
echo "PASS split waitlist keeps cancelled-person quote history and charges only remaining active participants.\n";

$driverBooking=create_travel_booking($driverChoice);$driverRow=travel_row($driverBooking);
check_travel($driverBooking['economic_summary']['total_cents']===2000,'Driver contribution entered event total');
$first=create_travel_booking($needChoice,2);$firstRow=travel_row($first);
check_travel($first['status']==='TRAVEL_PENDING'&&$firstRow['state']==='OFFERED','Conditional booking did not reserve ride');
$pendingEmail=$wpdb->get_row($wpdb->prepare("SELECT payload_json FROM wp_mi_email_outbox WHERE registration_id=%d AND template_type='REGISTRATION_CONFIRMATION' ORDER BY id DESC LIMIT 1",$firstRow['registration_id']));
$pendingSnapshot=json_decode($pendingEmail['payload_json']??'',true)['email_preview']??[];
check_travel(str_contains($pendingSnapshot['html']??'','mi_travel='.$firstRow['participant_id'])&&str_contains($pendingSnapshot['html']??'','/cancel/'.$firstRow['participant_id']),'Pending email does not provide separate travel-management and cancellation links');
$second=create_travel_booking($needChoice,3);$secondRow=travel_row($second);check_travel($secondRow['state']==='WAITING','Last car seat assigned twice');
check_travel(abs(strtotime($firstRow['offer_expires_at'].' UTC')-time()-86400)<8,'Proposal is not exactly 24 hours');
$earlyNotice=json_decode($wpdb->get_var($wpdb->prepare("SELECT payload_json FROM wp_mi_email_outbox WHERE registration_id=%d AND template_type='TRAVEL_UPDATE' ORDER BY id DESC LIMIT 1",$firstRow['registration_id'])),true)['email_preview'];
$expiryLabel=(new ReflectionMethod('MI_Travel','travel_date'))->invoke(null,strtotime($firstRow['offer_expires_at'].' UTC'));
check_travel(str_contains($earlyNotice['testo'],'il passaggio entro il '.$expiryLabel)&&str_contains($earlyNotice['html'],'<strong>Può accettare o rifiutare il passaggio entro il '.$expiryLabel.'</strong>'),'Offer deadline missing or not emphasized');
$greetedPerson=$wpdb->get_row($wpdb->prepare('SELECT first_name,last_name FROM wp_mi_participants WHERE id=%d',$firstRow['participant_id']));
check_travel(str_starts_with($earlyNotice['testo'],'Buongiorno Ada Esempio,') && str_contains($earlyNotice['testo'],'Per '.$greetedPerson['first_name'].' '.$greetedPerson['last_name'].' è disponibile'),'Proposal must address the buyer and identify the passenger');
check_travel(str_contains($earlyNotice['testo'],'Partenza da '.$firstRow['origin'].', il '.wp_date('j F Y',strtotime($firstRow['departure_at'].' UTC'),wp_timezone()).' alle ore '.wp_date('H:i',strtotime($firstRow['departure_at'].' UTC'),wp_timezone()).'.'),'Proposal must describe event, departure day and time in full sentences');
check_travel(str_contains($earlyNotice['testo'],"\n\nÈ previsto un rimborso spese di €12,00 a persona per l’intero viaggio di andata e ritorno, da versare direttamente al conducente.")&&str_contains($earlyNotice['testo'],"\n\nPer concordare i dettagli del viaggio, può contattare il referente della prenotazione:"),'Proposal must separate reimbursement and contact paragraphs');
$counter=$wpdb->get_row('SELECT * FROM wp_mi_event_counters WHERE event_id=42');check_travel((int)$counter['confirmed_count']===3,'Travel pending must reserve event capacity');
$token=travel_link_token($firstRow['participant_id']);
$passengerNotices=$wpdb->prepare("SELECT payload_json FROM wp_mi_email_outbox WHERE registration_id=%d AND template_type='TRAVEL_UPDATE' ORDER BY id DESC",$firstRow['registration_id']);
$beforeAcceptance=count($wpdb->get_results($passengerNotices));
check_travel(is_wp_error(MI_Travel::decide($firstRow['participant_id'],'bad','accept',$driverRow['participant_id'],$firstRow['offer_expires_at'])),'Invalid token accepted');
$accept=MI_Travel::decide($firstRow['participant_id'],$token,'accept',$driverRow['participant_id'],$firstRow['offer_expires_at'],0,['offer_revision'=>$firstRow['offer_revision']]);check_travel(true===$accept,'Ride accept failed: '.(is_wp_error($accept)?$accept->message:''));
$firstRow=travel_row($first);check_travel($firstRow['state']==='ASSIGNED','Accepted ride was not assigned');
$acceptedNotices=$wpdb->get_results($passengerNotices);
$driverNotice=json_decode($wpdb->get_var($wpdb->prepare("SELECT payload_json FROM wp_mi_email_outbox WHERE registration_id=%d AND template_type='TRAVEL_UPDATE' ORDER BY id DESC LIMIT 1",$driverRow['registration_id'])),true)['email_preview'];
$driverPerson=$wpdb->get_row($wpdb->prepare('SELECT first_name,last_name FROM wp_mi_participants WHERE id=%d',$driverRow['participant_id']));
foreach (['html','testo'] as $format) {
 $body=strip_tags($driverNotice[$format]);
 check_travel(str_contains($body,'Buongiorno Ada Esempio,') && str_contains($body,$greetedPerson['first_name'].' '.$greetedPerson['last_name'].' ha accettato il passaggio in auto con '.$driverPerson['first_name'].' '.$driverPerson['last_name'].' per Evento sintetico.') && str_contains($body,'i contatti di '.$greetedPerson['first_name'].' nella pagina Gestione degli spostamenti.'),'Driver acceptance notice must identify both people and the event');
}
check_travel(count($driverNotice['azioni'])===1 && $driverNotice['azioni'][0]['url']===MI_Travel::url($driverRow['participant_id']),'Acceptance notice must open the driver’s own travel page');
check_travel(count($acceptedNotices)===$beforeAcceptance+1,'Acceptance must send one passenger travel email');
$acceptedBody=json_decode($acceptedNotices[0]['payload_json'],true)['email_preview']['testo'];
check_travel(str_contains($acceptedBody,'Il passaggio per '.$greetedPerson['first_name'].' '.$greetedPerson['last_name'].' è confermato')&&str_contains($acceptedBody,'Riepilogo e pagamento')&&str_contains($acceptedBody,'Importo ancora da versare: 20,00 €')&&str_contains($acceptedBody,'€12,00'),'Acceptance must combine the ride details and resumed event payment');
$status=$wpdb->get_row($wpdb->prepare('SELECT * FROM wp_mi_registrations WHERE id=%d',$firstRow['registration_id']));check_travel($status['status']==='PENDING_PAYMENT'&&(int)$status['initial_due_cents']===2000,'Payment did not start after ride acceptance');
$driverToken=travel_link_token($driverRow['participant_id']);
$beforeWithdrawal=(int)$wpdb->get_var('SELECT MAX(id) FROM wp_mi_email_outbox');
$withdrawResult=MI_Travel::decide($driverRow['participant_id'],$driverToken,'withdraw');
check_travel(true===$withdrawResult,'Withdraw failed'.(is_wp_error($withdrawResult)?': '.$withdrawResult->get_error_message():''));
$withdrawalRows=$wpdb->get_results($wpdb->prepare("SELECT recipient,payload_json FROM wp_mi_email_outbox WHERE id>%d AND template_type='TRAVEL_UPDATE' ORDER BY id",$beforeWithdrawal));
check_travel(count($withdrawalRows)===2 && count(array_unique(array_column($withdrawalRows,'recipient')))===2,'Withdrawal must send one update per distinct address');
foreach ($withdrawalRows as $notice) {
 $message=json_decode($notice['payload_json'],true)['email_preview']['testo'];
 if ($notice['recipient']==='segreteria@example.invalid') check_travel(str_contains($message,'ha perso il passaggio assegnato') && str_contains($message,'in attesa di un altro passaggio'),'Missing passenger outcome in withdrawal report');
 else check_travel(str_contains($message,'le confermiamo il ritiro') && str_contains($message,'ha ritirato il passaggio precedentemente accettato'),'Shared address must receive both passenger and driver information');
}
$firstRow=travel_row($first);$status=$wpdb->get_row($wpdb->prepare('SELECT * FROM wp_mi_registrations WHERE id=%d',$firstRow['registration_id']));check_travel($firstRow['state']==='WAITING'&&$status['status']==='TRAVEL_PENDING'&&(int)$status['initial_due_cents']===0,'Driver withdrawal did not suspend conditional booking');
$newDriver=create_travel_booking($driverChoice,4);$firstRow=travel_row($first);check_travel($firstRow['state']==='OFFERED','Waiter was not matched after driver withdrawal');
$wpdb->update('wp_mi_travel',['offer_expires_at'=>gmdate('Y-m-d H:i:s',time()-1)],['participant_id'=>$firstRow['participant_id']]);MI_Travel::maintain(42);
check_travel(travel_row($first)['state']==='EXPIRED'&&travel_row($second)['state']==='OFFERED','Expired offer did not release seat to next waiter');
$response=MI_Travel::availability(['id'=>42]);check_travel($response instanceof WP_REST_Response&&count($response->data['rides'])===0,'Reserved seat exposed as available');
$booked=(int)$wpdb->get_var('SELECT COUNT(*) FROM wp_mi_registrations');
$bad=MI_Registration_Service::create(42,['buyer'=>['first_name'=>'Test','last_name'=>'Esempio','email'=>'test@example.invalid','phone'=>'+390000000000'],'tickets'=>['standard'=>1],'participants'=>[array_merge($person,['travel'=>['mode'=>'NEED','fallback'=>'ANYWAY','driver_id'=>travel_row($newDriver)['participant_id'],'price_cents'=>1200]])],'privacy_accepted'=>true],bin2hex(random_bytes(16)),false,'TEST',true);
check_travel(is_wp_error($bad)&&(int)$wpdb->get_var('SELECT COUNT(*) FROM wp_mi_registrations')===$booked,'Stale direct selection did not roll back booking');
$projection=MI_Travel::projection_fields($firstRow['participant_id'],42);check_travel(isset($projection['travel_state'])&&!str_contains(json_encode($projection),'travel_token'),'Projection missing fields or exposing private links');
$raceDriver=create_travel_booking($driverChoice,5);$raceId=travel_row($raceDriver)['participant_id'];
$jobs=[];
$workerOptions = php_ini_loaded_file()
 ? ['-c', php_ini_loaded_file()]
 : ['-n','-d','extension_dir='.ini_get('extension_dir'),'-d','extension=mbstring','-d','extension=mysqli'];
for($i=0;$i<2;$i++){
 $command=[PHP_BINARY,...$workerOptions,__FILE__,'worker',(string)$raceId];
 $pipes=[];$proc=proc_open($command,[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,null,null,['bypass_shell'=>true,'create_new_console'=>false]);check_travel(is_resource($proc),'Concurrency worker failed to start');fclose($pipes[0]);$jobs[]=[$proc,$pipes];
}
$successes=0;$workerResults=[];
foreach($jobs as[$proc,$pipes]){$output=stream_get_contents($pipes[1]);$errors=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$code=proc_close($proc);check_travel($code===0,'Worker failed: '.$errors.$output);preg_match('/\{"worker_success"[^\r\n]+\}/',$output,$match);$result=json_decode($match[0]??'',true);check_travel(is_array($result),'Worker output missing');$workerResults[]=$result;$successes+=(int)$result['worker_success'];}
check_travel($successes===1,'Concurrent requests did not produce exactly one seat assignment: '.json_encode($workerResults));
check_travel((int)$wpdb->get_var("SELECT COUNT(*) FROM wp_mi_travel WHERE driver_id=$raceId AND state='ASSIGNED'")===1,'Concurrent oversubscription');
// A declined proposal frees its seat, and returning to the queue goes to the end.
$secondRow=travel_row($second);$secondToken=travel_link_token($secondRow['participant_id']);
check_travel(true===MI_Travel::decide($secondRow['participant_id'],$secondToken,'decline',$secondRow['driver_id'],$secondRow['offer_expires_at'],0,['offer_revision'=>$secondRow['offer_revision']]),'Decline failed');
check_travel(travel_row($second)['state']==='DECLINED','Declined passenger automatically reoffered same seat');
$releaseNotice=json_decode($wpdb->get_var($wpdb->prepare("SELECT payload_json FROM wp_mi_email_outbox WHERE registration_id=(SELECT registration_id FROM wp_mi_travel WHERE participant_id=%d) AND template_type='TRAVEL_UPDATE' ORDER BY id DESC LIMIT 1",$secondRow['driver_id'])),true)['email_preview'];
check_travel($releaseNotice['oggetto']==='Posto auto liberato' && str_starts_with($releaseNotice['testo'],'Buongiorno ') && str_contains($releaseNotice['testo'],'ha rifiutato il passaggio da lei offerto per Evento sintetico.') && str_contains($releaseNotice['testo'],'Il posto nella sua auto è di nuovo disponibile.'),'Missing driver notice after refusal');
$declinedNotice=json_decode($wpdb->get_var($wpdb->prepare("SELECT payload_json FROM wp_mi_email_outbox WHERE registration_id=%d AND template_type='TRAVEL_UPDATE' ORDER BY id DESC LIMIT 1",$secondRow['registration_id'])),true)['email_preview'];
check_travel($declinedNotice['oggetto']==='Proposta di passaggio rifiutata' && str_contains($declinedNotice['testo'],'il rifiuto per ') && str_contains($declinedNotice['testo'],'sarà annullata automaticamente'),'Missing decline confirmation for required passenger');
check_travel(true===MI_Travel::decide($secondRow['participant_id'],$secondToken,'rejoin'),'Explicit rejoin failed');
// Deadline cancels only the participants who required a ride, releasing event capacity.
$GLOBALS['meta'][42]['_mi_travel']['deadline']=wp_date('Y-m-d\TH:i',time()-60);
$wpdb->query("UPDATE wp_mi_travel SET offer_expires_at='2000-01-01 00:00:00' WHERE state='OFFERED'");
MI_Travel::tick();
check_travel((int)$wpdb->get_var("SELECT COUNT(*) FROM wp_mi_registrations WHERE status='TRAVEL_PENDING'")===0,'Expired/declined conditional requests survived final deadline');
check_travel((int)$wpdb->get_var("SELECT confirmed_count FROM wp_mi_event_counters WHERE event_id=42")===4,'Final travel deadline did not release event places');
$event['id']=43;$event['capacity']=1;
$wpdb->insert('wp_mi_event_revisions',['event_id'=>43,'revision_number'=>1,'config_hash'=>str_repeat('b',64),'config_json'=>json_encode($event),'created_at'=>gmdate('Y-m-d H:i:s')]);
$GLOBALS['meta'][43]=['_mi_published_revision_id'=>$wpdb->insert_id,'_mi_travel'=>$event['travel'],'_mi_capacity'=>1,'_mi_waitlist_enabled'=>'1','_mi_event_starts_at'=>$start];
$eventDriver=create_travel_booking($driverChoice,7,43);$eventDriverRow=travel_row($eventDriver);
$eventWaiter=create_travel_booking(array_replace($needChoice,['route_key'=>ride_key(43,$eventDriverRow['participant_id']),'driver_id'=>(int)$eventDriverRow['participant_id'],'price_cents'=>1200]),8,43);$eventWaiterRow=travel_row($eventWaiter);
check_travel($eventWaiter['status']==='WAITLISTED'&&$eventWaiterRow['state']==='WAITING'&&!$eventWaiterRow['driver_id'],'Event waitlist consumed car seat');
$eventAvailability=MI_Travel::availability(['id'=>43]);check_travel(count($eventAvailability->data['rides'])===1&&$eventAvailability->data['accepting_new_requests'],'Event waiter hid free car seat: '.json_encode($eventAvailability->data));
check_travel((int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM wp_mi_email_outbox WHERE registration_id=%d AND template_type='TRAVEL_UPDATE' AND payload_json LIKE %s",$eventDriverRow['registration_id'],'%ha scelto un posto sulla tua auto%'))===0,'Event waitlist falsely notified a private driver before admission');
$cancelPerson=(int)$eventDriverRow['participant_id'];
$personal=str_repeat('a',64);
$additional=str_repeat('b',64);
$wpdb->update('wp_mi_participants',['cancellation_token_hash'=>hash('sha256',$personal)],['id'=>$cancelPerson]);
$wpdb->insert('wp_mi_cancellation_tokens',['participant_id'=>$cancelPerson,'token_hash'=>hash('sha256',$additional),'created_at'=>gmdate('Y-m-d H:i:s')]);
foreach([$personal,$additional] as $token)check_travel(!is_wp_error(MI_Registration_Service::participant_from_token($cancelPerson,$token)),'Valid cancellation link rejected');
$cancel=MI_Registration_Service::cancel_registration($eventDriverRow['registration_id'],'TEST',true,false);check_travel(!is_wp_error($cancel),'Driver event cancellation failed');
foreach([$personal,$additional] as $token)check_travel(is_wp_error(MI_Registration_Service::participant_from_token($cancelPerson,$token)),'Cancelled booking link still works');
check_travel(!(int)$wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM wp_mi_cancellation_tokens WHERE participant_id=%d',$cancelPerson)),'Additional cancellation token retained');
check_travel(!$wpdb->get_var($wpdb->prepare('SELECT cancellation_token_hash FROM wp_mi_participants WHERE id=%d',$cancelPerson)),'Primary cancellation token retained');
$wpdb->update('wp_mi_participants',['cancellation_token_hash'=>hash('sha256',$personal)],['id'=>$cancelPerson]);
check_travel(is_wp_error(MI_Registration_Service::cancel_participant_with_token($cancelPerson,$personal)),'Legacy link accepted after cancellation');
$eventWaiterBooking=$wpdb->get_row($wpdb->prepare('SELECT * FROM wp_mi_registrations WHERE id=%d',$eventWaiterRow['registration_id']));check_travel($eventWaiterBooking['status']==='WAITLIST_OFFERED','Event waitlist did not advance');
$accepted=MI_Registration_Service::respond_waitlist_offer($eventWaiterRow['registration_id'],'','ACCEPT',false);
check_travel(is_wp_error($accepted),'Event offer accepted without token');
// The raw event-offer token is only in its email, not in SQL: use the production verifier with a known synthetic hash.
$offerToken=str_repeat('c',64);$wpdb->update('wp_mi_registrations',['waitlist_offer_token_hash'=>hash('sha256',$offerToken)],['id'=>$eventWaiterRow['registration_id']]);
$accepted=MI_Registration_Service::respond_waitlist_offer($eventWaiterRow['registration_id'],$offerToken,'ACCEPT');check_travel($accepted==='ACCEPTED','Event acceptance failed');
$eventWaiterBooking=$wpdb->get_row($wpdb->prepare('SELECT * FROM wp_mi_registrations WHERE id=%d',$eventWaiterRow['registration_id']));check_travel($eventWaiterBooking['status']==='TRAVEL_PENDING'&&(int)$eventWaiterBooking['initial_due_cents']===0,'Event acceptance bypassed required ride');
$event['id']=44;$event['capacity']=50;
$wpdb->insert('wp_mi_event_revisions',['event_id'=>44,'revision_number'=>1,'config_hash'=>str_repeat('d',64),'config_json'=>json_encode($event),'created_at'=>gmdate('Y-m-d H:i:s')]);
$GLOBALS['meta'][44]=['_mi_published_revision_id'=>$wpdb->insert_id,'_mi_travel'=>$event['travel'],'_mi_capacity'=>50,'_mi_waitlist_enabled'=>'1','_mi_event_starts_at'=>$start];
$resizable=create_travel_booking(array_replace($driverChoice,['seats'=>2]),9,44);$resizableRow=travel_row($resizable);
$zeroDriver=create_travel_booking(['mode'=>'DRIVER','seats'=>0],20,44);$zeroDriverRow=travel_row($zeroDriver);
$zeroToken=travel_link_token($zeroDriverRow['participant_id']);
$missingDetails=MI_Travel::decide($zeroDriverRow['participant_id'],$zeroToken,'update_seats',0,'',1,['expected_route'=>offer_route_version($zeroDriverRow['participant_id']),'expected_seats'=>0]+['origin'=>'','departure'=>'','price'=>'']);
check_travel(is_wp_error($missingDetails),'Zero-seat offer reactivated without a valid departure location');
$validDetails=['origin'=>'Roma, Piazza Esempio','departure'=>wp_date('d/m/Y H:i',time()+4*86400+7200),'price'=>'12,00'];
check_travel(true===MI_Travel::decide($zeroDriverRow['participant_id'],$zeroToken,'update_seats',0,'',1,['expected_route'=>offer_route_version($zeroDriverRow['participant_id']),'expected_seats'=>0]+$validDetails),'Zero-seat offer could not be activated with valid details');
$zeroDriverRow=travel_row($zeroDriver);check_travel((int)$zeroDriverRow['seats']===1&&$zeroDriverRow['origin']==='Roma, Piazza Esempio'&&!empty($zeroDriverRow['departure_at']),'Valid route details were not stored on offer activation');
$resizableToken=travel_link_token($resizableRow['participant_id']);
$rideChoice=array_replace($needChoice,['fallback'=>'ANYWAY','route_key'=>ride_key(44,$resizableRow['participant_id']),'driver_id'=>(int)$resizableRow['participant_id'],'price_cents'=>1200]);
$changedRoute=['origin'=>'Piazza Nuova'];
check_travel(true===MI_Travel::decide($resizableRow['participant_id'],$resizableToken,'update_seats',0,'',2,['expected_route'=>offer_route_version($resizableRow['participant_id']),'expected_seats'=>2]+$changedRoute),'Empty car could not change departure point');
$stalePayload=['buyer'=>['first_name'=>'Ada','last_name'=>'Esempio','email'=>'ada@example.invalid','phone'=>'+390000000000'],'tickets'=>['standard'=>1],'participants'=>[array_merge($person,['travel'=>$rideChoice])],'privacy_accepted'=>true];
$beforeCount=$wpdb->get_var('SELECT COUNT(*) FROM wp_mi_registrations');
$staleResult=MI_Registration_Service::create(44,$stalePayload,bin2hex(random_bytes(16)),false,'TEST',true);
check_travel(is_wp_error($staleResult)&&$beforeCount===$wpdb->get_var('SELECT COUNT(*) FROM wp_mi_registrations'),'Changed route booked without a fresh selection');
$rideChoice['route_key']=ride_key(44,$resizableRow['participant_id']);
$rideOne=create_travel_booking($rideChoice,10,44);$rideOneRow=travel_row($rideOne);
check_travel($rideOneRow['state']==='ASSIGNED','Direct test passenger was not assigned');
$driverId = $resizableRow['participant_id'];
$wpdb->update('wp_mi_travel',['seats'=>3],['participant_id'=>$driverId]);
check_travel(is_wp_error(MI_Travel::decide($driverId,$resizableToken,'reduce_seats',0,'',1,['expected_seats'=>2])) && (int)travel_row($resizable)['seats']===3,'Stale withdrawal erased a concurrent increase');
$wpdb->update('wp_mi_travel',['seats'=>2,'departure_at'=>gmdate('Y-m-d H:i:s',time()-60)],['participant_id'=>$driverId]);
check_travel(is_wp_error(MI_Travel::decide($driverId,$resizableToken,'withdraw')) && travel_row($rideOne)['state']==='ASSIGNED','Withdrawal after departure revoked a confirmed ride');
$wpdb->update('wp_mi_travel',['departure_at'=>$resizableRow['departure_at']],['participant_id'=>$driverId]);
$beforeReduction=(int)$wpdb->get_var('SELECT MAX(id) FROM wp_mi_email_outbox');
check_travel(true===MI_Travel::decide($resizableRow['participant_id'],$resizableToken,'reduce_seats',0,'',1,['expected_seats'=>2]),'Partial withdrawal of free seat failed');
$reductionNotices=$wpdb->get_results($wpdb->prepare("SELECT registration_id,recipient,payload_json FROM wp_mi_email_outbox WHERE id>%d",$beforeReduction));
check_travel(count($reductionNotices)===2 && count(array_unique(array_column($reductionNotices,'recipient')))===2,'Expected one notice per driver and secretariat address');
foreach ($reductionNotices as $notice) {
 $message=json_decode($notice['payload_json'],true)['email_preview']['testo'];
 check_travel((int)$notice['registration_id']===(int)$resizableRow['registration_id'] && str_contains($message,'1 posto libero') && str_contains($message,'Non restano posti liberi.'),'Wrong recipient or free-seat totals for reduction');
}
check_travel(travel_row($rideOne)['state']==='ASSIGNED'&&(int)travel_row($resizable)['seats']===1,'Partial withdrawal changed assigned passenger');
check_travel(is_wp_error(MI_Travel::decide($resizableRow['participant_id'],$resizableToken,'reduce_seats',0,'',0,['expected_seats'=>1])),'Partial withdrawal removed occupied seat');
check_travel(is_wp_error(MI_Travel::decide($resizableRow['participant_id'],$resizableToken,'reduce_seats',0,'',2,['expected_seats'=>1])),'Partial withdrawal increased offer');
check_travel(true===MI_Travel::decide($resizableRow['participant_id'],$resizableToken,'update_seats',0,'',2,['expected_route'=>offer_route_version($resizableRow['participant_id']),'expected_seats'=>1]),'Could not restore fixture offer');
check_travel(true===MI_Travel::decide($resizableRow['participant_id'],$resizableToken,'update_seats',0,'',1,['expected_route'=>offer_route_version($resizableRow['participant_id']),'expected_seats'=>2]),'Driver could not reduce unoccupied offer');
check_travel((int)travel_row($resizable)['seats']===1,'Reduced seat count was not stored');
check_travel(true===MI_Travel::decide($resizableRow['participant_id'],$resizableToken,'update_seats',0,'',2,['expected_route'=>offer_route_version($resizableRow['participant_id']),'expected_seats'=>1]),'Driver could not increase offer');
$rideTwo=create_travel_booking($rideChoice,11,44);$rideTwoRow=travel_row($rideTwo);
$blockedShrink=MI_Travel::decide($resizableRow['participant_id'],$resizableToken,'update_seats',0,'',1,['expected_route'=>offer_route_version($resizableRow['participant_id']),'expected_seats'=>2]);
check_travel(is_wp_error($blockedShrink),'Driver reduced below assigned seats');
$rideTwoToken=travel_link_token($rideTwoRow['participant_id']);
check_travel(is_wp_error(MI_Travel::decide($rideTwoRow['participant_id'],$rideTwoToken,'own')),'Released assigned ride without confirmation');
check_travel(true===MI_Travel::decide($rideTwoRow['participant_id'],$rideTwoToken,'own',$rideTwoRow['driver_id'],'',0,release_choice($rideTwoRow)),'Passenger could not release assigned ride');
foreach ([$rideTwoRow['registration_id']=>'La sua iscrizione all’evento resta attiva.', $resizableRow['registration_id']=>'Il posto nella sua auto è di nuovo disponibile.'] as $registration=>$closing) {
 $messages=$wpdb->get_col($wpdb->prepare("SELECT payload_json FROM wp_mi_email_outbox WHERE registration_id=%d AND template_type='TRAVEL_UPDATE' ORDER BY id DESC",$registration));
 $found=false;
 foreach ($messages as $payload) {
  $body=json_decode($payload,true)['email_preview']['testo'];
  if (str_starts_with($body,'Buongiorno ') && str_contains($body,'Evento sintetico') && str_contains($body,'con mezzi propri') && str_contains($body,$closing)) $found=true;
 }
 check_travel($found,'Missing personal confirmation after releasing assigned ride: '.$closing);
}
$driverNotice=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM wp_mi_email_outbox WHERE registration_id=%d AND template_type='TRAVEL_UPDATE' AND payload_json LIKE %s",$resizableRow['registration_id'],'%ha rinunciato al passaggio%'));
check_travel($driverNotice>0,'Driver was not notified when assigned passenger chose independent travel');
check_travel(true===MI_Travel::decide($resizableRow['participant_id'],$resizableToken,'update_seats',0,'',1,['expected_route'=>offer_route_version($resizableRow['participant_id']),'expected_seats'=>2]),'Driver could not reduce offer after seat was released');
$seatAudit=json_decode($wpdb->get_var($wpdb->prepare("SELECT detail_json FROM wp_mi_registration_events WHERE registration_id=%d AND event_type='TRAVEL_UPDATE_SEATS' ORDER BY id DESC LIMIT 1",$resizableRow['registration_id'])),true);
check_travel(($seatAudit['previous_seats']??null)===2&&($seatAudit['seats']??null)===1,'Seat change audit did not retain old and new counts');
check_travel(true===MI_Travel::decide($resizableRow['participant_id'],$resizableToken,'update_seats',0,'',2,['expected_route'=>offer_route_version($resizableRow['participant_id']),'expected_seats'=>1]),'Driver could not reopen a seat for cancellation test');
$rideThree=create_travel_booking($rideChoice,12,44);$rideThreeRow=travel_row($rideThree);
$cancelledRide=MI_Registration_Service::cancel_participant($rideThreeRow['participant_id'],'TEST');
check_travel($cancelledRide==='CANCELLED','Assigned passenger cancellation failed');
$cancelNotice=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM wp_mi_email_outbox WHERE registration_id=%d AND template_type='TRAVEL_UPDATE' AND payload_json LIKE %s",$resizableRow['registration_id'],'%ha annullato la partecipazione a Evento sintetico.%'));
check_travel($cancelNotice>0,'Driver was not notified when assigned passenger cancelled participation');
// When the driver withdraws within 24 hours of the travel deadline, each required passenger gets a final 24-hour choice window.
$event['id']=45;$event['capacity']=50;$event['travel']['deadline']=$deadline;
$wpdb->insert('wp_mi_event_revisions',['event_id'=>45,'revision_number'=>1,'config_hash'=>str_repeat('e',64),'config_json'=>json_encode($event),'created_at'=>gmdate('Y-m-d H:i:s')]);
$GLOBALS['meta'][45]=['_mi_published_revision_id'=>$wpdb->insert_id,'_mi_travel'=>$event['travel'],'_mi_capacity'=>50,'_mi_waitlist_enabled'=>'1','_mi_event_starts_at'=>$start];
$lateDriver=create_travel_booking(array_replace($driverChoice,['seats'=>2]),30,45);$lateDriverRow=travel_row($lateDriver);
$lateChoice=array_replace($needChoice,['fallback'=>'REQUIRED','route_key'=>ride_key(45,$lateDriverRow['participant_id']),'driver_id'=>(int)$lateDriverRow['participant_id'],'price_cents'=>1200]);
$lateOwn=create_travel_booking($lateChoice,31,45);$lateOwnRow=travel_row($lateOwn);
$lateCancel=create_travel_booking($lateChoice,32,45);$lateCancelRow=travel_row($lateCancel);
check_travel($lateOwnRow['state']==='ASSIGNED'&&$lateCancelRow['state']==='ASSIGNED','Late-loss passengers were not initially assigned');
$nearDeadline=wp_date('Y-m-d\\TH:i',time()+12*3600);
$GLOBALS['meta'][45]['_mi_travel']['deadline']=$nearDeadline;
$lateDriverToken=travel_link_token($lateDriverRow['participant_id']);
$lateIncrease=MI_Travel::decide($lateDriverRow['participant_id'],$lateDriverToken,'update_seats',0,'',3,['expected_route'=>offer_route_version($lateDriverRow['participant_id']),'expected_seats'=>2]+['origin'=>'','departure'=>'','price'=>'']);
check_travel(is_wp_error($lateIncrease)&&(int)travel_row($lateDriver)['seats']===2,'Driver increased offer during the final 24-hour response window');
$lateDriverCancelled=MI_Registration_Service::cancel_participant($lateDriverRow['participant_id'],'TEST');
check_travel($lateDriverCancelled==='CANCELLED','Late-loss driver cancellation failed');
$lateOwnRow=travel_row($lateOwn);$lateCancelRow=travel_row($lateCancel);
check_travel($lateOwnRow['state']==='WAITING'&&$lateCancelRow['state']==='WAITING'&&!empty($lateOwnRow['decision_deadline_at'])&&!empty($lateCancelRow['decision_deadline_at']),'Required passengers did not receive the grace deadline');
$graceDeadline=strtotime($lateOwnRow['decision_deadline_at'].' UTC');
check_travel(abs($graceDeadline-time()-86400)<8,'Grace period was not 24 hours from driver loss');
check_travel((int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM wp_mi_email_outbox WHERE registration_id=%d AND template_type='TRAVEL_UPDATE' AND payload_json LIKE %s",$lateOwnRow['registration_id'],'%Per conservare il posto di%'))>0,'Passenger was not told how to resolve a lost ride');
$GLOBALS['meta'][45]['_mi_travel']['deadline']=wp_date('Y-m-d\\TH:i',time()-60);
$lateOwnToken=travel_link_token($lateOwnRow['participant_id']);
check_travel(true===MI_Travel::decide($lateOwnRow['participant_id'],$lateOwnToken,'own'),'Passenger could not choose independent travel after assignment deadline');
check_travel(MI_Registration_Service::cancel_participant($lateOwnRow['participant_id'],'TRAVEL_DEADLINE')==='SKIPPED','Stale deadline cancelled autonomous passenger');
$lateOwnBooking=$wpdb->get_row($wpdb->prepare('SELECT status FROM wp_mi_registrations WHERE id=%d',$lateOwnRow['registration_id']));
check_travel($lateOwnBooking['status']==='PENDING_PAYMENT','Independent-travel choice did not restore the event booking');
$elapsedStart = wp_date('Y-m-d\TH:i',time()-60);
$GLOBALS['meta'][45]['_mi_event_starts_at']=$elapsedStart;
$wpdb->update('wp_mi_travel',['decision_deadline_at'=>gmdate('Y-m-d H:i:s',MI_Travel::local_timestamp($elapsedStart))],['participant_id'=>$lateCancelRow['participant_id']]);
MI_Travel::tick();
$lateCancelBooking=$wpdb->get_row($wpdb->prepare('SELECT status FROM wp_mi_registrations WHERE id=%d',$lateCancelRow['registration_id']));
check_travel($lateCancelBooking['status']==='CANCELLED'&&(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM wp_mi_email_outbox WHERE registration_id=%d AND template_type='PARTICIPANT_CANCEL_SECRETARIAT'",$lateCancelRow['registration_id']))===1,'Expired grace period did not cancel the participant and inform the secretariat');
// A group booking gets one driver notice and one passenger message with a personal link per person.
$event['id']=47;$event['capacity']=50;$event['travel']['deadline']=$deadline;
$wpdb->insert('wp_mi_event_revisions',['event_id'=>47,'revision_number'=>1,'config_hash'=>str_repeat('f',64),'config_json'=>json_encode($event),'created_at'=>gmdate('Y-m-d H:i:s')]);
$GLOBALS['meta'][47]=['_mi_published_revision_id'=>$wpdb->insert_id,'_mi_travel'=>$event['travel'],'_mi_capacity'=>50,'_mi_waitlist_enabled'=>'1','_mi_event_starts_at'=>$start];
$groupDriver=create_travel_booking(array_replace($driverChoice,['seats'=>2]),47,47);$groupDriverRow=travel_row($groupDriver);
$groupPayload=['buyer'=>['first_name'=>'Ada','last_name'=>'Esempio','email'=>'ada@example.invalid','phone'=>'+390000000000'],'tickets'=>['standard'=>2],'participants'=>[array_replace($person,['first_name'=>'Persona A','last_name'=>'Esempio','ticket_index'=>1]),array_replace($person,['first_name'=>'Persona B','last_name'=>'Esempio','ticket_index'=>2])],'travel_booking'=>['mode'=>'NEED','fallback'=>'ANYWAY','assignments'=>[['route_key'=>ride_key(47,$groupDriverRow['participant_id']),'driver_id'=>(int)$groupDriverRow['participant_id'],'seats'=>2,'price_cents'=>1200]]],'privacy_accepted'=>true];
$groupBooking=MI_Registration_Service::create(47,$groupPayload,bin2hex(random_bytes(16)),false,'TEST',true);check_travel(!is_wp_error($groupBooking),'Group travel registration failed');
$groupBookingRow=travel_row($groupBooking);$groupPassengerNotices=$wpdb->get_results($wpdb->prepare("SELECT payload_json FROM wp_mi_email_outbox WHERE registration_id=%d AND template_type='TRAVEL_UPDATE'",$groupBookingRow['registration_id']));
check_travel(count($groupPassengerNotices)===0,'Group passengers received an extra travel notice');
$groupId = (int)$groupBookingRow['registration_id'];
$confirmations = $wpdb->get_col("SELECT payload_json FROM wp_mi_email_outbox WHERE registration_id=$groupId AND template_type='REGISTRATION_CONFIRMATION'");
check_travel(count($confirmations)===1,'Expected one group confirmation');
$preview = json_decode($confirmations[0],true)['email_preview'];
$passengerIds = $wpdb->get_col("SELECT participant_id FROM wp_mi_travel WHERE registration_id=$groupId");
check_travel(count($passengerIds)===2,'Expected two registered passengers');
foreach ($passengerIds as $passengerId) {
 $link = MI_Travel::url($passengerId);
 check_travel(str_contains($preview['html'],esc_url($link)) && str_contains($preview['testo'],$link),'Missing individual travel link in group confirmation');
}
$groupDriverNotices=$wpdb->get_results($wpdb->prepare("SELECT payload_json FROM wp_mi_email_outbox WHERE registration_id=%d AND template_type='TRAVEL_UPDATE' AND payload_json LIKE %s",$groupDriverRow['registration_id'],'%Persona A%'));
check_travel(count($groupDriverNotices)===1&&str_contains($groupDriverNotices[0]['payload_json'],'Persona B'),'Driver did not receive a single combined group notice');
echo "PASS travel offer edit, committed-seat guard, audit trail, and driver notices for passenger release/cancellation.\n";
echo "PASS MariaDB travel integration: production schema and registration, last seat, full 24h, invalid token, acceptance/payment, driver withdrawal, expiry/FIFO, availability and transaction rollback.\n";
echo "PASS concurrent last-seat requests, decline/rejoin and final conditional-participation cancellation.\n";
echo "PASS independent event/car waitlists, driver cancellation, event offer token and conditional state on event acceptance.\n";

$waiterToken=travel_link_token($eventWaiterRow['participant_id']);
check_travel(MI_Travel::decide($eventWaiterRow['participant_id'],$waiterToken,'own')===true,'Waitlisted passenger cannot choose own travel');
$admittedBooking=$wpdb->get_row($wpdb->prepare('SELECT * FROM wp_mi_registrations WHERE id=%d',$eventWaiterRow['registration_id']));
$admittedDeadline=strtotime($admittedBooking['expires_at'].' UTC');
check_travel($admittedBooking['status']==='PENDING_PAYMENT' && $admittedBooking['expires_at']===$admittedBooking['payment_deadline_at'],'Waitlist payment deadline missing after travel wait');
check_travel(abs($admittedDeadline-time()-48*3600)<10,'Waitlist payment window differs from the ordinary accepted offer');

$groupToken=travel_link_token($groupDriverRow['participant_id']);
check_travel(MI_Travel::decide($groupDriverRow['participant_id'],$groupToken,'withdraw')===true,'Optional driver withdrawal failed');
$groupBookingId=$groupBookingRow['registration_id'];
$notice=json_decode($wpdb->get_var($wpdb->prepare("SELECT payload_json FROM wp_mi_email_outbox WHERE registration_id=%d AND template_type='TRAVEL_UPDATE' ORDER BY id DESC LIMIT 1",$groupBookingId)),true);
$afterWithdrawal=$wpdb->get_var($wpdb->prepare('SELECT status FROM wp_mi_registrations WHERE id=%d',$groupBookingId));
check_travel($afterWithdrawal==='PENDING_PAYMENT' && !str_contains($notice['email_preview']['testo'],'resta confermata') && str_contains($notice['email_preview']['testo'],'all’evento resta attiva e le scadenze di pagamento restano invariate.') && str_contains($notice['email_preview']['testo'],'Persona A'),'Unpaid optional passenger lost pending payment status or received an incorrect confirmation');
$groupPassengerToken=travel_link_token($groupBookingRow['participant_id']);
check_travel(MI_Travel::decide($groupBookingRow['participant_id'],$groupPassengerToken,'own')===true,'Autonomous decision failed');
$projection=MI_Travel::projection_fields($groupBookingRow['participant_id'],47);
check_travel($projection['travel_mode']==='Autonomo' && $projection['travel_origin']==='' && $projection['travel_departure']==='','Own travel retains old ride details');

$record=$wpdb->get_row($wpdb->prepare('SELECT * FROM wp_mi_registrations WHERE id=%d',$groupBookingId));
$snapshot=json_decode($record['snapshot_json'],true);
$snapshot['event']['reservation_minutes']=60;
$past=gmdate('Y-m-d H:i:s',time()-3600);
$wpdb->update('wp_mi_registrations',['snapshot_json'=>json_encode($snapshot),'expires_at'=>$past,'payment_deadline_at'=>$past],['id'=>$groupBookingId]);
$wpdb->insert('wp_mi_payments',['registration_id'=>$groupBookingId,'effective_at'=>$past,'amount_cents'=>1000,'payment_source'=>'CASH','created_at'=>$past]);
MI_Registration_Service::expire_due_registrations();
check_travel($wpdb->get_var($wpdb->prepare('SELECT workspace_last_error FROM wp_mi_registrations WHERE id=%d',$groupBookingId))==='payment_expiry_review_required','Unallocated legacy payment was not flagged');
require __DIR__.'/../modulo-iscrizioni/includes/class-mi-sheet-open.php';
$confirm=new ReflectionMethod(MI_Sheet_Open::class,'confirm_projection');
foreach (['payment_expiry_review_required','payment_deadline_review_required','remote_temporarily_unavailable'] as $error) {
 $wpdb->update('wp_mi_registrations',['workspace_last_error'=>$error,'workspace_status'=>'PENDING'],['id'=>$groupBookingId]);
 $revision=$wpdb->get_var($wpdb->prepare('SELECT workspace_revision FROM wp_mi_registrations WHERE id=%d',$groupBookingId));
 $confirm->invoke(null,47,[['id'=>$groupBookingId,'revision'=>$revision]]);
 $stored=$wpdb->get_row($wpdb->prepare('SELECT workspace_last_error,workspace_status FROM wp_mi_registrations WHERE id=%d',$groupBookingId));
 check_travel($stored['workspace_status']==='SYNCED' && $stored['workspace_last_error']===($error==='remote_temporarily_unavailable'?null:$error),'Projection receipt lost a payment warning or retained a transient error');
}
echo "PASS audit regressions: waitlist payment term after travel, optional ride notice, historical autonomous projection, persistent payment review after sheet confirmation.\n";

// Public capacity choice must roll back every write until the group explicitly accepts.
$choiceEvent=array_replace($event,['id'=>154,'capacity'=>1,'travel'=>['enabled'=>false],'waitlist_capacity'=>5,'pricing_mode'=>'ZERO','economic_mode'=>'REGISTRATION_ONLY']);
$wpdb->insert('wp_mi_event_revisions',['event_id'=>154,'revision_number'=>1,'config_hash'=>str_repeat('c',64),'config_json'=>json_encode($choiceEvent),'created_at'=>gmdate('Y-m-d H:i:s')]);
$GLOBALS['meta'][154]=['_mi_published_revision_id'=>$wpdb->insert_id,'_mi_capacity'=>1,'_mi_waitlist_enabled'=>'1'];
$choicePayload=['buyer'=>['first_name'=>'Ada','last_name'=>'Test','email'=>'ada@example.invalid','phone'=>'+390000000000'],'tickets'=>['standard'=>2],'participants'=>[$person,array_replace($person,['ticket_index'=>2,'first_name'=>'Luca'])],'privacy_accepted'=>true,'started_at'=>time()-5];
$choiceKey=bin2hex(random_bytes(16));
$beforeMail=(int)$wpdb->get_var('SELECT COUNT(*) FROM wp_mi_email_outbox');
$choiceResult=MI_Registration_Service::create(154,$choicePayload,$choiceKey);
check_travel(is_wp_error($choiceResult)&&$choiceResult->code==='mi_waitlist_confirmation_required'&&$choiceResult->data['availability']['remaining']===1,'Public oversized group was silently waitlisted');
check_travel((int)$wpdb->get_var('SELECT COUNT(*) FROM wp_mi_registrations WHERE event_id=154')===0&&(int)$wpdb->get_var('SELECT COUNT(*) FROM wp_mi_email_outbox')===$beforeMail,'Rejected choice wrote registration or email');
check_travel((int)$wpdb->get_var('SELECT COUNT(*) FROM wp_mi_event_counters WHERE event_id=154')===0,'Rejected choice did not roll back counters');
$choicePayload['waitlist_accepted']=true;
$choiceResult=MI_Registration_Service::create(154,$choicePayload,$choiceKey);
check_travel(!is_wp_error($choiceResult)&&$choiceResult['status']==='WAITLISTED','Accepted group did not enter waitlist');
$counts=$wpdb->get_row('SELECT confirmed_count,waitlisted_count FROM wp_mi_event_counters WHERE event_id=154');
check_travel((int)$counts['confirmed_count']===0&&(int)$counts['waitlisted_count']===2,'Group was split or consumed available seat');
$replay=MI_Registration_Service::create(154,$choicePayload,$choiceKey);
check_travel(!is_wp_error($replay)&&$replay['replayed']&&(int)$wpdb->get_var('SELECT COUNT(*) FROM wp_mi_registrations WHERE event_id=154')===1,'Accepted choice retry duplicated registration');
$singlePayload=$choicePayload;$singlePayload['tickets']['standard']=1;$singlePayload['participants'][0]['first_name']='Partecipante singolo';$singlePayload['participants'][0]['last_name']='Prova posti';array_pop($singlePayload['participants']);unset($singlePayload['waitlist_accepted']);
$singleResult=MI_Registration_Service::create(154,$singlePayload,bin2hex(random_bytes(16)));
check_travel(!is_wp_error($singleResult)&&$singleResult['status']==='CONFIRMED','Single person cannot use remaining seat: '.json_encode($singleResult));
$singlePayload['participants'][0]['first_name']='Secondo partecipante';$singlePayload['participants'][0]['last_name']='Prova posti';$lateResult=MI_Registration_Service::create(154,$singlePayload,bin2hex(random_bytes(16)));
check_travel(is_wp_error($lateResult)&&$lateResult->code==='mi_waitlist_confirmation_required'&&$lateResult->data['availability']['remaining']===0,'Taken last seat did not request fresh choice');
echo "PASS public waitlist choice on InnoDB: rollback, no mail, explicit whole group, counters, replay, remaining seat and changed capacity.\n";

$soloId=(int)$wpdb->get_var("SELECT id FROM wp_mi_registrations WHERE event_id=154 AND status='CONFIRMED'");
check_travel(MI_Registration_Service::cancel_registration($soloId,'TEST',true,false)==='CANCELLED','Cannot free test seat');
$original=$wpdb->get_row("SELECT * FROM wp_mi_registrations WHERE event_id=154 AND status='WAITLIST_OFFERED'");
check_travel($original&&$original['waitlist_partial_type']==='standard','Pair did not receive partial offer');
$token=bin2hex(random_bytes(32));$wpdb->update('wp_mi_registrations',['waitlist_offer_token_hash'=>hash('sha256',$token)],['id'=>$original['id']]);
$offer=MI_Registration_Service::waitlist_offer_from_token($original['id'],$token);
check_travel(!is_wp_error($offer)&&count($offer['eligible_people'])===2,'Missing public choice of participant');
$chosen=(int)$offer['eligible_people'][1]['id'];
$accepted=MI_Registration_Service::respond_waitlist_offer($original['id'],$token,'ACCEPT',false,$chosen);
check_travel($accepted==='ACCEPTED','Partial acceptance failed');
$waiting=$wpdb->get_row($wpdb->prepare('SELECT * FROM wp_mi_registrations WHERE id=%d',$original['id']));
check_travel($waiting['status']==='WAITLISTED'&&$waiting['created_at']===$original['created_at']&&(int)$waiting['total_qty']===1,'Remaining person lost original priority');
$acceptedPerson=$wpdb->get_row($wpdb->prepare('SELECT r.status,r.total_qty FROM wp_mi_registrations r JOIN wp_mi_participants p ON p.registration_id=r.id WHERE p.id=%d',$chosen));
check_travel($acceptedPerson['status']==='CONFIRMED'&&(int)$acceptedPerson['total_qty']===1,'Wrong person accepted');
$counts=$wpdb->get_row('SELECT confirmed_count,waitlisted_count FROM wp_mi_event_counters WHERE event_id=154');
check_travel((int)$counts['confirmed_count']===1&&(int)$counts['waitlisted_count']===1,'Partial acceptance counted twice');
echo "PASS partial offer chooses second participant and preserves the first participant’s queue priority.\n";

foreach (['TOGETHER'=>155,'EXPIRE'=>156] as $decision=>$eventId) {
 $eventCopy=array_replace($choiceEvent,['id'=>$eventId]);
 $wpdb->insert('wp_mi_event_revisions',['event_id'=>$eventId,'revision_number'=>1,'config_hash'=>str_repeat('d',64),'config_json'=>json_encode($eventCopy),'created_at'=>gmdate('Y-m-d H:i:s')]);
 $GLOBALS['meta'][$eventId]=['_mi_published_revision_id'=>$wpdb->insert_id,'_mi_capacity'=>1,'_mi_waitlist_enabled'=>'1'];
 $seat=MI_Registration_Service::create($eventId,$singlePayload,bin2hex(random_bytes(16)));
 $pair=MI_Registration_Service::create($eventId,$choicePayload,bin2hex(random_bytes(16)));
 $nextPayload=$singlePayload;$nextPayload['participants'][0]['first_name']='Seconda in coda';$nextPayload['participants'][0]['last_name']='Prova posti';$nextPayload['waitlist_accepted']=true;
 $next=MI_Registration_Service::create($eventId,$nextPayload,bin2hex(random_bytes(16)));
 check_travel($seat['status']==='CONFIRMED'&&$pair['status']==='WAITLISTED'&&$next['status']==='WAITLISTED','Invalid queue fixture');
 $seatId=$wpdb->get_var($wpdb->prepare('SELECT id FROM wp_mi_registrations WHERE order_code=%s',$seat['order_code']));
 MI_Registration_Service::cancel_registration($seatId,'TEST',true,false);
 $offer=$wpdb->get_row($wpdb->prepare('SELECT * FROM wp_mi_registrations WHERE order_code=%s',$pair['order_code']));
 check_travel($offer['waitlist_partial_type']==='standard','First pair bypassed');
 $token=bin2hex(random_bytes(32));
 $fields=['waitlist_offer_token_hash'=>hash('sha256',$token)];
 if($decision==='EXPIRE')$fields['waitlist_offer_expires_at']=gmdate('Y-m-d H:i:s',time()-60);
 $wpdb->update('wp_mi_registrations',$fields,['id'=>$offer['id']]);
 $result=MI_Registration_Service::respond_waitlist_offer($offer['id'],$token,$decision);
 check_travel($result===($decision==='EXPIRE'?'EXPIRED':'TOGETHER'),'Failed partial decision '.$decision);
 $after=$wpdb->get_row($wpdb->prepare('SELECT * FROM wp_mi_registrations WHERE id=%d',$offer['id']));
 check_travel($after['status']===($decision==='EXPIRE'?'EXPIRED':'WAITLISTED')&&$after['created_at']===$offer['created_at'],'Wrong state after partial decision');
 check_travel($wpdb->get_var($wpdb->prepare('SELECT status FROM wp_mi_registrations WHERE order_code=%s',$next['order_code']))==='WAITLIST_OFFERED','Freed seat did not pass to next person');
 $counts=$wpdb->get_row($wpdb->prepare('SELECT * FROM wp_mi_event_counters WHERE event_id=%d',$eventId));
 check_travel((int)$counts['confirmed_count']===1&&(int)$counts['waitlisted_count']===($decision==='EXPIRE'?0:2),'Wrong queue counters after '.$decision);
 $nextId = (int) $wpdb->get_var($wpdb->prepare('SELECT id FROM wp_mi_registrations WHERE order_code=%s', $next['order_code']));
 $ordinaryDecision = $decision === 'EXPIRE' ? 'EXPIRE' : 'DECLINE';
 $token = bin2hex(random_bytes(32));
 $wpdb->update('wp_mi_registrations', [
     'waitlist_offer_token_hash'=>hash('sha256', $token),
     'waitlist_offer_expires_at'=>gmdate('Y-m-d H:i:s', time() + ($ordinaryDecision === 'EXPIRE' ? -60 : 3600)),
 ], ['id'=>$nextId]);
 $result = MI_Registration_Service::respond_waitlist_offer($nextId, $token, $ordinaryDecision);
 check_travel($result === ($ordinaryDecision === 'EXPIRE' ? 'EXPIRED' : 'DECLINED'), 'Chiusura proposta ordinaria');
 MI_Registration_Service::respond_waitlist_offer($nextId, $token, $ordinaryDecision);
 $noticeCount = $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM wp_mi_email_outbox WHERE registration_id=%d AND template_type='WAITLIST_OFFER_EXPIRED'", $nextId));
 check_travel((int)$noticeCount === ($ordinaryDecision === 'EXPIRE' ? 1 : 0), 'Avviso solo alla scadenza, anche dopo ripetizione');
}
echo "PASS partial offer deferral and expiry release one seat and promote next person.\n";
foreach(['BOOKING'=>157,'PERSON'=>158] as $action=>$eventId){
 $eventCopy=array_replace($choiceEvent,['id'=>$eventId]);
 $wpdb->insert('wp_mi_event_revisions',['event_id'=>$eventId,'revision_number'=>1,'config_hash'=>str_repeat('e',64),'config_json'=>json_encode($eventCopy),'created_at'=>gmdate('Y-m-d H:i:s')]);
 $GLOBALS['meta'][$eventId]=['_mi_published_revision_id'=>$wpdb->insert_id,'_mi_capacity'=>1,'_mi_waitlist_enabled'=>'1'];
 $seat=MI_Registration_Service::create($eventId,$singlePayload,bin2hex(random_bytes(16)));
 $pair=MI_Registration_Service::create($eventId,$choicePayload,bin2hex(random_bytes(16)));
 $nextPayload=$singlePayload;$nextPayload['participants'][0]['first_name']='Seconda in coda';$nextPayload['participants'][0]['last_name']='Prova posti';$nextPayload['waitlist_accepted']=true;
 $next=MI_Registration_Service::create($eventId,$nextPayload,bin2hex(random_bytes(16)));
 MI_Registration_Service::cancel_registration($wpdb->get_var($wpdb->prepare('SELECT id FROM wp_mi_registrations WHERE order_code=%s',$seat['order_code'])),'TEST',true,false);
 $offer=$wpdb->get_row($wpdb->prepare('SELECT * FROM wp_mi_registrations WHERE order_code=%s',$pair['order_code']));
 check_travel(!empty($offer['waitlist_partial_type']),'Missing partial fixture');
 if($action==='BOOKING')MI_Registration_Service::cancel_registration($offer['id'],'TEST',true,false);
 else MI_Registration_Service::cancel_participant($wpdb->get_var($wpdb->prepare('SELECT id FROM wp_mi_participants WHERE registration_id=%d ORDER BY id LIMIT 1',$offer['id'])),'TEST');
 $promotedCode=$action==='BOOKING'?$next['order_code']:$pair['order_code'];
 check_travel($wpdb->get_var($wpdb->prepare('SELECT status FROM wp_mi_registrations WHERE order_code=%s',$promotedCode))==='WAITLIST_OFFERED','Cancellation failed to reoffer freed partial seat');
}
echo "PASS partial cancellations promote the next booking or the remaining person.\n";

// Ritiro dei soli posti liberi: preserva anche le proposte pendenti, ammette zero se l'auto è vuota.
$reduceEvent=json_decode($wpdb->get_var('SELECT config_json FROM wp_mi_event_revisions WHERE event_id=47 LIMIT 1'),true);
$reduceEvent['id']=159;
$wpdb->insert('wp_mi_event_revisions',['event_id'=>159,'revision_number'=>1,'config_hash'=>str_repeat('9',64),'config_json'=>json_encode($reduceEvent),'created_at'=>gmdate('Y-m-d H:i:s')]);
$GLOBALS['meta'][159]=['_mi_published_revision_id'=>$wpdb->insert_id,'_mi_travel'=>$reduceEvent['travel'],'_mi_capacity'=>50,'_mi_waitlist_enabled'=>'1','_mi_event_starts_at'=>$start];
$pending=create_travel_booking($needChoice,159,159);
$reducing=create_travel_booking(array_replace($driverChoice,['seats'=>3]),160,159);
$reducingRow=travel_row($reducing);$reducingToken=travel_link_token($reducingRow['participant_id']);$pendingBefore=travel_row($pending);
check_travel($pendingBefore['state']==='OFFERED','Partial withdrawal pending fixture missing');
check_travel(MI_Travel::decide($reducingRow['participant_id'],$reducingToken,'reduce_seats',0,'',1,['expected_seats'=>3])===true,'Could not remove two free seats');
$pendingAfter=travel_row($pending);
check_travel($pendingAfter['state']==='OFFERED'&&$pendingAfter['driver_id']===$pendingBefore['driver_id']&&$pendingAfter['offer_expires_at']===$pendingBefore['offer_expires_at'],'Pending proposal changed by partial withdrawal');
check_travel(is_wp_error(MI_Travel::decide($reducingRow['participant_id'],$reducingToken,'reduce_seats',0,'',0,['expected_seats'=>1])),'Reserved seat withdrawn');
check_travel(is_wp_error(MI_Travel::management_mode($pendingAfter['participant_id'],159,$pendingAfter['registration_id'],'own',[])),'Manager released proposal without confirmation');
check_travel(true===MI_Travel::management_mode($pendingAfter['participant_id'],159,$pendingAfter['registration_id'],'own',release_choice($pendingAfter)),'Could not release proposal fixture');
$GLOBALS['meta'][159]['_mi_travel']['deadline']=wp_date('Y-m-d\TH:i',time()-60);
check_travel(MI_Travel::decide($reducingRow['participant_id'],$reducingToken,'reduce_seats',0,'',0,['expected_seats'=>1])===true&&(int)travel_row($reducing)['seats']===0,'Could not withdraw last free seat after deadline');
echo "PASS partial free-seat withdrawal: assigned and offered passengers protected, stale request rejected, zero and closed deadline allowed.\n";
$id=$pendingAfter['participant_id'];$registration=$pendingAfter['registration_id'];$token=travel_link_token($id);
$details=['origin'=>'Stazione','fallback'=>'REQUIRED'];
check_travel(is_wp_error(MI_Travel::decide($id,$token,'need',0,'',0,$details)),'New request after deadline');
$GLOBALS['meta'][159]['_mi_travel']['deadline']=$event['travel']['deadline'];
foreach ([false,true] as $manager) {
 $bookingBefore=$wpdb->get_row($wpdb->prepare('SELECT total_cents,snapshot_json FROM wp_mi_registrations WHERE id=%d',$registration));
 if($manager){
  $now=current_time('mysql',true);
  $wpdb->insert('wp_mi_payments',['registration_id'=>$registration,'effective_at'=>$now,'amount_cents'=>$bookingBefore['total_cents'],'payment_source'=>'CASH','created_at'=>$now]);
  check_travel(!$wpdb->last_error,'Payment fixture failed');
 }
 $ledger=fn()=>$wpdb->get_results($wpdb->prepare('SELECT * FROM wp_mi_payments WHERE registration_id=%d ORDER BY id',$registration));
 $paymentsBefore=$ledger();
 $change=static function($action,$data)use($manager,$id,$registration,$token){
  return $manager ? MI_Travel::management_mode($id,159,$registration,$action,$data) : MI_Travel::decide($id,$token,$action,0,'',0,$data);
 };
 check_travel(true===$change('need',$details),'Could not request ride');
 $waiting=travel_row($pending);
 check_travel($waiting['state']==='WAITING'&&$waiting['origin']==='Stazione'&&(int)$waiting['required_ride']===1,'Incorrect queue entry');
 $status=fn()=>$wpdb->get_var($wpdb->prepare('SELECT status FROM wp_mi_registrations WHERE id=%d',$registration));
 check_travel($status()==='TRAVEL_PENDING','Required ride did not suspend participation');
 check_travel(true===$change('own',[]),'Could not choose autonomous travel');
 check_travel($status()===($manager?'CONFIRMED':'PENDING_PAYMENT'),'Incorrect restored booking status');
 check_travel($ledger()===$paymentsBefore&&$bookingBefore===$wpdb->get_row($wpdb->prepare('SELECT total_cents,snapshot_json FROM wp_mi_registrations WHERE id=%d',$registration)),'Travel changed payment or booking data');
 foreach (['TRAVEL_NEED','TRAVEL_OWN'] as $type) check_travel($wpdb->get_var($wpdb->prepare('SELECT id FROM wp_mi_registration_events WHERE registration_id=%d AND event_type=%s AND actor_label=%s',$registration,$type,$manager?'WP#71':'PARTICIPANT_LINK')),'Missing actor audit');
}
$newCar=create_travel_booking(['mode'=>'OWN'],199,159);
$newCarRow=travel_row($newCar);$newCarId=$newCarRow['participant_id'];$newCarRegistration=$newCarRow['registration_id'];
$newCarToken=travel_link_token($newCarId);
$carDetails=array_replace($driverChoice,['seats'=>2]);
$driverForms=[];MI_Travel::management_details(159,$newCarRegistration,$driverForms);
preg_match('/<input[^>]*name="departure"[^>]*>/',$driverForms[$newCarId],$departureInput);
check_travel(isset($departureInput[0])&&str_contains($departureInput[0],' required')&&str_contains($departureInput[0],'data-travel-departure'),'Driver conversion must require its actual departure');
$commonStart=$GLOBALS['meta'][159]['_mi_event_starts_at'];$GLOBALS['meta'][159]['_mi_event_starts_at']='';
$driverForms=[];MI_Travel::management_details(159,$newCarRegistration,$driverForms);
preg_match('/<input[^>]*name="departure"[^>]*>/',$driverForms[$newCarId],$departureInput);
check_travel(str_contains($departureInput[0],' required'),'Missing common settings must require departure');
check_travel(is_wp_error(MI_Travel::management_mode($newCarId,159,$newCarRegistration,'driver',$carDetails)),'Missing common and custom departure accepted');
check_travel(is_wp_error(MI_Travel::management_mode($newCarId,159,$newCarRegistration,'driver',array_replace($carDetails,['departure'=>$driverChoice['departure']]))),'Driver conversion accepted without an event start');
$GLOBALS['meta'][159]['_mi_event_starts_at']=$commonStart;
check_travel(is_wp_error(MI_Travel::decide($newCarId,$newCarToken,'driver',0,'',0,array_replace($carDetails,['departure'=>$driverChoice['departure']]))),'Personal link enabled administrator-only driver conversion');
foreach([0,9,'1.5'] as $invalidSeats)check_travel(is_wp_error(MI_Travel::management_mode($newCarId,159,$newCarRegistration,'driver',array_replace($carDetails,['departure'=>$driverChoice['departure'],'seats'=>$invalidSeats]))),'Invalid driver conversion seats accepted');
check_travel(true===MI_Travel::management_mode($newCarId,159,$newCarRegistration,'driver',array_replace($carDetails,['departure'=>$driverChoice['departure']])),'Manager could not convert autonomous participant to driver');
$converted=travel_row($newCar);
check_travel($converted['mode']==='DRIVER'&&(int)$converted['seats']===2&&$converted['origin']===$carDetails['origin']&&$converted['driver_id']===null,'Driver conversion did not persist travel details');
check_travel($converted['departure_at']===gmdate('Y-m-d H:i:s',MI_Travel::local_timestamp($driverChoice['departure'])),'Driver conversion did not save its explicit departure');
check_travel(is_wp_error(MI_Travel::management_mode($newCarId,159,$newCarRegistration,'driver',array_replace($carDetails,['departure'=>$driverChoice['departure']]))),'Repeated driver conversion accepted');
$confirmations=$wpdb->get_results($wpdb->prepare("SELECT recipient,payload_json FROM wp_mi_email_outbox WHERE registration_id=%d AND template_type='TRAVEL_UPDATE' AND payload_json LIKE %s",$newCarRegistration,'%Conferma posti offerti in auto%'));
check_travel(count($confirmations)===1&&$confirmations[0]['recipient']==='ada@example.invalid','Driver conversion must queue one confirmation to booking contact');
$confirmation=json_decode($confirmations[0]['payload_json'],true)['email_preview'];
foreach(['Posti offerti per altri iscritti: 2','Partenza da: '.$converted['origin'],'Data e ora di partenza: '.wp_date('d/m/Y H:i',strtotime($converted['departure_at'].' UTC'),wp_timezone()),'Contributo per persona, andata e ritorno: '.number_format($converted['price_cents']/100,2,',','.').' €'] as $detail)check_travel(str_contains($confirmation['testo'],$detail),'Driver confirmation missing '.$detail);
check_travel(count($confirmation['azioni'])===1&&$confirmation['azioni'][0]['url']===MI_Travel::url($newCarId),'Driver confirmation must link to converted participant travel page');
echo 'PASS administrator driver conversion and invalid requests.' . PHP_EOL;
foreach([false,true] as $extendBooking){
 $conversionLabel=$extendBooking?'Con estensione':'Senza estensione';$companionName='Conversione '.$conversionLabel.' B';
 $ownGroupPayload=$groupPayload;$ownGroupPayload['participants'][0]['first_name']='Conversione '.$conversionLabel.' A';$ownGroupPayload['participants'][0]['last_name']='Prova';$ownGroupPayload['participants'][1]['first_name']=$companionName;$ownGroupPayload['participants'][1]['last_name']='Prova';$ownGroupPayload['travel_booking']=['mode'=>'OWN'];
 $ownGroup=MI_Registration_Service::create(159,$ownGroupPayload,bin2hex(random_bytes(16)),false,'TEST',true);
 check_travel(!is_wp_error($ownGroup),'Autonomous group fixture failed: '.json_encode($ownGroup));
 $ownDriver=travel_row($ownGroup);$ownRegistration=$ownDriver['registration_id'];
 $ownPeople=$wpdb->get_results($wpdb->prepare('SELECT * FROM wp_mi_travel WHERE registration_id=%d ORDER BY participant_id',$ownRegistration));
 $otherPerson=$ownPeople[1];$forms=[];MI_Travel::management_details(159,$ownRegistration,$forms);
 check_travel(str_contains($forms[$ownDriver['participant_id']],'name="extend_booking"')&&str_contains($forms[$ownDriver['participant_id']],$companionName),'Group conversion must offer named companions');
 $economicBefore=$wpdb->get_row($wpdb->prepare('SELECT total_cents,paid_cents,snapshot_json FROM wp_mi_registrations WHERE id=%d',$ownRegistration));
 check_travel(true===MI_Travel::management_mode($ownDriver['participant_id'],159,$ownRegistration,'driver',array_merge($carDetails,$extendBooking?['extend_booking'=>'1']:[])),'Group driver conversion failed');
 $afterOther=$wpdb->get_row($wpdb->prepare('SELECT * FROM wp_mi_travel WHERE participant_id=%d',$otherPerson['participant_id']));
 check_travel((int)$afterOther['companion_of']===($extendBooking?(int)$ownDriver['participant_id']:0)&&$afterOther['mode']==='OWN'&&(int)$afterOther['seats']===0&&$afterOther['driver_id']===null,'Group extension must be opt-in and companions must not offer or consume seats');
 check_travel((int)travel_row($ownGroup)['seats']===2,'Companion changed the offered seat count');
 check_travel($economicBefore===$wpdb->get_row($wpdb->prepare('SELECT total_cents,paid_cents,snapshot_json FROM wp_mi_registrations WHERE id=%d',$ownRegistration)),'Group conversion changed economics');
 if($extendBooking){
  $groupConfirmation=$wpdb->get_var($wpdb->prepare("SELECT payload_json FROM wp_mi_email_outbox WHERE registration_id=%d AND payload_json LIKE %s ORDER BY id DESC LIMIT 1",$ownRegistration,'%Conferma posti offerti in auto%'));
  check_travel(str_contains($groupConfirmation,'Accompagnatori già a bordo: '.$companionName),'Group confirmation must list added companion');
  $groupDetails=MI_Travel::management_details(159,$ownRegistration);
  check_travel(str_contains(implode(' ',$groupDetails[$ownDriver['participant_id']]),'Accompagnatore: '.$companionName),'Group details missing companion');
 }
}
echo "PASS cambio prenotazione multipla: estensione facoltativa, accompagnatori, posti offerti invariati, email e quote.\n";
foreach (['segreteria@example.invalid','ada@example.invalid'] as $recipient) {
 $notice=$wpdb->get_var($wpdb->prepare("SELECT payload_json FROM wp_mi_email_outbox WHERE registration_id=%d AND recipient=%s AND template_type='TRAVEL_UPDATE' AND payload_json LIKE %s ORDER BY id DESC LIMIT 1",$registration,$recipient,'%Richiesta di passaggio%'));
 $snapshot=json_decode($notice??'',true)['email_preview']??[];
 $text=$snapshot['testo']??'';
 check_travel(str_contains($text,'con partenza da Stazione'),'Missing transfer request departure for '.$recipient);
 check_travel(!str_contains(strip_tags($snapshot['html']??''),$pending['order_code']),'Booking code visible in transfer request');
 if($recipient==='segreteria@example.invalid')check_travel(str_contains($text,'ha richiesto un passaggio'),'Secretariat request notification missing');
 else {
  check_travel(str_contains($text,'Ora include una richiesta di passaggio')&&str_contains($text,'La richiesta è in attesa.')&&str_contains($text,'Il passaggio è necessario per partecipare.'),'Participant request outcome or fallback missing');
  check_travel(count($snapshot['azioni']??[])===1&&str_contains($snapshot['azioni'][0]['url'],'mi_travel='),'Participant travel management link missing');
 }
}
check_travel(true===MI_Travel::decide($reducingRow['participant_id'],$reducingToken,'update_seats',0,'',1,['expected_route'=>offer_route_version($reducingRow['participant_id']),'expected_seats'=>0]+$driverChoice),'Could not reopen a seat');
$otherCar=create_travel_booking(array_replace($driverChoice,['origin'=>'Stazione Nord','seats'=>2]),161,159);
$otherDriver=travel_row($otherCar)['participant_id'];
$forms=[];
MI_Travel::management_details(159,$registration,$forms);
$selectedRide=$otherDriver.':'.ride_key(159,$otherDriver);
check_travel(str_contains($forms[$id],$selectedRide)&&str_contains($forms[$id],'Stazione Nord')&&str_contains($forms[$id],'2 posti liberi'),'Available departures missing');
check_travel(is_wp_error(MI_Travel::management_mode($id,159,$registration,'need',['ride'=>$otherDriver.':'.str_repeat('0',64),'fallback'=>'ANYWAY'])),'Stale route accepted');
check_travel(true===MI_Travel::decide($id,$token,'need',0,'',0,['ride'=>$selectedRide,'fallback'=>'REQUIRED']),'Selected departure failed');
$assigned=travel_row($pending);
check_travel($assigned['state']==='ASSIGNED'&&$assigned['driver_id']===$otherDriver&&$assigned['offer_expires_at']===null&&$status()==='CONFIRMED','Personal choice requires a second acceptance');
check_travel(true===MI_Travel::management_mode($id,159,$registration,'own',release_choice($assigned)),'Could not release directly chosen ride');
check_travel(true===MI_Travel::management_mode($id,159,$registration,'need',['ride'=>$selectedRide,'fallback'=>'ANYWAY']),'Manager could not propose selected ride');
$offer=travel_row($pending);
check_travel($offer['state']==='OFFERED'&&$offer['driver_id']===$otherDriver&&$offer['origin']==='Stazione Nord'&&$status()==='CONFIRMED','Selected departure or optional participation failed');
$forms=[];
MI_Travel::management_details(159,$registration,$forms);
check_travel(str_contains($forms[$id],'name="confirm_release"')&&str_contains($forms[$id],'proposto'),'Missing confirmation in participant detail');
check_travel(true===MI_Travel::decide($id,$token,'accept',$offer['driver_id'],$offer['offer_expires_at'],0,['offer_revision'=>$offer['offer_revision']]),'Could not accept the proposal');
check_travel(is_wp_error(MI_Travel::management_mode($id,159,$registration,'own',release_choice($offer))),'Obsolete proposal confirmation released assigned ride');
check_travel(true===MI_Travel::management_mode($id,159,$registration,'own',release_choice(travel_row($pending))),'Manager could not release assigned ride');
foreach (['EXPIRED','CANCELLED'] as $inactive) {
 $wpdb->update('wp_mi_participants',['status'=>$inactive],['id'=>$id]);
 check_travel(is_wp_error(MI_Travel::management_mode($id,159,$registration,'need',$details)),'Inactive participant changed mode');
}
$event['id']=260;$event['travel']['deadline']=wp_date('Y-m-d\TH:i',time()+18*3600);$event['event_starts_at']=wp_date('Y-m-d\TH:i',time()+2*86400);
$wpdb->insert('wp_mi_event_revisions',['event_id'=>260,'revision_number'=>1,'config_hash'=>str_repeat('f',64),'config_json'=>json_encode($event),'created_at'=>gmdate('Y-m-d H:i:s')]);
$GLOBALS['meta'][260]=['_mi_published_revision_id'=>$wpdb->insert_id,'_mi_travel'=>$event['travel'],'_mi_capacity'=>50,'_mi_waitlist_enabled'=>'1','_mi_event_starts_at'=>$event['event_starts_at']];
$lateCar=create_travel_booking(array_replace($driverChoice,['departure'=>wp_date('d/m/Y H:i',time()+36*3600)]),260,260);
$latePassenger=create_travel_booking($needChoice,261,260);$lateOffer=travel_row($latePassenger);
check_travel($lateOffer['state']==='OFFERED'&&abs(strtotime($lateOffer['offer_expires_at'].' UTC')-time()-43200)<8,'Last three days must generate a full 12-hour proposal even with less than 24 hours before deadline');
$lateNotice=json_decode($wpdb->get_var($wpdb->prepare("SELECT payload_json FROM wp_mi_email_outbox WHERE registration_id=%d AND template_type='TRAVEL_UPDATE' ORDER BY id DESC LIMIT 1",$lateOffer['registration_id'])),true)['email_preview'];
$expiryLabel=(new ReflectionMethod('MI_Travel','travel_date'))->invoke(null,strtotime($lateOffer['offer_expires_at'].' UTC'));
check_travel(str_contains($lateNotice['testo'],'il passaggio entro il '.$expiryLabel)&&str_contains($lateNotice['html'],'<strong>Può accettare o rifiutare il passaggio entro il '.$expiryLabel.'</strong>'),'Offer deadline missing or not emphasized');
$savedExpiry=$lateOffer['offer_expires_at'];$GLOBALS['meta'][260]['_mi_event_starts_at']=wp_date('Y-m-d\TH:i',time()+5*86400);MI_Travel::tick(260);
check_travel(travel_row($latePassenger)['offer_expires_at']===$savedExpiry,'Existing offer expiry changed after timing threshold change');
$GLOBALS['meta'][260]['_mi_event_starts_at']=$event['event_starts_at'];$GLOBALS['meta'][260]['_mi_travel']['deadline']=wp_date('Y-m-d\TH:i',time()+11*3600);
$lateValidationEvent=$event;$lateValidationEvent['travel']=$GLOBALS['meta'][260]['_mi_travel'];
check_travel(is_wp_error(MI_Travel::validate_people($lateValidationEvent,[$person],[array_merge($person,['travel'=>$needChoice])],'ada@example.invalid')),'Request accepted without full 12-hour window');
$GLOBALS['meta'][260]['_mi_travel']['deadline']=$event['travel']['deadline'];
$nextLate=create_travel_booking($needChoice,262,260);$thirdLate=create_travel_booking($needChoice,263,260);
check_travel(travel_row($nextLate)['state']==='WAITING'&&travel_row($thirdLate)['state']==='WAITING','12-hour queue did not preserve occupied seat');
// Advance the persisted offer to its expiry, then run the same maintenance used by cron.
$wpdb->update('wp_mi_travel',['offer_expires_at'=>gmdate('Y-m-d H:i:s',time()-1)],['participant_id'=>$lateOffer['participant_id']]);
MI_Travel::tick(260);
$expiredLate=travel_row($latePassenger);$nextLateRow=travel_row($nextLate);$thirdLateRow=travel_row($thirdLate);
check_travel($expiredLate['state']==='EXPIRED'&&$expiredLate['driver_id']===null&&$expiredLate['offer_expires_at']===null,'Unanswered 12-hour offer did not release its seat');
check_travel($nextLateRow['state']==='OFFERED'&&$nextLateRow['driver_id']===travel_row($lateCar)['participant_id']&&abs(strtotime($nextLateRow['offer_expires_at'].' UTC')-time()-43200)<8,'Expired 12-hour seat was not proposed to next person for full 12 hours');
check_travel($thirdLateRow['state']==='WAITING'&&$thirdLateRow['driver_id']===null,'Expired seat skipped FIFO or was proposed twice');
$countNextNotice=fn()=>(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM wp_mi_email_outbox WHERE registration_id=%d AND template_type='TRAVEL_UPDATE' AND payload_json LIKE %s",$nextLateRow['registration_id'],'%il passaggio entro il%'));
check_travel($countNextNotice()===1,'Next waiting person did not receive one 12-hour proposal email');
MI_Travel::tick(260);
check_travel(travel_row($nextLate)['offer_expires_at']===$nextLateRow['offer_expires_at']&&$countNextNotice()===1,'Repeated cron duplicated or extended next proposal');
$GLOBALS['meta'][260]['_mi_travel']['deadline']=wp_date('Y-m-d\TH:i',time()+11*3600);
$wpdb->update('wp_mi_travel',['offer_expires_at'=>gmdate('Y-m-d H:i:s',time()-1)],['participant_id'=>$nextLateRow['participant_id']]);
MI_Travel::tick(260);
check_travel(travel_row($nextLate)['state']==='EXPIRED'&&travel_row($nextLate)['driver_id']===null&&travel_row($thirdLate)['state']==='WAITING','Expiry must release seat without proposing it when fewer than 12 hours remain');
echo "PASS scadenza 12 ore: posto liberato, proposta FIFO automatica, email unica, cron ripetibile e rispetto del termine finale.\n";
$event['id']=270;$event['travel']['deadline']=$deadline;$event['event_starts_at']=$start;
$wpdb->insert('wp_mi_event_revisions',['event_id'=>270,'revision_number'=>1,'config_hash'=>str_repeat('a',64),'config_json'=>json_encode($event),'created_at'=>gmdate('Y-m-d H:i:s')]);
$GLOBALS['meta'][270]=['_mi_published_revision_id'=>$wpdb->insert_id,'_mi_travel'=>$event['travel'],'_mi_capacity'=>50,'_mi_waitlist_enabled'=>'1','_mi_event_starts_at'=>$event['event_starts_at']];
$smallCar=create_travel_booking(array_replace($driverChoice,['seats'=>1]),270,270);
$bigCar=create_travel_booking(array_replace($driverChoice,['seats'=>3]),271,270);
// Recapito distinto per verificare che la proposta raggiunga davvero il conducente.
$wpdb->update('wp_mi_registrations',['buyer_email'=>'conducente271@example.invalid'],['id'=>travel_row($bigCar)['registration_id']]);
$togetherPayload=$groupPayload;$togetherPayload['travel_booking']=['mode'=>'NEED','fallback'=>'ANYWAY','waitlist'=>true];
$togetherBooking=MI_Registration_Service::create(270,$togetherPayload,bin2hex(random_bytes(16)),false,'TEST',true);
check_travel(!is_wp_error($togetherBooking),'Together booking failed: '.json_encode($togetherBooking));
$togetherRow=travel_row($togetherBooking);
$togetherRows=$wpdb->get_results($wpdb->prepare('SELECT * FROM wp_mi_travel WHERE registration_id=%d ORDER BY participant_id',$togetherRow['registration_id']));
check_travel(count($togetherRows)===2&&$togetherRows[0]['state']==='OFFERED'&&$togetherRows[1]['state']==='OFFERED'&&(int)$togetherRows[0]['driver_id']===(int)travel_row($bigCar)['participant_id']&&$togetherRows[0]['driver_id']===$togetherRows[1]['driver_id'],'Booking must stay together in the larger car instead of splitting across empty cars');
$singleAfter=create_travel_booking($needChoice,272,270);
check_travel(travel_row($singleAfter)['driver_id']===travel_row($smallCar)['participant_id'],'Independent booking must retain ordinary car distribution');
$chooseBookingDriver=new ReflectionMethod(MI_Travel::class,'next_booking_driver');
$eligible=['person_status'=>'ACTIVE','booking_status'=>'CONFIRMED','capacity_released_at'=>null,'registration_id'=>900,'mode'=>'NEED','state'=>'WAITING','driver_id'=>null];
$waitingGroup=[array_merge($eligible,['participant_id'=>901]),array_merge($eligible,['participant_id'=>902]),array_merge($eligible,['participant_id'=>903])];
$testCars=[['participant_id'=>910,'seats'=>1],['participant_id'=>911,'seats'=>2]];
check_travel($chooseBookingDriver->invoke(null,$waitingGroup[0],$waitingGroup,$testCars,[])['participant_id']===911,'When group cannot fit in one car, prefer the largest available block');
$waitingGroup[0]=array_replace($waitingGroup[0],['state'=>'ASSIGNED','driver_id'=>911]);
check_travel($chooseBookingDriver->invoke(null,$waitingGroup[1],$waitingGroup,$testCars,[911=>1])['participant_id']===911,'Prefer available seat beside an already assigned booking member');
echo "PASS gruppi nella stessa auto quando possibile, ripiego parziale e distribuzione ordinaria dei singoli.\n";
echo "PASS cambi trasferimento, conferma conducente, proposte 24/12 ore, scadenza in evidenza e scadenze persistenti.\n";
require_once __DIR__.'/../modulo-iscrizioni/includes/class-mi-travel-crews.php';
class MI_Access {static function can_access_event($id){return in_array($id,[270,1811,1812,1813,1814,1815],true);}}
class MI_Portal_Management {static function allowed(){return true;}}
$board=MI_Travel_Crews::management_board(270);
check_travel(!is_wp_error($board),'Equipaggi non leggibili');
$crewData=MI_Travel::management_crews(270);$economicModeExposed=false;foreach($crewData as $crew){foreach(($crew['members']??[]) as $member)if(isset($member['economic_mode']))$economicModeExposed=true;foreach(($crew['independent']??[]) as $booking)foreach(($booking['people']??[]) as $person)if(isset($person['economic_mode']))$economicModeExposed=true;}
check_travel($economicModeExposed,'La lavagna non espone il tipo economico necessario ad avvisare prima dell’annullamento');
$smallId=(int)travel_row($smallCar)['participant_id'];$bigId=(int)travel_row($bigCar)['participant_id'];
$p1=(int)$togetherRows[0]['participant_id'];$p2=(int)travel_row($singleAfter)['participant_id'];
$moves=[['participant_id'=>$p1,'from_driver'=>$bigId,'to_driver'=>$smallId],['participant_id'=>$p2,'from_driver'=>$smallId,'to_driver'=>$bigId]];
$countMail=fn()=>(int)$wpdb->get_var('SELECT COUNT(*) FROM wp_mi_email_outbox');
$travelConfigBefore=$GLOBALS['meta'][270]['_mi_travel'];$GLOBALS['meta'][270]['_mi_travel']['enabled']=false;$mailBeforeDisabled=$countMail();
check_travel(is_wp_error(MI_Travel_Crews::save_crews(270,$moves,$board['version'],bin2hex(random_bytes(16))))&&$countMail()===$mailBeforeDisabled,'Il backend deve rifiutare gli spostamenti se i passaggi sono disattivati');
$GLOBALS['meta'][270]['_mi_travel']=$travelConfigBefore;
$beforeMail=$countMail();$key=bin2hex(random_bytes(16));
check_travel(is_wp_error(MI_Travel_Crews::save_crews(270,[$moves[0]],$board['version'],$key))&&$countMail()===$beforeMail,'Auto piena: rollback mancante');
check_travel(MI_Registration_Service::append_registration_event(travel_row($bigCar)['registration_id'],'ROOM_ASSIGN','','','TEST'),'Room audit fixture failed');
check_travel(MI_Travel_Crews::management_board(270)['version']===$board['version'],'Unrelated room change invalidated crew draft');
$consultationToken=travel_link_token($p1);
$saved=MI_Travel_Crews::save_crews(270,$moves,$board['version'],$key);
check_travel(!is_wp_error($saved),'Scambio fallito: '.(is_wp_error($saved)?$saved->message:''));
$afterMail=$countMail();check_travel($afterMail>$beforeMail,'Notifiche mancanti');
$retry=MI_Travel_Crews::save_crews(270,$moves,$board['version'],$key);
check_travel(!empty($retry['replayed'])&&$countMail()===$afterMail,'Replay duplicato');
check_travel(is_wp_error(MI_Travel_Crews::save_crews(270,$moves,$board['version'],bin2hex(random_bytes(16)))),'Versione obsoleta accettata');
echo "PASS scambio equipaggi, rollback, audit, notifiche e replay.\n";
$offer=$wpdb->get_row($wpdb->prepare('SELECT * FROM wp_mi_travel WHERE participant_id=%d',$p1));
check_travel($consultationToken===travel_link_token($p1),'Il collegamento personale è cambiato');
check_travel(is_wp_error(MI_Travel::decide($p1,$consultationToken,'accept',$smallId,$offer['offer_expires_at'])),'Modulo precedente accettato');
check_travel(true===MI_Travel::decide($p1,$consultationToken,'accept',$smallId,$offer['offer_expires_at'],0,['offer_revision'=>$offer['offer_revision']]),'Nuova proposta non accettabile dal collegamento personale');
echo "PASS collegamento personale stabile e revisione proposta.\n";
$ownBooking=create_travel_booking(['mode'=>'OWN'],273,270);
$ownPerson=travel_row($ownBooking);
$board=MI_Travel_Crews::management_board(270);
$ownMoves=[['participant_id'=>(int)$ownPerson['participant_id'],'from_driver'=>0,'to_driver'=>$bigId]];
$ownKey=bin2hex(random_bytes(16));
$saved=MI_Travel_Crews::save_crews(270,$ownMoves,$board['version'],$ownKey);
check_travel(!is_wp_error($saved),'Proposta da viaggio autonomo fallita');
$ownOffer=travel_row($ownBooking);
check_travel($ownOffer['mode']==='NEED'&&$ownOffer['state']==='OFFERED'&&(int)$ownOffer['required_ride']===0,'Il viaggio autonomo deve diventare proposta facoltativa');
$driverNotice=json_decode($wpdb->get_var($wpdb->prepare("SELECT payload_json FROM wp_mi_email_outbox WHERE registration_id=%d AND recipient=%s AND template_type='TRAVEL_UPDATE' ORDER BY id DESC LIMIT 1",travel_row($bigCar)['registration_id'],'conducente271@example.invalid')),true)['email_preview']??[];
check_travel(str_contains($driverNotice['testo']??'','Persona273')&&str_contains($driverNotice['testo']??'',$ownOffer['origin']),'Il conducente deve ricevere nome e condizioni della proposta autonoma');
$increaseBooking=create_travel_booking(['mode'=>'OWN'],274,270);$increasePerson=travel_row($increaseBooking);$increaseMove=[['participant_id'=>(int)$increasePerson['participant_id'],'from_driver'=>0,'to_driver'=>$bigId]];
$savedTravelDeadline=$GLOBALS['meta'][270]['_mi_travel']['deadline'];
$GLOBALS['meta'][270]['_mi_travel']['deadline']=wp_date('Y-m-d\TH:i',time()-60);
$increaseKey=bin2hex(random_bytes(16));$increaseBoard=MI_Travel_Crews::management_board(270);
$increaseResult=MI_Travel_Crews::save_crews(270,$increaseMove,$increaseBoard['version'],$increaseKey,[['driver_id'=>$bigId,'seats'=>4]]);
$GLOBALS['meta'][270]['_mi_travel']['deadline']=$savedTravelDeadline;
check_travel(!is_wp_error($increaseResult),'Aumento capienza e proposta nella stessa transazione falliti: '.(is_wp_error($increaseResult)?$increaseResult->message:''));
check_travel((int)travel_row($bigCar)['seats']===4&&travel_row($increaseBooking)['state']==='OFFERED','Capienza o proposta non salvata atomicamente');
$driverNotice=json_decode($wpdb->get_var($wpdb->prepare("SELECT payload_json FROM wp_mi_email_outbox WHERE registration_id=%d AND recipient=%s AND template_type='TRAVEL_UPDATE' ORDER BY id DESC LIMIT 1",travel_row($bigCar)['registration_id'],'conducente271@example.invalid')),true)['email_preview']??[];
$mailAfterOwn=$countMail();
$savedIncreasePerson=travel_row($increaseBooking);
check_travel(is_array($savedIncreasePerson),'Stato partecipante del posto aggiunto non leggibile: '.get_debug_type($savedIncreasePerson));
check_travel(str_contains($driverNotice['testo']??'','ha aggiunto 1 posto in auto')&&str_contains($driverNotice['testo']??'','sono passati da 3 a 4')&&(str_contains($driverNotice['testo']??'','seguendo l’ordine delle richieste compatibili')||str_contains($driverNotice['testo']??'','assegnazioni automatiche sono chiuse'))&&str_contains($driverNotice['testo']??'','Persona274')&&str_contains($driverNotice['testo']??'',$savedIncreasePerson['origin']),'La notifica al conducente non riepiloga aumento e nuova proposta: '.($driverNotice['testo']??'email assente'));
$retry=MI_Travel_Crews::save_crews(270,$increaseMove,$increaseBoard['version'],$increaseKey,[['driver_id'=>$bigId,'seats'=>4]]);
check_travel(!is_wp_error($retry)&&!empty($retry['replayed'])&&$countMail()===$mailAfterOwn,'Replay proposta autonoma duplicato: '.(is_wp_error($retry)?$retry->message:''));
$bookingId=$increasePerson['registration_id'];
$priorBooking=$wpdb->get_row($wpdb->prepare('SELECT status,expires_at FROM wp_mi_registrations WHERE id=%d',$bookingId));
$wpdb->update('wp_mi_registrations',['status'=>'PENDING_PAYMENT','expires_at'=>gmdate('Y-m-d H:i:s',time()-60)],['id'=>$bookingId]);
$id=(int)$increasePerson['participant_id'];
check_travel(is_wp_error(MI_Travel::decide($id,travel_link_token($id),'accept',$bigId,$savedIncreasePerson['offer_expires_at'],0,['offer_revision'=>$savedIncreasePerson['offer_revision']])),'Expired booking accepted a ride');
$wpdb->update('wp_mi_travel',['state'=>'WAITING','driver_id'=>null],['participant_id'=>$id]);
MI_Travel::maintain(270);
check_travel(travel_row($increaseBooking)['state']==='WAITING','Expired booking received a new offer');
$wpdb->update('wp_mi_travel',['state'=>'OFFERED','driver_id'=>$bigId],['participant_id'=>$id]);
$wpdb->update('wp_mi_registrations',$priorBooking,['id'=>$bookingId]);
$increaseAcceptance=MI_Travel::decide((int)$increasePerson['participant_id'],travel_link_token((int)$increasePerson['participant_id']),'accept',$bigId,$savedIncreasePerson['offer_expires_at'],0,['offer_revision'=>$savedIncreasePerson['offer_revision']]);
check_travel(true===$increaseAcceptance,'Accettazione proposta autonoma fallita: '.(is_wp_error($increaseAcceptance)?$increaseAcceptance->message:''));
$acceptedIncrease=travel_row($increaseBooking);
check_travel(is_array($acceptedIncrease)&&$acceptedIncrease['state']==='ASSIGNED','Posto autonomo non assegnato dopo accettazione: '.get_debug_type($acceptedIncrease));
echo "PASS tessera autonoma, proposta facoltativa, replay e accettazione.\n";

// Una proposta scaduta deve restare visibile anche prima del cron.
$wpdb->update('wp_mi_travel',['offer_expires_at'=>gmdate('Y-m-d H:i:s',time()-60)],['participant_id'=>$ownPerson['participant_id']]);
$board=MI_Travel_Crews::management_board(270);
$attention=[];
foreach($board['crews'] as $crew) foreach($crew['needs_attention']??[] as $entry) $attention[]=$entry['participant_id'];
check_travel(in_array((int)$ownPerson['participant_id'],$attention,true),'Proposta appena scaduta scomparsa dalla bacheca');

$expiredId=(int)$ownPerson['participant_id'];
$staleMove=[['participant_id'=>$expiredId,'from_driver'=>$bigId,'to_driver'=>$smallId]];
$mailBefore=$countMail();
check_travel(is_wp_error(MI_Travel_Crews::save_crews(270,$staleMove,$board['version'],bin2hex(random_bytes(16)),[['driver_id'=>$smallId,'seats'=>2]])) && $countMail()===$mailBefore,'Expired offer counted as an occupied source during a move');
$renewed=MI_Travel_Crews::save_crews(270,[['participant_id'=>$expiredId,'from_driver'=>0,'to_driver'=>$bigId]],$board['version'],bin2hex(random_bytes(16)));
check_travel(!is_wp_error($renewed) && travel_row($ownBooking)['state']==='OFFERED','Same-car renewal failed');
$renewalMail=json_decode($wpdb->get_var($wpdb->prepare("SELECT payload_json FROM wp_mi_email_outbox WHERE registration_id=%d AND template_type='TRAVEL_UPDATE' ORDER BY id DESC LIMIT 1",travel_row($bigCar)['registration_id'])),true)['email_preview']['testo'];
check_travel(str_contains($renewalMail,'in attesa di accettazione') && !str_contains($renewalMail,'non è più riservato'),'Contradictory email to the same driver');

$wpdb->update('wp_mi_travel',['state'=>'EXPIRED','driver_id'=>null,'offer_expires_at'=>null,'required_ride'=>1],['participant_id'=>$ownPerson['participant_id']]);
$wpdb->update('wp_mi_registrations',['status'=>'TRAVEL_PENDING'],['id'=>$ownPerson['registration_id']]);
$extra=travel_row(create_travel_booking(['mode'=>'OWN'],275,270));
$board=MI_Travel_Crews::management_board(270);
$mixed=[['participant_id'=>(int)$ownPerson['participant_id'],'from_driver'=>0,'to_driver'=>$bigId],['participant_id'=>(int)$extra['participant_id'],'from_driver'=>0,'to_driver'=>$bigId]];
$result=MI_Travel_Crews::save_crews(270,$mixed,$board['version'],bin2hex(random_bytes(16)),[['driver_id'=>$bigId,'seats'=>6]]);
check_travel(!is_wp_error($result)&&1===(int)travel_row($ownBooking)['required_ride'],'Salvataggio misto ha perso il requisito del passaggio');

// Regressioni del secondo audit dei passaggi.
function audit_event($eid,$travelOverrides=[]) {
 global $wpdb,$start,$deadline;
 $config=json_decode($wpdb->get_var("SELECT config_json FROM wp_mi_event_revisions WHERE event_id=42 LIMIT 1"),true);
 $config['id']=$eid; $config['event_starts_at']=$start; $config['travel']['deadline']=$deadline;
 $config['travel']=array_replace($config['travel'],$travelOverrides);
 $wpdb->insert('wp_mi_event_revisions',['event_id'=>$eid,'revision_number'=>1,'config_hash'=>hash('sha256',(string)$eid),'config_json'=>json_encode($config),'created_at'=>gmdate('Y-m-d H:i:s')]);
 $GLOBALS['meta'][$eid]=['_mi_published_revision_id'=>$wpdb->insert_id,'_mi_travel'=>$config['travel'],'_mi_capacity'=>50,'_mi_waitlist_enabled'=>'1','_mi_event_starts_at'=>$start];
}
function audit_state($b){global $wpdb;$t=travel_row($b);return [$t['state'],$t['mode'],$t['decision_deadline_at'],$wpdb->get_row($wpdb->prepare('SELECT status,expires_at FROM wp_mi_registrations WHERE id=%d',$t['registration_id']))];}
audit_event(801);
$car=create_travel_booking(array_replace($driverChoice,['seats'=>4]),801,801);
$c=travel_row($car);$id=(int)$c['participant_id'];$tok=travel_link_token($id);
$required=create_travel_booking(array_replace($needChoice,['fallback'=>'REQUIRED','route_key'=>ride_key(801,$id),'driver_id'=>$id,'price_cents'=>(int)$c['price_cents']]),802,801);
create_travel_booking(array_replace($driverChoice,['seats'=>1]),803,801);
$wpdb->update('wp_mi_travel',['seats'=>6],['participant_id'=>$id]);
$ok=MI_Travel::decide($id,$tok,'update_seats',0,'',5,['expected_route'=>offer_route_version($id),'expected_seats'=>4]);
check_travel(is_wp_error($ok) && (int)travel_row($car)['seats']===6,'Stale increase reduced available seats');
$wpdb->update('wp_mi_registrations',['status'=>'PENDING_PAYMENT','expires_at'=>gmdate('Y-m-d H:i:s',time()-60)],['id'=>travel_row($required)['registration_id']]);
$before=audit_state($required);
$ok=MI_Travel::decide($id,$tok,'withdraw');
check_travel($ok===true && audit_state($required)[3]===$before[3] && travel_row($required)['state']==='WAITING' && travel_row($required)['driver_id']===null,'Loss of ride reopened an overdue booking');
audit_event(802);
$wait=create_travel_booking(array_replace($needChoice,['fallback'=>'REQUIRED']),809,802);
$optional=create_travel_booking(array_replace($needChoice,['fallback'=>'ANYWAY']),810,802);
$GLOBALS['meta'][802]['_mi_event_starts_at']=wp_date('Y-m-d\TH:i',time()-60);
$GLOBALS['meta'][802]['_mi_travel']['deadline']=wp_date('Y-m-d\TH:i',time()-86400);
MI_Travel::tick();
check_travel(audit_state($wait)[3]['status']==='CANCELLED' && travel_row($wait)['state']==='CLOSED','Late cron left a required request pending');
check_travel(travel_row($optional)['mode']==='OWN' && travel_row($optional)['state']==='NONE','Late cron left an optional request pending');
MI_Travel::tick();
audit_event(803);
$car=create_travel_booking($driverChoice,811,803);$c=travel_row($car);$id=(int)$c['participant_id'];
$required=create_travel_booking(array_replace($needChoice,['fallback'=>'REQUIRED','route_key'=>ride_key(803,$id),'driver_id'=>$id,'price_cents'=>(int)$c['price_cents']]),812,803);
$GLOBALS['meta'][803]['_mi_travel']['deadline']=wp_date('Y-m-d\TH:i',time()-86400);
$wpdb->update('wp_mi_travel',['departure_at'=>gmdate('Y-m-d H:i:s',time()-60)],['participant_id'=>$id]);
$passengerBefore=audit_state($required);
$ok=MI_Registration_Service::cancel_participant($id,'TRAVEL_LINK');
MI_Travel::maintain(803);
check_travel($ok==='CANCELLED' && audit_state($required)===$passengerBefore && travel_row($required)['state']==='ASSIGNED' && (int)travel_row($required)['driver_id']===$id,'Cancellation after departure changed a passenger or the booking');
$closedAudit=$wpdb->get_col($wpdb->prepare("SELECT event_type FROM wp_mi_registration_events WHERE registration_id=%d ORDER BY id",$lateCancelRow['registration_id']));
check_travel(count(array_keys($closedAudit,'travel_closed',true))===1,'Missing or duplicate travel closure in history');
$readRows=new ReflectionMethod(MI_Travel::class,'rows');
$all=$readRows->invoke(null,270);
$testRow=array_column($all,null,'participant_id')[$expiredId];
$config=MI_Travel::config(270);
$external=false;
$args=[$testRow,$all,$config,&$external];
ob_start();(new ReflectionMethod(MI_Travel::class,'render_summary'))->invokeArgs(null,$args);$html=ob_get_clean();
check_travel($testRow['state']==='OFFERED' && !str_contains($html,'non è più disponibile') && str_contains($html,'Può accettare o rifiutare il passaggio entro il'),'Renewed offer rendered as a lost ride');
echo "PASS secondo audit passaggi: sei regressioni su MariaDB.\n";

function make_assigned_ride($eid,$idx,$passidx){
 global $driverChoice,$needChoice;
 audit_event($eid);
 $car=create_travel_booking(array_replace($driverChoice,['seats'=>2]),$idx,$eid);
 $c=travel_row($car);$id=(int)$c['participant_id'];
 $b=create_travel_booking(array_replace($needChoice,['fallback'=>'REQUIRED','route_key'=>ride_key($eid,$id),'driver_id'=>$id,'price_cents'=>(int)$c['price_cents']]),$passidx,$eid);
 return [$c,travel_row($b)];
}
function mark_car_departed($eid,$driver){
 global $wpdb;
 $GLOBALS['meta'][$eid]['_mi_travel']['deadline']=wp_date('Y-m-d\TH:i',time()-86400);
 $wpdb->query($wpdb->prepare("UPDATE wp_mi_travel SET departure_at=%s WHERE event_id=%d AND (participant_id=%d OR driver_id=%d)",gmdate('Y-m-d H:i:s',time()-60),$eid,$driver,$driver));
}
$p=travel_row($required);
check_travel(MI_Travel::management_overview(803)['assigned']===1 && MI_Travel::projection_fields($p['participant_id'],803)['travel_driver']!=='','Regression: cancelled-driver-report');
audit_event(270); // management access in this harness is scoped to event 270
$group=$groupPayload;$group['participants'][0]['first_name']='Regressione A';$group['participants'][0]['last_name']='Test 270';$group['participants'][1]['first_name']='Regressione B';$group['participants'][1]['last_name']='Test 270';$group['travel_booking']=array_replace($driverChoice,['seats'=>2]);
$book=MI_Registration_Service::create(270,$group,bin2hex(random_bytes(16)),false,'TEST',true);
check_travel(!is_wp_error($book),'Group fixture unavailable: '.json_encode($book));
$driver=travel_row($book);
$companion=$wpdb->get_row($wpdb->prepare("SELECT * FROM wp_mi_travel WHERE companion_of=%d",$driver['participant_id']));
mark_car_departed(270,$driver['participant_id']);
$cancel=MI_Registration_Service::cancel_participant($driver['participant_id'],'TRAVEL_LINK');
$after=$wpdb->get_row($wpdb->prepare("SELECT mode,state,companion_of FROM wp_mi_travel WHERE participant_id=%d",$companion['participant_id']));
check_travel($cancel==='CANCELLED' && (int)$after['companion_of']===(int)$driver['participant_id'] && MI_Travel::projection_fields($companion['participant_id'],270)['travel_driver']!=='','Regression: companion');
$historicalCrews=array_column(MI_Travel::management_crews(270),null,'driver_id');
$crew=$historicalCrews[$driver['participant_id']]??[];
check_travel(in_array((int)$companion['participant_id'],array_column($crew['members']??[],'participant_id'),true) && $crew['available']===0,'Departed crew missing from management');
[$car,$p]=make_assigned_ride(906,901,902);mark_car_departed(906,$car['participant_id']);
$wpdb->update('wp_mi_registrations',['status'=>'PENDING_PAYMENT','expires_at'=>gmdate('Y-m-d H:i:s',time()-7200)],['id'=>$car['registration_id']]);
MI_Travel::maintain(906);
check_travel($wpdb->get_var('SELECT state FROM wp_mi_travel WHERE participant_id='.(int)$p['participant_id'])==='WAITING' && MI_Travel::management_overview(906)['assigned']===0,'Regression: overdue-before-departure');
[$car,$p]=make_assigned_ride(907,903,904);mark_car_departed(907,$car['participant_id']);
$before=$wpdb->get_var('SELECT MAX(id) FROM wp_mi_email_outbox');
$ok=MI_Travel::decide($p['participant_id'],travel_link_token($p['participant_id']),'own',$car['participant_id'],'',0,release_choice($p));
$body=$wpdb->get_var($wpdb->prepare("SELECT payload_json FROM wp_mi_email_outbox WHERE registration_id=%d AND id>%d ORDER BY id DESC LIMIT 1",$car['registration_id'],$before));
check_travel(is_wp_error($ok) && $wpdb->get_var('SELECT state FROM wp_mi_travel WHERE participant_id='.(int)$p['participant_id'])==='ASSIGNED' && !str_contains($body??'','di nuovo disponibile'),'Regression: passenger-release');
audit_event(908);$book=create_travel_booking(array_replace($driverChoice,['seats'=>2]),905,908);
$c=travel_row($book);$tok=travel_link_token($c['participant_id']);
$expectedRoute=offer_route_version($c['participant_id']);
$first=MI_Travel::decide($c['participant_id'],$tok,'update_seats',0,'',2,['expected_route'=>$expectedRoute,'expected_seats'=>2,'origin'=>'Stazione centrale']);
$second=MI_Travel::decide($c['participant_id'],$tok,'update_seats',0,'',3,['expected_route'=>$expectedRoute,'expected_seats'=>2,'origin'=>$c['origin']]);
check_travel($first===true && is_wp_error($second) && travel_row($book)['origin']==='Stazione centrale','Regression: stale-route');
[$car,$p]=make_assigned_ride(909,906,907);mark_car_departed(909,$car['participant_id']);
$GLOBALS['meta'][909]['_mi_event_starts_at']=wp_date('Y-m-d\TH:i',time()-30);
$cancel=MI_Registration_Service::cancel_participant($p['participant_id'],'ADMIN');
check_travel($cancel==='CANCELLED' && $wpdb->get_var('SELECT state FROM wp_mi_travel WHERE participant_id='.(int)$p['participant_id'])==='CLOSED','Regression: cancel-after-start');

echo "PASS terzo audit passaggi: sei regressioni su MariaDB.\n";

function state4($p){global $wpdb;return $wpdb->get_var($wpdb->prepare("SELECT state FROM wp_mi_travel WHERE participant_id=%d",$p));}
[$car,$p]=make_assigned_ride(951,951,952);
mark_car_departed(951,$car['participant_id']);
$expired=gmdate('Y-m-d H:i:s',time()-7200);
$wpdb->update('wp_mi_registrations',['status'=>'PENDING_PAYMENT','expires_at'=>$expired,'payment_deadline_at'=>$expired],['id'=>$car['registration_id']]);
$cancel=MI_Registration_Service::cancel_participant($car['participant_id'],'TRAVEL_LINK');
check_travel($cancel==='CANCELLED' && state4($p['participant_id'])==='WAITING' && MI_Travel::management_overview(951)['assigned']===0,'Fourth audit: overdue_then_cancel');
[$car,$p]=make_assigned_ride(952,953,954);mark_car_departed(952,$car['participant_id']);
$rr=(new ReflectionMethod(MI_Travel::class,'rows'))->invoke(null,952);
$dr=array_column($rr,null,'participant_id')[$car['participant_id']];
$external=false;$args=[$dr,$rr,MI_Travel::config(952),&$external];ob_start();(new ReflectionMethod(MI_Travel::class,'render_summary'))->invokeArgs(null,$args);$html=ob_get_clean();
check_travel(!str_contains(strip_tags($html),'Posti ancora liberi: 1') && MI_Travel::management_overview(952)['available']===0,'Fourth audit: spare');
audit_event(953);$g=MI_Registration_Service::create(953,$group,bin2hex(random_bytes(16)),false,'TEST',true);$d=travel_row($g);$cid=$wpdb->get_var($wpdb->prepare("SELECT participant_id FROM wp_mi_travel WHERE companion_of=%d",$d['participant_id']));
$wpdb->update('wp_mi_travel',['companion_of'=>null],['participant_id'=>$cid]);
$rr=(new ReflectionMethod(MI_Travel::class,'rows'))->invoke(null,953);
check_travel(MI_Travel::projection_fields($cid,953)['travel_driver']!=='','Fourth audit: legacy');
$ok=MI_Travel::decide($d['participant_id'],travel_link_token($d['participant_id']),'reduce_seats',0,'',0,['expected_seats'=>2]);
check_travel($ok===true && travel_row($g)['departure_at']===$d['departure_at'],'Fourth audit: zero');
audit_event(954);$opt=create_travel_booking(array_replace($needChoice,['fallback'=>'ANYWAY']),955,954);$dr=create_travel_booking($driverChoice,956,954);$pr=travel_row($opt);
$wpdb->update('wp_mi_travel',['offer_expires_at'=>gmdate('Y-m-d H:i:s',time()-120)],['participant_id'=>$pr['participant_id']]);
$GLOBALS['meta'][954]['_mi_event_starts_at']=wp_date('Y-m-d\TH:i',time()-60);
$GLOBALS['meta'][954]['_mi_travel']['deadline']=wp_date('Y-m-d\TH:i',time()-86400);
$last=$wpdb->get_var('SELECT MAX(id) FROM wp_mi_email_outbox');MI_Travel::maintain(954);
$mail=implode(' ',$wpdb->get_col($wpdb->prepare("SELECT payload_json FROM wp_mi_email_outbox WHERE registration_id=%d AND id>%d",$pr['registration_id'],$last)));
check_travel(state4($pr['participant_id'])==='NONE' && !str_contains($mail,'rientrare in lista') && str_contains($mail,'mezzi autonomi'),'Fourth audit: late_notice');

audit_event(955);$g=MI_Registration_Service::create(955,$group,bin2hex(random_bytes(16)),false,'TEST',true);$d=travel_row($g);$cid=$wpdb->get_var($wpdb->prepare("SELECT participant_id FROM wp_mi_travel WHERE companion_of=%d",$d['participant_id']));
$originalDeparture=time()+3; $GLOBALS['meta'][955]['_mi_travel']['deadline']=wp_date('Y-m-d\TH:i',time()-600); $wpdb->update('wp_mi_travel',['departure_at'=>gmdate('Y-m-d H:i:s',$originalDeparture)],['participant_id'=>$d['participant_id']]); $tok=travel_link_token($d['participant_id']);
$ok=MI_Travel::decide($d['participant_id'],$tok,'reduce_seats',0,'',0,['expected_seats'=>2]);
sleep(max(0,$originalDeparture+1-time())); $past=time()-120;
$GLOBALS['meta'][955]['_mi_travel']['deadline']=wp_date('Y-m-d\TH:i',$past-600);
$cancel=MI_Registration_Service::cancel_participant($d['participant_id'],'TRAVEL_LINK');
check_travel($ok===true && $cancel==='CANCELLED' && (int)$wpdb->get_var($wpdb->prepare('SELECT companion_of FROM wp_mi_travel WHERE participant_id=%d',$cid))===(int)$d['participant_id'],'Fourth audit: zero_companion');
echo "PASS quarto audit passaggi.\n";

audit_event(970);$g=MI_Registration_Service::create(970,$group,bin2hex(random_bytes(16)),false,'TEST',true);$d=travel_row($g);$id=$d['participant_id'];$tok=travel_link_token($id);$cid=$wpdb->get_var("SELECT participant_id FROM wp_mi_travel WHERE companion_of=".(int)$id);
$ok=MI_Travel::decide($id,$tok,'reduce_seats',0,'',0,['expected_seats'=>2]);
$earlier=wp_date('Y-m-d\TH:i',strtotime($d['departure_at'].' UTC')-60);
check_travel(is_wp_error(MI_Travel::validate_event_start(970,$earlier)),'Event starts before companion departure');
mark_car_departed(970,$id);$ok=MI_Travel::decide($id,$tok,'own');
check_travel(is_wp_error($ok) && travel_row($g)['mode']==='DRIVER' && (int)$wpdb->get_var('SELECT companion_of FROM wp_mi_travel WHERE participant_id='.(int)$cid)===(int)$id,'Departed crew dissolved');
[$d,$p]=make_assigned_ride(971,972,973);
$wpdb->update('wp_mi_registrations',['status'=>'PENDING_PAYMENT','expires_at'=>gmdate('Y-m-d H:i:s',time()-60)],['id'=>$p['registration_id']]);
$rides=MI_Travel::availability(['id'=>971])->data['rides'];
$rows=(new ReflectionMethod(MI_Travel::class,'rows'))->invoke(null,971);
$driver=array_column($rows,null,'participant_id')[$d['participant_id']];
$external=false;$args=[$driver,$rows,MI_Travel::config(971),&$external];
ob_start();(new ReflectionMethod(MI_Travel::class,'render_summary'))->invokeArgs(null,$args);$html=ob_get_clean();
check_travel($rides[0]['seats']===1 && str_contains($html,'Persona973'),'Occupied seat missing its passenger');
audit_event(974);$opt=create_travel_booking(array_replace($needChoice,['fallback'=>'ANYWAY']),955,974);$dr=create_travel_booking($driverChoice,956,974);$pr=travel_row($opt);
$wpdb->update('wp_mi_travel',['offer_expires_at'=>gmdate('Y-m-d H:i:s',time()-120)],['participant_id'=>$pr['participant_id']]);
$GLOBALS['meta'][974]['_mi_event_starts_at']=wp_date('Y-m-d\TH:i',time()+3600);
$GLOBALS['meta'][974]['_mi_travel']['deadline']=wp_date('Y-m-d\TH:i',time()-86400);
$last=$wpdb->get_var('SELECT MAX(id) FROM wp_mi_email_outbox');MI_Travel::maintain(974);
$mail=implode(' ',$wpdb->get_col($wpdb->prepare("SELECT payload_json FROM wp_mi_email_outbox WHERE registration_id=%d AND id>%d",$pr['registration_id'],$last)));
check_travel(state4($pr['participant_id'])==='NONE' && !str_contains($mail,'rientrare in lista') && str_contains($mail,'mezzi autonomi'),'Optional offer after deadline before event');

echo "PASS quinto audit passaggi.\n";

audit_event(985);
$cancelledCompanionGroup=$groupPayload;
$cancelledCompanionGroup['travel_booking']=array_replace($driverChoice,['seats'=>2]);
$cancelledCompanionBooking=MI_Registration_Service::create(985,$cancelledCompanionGroup,bin2hex(random_bytes(16)),false,'TEST',true);
check_travel(!is_wp_error($cancelledCompanionBooking),'Cancelled-companion fixture unavailable');
$cancelledCompanionDriver=travel_row($cancelledCompanionBooking);
$cancelledCompanion=$wpdb->get_var($wpdb->prepare('SELECT participant_id FROM wp_mi_travel WHERE companion_of=%d',$cancelledCompanionDriver['participant_id']));
$originalCrewDeparture=$cancelledCompanionDriver['departure_at'];
$cancelledCompanionResult=MI_Registration_Service::cancel_participant($cancelledCompanion,'TRAVEL_LINK');
$withdrawLastSeats=MI_Travel::decide($cancelledCompanionDriver['participant_id'],travel_link_token($cancelledCompanionDriver['participant_id']),'reduce_seats',0,'',0,['expected_seats'=>2]);
$eventStartBeforeUnusedDeparture=wp_date('Y-m-d\\TH:i',strtotime($originalCrewDeparture.' UTC')-60);
check_travel($cancelledCompanionResult==='CANCELLED' && $withdrawLastSeats===true && travel_row($cancelledCompanionBooking)['departure_at']===null && MI_Travel::validate_event_start(985,$eventStartBeforeUnusedDeparture)===true,'Cancelled companion blocked an earlier event start');

audit_event(986);
$cutoffOptional=create_travel_booking(array_replace($needChoice,['fallback'=>'ANYWAY']),986,986);
$cutoffDriver=create_travel_booking($driverChoice,987,986);
$cutoffPassenger=travel_row($cutoffOptional);
$GLOBALS['meta'][986]['_mi_travel']['deadline']=wp_date('Y-m-d\\TH:i',time()+3600);
$wpdb->update('wp_mi_travel',['offer_expires_at'=>gmdate('Y-m-d H:i:s',time()-60)],['participant_id'=>$cutoffPassenger['participant_id']]);
$cutoffOutboxStart=$wpdb->get_var('SELECT MAX(id) FROM wp_mi_email_outbox');
MI_Travel::maintain(986);
$cutoffNotice=implode(' ',$wpdb->get_col($wpdb->prepare('SELECT payload_json FROM wp_mi_email_outbox WHERE registration_id=%d AND id>%d',$cutoffPassenger['registration_id'],$cutoffOutboxStart)));
$cutoffRejoin=MI_Travel::decide($cutoffPassenger['participant_id'],travel_link_token($cutoffPassenger['participant_id']),'rejoin');
check_travel(str_contains($cutoffNotice,'viaggio autonomo') && !str_contains($cutoffNotice,'rientrare in lista') && is_wp_error($cutoffRejoin),'Expired offer invited rejoining inside the response cutoff');

audit_event(987);
$zeroSeatGroup=$groupPayload;
$zeroSeatGroup['travel_booking']=['mode'=>'DRIVER','seats'=>0,'origin'=>'Parcheggio Stazione','departure'=>wp_date('d/m/Y H:i',time()+4*DAY_IN_SECONDS+2*3600)];
$zeroSeatPeople=$zeroSeatGroup['participants'];
$zeroSeatEvent=['travel'=>MI_Travel::config(987),'event_starts_at'=>get_post_meta(987,'_mi_event_starts_at',true)];
$missingCrewDeparture=MI_Travel::validate_people($zeroSeatEvent,$zeroSeatPeople,[],'ada@example.invalid',array_replace($zeroSeatGroup['travel_booking'],['departure'=>'']));
$zeroSeatBooking=MI_Registration_Service::create(987,$zeroSeatGroup,bin2hex(random_bytes(16)),false,'TEST',true);
check_travel(is_wp_error($missingCrewDeparture) && !is_wp_error($zeroSeatBooking),'Zero-seat group did not require a recorded departure');
$zeroSeatDriver=travel_row($zeroSeatBooking);
$zeroSeatCompanion=$wpdb->get_var($wpdb->prepare('SELECT participant_id FROM wp_mi_travel WHERE companion_of=%d',$zeroSeatDriver['participant_id']));
$zeroSeatStartCheck=MI_Travel::validate_event_start(987,wp_date('Y-m-d\\TH:i',strtotime($zeroSeatDriver['departure_at'].' UTC')-60));
check_travel(!empty($zeroSeatDriver['departure_at']) && (int)$zeroSeatDriver['price_cents']===0 && $zeroSeatCompanion && is_wp_error($zeroSeatStartCheck),'Zero-seat crew departure was not saved or enforced');

[$departedCardDriver,$departedCardPassenger]=make_assigned_ride(988,989,990);
mark_car_departed(988,$departedCardDriver['participant_id']);
$departedCard=MI_Travel::booking_cards(['html'=>'','testo'=>''],['id'=>988,'travel'=>MI_Travel::config(988)],$departedCardDriver['registration_id'],false,false,false);
check_travel(str_contains($departedCard['testo'],'La partenza dell’auto è già avvenuta') && !str_contains($departedCard['testo'],'ancora libero 1 posto'),'Departure confirmation showed stale free seats');
echo "PASS sesto audit passaggi.\n";

audit_event(991);
$booking=MI_Registration_Service::create(991,$cancelledCompanionGroup,bin2hex(random_bytes(16)),false,'TEST',true);
$driver=travel_row($booking);
$id=(int)$driver['participant_id'];
$companion=(int)$wpdb->get_var("SELECT participant_id FROM wp_mi_travel WHERE companion_of=$id");
$wpdb->update('wp_mi_participants',['first_name'=>'Giulia','last_name'=>'Rossi','extra_json'=>json_encode(['participant_email'=>'giulia@example.invalid'])],['id'=>$companion]);
check_travel('CANCELLED'===MI_Registration_Service::cancel_participant($companion,'ADMIN'),'Secretariat cancellation failed');
$registration=(int)$driver['registration_id'];
$mails=$wpdb->get_results("SELECT recipient,payload_json FROM wp_mi_email_outbox WHERE registration_id=$registration AND template_type='PARTICIPANT_CANCEL_CONFIRMATION'");
check_travel(count($mails)===2,'Two individual cancellation confirmations expected');
$links=[];
foreach ($mails as $mail) $links[$mail['recipient']]=json_decode($mail['payload_json'],true)['email_preview']['seat_url'];
check_travel($links['giulia@example.invalid']==='' && !empty($links['ada@example.invalid']),'Seat link must only reach referent');
parse_str(parse_url($links['ada@example.invalid'],PHP_URL_QUERY),$query);
$source=(int)$query['mi_cancellation_seat'];
check_travel($source>0 && (int)travel_row($booking)['seats']===2,'Cancellation itself must not add seats');
$wpdb->query("CREATE TRIGGER seat_failure BEFORE UPDATE ON wp_mi_travel FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic rollback'");
$failed=MI_Travel::decide($id,$query['travel_token'],'cancellation_seat',0,'',0,['cancellation_id'=>$source]);
$wpdb->query('DROP TRIGGER seat_failure');
check_travel(is_wp_error($failed) && !(int)$wpdb->get_var("SELECT COUNT(*) FROM wp_mi_registration_events WHERE source_cancellation_id=$source") && (int)travel_row($booking)['seats']===2,'Rollback must undo offer receipt');
function seat_page_start($method,$id,$source,$workerOptions,$eventId=991,$price=null){
 $command=[PHP_BINARY,...$workerOptions,__FILE__,'seat-worker',(string)$id,(string)$eventId,(string)$source,$method];
 $descriptors=[1=>['pipe','w'],2=>['pipe','w']];
 if($price!==null){$command[]=$price;$descriptors[0]=['pipe','r'];}
 $proc=proc_open($command,$descriptors,$pipes,null,null,['bypass_shell'=>true,'create_new_console'=>false]);
 check_travel(is_resource($proc),'Seat worker unavailable');
 return [$proc,$pipes];
}
function seat_page_read($worker){
 [$proc,$pipes]=$worker;
 $out=stream_get_contents($pipes[1]);$errors=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);
 check_travel(proc_close($proc)===0 && str_contains($out,'<!doctype html>'),'Seat page failed '.$errors);
 return substr($out,strpos($out,'<!doctype html>'));
}
$before=seat_page_read(seat_page_start('GET',$id,$source,$workerOptions));
check_travel(str_contains($before,'La partecipazione di <strong>Giulia Rossi</strong> è stata annullata.') && str_contains($before,'Conferma di voler mettere a disposizione un posto in più nella sua auto?') && str_contains($before,'name="confirm_seat"'),'Missing cancellation context');
check_travel((int)travel_row($booking)['seats']===2,'Opening email link changed seats');
$workers=[seat_page_start('POST',$id,$source,$workerOptions),seat_page_start('POST',$id,$source,$workerOptions)];
$pages=array_map('seat_page_read',$workers);
$thanks='Grazie, ha offerto un posto in più.';
$already='Ha già offerto un posto in più per questa disiscrizione.';
check_travel(substr_count(implode('',$pages),$thanks)===1 && substr_count(implode('',$pages),$already)===1,'Unexpected concurrent confirmations');
$reopened=seat_page_read(seat_page_start('GET',$id,$source,$workerOptions));
check_travel(str_contains($reopened,$already) && !str_contains($reopened,'<button'),'Reopened invitation must only report confirmation');
check_travel((int)travel_row($booking)['seats']===3 && (int)$wpdb->get_var("SELECT COUNT(*) FROM wp_mi_registration_events WHERE source_cancellation_id=$source")===1,'Expected one seat and one receipt');
echo "PASS: conferma personale, proposta solo al referente, rollback e conferme da due processi InnoDB.\n";

foreach (['FIXED'=>1250,'DRIVER'=>675] as $mode=>$expectedCents) {
 $eventId=$mode==='FIXED'?992:993;
 audit_event($eventId,['price_mode'=>$mode,'price_cents'=>1250]);
 $family=MI_Registration_Service::create($eventId,$zeroSeatGroup,bin2hex(random_bytes(16)),false,'TEST',true);
 $car=travel_row($family);
 $id=(int)$car['participant_id'];
 $companion=(int)$wpdb->get_var("SELECT participant_id FROM wp_mi_travel WHERE companion_of=$id");
 check_travel($companion && MI_Registration_Service::cancel_participant($companion,'ADMIN')==='CANCELLED','Family companion cancellation failed');
 $payload=$wpdb->get_var($wpdb->prepare("SELECT payload_json FROM wp_mi_email_outbox WHERE registration_id=%d AND template_type='PARTICIPANT_CANCEL_CONFIRMATION' AND recipient=%s",$car['registration_id'],'ada@example.invalid'));
 parse_str(parse_url(json_decode($payload,true)['email_preview']['seat_url'],PHP_URL_QUERY),$invite);
 $source=(int)$invite['mi_cancellation_seat'];
 $page=seat_page_read(seat_page_start('GET',$id,$source,$workerOptions,$eventId));
 check_travel(str_contains($page,$mode==='FIXED'?'€12,50':'name="price"') && (int)travel_row($family)['seats']===0,'First seat or displayed contribution incorrect before confirmation');
 $workers=[];
 for($i=0;$i<2;$i++) $workers[]=seat_page_start('POST',$id,$source,$workerOptions,$eventId,'6.75');
 foreach($workers as [$proc,$pipes]) check_travel(trim(fgets($pipes[2]))==='READY','Confirmation worker not ready');
 foreach($workers as [$proc,$pipes]) {fwrite($pipes[0],"GO\n");fclose($pipes[0]);}
 $responses=implode('',array_map('seat_page_read',$workers));
 $saved=travel_row($family);
 check_travel(substr_count($responses,$thanks)===1 && substr_count($responses,$already)===1,'Duplicate first-seat acknowledgement');
 check_travel((int)$saved['seats']===1 && (int)$saved['price_cents']===$expectedCents,'Incorrect first-seat inventory or reimbursement');
 check_travel((int)$wpdb->get_var("SELECT COUNT(*) FROM wp_mi_registration_events WHERE source_cancellation_id=$source")===1,'Duplicate first-seat receipt');
 echo "PASS: $mode, due conferme simultanee, 1 posto, 1 ricevuta, $expectedCents centesimi.\n";
}

// Spostamento di un posto accettato dopo il termine pubblico.
foreach ([1811=>'decline',1812=>'expiry',1813=>'accept'] as $eid=>$scenario) {
 audit_event($eid);
 $old=travel_row(create_travel_booking($driverChoice,1,$eid));
 $booking=create_travel_booking($needChoice,2,$eid);
 $ride=travel_row($booking);
 $pid=(int)$ride['participant_id'];
 $token=travel_link_token($pid);
 check_travel(true===MI_Travel::decide($pid,$token,'accept',$old['participant_id'],$ride['offer_expires_at'],0,['offer_revision'=>$ride['offer_revision']]),'Prima assegnazione fallita');
 $new=travel_row(create_travel_booking($driverChoice,3,$eid));
 $GLOBALS['meta'][$eid]['_mi_travel']['deadline']=wp_date('Y-m-d\\TH:i',time()-60);
 $board=MI_Travel_Crews::management_board($eid);
 $move=['participant_id'=>$pid,'from_driver'=>(int)$old['participant_id'],'to_driver'=>(int)$new['participant_id']];
 $result=MI_Travel_Crews::save_crews($eid,[$move],$board['version'],bin2hex(random_bytes(16)));
 check_travel(!is_wp_error($result),'Spostamento tardivo fallito: '.(is_wp_error($result)?$result->message:''));
 $ride=travel_row($booking);
 $mail=json_decode($wpdb->get_var($wpdb->prepare("SELECT payload_json FROM wp_mi_email_outbox WHERE registration_id=%d AND template_type='TRAVEL_UPDATE' ORDER BY id DESC LIMIT 1",$ride['registration_id'])),true)['email_preview'];
 foreach(['testo','html'] as $format) check_travel(str_contains(strip_tags($mail[$format]),'Se rifiuta o non risponde entro la scadenza') && str_contains($mail[$format],'Persona2'),'Avviso nominativo assente');
 MI_Travel::tick();
 check_travel(audit_state($booking)[3]['status']==='TRAVEL_PENDING','Partecipazione persa con proposta aperta');
 $details=['offer_revision'=>$ride['offer_revision']];
 if($scenario==='decline'){
  check_travel(is_wp_error(MI_Travel::decide($pid,$token,'decline',$new['participant_id'],$ride['offer_expires_at'],0,$details)) && travel_row($booking)['state']==='OFFERED','Rifiuto senza conferma');
  $details['confirm_late_decline']=true;
  check_travel(true===MI_Travel::decide($pid,$token,'decline',$new['participant_id'],$ride['offer_expires_at'],0,$details),'Rifiuto esplicito fallito');
 }elseif($scenario==='expiry'){
  $past=gmdate('Y-m-d H:i:s',time()-2);
  $wpdb->update('wp_mi_travel',['offer_expires_at'=>$past,'decision_deadline_at'=>$past],['participant_id'=>$pid]);
 }else check_travel(true===MI_Travel::decide($pid,$token,'accept',$new['participant_id'],$ride['offer_expires_at'],0,$details),'Accettazione tardiva fallita');
 MI_Travel::tick();
 $status=$wpdb->get_var($wpdb->prepare('SELECT status FROM wp_mi_participants WHERE id=%d',$pid));
 check_travel($status===($scenario==='accept'?'ACTIVE':'CANCELLED'),'Esito tardivo errato: '.$scenario.' '.$status);
 echo "PASS MariaDB spostamento tardivo: $scenario ($status).\n";
}

audit_event(1814);
$booking = create_travel_booking($driverChoice,1,1814);
$car = travel_row($booking);
$id = (int)$car['participant_id'];
$registration = (int)$car['registration_id'];
$correct = static function($place,$email,$version) use($id,$registration) {
 return MI_Travel_Crews::correct_origin(1814,$id,$registration,$version,$place,$email);
};
$mailCount = static function() use($wpdb,$registration) {
 return (int)$wpdb->get_var("SELECT COUNT(*) FROM wp_mi_email_outbox WHERE registration_id=$registration");
};
foreach (['no','yes'] as $choice) {
 $board=MI_Travel_Crews::management_board(1814);
 $before=$mailCount();
 $newPlace='Via Roma '.$choice;
 check_travel($board['crews'][0]['can_correct_origin'],'Pencil unavailable for unoccupied car');
 check_travel(!is_wp_error($correct($newPlace,$choice,$board['version'])),'Origin correction failed');
 $after=travel_row($booking);
 check_travel($after['origin']===$newPlace && $after['seats']===$car['seats'] && $after['price_cents']===$car['price_cents'] && $after['departure_at']===$car['departure_at'],'Other driver fields changed');
 check_travel(is_wp_error($correct('Altra partenza',$choice,$board['version'])),'Stale board accepted');
 check_travel($mailCount()===$before+($choice==='yes'?1:0),'Incorrect number of emails for '.$choice);
 if($choice==='yes'){
  $payload=json_decode($wpdb->get_var($wpdb->prepare("SELECT payload_json FROM wp_mi_email_outbox WHERE registration_id=%d ORDER BY id DESC LIMIT 1",$registration)),true);
  check_travel(str_contains($payload['email_preview']['testo']??'',$newPlace),'Email missing corrected origin');
 }
}
check_travel((int)$wpdb->get_var("SELECT COUNT(*) FROM wp_mi_registration_events WHERE registration_id=$registration AND event_type='TRAVEL_ORIGIN_CORRECTED' AND actor_label='WP#71'")===2,'Missing operator audit');
$board=MI_Travel_Crews::management_board(1814);
$GLOBALS['meta'][1814]['_mi_travel']['deadline']=wp_date('Y-m-d\TH:i',time()-60);
check_travel(is_wp_error($correct('Dopo il termine','no',$board['version'])) && !MI_Travel_Crews::management_board(1814)['crews'][0]['can_correct_origin'],'Deadline not respected');
$GLOBALS['meta'][1814]['_mi_travel']['deadline']=$deadline;
$passengerBooking=create_travel_booking(array_replace($needChoice,['fallback'=>'REQUIRED','route_key'=>ride_key(1814,$id),'driver_id'=>$id,'price_cents'=>$car['price_cents']]),2,1814);
$passenger=travel_row($passengerBooking);
check_travel($passenger['state']==='ASSIGNED','Test passenger not automatically assigned');
$wpdb->update('wp_mi_travel',['state'=>'OFFERED','offer_expires_at'=>gmdate('Y-m-d H:i:s',time()+3600),'offer_revision'=>(int)$passenger['offer_revision']+1],['participant_id'=>$passenger['participant_id']]);
foreach (['OFFERED','ASSIGNED'] as $state) {
 $board=MI_Travel_Crews::management_board(1814);
 check_travel(!$board['crews'][0]['can_correct_origin'] && is_wp_error($correct('Posto occupato','yes',$board['version'])),'Occupied car editable: '.$state);
 if ($state==='OFFERED') $wpdb->update('wp_mi_travel',['state'=>'ASSIGNED','offer_expires_at'=>null,'offer_revision'=>(int)$passenger['offer_revision']+2],['participant_id'=>$passenger['participant_id']]);
}
echo "PASS MariaDB correzione partenza: entrambe le scelte email, operatore, concorrenza, termine, posto proposto e assegnato.\n";

// Due connessioni distinte simulano il tratto remoto del worker e il processo di iscrizione.
require_once __DIR__.'/../modulo-iscrizioni/includes/class-mi-event-deletion.php';
if (!function_exists('wp_cache_delete')) { function wp_cache_delete($key,$group){return true;} }
if (!function_exists('get_post_type')) { function get_post_type($id){return 'event';} }
$admissions=$wpdb;
$transport=new TravelDatabase();
$wpdb=$transport;
check_travel(MI_Event_Deletion::delivery_lock(42),'Acquisizione blocco consegna');
$wpdb=$admissions;
check_travel(is_wp_error(MI_Event_Deletion::enter(42,true)),'Eliminazione durante invio in corso');
check_travel(MI_Event_Deletion::enter(42,false,true)===true,'Iscrizione bloccata dalla connessione di consegna');
MI_Event_Deletion::release(42);
$wpdb=$transport;
MI_Event_Deletion::release_delivery(42);
$wpdb=$admissions;
check_travel(MI_Event_Deletion::enter(42,true)===true,'Evento ancora bloccato dopo la consegna');
MI_Event_Deletion::release(42);
echo "PASS due connessioni MariaDB: iscrizione e invio simultanei, eliminazione serializzata.\n";

audit_event(1815);
$mixedBookingPayload = $groupPayload;
$mixedBookingPayload['travel_booking'] = ['mode' => 'OWN'];
$mixedBooking = MI_Registration_Service::create(1815, $mixedBookingPayload, bin2hex(random_bytes(16)), false, 'TEST', true);
check_travel(!is_wp_error($mixedBooking), 'Iscrizione mista non creata');
$mixedRegistrationId = (int) travel_row($mixedBooking)['registration_id'];
[$mixedDriver, $mixedOther] = $wpdb->get_results($wpdb->prepare('SELECT * FROM wp_mi_travel WHERE registration_id=%d ORDER BY participant_id', $mixedRegistrationId));
$mixedDriverId = (int) $mixedDriver['participant_id'];
$mixedOtherId = (int) $mixedOther['participant_id'];
check_travel(true === MI_Travel::management_mode($mixedDriverId, 1815, $mixedRegistrationId, 'driver', $driverChoice), 'Conducente del gruppo misto non salvato');
$assignedBooking = create_travel_booking(array_replace($needChoice, [
	'fallback' => 'ANYWAY', 'route_key' => ride_key(1815, $mixedDriverId), 'driver_id' => $mixedDriverId, 'price_cents' => 1200,
]), 1815, 1815);
$assignedBefore = travel_row($assignedBooking);
check_travel('ASSIGNED' === $assignedBefore['state'] && $mixedDriverId === (int) $assignedBefore['driver_id'], 'Passeggero non assegnato prima della prova');
$assignedMailCount = static fn() => (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM wp_mi_email_outbox WHERE registration_id=%d AND template_type='TRAVEL_UPDATE'", $assignedBefore['registration_id']));
$mailBefore = $assignedMailCount();
check_travel(true === MI_Travel::decide($mixedOtherId, travel_link_token($mixedOtherId), 'need', 0, '', 0, ['origin' => 'Stazione', 'fallback' => 'REQUIRED']), 'Richiesta di passaggio separata non salvata');
$mixedStatus = $wpdb->get_var($wpdb->prepare('SELECT status FROM wp_mi_registrations WHERE id=%d', $mixedRegistrationId));
check_travel('TRAVEL_PENDING' === $mixedStatus, 'La richiesta resta subordinata al passaggio');
$assignedAfter = travel_row($assignedBooking);
$assignmentKept = 'ASSIGNED' === $assignedAfter['state'] && $mixedDriverId === (int) $assignedAfter['driver_id'];
$noFalseWithdrawal = $mailBefore === $assignedMailCount();
echo 'CASO CONDUCENTE: stato passeggero ' . $assignedAfter['state'] . ($noFalseWithdrawal ? ', nessun nuovo avviso.' : ', nuovo avviso accodato.') . "\n";

$mixedLink = MI_Travel::url($mixedDriverId);
$replacementMailCount = static fn() => (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM wp_mi_email_outbox WHERE registration_id=%d AND template_type='TRAVEL_UPDATE' AND payload_json LIKE %s", $mixedRegistrationId, '%Nuovo collegamento per gli spostamenti%'));
$linkAuditCount = static fn() => (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM wp_mi_registration_events WHERE registration_id=%d AND event_type='TRAVEL_LINK_REPLACED'", $mixedRegistrationId));
$mailBeforeReplacement = $replacementMailCount();
$auditBeforeReplacement = $linkAuditCount();
$wpdb->update('wp_mi_registrations', ['buyer_email' => ''], ['id' => $mixedRegistrationId]);
$linkChange = MI_Travel::replace_link($mixedDriverId);
$oldLinkKept = $mixedLink === MI_Travel::url($mixedDriverId);
echo 'CASO SENZA EMAIL: collegamento precedente ' . ($oldLinkKept ? 'conservato.' : 'revocato.') . "\n";

check_travel($assignmentKept && $noFalseWithdrawal, 'Richiesta di un altro partecipante ha revocato il passaggio assegnato');
$overview = MI_Travel::management_overview(1815);
check_travel($overview['assigned'] === 1 && $overview['waiting'] === 1 && $overview['available'] === 0, 'Contatori incoerenti per il gruppo misto');
$wpdb->update('wp_mi_travel', ['seats' => 2], ['participant_id' => $mixedDriverId]);
check_travel(MI_Travel::management_overview(1815)['available'] === 1 && '' !== ride_key(1815, $mixedDriverId), 'Posto libero del conducente assente dal riepilogo o dall’elenco pubblico');
check_travel(is_wp_error($linkChange) && 'mi_travel_link_email' === $linkChange->code && $oldLinkKept, 'Revoca senza un recapito email');
$wpdb->update('wp_mi_registrations', ['buyer_email' => 'recapito-invalido'], ['id' => $mixedRegistrationId]);
check_travel(is_wp_error(MI_Travel::replace_link($mixedDriverId)) && $mixedLink === MI_Travel::url($mixedDriverId), 'Revoca con recapito email non valido');
check_travel($mailBeforeReplacement === $replacementMailCount() && $auditBeforeReplacement === $linkAuditCount(), 'Revoca registrata o avviso accodato senza un recapito valido');
$wpdb->update('wp_mi_registrations', ['buyer_email' => 'ada@example.invalid'], ['id' => $mixedRegistrationId]);
$newLink = MI_Travel::replace_link($mixedDriverId);
$replacementMail = $wpdb->get_results($wpdb->prepare("SELECT recipient,payload_json FROM wp_mi_email_outbox WHERE registration_id=%d AND template_type='TRAVEL_UPDATE' AND payload_json LIKE %s", $mixedRegistrationId, '%Nuovo collegamento per gli spostamenti%'));
check_travel(is_string($newLink) && $newLink !== $mixedLink && $newLink === MI_Travel::url($mixedDriverId), 'Il collegamento con email valida non è stato sostituito');
check_travel(count($replacementMail) === 1 && 'ada@example.invalid' === $replacementMail[0]['recipient'], 'La sostituzione con email valida non ha accodato un solo avviso');
echo "PASS MariaDB: equipaggio e contatori stabili durante l’attesa di un altro partecipante, sostituzione del link con recapito valido.\n";
// Ripristino del piano con una quota storica annullata e una persona ancora attiva.
$refresh = new ReflectionMethod(MI_Travel::class, 'refresh_booking_locked');
foreach (['FIXED','PERCENTAGE'] as $mode) {
 $wpdb->query('START TRANSACTION');
 try {
  $snapshot = ['event'=>['deposit_mode'=>$mode,'deposit_percentage'=>30,'deposit_fixed_cents'=>600,'reservation_minutes'=>60]];
  $wpdb->update('wp_mi_registrations',['status'=>'CONFIRMED','total_cents'=>4000,'initial_due_cents'=>1200,'economic_mode'=>'DEPOSIT_BALANCE','snapshot_json'=>json_encode($snapshot)],['id'=>$mixedRegistrationId]);
  $wpdb->update('wp_mi_registration_items',['unit_price_cents'=>2000],['registration_id'=>$mixedRegistrationId]);
  $wpdb->update('wp_mi_participants',['status'=>'CANCELLED','deposit_due_cents'=>600],['id'=>$mixedDriverId]);
  $wpdb->update('wp_mi_participants',['status'=>'ACTIVE','deposit_due_cents'=>$mode==='FIXED'?600:null],['id'=>$mixedOtherId]);
  $wpdb->update('wp_mi_travel',['required_ride'=>1,'state'=>'WAITING'],['participant_id'=>$mixedOtherId]);
  $readBooking = static fn()=> $wpdb->get_row($wpdb->prepare('SELECT * FROM wp_mi_registrations WHERE id=%d',$mixedRegistrationId));
  $refresh->invoke(null,$mixedRegistrationId,false);
  $waiting=$readBooking();
  $position=MI_Payment_People::read($waiting,[]);
  check_travel($waiting['status']==='TRAVEL_PENDING' && $position['ready'] && MI_Payment_People::summary($position)['deposit_missing']===0,'Incoerenza in attesa '.$mode);
  $wpdb->update('wp_mi_travel',['state'=>'ASSIGNED'],['participant_id'=>$mixedOtherId]);
  $refresh->invoke(null,$mixedRegistrationId,false);
  $resumed=$readBooking();
  $position=MI_Payment_People::read($resumed,[]);
  check_travel($resumed['status']==='PENDING_PAYMENT' && $position['ready'] && MI_Payment_People::summary($position)['deposit_missing']===600 && $position['people'][0]['deposit']===600,'Ripristino caparre '.$mode);
 } finally { $wpdb->query('ROLLBACK'); }
}
echo "PASS caparre e passaggi con quota storica.\n";

foreach ([1816=>'driver',1817=>'need'] as $eid=>$action) {
 audit_event($eid);
 $payload=$groupPayload;
 $payload['travel_booking']=array_replace($driverChoice,['seats'=>2]);
 $booking=MI_Registration_Service::create($eid,$payload,bin2hex(random_bytes(16)),false,'TEST',true);
 check_travel(!is_wp_error($booking),'Gruppo di prova non creato');
 $leader=travel_row($booking);
 $pid=(int)$wpdb->get_var($wpdb->prepare('SELECT participant_id FROM wp_mi_travel WHERE companion_of=%d',$leader['participant_id']));
 check_travel($pid>0,'Accompagnatore iniziale assente');
 $choice=$action==='driver'?$driverChoice:['ride'=>'queue','origin'=>'Roma, Piazza Esempio','fallback'=>'ANYWAY'];
 $ok=MI_Travel::management_mode($pid,$eid,(int)$leader['registration_id'],$action,$choice);
 check_travel($ok===true,'Cambio modalità '.$action.' fallito: '.(is_wp_error($ok)?$ok->message:''));
 $saved=$wpdb->get_row($wpdb->prepare('SELECT mode,companion_of FROM wp_mi_travel WHERE participant_id=%d',$pid));
 check_travel($saved['mode']===strtoupper($action) && (int)$saved['companion_of']===0,'Accompagnatore ancora collegato dopo '.$action);
}
echo "PASS cambio accompagnatore in conducente o richiedente passaggio.\n";

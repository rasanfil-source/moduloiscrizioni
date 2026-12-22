<?php
// Isolated database fixture on localhost:33317; no WordPress/Google network access.
define('ABSPATH',__DIR__);define('ARRAY_A','ARRAY_A');
$fixture=file_get_contents(__DIR__.'/innodb-fixture.php');
eval(substr($fixture,strpos($fixture,'class DatabaseAdapter')));
class DeletionDatabase extends DatabaseAdapter {
 public $posts='wp_posts',$postmeta='wp_postmeta',$options='wp_options',$fail='';
 function get_col($sql){return array_map(fn($r)=>reset($r),$this->get_results($sql,ARRAY_A));}
 function query($sql){if($this->fail&&str_contains($sql,$this->fail)){$this->fail='';$this->last_error='Injected failure';return false;}return parent::query($sql);}
}
class WP_Error {function __construct(public $code,public $message){}function get_error_message(){return $this->message;}}
class MI_Access {static function is_suspended(){return false;}static function is_global_manager(){return true;}static function can_access_event($id){return true;}}
class MI_Event_Post_Type {const EVENT_TYPE='mi_event';}
class MI_Modello_Email {const EMAIL_SEGRETERIA='office@example.invalid';static function crea_istantanea_istituzionale($id,$subject,$preheader,$html,$text,$actions=[]){return ['attivo'=>true,'oggetto'=>$subject,'html'=>$html,'testo'=>$text,'azioni'=>$actions];}}
function sanitize_email($v){return $v;}function is_email($v){return filter_var($v,FILTER_VALIDATE_EMAIL);}
function esc_html($v){return htmlspecialchars($v);}function esc_attr($v){return htmlspecialchars($v);}
function get_the_title($id){return get_post($id)->post_title;}function current_time(...$args){return gmdate('Y-m-d H:i:s');}
function wp_next_scheduled($hook){return false;}function wp_schedule_single_event(...$args){}
require __DIR__.'/../modulo-iscrizioni/includes/class-mi-spedizione-email.php';
class MI_Workspace_Client {static $fail=true;static $calls=0;static function request($action,$payload){self::$calls++;return self::$fail?new WP_Error('google','Offline'):['ok'=>true,'complete'=>true,'sheet_url'=>''];}}
function absint($v){return abs((int)$v);}function is_wp_error($v){return $v instanceof WP_Error;}
function is_user_logged_in(){return true;}function current_user_can($cap){global $allowed;return $allowed;}
function get_current_user_id(){return 7;}function wp_cache_delete(...$args){}function clean_post_cache($id){}function delete_transient($key){return true;}
function wp_json_encode($v){return json_encode($v);}function maybe_unserialize($v){return $v;}
function get_option($k,$default=false){global $options;return $options[$k]??$default;}
function update_option($k,$v,...$args){global $options;$options[$k]=$v;return true;}
function get_post($id){global $posts;return $posts[$id]??null;}function get_post_type($id){return get_post($id)->post_type??null;}
function get_post_meta($id,$key=null,$single=false){global $meta;return $key?($meta[$id][$key]??''):($meta[$id]??[]);}
function delete_option($key){global $options;if(!empty($GLOBALS['fail_slug']))return false;unset($options[$key]);return true;}
function wp_delete_post($id,$force){global $posts,$meta;if(!empty($GLOBALS['fail_delete']))return false;unset($posts[$id],$meta[$id]);return true;}
function get_users($args){return [7];}function get_user_meta($id,$key,$single){global $scopes;return $scopes[$id]??[];}
function update_user_meta($id,$key,$value){global $scopes;$scopes[$id]=$value;return true;}
function check($yes,$message){if(!$yes)throw new RuntimeException($message);}
require __DIR__.'/../modulo-iscrizioni/includes/class-mi-event-deletion.php';
$wpdb=new DeletionDatabase();
if (($argv[1]??'')==='worker') { $result=MI_Event_Deletion::enter(42,true); check(is_wp_error($result)&&$result->code==='mi_event_busy','Concurrent request entered leased event'); echo 'Concurrent lease blocked'; exit; }
$wpdb->query('CREATE DATABASE IF NOT EXISTS mi_deletion_test');$wpdb->db->select_db('mi_deletion_test');
$allowed=true;$options=['mi_modalita_spedizione_email'=>'PROVA','mi_destinatario_prova_email'=>'test@example.invalid'];$meta=[];$scopes=[7=>[42,43]];$posts=[];
foreach([42,43]as$id)$posts[$id]=(object)['ID'=>$id,'post_type'=>'mi_event','post_status'=>'draft','post_title'=>'Evento '.$id,'post_modified_gmt'=>'2026-09-09 00:00:00'];
$schema=file_get_contents(__DIR__.'/../modulo-iscrizioni/includes/class-mi-activator.php');
foreach(['registrations'=>'registrations','cancellation_tokens'=>'cancellation_tokens','items'=>'registration_items','participants'=>'participants','counters'=>'event_counters','ticket_counters'=>'ticket_counters','event_revisions'=>'event_revisions','registration_events'=>'registration_events','outbox'=>'email_outbox','payments'=>'payments','rooms'=>'rooms','management_state'=>'management_state','management_requests'=>'management_requests']as$var=>$name){
 preg_match('/CREATE TABLE \{\$'.$var.'\} \((.*?)\) ENGINE=InnoDB/s',$schema,$m);check(!empty($m),'Schema missing '.$name);
 $wpdb->query('DROP TABLE IF EXISTS wp_mi_'.$name);check(false!==$wpdb->query('CREATE TABLE wp_mi_'.$name.' ('.$m[1].') ENGINE=InnoDB'),$wpdb->last_error);
}
$wpdb->query('DROP TABLE IF EXISTS wp_mi_booking_codes');$wpdb->query('CREATE TABLE wp_mi_booking_codes(event_id BIGINT PRIMARY KEY,prefix VARCHAR(16),sequence BIGINT) ENGINE=InnoDB');
$wpdb->query('DROP TABLE IF EXISTS wp_mi_travel');$wpdb->query("CREATE TABLE wp_mi_travel (participant_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,registration_id BIGINT UNSIGNED NOT NULL,event_id BIGINT UNSIGNED NOT NULL,mode VARCHAR(16) NOT NULL,seats SMALLINT UNSIGNED NOT NULL DEFAULT 0,price_cents INT UNSIGNED NOT NULL DEFAULT 0,origin VARCHAR(180) NOT NULL DEFAULT '',departure_at DATETIME NULL,required_ride TINYINT(1) NOT NULL DEFAULT 0,state VARCHAR(24) NOT NULL DEFAULT 'NONE',driver_id BIGINT UNSIGNED NULL,offer_expires_at DATETIME NULL,decision_deadline_at DATETIME NULL,access_token CHAR(64) NULL,legacy_token_allowed TINYINT UNSIGNED NOT NULL DEFAULT 1,created_at DATETIME NOT NULL,KEY registration_id (registration_id),KEY event_queue (event_id,state,created_at),KEY driver_seats (driver_id,state,offer_expires_at)) ENGINE=InnoDB");
foreach([42,43]as$id){
 $status=42===$id?'TRAVEL_PENDING':'CONFIRMED';
 check(false!==$wpdb->query("INSERT INTO wp_mi_registrations (id,order_code,event_id,status,buyer_first_name,buyer_last_name,buyer_email,buyer_phone,total_qty,total_cents,initial_due_cents,idempotency_key,created_at,snapshot_json) VALUES ($id,'TEST$id',$id,'$status','Test','Locale','person@example.invalid','',1,100,100,'key$id',NOW(),'{}')"),$wpdb->last_error);
 $wpdb->query("INSERT INTO wp_mi_participants (id,registration_id,first_name,last_name,extra_json) VALUES ($id,$id,'Test','Persona','{}')");
 $wpdb->query("INSERT INTO wp_mi_travel (participant_id,registration_id,event_id,mode,created_at) VALUES ($id,$id,$id,'OWN',NOW())");
 $wpdb->query("INSERT INTO wp_mi_payments (id,registration_id,effective_at,amount_cents,payment_source,created_at) VALUES ($id,$id,NOW(),100,'CASH',NOW())");
 $wpdb->query("INSERT INTO wp_mi_rooms VALUES ($id,'A','Camera',2)");
 $wpdb->query("INSERT INTO wp_mi_email_outbox (registration_id,recipient,template_type,payload_json,status,created_at) VALUES (0,'test@example.invalid','EVENT_MANAGER_READY','{\"event_id\":$id}','PREVIEW',NOW())");
}
$deliveryDb=new mysqli('127.0.0.1','root','local-ledger-test-only','mi_deletion_test',(int)(getenv('MI_TEST_DB_PORT')?:33317));
$deliveryName='mi_delivery_'.md5($wpdb->prefix.':42');
$deliveryResult=$deliveryDb->query("SELECT GET_LOCK('".$deliveryDb->real_escape_string($deliveryName)."',0)");
check($deliveryResult&&(int)$deliveryResult->fetch_row()[0]===1,'Cannot hold synthetic delivery lock');
check(is_wp_error(MI_Event_Deletion::enter(42)),'Normal event mutation must wait for mass delivery');
check(!is_wp_error(MI_Event_Deletion::enter(42,false,false,true)),'Payment-safe event lease must not be blocked by mass delivery');
MI_Event_Deletion::release(42);
$deliveryDb->query("SELECT RELEASE_LOCK('".$deliveryDb->real_escape_string($deliveryName)."')");$deliveryDb->close();
$wpdb->query("INSERT INTO wp_mi_cancellation_tokens (participant_id,token_hash,created_at) VALUES (42,REPEAT(CHAR(97),64),NOW()),(43,REPEAT(CHAR(98),64),NOW())");
$meta[42]['_mi_public_slug']='bozza42';$options['mi_public_slug_bozza42']=42;
$request='12345678-1234-4234-8234-123456789abc';$preview=MI_Event_Deletion::preview(42);
$wpdb->query('ALTER TABLE wp_mi_registrations ADD COLUMN background_tick INT NOT NULL DEFAULT 0');
$wpdb->query('UPDATE wp_mi_registrations SET background_tick=1 WHERE event_id=42');
check(MI_Event_Deletion::preview(42)['fingerprint']===$preview['fingerprint'],'Campo tecnico aggiunto invalida conferma');
$wpdb->query("UPDATE wp_mi_registrations SET workspace_status='SYNCED',workspace_attempts=3,workspace_synced_at=UTC_TIMESTAMP() WHERE event_id=42");
check(MI_Event_Deletion::preview(42)['fingerprint']===$preview['fingerprint'],'Cron invalida conferma eliminazione');
$wpdb->query("UPDATE wp_mi_registrations SET buyer_email='changed@example.invalid' WHERE event_id=42");
check(MI_Event_Deletion::preview(42)['fingerprint']!==$preview['fingerprint'],'Modifica contatto ignorata');
$wpdb->query("UPDATE wp_mi_registrations SET buyer_email='person@example.invalid' WHERE event_id=42");$preview=MI_Event_Deletion::preview(42);
$allowed=false;check(is_wp_error(MI_Event_Deletion::begin(42,$preview['fingerprint'],$request,'trash','Evento 42',true)),'Permissions bypassed');$allowed=true;
$wpdb->query('UPDATE wp_mi_payments SET amount_cents=200 WHERE id=42');
check(is_wp_error(MI_Event_Deletion::begin(42,$preview['fingerprint'],$request,'trash','Evento 42',true)),'Stale preview accepted');
$posts[42]->post_title='Evento A &amp; B all&#8217;Abbazia';
$preview=MI_Event_Deletion::preview(42);
check(is_wp_error(MI_Event_Deletion::begin(42,$preview['fingerprint'],$request,'trash','Wrong title',true)),'Wrong title accepted');
check(!is_wp_error(MI_Event_Deletion::begin(42,$preview['fingerprint'],$request,'trash','Evento A & B all’Abbazia',true)),'Cannot confirm decoded title');
check(is_wp_error(MI_Event_Deletion::enter(42)),'Writes allowed after deletion began');
$worker_command=[PHP_BINARY];
if(PHP_OS_FAMILY==='Windows')$worker_command=array_merge($worker_command,['-n','-d','extension_dir='.dirname(PHP_BINARY).'/ext','-d','extension=mysqli']);
$worker_command=array_merge($worker_command,[__FILE__,'worker']);
$pipes=[];$proc=proc_open($worker_command,[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);fclose($pipes[0]);$out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);check(proc_close($proc)===0&&str_contains($out,'blocked'),'Concurrent worker: '.$out.$err);
check(is_wp_error(MI_Event_Deletion::advance(42)),'Offline Google accepted');
check((int)$wpdb->get_var('SELECT COUNT(*) FROM wp_mi_registrations')===2,'SQL removed before Google');
MI_Workspace_Client::$fail=false;$wpdb->fail='DELETE c FROM wp_mi_payments';
check(is_wp_error(MI_Event_Deletion::advance(42)),'SQL failure hidden');
check((int)$wpdb->get_var('SELECT COUNT(*) FROM wp_mi_participants')===2,'SQL rollback failed');
$fail_delete=true;
check(is_wp_error(MI_Event_Deletion::advance(42)) && get_option('mi_public_slug_bozza42')===42 && isset($posts[42]),'Indirizzo rilasciato prima della cancellazione');
$fail_delete=false;$fail_slug=true;
check(is_wp_error(MI_Event_Deletion::advance(42)) && !isset($posts[42]) && get_option('mi_public_slug_bozza42')===42,'Errore di rilascio non recuperabile');
$fail_slug=false;
$calls=MI_Workspace_Client::$calls;
$result=MI_Event_Deletion::advance(42);check(!is_wp_error($result)&&$result['stage']==='done','Retry did not finish');
check(!get_option('mi_public_slug_bozza42') && !isset($result['draft_slug']),'Indirizzo bozza non liberato');
check(MI_Workspace_Client::$calls===$calls,'Repeated successful Google phase');
foreach(['registrations','participants','payments','rooms','travel','cancellation_tokens']as$table)check((int)$wpdb->get_var('SELECT COUNT(*) FROM wp_mi_'.$table)===1,'Wrong cleanup '.$table);
$notice=$wpdb->get_row("SELECT * FROM wp_mi_email_outbox WHERE template_type='EVENT_DELETED_NOTICE'",ARRAY_A);
check($notice&&$notice['status']==='TEST_PENDING'&&(int)$notice['registration_id']===0,'Avviso eliminato o modalità errata');
check(str_contains($notice['payload_json'],'office@example.invalid'),'Contatto assente');
$segreteria=$wpdb->get_row("SELECT * FROM wp_mi_email_outbox WHERE template_type='EVENT_DELETED_SECRETARIAT'",ARRAY_A);
check($segreteria&&$segreteria['status']==='TEST_PENDING'&&(int)$segreteria['registration_id']===0,'Avviso segreteria assente o modalità errata');
check(str_contains($segreteria['payload_json'],'comunicazione interna automatica'),'Testo avviso segreteria assente');
check((int)$wpdb->get_var('SELECT COUNT(*) FROM wp_mi_email_outbox')===3,'Duplicati o comunicazioni estranee cancellate');
check(!isset($posts[42])&&isset($posts[43]),'Wrong post removed');check($scopes[7]===[43],'Operator scope incorrect');
check(MI_Event_Deletion::advance(42)['stage']==='done','Retry not idempotent');
check(is_wp_error(MI_Event_Deletion::enter(42)),'Deleted event accepts delayed write');
echo "Eliminazione InnoDB: permessi, riepilogo obsoleto, titolo, blocco scritture, Google offline, rollback SQL, ripresa, isolamento e retry verificati.\n";

foreach ([44=>'publish',45=>'draft',46=>'draft',47=>'draft'] as $eid=>$status) {
 $posts[$eid]=(object)['ID'=>$eid,'post_type'=>'mi_event','post_status'=>$status,'post_title'=>'Bozza','post_modified_gmt'=>'2026-09-09 00:00:00'];
 $meta[$eid]['_mi_public_slug']='prova'.$eid;
 if($eid===45)$meta[$eid]['_mi_published_revision_id']=99;
 $options['mi_public_slug_prova'.$eid]=$eid;
 $preview=MI_Event_Deletion::preview($eid);
 $job=MI_Event_Deletion::begin($eid,$preview['fingerprint'],$request,'keep','Bozza',true);
 check(!is_wp_error($job),'Avvio eliminazione di prova');
 if($eid===46)$options['mi_public_slug_prova46']=43;
 $done=MI_Event_Deletion::advance($eid);
 check(!is_wp_error($done) && $done['stage']==='done','Eliminazione di prova interrotta');
 $expected=match($eid){46=>43,47=>false,default=>$eid};
 check(get_option('mi_public_slug_prova'.$eid)===$expected,'Rilascio non corretto '.$eid);
}
echo "PASS indirizzi bozza, pubblicati e cambio proprietario.\n";

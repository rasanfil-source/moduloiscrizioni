<?php
if (($argv[1]??'')!=='dispatch') return;
ob_start(); require __DIR__.'/email-queue-fairness.php'; ob_end_clean();
require __DIR__.'/../modulo-iscrizioni/includes/class-mi-travel.php';
function get_post_meta($id,$key,$single=true){return '';}
function get_post_status($id){return 'publish';}
function wp_timezone(){return new DateTimeZone('Europe/Rome');}
function wp_json_encode($value,$flags=0){return json_encode($value,$flags);}
class FamilyQueueDatabase extends AuditQueueDatabase {
    public $people;
    function get_results($sql,$format) {
        return str_contains($sql,'FROM wp_mi_travel t') ? $this->people : parent::get_results($sql,$format);
    }
}
[$snapshot,$people]=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);
seed_queue(0,1);
$rows=$wpdb->rows;
$wpdb=new FamilyQueueDatabase();
$wpdb->rows=$rows;
$wpdb->people=[['participant_id'=>11,'registration_id'=>7,'mode'=>'DRIVER','booking_status'=>'CONFIRMED','person_status'=>'ACTIVE','seats'=>2,'departure_at'=>gmdate('Y-m-d H:i:s',time()+172800)]];
foreach($people as $person) $wpdb->people[]=$person+['booking_status'=>'CONFIRMED','person_status'=>'ACTIVE'];
$wpdb->rows[1]=array_replace($rows[1],['template_type'=>'TRAVEL_UPDATE','registration_id'=>9,'recipient'=>'maria@example.invalid','payload_json'=>json_encode(['event_id'=>43,'email_preview'=>$snapshot])]);
$GLOBALS['auditHtmlRenderer']=static function($snapshot){
    $args=json_encode($snapshot,JSON_THROW_ON_ERROR);
    $options=php_ini_loaded_file()?['-c',php_ini_loaded_file()]:['-d','extension_dir='.ini_get('extension_dir'),'-d','extension=mbstring'];
    $process=proc_open([PHP_BINARY,...$options,__DIR__.'/travel-family-queue.php','render'],[['pipe','r'],['pipe','w'],['pipe','w']],$pipes);
    fwrite($pipes[0],$args);fclose($pipes[0]);
    $result=stream_get_contents($pipes[1]);fclose($pipes[1]);
    $errors=stream_get_contents($pipes[2]);fclose($pipes[2]);
    if(proc_close($process)!==0)throw new RuntimeException($errors);
    $result=explode("\nRENDERED\n",$result);
    $GLOBALS['familyRendered']=json_decode(end($result),true,512,JSON_THROW_ON_ERROR);
    return $GLOBALS['familyRendered']['html'];
};
$GLOBALS['auditTextRenderer']=static function($snapshot){if(!isset($GLOBALS['familyRendered']))($GLOBALS['auditHtmlRenderer'])($snapshot);return $GLOBALS['familyRendered']['testo'];};
MI_Workspace_Client::$messages=[];
$expires=strtotime($people[0]['offer_expires_at'].' UTC');
while(time()<=$expires)usleep(100000);
MI_Spedizione_Email::spedisci_coda();
if (!MI_Workspace_Client::$messages) throw new RuntimeException(json_encode([$wpdb->rows[1]['status'],$wpdb->rows[1]['last_error']??'']));
echo json_encode(MI_Workspace_Client::$messages,JSON_THROW_ON_ERROR);

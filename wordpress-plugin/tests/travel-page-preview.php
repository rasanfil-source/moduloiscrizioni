<?php
define('DAY_IN_SECONDS',86400);define('HOUR_IN_SECONDS',3600);define('ABSPATH',__DIR__);define('ARRAY_A','ARRAY_A');
function absint($v){return abs((int)$v);}function sanitize_text_field($v){return $v;}function wp_unslash($v){return $v;}
function is_email($value){return filter_var($value,FILTER_VALIDATE_EMAIL);}
function sanitize_email($value){return filter_var($value,FILTER_SANITIZE_EMAIL);}
require __DIR__.'/../modulo-iscrizioni/includes/class-mi-field-schema.php';
function is_wp_error($v){return false;}function get_transient($v){return true;}
function esc_html($v){return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}function esc_attr($v){return esc_html($v);}function esc_url($v){return esc_html($v);}
function get_the_title($id){return 'Gita al Greccio';}function wp_timezone(){return new DateTimeZone('Europe/Rome');}function wp_date($format,$time,$zone){return str_replace('December','dicembre',(new DateTimeImmutable('@'.$time))->setTimezone($zone)->format($format));}
function get_post_meta($id,$key,$single){return match($key){
    '_mi_event_starts_at'=>getenv('MI_TRAVEL_PREVIEW_CASE')==='pause'?wp_date('Y-m-d\TH:i',time()+76*3600,wp_timezone()):'',
    '_mi_travel'=>['enabled'=>true,'instructions'=>'Ritrovo nel piazzale della parrocchia.','price_mode'=>'DRIVER','deadline'=>getenv('MI_TRAVEL_PREVIEW_CASE')==='pause'?wp_date('Y-m-d\TH:i',time()+20*3600,wp_timezone()):(getenv('MI_TRAVEL_PREVIEW_CASE')==='late'?'2020-12-20T12:00':'2030-12-20T12:00')],
    '_mi_pricing_mode'=>getenv('MI_TRAVEL_PREVIEW_PRICING')?:'ZERO',
    '_mi_economic_mode'=>getenv('MI_TRAVEL_PREVIEW_ECONOMIC')?:'REGISTRATION_ONLY',
    default=>'',
};}
function wp_nonce_field($key){echo '<input type="hidden" name="_wpnonce" value="synthetic">';}
function wp_die($message,...$args){throw new RuntimeException($message);}
function nocache_headers(){}
function wp_json_encode($value){return json_encode($value);}
class MI_Portal_Management{static function allowed(){return true;}}
class MI_Access{static function can_access_event($id){return true;}}
class MI_Portal{static function balance_url(...$args){return 'https://example.invalid/saldo';}}
require __DIR__.'/../modulo-iscrizioni/includes/class-mi-travel.php';
$base=['participant_id'=>1,'registration_id'=>1,'event_id'=>42,'driver_id'=>null,'companion_of'=>null,'mode'=>'DRIVER','state'=>'NONE','seats'=>3,'origin'=>'Roma, piazzale Sant’Eugenio','departure_at'=>'2030-12-21 07:00:00','price_cents'=>1200,'person_status'=>'ACTIVE','booking_status'=>'CONFIRMED','capacity_released_at'=>null,'first_name'=>'Raimondo','last_name'=>'Esempio','buyer_email'=>'referente@example.invalid','buyer_phone'=>'3331234567','offer_expires_at'=>null,'decision_deadline_at'=>null,'required_ride'=>0,'order_code'=>'TEST'];
$base['booking_total_cents'] = (int) getenv('MI_TRAVEL_PREVIEW_TOTAL_CENTS');
$base['booking_quantity'] = 2;
$fixtures=[$base,array_replace($base,['participant_id'=>2,'mode'=>'NEED','state'=>'ASSIGNED','driver_id'=>1,'first_name'=>'Anna']),array_replace($base,['participant_id'=>3,'mode'=>'NEED','state'=>'OFFERED','driver_id'=>1,'first_name'=>'Bruno','offer_expires_at'=>'2030-12-19 12:00:00']),array_replace($base,['participant_id'=>4,'mode'=>'OWN','companion_of'=>1,'first_name'=>'Carla']),array_replace($base,['participant_id'=>5,'mode'=>'NEED','state'=>'ASSIGNED','driver_id'=>1,'first_name'=>'Annullato','person_status'=>'CANCELLED'])];
$wpdb=new class {public $prefix='wp_',$last_error='';function prepare($q,...$args){return $q;}function get_var($q){return 42;}function get_col($q){return [json_encode(['participant_id'=>3,'reason'=>'DRIVER_UNAVAILABLE','previous_state'=>getenv('MI_TRAVEL_PREVIEW_CASE')==='loss-assigned'?'ASSIGNED':'OFFERED','decision_deadline_at'=>$GLOBALS['fixtures'][2]['decision_deadline_at']])];}function get_results(...$args){return $GLOBALS['fixtures'];}function get_row(...$args){return ['access_token'=>str_repeat('a',64)];}};
$crews=MI_Travel::management_crews(42);
if(count($crews)!==1||$crews[0]['booking_quantity']!==2||$crews[0]['assigned']!==1||$crews[0]['reserved']!==1||$crews[0]['available']!==1||count($crews[0]['members'])!==3)throw new RuntimeException('Crew counts or membership incorrect');
$originalFixtures=$fixtures;
foreach ([['Ada',1,'ACTIVE'],['Luca',0,'ACTIVE'],['Eva',1,'CANCELLED']] as $index=>[$name,$required,$status]) {
    $fixtures[]=array_replace($base,['participant_id'=>6+$index,'mode'=>'NEED','state'=>'WAITING','first_name'=>$name,'required_ride'=>$required,'person_status'=>$status,'booking_status'=>$required?'TRAVEL_PENDING':'CONFIRMED']);
}
$groups=array_slice(MI_Travel::management_crews(42),1);
if ($groups!==[['waiting'=>['Ada Esempio'],'required'=>true],['waiting'=>['Luca Esempio'],'required'=>false]]) throw new RuntimeException('Richieste di passaggio in attesa errate');
$fixtures=$originalFixtures;
if (getenv('MI_TRAVEL_PREVIEW_UNCOMMITTED')) $fixtures = [$base, $fixtures[3]];
if (getenv('MI_TRAVEL_PREVIEW_PROPOSAL_ONLY')) unset($fixtures[1]);
if (getenv('MI_TRAVEL_PREVIEW_EXTERNAL')) {
    foreach ($fixtures as &$fixture) {
        if ($fixture['mode'] === 'NEED') $fixture['registration_id'] = 2;
    }
    unset($fixture);
}
$case=getenv('MI_TRAVEL_PREVIEW_CASE');
if ($case) {
    if ($case==='late') $fixtures[2]['booking_status']='TRAVEL_PENDING';
    $fixtures[2]['required_ride']=$case==='optional'?0:1;
    if ($case==='pause' || str_starts_with($case,'loss-')) {
        $fixtures[2]['state']='WAITING';
        $fixtures[2]['driver_id']=null;
        $fixtures[2]['decision_deadline_at']=$case==='pause'?null:gmdate('Y-m-d H:i:s',time()+3600);
    }
}
$_GET=['mi_travel'=>$case?3:1,'travel_token'=>str_repeat('a',64)];$_SERVER['REQUEST_METHOD']='GET';
ob_start(static function ($html) {
    if (!str_contains($html,'</main></body></html>') || (!getenv('MI_TRAVEL_PREVIEW_CASE') && !str_contains($html,'referente@example.invalid'))) throw new RuntimeException('Anteprima conducente incompleta');
    $case=getenv('MI_TRAVEL_PREVIEW_CASE');
    $expected=match($case) {
        'late'=>['Se rifiuta o non risponde entro la scadenza','decline_confirmed','referente@example.invalid'],
        'pause'=>['La lista riaprirà dal <strong>','La richiesta resta in lista.'],
        'required'=>['<strong>Può accettare o rifiutare il passaggio entro il','partecipazione all’evento sarà annullata'],
        'optional'=>['<strong>Può accettare o rifiutare il passaggio entro il','iscrizione all’evento resta attiva'],
        'loss-assigned'=>['Il passaggio che lei aveva accettato non è più disponibile','Confermo che arriverò con mezzi propri'],
        'loss-offered'=>['Il passaggio che le avevamo proposto non è più disponibile','Confermo che arriverò con mezzi propri'],
        default=>[],
    };
    foreach ($expected as $phrase) if (!str_contains($html,$phrase)) throw new RuntimeException("Anteprima $case incompleta: $phrase");
    return $html;
});
MI_Travel::route();

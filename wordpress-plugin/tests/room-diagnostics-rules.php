<?php
// Test isolato con il calcolo del fabbisogno del plugin.
if ( PHP_SAPI !== 'cli' || defined( 'ABSPATH' ) ) exit( 1 );
chdir( dirname( __DIR__ ) . '/modulo-iscrizioni' );
define( 'ABSPATH', getcwd() );
function sanitize_key( $s ) { return strtolower( $s ); }
function wp_date( $fmt, $ts ) { return gmdate( $fmt, $ts ); }
class WP_Error { public function __construct( ...$args ) {} }
function is_wp_error( $v ) { return $v instanceof WP_Error; }
require 'includes/class-mi-room-availability.php';
require 'includes/class-mi-room-diagnostics.php';
$test = new ReflectionMethod( MI_Room_Diagnostics::class, 'analyse' );
$now = strtotime( '2026-12-22 12:00:00 UTC' );
$s = array(
    'config' => array( 'enforced'=>true, 'quantities'=>array( 'SINGOLA'=>300 ) ),
    'committed_by_option'=>array( 'alloggio-singola'=>300 ),
    'double_configs'=>array(), 'occupied_rooms'=>array( 'SINGOLA'=>300,'DS'=>0,'DM'=>0,'TRIPLA'=>0 ),
    'partial_slots'=>array( 'ds_1'=>0,'t_free_1'=>0,'t_free_2'=>0 ),
    'unassigned_groups'=>array_fill_keys( array('singola','dm_rooms','ds_pairs','ds_singles','t_trios','t_pairs','t_singles'),0 ),
);
$rooms = $rows = array();
foreach ( range(1,300) as $i ) {
    $rooms[]=array('code'=>'S'.$i,'capacity'=>1);
    $rows[]=array('id'=>$i,'rid'=>$i,'order_code'=>'R'.$i,'booking'=>'CONFIRMED','status'=>'ACTIVE','room_code'=>'S'.$i,
        'capacity_released_at'=>null,'first_name'=>'Nome','last_name'=>'Prova','waitlist_partial_type'=>null,'expires_at'=>null,
        'workspace_last_error'=>'','options_json'=>'[{"code":"alloggio-singola","quantity":1}]');
}
$run=static function($pay=true) use($test,&$s,&$rooms,&$rows,$now){return $test->invoke(null,$s,$rooms,$rows,$pay,$now,30);};
function check_room($ok,$msg){if(!$ok)throw new RuntimeException($msg);echo "OK $msg\n";}
check_room(!$run()['alerts']&&!$run()['people'],'300 su 300 regolari');
$rows[]=array_replace($rows[0],['id'=>301,'rid'=>301,'order_code'=>'R301','room_code'=>'']);
$s['committed_by_option']['alloggio-singola']=301;
$s['unassigned_groups']['singola']=1;
$r=$run();
check_room(count($r['alerts'])===1 && $r['alerts'][0]['level']==='critical' && count($r['people'])===301 && isset($r['people'][300]['issues']['unassigned']),'C29 senza doppia assegnazione');
$rows[300]['room_code']='S1';
$s['unassigned_groups']['singola']=0;
$r=$run();
check_room(count($r['alerts'])===2 && isset($r['people'][0]['issues']['capacity'],$r['people'][300]['issues']['capacity']),'S1 oltre capienza');
array_pop($rows);
$s['committed_by_option']['alloggio-singola']=300;
$rows[0]['booking']='PENDING_PAYMENT';
$rows[0]['expires_at']='2026-12-22 11:30:01';
check_room(!$run()['people'],'prima della soglia');
$rows[0]['expires_at']='2026-12-22 11:30:00';
check_room(isset($run()['people'][0]['issues']['pending']),'soglia inclusa');
check_room(!$run(false)['people'],'nessun allarme economico senza permesso');
$rows[0]['expires_at']=null;
$rows[0]['workspace_last_error']='payment_expiry_review_required';
check_room(isset($run()['people'][0]['issues']['pending']),'revisione esplicita senza data');
$rows[0]['room_code']='S404';
check_room(isset($run()['people'][0]['issues']['unknown']),'codice assente');
$rows[0]['room_code']='D1';
check_room((bool)array_filter($run()['people'],static function($p){return isset($p['issues']['mismatch']);}),'gruppo non corrispondente');
$rows[0]['room_code']='';
$s['config']['enforced']=false;
$rows[0]['expires_at']='2026-12-22 11:00:00';
$r=$run(false)['people'][0];
check_room($r['level']==='info' && !$r['deadline'] && !isset($r['issues']['pending']),'assegnazione ordinaria e data protetta');
array_unshift($rows,array_replace($rows[0],['id'=>0,'status'=>'CANCELLED']));
check_room($run()['people'][0]['number']===2,'scheda della seconda persona');
$rows[1]['booking']='WAITLIST_OFFERED';
$rows[1]['waitlist_partial_type']='ordinaria';
check_room(!$run()['people'],'nessuna doppia attribuzione delle offerte parziali');

// D04: una doppia e una tripla regolarmente occupate.
$base = ['rid'=>1,'order_code'=>'R1','booking'=>'CONFIRMED','status'=>'ACTIVE','room_code'=>'',
 'capacity_released_at'=>null,'first_name'=>'Nome','last_name'=>'Prova','waitlist_partial_type'=>null,
 'expires_at'=>null,'workspace_last_error'=>'','options_json'=>'[]'];
$s = ['config'=>['enforced'=>true,'quantities'=>['SINGOLA'=>0,'DOPPIA'=>1,'TRIPLA'=>1,'MULTIPLA_BEDS'=>0]],
 'committed_by_option'=>['alloggio-doppia-separati'=>2,'alloggio-tripla'=>3],
 'double_configs'=>['D1'=>'DS'],'occupied_rooms'=>['SINGOLA'=>0,'DS'=>1,'DM'=>0,'TRIPLA'=>1],
 'partial_slots'=>['ds_1'=>0,'t_free_1'=>0,'t_free_2'=>0],
 'unassigned_groups'=>array_fill_keys(['singola','dm_rooms','ds_pairs','ds_singles','t_trios','t_pairs','t_singles'],0)];
$rooms=[['code'=>'D1','capacity'=>2],['code'=>'T1','capacity'=>3]];
$rows=[];
for($i=1;$i<=5;$i++){
 $rows[]=array_replace($base,['id'=>$i,'rid'=>$i,'order_code'=>'R'.$i,'room_code'=>$i<=2?'D1':'T1',
 'options_json'=>json_encode([['code'=>$i<=2?'alloggio-doppia-separati':'alloggio-tripla','quantity'=>1]])]);
}
check_room(!$run()['alerts']&&!$run()['people'],'D04 doppia e tripla regolari');
// D05: disponibilità residua ed esaurita per una richiesta senza numero.
$s['config']['quantities']['SINGOLA']=2;
$s['committed_by_option']['alloggio-singola']=1;
$rooms[]=['code'=>'S1','capacity'=>1];$rooms[]=['code'=>'S2','capacity'=>1];
$rows[] = array_replace($base,['id'=>6,'rid'=>6,'order_code'=>'R6','options_json'=>'[{"code":"alloggio-singola","quantity":1}]']);
$s['unassigned_groups']['singola']=1;
check_room($run()['people'][0]['level']==='info','D05 disponibilità residua');
$s['config']['quantities']['SINGOLA']=1;$s['occupied_rooms']['SINGOLA']=1;
check_room($run()['people'][0]['level']==='check','D05 disponibilità esaurita');
$rows[5]['room_code']='X9';
check_room(isset($run()['people'][0]['issues']['unknown']),'D08 codice non inventariato');
$rows[5]['room_code']='T1';
check_room((bool)array_filter($run()['people'],static function($p){return isset($p['issues']['mismatch']);}),'D08 tipo incompatibile');
check_room((bool)array_filter($run()['alerts'],static function($a){return $a['level']==='check';}),'D08 quantità fisica diversa');

// D06: la conferma rimuove l'avviso senza liberare la sistemazione.
$s['config']['quantities']['SINGOLA']=2;$s['occupied_rooms']['SINGOLA']=0;
$rows[5]['room_code']='';$rows[5]['booking']='PENDING_PAYMENT';
$rows[5]['expires_at']='2026-12-22 11:30:00';
check_room((bool)array_filter($run()['people'],static function($p){return isset($p['issues']['pending']);}),'D06 termine superato');
$rows[5]['booking']='CONFIRMED';
check_room(!(bool)array_filter($run()['people'],static function($p){return isset($p['issues']['pending']);}),'D06 conferma rimuove avviso');

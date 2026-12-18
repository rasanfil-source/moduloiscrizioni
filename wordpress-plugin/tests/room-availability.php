<?php
define('ABSPATH', __DIR__);
class WP_Error {
    public $code;
    public function __construct($code) { $this->code=$code; }
}
require __DIR__.'/../modulo-iscrizioni/includes/class-mi-room-availability.php';
function rooms_assert($ok,$label){
    if(!$ok) throw new RuntimeException($label);
    echo "PASS $label\n";
}
$dm='alloggio-doppia-matrimoniale';
$ds='alloggio-doppia-separati';
$t='alloggio-tripla';
$s=[
    'config'=>['enforced'=>true,'quantities'=>['DOPPIA'=>3,'TRIPLA'=>2]],
    'occupied_rooms'=>['SINGOLA'=>0,'DM'=>1,'DS'=>2,'TRIPLA'=>2],
    'partial_slots'=>['ds_1'=>2,'t_free_1'=>2,'t_free_2'=>0],
    'unassigned_groups'=>array_fill_keys(['singola','dm_rooms','ds_pairs','ds_singles','t_trios','t_pairs','t_singles'],0),
    'committed_by_option'=>[]
];
function fits($s,$options){return true===MI_Room_Availability::validate_request($s,$options);}
rooms_assert(!fits($s,[$dm,$dm])&&!fits($s,[$ds,$ds])&&fits($s,[$ds]),'doppie con letti sparsi');
rooms_assert(!fits($s,[$t,$t]),'triple con letti sparsi');
$s['partial_slots']['t_free_2']=1;
rooms_assert(fits($s,[$t,$t]),'tripla 1+2');
$s['occupied_rooms']['DM']=$s['occupied_rooms']['DS']=$s['partial_slots']['ds_1']=0;
rooms_assert(fits($s,array_fill(0,4,$dm))&&!fits($s,[$dm]),'matrimoniali a coppie');
rooms_assert(MI_Room_Availability::required_by_group($s,array_merge(array_fill(0,9,$dm),array_fill(0,11,$ds)))['DOPPIA']===11,'storico 9+11');
$s['config']=['enforced'=>false,'deferred'=>true];
rooms_assert(!fits($s,[$dm])&&fits($s,[$dm,$dm]),'preferenze differite');
rooms_assert(MI_Room_Availability::sanitize_quantities(['SINGOLA'=>'0','DOPPIA'=>'','TRIPLA'=>'-1','MULTIPLA_BEDS'=>'1.5'])===['SINGOLA'=>0],'zero e valori non validi');

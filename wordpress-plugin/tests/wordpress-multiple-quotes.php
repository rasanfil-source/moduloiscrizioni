<?php
// Test di integrazione distruttibile, solo nel database WordPress locale dedicato.
if (PHP_SAPI !== 'cli' || empty($argv[1])) exit(1);
$_SERVER['HTTP_HOST']='127.0.0.1:33837';
$_SERVER['REQUEST_URI']='/';
$_SERVER['REMOTE_ADDR']='127.0.0.1';
$_SERVER['HTTPS']='on';
require $argv[1].'/wp-load.php';
if (wp_get_environment_type() !== 'local' || DB_NAME !== 'mi_preview136' || DB_HOST !== '127.0.0.1:33536'
    || !DISABLE_WP_CRON || !WP_HTTP_BLOCK_EXTERNAL || !has_filter('pre_wp_mail') || !has_filter('pre_http_request')) {
    throw new RuntimeException('Usare il database di prova isolato');
}
wp_set_current_user(1);
function checked_result($result){
    if(is_wp_error($result)) throw new RuntimeException($result->get_error_code().' '.$result->get_error_message());
    return $result;
}
function same_quote($actual,$expected,$label){
    if($actual!==$expected) throw new RuntimeException($label.' ricevuto '.json_encode($actual).' atteso '.json_encode($expected));
}
function create_fixture($mode,$base){
    $group=get_posts(['post_type'=>'mi_activity','numberposts'=>1])[0];
    $event=checked_result(wp_insert_post(['post_type'=>'mi_event','post_title'=>'Test multiplo '.wp_generate_uuid4(),'post_status'=>'draft'],true));
    $options=[];
    foreach(['alloggio-singola'=>8000,'alloggio-doppia-separati'=>5000,'alloggio-tripla'=>2000,
             'pullman-roma'=>1500,'colazione'=>500,'pranzo'=>1000,'comune'=>1000] as $code=>$price){
        $options[]=['code'=>$code,'name'=>$code,'scope'=>$code==='comune'?'ORDER':'TICKET','price_cents'=>$price,'max_quantity'=>1];
    }
    $date=fn($days)=>wp_date('Y-m-d\TH:i',time()+$days*DAY_IN_SECONDS);
    $meta=['activity_id'=>$group->ID,'pricing_mode'=>'CALCULATED','capacity'=>20,
        'ticket_types'=>[['code'=>'standard','name'=>'Quota','price_cents'=>$base,'max_per_order'=>6,'capacity'=>20]],
        'participant_extra_scope'=>'ALL','options'=>$options,'economic_mode'=>'DEPOSIT_BALANCE',
        'deposit_mode'=>$mode,'deposit_percentage'=>30,'deposit_fixed_cents'=>7500,'payment_methods'=>['CASH'],
        'event_starts_at'=>$date(40),'registration_closes_at'=>$date(10),'deposit_deadline_at'=>$date(15),'balance_deadline_at'=>$date(30)];
    foreach($meta as $key=>$value) update_post_meta($event,'_mi_'.$key,$value);
    wp_publish_post($event);
    checked_result(MI_Registration_Service::ensure_published_revision($event,true));
    MI_Event_Deletion::release($event);
    return $event;
}
function record_payment($id,$ids,$amount,$stage){
    $result=checked_result(MI_Payment_Ledger::save($id,['tipo'=>'INCASSO','metodo'=>'CONTANTE','data'=>wp_date('Y-m-d'),
        'importo'=>number_format($amount/100,2,',',''),'request_id'=>'wp_1_'.wp_generate_uuid4(),
        'participant_ids'=>json_encode($ids),'rata'=>$stage]));
    same_quote($result['saved'],true,$result['message']);
}
function verify_positions($event,$id,$quotes,$deposits,$paid){
    $summary=checked_result(MI_Payment_Ledger::detail($id))['saldo'];
    $tot=array_sum($quotes); $dep=array_sum($deposits); $net=array_sum($paid);
    same_quote([$summary['totale'],$summary['deposit_due'],$summary['versato'],$summary['residuo']],[$tot,$dep,$net,$tot-$net],'Riepilogo');
    $individual=$summary['individual'];
    same_quote($individual['ready'],true,$individual['message']);
    $ids=[]; $public=[]; $missing=0;
    foreach($individual['people'] as $i=>$person){
        $ids[]=$person['id'];
        $remaining=max(0,$deposits[$i]-$paid[$i]);
        $missing+=$remaining;
        same_quote(array_map(fn($k)=>$person[$k],['total','deposit','saldo','paid','deposit_missing','balance']),
            [$quotes[$i],$deposits[$i],$quotes[$i]-$deposits[$i],$paid[$i],$remaining,$quotes[$i]-$paid[$i]],$person['name']);
        $lookup=MI_Public_Balance::lookup($event,['cognome'=>'Prova'.($i+1)]);
        same_quote($lookup['success'],true,'Ricerca persona');
        $model=$lookup['persona'];
        $services=[];
        foreach($model['services'] as $service) $services[$service['code']]=$service['selected']?1:0;
        $public[]=['row'=>$lookup['row'],'version'=>$model['version'],'token'=>$model['token'],'services'=>$services];
        $one=MI_Public_Balance::save($event,['persone'=>[end($public)]],true);
        same_quote([$one['total'],$one['paid'],$one['depositDue'],$one['saldoDue'],$one['balance']],
            [$quotes[$i],$paid[$i],$remaining,$quotes[$i]-$paid[$i]-$remaining,$quotes[$i]-$paid[$i]],'Saldo pubblico '.$i);
    }
    same_quote(count($ids),3,'Numero iscritti');
    $all=MI_Public_Balance::save($event,['persone'=>$public],true);
    same_quote([$all['total'],$all['paid'],$all['depositDue'],$all['saldoDue'],$all['balance']],[$tot,$net,$missing,$tot-$net-$missing,$tot-$net],'Saldo pubblico aggregato');
    echo "  PASS versato=$net caparre mancanti=$missing residuo=".($tot-$net)."\n";
    return $ids;
}
function run_case($mode,$base,$common,$quotes,$deposits){
    global $wpdb;
    $event=create_fixture($mode,$base);
    $buyer=['first_name'=>'Anna','last_name'=>'Prova1','email'=>'anna@example.invalid','phone'=>'+393330000001'];
    $people=[];
    foreach([['Anna','alloggio-singola','pullman-roma','colazione'],['Bruno','alloggio-doppia-separati','pranzo'],['Carla','alloggio-tripla','colazione']] as $i=>$choices){
        $name=array_shift($choices);
        $people[]=['first_name'=>$name,'last_name'=>'Prova'.($i+1),'ticket_type_code'=>'standard','ticket_index'=>$i+1,
          'fields'=>['email'=>strtolower($name).'@example.invalid','phone'=>'+39333000000'.($i+1)],'options'=>array_fill_keys($choices,1)];
    }
    $config=checked_result(MI_Registration_Service::public_event($event));
    $payload=['buyer'=>$buyer,'tickets'=>['standard'=>3],'participants'=>$people,'privacy_accepted'=>true,
        'economic_terms'=>$config['economic_terms'],'order_options'=>$common?['comune'=>1]:[]];
    $key=wp_generate_uuid4();
    $result=checked_result(MI_Registration_Service::create($event,$payload,$key));
    $row=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}mi_registrations WHERE event_id=%d AND idempotency_key=%s",$event,$key),ARRAY_A);
    $id=(int)$row['id'];
    $tot=array_sum($quotes); $dep=array_sum($deposits);
    foreach([$result['economic_summary'],$row] as $summary){
        same_quote(array_map(fn($k)=>(int)$summary[$k],['total_cents','initial_due_cents','balance_cents']),[$tot,$dep,$tot-$dep],'Prenotazione');
    }
    echo "$mode evento=$event ordine=$id quote=".json_encode($quotes).' caparre='.json_encode($deposits)." totale=$tot caparra=$dep saldo=".($tot-$dep)."\n";
    $ids=verify_positions($event,$id,$quotes,$deposits,[0,0,0]);
    record_payment($id,[$ids[1]],1000,'DEPOSIT');
    verify_positions($event,$id,$quotes,$deposits,[0,1000,0]);
    record_payment($id,$ids,$dep-1000,'DEPOSIT');
    verify_positions($event,$id,$quotes,$deposits,$deposits);
    record_payment($id,[$ids[0]],$quotes[0]-$deposits[0],'BALANCE');
    verify_positions($event,$id,$quotes,$deposits,[$quotes[0],$deposits[1],$deposits[2]]);
    $last=$quotes[2]>$deposits[2]?[$ids[1],$ids[2]]:[$ids[1]];
    record_payment($id,$last,$quotes[1]+$quotes[2]-$deposits[1]-$deposits[2],'BALANCE');
    verify_positions($event,$id,$quotes,$deposits,$quotes);
    MI_Event_Deletion::release($event);
}
try {
    $privacy=(int)get_option('wp_page_for_privacy_policy');
    if($privacy && get_post_status($privacy)==='draft') wp_publish_post($privacy);
    echo 'WordPress '.get_bloginfo('version').' MI '.MI_VERSION.' PHP '.PHP_VERSION.' '.$wpdb->db_server_info()." (centesimi)\n";
    run_case('PERCENTAGE',3000,false,[13000,9000,5500],[3900,2700,1650]);
    run_case('FIXED',3000,false,[13000,9000,5500],[7500,7500,5500]);
    run_case('PERCENTAGE',3005,false,[13005,9005,5505],[3902,2702,1651]);
    run_case('PERCENTAGE',3000,true,[13334,9333,5833],[4000,2800,1750]);
} catch(Throwable $e){fwrite(STDERR,$e."\n");exit(1);}

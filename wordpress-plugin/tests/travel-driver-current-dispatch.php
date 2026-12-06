<?php
// Gestore della coda e schede di viaggio applicativi. Database e trasporto locali in memoria.
ob_start(); require __DIR__.'/email-queue-fairness.php'; ob_end_clean();
define('DAY_IN_SECONDS',86400);
define('HOUR_IN_SECONDS',3600);
function get_post_status($id){return 'publish';}
function wp_json_encode($value,$flags=0){return json_encode($value,$flags);}
function get_post_meta($id,$key,$single=true) {
    return match($key) {
        '_mi_travel' => ['enabled'=>true,'deadline'=>'2099-12-10T18:00'],
        '_mi_event_starts_at' => '2099-12-13T10:00',
        default => '',
    };
}
function wp_timezone(){return new DateTimeZone('Europe/Rome');}
function wp_date($format,$time=null,$zone=null){return (new DateTimeImmutable('@'.($time??time())))->setTimezone($zone??wp_timezone())->format($format);}
function wp_strip_all_tags($v){return strip_tags($v);}
function esc_attr($v){return htmlspecialchars($v,ENT_QUOTES);}
function esc_url($v){return htmlspecialchars($v,ENT_QUOTES);}
function add_query_arg($args,$url){return $url.'?'.http_build_query($args);}
require __DIR__.'/../modulo-iscrizioni/includes/class-mi-field-schema.php';
require __DIR__.'/../modulo-iscrizioni/includes/class-mi-travel.php';
class DriverDispatchDatabase extends AuditQueueDatabase {
    public $people=[], $travelFailure=false, $travelReads=0;
    function get_results($sql,$format) {
        if(str_contains($sql,'FROM wp_mi_travel t')) {
            $this->travelReads++;
            $this->last_error=$this->travelFailure?'Lettura non disponibile':'';
            if(!str_contains($sql,'p.extra_json'))throw new RuntimeException('Recapiti personali non letti dal database');
            return $this->travelFailure ? [] : $this->people;
        }
        return parent::get_results($sql,$format);
    }
    function get_var($sql) {
        if(str_contains($sql,'access_token'))return str_repeat('a',64);
        return parent::get_var($sql);
    }
}
function driver_seed($count=2) {
    global $wpdb;
    seed_queue(0,$count);
    $rows=$wpdb->rows;
    $wpdb=new DriverDispatchDatabase();$wpdb->rows=$rows;
    MI_Workspace_Client::$messages=[];
    $driver=['participant_id'=>11,'registration_id'=>7,'event_id'=>43,'mode'=>'DRIVER','state'=>'NONE','seats'=>4,'price_cents'=>0,'origin'=>'Roma','departure_at'=>'2099-12-13 07:00:00','first_name'=>'Luca','last_name'=>'Rossi','person_status'=>'ACTIVE','booking_status'=>'CONFIRMED','capacity_released_at'=>null,'booking_expires_at'=>null,'booking_total_cents'=>0,'buyer_email'=>'luca@example.invalid','buyer_phone'=>'060000001','extra_json'=>'{}','driver_id'=>0,'companion_of'=>0,'decision_deadline_at'=>null,'snapshot_json'=>'{}'];
    $wpdb->people=[
        $driver,
        array_replace($driver,['participant_id'=>12,'registration_id'=>8,'first_name'=>'Grazia','last_name'=>'Giordano','buyer_email'=>'grazia@example.invalid']),
        array_replace($driver,['participant_id'=>21,'registration_id'=>9,'mode'=>'NEED','state'=>'ASSIGNED','driver_id'=>11,'first_name'=>'Anna','last_name'=>'Bianchi','extra_json'=>json_encode(['email'=>'anna-prima@example.invalid','phone'=>'3330000001'])]),
        array_replace($driver,['participant_id'=>22,'registration_id'=>10,'mode'=>'NEED','state'=>'ASSIGNED','driver_id'=>11,'first_name'=>'Paolo','last_name'=>'Verdi']),
        array_replace($driver,['participant_id'=>23,'registration_id'=>11,'mode'=>'NEED','state'=>'ASSIGNED','driver_id'=>11,'first_name'=>'Persona','last_name'=>'Annullata']),
        array_replace($driver,['participant_id'=>24,'registration_id'=>12,'mode'=>'NEED','state'=>'OFFERED','driver_id'=>11,'offer_expires_at'=>'2099-12-04 17:00:00','first_name'=>'Proposta','last_name'=>'In attesa']),
        array_replace($driver,['participant_id'=>25,'registration_id'=>13,'mode'=>'NEED','state'=>'ASSIGNED','driver_id'=>11,'first_name'=>'Persona','last_name'=>'Scaduta','booking_status'=>'PENDING_PAYMENT','booking_expires_at'=>'2000-01-01 00:00:00']),
        array_replace($driver,['participant_id'=>26,'registration_id'=>14,'mode'=>'NEED','state'=>'ASSIGNED','driver_id'=>11,'first_name'=>'Sara','last_name'=>'Neri','buyer_email'=>'referente@example.invalid','buyer_phone'=>'060000009']),
    ];
    $intro=['attivo'=>true,'oggetto'=>'Riepilogo','html'=>'<p>Introduzione</p>','testo'=>'Introduzione'];
    foreach($wpdb->rows as $id=>&$row) {
        $registration=$id===1?7:8;
        $snapshot=MI_Travel::booking_cards($intro,['id'=>43,'travel'=>['enabled'=>true]],$registration,true);
        $snapshot['oggetto']='Equipaggio aggiornato';
        $row['registration_id']=$registration;
        $row['recipient']=$id===1?'luca@example.invalid':'grazia@example.invalid';
        $row['template_type']='TRAVEL_DRIVER_SUMMARY';
        $row['payload_json']=json_encode(['event_id'=>43,'email_preview'=>$snapshot,'driver_summary_intro'=>$intro]);
    }
    unset($row);
}
function driver_expect($condition,$message){if(!$condition)throw new RuntimeException($message);}
driver_seed();
$queued=$wpdb->rows[1]['payload_json'];
// Variazioni dopo la preparazione e prima dell'esecuzione del gestore invii.
$wpdb->people[2]['last_name']='Bianchi aggiornata';
$wpdb->people[2]['extra_json']=json_encode(['email'=>'anna-ora@example.invalid','phone'=>'3330000002']);
$wpdb->people[3]['driver_id']=12;
$wpdb->people[4]['person_status']='CANCELLED';
MI_Spedizione_Email::spedisci_coda();
if(count(MI_Workspace_Client::$messages)!==2) {
    $dispatch_state=array_map(static fn($row)=>['id'=>$row['id'],'status'=>$row['status'],'last_error'=>$row['last_error']??''],$wpdb->rows);
    throw new RuntimeException('Invii autista attesi: 2; ottenuti: '.count(MI_Workspace_Client::$messages).'; coda: '.json_encode($dispatch_state));
}
foreach(MI_Workspace_Client::$messages as $message) {
    driver_expect($message['oggetto']==='Equipaggio aggiornato','Oggetto personalizzato perso alla spedizione');
    foreach(['html','testo'] as $format) {
        $body=strip_tags($message[$format]);
        if($message['destinatario']==='luca@example.invalid') {
            foreach(['Luca Rossi','Anna Bianchi aggiornata','Persona Scaduta','anna-ora@example.invalid','+39 333 0000002','Sara Neri','email del referente referente@example.invalid','telefono del referente 060000009','Proposte in attesa di risposta'] as $value)driver_expect(str_contains($body,$value),'Dato attuale assente '.$value);
            foreach(['Grazia Giordano','Paolo Verdi','Persona Annullata','anna-prima@example.invalid'] as $value)driver_expect(!str_contains($body,$value),'Dato non pertinente inviato '.$value);
        } else {
            driver_expect($message['destinatario']==='grazia@example.invalid','Destinatario estraneo');
            driver_expect(str_contains($body,'Grazia Giordano')&&str_contains($body,'Paolo Verdi'),'Assegnazione aggiornata assente nella seconda auto');
            driver_expect(!str_contains($body,'Anna Bianchi')&&!str_contains($body,'Sara Neri')&&!str_contains($body,'Luca Rossi'),'Riepiloghi delle due auto mescolati');
        }
    }
}
driver_expect(!str_contains($queued,'anna-ora@example.invalid'),'Il test non ha modificato i dati dopo la preparazione');
driver_expect($wpdb->rows[1]['status']==='SENT'&&$wpdb->rows[2]['status']==='SENT','Invio non completato');
foreach(['withdrawn','read-error'] as $scenario) {
    driver_seed(1);
    if($scenario==='withdrawn')$wpdb->people[0]['seats']=0;
    else $wpdb->travelFailure=true;
    MI_Spedizione_Email::spedisci_coda();
    driver_expect(!MI_Workspace_Client::$messages,'Email inviata senza conducente attivo o dati aggiornati leggibili');
    driver_expect($wpdb->rows[1]['status']===($scenario==='withdrawn'?'SUPERSEDED':'PENDING'),'Esito della verifica destinatario non corretto');
}
echo "PASS: gestore invii e schede reali, due prenotazioni distinte, isolamento delle auto, nomi/recapiti/assegnazioni riletti prima del trasporto, annullati esclusi e assegnati con pagamento scaduto visibili, proposte separate e ritiro conducente.\n";

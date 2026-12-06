<?php
function get_post_status($post_id) { return 'publish'; }
function get_post_meta($post_id, $key, $single = true) { return '_mi_event_starts_at' === $key ? '2099-12-13T10:00' : ''; }
function wp_json_encode($value, $flags = 0) { return json_encode($value, $flags); }
ob_start(); require __DIR__.'/email-queue-fairness.php'; ob_end_clean();
class MI_Travel {
    public static $eligible = true;
    public static function config($event) { return ['enabled'=>true]; }
    public static function local_timestamp($value) { return $value ? strtotime($value) : false; }
    public static function driver_registrations($event) {
        if (self::$eligible===null) throw new RuntimeException('Lettura temporaneamente non disponibile');
        return self::$eligible ? [7=>[['participant_id'=>11,'buyer_email'=>'autista@example.invalid']]] : [];
    }
    public static function booking_cards($snapshot,$event,$registration,$driversOnly=false,$demo=false,$includeLinks=true) {
        if (!$driversOnly || $registration!==7) throw new RuntimeException('Ambito del riepilogo non corretto');
        $snapshot['html'].='<p>Riepilogo aggiornato prima dell’invio</p>';
        $snapshot['testo'].="\nRiepilogo aggiornato prima dell’invio";
        return $snapshot;
    }
}
foreach([true,false,null] as $eligible){
    seed_queue(0,1); MI_Travel::$eligible=$eligible; MI_Workspace_Client::$messages=[];
    $wpdb->rows[1]['registration_id']=7;
    $wpdb->rows[1]['template_type']='TRAVEL_DRIVER_SUMMARY';
    $intro=['attivo'=>true,'oggetto'=>'Riepilogo','html'=>'<p>Introduzione</p>','testo'=>'Introduzione'];
    $wpdb->rows[1]['payload_json']=json_encode(['event_id'=>43,'email_preview'=>$intro,'driver_summary_intro'=>$intro]);
    MI_Spedizione_Email::spedisci_coda();
    if($eligible===true){
        if($wpdb->rows[1]['status']!=='SENT')throw new RuntimeException('Riepilogo non spedito: stato '.$wpdb->rows[1]['status']);
        if((MI_Workspace_Client::$messages[0]['destinatario']??'')!=='autista@example.invalid')throw new RuntimeException('Destinatario attuale del conducente non usato');
        if(!str_contains(MI_Workspace_Client::$messages[0]['html']??'','aggiornato prima'))throw new RuntimeException('Riepilogo non aggiornato prima del trasporto');
    }else{
        if(MI_Workspace_Client::$messages)throw new RuntimeException('Email consegnata dopo perdita idoneità o errore di lettura');
        if($wpdb->rows[1]['status']!==($eligible===null?'PENDING':'SUPERSEDED'))throw new RuntimeException('Esito della verifica destinatario non corretto');
    }
}
echo "PASS: riepilogo aggiornato al trasporto, conducente rimosso escluso ed errori recuperabili senza invio.\n";

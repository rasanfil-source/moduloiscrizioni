<?php
// Percorso Messaggi completo: anteprima, conferma e variazioni dei destinatari.
ob_start(); require __DIR__ . '/communication-confirmation.php'; ob_end_clean();
class MI_Travel {
    public static $enabled = true, $drivers = [1=>[['participant_id'=>11]]];
    public static function config($event) { return ['enabled'=>self::$enabled && (int)$event===1]; }
    public static function driver_registrations($event) { return self::$drivers; }
}
class DriverCommunicationDatabase extends FakeDB {
    public function get_results() {
        return [
            ['id'=>1,'order_code'=>'AUTO','buyer_email'=>'conducente@example.invalid','total_cents'=>100,'economic_mode'=>'MANAGED'],
            ['id'=>2,'order_code'=>'PASS','buyer_email'=>'passeggero@example.invalid','total_cents'=>100,'economic_mode'=>'MANAGED'],
        ];
    }
}
$wpdb = new DriverCommunicationDatabase();
$transients = []; $nonce = true; MI_Spedizione_Email::$mode = 'OPERATIVO'; MI_Spedizione_Email::$calls = [];
$_POST = ['event_id'=>1,'template_type'=>'TRAVEL_DRIVER_SUMMARY','message'=>'','future_only'=>'1'];
run_action();
$draft = $transients['mi_comm_7_testtoken'] ?? null;
if (!$draft || $draft['count']!==1 || $draft['emails']!==['conducente@example.invalid'] || $draft['future_only']) throw new RuntimeException('Destinatari o bozza del riepilogo non coerenti');
if ($draft['message']!==MI_Modello_Email::default_communication_message('TRAVEL_DRIVER_SUMMARY')) throw new RuntimeException('Testo precompilato assente');
$_POST = ['communication_token'=>'testtoken'];
run_action();
$request = MI_Spedizione_Email::$calls[0] ?? [];
if (($request['template_type']??'')!=='TRAVEL_DRIVER_SUMMARY' || array_column($request['recipients'],'order_code')!==['AUTO']) throw new RuntimeException('Conferma estesa ai passeggeri');
$transients['mi_comm_7_testtoken'] = $draft; MI_Travel::$drivers = []; MI_Spedizione_Email::$calls = [];
run_action();
if (MI_Spedizione_Email::$calls) throw new RuntimeException('Conducente rimosso dopo l’anteprima ancora incluso');
MI_Travel::$enabled = false;
$_POST = ['event_id'=>1,'template_type'=>'TRAVEL_DRIVER_SUMMARY','message'=>''];
run_action();
if (MI_Spedizione_Email::$calls) throw new RuntimeException('Evento senza passaggi accettato');
echo "PASS: Messaggi precompilati, solo conducenti, conferma, selezione forzata e variazioni dopo l’anteprima.\n";

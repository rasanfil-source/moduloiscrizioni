<?php
// Modelli di viaggio e anteprima del portale effettivi con dati sintetici.
ob_start(); require __DIR__.'/travel-driver-summary.php'; ob_end_clean();
$portalPath = __DIR__.'/../modulo-iscrizioni/includes/class-mi-portal.php';
$source = file_get_contents($portalPath);
$source = str_replace('final class MI_Portal {','final class DriverPreviewPortal {',$source);
$source = str_replace('__DIR__',var_export(dirname($portalPath),true),$source);
eval('?>'.$source);
class PreviewDriverDatabase extends DriverSummaryDatabase {
    public $tokenReads=0;
    public function get_var($sql) {
        if(str_contains($sql,'access_token'))$this->tokenReads++;
        return parent::get_var($sql);
    }
    public function get_results($sql,...$args) {
        if(str_contains($sql,'buyer_first_name,buyer_last_name FROM')){
            $rows=[
                ['id'=>1,'order_code'=>'AUDIT1','buyer_first_name'=>'Conducente','buyer_last_name'=>'Uno'],
                ['id'=>3,'order_code'=>'AUDIT3','buyer_first_name'=>'Altro','buyer_last_name'=>'Conducente'],
            ];
            return array_values(array_filter($rows,fn($row)=>in_array($row['order_code'],$this->selectedCodes,true)));
        }
        return parent::get_results($sql,...$args);
    }
}
$people=$wpdb->people;
$wpdb=new PreviewDriverDatabase();$wpdb->people=$people;
$GLOBALS['driver_summary_enabled']=true;
$GLOBALS['email_meta'][42]['_mi_travel']=['enabled'=>true];
$draft=['event_id'=>42,'driver_orders'=>['AUDIT1'],'message'=>MI_Modello_Email::default_communication_message('TRAVEL_DRIVER_SUMMARY')];
$preview=implode('', (new ReflectionMethod('DriverPreviewPortal','driver_summary_preview'))->invoke(null,$draft));
foreach(['Conducente Uno','Passeggero Assegnato','Accompagnatore Confermato','Passeggero In attesa'] as $name){
    expect(str_contains($preview,$name),'Persona assente nell’anteprima '.$name);
}
expect(!str_contains($preview,'{{evento.titolo}}'),'Segnaposto evento irrisolto nell’anteprima');
expect(!str_contains($preview,'Altro Conducente'),'Mostrata una prenotazione non selezionata');
expect(str_contains($preview,'<li>'),'Elenco dei passeggeri assente');
expect($wpdb->tokenReads===0&&!str_contains($preview,'travel_token'),'La consultazione dell’anteprima genera collegamenti personali');
foreach($wpdb->people as &$person)$person['order_code']='AUDIT'.$person['registration_id'];
unset($person);
$legacy=$draft;
unset($legacy['driver_orders']);
$legacyPreview=implode('', (new ReflectionMethod('DriverPreviewPortal','driver_summary_preview'))->invoke(null,$legacy));
expect(str_contains($legacyPreview,'Conducente Uno')&&str_contains($legacyPreview,'Altro Conducente'),'Bozza precedente senza ordini memorizzati non visualizzabile');
echo "PASS: anteprima con elenchi effettivi, segnaposto risolti, prenotazioni selezionate e lettura senza token.\n";

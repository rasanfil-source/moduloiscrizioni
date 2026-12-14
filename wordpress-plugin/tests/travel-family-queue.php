<?php
// Produce la stessa istantanea cumulativa che il gestore rilegge dalla coda.
ob_start(); require __DIR__.'/travel-notification-links.php'; ob_end_clean();
if (($argv[1]??'')==='render') {
    $snapshot=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);
    echo "\nRENDERED\n",json_encode(['html'=>MI_Modello_Email::componi_html($snapshot),'testo'=>MI_Modello_Email::componi_testo($snapshot)],JSON_THROW_ON_ERROR);
    return;
}
$people=[];
$familyDb = $wpdb;
$driver = ['participant_id'=>11,'first_name'=>'Luca','last_name'=>'Rossi','buyer_email'=>'luca@example.invalid'];
$queue = [];
foreach (['Giulia'=>21,'Marco'=>22] as $name=>$id) {
    $expires = $id===21 ? time()+2 : time()+86400;
    $row = array_replace($passenger, [
        'event_id'=>43,'registration_id'=>9,'participant_id'=>$id,'driver_id'=>11,'offer_revision'=>2,
        'state'=>'OFFERED','buyer_first_name'=>'Maria','buyer_last_name'=>'Bianchi','buyer_email'=>'maria@example.invalid',
        'first_name'=>$name,'last_name'=>'Bianchi','offer_expires_at'=>gmdate('Y-m-d H:i:s',$expires),
    ]);
    [$text,$html]=(new ReflectionMethod('MI_Travel','offer_message'))->invoke(null,$row,$driver);
    (new ReflectionMethod('MI_Travel','queue_update'))->invokeArgs(null,[&$queue,$row,'Passaggio disponibile',$text,$html]);
    $people[]=$row;
}
(new ReflectionMethod('MI_Travel','flush_updates'))->invoke(null,$queue);
$queued=json_decode($familyDb->saved['payload_json'],true)['email_preview'];
expect(count($queued['travel_offers'])===2 && count($queued['azioni'])===2,'Coda familiare incompleta');
expect($familyDb->saved['recipient']==='maria@example.invalid' && strtotime($people[0]['offer_expires_at'].' UTC')>time(),'Destinatario errato o prima proposta già scaduta alla preparazione');
$phpArgs=php_ini_loaded_file()?['-c',php_ini_loaded_file()]:['-d','extension_dir='.ini_get('extension_dir'),'-d','extension=mbstring'];
$process=proc_open([PHP_BINARY,...$phpArgs,__DIR__.'/travel-family-transport.php','dispatch'],[['pipe','r'],['pipe','w'],['pipe','w']],$pipes);
fwrite($pipes[0],json_encode([$queued,array_slice($people,-2)])); fclose($pipes[0]);
$output=stream_get_contents($pipes[1]); fclose($pipes[1]);
$errors=stream_get_contents($pipes[2]); fclose($pipes[2]);
expect(proc_close($process)===0,'Errore spedizione: '.$errors.$output);
$sent=json_decode($output,true,512,JSON_THROW_ON_ERROR);
expect(count($sent)===1 && $sent[0]['destinatario']==='maria@example.invalid','Destinatario o numero di invii errato');
foreach (['html','testo'] as $format) {
    $body=html_entity_decode($sent[0][$format],ENT_QUOTES,'UTF-8');
    foreach(['Maria Bianchi','Marco Bianchi',MI_Travel::url(22),(new ReflectionMethod('MI_Travel','travel_date'))->invoke(null,strtotime($row['offer_expires_at'].' UTC'))] as $value)
        expect(str_contains($body,$value),'Manca '.$value.' in '.$format);
    foreach(['Giulia',MI_Travel::url(21),(new ReflectionMethod('MI_Travel','travel_date'))->invoke(null,strtotime($queued['travel_offers'][0]['offer_expires_at'].' UTC'))] as $value)
        expect(!str_contains($body,$value),'Residuo della proposta scaduta in '.$format);
}
expect((bool)preg_match('~<a\b[^>]*href="'.preg_quote(esc_url(MI_Travel::url(22)),'~').'"[^>]*>Rispondere alla proposta per Marco Bianchi</a>~',$sent[0]['html']),'Pulsante di Marco errato');
echo "PASS: una email a Maria con il solo nome, termine e pulsante di Marco.\n";

<?php
$use_real_payment_portal=true;
require __DIR__.'/innodb-fixture.php';
require __DIR__.'/../modulo-iscrizioni/includes/class-mi-portal-payments.php';
require __DIR__.'/../modulo-iscrizioni/includes/class-mi-payment-ledger.php';
function wp_date($format){return date($format);}
function get_the_title($id){return 'L’uomo nel progetto di Dio &#8211; Chi Sono?';}
function remove_accents($value){return $value;}
function is_wp_error($v){return $v instanceof WP_Error;}
class BookingSearchDatabase extends DatabaseAdapter { public $posts='wp_posts'; }
$wpdb=new BookingSearchDatabase();$wpdb->db->select_db('mi_ledger_test');
$wpdb->query('CREATE TEMPORARY TABLE wp_posts (ID BIGINT, post_title TEXT, post_status TEXT)');
$wpdb->insert('wp_posts',['ID'=>42,'post_status'=>'publish','post_title'=>get_the_title(42)]);
$schema=file_get_contents(__DIR__.'/../modulo-iscrizioni/includes/class-mi-activator.php');
foreach(['registrations'=>'registrations','participants'=>'participants','payments'=>'payments','registration_items'=>'items'] as $name=>$key){
 if(!preg_match('/CREATE TABLE \{\$'.$key.'\} \((.*?)\) ENGINE=InnoDB/s',$schema,$m))throw new RuntimeException($name);
 verify_search(false!==$wpdb->query("CREATE TEMPORARY TABLE wp_mi_$name (".$m[1].") ENGINE=InnoDB"),$wpdb->last_error);
}
function verify_search($ok,$message){if(!$ok)throw new RuntimeException($message);}
$wpdb->query('START TRANSACTION');
try{
 for($i=1;$i<=65;$i++){
  $wpdb->insert('wp_mi_registrations',array('order_code'=>'SEARCH-'.$i,'event_id'=>42,'status'=>'CONFIRMED','buyer_first_name'=>'Referente','buyer_last_name'=>'Famiglia','buyer_email'=>'ricerca@example.invalid','buyer_phone'=>'12345678','total_qty'=>1,'total_cents'=>10000,'initial_due_cents'=>10000,'economic_mode'=>'FULL_PAYMENT','idempotency_key'=>'search-'.$i,'created_at'=>gmdate('Y-m-d H:i:s'),'snapshot_json'=>'{}'));
  $id=$wpdb->insert_id;verify_search($id>0,'Fixture order');
  verify_search($wpdb->insert("wp_mi_registration_items",["registration_id"=>$id,"ticket_type_code"=>"base","quantity"=>1,"unit_price_cents"=>10000]),"Quota");
  $wpdb->insert('wp_mi_participants',array('registration_id'=>$id,'ticket_type_code'=>'base','first_name'=>'Persona','last_name'=>'Seconda '.$i,'extra_json'=>'{}'));
 }
 $repo = new MI_Portal_Repository($wpdb);
 $totals = $repo->event_totals(42);
 $aggregate = $repo->registration_totals([42,43]);
 verify_search(count($aggregate) === 1 && (int)$totals['total_count'] === 65 && (int)$aggregate[0]['active_count'] === (int)$totals['active_count'], 'Coerenza elenco e scheda');
 verify_search($repo->lock_login_window('mi_test_login333'), 'Lock finestra');
 $repo->release_login_window('mi_test_login333');
 verify_search((int)$wpdb->get_var("SELECT IS_FREE_LOCK('mi_test_login333')") === 1, 'Rilascio finestra');
 verify_search((int)$repo->registration_count(42) === 65 && (int)$repo->registration_count(43) === 0, 'Isolamento conteggi');
 verify_search($repo->registration_event(1,'SEARCH-1') === 42 && !$repo->registration_event(1,'SEARCH-2'), 'Codice e ID devono coincidere');
 verify_search(!$repo->verified_booking('SEARCH-1',43) && !$repo->booking_by_order('SEARCH-1',43), 'Ordine di altro evento');
 verify_search($repo->participant_event(1) === 42 && !$repo->participant_status(1,1,43), 'Verifica partecipante ed evento');
 verify_search(count($repo->active_participants(1)) === 1 && !$repo->participant_membership(1,2), 'Appartenenza iscrizione');
 verify_search(count($repo->cancellation_recipients(42)) === 65 && !$repo->failed(), 'Destinatari annullamento');
 verify_search(count($repo->event_recipients(42,'BALANCE_REMINDER',false)) === 65, 'Destinatari saldo');
 verify_search(array_column($repo->driver_bookings(42,['SEARCH-2','SEARCH-1']),'order_code') === ['SEARCH-1','SEARCH-2'], 'Ordinamento conducenti');
 $wpdb->query("UPDATE wp_mi_registrations SET status='TRAVEL_PENDING' WHERE id=1");
 foreach (['BALANCE_REMINDER','PRE_DEPARTURE_REMINDER','SIMILAR_EVENTS_INVITE'] as $template) {
  $recipients = $repo->event_recipients(42, $template, false);
  verify_search(count($recipients) === 64 && !in_array('SEARCH-1', array_column($recipients,'order_code'),true), $template);
 }
 verify_search(count($repo->cancellation_recipients(42)) === 65, 'Inclusione passaggio in annullamento');
 $wpdb->query("UPDATE wp_mi_registrations SET status='CONFIRMED' WHERE id=1");
 $first=MI_Portal_Payments::search('ricerca@example.invalid',0,42);
 $second=MI_Portal_Payments::search('ricerca@example.invalid', $first['next_offset'],42);
 $last=MI_Portal_Payments::search('ricerca@example.invalid', $second['next_offset'],42);
 verify_search(count($first['iscrizioni'])===30 && $first['has_more'] && count($second['iscrizioni'])===30 && $second['has_more'] && count($last['iscrizioni'])===5 && !$last['has_more'],'Payment search reaches all results');
 $ids=array_column(array_merge($first['iscrizioni'],$second['iscrizioni'],$last['iscrizioni']),'id');verify_search(count(array_unique($ids))===65,'No duplicate bookings');
 verify_search(array_map('intval',$ids)===range(1,65),'Equal buyer names are ordered by registration ID across page boundaries');
 verify_search(count(MI_Portal_Payments::search('SEARCH-65',0,0)['iscrizioni'])===1,'Global search finds the authorized booking');
 $wpdb->query("UPDATE wp_mi_registrations SET event_id=43 WHERE order_code='SEARCH-65'");
 foreach ([0,42,43] as $scope) {
  verify_search(MI_Portal_Payments::search('SEARCH-65',0,$scope)['iscrizioni']===[],'Booking outside operator scope exposed');
 }
 $wpdb->query("UPDATE wp_mi_registrations SET event_id=42 WHERE order_code='SEARCH-65'");
 verify_search(count(MI_Portal_Payments::search('Seconda Persona 65',0,42)['iscrizioni'])===1,'Individual name in either order');
 $personResult=MI_Portal_Payments::search('Seconda Persona 65',0,42)['iscrizioni'][0];
 verify_search($personResult['nome']==='Persona Seconda 65','Search foregrounds the matched participant instead of the buyer');
 verify_search(count($personResult['matched_participant_ids'])===1,'Matched participant identity is retained for payment selection');
 verify_search(count(MI_Portal_Payments::search('12345678',0,42)['iscrizioni'])===30,'Buyer telephone');
 $wpdb->query("UPDATE wp_mi_registrations SET buyer_phone='+39 320 1234567' WHERE order_code='SEARCH-65'");
 foreach (['3201234567','+393201234567','320-1234567','320 1234567'] as $query) {
  verify_search(count(MI_Portal_Payments::search($query,0,42)['iscrizioni'])===1,'Compact buyer phone search failed: '.$query);
 }
 $wpdb->query("UPDATE wp_mi_participants SET extra_json='{\"participant_phone\":\"+39 (333) 765-4321\"}' WHERE registration_id=".$id);
 verify_search(count(MI_Portal_Payments::search('3337654321',0,42)['iscrizioni'])===1,'Compact participant phone search failed');
 verify_search(count(MI_Portal_Payments::search('ricerca@example.invalid',0,43)['iscrizioni'])===0,'Event scope');
 verify_search(!empty($first['iscrizioni'][0]['partecipanti']),'Result identifies participants');
 verify_search($first['iscrizioni'][0]['evento']==='L’uomo nel progetto di Dio – Chi Sono?','Event title is plain text, not HTML entities');
 verify_search(MI_Payment_Ledger::detail($first['iscrizioni'][0]['id'])['saldo']['evento']==='L’uomo nel progetto di Dio – Chi Sono?','Opened payment detail decodes the event title');
 $wpdb->query("UPDATE wp_mi_registrations SET economic_mode='REGISTRATION_ONLY', total_cents=0, initial_due_cents=0 WHERE event_id=42");
 $wpdb->query("UPDATE wp_mi_registration_items SET unit_price_cents=0");
 verify_search(MI_Portal_Payments::search('ricerca@example.invalid',0,42)['iscrizioni']===[],'Free events excluded from scoped search');
 verify_search(MI_Portal_Payments::search('SEARCH-1')['iscrizioni']===[],'Free events excluded from code search');
 verify_search(MI_Booking_Search::matches(array('Persona Seconda 65','Referente Famiglia'),'Seconda Persona 65'),'List uses same word matching');
 echo "Ricerca MySQL: contatti, paginazione, permessi, esclusione gratuiti e titoli decodificati in ricerca e dettaglio verificati.\n";
}finally{$wpdb->query('ROLLBACK');}

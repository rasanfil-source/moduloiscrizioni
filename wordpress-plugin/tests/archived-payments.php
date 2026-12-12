<?php
define('ABSPATH', __DIR__);
define('ARRAY_A', 'ARRAY_A');
require __DIR__.'/../modulo-iscrizioni/includes/class-mi-portal-payments.php';
function absint($value){return abs((int)$value);}
function sanitize_text_field($value){return trim($value);}
function is_wp_error($value){return false;}
class MI_Access {
	static function event_ids(){return [42];}
	static function can_access_event($id){return $id === 42;}
}
class MI_Payment_Ledger {
	static function positions($rows){return [1=>['managed'=>true,'balance'=>0,'paid'=>3000]];}
}
$wpdb = new class {
	public $prefix='wp_', $posts='wp_posts', $last_error='', $status='mi_archived';
	function prepare($sql,...$args){return vsprintf($sql,$args);}
	function esc_like($term){return $term;}
	function get_results($sql,$mode){
		if (!str_contains($sql,'FROM wp_mi_registrations r')) return [];
		foreach (['event_post.post_status AS event_status','event_id IN (42)','r.event_id=42'] as $required) {
			if (!str_contains($sql,$required)) throw new RuntimeException($required);
		}
		return [['id'=>1,'event_id'=>42,'event_title'=>'Gita','event_status'=>$this->status,'status'=>'CONFIRMED','order_code'=>'ABC','buyer_first_name'=>'Ada','buyer_last_name'=>'Rossi']];
	}
};
$results = MI_Portal_Payments::search('Rossi',0,42)['iscrizioni'];
if (count($results)!==1 || $results[0]['evento']!=='Gita (archiviato)' || $results[0]['azioni']) throw new RuntimeException('Consultazione iscrizione saldata');
if (MI_Portal_Payments::pending_queue(42)['iscrizioni']) throw new RuntimeException('Iscrizione saldata in coda');
if (MI_Portal_Payments::search('Rossi',0,43)['iscrizioni']) throw new RuntimeException('Evento non assegnato');
$wpdb->status='publish';
if (MI_Portal_Payments::search('Rossi',0,42)['iscrizioni']) throw new RuntimeException('Filtro operativo alterato');
echo "Pagamenti archiviati verificati.\n";

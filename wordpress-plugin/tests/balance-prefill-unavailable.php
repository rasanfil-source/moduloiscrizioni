<?php
// L'iscrizione non è più disponibile dopo la verifica del collegamento.
define('ABSPATH',__DIR__);
define('ARRAY_A','ARRAY_A');
require __DIR__.'/../modulo-iscrizioni/includes/class-mi-portal.php';
function absint($value){return abs((int)$value);}
function sanitize_text_field($value){return trim($value);}
function wp_unslash($value){return $value;}
function get_post_meta(...$args){return '';}
class MI_Registration_Service {
 static function public_status(...$args){return ['event_id'=>42,'order_code'=>'ABC','collectible'=>true];}
}
class MI_Public_Balance {
 static function render($event,$prefill){
  if($event!==42 || $prefill!==[])throw new RuntimeException('Evento o partecipanti errati');
  throw new LogicException('saldo verificato');
 }
}
$wpdb=new class {
 public $prefix='wp_', $missing=true;
 function prepare($sql,...$args){
  if(str_contains($sql,'order_code') && $args!==['ABC',42])throw new RuntimeException('Usare i dati verificati');
  return $sql;
 }
 function get_row(...$args){return $this->missing?null:['id'=>12,'event_id'=>42];}
 function get_results(...$args){return null;}
};
set_error_handler(static function($type,$text){throw new ErrorException($text);});
foreach([true,false] as $missing){
 $wpdb->missing=$missing;
 $_GET=['mi_status'=>'balance','ordine'=>'abc','token'=>'token'];
 try {MI_Portal::render_virtual_page();throw new RuntimeException('Saldo non aperto');}
 catch(LogicException $signal){if($signal->getMessage()!=='saldo verificato')throw $signal;}
}
echo "PASS saldo senza precompilazione con seconda lettura non disponibile.\n";

<?php
define('ABSPATH', __DIR__);
define('MINUTE_IN_SECONDS', 60);
function absint($value){return abs((int)$value);}
function get_post_meta($id,$key,$single){return $id===43 ? $GLOBALS['phone'] : '0';}
function sanitize_text_field($value){return $value;}
function wp_unslash($value){return $value;}
function esc_html($value){return htmlspecialchars($value);}
function esc_attr($value){return htmlspecialchars($value);}
function esc_url($value){return $value;}
function add_query_arg($args,$url){return $url.'?'.http_build_query($args);}
function home_url($path){return 'https://example.invalid/';}
function wp_create_nonce($action){return 'nonce';}
function is_wp_error($result){return false;}
class MI_Public_Balance { static function payment_config($id){return [];} }
class MI_Payment_Reference { static function single($code,$stage){return $code;} }
class MI_Registration_Service {
 static function public_status(...$args){return ['total_cents'=>12000,'event_id'=>43,'event_title'=>'Evento', 'order_code'=>'R123', 'status'=>'Confermata', 'payment_status'=>'Versamento parziale', 'paid_cents'=>5000, 'balance_cents'=>7000, 'collectible'=>true, 'payment_methods'=>[]];}
}
require __DIR__.'/../modulo-iscrizioni/includes/class-mi-portal.php';
$view=new ReflectionMethod(MI_Portal::class,'public_status_view');
$_GET=['evento'=>42,'ordine'=>'R123','token'=>'token'];
$_SERVER['REQUEST_METHOD']='GET';
foreach (['0','1'] as $phone) {
 $html=$view->invoke(null);
 if ($phone==='1' && !str_contains($html,'evento=43')) throw new RuntimeException('Evento di verifica errato');
 if (!str_contains($html,'R123') || str_contains($html,'Versamento parziale') !== ($phone==='0') || str_contains($html,'Verifica il telefono') !== ($phone==='1')) throw new RuntimeException('Consultazione pubblica incoerente con la verifica facoltativa');
}
echo "PASS stato pubblico e controllo telefonico facoltativo.\n";

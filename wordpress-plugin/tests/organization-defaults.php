<?php
define('ABSPATH', __DIR__);
define('MI_PLUGIN_DIR', __DIR__.'/');
require __DIR__.'/../modulo-iscrizioni/includes/class-mi-public-balance.php';
function get_option($key,$default=false){return $GLOBALS['settings'][$key]??$default;}
function get_post_meta($id,$key,$single){return $GLOBALS['meta'][$id][$key]??'';}
function absint($value){return abs((int)$value);}
class MI_Spedizione_Email {public static function destinatario_evento($id){return 'test@example.invalid';}}
function sanitize_text_field($value){return trim($value);}
function esc_url_raw($value,$protocols){return $value;}
function wp_parse_url($value,$component){return parse_url($value,$component);}
function expect_place($place,$hours){
    $config=MI_Public_Balance::payment_config(42);
    if($config['cashPlace']!==$place || $config['cashHours']!==$hours) throw new RuntimeException(json_encode($config));
}
$meta=[42=>['_mi_activity_id'=>7]];
expect_place(MI_Organization::CASH_PLACE,'ogni giorno feriale dalle 9 alle 12');
$settings=['mi_organization_cash_place'=>'Sportello centrale'];
expect_place('Sportello centrale','');
$meta[7]=['_mi_cash_payment_place'=>'Sala gruppo','_mi_cash_payment_hours'=>'Martedì'];
expect_place('Sala gruppo','Martedì');
$meta[42]['_mi_cash_payment_place']='Ingresso evento storico';
expect_place('Ingresso evento storico','');
$meta[42]['_mi_cash_payment_hours']='Sabato';
expect_place('Ingresso evento storico','Sabato');
echo "PASS precedenza evento, gruppo, organizzazione e compatibilità storica.\n";

$meta=[42=>['_mi_activity_id'=>7]];
$settings['mi_organization']=['cash_hours'=>'Venerdì ore 18'];
expect_place('Sportello centrale','Venerdì ore 18');
$meta[7]['_mi_cash_payment_place']='Punto del gruppo';
expect_place('Punto del gruppo','');

class WP_Error {}
function is_wp_error($v){return $v instanceof WP_Error;}
function is_email($v){return filter_var($v,FILTER_VALIDATE_EMAIL);}
class MI_Workspace_Client {
    public static $authorized=false;
    public static function request($action,$payload){
        if($action!=='STATO_CANALE_EMAIL')throw new RuntimeException('Unexpected operation');
        return ['checked_sender'=>strtolower($payload['indirizzo_mittente']),'authorized'=>self::$authorized];
    }
}
foreach([['email'=>'invalida'],['name'=>[]],['sender'=>'alias@example.invalid']] as $invalid){
    if(!is_wp_error(MI_Organization::sanitize($invalid)))throw new RuntimeException('Valore non valido accettato');
}
MI_Workspace_Client::$authorized=true;
$clean=MI_Organization::sanitize(['name'=>' Centro ','sender'=>'alias@example.invalid']);
if($clean['name']!=='Centro'||$clean['sender']!=='alias@example.invalid'||$clean['cash_hours']!=='Venerdì ore 18')throw new RuntimeException('Salvataggio parziale');
echo "PASS verifica mittente e conservazione campi omessi\n";

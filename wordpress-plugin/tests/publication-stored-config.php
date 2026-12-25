<?php
define('ABSPATH',__DIR__);define('MINUTE_IN_SECONDS',60);
define('ARRAY_A','ARRAY_A');
function sanitize_key($value){return strtolower($value);}
function sanitize_title($value){return strtolower(trim($value));}
$wpdb=new class {
	public $prefix='wp_', $last_error='', $confirmed=0, $waiting=0;
	function prepare($sql,...$args){return $sql;}
	function get_row($sql,$mode){return ['confirmed_count'=>$this->confirmed,'waitlisted_count'=>$this->waiting];}
};
class WP_Error {function __construct(...$args){}}
function is_wp_error($v){return $v instanceof WP_Error;}function absint($v){return abs((int)$v);}
function get_post_status($id){return $GLOBALS['status']??'draft';}
function get_post_meta($id,$key,$single){return 9;}function get_post_type($id){return 'activity';}
function get_current_user_id(){return 1;}function set_transient(...$args){}
class MI_Event_Post_Type {const EVENT_TYPE='event',ACTIVITY_TYPE='activity'; static function mark_publication_transition($id){}}
class MI_Registration_Service {
 static function public_event(...$args){return $GLOBALS['config'];}
 static function validate_event_dates($config){return empty($config['dates_valid'])?new WP_Error():true;}
}
require __DIR__.'/../modulo-iscrizioni/includes/class-mi-admin.php';
$_POST=[];$data=['post_type'=>'event','post_status'=>'publish'];
$valid=['dates_valid'=>true,'privacy_url'=>'https://example.invalid/privacy','ticket_types'=>[['price_cents'=>0]],'economic_mode'=>'REGISTRATION_ONLY','pricing_mode'=>'ZERO'];
function expect_publication($expected){global $data;$result=MI_Admin::guard_publication($data,['ID'=>42]);if($result['post_status']!==$expected)throw new RuntimeException('Unexpected publication result');}
$valid['capacity']=20;
$config=$valid;expect_publication('publish');
$wpdb->confirmed=21;expect_publication('draft');
$wpdb->confirmed=20;expect_publication('publish');
$wpdb->waiting=1;expect_publication('draft');
$config['waitlist_enabled']=true;expect_publication('publish');
$wpdb->waiting=0;
$config['options']=[['code'=>'room','price_cents'=>1],['code'=>'room','price_cents'=>1]];expect_publication('draft');
// Stessa decisione per editor, wizard e configurazione salvata.
$wpdb->confirmed=8;
foreach ([7=>false,8=>true] as $capacity=>$accepted) {
	$posted=MI_Event_Limits::editor_error(42,['mi_capacity'=>$capacity,'mi_waitlist_enabled'=>1]);
	$wizard=MI_Event_Limits::validate_capacity_change(42,$capacity,true,9);
	$config=$valid;
	$config['capacity']=$capacity;
	$config['waitlist_enabled']=true;
	if ((!is_wp_error($posted))!==$accepted || (!is_wp_error($wizard))!==$accepted) throw new RuntimeException('Controlli capienza divergenti');
	expect_publication($accepted?'publish':'draft');
}
$wpdb->confirmed=0;
$config=new WP_Error();expect_publication('draft');
$config=$valid;$config['dates_valid']=false;expect_publication('draft');
$config=$valid;$config['privacy_url']='';expect_publication('draft');
$config=$valid+['fixed_price_cents'=>100];$config['economic_mode']='FULL_PAYMENT';$config['pricing_mode']='FIXED';expect_publication('draft');
$config['payment_methods']=['BANK_TRANSFER'];expect_publication('publish');
$config['fixed_price_cents']=0;expect_publication('draft');
$status='publish';$config=new WP_Error();expect_publication('publish');
echo "PASS: stored publication validates dates, privacy, price and payment methods without editor nonce.\n";

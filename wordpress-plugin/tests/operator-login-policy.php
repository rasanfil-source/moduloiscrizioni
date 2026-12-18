<?php
define('ABSPATH', __DIR__);
define('MINUTE_IN_SECONDS', 60);
require __DIR__.'/../modulo-iscrizioni/includes/class-mi-portal.php';
class MI_Registration_Service { static function client_ip() { return '192.0.2.1'; } }
function get_current_user_id() { return 1; }
function current_user_can($cap) { return $GLOBALS['admin']; }
function user_can($user,$cap) { return in_array($cap,$user->caps,true); }
function check_policy($condition) { if (!$condition) throw new RuntimeException('Politica di accesso inattesa'); }
$roles = new ReflectionMethod(MI_Portal::class,'operator_roles');
$editable = new ReflectionMethod(MI_Portal::class,'editable_operator');
$manager = (object)['ID'=>2,'roles'=>['mi_registration_manager','mi_group_manager'],'caps'=>['mi_manage_module_users']];
$group = (object)['ID'=>3,'roles'=>['mi_group_manager'],'caps'=>[]];
foreach ([true,false] as $admin) {
    $assigned = $roles->invoke(null);
    check_policy(isset($assigned['mi_registration_manager']) === $admin);
    check_policy($editable->invoke(null,$manager,$assigned) === $admin);
    check_policy($editable->invoke(null,$group,$assigned));
}
function is_user_logged_in() { return false; }
function check_admin_referer(...$args) {}
function wp_unslash($value) { return $value; }
function sanitize_user($value,$strict) { return $value; }
function wp_salt($scheme) { return 'fixture'; }
function get_transient($key) { return $GLOBALS['counts'][$key] ?? 0; }
function get_permalink() { return '/'; }
function add_query_arg($args,$url) { return $args; }
function wp_safe_redirect($args) { throw new DomainException('limit'); }
function is_ssl() { return true; }
function wp_signon($credentials,$ssl) { throw new DomainException('authenticate'); }
$_POST=['mi_nome_utente'=>'operatore','mi_parola_accesso'=>'fixture'];
$window=new ReflectionMethod(MI_Portal::class,'login_window_key');
$account=$window->invoke(null,'utente|operatore');
$ip=$window->invoke(null,'ip|192.0.2.1');
$pair=(new ReflectionMethod(MI_Portal::class,'chiave_limite_accesso'))->invoke(null,'operatore');
$login=new ReflectionMethod(MI_Portal::class,'gestisci_accesso_portale');
foreach ([[20,0,0,'authenticate'],[20,1,1,'limit'],[19,4,59,'authenticate'],[0,5,5,'limit'],[0,0,60,'limit']] as [$a,$p,$i,$expected]) {
    $counts=[$account=>$a,$pair=>$p,$ip=>$i];
    try { $login->invoke(null); throw new RuntimeException('Esito mancante'); }
    catch (DomainException $result) { check_policy($result->getMessage()===$expected); }
}
echo "PASS permessi operatori e limiti di accesso.\n";

<?php
// Impostazioni WordPress in memoria. Nessuna email reale.
define('ABSPATH', __DIR__);
final class SettingsRedirect extends RuntimeException {}
function current_user_can($cap) { return true; }
function check_admin_referer($action) {}
function wp_unslash($value) { return $value; }
function sanitize_key($value) { return strtolower($value); }
function sanitize_email($value) { return filter_var($value, FILTER_SANITIZE_EMAIL); }
function is_email($value) { return filter_var($value, FILTER_VALIDATE_EMAIL); }
function get_option($key, $default = false) { return $GLOBALS['settings'][$key] ?? $default; }
function update_option($key, $value, $autoload = false) { $GLOBALS['settings'][$key] = $value; return true; }
function delete_option($key) { unset($GLOBALS['settings'][$key]); }
function wp_salt($scheme) { return 'settings-transition-only'; }
function admin_url($path) { return 'https://example.invalid/' . $path; }
function add_query_arg($args, $url) { return $url . '?' . http_build_query($args); }
function wp_safe_redirect($url) { throw new SettingsRedirect($url); }
function wp_next_scheduled($hook) { return true; }
function absint($value) { return abs((int)$value); }
function wp_doing_cron() { return false; }
class MI_Event_Post_Type { const EVENT_TYPE = 'mi_event'; }
require __DIR__ . '/../modulo-iscrizioni/includes/class-mi-spedizione-email.php';
function settings_save($mode, $recipient) {
    $_POST = ['mi_modalita_spedizione_email' => $mode, 'mi_destinatario_prova_email' => $recipient];
    try { MI_Spedizione_Email::salva_impostazioni(); } catch (SettingsRedirect $redirect) { return $redirect->getMessage(); }
    throw new RuntimeException('Redirect assente');
}
function settings_expect($condition, $message) {
    if (!$condition) throw new RuntimeException($message);
}
$modeKey = MI_Spedizione_Email::OPZIONE_MODALITA;
$recipientKey = MI_Spedizione_Email::OPZIONE_DESTINATARIO_PROVA;
$verifiedKey = MI_Spedizione_Email::OPZIONE_PROVA_VERIFICATA;
$fingerprint = hash_hmac('sha256', 'test@example.invalid', wp_salt('auth'));
// Una casella diversa non può trasformare un salvataggio operativo in modalità Prova.
$GLOBALS['settings'] = [$modeKey => 'OPERATIVO', $recipientKey => 'test@example.invalid', $verifiedKey => $fingerprint];
$before = $GLOBALS['settings'];
$redirect = settings_save('OPERATIVO', 'nuovo@example.invalid');
settings_expect(str_contains($redirect, 'prova_richiesta'), 'Esito di validazione assente');
settings_expect($GLOBALS['settings'] === $before, 'Un ritorno operativo non valido ha cambiato modalità o recapito');
// Selezionare esplicitamente Prova conserva il comportamento di collaudo generale.
settings_save('PROVA', 'test@example.invalid');
settings_expect(MI_Spedizione_Email::modalita() === 'PROVA', 'Prova esplicita non salvata');
// Il ripristino operativo con la verifica valida resta possibile.
settings_save('OPERATIVO', 'test@example.invalid');
settings_expect(MI_Spedizione_Email::modalita() === 'OPERATIVO', 'Ripristino operativo non riuscito');
settings_expect(MI_Spedizione_Email::stato_nuova_email(['attivo' => true]) === 'PENDING', 'Disiscrizione reale accodata come prova dopo il ripristino');
// I cambiamenti di sole maiuscole non invalidano una casella già verificata.
settings_save('OPERATIVO', 'TEST@example.invalid');
settings_expect(MI_Spedizione_Email::stato_nuova_email(['attivo' => true]) === 'PENDING', 'Maiuscole del recapito hanno invalidato la prova');
// Un indirizzo errato deve lasciare intatte tutte le impostazioni precedenti.
$before = $GLOBALS['settings'];
$redirect = settings_save('PROVA', 'indirizzo-errato');
settings_expect(str_contains($redirect, 'indirizzo') && $before === $GLOBALS['settings'], 'Salvataggio parziale con indirizzo errato');
echo "PASS: transizioni delle impostazioni atomiche rispetto alla validazione e invii reali dopo il ripristino.\n";

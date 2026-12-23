import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import test from 'node:test';

const root = new URL('../modulo-iscrizioni/', import.meta.url);
test('le letture delle iscrizioni usano la connessione del servizio e mantengono i lock', async () => {
  const load = name => readFile(new URL('includes/' + name + '.php', root), 'utf8');
  const service = await load('class-mi-registration-service');
  const repository = await load('class-mi-registration-repository');
  assert.match(service, /new MI_Registration_Repository\( \$wpdb \)/);
  assert.doesNotMatch(repository, /global \$wpdb|START TRANSACTION|COMMIT|ROLLBACK/);
  for (const name of ['class-mi-registration-service', 'trait-mi-registration-creation',
    'trait-mi-registration-lifecycle', 'trait-mi-registration-workspace']) {
    const source = await load(name);
    assert.doesNotMatch(source, /\$wpdb->get_(row|results|var|col)\(/);
    for (const [,method] of source.matchAll(/self::repository\(\)->(\w+)\(/g)) {
      assert.ok(repository.includes('public function ' + method + '('), method);
    }
  }
  for (const method of ['lock_event_counts', 'lock_ticket_counts', 'lock_replay', 'lock_registration', 'lock_candidates']) {
    const body = repository.split('public function ' + method + '(')[1].split('\n\t}')[0];
    assert.match(body, /FOR UPDATE/);
  }
});
const read = async (path) => {
  let source = await readFile(new URL(path, root), 'utf8');
  const extracted = {
    'includes/class-mi-admin.php': ['class-mi-admin-repository.php'],
    'includes/class-mi-portal.php': ['trait-mi-portal-communication-actions.php', 'trait-mi-portal-event-actions.php', 'trait-mi-portal-views.php', 'trait-mi-portal-request-handlers.php', 'trait-mi-portal-public-views.php'],
    'includes/class-mi-registration-service.php': ['trait-mi-registration-creation.php', 'trait-mi-registration-lifecycle.php', 'trait-mi-registration-workspace.php', 'class-mi-registration-repository.php'],
    'includes/class-mi-travel.php': ['trait-mi-travel-presentation.php', 'trait-mi-travel-notices.php', 'trait-mi-travel-decisions.php'],
    'includes/class-mi-modello-email.php': ['trait-mi-email-html-composition.php'],
  };
  for (const file of extracted[path] || []) {
    assert.ok(source.includes("'" + '/' + file + "'"), 'Responsabilità collegata: ' + file);
    source += '\n' + await readFile(new URL('includes/' + file, root), 'utf8');
  }
  if (path === 'includes/class-mi-modello-email.php') {
    source += '\n' + await readFile(new URL('includes/class-mi-email-template-compatibility.php', root), 'utf8');
    source += '\n' + await readFile(new URL('includes/class-mi-email-text-renderer.php', root), 'utf8');
  }
  if (path === 'includes/class-mi-portal.php') {
    // I controlli sulla struttura seguono il markup nel punto in cui viene incluso.
    for (const view of ['portal-wizard', 'portal-groups', 'portal-login', 'portal-events', 'portal-event-card', 'portal-communications', 'portal-communication-preview', 'portal-cancellation', 'portal-cancellation-demo', 'portal-waitlist', 'portal-waitlist-result', 'portal-status', 'portal-unsubscribe-result', 'portal-unsubscribe', 'portal-cancellation-result']) {
      if (view === 'portal-event-card') {
        assert.match(source, /MI_Portal_Event_Card::render\(/, 'La scheda evento è delegata al renderer dedicato');
        const cardClass = await readFile(new URL('includes/class-mi-portal-event-card.php', root), 'utf8');
        const template = await readFile(new URL('templates/portal-event-card.php', root), 'utf8');
        source = source.replace(/MI_Portal_Event_Card::render\([^;]+;/, () => cardClass + '\n' + template);
        continue;
      }
      const prefix = ['portal-login', 'portal-wizard', 'portal-groups'].includes(view)
        ? "__DIR__ . '/../templates/" : "dirname( __DIR__ ) . '/templates/";
      const include = "require " + prefix + view + ".php';";
      assert.ok(source.includes(include), 'Template collegato: ' + view);
      const template = await readFile(new URL('templates/' + view + '.php', root), 'utf8');
      source = source.replace(include, () => template);
    }
    source += '\n' + await readFile(new URL('includes/class-mi-event-workspace-sync.php', root), 'utf8');
  }
  return source;
};

test('MI_Modello_Email conserva la facciata e delega il rendering testuale dedicato', async () => {
  const model = await readFile(new URL('includes/class-mi-modello-email.php', root), 'utf8');
  const renderer = await readFile(new URL('includes/class-mi-email-text-renderer.php', root), 'utf8');
  assert.match(model, /require_once __DIR__ \. '\/class-mi-email-text-renderer\.php'/);
  assert.match(model, /function formatta_comunicazione\( \$text \)[\s\S]*?MI_Email_Text_Renderer::format_message/);
  assert.match(model, /function ripara_istantanea_codifica\( \$istantanea \)[\s\S]*?MI_Email_Text_Renderer::repair_snapshot/);
  assert.match(model, /function ripara_markdown_html\( \$html \)[\s\S]*?MI_Email_Text_Renderer::repair_html_markdown/);
  assert.match(model, /function evidenzia_titolo_evento\( \$html, \$title \)[\s\S]*?MI_Email_Text_Renderer::emphasize_event_title/);
  assert.match(renderer, /MI_Modello_Email::sanitizza_html_email/);
  assert.match(renderer, /preserve_free_code/);
});

test('la scheda evento del portale delega dati e vista al renderer isolato', async () => {
  const portal = await readFile(new URL('includes/class-mi-portal.php', root), 'utf8')
    + '\n' + await readFile(new URL('includes/trait-mi-portal-views.php', root), 'utf8');
  const card = await readFile(new URL('includes/class-mi-portal-event-card.php', root), 'utf8');
  assert.match(portal, /require_once __DIR__ \. '\/class-mi-portal-event-card\.php'/);
  assert.match(portal, /MI_Portal_Event_Card::render\(/);
  assert.match(card, /MI_Access::can_access_event\( \$event_id \)/);
  assert.match(card, /event_totals/);
  assert.match(await read('includes/class-mi-portal-repository.php'), /mi_registrations WHERE event_id=%d/);
  assert.match(card, /templates\/portal-event-card\.php/);
});

test('MI_Portal delega la proiezione e i retry Workspace al servizio evento', async () => {
  const portal = await readFile(new URL('includes/class-mi-portal.php', root), 'utf8');
  const sync = await readFile(new URL('includes/class-mi-event-workspace-sync.php', root), 'utf8');
  assert.match(portal, /require_once __DIR__ \. '\/class-mi-event-workspace-sync\.php'/);
  assert.match(portal, /return MI_Event_Workspace_Sync::prepare\( \$event_id, \$stato \)/);
  assert.match(portal, /MI_Event_Workspace_Sync::sync_queued\( \$event_id \)/);
  assert.match(sync, /MI_Event_Projection::request_payload\( \$event_id \)/);
  assert.match(sync, /MI_Workspace_Client::request\( 'PROIETTA_EVENTO'/);
  assert.match(sync, /min\( 3600, 30 \* \( 2 \*\* min\( \$attempts, 7 \) \) \)/);
  assert.match(sync, /MI_Access::can_access_event\( \$event_id, \$user_id \)/);
});

test('il catalogo dei gruppi e dei report è italiano e privo di duplicati', async () => {
  const catalogo = JSON.parse(await readFile(new URL('../../schema/report.example.json', import.meta.url), 'utf8'));
  assert.equal(catalogo.versione, 1);
  assert.deepEqual(catalogo.modelli.map((modello) => modello.codice), [
    'partecipanti', 'documenti', 'logistica', 'pullman', 'pagamenti',
  ]);
  assert.equal(new Set(catalogo.modelli.map((modello) => modello.codice)).size, catalogo.modelli.length);
  assert.equal(catalogo.report_personalizzato.salvabile_come_modello, true);
});

test('il contenitore tecnico storico è presentato come Gruppi', async () => {
  const source = await read('includes/class-mi-event-post-type.php');
  assert.match(source, /const GROUP_TYPE = 'mi_activity'/);
  assert.match(source, /'name'\s*=>\s*'Gruppi'/);
  assert.match(source, /'singular_name'\s*=>\s*'Gruppo'/);
  assert.match(source, /<strong>Gruppo<\/strong>/);
});

test('il rapporto annuale si configura nel portale dei gruppi e si mostra soltanto quando attivo', async () => {
  const portal = await read('includes/class-mi-portal.php');
  const management = await read('includes/class-mi-portal-management.php');
  assert.match(portal, /name="mi_annual_attendance_report" value="1"> Attiva il rapporto annuale/);
  assert.match(portal, /update_post_meta\( \$group_id, '_mi_annual_attendance_report', \$annual_attendance_report \)/);
  assert.match(management, /'1' !== get_post_meta\( \$report_group, '_mi_annual_attendance_report', true \)/);
  assert.match(portal, /MI_Attendance_Report::render_group/);
  assert.doesNotMatch(management, /data-annual-report|data-annual-from/);
  assert.match(management, /MI_Attendance_Report::group_period\( \$report_group \)/);
});

test('il modello operativo dell evento è scelto in WordPress e consegnato a Workspace', async () => {
  const schema = await read('includes/class-mi-field-schema.php');
  const eventType = await read('includes/class-mi-event-post-type.php');
  const portal = await read('includes/class-mi-portal.php');
  const projection = await read('includes/class-mi-event-projection.php');
  const registration = await read('includes/class-mi-registration-service.php');
  const portalJs = await read('assets/portal.js');
  for (const profile of ['AUTOMATICO', 'MINIMO', 'QUOTA_UNICA', 'SERVIZI_MULTIPLI', 'VIAGGIO_COMPLESSO']) assert.match(schema, new RegExp(profile));
  assert.match(eventType, /_mi_operational_profile/);
  assert.match(portal, /_mi_operational_profile/);
  assert.match(projection, /resolved_operational_profile/);
  assert.doesNotMatch(portalJs, /name="operational_profile"|Vista iniziale della segreteria/);
  assert.match(portal, /\$operational_profile_default = \$existing_event_id \? get_post_meta\( \$existing_event_id, '_mi_operational_profile', true \) : \( \$copy_id \? get_post_meta\( \$copy_id, '_mi_operational_profile', true \) : 'AUTOMATICO' \)/);
  assert.match(portal, /\$_POST\['operational_profile'\] \?\? \$operational_profile_default/);
  assert.match(projection, /'modalita_prezzo' => \$schema\['pricing'\]/);
  assert.match(projection, /workspace_event_schema/);
});

test('Workspace prevede modelli report standard senza sovrascrivere dati', async () => {
  const config = await readFile(new URL('../../workspace-apps-script/src/Config.gs', import.meta.url), 'utf8');
  const setup = await readFile(new URL('../../workspace-apps-script/src/Setup.gs', import.meta.url), 'utf8');
  assert.match(config, /REPORT_TEMPLATES:\s*'Modelli report'/);
  assert.match(config, /'Modelli report':\s*\[/);
  assert.match(setup, /inizializzaModelliReport_/);
  assert.match(setup, /if \(sheet\.getLastRow\(\) > 1\) return/);
});

test('il bootstrap dichiara la versione e non esegue fuori da WordPress', async () => {
  const source = await read('modulo-iscrizioni.php');
  const version = source.match(/Version:\s+(\d+\.\d+\.\d+)\b/)[1];
  assert.ok(source.includes("define( 'MI_VERSION', '" + version + "' )"));
  assert.match(source, /defined\(\s*'ABSPATH'\s*\)\s*\|\|\s*exit/);
});

test('il passaggio conclusivo usa identità del gruppo, nome evento e azioni distinte', async () => {
  const portal = await read('includes/class-mi-portal.php');
  const portalJs = await read('assets/portal.js');
  assert.match(portal, /Gruppo organizzatore/);
  assert.match(portal, /Il modulo di iscrizione è pronto\. Puoi condividerlo con le persone interessate\./);
  assert.match(portal, /Foglio iscrizioni.*esc_html\( \$event_title \)/s);
  assert.doesNotMatch(portal, /Due strumenti, due destinatari\.|Segreteria eventi ·/);
  assert.match(portal, /mi_portal_outputs.*'publish' === get_post_status/s);
  assert.doesNotMatch(portal, /Un unico link per raccogliere|condividerlo con la tua comunità|Uno spazio per la nostra comunità/);
  assert.match(portalJs, /navigator\.clipboard\?\.writeText/);
  assert.match(portalJs, /Copia automatica non disponibile/);
});

test('le domande aggiuntive possono richiedere una risposta sì o no', async () => {
  const portal = await read('includes/class-mi-portal.php');
  const schema = await read('includes/class-mi-field-schema.php');
  const publicScript = await read('assets/public.js');
  assert.match(portal, /option value="yesno"/);
  assert.match(portal, />Sì \/ No<\/option>/);
  assert.match(schema, /array\( 'Sì', 'No' \)/);
  assert.match(schema, /Scegli la risposta appropriata\./);
  assert.match(schema, /array\( 'select', 'yesno' \)/);
  assert.match(publicScript, /field\.type === 'select' \|\| field\.type === 'yesno'/);
  assert.match(publicScript, /Scegli la risposta appropriata/);
});

test('domande e tratte conservano identificativi stabili quando cambia il testo', async () => {
  const portal = await read('includes/class-mi-portal.php');
  assert.match(portal, /name="custom_question_key\[\]"/);
  assert.match(portal, /\$question_keys/);
  assert.match(portal, /custom_domanda_.*wp_generate_uuid4/s);
  assert.match(portal, /name="bus_route_id\[\]"/);
  assert.match(portal, /\$bus_route_ids/);
  assert.match(portal, /\$service_options\[\] = self::wizard_merge_existing_option\(\s*\$existing_by_code,\s*\$route_code/);
  assert.doesNotMatch(portal, /'pullman-' \. \$route_slug/);
});

test('MODULI AUTONOMO non espone creazione manuale tramite il segreto Workspace', async () => {
  const rest = await read('includes/class-mi-rest-controller.php');
  const service = await read('includes/class-mi-registration-service.php');
  assert.doesNotMatch(rest, /GET_MANUAL_REGISTRATION_SCHEMA/);
  assert.doesNotMatch(rest, /CREATE_MANUAL_REGISTRATION/);
  assert.doesNotMatch(rest, /function (?:manual_registration_schema|create_manual_registration|create_group_from_workspace|create_event_draft_from_workspace)\(/);
  assert.match(service, /\$trusted_operator = false/);
  assert.match(service, /! \$allow_unpublished && ! \$trusted_operator/);
  assert.match(service, /repository\(\)->lock_event_counts\( \$event_id \)[\s\S]+\$counter_field/);
  assert.match(service, /function lock_event_counts\([^}]+?SELECT confirmed_count, waitlisted_count .*FOR UPDATE/);
});

test('la pubblicazione mostra attesa ed esito vicino al comando senza duplicare il pannello', async () => {
  const portal = await read('includes/class-mi-portal.php');
  const portalJs = await read('assets/portal.js');
  const shortcode = await read('includes/class-mi-shortcode.php');
  assert.match(portalJs, /Sto creando il foglio Google e pubblicando l.evento/);
  assert.match(portal, /event_outputs_panel\( \$selected \);\s*self::notice\(\);/);
  assert.doesNotMatch(portal, /self::event_outputs_panel\( \$event_id \);\s*\}\s*echo '<\/div>'/);
  assert.match(shortcode, /Iscrizioni<\/h2>/);
  assert.match(shortcode, /Seleziona la quantità/);
  assert.doesNotMatch(shortcode, /<select data-mi-ticket/);
  assert.match(shortcode, /data-mi-quantity-delta="-1"[\s\S]*?<output data-mi-quantity-value[\s\S]*?data-mi-quantity-delta="1"/);
  assert.match(shortcode, /Iscrizione per una persona/);
  assert.match(shortcode, /data-mi-ticket-max=/);
  const publicScript = await read('assets/public.js');
  assert.match(publicScript, /max: input\.getAttribute\('max'\) \|\| input\.dataset\.miTicketMax/);
  assert.match(publicScript, /input\.addEventListener\('change', \(\) => \{\s*updateQuantityControl\(input\);\s*renderParticipants\(\);/);
});

test('gli avvisi evento raggiungono segreteria, gruppo e operatore assegnato', async () => {
  const portal = await read('includes/class-mi-portal.php');
  const email = await read('includes/class-mi-spedizione-email.php');
  assert.match(portal, /function risolvi_gestore_evento/);
  assert.doesNotMatch(portal, /risolvi_gestore_evento\( \$event_id, true \)/);
  assert.match(portal, /mi_email_segreteria_eventi/);
  assert.match(portal, /get_option\( 'admin_email', '' \)/);
  assert.match(portal, /accoda_notifiche_attivazione_evento/);
  assert.match(email, /\$gestore \? \$gestore->user_email : \$email_segreteria/);
  assert.match(email, /\?WP_User \$gestore/);
  assert.match(portal, /_mi_manager_user_id/);
  assert.match(email, /function accoda_notifiche_attivazione_evento/);
  assert.match(email, /function destinatari_avvisi_evento/);
  assert.match(email, /\$emails = array\( self::destinatario_segreteria\(\), self::destinatario_evento\( \$event_id \) \)/);
  assert.match(email, /if \( \$gestore instanceof WP_User \) \$emails\[\] = \$gestore->user_email/);
  assert.match(email, /\$recipients\[strtolower\( \$email \)\] = \$email/);
  assert.match(email, /\$destinatari = self::destinatari_avvisi_evento\( \$event_id(?:, \$gestore)? \)/);
  assert.match(email, /function accoda_notifica_gestore_evento/);
  assert.match(email, /EVENT_MANAGER_READY/);
  assert.match(email, /MI_Modello_Email::crea_istantanea_pubblicazione_evento/);
  const publicationModel = await read('includes/class-mi-modello-email.php');
  assert.match(publicationModel, /Congratulazioni! Il tuo evento è stato pubblicato/);
  assert.match(publicationModel, /Gestisci iscrizioni/);
  assert.match(email, /'PENDING' === \$status/);
});

test('la configurazione Workspace è riservata e non mostra il segreto salvato', async () => {
  const settings = await read('includes/class-mi-workspace-settings.php');
  assert.match(settings, /manage_options/);
  assert.match(settings, /check_admin_referer/);
  assert.match(settings, /type="password"/);
  assert.doesNotMatch(settings, /get_option\(\s*'mi_workspace_shared_secret'.*value=/s);
  assert.match(settings, /MI_Workspace_Client::ping/);
  assert.match(settings, /get_error_code/);
});

test('il client Workspace firma le richieste e non contiene configurazione privata', async () => {
  const source = await read('includes/class-mi-workspace-client.php');
  assert.match(source, /hash_hmac\(\s*'sha256'/);
  assert.match(source, /random_bytes\(\s*16\s*\)/);
  assert.match(source, /MI_WORKSPACE_WEBAPP_URL/);
  assert.match(source, /MI_WORKSPACE_SHARED_SECRET/);
  assert.match(source, /stable_json/);
  assert.doesNotMatch(source, /script\.google\.com\/macros\/s\/[A-Za-z0-9_-]+/);
});

test('il client Workspace riconosce un esito applicativo positivo anche dopo il ponte Google', async () => {
	const source = await read('includes/class-mi-workspace-client.php');
	const decodifica = source.indexOf("$decoded = json_decode");
	const controlloHttp = source.indexOf('200 !== $http_status', decodifica);
	const verificaFirma = source.indexOf('self::verify_response', controlloHttp);
	assert.ok(decodifica >= 0 && controlloHttp > decodifica);
	assert.ok(verificaFirma > controlloHttp);
	assert.match(source, /mi_workspace_response_signature_enforced/);
});

test('i fogli evento vengono verificati, ricreati, organizzati e ripuliti nella proiezione diretta', async () => {
	const portal = await read('includes/class-mi-portal.php');
	const webApp = await readFile(new URL('../../workspace-apps-script/src/WebApp.gs', import.meta.url), 'utf8');
	const fogli = await readFile(new URL('../../workspace-apps-script/src/FogliOperativi.gs', import.meta.url), 'utf8');
	const eliminazione = await readFile(new URL('../../workspace-apps-script/src/EliminazioneEvento.gs', import.meta.url), 'utf8');
	assert.match(portal, /VERIFICA_FOGLIO_EVENTO/);
	assert.match(portal, /VERIFICA_FOGLI_EVENTO/);
	assert.match(await read('includes/class-mi-event-deletion.php'), /ELIMINA_DATI_EVENTO/);
	assert.match(portal, /Verifica o ricrea il foglio Google/);
	assert.match(webApp, /VERIFICA_FOGLIO_EVENTO/);
	assert.match(webApp, /VERIFICA_FOGLI_EVENTO/);
	assert.doesNotMatch(webApp, /ARCHIVIA_FOGLIO_EVENTO/);
	assert.doesNotMatch(webApp, /ELIMINA_FOGLIO_EVENTO/);
	assert.match(webApp, /USE_DIRECT_PROJECTION/);
	assert.match(fogli, /fileEsistente\.isTrashed\(\)/);
	assert.match(fogli, /function verificaFogliEventoDaWordPress_/);
	assert.match(fogli, /EVENTI\/EVENTI PASSATI/);
	assert.match(fogli, /function ottieniCartelleEventi_/);
	assert.match(fogli, /createFolder\('EVENTI'\)/);
	assert.match(fogli, /createFolder\('EVENTI PASSATI'\)/);
	assert.match(fogli, /function organizzaFogliEventoDaWordPress_/);
	assert.match(webApp, /ORGANIZZA_FOGLI_EVENTO/);
	assert.match(portal, /ORGANIZZA_FOGLI_EVENTO/);
	assert.match(portal, /\$passato = self::event_in_history\( \$event_id \)/);
	assert.match(eliminazione, /setTrashed\(true\)/);
	assert.doesNotMatch(eliminazione, /ottieniSchedaObbligatoria_|MI_SHEETS/);
	assert.match(fogli, /registro\.getRange\(esistente\._row/);
});

test('gli errori Workspace indicano una causa operativa senza esporre dettagli riservati', async () => {
	const client = await read('includes/class-mi-workspace-client.php');
	assert.match(client, /ACTION_NOT_ALLOWED/);
	assert.match(client, /la distribuzione Apps Script non riconosce ancora questa operazione/);
	assert.match(client, /REQUEST_FAILED/);
	assert.doesNotMatch(client, /\$decoded\['error'\].*get_error_message/);
});

test('le iscrizioni vengono replicate con idempotenza senza perdere il salvataggio locale', async () => {
  const service = await read('includes/class-mi-registration-service.php');
  const activator = await read('includes/class-mi-activator.php');
  assert.match(service, /APPEND_REGISTRATION/);
  assert.match(service, /sync_workspace/);
  assert.match(service, /workspace_status/);
  assert.match(service, /'COMMIT'[\s\S]+sync_workspace/);
  assert.match(service, /sync_pending_workspace/);
  assert.match(service, /workspace_next_attempt_at IS NULL OR workspace_next_attempt_at <= %s/);
  assert.match(service, /ORDER BY workspace_attempts,id LIMIT 10/);
  assert.doesNotMatch(service, /mi_workspace_retry_/);
  assert.match(service, /repository\(\)->workspace_payments\( \$registration_id \)/);
  assert.match(service, /administrative_note, participant_allocations_json, origin_channel FROM \{\$wpdb->prefix\}mi_payments/);
  assert.match(activator, /workspace_status varchar\(24\)/);
  assert.match(activator, /workspace_next_attempt_at datetime NULL/);
  assert.match(activator, /workspace_queue \(workspace_status,workspace_next_attempt_at,workspace_attempts,id\)/);
  assert.match(activator, /wp_schedule_event/);
});

test('le bozze incomplete possono essere salvate senza aggirare il controllo di pubblicazione', async () => {
  const source = await read('assets/admin.js');
  const postType = await read('includes/class-mi-event-post-type.php');
  assert.match(source, /save-post/);
  assert.match(source, /formnovalidate/);
  assert.match(postType, /\$activity_id\s*\?\s*get_post/);
});

test('attivazione e disattivazione non riscrivono le regole del sito', async () => {
  const source = await read('includes/class-mi-activator.php');
  assert.doesNotMatch(source, /flush_rewrite_rules\s*\(/);
});

test('la registrazione usa transazione, lock di riga e idempotenza', async () => {
  const source = await read('includes/class-mi-registration-service.php');
  assert.match(source, /START TRANSACTION/);
  assert.match(source, /FOR UPDATE/);
  assert.match(source, /idempotency_key/);
  assert.match(source, /ROLLBACK/);
  assert.match(source, /COMMIT/);
});

test('anti replay e limiti pubblici sono atomici anche fra richieste concorrenti', async () => {
  const service = await read('includes/class-mi-registration-service.php');
  const rest = await read('includes/class-mi-rest-controller.php');
  assert.match(service, /consume_registration_rate_limit/);
  assert.match(service, /SELECT GET_LOCK/);
  assert.match(service, /SELECT RELEASE_LOCK/);
  assert.match(service, /'email\|'/);
  assert.match(rest, /mi_workspace_nonces/);
  assert.match(await read('includes/class-mi-activator.php'), /PRIMARY KEY  \(nonce_hash\)/);
  assert.match(rest, /INSERT IGNORE INTO/);
});

test('gli asset pubblici sono caricati soltanto in presenza dello shortcode', async () => {
  const source = await read('includes/class-mi-shortcode.php');
  assert.match(source, /has_shortcode/);
  assert.match(source, /wp_enqueue_scripts/);
  assert.match(source, /maybe_disable_page_cache/);
  assert.match(source, /DONOTCACHEPAGE/);
});

test('la pagina concentrata elimina gli asset Divi senza toccare le altre pagine', async () => {
	const shortcode = await read('includes/class-mi-shortcode.php');
	assert.match(shortcode, /dequeue_focused_divi_assets/);
	assert.match(shortcode, /absint\( \$_GET\['mi_iscrizione'\] \?\? 0 \)/);
	assert.match(shortcode, /themes\/Divi\/\|plugins\/divi-/);
	assert.match(shortcode, /style_loader_tag/);
	assert.match(shortcode, /script_loader_tag/);
	assert.match(shortcode, /render_focused_document/);
	assert.match(shortcode, /<title><\?php echo esc_html\( \$page_title \); \?><\/title>/);
	assert.match(shortcode, /<meta name="robots" content="noindex,nofollow,noarchive">/);
	assert.match(shortcode, /wp_print_styles\( 'mi-public' \)/);
	assert.match(shortcode, /wp_print_scripts\( array\( 'mi-core', 'mi-public' \) \)/);
	assert.doesNotMatch(shortcode, /<\?php wp_head\(\); \?>/);
	assert.doesNotMatch(shortcode, /<\?php wp_footer\(\); \?>/);
});

test('il QR viene caricato solo quando serve', async () => {
  const script = await read('assets/public.js');
  const shortcode = await read('includes/class-mi-shortcode.php');
  assert.match(script, /ensureQrGenerator/);
  assert.match(script, /data-mi-qrcode-generator/);
  assert.match(script, /catch \(qrError\)/);
  assert.doesNotMatch(shortcode, /wp_enqueue_script\(\s*'mi-qrcode-generator'/);
});

test('il percorso pubblico è progressivo e dispone di un modello concentrato', async () => {
  const shortcode = await read('includes/class-mi-shortcode.php');
  const script = await read('assets/public.js');
  const template = await read('templates/pagina-iscrizione-concentrata.php');
  assert.match(shortcode, /data-mi-step="1"/);
  assert.match(shortcode, /data-mi-step="3"/);
  assert.match(shortcode, /theme_page_templates/);
  assert.match(script, /showStep/);
	assert.match(script, /if \(index === 0\) \{[\s\S]*?grid\.append\(\.\.\.contactLabels\)/);
	assert.doesNotMatch(script, /buyerEdited\.firstName/);
	assert.doesNotMatch(script, /Qualche dato aggiuntivo/);
	assert.doesNotMatch(script, /data-mi-required-when-open/);
  assert.match(script, /input\.required = true/);
  assert.match(script, /participant_extra_scope === 'ALL'/);
	assert.doesNotMatch(script, /identityDetailField/);
	assert.match(script, /\{ key: 'email', source: buyerEmail \}/);
	assert.match(script, /\{ key: 'phone', source: buyerPhone \}/);
  assert.match(template, /wp_head/);
  assert.doesNotMatch(template, /get_header|get_sidebar/);
});

test('nome e cognome sono obbligatori per tutti; i dati aggiuntivi seguono l’ambito evento', async () => {
  const service = await read('includes/class-mi-registration-service.php');
  const script = await read('assets/public.js');
	assert.match(service, /\$invalid_first = ! \$first_name/);
	assert.match(service, /\$invalid_first \|\| ! \$last_name/);
	assert.match(service, /'ALL' === \$extra_scope \|\| 0 === \$participant_position/);
	assert.match(script, /input\.required = required && Boolean\(field\.required\)/);
});

test('la barra mobile è compatta e non sovraccarica il riepilogo', async () => {
	const shortcode = await read('includes/class-mi-shortcode.php');
	const style = await read('assets/public.css');
	assert.match(shortcode, /data-mi-payment-instructions/);
	assert.match(style, /align-items: baseline/);
	assert.match(style, /min-height: 44px/);
});

test('checkbox e radio del pannello evento mantengono dimensioni compatte', async () => {
	const style = await read('assets/admin.css');
	assert.match(style, /input:not\(\[type="checkbox"\]\):not\(\[type="radio"\]\)/);
	assert.match(style, /input\[type="checkbox"\][\s\S]*width: 1rem/);
});

test('la bacheca offre ai delegati un accesso diretto al servizio moduli', async () => {
  const admin = await read('includes/class-mi-admin.php');
  const access = await read('includes/class-mi-access.php');
  assert.match(admin, /wp_dashboard_setup/);
  assert.match(admin, /Servizio moduli iscrizioni/);
  assert.match(admin, /Apri il servizio moduli/);
  assert.match(admin, /mi_view_registrations/);
  assert.doesNotMatch(access, /remove_menu_page\( 'index\.php' \)/);
});

test('il portale web riusa WordPress e limita operatori ed eventi sul server', async () => {
  const portal = await read('includes/class-mi-portal.php');
  const access = await read('includes/class-mi-access.php');
  const activator = await read('includes/class-mi-activator.php');
  const eventType = await read('includes/class-mi-event-post-type.php');
  const script = await read('assets/portal.js');
  assert.match(portal, /mi_portale_gestione/);
  assert.match(portal, /wp_signon/);
  assert.match(portal, /Crea evento/);
  assert.match(portal, /Gestisci eventi/);
  assert.match(portal, /C’è qualcuno qui/);
  assert.match(portal, /MI_Access::can_access_event/);
  assert.match(access, /_mi_activity_scope/);
  assert.match(access, /meta_query/);
  assert.match(activator, /mi_registration_manager/);
  assert.match(activator, /mi_assigned_event_manager/);
  assert.doesNotMatch(eventType, /Operatori dell’evento/);
  assert.match(portal, /Segreteria eventi/);
  assert.match(portal, /prepare_communication/);
  assert.match(script, /reportValidity/);
});

test('il portale tecnico evita Divi e aggrega i dati della dashboard', async () => {
  const portal = await read('includes/class-mi-portal.php');
  const activator = await read('includes/class-mi-activator.php');
  assert.doesNotMatch(portal, /wp_head\(\)|wp_footer\(\)/);
  assert.match(portal, /assets\/portal\.css\?ver=/);
  assert.match(portal, /assets\/portal\.js\?ver=/);
  assert.match(portal, /render_virtual_page' \), -90/);
  assert.match(portal, /handle_actions' \), -100/);
  assert.match(portal, /loading="lazy" decoding="async"/);
  assert.match(await read('includes/class-mi-portal-repository.php'), /SELECT event_id,confirmed_count/);
  assert.doesNotMatch(portal, /SELECT COALESCE\(SUM\(total_qty\)/);
  assert.match(activator, /KEY event_created \(event_id,created_at\)/);
  assert.match(portal, /\$repo->event_revisions\( \$revision_ids \)/);
  assert.match(await read('includes/class-mi-portal-repository.php'), /mi_event_revisions WHERE id IN/);
  assert.match(portal, /posti occupati/i);
  assert.match(portal, /createFromFormat\( '!Y-m-d\\TH:i'/);
  assert.match(portal, /new DateTimeZone\( 'UTC' \)/);
});

test('il portale resta utilizzabile fra telefono e tablet', async () => {
  const css = await read('assets/portal.css');
	const portal = await read('includes/class-mi-portal.php');
  assert.match(css, /mi-portal-header[^}]+flex-wrap:wrap/);
	assert.match(portal, /class="mi-portal-logout"/);
	assert.match(portal, /<span aria-hidden="true">↗<\/span> Esci/);
	assert.match(css, /\.mi-portal-logout\{[^}]+border-radius:999px/);
	assert.match(css, /\.mi-portal-logout:focus-visible/);
  assert.match(css, /mi-portal-switcher[^}]+flex-wrap:wrap/);
  assert.match(css, /\.mi-event-grid\{grid-template-columns:repeat\(3,minmax\(0,1fr\)\)/);
  assert.match(css, /min-height:44px/);
  assert.match(css, /@media\(max-width:760px\)/);
  assert.match(css, /overflow-wrap:anywhere/);
  assert.match(css, /overflow-x:auto/);
});

test('WooCommerce viene alleggerito soltanto nel portale Segreteria', async () => {
  const bootstrap = await read('modulo-iscrizioni.php');
  const plugin = await read('includes/class-mi-plugin.php');
  const performance = await read('includes/class-mi-site-performance.php');
  assert.match(bootstrap, /class-mi-site-performance\.php/);
  assert.match(plugin, /MI_Site_Performance::boot/);
  assert.match(performance, /wp_print_styles/);
  assert.match(performance, /wp_enqueue_scripts[^\n]+200/);
  assert.match(performance, /style_loader_tag/);
  assert.match(performance, /script_loader_tag/);
  assert.match(performance, /filter_unused_woocommerce_style/);
  assert.match(performance, /if \( ! self::is_secretariat_portal\(\) \) return;/);
  assert.match(performance, /if \( ! self::is_secretariat_portal\(\) \) return \$html;/);
  assert.match(performance, /if \( ! self::is_secretariat_portal\(\) \) return \$tag;/);
  assert.match(performance, /MI_Portal_PWA::is_portal\(\)/);
  assert.match(performance, /woocommerce-general/);
  assert.doesNotMatch(performance, /'wc-cart-fragments'|'wc-add-to-cart'|'jquery-blockui'/);
  assert.doesNotMatch(performance, /needs_woocommerce_frontend|is_woocommerce/);
  assert.match(performance, /wc-order-attribution/);
});

test('i dati dimostrativi sono riservati a bozze, amministratori ed email in anteprima', async () => {
  const admin = await read('includes/class-mi-admin.php');
  const registration = await read('includes/class-mi-registration-service.php');
  assert.match(admin, /admin_post_mi_seed_demo_registrations/);
  assert.match(admin, /current_user_can\(\s*'manage_options'\s*\)/);
  assert.match(admin, /'ANTEPRIMA'\s*!==\s*MI_Spedizione_Email::modalita/);
  assert.match(admin, /array\(\s*'draft',\s*'private'\s*\)/);
	assert.match(admin, /MI_Registration_Service::privacy_policy_url\(\)/);
	assert.match(admin, /_mi_privacy_policy_version'[\s\S]*wp_date\( 'Y-m' \)/);
	assert.match(admin, /_mi_privacy_consent_id'[\s\S]*'privacy-' \. \$event_id/);
	assert.match(admin, /_mi_marketing_consent_id'[\s\S]*'marketing-' \. \$event_id/);
  assert.match(admin, /'ADMIN_DEMO'/);
  assert.match(registration, /\$allow_unpublished\s*=\s*false/);
  assert.match(registration, /!\s*\$allow_unpublished\s*&&\s*'OPEN'\s*!==\s*self::registration_time_state/);
	assert.match(registration, /mi_privacy_misconfigured/);
	assert.match(registration, /Salva nuovamente l’evento oppure disattiva questa opzione/);
});

test('il wizard guidato crea solo bozze e rende gli alloggi condizionali', async () => {
  const portal = await read('includes/class-mi-portal.php');
  const script = await read('assets/portal.js');
  assert.match(portal, /1 di 9/);
  assert.match(portal, /9 di 9/);
  assert.match(portal, /post_status' => 'draft'/);
  assert.match(portal, /Vuoi partire dalla configurazione di un evento precedente/);
	assert.match(portal, /array_merge\( \$current_models, array_slice\( \$past_models, 0, 10 \) \)/);
	assert.match(portal, /— in corso/);
	assert.match(portal, /— passato/);
  assert.match(portal, /data-mi-overnight/);
  assert.match(portal, /data-mi-accommodations hidden/);
  assert.match(script, /rooms\.hidden\s*=\s*!servicePricing \|\| !overnight\.checked/);
  assert.doesNotMatch(portal, /post_type'\s*=>\s*MI_Event_Post_Type::EVENT_TYPE[\s\S]{0,160}post_status'\s*=>\s*'publish'/);
});

test('ogni partecipante dispone di annullamento individuale confermato e auditabile', async () => {
  const activator = await read('includes/class-mi-activator.php');
  const service = await read('includes/class-mi-registration-service.php');
  const portal = await read('includes/class-mi-portal.php');
  assert.match(activator, /cancellation_token_hash char\(64\)/);
  assert.match(activator, /cancelled_at datetime/);
  assert.match(service, /random_bytes\( 32 \)/);
  assert.match(service, /hash\( 'sha256', \$cancel_token \)/);
  assert.match(service, /PARTICIPANT_CANCELLED/);
  assert.match(service, /\{\$counter_field\} >= 1/);
  assert.match(service, /remaining_participants/);
	assert.match(service, /'total_qty' => \$remaining/);
	assert.match(service, /'status' => \$target_status, 'total_qty' => 0/);
	assert.match(service, /promote_waitlisted_locked/);
  assert.match(portal, /cancel_participant_public/);
  assert.match(portal, /Referrer-Policy: no-referrer/);
  assert.match(service, /cancellation_token_hash=NULL/);
  assert.match(service, /status = 'ACTIVE' GROUP BY ticket_type_code/);
	assert.match(portal, /cancel_participant_portal/);
	assert.match(await read('assets/portal-management.js'), /CANCELLED:'Annullata'/);
	assert.match(await read('assets/portal-management.js'), /data-cancel/);
  assert.match(portal, /Conferma richiesta/);
  assert.match(portal, /Se hai già effettuato un pagamento, contatta la segreteria per ricevere informazioni sull’eventuale rimborso/);
  assert.doesNotMatch(portal, /L’operazione libera il posto di questa persona/);
  assert.match(portal, /\$is_free = self::is_free_configuration[\s\S]*if \( ! \$is_free \).*Se hai già effettuato un pagamento/);
  assert.match(portal, /<p>Buongiorno,<br>ci dispiace non possa più partecipare\.<\/p>/);
  assert.match(portal, /mi_portal_message.*L’annullamento è stato registrato\./);
  assert.match(service, /\$secretariat_recipient = MI_Spedizione_Email::destinatario_evento\( \$event_id \)/);
  assert.match(service, /crea_istantanea_annullamento_partecipazione_segreteria/);
  assert.match(service, /'template_type' => 'PARTICIPANT_CANCEL_SECRETARIAT'/);
  assert.match(service, /MI_Spedizione_Email::stato_nuova_email\( \$secretariat_snapshot \)/);
  assert.match(service, /email_da_spedire\( \$secretariat_email_status \)/);
  const emailModel = await read('includes/class-mi-modello-email.php');
  assert.match(emailModel, /function crea_istantanea_annullamento_partecipazione_segreteria/);
  assert.match(emailModel, /Annullamento iscrizione – /);
  assert.match(emailModel, /È stata annullata l’iscrizione di <strong>/);
});

test('le email includono collegamenti personali senza inviare in modalità anteprima', async () => {
  const service = await read('includes/class-mi-registration-service.php');
  const model = await read('includes/class-mi-modello-email.php');
  const sender = await read('includes/class-mi-spedizione-email.php');
  assert.match(service, /participant_cancel_url/);
  assert.match(service, /_participant_management/);
  assert.match(model, /gestione_partecipanti/);
  assert.match(model, /Annullamento dell’iscrizione/);
  assert.match(model, /Annullare la partecipazione di/);
  assert.doesNotMatch(model, />Gestisci le partecipazioni</);
  assert.doesNotMatch(model, /Ogni collegamento riguarda una sola persona/);
  assert.match(model, /padding:12px 19px/);
  assert.match(model, /evidenzia_titolo_evento\( self::sanitizza_html_email/);
  assert.match(sender, /get_option\( self::OPZIONE_MODALITA, 'ANTEPRIMA' \)/);
  assert.match(sender, /'OPERATIVO' === self::modalita\(\)/);
});

test('l’integrazione Divi è facoltativa e riusa il motore dello shortcode', async () => {
  const integration = await read('includes/class-mi-integrazione-divi.php');
  const module = await read('includes/class-mi-divi-modulo-iscrizioni.php');
  assert.match(integration, /et_builder_ready/);
  assert.match(integration, /class_exists\( 'ET_Builder_Module' \)/);
  assert.match(module, /extends ET_Builder_Module/);
  assert.match(module, /vb_support = 'partial'/);
  assert.match(module, /MI_Shortcode::render/);
  assert.match(module, /MI_Access::can_access_event/);
	const shortcode = await read('includes/class-mi-shortcode.php');
	assert.match(shortcode, /has_shortcode\( \$post->post_content, 'mi_divi_modulo_iscrizioni' \)/);
});

test('l’anteprima riservata non invia iscrizioni e accetta le bozze autorizzate', async () => {
  const shortcode = await read('includes/class-mi-shortcode.php');
  const service = await read('includes/class-mi-registration-service.php');
  const script = await read('assets/public.js');
  assert.match(shortcode, /admin_post_mi_anteprima_evento/);
  assert.match(shortcode, /check_admin_referer/);
  assert.match(shortcode, /MI_Access::can_access_event/);
	assert.match(shortcode, /set_current_screen\( 'mi_event_preview' \)/);
	assert.match(shortcode, /show_admin_bar\( false \)/);
  assert.match(service, /\$allow_unpublished/);
  assert.match(script, /if \(config\.preview\)/);
});

test('capienza, scadenze e lista d’attesa sono verificate anche nella transazione', async () => {
  const service = await read('includes/class-mi-registration-service.php');
  const shortcode = await read('includes/class-mi-shortcode.php');
  const postType = await read('includes/class-mi-event-post-type.php');
  assert.match(service, /registration_time_state/);
  assert.match(service, /repository\(\)->lock_event_counts\( \$event_id \)[\s\S]+registration_time_state/);
  assert.match(service, /'SOLD_OUT'/);
  assert.match(service, /'remaining'/);
  assert.match(shortcode, /Posti ordinari esauriti/);
  assert.match(postType, /posti occupati/);
});

test('i campi partecipante usano profili, allowlist e validazione server', async () => {
  const schema = await read('includes/class-mi-field-schema.php');
  const service = await read('includes/class-mi-registration-service.php');
  const publicScript = await read('assets/public.js');
  const activator = await read('includes/class-mi-activator.php');
  assert.match(schema, /'MINIMAL'/);
  assert.match(schema, /'STANDARD'/);
  assert.match(schema, /'TRAVEL'/);
  assert.match(schema, /validate_answers/);
  assert.match(schema, /-120 years/);
  assert.match(service, /MI_Field_Schema::validate_answers/);
  assert.match(publicScript, /data-mi-participant-field/);
  assert.match(activator, /extra_json longtext/);
  assert.match(activator, /maybe_upgrade/);
});

test('i documenti sono raccolti solo come dati testuali e mai come foto o scansioni', async () => {
  const schema = await read('includes/class-mi-field-schema.php');
  const eventType = await read('includes/class-mi-event-post-type.php');
  const adminScript = await read('assets/admin.js');
  const service = await read('includes/class-mi-registration-service.php');
  for (const key of ['document_type', 'document_number', 'document_issue_date', 'document_country', 'document_expiry']) {
    assert.match(schema, new RegExp(`'${key}'`));
  }
  assert.match(schema, /Data rilascio documento identità/);
  assert.match(schema, /Non caricare fotografie o scansioni/);
  assert.match(schema, /'retention'\s*=>\s*'SHEETS_ONLY'/);
  assert.doesNotMatch(service, /scrub_relay_only_fields/);
  assert.match(service, /MI_Field_Schema::relay_only_keys/);
  assert.doesNotMatch(schema + eventType + adminScript, /type=["']file["']/i);
  assert.doesNotMatch(eventType + adminScript, /<option value=["']file["']/i);
});

test('il pannello mostra partecipanti e dati aggiuntivi con etichette leggibili', async () => {
  const source = await read('includes/class-mi-admin.php');
  assert.match(source, /mi-booking-title/);
  assert.match(source, /MI_Field_Schema::catalog/);
  assert.match(source, /extra_json/);
  assert.match(source, /Nessun dato aggiuntivo raccolto/);
  assert.match(source, /detail_field_labels/);
  assert.match(source, /snapshot_json/);
  assert.match(source, /if \( \$detail\['special_requests'\] \)/);
});

test('il dettaglio iscrizione separa le azioni dai dati tecnici', async () => {
	const admin = await readFile(new URL('../modulo-iscrizioni/includes/class-mi-admin.php', import.meta.url), 'utf8');
	const style = await readFile(new URL('../modulo-iscrizioni/assets/admin.css', import.meta.url), 'utf8');
	assert.match(admin, /Dati utili alla gestione/);
	assert.match(admin, /<details class="mi-registration-technical">/);
	assert.match(admin, /<summary>Dettagli tecnici<\/summary>/);
	assert.match(style, /\.mi-registration-technical/);
});

test('filtri ed esportazione rispettano accessi e neutralizzano formule CSV', async () => {
  const source = await read('includes/class-mi-admin.php');
  assert.match(source, /mi_export_registrations/);
  assert.match(source, /check_admin_referer/);
  assert.match(source, /MI_Access::can_access_event/);
  assert.match(source, /safe_csv_value/);
  assert.match(source, /Esporta CSV filtrato/);
});

test('la coda email resta sicura fino all’attivazione operativa', async () => {
  const service = await read('includes/class-mi-registration-service.php');
  const sender = await read('includes/class-mi-spedizione-email.php');
  assert.match(service, /stato_nuova_email/);
  assert.doesNotMatch(service, /wp_mail\s*\(/);
  assert.match(sender, /get_option\( self::OPZIONE_MODALITA, 'ANTEPRIMA' \)/);
  assert.match(sender, /'OPERATIVO' === self::modalita\(\)/);
  assert.match(sender, /prova_verificata/);
  assert.match(sender, /'INVIA_EMAIL_CONFERMA' : 'INVIA_EMAIL_CONFERMA_MITTENTE'/);
  assert.match(sender, /self::transport\(\)->send\( \$azione, \$request_payload \)/);
  assert.match(sender, /MI_Workspace_Client::request\( \$action, \$payload \)/);
  assert.doesNotMatch(sender, /wp_mail\s*\(/);
  assert.doesNotMatch(sender, /MI-PROVA-0001/);
  assert.match(sender, /'PROVA' === self::modalita\(\).*'TEST_PENDING'/s);
  assert.match(sender, /\$destinatario = \$invio_prova \? \( \$portal_test_copy \?[\s\S]*?: \$destinatario_prova \) : \$riga\['recipient'\]/);
  assert.match(sender, /Destinatario originale:/);
  assert.match(sender, /\['oggetto'\] = '\[PROVA\] '/);
  assert.match(sender, /TEST_SENDING/);
});

test('la Segreteria eventi usa una favicon propria anche nei collegamenti salvati', async () => {
  const portal = await read('includes/class-mi-portal.php');
  assert.match(portal, /add_action\( 'wp_head', array\( __CLASS__, 'portal_icon_links' \), 99 \)/);
  assert.match(portal, /! empty\( \$_GET\['mi_portal'\] \)/);
  assert.match(portal, /! empty\( \$_GET\['mi_status'\] \).*?! empty\( \$_GET\['mi_waitlist_offer'\] \)/);
  assert.match(portal, /has_shortcode\( \$post->post_content, self::SHORTCODE \)/);
  assert.match(portal, /rel="icon" type="image\/png"/);
  assert.match(portal, /assets\/portal-icon-32\.png/);
  assert.match(portal, /assets\/portal-icon-180\.png/);
  assert.match(portal, /rel="apple-touch-icon"/);
  assert.match(portal, /<title>[\s\S]*?self::portal_icon_links\(\);[\s\S]*?<link rel="stylesheet"/);

  {
    const png = await readFile(new URL('assets/segreteria-eventi.png', root));
    assert.equal(png.subarray(1, 4).toString('ascii'), 'PNG');
    assert.equal(png.readUInt32BE(16), png.readUInt32BE(20));
  }
});

test('prova e operativo generano sia la conferma iscritto sia la notifica alla segreteria', async () => {
	const service = await read('includes/class-mi-registration-service.php');
	const model = await read('includes/class-mi-modello-email.php');
	const sender = await read('includes/class-mi-spedizione-email.php');
	assert.match(service, /'template_type' => 'REGISTRATION_CONFIRMATION'/);
	assert.match(service, /'template_type' => 'REGISTRATION_SECRETARIAT_NOTIFICATION'/);
	assert.match(service, /\$secretariat_recipient = MI_Spedizione_Email::destinatario_evento\( \$event_id \)/);
	assert.match(service, /crea_istantanea_nuova_iscrizione_segreteria/);
	assert.match(service, /email_da_spedire\( \$email_status \) \|\| MI_Spedizione_Email::email_da_spedire\( \$secretariat_status \)/);
	assert.match(model, /function crea_istantanea_nuova_iscrizione_segreteria/);
	assert.match(model, /Nuova prenotazione —/);
	assert.match(model, /crea_istantanea_istituzionale/);
	assert.match(sender, /\$destinatario = \$invio_prova \? \( \$portal_test_copy \?[\s\S]*?: \$destinatario_prova \) : \$riga\['recipient'\]/);
	assert.match(sender, /Destinatario originale:/);
});

test('la spedizione usa una coda acquisita atomicamente e tentativi limitati', async () => {
  const sender = await read('includes/class-mi-spedizione-email.php');
  const outboxRead = await read('includes/class-mi-email-outbox-read.php');
  const activator = await read('includes/class-mi-activator.php');
  assert.match(await read('includes/class-mi-email-outbox-write.php'), /status = %s.*status = %s/s);
  assert.match(outboxRead, /attempts < 5/);
  assert.match(sender, /'SENT'/);
  assert.match(sender, /'FAILED'/);
  assert.match(activator, /last_error varchar/);
  assert.match(activator, /sent_at datetime/);
});

test('il pannello email mostra lo stato della consegna', async () => {
  const admin = await read('includes/class-mi-admin.php');
  assert.match(admin, /o\.attempts/);
  assert.match(admin, /o\.last_error/);
  assert.match(admin, /o\.sent_at/);
  assert.match(admin, /Ultimo errore/);
  assert.match(admin, /Non inviata/);
});

test('le email fallite possono essere riaccodate con protezione amministrativa', async () => {
  const sender = await read('includes/class-mi-spedizione-email.php');
  const admin = await read('includes/class-mi-admin.php');
  assert.match(sender, /admin_post_mi_riaccoda_email/);
  assert.match(await read('includes/class-mi-email-outbox-write.php'), /WHERE id = %d AND status IN \('FAILED', 'TEST_FAILED'\)/);
  assert.match(await read('includes/class-mi-email-outbox-write.php'), /status = CASE WHEN status = 'TEST_FAILED' THEN 'TEST_PENDING' ELSE 'PENDING' END/);
  assert.match(admin, /array\( 'FAILED', 'TEST_FAILED' \)/);
  assert.doesNotMatch(admin, /array\( 'FAILED', 'SENDING', 'TEST_FAILED', 'TEST_SENDING' \)/);
  assert.match(await read('includes/class-mi-email-outbox-write.php'), /attempts = 0/);
  assert.match(sender, /check_admin_referer/);
  assert.match(admin, /mi_riaccoda_email/);
});

test('la coda recupera le email rimaste in elaborazione', async () => {
  const sender = await read('includes/class-mi-email-outbox-write.php');
  const activator = await read('includes/class-mi-activator.php');
  assert.match(sender, /processing_started_at < %s/);
  assert.match(sender, /processing_started_at = %s/);
  assert.match(activator, /processing_started_at datetime/);
});

test('l’editor email usa segnaposto controllati e non invia messaggi', async () => {
  const source = await read('includes/class-mi-modello-email.php');
  assert.match(source, /Email di conferma — anteprima/);
  assert.match(source, /\{\{evento\.titolo\}\}/);
  assert.match(source, /\{\{ordine\.codice\}\}/);
  assert.match(source, /wp_kses_post/);
  assert.match(source, /MI_Access::can_access_event/);
  assert.doesNotMatch(source, /wp_mail\s*\(/);
});

test('l’outbox conserva e mostra una revisione immutabile dell’anteprima', async () => {
  const model = await read('includes/class-mi-modello-email.php');
  const service = await read('includes/class-mi-registration-service.php');
  const admin = await read('includes/class-mi-admin.php');
  assert.match(model, /crea_istantanea/);
  assert.match(model, /hash\(\s*'sha256'/);
  assert.match(service, /email_preview/);
  assert.match(admin, /Anteprima email conservata/);
  assert.match(admin, /sandbox=""[\s\S]*srcdoc="<\?php echo esc_attr\( MI_Modello_Email::componi_html/);
});

test('l’anteprima storica conserva il branding dell’attività', async () => {
  const model = await read('includes/class-mi-modello-email.php');
  const admin = await read('includes/class-mi-admin.php');
  assert.match(model, /nome_attivita/);
  assert.match(model, /wp_get_attachment_image_url/);
  assert.match(model, /logo_alt/);
  assert.match(model, /primary_color/);
  assert.match(model, /secondary_color/);
  assert.match(admin, /MI_Modello_Email::componi_html/);
});

test('il guscio email usa il branding dello snapshot e componenti email-safe', async () => {
  const model = await read('includes/class-mi-modello-email.php');
  const sender = await read('includes/class-mi-spedizione-email.php');
  assert.match(sender, /MI_Modello_Email::componi_html\(\s*\$istantanea/);
  assert.match(sender, /MI_Modello_Email::componi_testo/);
  assert.match(sender, /AltBody/);
  assert.match(model, /max-width:600px/);
  assert.match(model, /opacity:0;color:transparent/);
  assert.match(model, /Per assistenza/);
  assert.match(model, /padding:12px 19px;border-radius:8px/);
  assert.match(model, /border-top:1px solid #dbe1e7/);
  assert.match(model, /#151b38/);
  assert.match(model, /#337ab7/);
  assert.doesNotMatch(model, /#1a365d|#F97316/i);
  assert.match(model, /url_pubblica_evento/);
  assert.match(model, /get_post_status/);
  assert.match(model, /MI_Shortcode::url_iscrizione/);
});

test('i segnaposto email coprono evento, riepilogo economico e pagamento', async () => {
  const model = await read('includes/class-mi-modello-email.php');
  const service = await read('includes/class-mi-registration-service.php');
  for (const placeholder of [
    '{{evento.data}}',
    '{{evento.luogo}}',
    '{{ordine.riepilogo_economico}}',
    '{{ordine.totale}}',
    '{{pagamento.importo_dovuto}}',
    '{{pagamento.istruzioni}}',
    '{{pagamento.scadenza}}',
    '{{pagamento.causale}}',
  ]) assert.ok(model.includes(placeholder), `segnaposto mancante: ${placeholder}`);
  assert.match(service, /MI_Modello_Email::valori_ordine/);
});

test('il sanitizzatore email dichiara gli attributi da preservare', async () => {
  const model = await read('includes/class-mi-modello-email.php');
  assert.match(model, /wp_kses_allowed_html\(\s*'post'\s*\)/);
  for (const attribute of ['role', 'cellpadding', 'cellspacing', 'bgcolor', 'style']) {
    assert.ok(model.includes(`'${attribute}' => true`), `attributo email-safe non dichiarato: ${attribute}`);
  }
  assert.doesNotMatch(model, /\$html\s*=\s*wp_kses_post/);
  assert.match(model, /wp_kses\(\s*\(string\) \$html,\s*\$allowed\s*\)/);
});

test('l’editor aggiorna l’anteprima e rifiuta segnaposto non ammessi', async () => {
  const model = await read('includes/class-mi-modello-email.php');
  const script = await read('assets/admin.js');
  assert.match(model, /segnaposto_ammessi/);
  assert.match(model, /trova_segnaposto_non_ammessi/);
  assert.match(model, /Modello email non aggiornato/);
  assert.match(script, /aggiornaAnteprimaEmail/);
  assert.match(script, /setCustomValidity/);
  assert.match(script, /Segnaposto non ammessi/);
});

test('l’identità email valida reply-to e destinatari senza spedire', async () => {
	const model = await read('includes/class-mi-modello-email.php');
	const sender = await read('includes/class-mi-spedizione-email.php');
  assert.match(model, /Nome visualizzato del mittente/);
  assert.match(model, /Indirizzo per le risposte/);
	assert.match(model, /Indirizzi interni per le email di prova/);
	assert.match(model, /In modalità Anteprima nessuna email viene inviata/);
  assert.match(model, /count\(\s*\$recipients\s*\) > 10/);
	assert.match(model, /identita_email/);
	const organization = await read('includes/class-mi-organization.php');
	assert.match(organization, /info@parrocchiasanteugenio\.it/);
	assert.match(organization, /Segreteria parrocchiale S\. Eugenio/);
	assert.match(model, /const EMAIL_SEGRETERIA = MI_Organization::EMAIL/);
	assert.match(sender, /INVIA_EMAIL_CONFERMA/);
	assert.match(sender, /\$phpmailer->Sender/);
	assert.doesNotMatch(model, /wp_mail\s*\(/);
});

test('le email riparano a capo e Markdown senza mostrare codici letterali', async () => {
	const model = await read('includes/class-mi-modello-email.php');
	const sender = await read('includes/class-mi-spedizione-email.php');
	assert.match(model, /ripara_istantanea_codifica/);
	assert.match(model, /function normalize_line_breaks/);
	assert.match(model, /testo_email_in_html/);
	assert.match(model, /rimuovi_markdown_testo/);
	assert.doesNotMatch(model, /\(\?:Quando\|Dove\|Codice iscrizione\|Stato\|Partecipazione\)/);
	assert.doesNotMatch(model, /\/nn\(\?=\[\\p\{L\}\*\]\)\/u/);
	assert.match(model, /MI_Email_Text_Renderer::normalize_body_graphics/);
	assert.match(model, /MI_Modello_Email::sanitizza_html_email/);
	assert.match(model, /Quando:\|Dove:\|Codice iscrizione:\|Stato:\|Partecipazione:/);
	assert.match(sender, /MI_Modello_Email::ripara_istantanea_codifica/);
});

test('le email non mostrano identificativi testuali o grafici', async () => {
  const model = await read('includes/class-mi-modello-email.php');
  const postType = await read('includes/class-mi-event-post-type.php');
  const sender = await read('includes/class-mi-spedizione-email.php');
  assert.doesNotMatch(postType, /QR facoltativo/);
  assert.match(model, /payload_qr/);
  assert.match(model, /'modalita' => 'NONE'/);
  assert.match(sender, /identificativo/);
  assert.match(sender, /Normalizza prima di azzerare i metadati dell’identificativo/);
  assert.match(model, /Rimuove solo la riga che contiene esattamente il codice ordine interno/);
  assert.match(model, /preg_quote\( \$order_code/);
  assert.doesNotMatch(sender, /preg_replace\( '\/\^Codice/);
  assert.doesNotMatch(model, /buyer_email/);
});

test('il QR grafico usa una libreria locale MIT senza servizi esterni', async () => {
  const shortcode = await read('includes/class-mi-shortcode.php');
  const service = await read('includes/class-mi-registration-service.php');
  const script = await read('assets/public.js');
  const library = await read('assets/qrcode-generator-2.0.4.js');
  const licence = await read('assets/qrcode-generator-LICENZA-MIT.txt');
  assert.match(shortcode, /qrcode-generator-2\.0\.4\.js/);
  assert.match(service, /identifier_display/);
  assert.match(script, /createSvgTag/);
  assert.match(script, /window\.qrcode/);
  assert.match(library, /qrcode/);
  assert.match(licence, /Copyright \(c\) 2009 Kazuhiko Arase/i);
  assert.match(licence, /Permission is hereby granted, free of charge/i);
  assert.match(licence, /THE SOFTWARE IS PROVIDED "AS IS"/i);
  assert.doesNotMatch(licence, /texto integrale.*in questo file/i);
  assert.doesNotMatch(script.replaceAll('http://www.w3.org/2000/svg', ''), /https?:\/\//);
});

test('la gestione economica distingue i quattro casi senza attivare riscossioni', async () => {
  const eventType = await read('includes/class-mi-event-post-type.php');
  const service = await read('includes/class-mi-registration-service.php');
  assert.match(eventType, /Nessun pagamento previsto/);
  assert.match(eventType, /Prezzo solamente informativo/);
  assert.match(eventType, /Pagamento completo richiesto/);
  assert.match(eventType, /Caparra richiesta, saldo successivo/);
  assert.match(eventType, /BANK_TRANSFER/);
  assert.match(eventType, /CARD/);
  assert.match(eventType, /CASH/);
  assert.match(service, /deposit_percentage/);
  assert.doesNotMatch(eventType, /IBAN|numero della carta|payment_url/i);
});

test('la caparra fissa del riepilogo usa la ripartizione individuale', async () => {
  const script = await read('assets/public.js');
  assert.match(script, /deposit_mode === 'FIXED'\s*\? fixedDepositEstimate\(total\)/);
  assert.match(script, /core\.fixedDepositCents\(personTotals, sharedTotal, fixed\)/);
});

test('la pubblicazione richiede una configurazione economica coerente', async () => {
  const admin = await read('includes/class-mi-admin.php');
  const script = await read('assets/admin.js');
  assert.match(admin, /valid_economic/);
  assert.match(admin, /CALCULATED/);
  assert.match(admin, /payment_methods/);
  assert.match(script, /aggiornaConfigurazioneEconomica/);
  assert.match(script, /setCustomValidity/);
  assert.match(script, /data-mi-economic-payments/);
});

test('la gratuità è visibile e compatibile soltanto con la sola iscrizione', async () => {
  const shortcode = await read('includes/class-mi-shortcode.php');
  const admin = await read('includes/class-mi-admin.php');
  const script = await read('assets/admin.js');
  assert.match(shortcode, /data-mi-step="2"(?:(?!data-mi-step="3")[\s\S])*?Dati e servizi<\/h2><p class="mi-registration__hint">I campi contrassegnati con \* sono obbligatori\.<\/p><div class="mi-registration__contact" hidden>/);
  assert.match(admin, /registration_only_price/);
  assert.match(admin, /array\(\s*'NONE',\s*'ZERO'\s*\)/);
	assert.match(admin, /“Gratuito” richiede “Nessun pagamento previsto”/);
  assert.match(script, /\['NONE', 'ZERO'\]\.includes/);
});

test('il modulo indica quando apriranno le iscrizioni future', async () => {
  const shortcode = await read('includes/class-mi-shortcode.php');
  assert.match(shortcode, /\$formatted_opens = self::formatted_event_date/);
  assert.match(shortcode, /state_message\( \$config\['state'\], \$formatted_opens, \$event \)/);
  assert.match(shortcode, /Le iscrizioni apriranno/);
});

test('il prezzo supporta una quota di partecipazione uguale per tutti', async () => {
	const eventType = await read('includes/class-mi-event-post-type.php');
	const service = await read('includes/class-mi-registration-service.php');
	const shortcode = await read('includes/class-mi-shortcode.php');
	const adminScript = await read('assets/admin.js');
	const publicScript = await read('assets/public.js');
	const portal = await read('includes/class-mi-portal.php');
	assert.match(eventType, /value="FIXED"[\s\S]*Quota di partecipazione uguale per tutti/);
	assert.match(eventType, /_mi_fixed_price_cents/);
	assert.match(service, /'FIXED' === \$event\['pricing_mode'\]/);
	assert.match(shortcode, /name="buyerEmail" type="email" maxlength="254"/);
	assert.match(shortcode, /\$buyer_email_required \? 'required ' : ''/);
	assert.match(shortcode, /autocomplete="email">/);
	assert.doesNotMatch(shortcode, /data-mi-participants-heading/);
	assert.match(shortcode, /mi-registration__availability[^>]*role="status"><span>/);
	assert.match(await read('assets/public.css'), /\.mi-focused-page \.mi-registration p\.mi-registration__availability \{ display:flex;[^}]*padding:\.9rem 1rem;[^}]*flex-direction:column;gap:\.3rem/);
	assert.match(publicScript, /legend\.textContent = singleRegistration \? 'Partecipante' : `Partecipante \$\{index \+ 1\}`/);
	assert.match(publicScript, /field\.help && field\.key !== 'birth_date'/);
	assert.match(publicScript, /revealInvalidField\(invalid\)/);
	assert.match(publicScript, /scrollIntoView\(\{ behavior:[^}]*block: 'center'/);
	assert.match(publicScript, /successHeading\.textContent = 'Iscrizione confermata'/);
	assert.match(publicScript, /Riceverai l’email di conferma a/);
	assert.match(publicScript, /L’iscrizione di \$\{confirmationName\} è stata registrata\./);
	assert.doesNotMatch(publicScript, /Iscrizione confermata\. Codice:/);
	assert.match(portal, /'_mi_privacy_policy_version'.*wp_date\( 'Y-m' \)/);
	assert.match(portal, /'_mi_privacy_consent_id'.*'privacy-' \. \$event_id/);
	assert.match(adminScript, /\['FIXED', 'CALCULATED'\]/);
	assert.match(publicScript, /fixed_price_cents/);
});

test('i metadati tecnici dei consensi non compaiono nel pannello evento', async () => {
	const eventType = await read('includes/class-mi-event-post-type.php');
	const service = await read('includes/class-mi-registration-service.php');
	assert.doesNotMatch(eventType, /<strong>Versione informativa privacy<\/strong>/);
	assert.doesNotMatch(eventType, /<strong>ID consenso privacy<\/strong>/);
	assert.doesNotMatch(eventType, /<strong>ID del consenso alle comunicazioni<\/strong>/);
	assert.match(eventType, /'privacy-' \. \$post_id/);
	assert.match(eventType, /'marketing-' \. \$post_id/);
	assert.match(service, /get_page_by_path\( 'privacy-policy' \)/);
	assert.match(service, /empty\( \$revision_config\['privacy_url'\] \)[\s\S]*ensure_published_revision\( \$event_id, true \)/);
});

test('email e cellulare dei partecipanti sono campi configurabili e validati', async () => {
	const schema = await read('includes/class-mi-field-schema.php');
	const eventType = await read('includes/class-mi-event-post-type.php');
	const script = await read('assets/public.js');
	assert.match(schema, /'email'\s*=>[\s\S]*'label'\s*=>\s*'Email'/);
	assert.match(schema, /'phone'\s*=>[\s\S]*'label'\s*=>\s*'Cellulare'/);
	assert.match(schema, /'phone'\s*=>[\s\S]*'help'\s*=>\s*''/);
	assert.match(eventType, /\$field\['help'\] \?\? ''/);
	assert.doesNotMatch(schema, /Email del partecipante|Cellulare del partecipante/);
	assert.match(schema, /mi_participant_email_invalid/);
	assert.match(schema, /mi_participant_phone_invalid/);
	assert.match(script, /\['date', 'email', 'tel'\]/);
	assert.match(script, /preparePhoneField\(buyerPhone\)/);
	assert.match(script, /if \(field\.type === 'tel'\) preparePhoneField\(input\)/);
	assert.match(script, /input\.addEventListener\('blur'/);
	assert.match(script, /fields\.filter\(\(field\) => field\.type === 'tel'\)\.forEach/);
	assert.match(script, /input\.setCustomValidity\(invalid \? message : ''\)/);
	assert.match(script, /core\.normalizePhone/);
	assert.match(script, /Inserisci un numero di cellulare completo/);
	assert.match(schema, /function normalize_phone/);
});

test('gli eventi supportano domande personalizzate e richieste particolari', async () => {
	const eventType = await read('includes/class-mi-event-post-type.php');
	const schema = await read('includes/class-mi-field-schema.php');
	const service = await read('includes/class-mi-registration-service.php');
	const activator = await read('includes/class-mi-activator.php');
	const adminScript = await read('assets/admin.js');
	const publicScript = await read('assets/public.js');
	assert.match(eventType, /Domande personalizzate/);
	assert.match(schema, /sanitize_custom_fields/);
	assert.match(adminScript, /mi-add-custom-field/);
	assert.match(eventType, /mi_special_requests_enabled/);
	assert.match(activator, /special_requests text NULL/);
	assert.match(service, /mi_special_requests_invalid/);
	assert.match(publicScript, /Richieste particolari \(facoltativo\)/);
});

test('consenso futuro e approvazioni tecniche hanno il corretto livello di interfaccia', async () => {
	const eventType = await read('includes/class-mi-event-post-type.php');
	const shortcode = await read('includes/class-mi-shortcode.php');
	const service = await read('includes/class-mi-registration-service.php');
	const publicScript = await read('assets/public.js');
	assert.match(eventType, /Chiedi al referente se desidera ricevere informazioni su eventi simili/);
	assert.match(eventType, /indirizzo email del referente sarà obbligatorio per le nuove iscrizioni/);
	assert.match(shortcode, /\$buyer_email_required = \$waitlist_email_required \|\| \$paid_email_required \|\| ! empty\( \$event\['marketing_enabled'\] \)/);
	assert.match(shortcode, /\$buyer_email_required \? 'required ' : ''/);
	assert.match(service, /\$event\['marketing_enabled'\].{0,240}! is_email\( \$buyer\['email'\] \)/s);
	assert.match(service, /\$marketing_accepted = ! empty\( \$event\['marketing_enabled'\] \) && true === \( \$payload\['marketing_accepted'\] \?\? false \);/);
	assert.doesNotMatch(eventType, /name="mi_high_impact_approved"/);
	assert.match(shortcode, /Necessaria per ricevere le comunicazioni sull’iscrizione/);
	assert.doesNotMatch(shortcode, /Necessaria per il referente di questo evento; la scelta di ricevere informazioni su eventi simili resta facoltativa/);
	assert.match(shortcode, /Desidero ricevere informazioni su eventi simili via email \(facoltativo\)/);
	assert.doesNotMatch(shortcode, /name="marketingAccepted" type="checkbox" required/);
	assert.doesNotMatch(publicScript, /marketingText|Vuoi essere avvisato delle future iniziative/);
});

test('la configurazione economica viene normalizzata prima di ogni uso', async () => {
  const eventType = await read('includes/class-mi-event-post-type.php');
  assert.match(eventType, /\$pricing_mode\s*=\s*in_array[\s\S]+update_post_meta\(\s*\$post_id,\s*'_mi_pricing_mode',\s*\$pricing_mode\s*\)/);
  assert.match(eventType, /\$economic_mode\s*=\s*in_array[\s\S]+update_post_meta\(\s*\$post_id,\s*'_mi_economic_mode',\s*\$economic_mode\s*\)/);
  assert.match(eventType, /in_array\(\s*\$economic_mode,\s*array\(\s*'FULL_PAYMENT',\s*'DEPOSIT_BALANCE'/);
});

test('i valori dei segnaposto email sono protetti in base al contesto', async () => {
  const model = await read('includes/class-mi-modello-email.php');
  assert.match(model, /renderizza_html/);
  assert.match(model, /esc_html\(\s*sanitize_text_field/);
  assert.match(model, /'html' === \$source/);
  assert.match(model, /sanitize_text_field\(\s*\(string\) \$value\s*\)/);
  const service = await read('includes/class-mi-registration-service.php');
  assert.match(service, /crea_istantanea\(\s*\$event_id,\s*\$email_values\s*\)/);
  assert.doesNotMatch(service, /array_map\(\s*'esc_html'\s*,\s*\$email_values/);
});

test('l’idempotenza viene risolta prima dello stato evento e dei limiti anti abuso', async () => {
  const service = await readFile(new URL('includes/trait-mi-registration-creation.php', root), 'utf8');
  const create = service.slice(service.indexOf('public static function create'), service.indexOf('private static function validate_selection'));
  assert.ok(create.indexOf('SELECT id, order_code, status') < create.indexOf('public_event( $event_id,'));
  assert.ok(create.indexOf("'replayed' => true") < create.indexOf('registration_time_state( $event )'));
  assert.ok(create.indexOf('if ( ! $replay_preflight )') >= 0);
  assert.ok(create.indexOf('if ( ! $replay_preflight )') < create.indexOf('consume_registration_rate_limit('));
});

test('revisioni, snapshot e consensi sono immutabili e replicati', async () => {
  const activator = await read('includes/class-mi-activator.php');
  const service = await read('includes/class-mi-registration-service.php');
  const eventType = await read('includes/class-mi-event-post-type.php');
  for (const token of ['mi_event_revisions', 'event_revision_hash', 'snapshot_json', 'privacy_consent_id', 'marketing_consent_id', 'order_options_json', 'mi_registration_events']) assert.match(activator + service, new RegExp(token));
  assert.match(eventType, /ensure_published_revision/);
  assert.match(service, /stable_json/);
  assert.match(service, /build_order_snapshot/);
	assert.match(service, /true !== \( \$payload\['privacy_accepted'\]/);
	assert.match(service, /strlen\( \$snapshot_json \) > 45000/);
  assert.match(service, /empty\( \$result\['complete'\] \)/);
});

test('l’ACL per attività è applicata alle capability meta di WordPress', async () => {
  const access = await read('includes/class-mi-access.php');
  const postType = await read('includes/class-mi-event-post-type.php');
  assert.match(access, /add_filter\( 'map_meta_cap'/);
  assert.match(access, /can_access_event\( \$event_id, \$user_id \)/);
  assert.match(access, /do_not_allow/);
  assert.match(postType, /'map_meta_cap'\s*=>\s*true/);
  assert.match(postType, /'edit_post'\s*=>\s*'edit_mi_event'/);
	assert.match(postType, /Gruppo non modificato/);
	assert.match(postType, /mi_registrations WHERE event_id/);
	assert.match((await read('includes/class-mi-admin.php')), /activity_stable/);
});

test('capienza per tipologia e partecipanti mappati sono protetti nella transazione', async () => {
  const service = await read('includes/class-mi-registration-service.php');
  const activator = await read('includes/class-mi-activator.php');
  assert.match(service, /mi_ticket_counters/);
  assert.match(service, /ticket_type_code = %s FOR UPDATE/);
  assert.match(service, /ticket_index/);
  assert.match(service, /seen_indexes/);
	assert.match(service, /ticket_slots/);
  assert.match(activator, /PRIMARY KEY \(event_id,ticket_type_code\)/);
});

test('scadenza e annullamento liberano una sola volta tutti i contatori', async () => {
  const service = await read('includes/class-mi-registration-service.php');
  const plugin = await read('includes/class-mi-plugin.php');
  const activator = await read('includes/class-mi-activator.php');
  assert.match(service, /expire_due_registrations/);
  assert.match(service, /capacity_released_at IS NULL/);
  assert.match(service, /\{\$counter_field\} >= %d/);
  assert.match(service, /cancel_registration/);
  assert.match(plugin, /mi_expire_registrations/);
  assert.match(activator, /wp_schedule_event[\s\S]+mi_expire_registrations/);
});

test('rimborsi concorrenti e codici grafici email hanno protezioni dedicate', async () => {
  const admin = await read('includes/class-mi-admin.php');
  const sender = await read('includes/class-mi-spedizione-email.php');
  const images = await read('includes/class-mi-code-image.php');
  const publicScript = await read('assets/public.js');
	const service = await read('includes/class-mi-registration-service.php');
	assert.match(service, /'EXPIRED' === \$target_status[\s\S]+payment_coverage\( \$registration \)/);
  assert.match(sender, /addStringEmbeddedImage/);
  assert.match(images, /reed_solomon/);
  assert.match(images, /barcode_svg/);
  assert.match(publicScript, /createBarcode/);
});

test('la replica Workspace è accodata dopo il commit senza bloccare la risposta', async () => {
  const service = await read('includes/class-mi-registration-service.php');
  const plugin = await read('includes/class-mi-plugin.php');
  const activator = await read('includes/class-mi-activator.php');
  assert.match(service, /'COMMIT'[\s\S]+accoda_sincronizzazione_workspace/);
  assert.match(service, /wp_schedule_single_event/);
  assert.match(service, /wp_next_scheduled/);
  assert.match(service, /sincronizza_iscrizione_workspace/);
  assert.match(plugin, /mi_sync_workspace_registration/);
  assert.match(activator, /wp_unschedule_hook\(\s*'mi_sync_workspace_registration'/);
});

test('il pannello espone e riaccoda in sicurezza una replica Workspace', async () => {
  const admin = await read('includes/class-mi-admin.php');
  const service = await read('includes/class-mi-registration-service.php');
  assert.match(admin, /admin_post_mi_retry_workspace/);
  assert.match(admin, /check_admin_referer\(\s*'mi_retry_workspace_'/);
  assert.match(admin, /MI_Access::can_access_event/);
  assert.match(admin, /Tentativi Workspace/);
  assert.match(admin, /Ultimo errore Workspace/);
  assert.match(admin, /Sincronizzata il/);
  assert.match(admin, /Riaccoda replica Workspace/);
  assert.match(admin, /Avvia aggiornamento Workspace/);
  assert.match(admin, /\$immediata\s*\? MI_Registration_Service::sincronizza_iscrizione_workspace\( \$registration_id \)\s*: MI_Registration_Service::accoda_iscrizione_workspace/);
  assert.match(service, /accoda_iscrizione_workspace/);
  assert.match(service, /wp_schedule_single_event/);
});

test('il pannello riepiloga e filtra le repliche nel perimetro accessibile', async () => {
  const admin = await read('includes/class-mi-admin.php');
  assert.match(admin, /mi_workspace_status/);
  assert.match(admin, /workspace_filter/);
  assert.match(admin, /GROUP BY workspace_status/);
  assert.match(admin, /Riepilogo repliche Workspace/);
  assert.match(admin, /Sincronizzate:/);
  assert.match(admin, /In attesa:/);
  assert.match(admin, /scope_conditions/);
  assert.match(admin, /MI_Access::event_ids/);
});

test('il registro pagamenti filtra in SQL, pagina la UI ed esporta a blocchi', async () => {
  const admin = await read('includes/class-mi-admin.php');
  assert.match(admin, /payment_where/);
  assert.match(admin, /LIMIT %d OFFSET %d/);
  assert.match(admin, /ORDER BY p\.id DESC LIMIT 500/);
  assert.match(admin, /p\.id < %d/);
  assert.match(admin, /START TRANSACTION WITH CONSISTENT SNAPSHOT, READ ONLY/);
  assert.match(admin, /payment_from/);
  assert.match(admin, /payment_to/);
  assert.match(admin, /SELECT COUNT\(\*\)/);
  assert.match(admin, /paginate_links/);
  assert.match(admin, /Riepilogo filtro/);
});

test('la lista d’attesa propone il posto con accettazione, rinuncia e scadenza sicure', async () => {
  const activator = await read('includes/class-mi-activator.php');
  const service = await read('includes/class-mi-registration-service.php');
  const admin = await read('includes/class-mi-admin.php');
  const portal = await read('includes/class-mi-portal.php');
  const email = await read('includes/class-mi-modello-email.php');
  const plugin = await read('includes/class-mi-plugin.php');
  assert.match(activator, /payment_deadline_at/);
  assert.match(activator, /waitlist_offer_token_hash char\(64\)/);
  assert.match(activator, /waitlist_offer_expiry/);
  assert.match(await read('includes/class-mi-payment-ledger.php'), /MI_Registration_Service::reopened_payment_deadline\( \$r \)/);
  assert.match(service, /promote_waitlisted_locked/);
  assert.match(service, /WAITLIST_OFFERED/);
  assert.match(service, /WAITLIST_ACCEPTED/);
  assert.match(service, /WAITLIST_DECLINED/);
  assert.match(service, /WAITLIST_OFFER_EXPIRED/);
  assert.match(service, /hash\( 'sha256', \$offer_token \)/);
  assert.match(service, /ORDER BY created_at, id FOR UPDATE/);
  assert.match(service, /'publish' !== get_post_status\( \$event_id \)/);
  assert.match(service, /participant_cancel_url/);
  assert.match(service, /expire_due_waitlist_offers/);
  assert.match(service, /Nessun pagamento richiesto prima dell.accettazione/);
  assert.match(plugin, /expire_due_waitlist_offers/);
  const shortcode = await read('includes/class-mi-shortcode.php');
  const portalScript = await read('assets/portal.js');
  assert.match(shortcode, /\$waitlist_email_required = \$event\['availability'\]\['full'\] && \$event\['waitlist_enabled'\]/);
  assert.match(portal, /data-mi-waitlist-offer/);
  assert.match(portalScript, /updateWaitlist/);
  assert.match(await read('assets/public.js'), /Richiesta inserita in lista d.attesa\. Riceverai gli aggiornamenti alla casella:/);
  assert.doesNotMatch(await read('assets/public.js'), /Richiesta inserita in lista d.attesa\. Codice:/);
  assert.match(portal, /Accetta il posto/);
  assert.match(portal, /value="DECLINE"/);
  assert.match(email, /Per ora non devi pagare né fare altro/);
  assert.match(email, /Rispondere alla proposta/);
});

test('la replica conserva i dati originali in MySQL', async () => {
  const service = await read('includes/class-mi-registration-service.php');
  assert.match(service, /SELECT id, ticket_type_code, ticket_index, first_name, last_name, extra_json/);
  assert.doesNotMatch(service, /scrub_relay_only_fields/);
});

test('la scadenza dei pagamenti usa una data e ora esplicita', async () => {
  const eventType = await read('includes/class-mi-event-post-type.php');
  const service = await read('includes/class-mi-registration-service.php');
	assert.match(eventType, /name="mi_full_payment_deadline_at" type="datetime-local"/);
	assert.match(eventType, /name="mi_deposit_payment_deadline_at" type="datetime-local"/);
	assert.match(eventType, /name="mi_balance_payment_deadline_at" type="datetime-local"/);
  assert.doesNotMatch(eventType, /name="mi_reservation_minutes"/);
  assert.match(service, /payment_deadline_at/);
  assert.match(service, /setTimezone\( new DateTimeZone\( 'UTC' \) \)/);
});

test('gli importi italiani con migliaia sono normalizzati e il nome completo è ricercabile', async () => {
  const admin = await read('includes/class-mi-admin.php');
  assert.match(admin, /parse_importo_centesimi/);
  assert.doesNotMatch(admin, /str_replace\( ',', '\.', sanitize_text_field/);
  assert.match(admin, /MI_Amount::cents/);
  assert.match(await read('includes/class-mi-amount.php'), /str_replace\( array\( '\.', ',' \), array\( '', '\.' \), \$value \)/);
  assert.equal(admin.match(/MI_Booking_Search::sql\( \$search, \$wpdb \)/g)?.length, 2);
  const search = await read('includes/class-mi-booking-search.php');
  assert.match(search, /r\.buyer_first_name,r\.buyer_last_name,r\.buyer_email,r\.buyer_phone/);
  assert.match(search, /person\.first_name,person\.last_name/);
});

test('i pagamenti Workspace possono essere riconciliati senza eco dei movimenti WordPress', async () => {
  const activator = await read('includes/class-mi-activator.php');
  const service = await read('includes/class-mi-registration-service.php');
  assert.match(activator, /origin_payment/);
  assert.doesNotMatch(service, /ELENCA_PAGAMENTI/);
  assert.match(service, /INSERT IGNORE/);
  assert.match(service, /origin_channel/);
});

test('pagamenti MySQL: portale unico, transazione e coda persistente', async () => {
 const ledger=await read('includes/class-mi-payment-ledger.php');
 const portal=await read('includes/class-mi-portal-payments.php');
 const admin=await read('includes/class-mi-admin.php');
 assert.match(ledger,/START TRANSACTION/);assert.match(ledger,/ROLLBACK/);assert.match(ledger,/COMMIT/);
 assert.match(ledger,/workspace_revision/);assert.match(ledger,/request_hash/);
 assert.match(portal,/MI_Payment_Ledger::save/);assert.doesNotMatch(portal,/MI_Workspace_Client::request/);
 assert.doesNotMatch(admin,/insert\( \$wpdb->prefix . 'mi_payments'/);
});

test('l’iscrizione conserva totale, primo versamento e saldo', async () => {
  const activator = await read('includes/class-mi-activator.php');
  const service = await read('includes/class-mi-registration-service.php');
  const admin = await read('includes/class-mi-admin.php');
  assert.match(activator, /initial_due_cents/);
  assert.match(activator, /balance_cents/);
  assert.match(service, /riepilogo_economico/);
  assert.match(service, /economic_summary/);
  assert.match(service, /'WAITLISTED'/);
  assert.match(admin, /Riepilogo economico conservato/);
});

test('il pannello e il CSV espongono gli importi economici', async () => {
  const admin = await read('includes/class-mi-admin.php');
  assert.match(admin, /Primo versamento/);
  assert.match(admin, /Saldo successivo/);
  assert.match(admin, /Totale centesimi/);
  assert.match(admin, /formatta_importo/);
  assert.match(admin, /etichetta_modalita_economica/);
});

test('il modulo conserva i calcoli economici senza mostrarli nel primo passaggio', async () => {
  const shortcode = await read('includes/class-mi-shortcode.php');
  const script = await read('assets/public.js');
  const firstStep = shortcode.match(/<section[^>]*data-mi-step="1"[\s\S]*?(?=<section[^>]*data-mi-step="2")/)?.[0];
  const review = shortcode.match(/<section[^>]*data-mi-step="3"[\s\S]*?<\/section>/)?.[0];
  assert.ok(firstStep);
  assert.doesNotMatch(firstStep, /data-mi-payment-instructions/);
  assert.match(review, /data-mi-payment-instructions hidden/);
  assert.doesNotMatch(shortcode, /Fonti ammesse/);
  assert.match(script, /renderPaymentInstructions/);
  assert.match(script, /deposit_percentage/);
  assert.match(script, /deposit_mode === 'FIXED'/);
  assert.match(script, /deposit_fixed_cents/);
  assert.match(script, /Quota da versare/);
  assert.match(script, /Puoi pagare subito con carta/);
  assert.match(script, /Caparra da versare/);
  assert.doesNotMatch(script, /stripe|paypal|checkout/i);
});

test('la caparra può essere percentuale o di importo fisso', async () => {
  const portal = await read('includes/class-mi-portal.php');
  const portalScript = await read('assets/portal.js');
  const service = await read('includes/class-mi-registration-service.php');
  const eventType = await read('includes/class-mi-event-post-type.php');
  const adminScript = await read('assets/admin.js');
  const rest = await read('includes/class-mi-rest-controller.php');
  assert.match(portal, /_mi_deposit_mode/);
  assert.match(portal, /_mi_deposit_fixed_cents/);
  const depositTemplate = await read('templates/portal-wizard.php');
  assert.match(depositTemplate, /data-mi-deposit-mode/);
  assert.match(depositTemplate, /Percentuale \(%\)/);
  assert.match(depositTemplate, /Importo fisso \(€\)/);
  assert.match(depositTemplate, /name="deposit_fixed"/);
  assert.match(service, /'FIXED'.*deposit_mode/);
  assert.match(service, /\$participant_totals/);
  assert.match(eventType, /name="mi_deposit_mode"/);
  assert.match(eventType, /_mi_deposit_fixed_cents/);
  assert.match(adminScript, /modalitaCaparra/);
  assert.match(service, /deposit_fixed_cents/);
});

test('le prenotazioni a pagamento attendono il versamento prima della conferma', async () => {
  const service = await read('includes/class-mi-registration-service.php');
  const admin = await read('includes/class-mi-admin.php');
  const script = await read('assets/public.js');
  assert.match(service, /'PENDING_PAYMENT'/);
	assert.match(service, /WHERE status = 'PENDING_PAYMENT'/);
  assert.match(service, /PAYMENT_STATUS_CHANGED/);
  assert.match(admin, /'PENDING_PAYMENT'.*'CONFIRMED'/s);
  assert.match(admin, /Da pagare/);
  assert.match(script, /Iscrizione registrata a nome di/);
	assert.match(script, /Quota totale: \$\{formatCurrency\(total\)\}\. \$\{choice\} Saldo successivo:/);
  assert.match(script, /const balance = Math\.max\(0, total - deposit\)/);
  assert.doesNotMatch(script, /in attesa di pagamento\. Totale da versare:/);
});

test('le comunicazioni descrivono il nome dell iscrizione senza chiamarlo referente', async () => {
  const emailModel = await read('includes/class-mi-modello-email.php');
  const emailSender = await read('includes/class-mi-spedizione-email.php');
  const publicScript = await read('assets/public.js');
  assert.match(emailModel, /Prenotazione a nome di:/);
  assert.doesNotMatch(emailModel, /Referente:/);
  assert.match(emailSender, /Iscrizione a nome di: Persona Esempio/);
  assert.doesNotMatch(emailSender, /Referente: Persona Esempio/);
  assert.match(emailSender, /REGISTRATION_SECRETARIAT_NOTIFICATION[\s\S]*Iscrizione a nome di:/);
  assert.match(emailModel, /Apri prenotazione/);
  assert.match(emailModel, /Apri elenco iscritti/);
  assert.match(emailModel, /Se desideri chiarimenti, puoi contattare la segreteria/);
  assert.match(emailModel, /crea_istantanea_annullamento_iscrizione_iscritto/);
  const registrationService = await read('includes/class-mi-registration-service.php');
  assert.match(registrationService, /template_type' => 'REGISTRATION_CANCELLATION'/);
  assert.match(publicScript, /line\((?:overview|summary), 'Iscrizione a nome di', buyerName\)/);
});

test('il nome storico della tipologia resta una stringa', async () => {
  const service = await read('includes/class-mi-registration-service.php');
  assert.match(service, /ticket_type_name' => \$item\['name'\][\s\S]{0,180}array\( '%d', '%s', '%s', '%d', '%d' \)/);
});

test('il riepilogo mostra i metodi di pagamento ammessi', async () => {
  const script = await read('assets/public.js');
  assert.match(script, /methods\.includes\('BANK_TRANSFER'\).*'con bonifico'/);
  assert.match(script, /methods\.includes\('CARD'\) && Boolean\(config\.payNowCardUrl\)/);
  assert.match(script, /methods\.includes\('CASH'\).*'in contanti'/);
  assert.match(script, /payment_methods \|\| \[\]/);
  assert.match(script, /later\.join/);
});

test('la replica Workspace include il riepilogo economico storico', async () => {
  const activator = await read('includes/class-mi-activator.php');
  const service = await read('includes/class-mi-registration-service.php');
  assert.match(activator, /payment_methods_json/);
  assert.match(service, /economic_mode/);
  assert.match(service, /initial_due_cents/);
  assert.match(service, /balance_cents/);
  assert.match(service, /payment_methods/);
});

test('il pannello verifica la proiezione diretta senza creare iscrizioni', async () => {
  const settings = await read('includes/class-mi-workspace-settings.php');
  const client = await read('includes/class-mi-workspace-client.php');
  assert.match(settings, /Verifica proiezione diretta/);
  assert.match(settings, /direct_projection/);
  assert.match(settings, /central_workbook/);
  assert.match(settings, /projection_pull/);
  assert.match(client, /STATO_SCHEMA/);
});

test('l’elenco e la scheda prenotazione usano una presentazione operativa e responsive', async () => {
  const admin = await read('includes/class-mi-admin.php');
  const css = await read('assets/admin.css');
  assert.match(admin, /mi-bookings-table/);
  assert.match(admin, /mi-booking-hero/);
  assert.match(admin, /mi-participants-overview/);
  assert.match(admin, /Evento gratuito/);
  assert.match(admin, /Dati dei partecipanti/);
  assert.match(css, /\.mi-responsive-table/);
  assert.match(css, /@media \(max-width: 960px\)/);
  assert.match(css, /@media \(max-width: 782px\)/);
});

test('la scheda prenotazione si apre in un popup accessibile con fallback', async () => {
  const admin = await read('includes/class-mi-admin.php');
  const script = await read('assets/admin.js');
  const css = await read('assets/admin.css');
  assert.match(admin, /data-mi-booking-open/);
  assert.match(admin, /id="mi-booking-detail"/);
  assert.match(script, /role="dialog" aria-modal="true"/);
  assert.match(script, /fetch\(link\.href/);
  assert.match(script, /DOMParser/);
  assert.match(script, /'Escape'/);
  assert.match(script, /'Tab'/);
  assert.match(script, /AbortController/);
  assert.match(script, /replaceState/);
  assert.match(script, /window\.location\.assign\(link\.href\)/);
  assert.match(css, /\.mi-booking-modal__backdrop/);
  assert.match(css, /min-height: 100vh/);
});

test('anche il portale apre la scheda prenotazione in sovrimpressione', async () => {
  const portal = await read('includes/class-mi-portal.php');
  const script = await read('assets/portal.js');
  const css = await read('assets/portal.css');
  assert.match(await read('templates/portal-management-panels.php'), /data-open-event/);
  assert.match(portal, /id="mi-portal-booking-detail"/);
  assert.match(script, /role: 'dialog', 'aria-modal': 'true', 'aria-label': 'Scheda iscrizione'/);
  assert.doesNotMatch(script, /(?:modal|loading|content)\.innerHTML\s*=/);
  assert.match(script, /fetch\(href/);
  assert.match(script, /DOMParser/);
  assert.match(script, /AbortController/);
  assert.match(script, /'Escape'/);
  assert.match(script, /'Tab'/);
  assert.match(script, /replaceState/);
  assert.match(script, /window\.location\.assign\(link\.href\)/);
	assert.match(script, /data-mi-portal-booking-previous/);
	assert.match(script, /data-mi-portal-booking-next/);
	assert.match(script, /'ArrowLeft'/);
	assert.match(script, /'ArrowRight'/);
	assert.match(script, /findIndex\(\(candidate\) => candidate\.href === link\.href\)/);
  assert.match(css, /\.mi-portal-modal__backdrop/);
	assert.match(css, /\.mi-portal-modal__nav--previous/);
	assert.match(css, /\.mi-portal-modal__nav--next/);
  assert.match(css, /min-height:100vh/);
});

test('gli eventi passati sono separati dalla vista operativa ordinaria', async () => {
  const portal = await read('includes/class-mi-portal.php');
  const css = await read('assets/portal.css');
  assert.match(portal, /mi_portal_history/);
  assert.match(portal, /Visualizza eventi passati/);
  assert.match(portal, /Torna agli eventi attuali/);
  assert.match(portal, /is_past_event/);
  assert.match(portal, /Eventi passati/);
	assert.match(portal, /event_dates_past\( \$event->ID, \$published \)/);
	assert.match(css, /\.mi-event-history-link/);
	assert.match(css, /\.mi-event-card\.is-expired \.mi-event-card__status strong/);
});

test('l’elenco iscrizioni indica l’evento selezionato', async () => {
  const script = await read('assets/portal-management.js');
  assert.match(script, /select\.selectedOptions\[0\]/);
  assert.match(script, /select\.setAttribute\('aria-label','Evento'\)/);
});

test('la ricerca iscrizioni usa la gestione corrente senza viste PHP orfane', async () => {
  const portal = await read('includes/class-mi-portal.php');
  const management = await read('includes/class-mi-portal-management.php');
  const script = await read('assets/portal-management.js');
  assert.doesNotMatch(portal, /function (portal_registrations_view|registrations_view)\(/);
  assert.match(portal, /'registrations' === \$view.*MI_Portal_Management::render/);
  assert.match(management, /data-event-select/);
  assert.match(management, /Tutti gli eventi/);
  assert.match(script, /data-all-query/);
  assert.match(script, /data-all-status/);
  assert.match(script, /data-all-more/);
});

test('la ricerca iscrizioni privilegia il campo e mantiene Cerca affiancato', async () => {
  const css = await read('assets/portal.css');
  assert.match(css, /mi-registrations-toolbar \.mi-registration-search\{[^}]*grid-template-columns:minmax\(0,3fr\) minmax\(82px,1fr\)/);
  assert.match(css, /mi-registration-search>\.mi-primary\{[^}]*width:100%/);
  assert.match(css, /@media\(max-width:520px\)[^{]*\{\.mi-registrations-toolbar \.mi-registration-search\{[^}]*grid-template-columns:minmax\(0,3fr\) minmax\(72px,1fr\)/);
});

test('i filtri cross-evento raggiungono il servizio operativo', async () => {
  const management = await read('includes/class-mi-portal-management.php');
  const script = await read('assets/portal-management.js');
  assert.match(management, /MI_Management_Service::all_people/);
  assert.match(management, /\$_POST\['status'\]/);
  assert.match(management, /data-period-select/);
  assert.match(script, /status:allStatus/);
  assert.match(script, /allStatus=e.target.value/);
});

test('i tipi personalizzati di comunicazione si aggiungono e si eliminano senza inviare email', async () => {
  const portal = await read('includes/class-mi-portal.php');
  const sender = await read('includes/class-mi-spedizione-email.php');
  const css = await read('assets/portal.css');
  assert.match(portal, /CUSTOM_COMMUNICATION_TYPES_OPTION/);
  assert.match(portal, /add_communication_type/);
  assert.match(portal, /delete_communication_type/);
  assert.match(portal, /mi_manage_all_events/);
  assert.match(portal, /I tipi di sistema non possono essere eliminati/);
  assert.match(portal, /Comunicazioni preparate senza invio/);
  assert.match(sender, /mi_custom_communication_types/);
  assert.match(sender, /\^CUSTOM_\[A-Z0-9_\]/);
  assert.match(css, /\.mi-communication-types/);
  assert.match(css, /\.mi-text-danger/);
});

test('il portale apre rapidamente le schede e riduce il lavoro fuori schermo', async () => {
  const portal = await read('includes/class-mi-portal.php');
  const script = await read('assets/portal.js');
  const css = await read('assets/portal.css');
  assert.match(portal, /HTTP_X_REQUESTED_WITH/);
  assert.match(portal, /\$is_detail_request/);
  assert.match(portal, /self::booking_detail\( absint\( \$_GET\['mi_portal_booking'\] \) \)/);
  assert.match(script, /const detailCache = miPanelCache\(/);
  assert.match(script, /detail\.cloneNode\(true\)/);
  assert.match(css, /content-visibility:auto/);
  assert.match(css, /contain-intrinsic-size:78px/);
  assert.match(css, /overscroll-behavior-inline:contain/);
  assert.match(css, /prefers-reduced-motion:reduce/);
});

test('una bozza vuota può essere cestinata e la scheda torna sempre all’elenco', async () => {
  const portal = await read('includes/class-mi-portal.php');
  const css = await read('assets/portal.css');
  assert.match(portal, /'trash_event'/);
  assert.match(portal, /'draft' !== \$event->post_status/);
  assert.match(portal, /registration_count/);
  assert.match(await read('includes/class-mi-portal-repository.php'), /SELECT COUNT\(\*\) FROM \{\$wpdb->prefix\}mi_registrations WHERE event_id=%d/);
  assert.match(portal, /wp_trash_post\( \$event_id \)/);
  assert.match(portal, /Bozza spostata nel cestino/);
  assert.match(portal, /Comprimi la scheda/);
  assert.match(portal, /aria-label="Comprimi la scheda dell’evento"/);
  assert.match(portal, /#mi-elenco-eventi/);
  assert.match(portal, /mi-event-management__back/);
  assert.match(css, /\.mi-event-management__back/);
  assert.match(css, /\.mi-event-trash/);
});

test('gli eventi annullati restano nella gestione come tessere compatte', async () => {
  const portal = await read('includes/class-mi-portal.php');
  const css = await read('assets/portal.css');
  assert.match(portal, /\$cancelled_events/);
  assert.match(portal, /_mi_event_cancelled_at/);
  assert.match(portal, /\$cancelled_events\[ \$event->ID \] \) \$current_events\[\] = \$event/);
  assert.match(portal, /is-cancelled/);
  assert.match(portal, /\$status_label = \$is_cancelled \? 'Annullato'/);
  assert.match(css, /\.mi-event-card\.is-cancelled/);
  assert.match(css, /\.mi-event-card\.is-cancelled\{height:150px;min-height:0;align-self:start/);
  assert.match(css, /\.mi-event-card\.is-cancelled \.mi-event-card__image/);
  assert.match(css, /background:var\(--danger-light, #fdecef\);color:var\(--danger, #9f1930\)/);
});

test('il wizard crea una bozza completa e mostra collegamenti espliciti', async () => {
  const portal = await read('includes/class-mi-portal.php');
  const script = await read('assets/portal.js');
  assert.match(portal, /1 di 9/);
  assert.match(portal, /name="description"/);
  assert.match(portal, /name="cover_image"/);
	assert.match(portal, /data-mi-max-bytes="2097152"/);
	assert.match(portal, /file superiore a 2 MB/);
	assert.match(portal, /massimo 2 MB/);
	assert.match(script, /L’immagine in evidenza non può superare 2 MB/);
	assert.match(script, /createImageBitmap\(file\)/);
	assert.match(script, /canvas\.toBlob\(resolve, 'image\/jpeg', \.84\)/);
	assert.match(portal, /wp_getimagesize\( \$file\['tmp_name'\] \)/);
	assert.match(portal, /20000000/);
	assert.match(portal, /catch \( Throwable \$error \)/);
  assert.match(portal, /participant_fields\[\]/);
  assert.match(portal, /participant_extra_scope/);
  assert.match(portal, /<details class="mi-additional-fields">/);
  assert.match(portal, /Ulteriori dati per alcuni eventi/);
  assert.match(portal, /array\( 'email', 'phone', 'birth_date' \)/);
  assert.match(portal, /custom_question_label\[\]/);
  assert.match(portal, /name="pricing_mode"/);
	assert.match(portal, /service_enabled\[/);
	assert.match(portal, /service_price\[/);
	assert.match(portal, /Rimborso spese generico/);
	assert.match(portal, /'scope' => 'TICKET'/);
	assert.match(script, /data-mi-service-fee/);
  assert.match(portal, /Bozza creata correttamente/);
  assert.match(portal, /Apri l’anteprima del modulo di iscrizione/);
  assert.match(script, /data-mi-review/);
  assert.match(script, /data-mi-pricing/);
  assert.match(portal, /type="datetime-local" name="starts_at"/);
  assert.match(portal, /La data di inizio non può essere precedente a oggi/);
  assert.match(portal, /start_date->format\( 'Y-m-d' \) < current_time\( 'Y-m-d' \)/);
  assert.match(portal, /\$close_date <= \$open_date/);
  assert.doesNotMatch(portal, /if \( \$close_date > \$start_date \)/);
  assert.match(script, /lateRegistrationNotice.hidden = !\(closing && start && start < closing\)/);
  assert.match(script, /data-mi-opens/);
  assert.match(script, /validateFourDigitYear/);
  assert.match(script, /enforceFourDigitYear/);
});

test('selezionare una bozza riprende il percorso guidato e conduce ad Attiva l’evento', async () => {
  const portal = await read('includes/class-mi-portal.php');
  const script = await read('assets/portal.js');
  assert.match(portal, /'draft' === \$event->post_status[\s\S]*?'mi_portal_view' => 'create'/);
  assert.match(portal, /'mi_portal_draft' => \$event->ID/);
  assert.match(portal, /name="event_id"/);
  assert.match(portal, /wp_update_post\( array\( 'ID' => \$existing_event_id/);
  assert.match(portal, /Riprendi la creazione/);
  assert.match(portal, /PROIETTA_EVENTO/);
  assert.match(portal, /_mi_operational_sheet_id/);
	assert.doesNotMatch(portal, /\[modulo_iscrizioni event=/);
	assert.match(portal, /pulsante Saldo/);
  assert.match(portal, /data-mi-operational-profile/);
  assert.match(script, /updateOvernight\(\)/);
});

test('la scheda rapida apre il wizard completo per modificare lo stesso evento attivo', async () => {
  const portal = await read('includes/class-mi-portal.php');
  assert.match(portal, /Tutti i dettagli/);
  assert.match(portal, /'mi_portal_edit' => \$event_id/);
  assert.match(portal, /array\( 'draft', 'publish', 'private' \)/);
  assert.match(portal, /\$is_draft \? 'Riprendi la creazione di' : 'Modifica'/);
  assert.doesNotMatch(portal, /Stai aggiornando lo stesso evento|Il modulo e il foglio già collegati non saranno duplicati/);
  assert.match(portal, /Immagine attuale/);
  assert.match(portal, /if \( \$is_editing \)[\s\S]*?>Salva modifiche</);
  assert.match(portal, /Modifiche salvate\./);
  assert.match(portal, /\$save->revision\(\)/);
  assert.match(await read('includes/class-mi-portal-event-save.php'), /ensure_published_revision\( \$this->id, true \)/);
  assert.match(portal, /\$result = self::prepare\( \$event_id, 'PUBBLICATO' \)/);
  assert.match(portal, /<summary>Dettagli principali<\/summary>/);
  assert.match(portal, /Link per le iscrizioni/);
  assert.match(portal, /data-mi-share=/);
  assert.match(portal, /aria-label="Condividi il link per le iscrizioni"/);
  assert.match(portal, /mi-output-link.*target="_blank"/);
  const script = await read('assets/portal.js');
	const css = await read('assets/portal.css');
	assert.match(portal, /data-mi-back-url="<\?php echo esc_url\( \$wizard_back_url \); \?>"/);
	assert.match(portal, /'mi_portal_view' => 'manage', 'mi_portal_event' => \$existing_event_id/);
	assert.match(portal, /\$full_edit_args\['mi_portal_history'\] = '1'/);
	assert.match(script, /back\.disabled = index === 0 && !backUrl/);
	assert.match(script, /index === 0 && backUrl[\s\S]*window\.location\.assign\(backUrl\)/);
  assert.match(script, /navigator\.share/);
  assert.match(script, /Le modalità di condivisione non sono disponibili/);
	assert.match(css, /\.mi-event-registration-link\{[^}]*grid-template-columns:minmax\(0,1fr\) auto 44px/);
	assert.match(css, /\.mi-event-registration-link input\{[^}]*text-overflow:ellipsis/);
	assert.doesNotMatch(css, /\.mi-event-registration-link input\{grid-column:1\/-1\}/);
	assert.match(css, /\.mi-event-registration-link\{display:flex!important;flex-wrap:nowrap!important/);
});

test('ogni tessera bozza riapre tutti i campi del percorso di creazione', async () => {
	const portal = await read('includes/class-mi-portal.php');
	const script = await read('assets/portal.js');
	assert.match(portal, /'draft' === \$event->post_status[\s\S]{0,400}'mi_portal_view' => 'create'[\s\S]{0,120}'mi_portal_draft'/);
	assert.doesNotMatch(portal, /\$edit_url = get_edit_post_link\( \$event_id/);
	assert.match(portal, /mi-event-outputs__actions[\s\S]{0,500}>Pubblica evento</);
	assert.match(portal, /mi-preview-action[\s\S]{0,300}Apri l’anteprima del modulo di iscrizione/);
	assert.doesNotMatch(portal, /Completa la bozza|La bozza è stata salvata e resta non pubblicata\./);
	assert.doesNotMatch(portal, /La bozza #/);
	assert.match(portal, /<h3>Condividi il modulo di iscrizione<\/h3>/);
	assert.match(portal, /data-mi-copy-success-label="Copiato">Copia il collegamento al foglio<\/button>/);
	assert.doesNotMatch(portal, /Mostra il collegamento al foglio/);
	assert.doesNotMatch(portal, /Inserisci il modulo nel sito|Codice da inserire nella pagina|In Divi puoi anche/);
	assert.match(script, /copyButton\.dataset\.miCopySuccessLabel[\s\S]*copyButton\.textContent/);
});

test('il dettaglio evento si apre a fisarmonica dopo la riga selezionata', async () => {
	const portal = await read('includes/class-mi-portal.php');
	const script = await read('assets/portal.js');
	const css = await read('assets/portal.css');
	assert.match(portal, /mi-event-card-shell' \. \( \$is_selected \? ' is-selected'/);
	assert.match(portal, /aria-expanded="true" aria-controls="mi-event-inline-panel-/);
	assert.match(portal, /class="mi-event-inline-panel" data-mi-event-inline-panel/);
	assert.match(script, /placeEventPanel\(inlineEventPanel, selectedCard\)/);
	assert.match(script, /Math\.abs\(lastCard\.nextElementSibling\.offsetTop - selectedTop\) < 2/);
	assert.match(script, /lastCard\.after\(panel\)/);
	assert.match(css, /\.mi-event-inline-panel\{grid-column:1\/-1/);
	assert.match(css, /\.mi-event-card-shell\.is-selected \.mi-event-card/);
	assert.match(css, /prefers-reduced-motion:reduce/);
});

test('le tessere e i moduli di modifica comunicano chiaramente apertura e salvataggio', async () => {
	const portal = await read('includes/class-mi-portal.php');
	const script = await read('assets/portal.js');
	const css = await read('assets/portal.css');
	assert.match(portal, /class="mi-event-card__toggle" aria-hidden="true"/);
	assert.match(css, /\.mi-event-card__toggle\{position:absolute;[^}]*top:8px;left:8px/);
	assert.match(css, /\.mi-event-card-shell\.is-selected \.mi-event-card__toggle\{transform:rotate\(180deg\)/);
	assert.match(portal, /data-mi-event-quick-form/);
	assert.match(portal, /data-mi-event-quick-submit/);
	assert.match(portal, /data-mi-cancel-dialog-open/);
	assert.match(portal, /class="mi-event-cancel-dialog"/);
	assert.match(portal, /rows="6"/);
	assert.match(script, /dialog\?\.showModal/);
	assert.match(script, /closest\('dialog'\)\?\.close/);
	assert.match(css, /\.mi-event-cancel-dialog\{width:min\(580px/);
	assert.match(script, /quickEventFormSnapshot/);
	assert.match(script, /addEventListener\('input', updateSubmitVisibility\)/);
	assert.match(script, /addEventListener\('change', updateSubmitVisibility\)/);
	assert.match(script, /submit\.hidden = quickEventFormSnapshot\(quickForm\) === initialSnapshot/);
	assert.match(css, /data-mi-event-quick-submit\][^{]*\{display:flex;margin-left:auto\}/);
	assert.match(css, /mi-wizard-step:last-of-type>\.mi-primary\{display:flex;margin-left:auto\}/);
	assert.match(portal, /Salvataggio in corso\. Al termine sarai riportato alla pagina Gestisci eventi\./);
	assert.doesNotMatch(portal, /data-mi-saving-status/);
	assert.match(script, /if \(action !== 'create_event'\) button\.textContent = 'Attendere, prego…'/);
	assert.match(script, /if \(!progress\.textContent\.trim\(\)\)/);
	assert.match(portal, /\$success_message = \$is_published_edit \? 'Modifiche salvate\.'/);
});

test('il portale gestisce i gruppi in una scheda dedicata e il wizard vi rimanda', async () => {
  const portal = await read('includes/class-mi-portal.php');
  const portalJs = await read('assets/portal.js');
  const css = await read('assets/portal.css');
  const emailModel = await read('includes/class-mi-modello-email.php');
  assert.doesNotMatch(portal, /name="new_group_name"/);
  assert.match(portal, /mi_portal_view', 'groups'/);
  assert.match(portal, /Crea o modifica gruppo in:[\s\S]*>Gruppi<\/a>/);
  assert.doesNotMatch(portal, /Se vuoi dare a qualcuno il compito di seguire/);
  assert.match(portalJs, /\.mi-portal-switcher/);
  assert.match(portalJs, /touchstart[\s\S]*touchend[\s\S]*window\.location\.assign/);
  assert.match(portal, /create_group', 'update_group', 'delete_group/);
  assert.match(portal, /Logo/);
  assert.match(portal, /Immagine in evidenza/);
  assert.match(portal, /2 \* MB_IN_BYTES/);
  assert.match(portal, /GROUP_TYPE/);
  assert.match(portal, /mi_manage_all_events/);
  assert.match(portal, /Email per le comunicazioni con gli iscritti/);
  assert.match(portal, /name="group_email_contact"/);
  assert.doesNotMatch(portal, /name="event_email_contact"/);
  assert.match(emailModel, /MI_Email_Style::resolve/);
  assert.match(await read('includes/class-mi-email-style.php'), /unset\( \$event\['contact_email'\], \$event\['sender_email'\] \)/);
  assert.match(portal, /name="group_email_sender"/);
  assert.match(emailModel, /'indirizzo_risposte'\s*=> \$style\['contact_email'\]/);
  assert.match(css, /\.mi-group-form-grid/);
});

test('presentazione e operatori usano testi sintetici e informazioni concrete', async () => {
  const portal = await read('includes/class-mi-portal.php') + await read('templates/portal-operators.php');
  const shortcode = await read('includes/class-mi-shortcode.php');
  const script = await read('assets/portal.js');
  assert.match(portal, /data-mi-max-lines="6"/);
  assert.doesNotMatch(portal, /Gli a capo saranno mantenuti nel modulo/);
  assert.match(portal, /self::limit_text_lines/);
  assert.match(shortcode, /wp_kses\( self::format_description\( \$event\['description'\] \), array\( 'strong' => array\(\), 'br' => array\(\) \) \)/);
  assert.match(script, /textarea\[data-mi-max-lines\]/);
  assert.match(portal, /\$selected_group_names/);
  assert.match(portal, /\$selected_event_names/);
  assert.match(portal, /'tutto il servizio'/);
  assert.doesNotMatch(portal, /si apre in una nuova scheda/);
});

test('la pubblicazione inizializza rapidamente il foglio e recupera un 404 transitorio', async () => {
  const portal = await read('includes/class-mi-portal.php');
  const client = await read('includes/class-mi-workspace-client.php');
  const projection = await read('includes/class-mi-event-projection.php');
  const direct = await readFile(new URL('../../workspace-apps-script/src/ProiezioneDiretta.gs', import.meta.url), 'utf8');
  const fogli = await readFile(new URL('../../workspace-apps-script/src/FogliOperativi.gs', import.meta.url), 'utf8');
  const segreteria = await readFile(new URL('../../workspace-apps-script/src/Segreteria.gs', import.meta.url), 'utf8');
  assert.match(projection, /'profilo_operativo'/);
  assert.match(client, /PROIETTA_EVENTO/);
  assert.match(client, /'PROIETTA_EVENTO' !== strtoupper\( \$action \)/);
  assert.match(direct, /MI_DIRECT_SHEET_/);
  assert.match(direct, /properties\.getProperty\(registryKey\)/);
  assert.match(fogli, /generaVistaOperativaIniziale_/);
  assert.match(fogli, /campiElencoOperativo_\(false\)/);
  assert.match(segreteria, /if \(includiDinamici === false\) return fields/);
});

test('la conferma replica richiede la revisione corrente e non una ricevuta precedente', async () => {
  const service = await read('includes/class-mi-registration-service.php');
  assert.doesNotMatch(service, /STATO_REPLICA_ISCRIZIONE/);
  assert.match(service, /WHERE id = %d AND workspace_revision = %d/);
  assert.match(service, /\$result\['workspace_revision'\]/);
  assert.doesNotMatch(service, /scrub_relay_only_fields/);
});

test('il comando storico di creazione gruppi Workspace non è esposto', async () => {
  const rest = await read('includes/class-mi-rest-controller.php');
  assert.doesNotMatch(rest, /CREATE_GROUP/);
  assert.doesNotMatch(rest, /create_group_from_workspace|save_group_asset_urls|sanitize_https_asset_url/);
});

test('il referente consulta stato e saldo senza esporre dati personali', async () => {
  const portal = await read('includes/class-mi-portal.php');
  const service = await read('includes/class-mi-registration-service.php');
  const email = await read('includes/class-mi-modello-email.php');
  assert.match(portal, /mi_status/);
  assert.match(portal, /public_status_view/);
  assert.match(portal, /mi_public_status/);
  assert.match(portal, /mi_status_rate_/);
  assert.match(portal, /noindex,nofollow,noarchive/);
  assert.match(service, /public_status_token/);
  assert.match(service, /hash_equals/);
  assert.doesNotMatch(service, /public_status[\s\S]{0,4000}buyer_phone/);
  assert.match(email, /Stato e saldo/);
});

test('i promemoria operativi passano dalla coda protetta e le bozze restano in anteprima', async () => {
  const activator = await read('includes/class-mi-activator.php');
  const controller = await read('includes/class-mi-rest-controller.php');
  const sender = await read('includes/class-mi-spedizione-email.php');
  const model = await read('includes/class-mi-modello-email.php');
  assert.doesNotMatch(controller, /QUEUE_OPERATIONAL_EMAILS/);
	assert.match(controller, /GET_EMAIL_MODE/);
  assert.match(controller, /verify_workspace_envelope/);
  assert.match(sender, /accoda_comunicazione_operativa/);
  assert.match(sender, /PRE_DEPARTURE_REMINDER/);
  assert.match(sender, /BALANCE_REMINDER/);
  assert.match(sender, /get_post_status\( \$event_id \).*PREVIEW/s);
	assert.match(sender, /allow_operational/);
  assert.match(sender, /communication_id/);
	assert.match(activator, /UNIQUE KEY origin_key/);
	assert.match(await read('includes/class-mi-email-outbox-write.php'), /INSERT IGNORE INTO/);
  assert.match(model, /crea_istantanea_operativa/);
});

test('la scheda evento consente modifiche sicure e annullamento con avviso', async () => {
  const portal = await read('includes/class-mi-portal.php');
  const portalJs = await read('assets/portal.js');
  const sender = await read('includes/class-mi-spedizione-email.php');
  const model = await read('includes/class-mi-modello-email.php');
  const css = await read('assets/portal.css');
  assert.match(portal, /event_management_card/);
  assert.match(portal, /mi_portal_manage_event_/);
  assert.match(portal, /confirm_cancellation/);
  assert.match(portal, /cancellation_reason/);
	assert.match(portal, /if \( \$active_count > 0 \)/);
  assert.match(portal, /MI_Registration_Service::cancel_registration/);
  assert.match(portal, /_mi_event_cancelled_at/);
  assert.match(portal, /allow_operational' => true/);
  assert.match(sender, /EVENT_CANCELLATION/);
  assert.match(model, /Evento annullato/);
  assert.match(css, /mi-event-danger/);
  assert.match(css, /mi-event-danger summary\{text-align:left\}/);
  assert.match(portal, /data-mi-selected-event/);
  assert.match(portalJs, /scrollIntoView/);
  assert.match(portalJs, /prefers-reduced-motion/);
});

test('gli esiti della gestione tornano sempre alla Segreteria eventi', async () => {
  const portal = await read('includes/class-mi-portal.php');
  assert.match(portal, /private static function redirect_result[\s\S]*?\$url = self::url\(\)/);
  assert.match(portal, /'mi_portal' => '1'[\s\S]*?'mi_portal_view' => 'manage'/);
  assert.doesNotMatch(portal.match(/private static function redirect_result[\s\S]*?\n\t\}/)[0], /wp_get_referer|home_url/);
  assert.match(portal, /Evento annullato\. Avvisi preparati:[\s\S]*?false \)/);
});

test('la ricerca cross-evento limita i risultati agli eventi accessibili del periodo', async () => {
  const management = await read('includes/class-mi-portal-management.php');
  assert.match(management, /MI_Access::can_access_event/);
  assert.match(management, /_mi_event_archived_at/);
  assert.match(management, /MI_Portal::event_dates_past/);
  assert.match(management, /\$past === \( 'past' === \$period \)/);
});

test('la ricerca iscrizioni mantiene campo e pulsante affiancati in proporzione tre a uno', async () => {
  const css = await read('assets/portal.css');
  assert.match(css, /mi-registrations-toolbar \.mi-registration-search\{[^}]*grid-template-columns:minmax\(0,3fr\) minmax\(82px,1fr\)/);
  assert.match(css, /mi-registration-search>input\{[^}]*width:100%[^}]*margin:0/);
  assert.match(css, /mi-registration-search>\.mi-primary\{[^}]*width:100%/);
});

test('le quote accessorie usano righe compatte senza grandi spazi vuoti', async () => {
  const portal = await read('includes/class-mi-portal.php');
  const script = await read('assets/portal.js');
  const css = await read('assets/portal.css');
  assert.match(css, /\.mi-service-fee,\.mi-accommodation-fee\{[^}]*grid-template-columns:minmax\(210px,360px\) minmax\(120px,180px\)[^}]*padding:\.38rem 0/);
  assert.match(css, /\.mi-event-wizard \.mi-service-fee>label,\.mi-event-wizard \.mi-accommodation-fee>label\{margin:0\}/);
  assert.match(css, /\.mi-service-fee input:not\(\[type=checkbox\]\),\.mi-event-wizard \.mi-accommodation-fee input:not\(\[type=checkbox\]\)\{[^}]*min-height:40px/);
  assert.match(portal, /bus_route_code\[\]/);
  assert.match(portal, /data-mi-add-bus-route/);
  assert.match(script, /data-mi-bus-routes/);
});

test('la scelta economica mostra le tre modalità richieste nell ordine stabilito', async () => {
  const portal = await read('includes/class-mi-portal.php');
  const start = portal.indexOf('Come sono determinate le quote?');
  const free = portal.indexOf('Iscrizione senza quote nel modulo', start);
  const fixed = portal.indexOf('Quota uguale per tutti', start);
  const services = portal.indexOf('Quote in base ai servizi scelti', start);
  const participation = portal.indexOf('Quota di partecipazione per persona', services);
  const selectEnd = portal.indexOf('</select>', start);
  const fixedPrice = portal.indexOf('name="fixed_price"', selectEnd);
  assert.ok(start >= 0 && free > start && fixed > free && services > fixed && participation > services && selectEnd > services && fixedPrice > selectEnd);
  assert.match(portal.slice(start, selectEnd), /value="ZERO"[\s\S]*Iscrizione senza quote nel modulo[\s\S]*value="FIXED"[\s\S]*Quota uguale per tutti[\s\S]*value="CALCULATED"[\s\S]*Quote in base ai servizi scelti/);
  assert.doesNotMatch(portal.slice(start, selectEnd), /Ticket|Nessuna quota base/);
});

test('Crea evento apre un wizard nuovo e non eredita la bozza precedente', async () => {
  const portal = await read('includes/class-mi-portal.php');
  assert.match(portal, /add_query_arg\( 'mi_portal_view', 'create', self::base_url\(\) \)/);
  assert.doesNotMatch(portal, /add_query_arg\( 'mi_portal_view', 'create' \)/);
});

test('il wizard non mostra la nota ridondante sull email del referente', async () => {
  const schema = await read('includes/class-mi-field-schema.php');
  assert.doesNotMatch(schema, /Può essere diversa dall’email del referente/);
});

test('la presentazione evento offre un grassetto semplice e sicuro', async () => {
  const portal = await read('includes/class-mi-portal.php');
  const script = await read('assets/portal.js');
  const shortcode = await read('includes/class-mi-shortcode.php');
  assert.match(portal, /data-mi-description-bold aria-label="Applica o togli il grassetto"/);
  assert.match(portal, /Seleziona il testo e premi B o Ctrl\+B/);
  assert.match(script, /descriptionField\.addEventListener\('keydown'/);
  assert.match(script, /before \+ '\*\*' \+ selected \+ '\*\*'/);
  assert.match(shortcode, /esc_html\( \(string\) \$description \)/);
  assert.match(shortcode, /wp_kses\( self::format_description\( \$event\['description'\] \), array\( 'strong' => array\(\), 'br' => array\(\) \) \)/);
});

test('il riepilogo finale del wizard evita dettagli superflui sulle due liste', async () => {
  const script = await read('assets/portal.js');
  assert.match(script, /Lista d’attesa per partecipare all’evento/);
  assert.doesNotMatch(script, /Attesa di un passaggio: disponibile anche se la lista d’attesa dell’evento non è attiva/);
});

test('ogni sistemazione dispone di un costo che entra nelle opzioni economiche', async () => {
  const portal = await read('includes/class-mi-portal.php');
  const script = await read('assets/portal.js');
  const css = await read('assets/portal.css');
  assert.match(portal, /name="accommodation_price\[/);
  assert.match(portal, /\$accommodation_options\[\] = self::wizard_merge_existing_option\(\s*\$existing_by_code,\s*\$option_code,[^;]*'scope' => 'TICKET'[^;]*\$accommodation_price/s);
  assert.match(portal, /\$priced_options = array_merge\( \$unmanaged_options, \$accommodation_options, \$service_options, \$extra_services \)/);
  assert.match(script, /data-mi-accommodation/);
  assert.match(css, /\.mi-accommodation-fee/);
});

test('il wizard mostra soltanto i costi coerenti con il tipo di evento', async () => {
  const portal = await read('includes/class-mi-portal.php');
  const script = await read('assets/portal.js');
  const pricingStart = portal.indexOf('Come sono determinate le quote?');
  const pricingEnd = portal.indexOf('</select>', pricingStart);
  const pricingSelect = portal.slice(pricingStart, pricingEnd);
  assert.ok(pricingStart >= 0 && pricingEnd > pricingStart);
  assert.match(pricingSelect, /Iscrizione senza quote nel modulo[\s\S]*Quota uguale per tutti[\s\S]*Quote in base ai servizi scelti/);
  assert.match(portal, /data-mi-fixed-price[\s\S]*name="fixed_price"/);
  assert.match(portal, /Quota di partecipazione per persona[\s\S]*Si aggiunge alle quote dei servizi scelti e si applica a ogni iscritto/);
  assert.match(portal.match(/Modalità di pagamento richiesta<select[\s\S]*?<\/select>/)[0], /PRICE_ONLY[\s\S]*Prezzo solo informativo/);
  assert.match(portal, />Unica soluzione<\/option>[\s\S]*>Caparra e saldo<\/option>/);
  assert.match(script, /servicePricingNodes\.forEach\(\(node\) => \{ node\.hidden = pricing\.value !== 'CALCULATED'; \}\)/);
  assert.match(script, /fixedFee\.hidden = pricing\.value !== 'FIXED'/);
  assert.match(script, /participationFee\.hidden = pricing\.value !== 'CALCULATED'/);
  assert.match(script, /economicLabel\.hidden = !paidEvent/);
});

test('la rinuncia all alloggio è una spunta esplicita separata dalle sistemazioni', async () => {
  const script = await read('assets/public.js');
  const css = await read('assets/public.css');
  assert.match(script, /text\.textContent = 'Non mi serve alloggio'/);
  assert.match(script, /data-mi-no-accommodation/);
  assert.match(script, /if \(checkbox\.checked\) choices\.querySelectorAll\('\[data-mi-choice-group="alloggio"\]'\)/);
  assert.match(script, /if\(choiceGroup==='alloggio'&&input\.checked\)/);
  assert.match(script, /!declined && !choices\.some/);
  assert.match(script, /noAccommodation: Boolean/);
  assert.match(css, /\.mi-registration__no-accommodation\{[^}]*grid-column:1\/-1/);
});

test('il modulo pubblico raggruppa semanticamente le sole opzioni previste del partecipante', async () => {
  const script = await read('assets/public.js');
  const css = await read('assets/public.css');
  assert.match(script, /const participantOptions = \(config\.event\.options \|\| \[\]\)\.filter\(\(option\) => option\.scope === 'TICKET'\)/);
  assert.match(script, /appendParticipantOptionGroups\(grid, participantOptions, previous, index\)/);
  assert.match(script, /const serviceGroups = document\.createElement\('div'\)/);
  assert.match(script, /if \(serviceGroups\.childElementCount\) grid\.append\(serviceGroups\)/);
  assert.match(script, /const definitions = \[\['alloggio', 'Alloggio'\], \['supplemento', 'Supplementi'\], \['trasferimento', 'Trasferimenti'\], \['pasti', 'Pasti'\], \['altro', 'Altro'\]\]/);
  assert.match(script, /if \(!groupOptions\.length\) return/);
  assert.match(script, /document\.createElement\('fieldset'\)/);
  assert.match(script, /document\.createElement\('legend'\)/);
  assert.match(script, /fieldset\.dataset\.miServiceGroup = groupCode/);
  assert.match(script, /code === 'colazione' \|\| code\.startsWith\('assicurazione-'\) \|\| category === 'supplemento'/);
  assert.match(script, /code\.startsWith\('pullman'\) \|\| category === 'pullman' \|\| category === 'trasferimento'/);
  assert.match(script, /code === 'pranzo' \|\| \['pranzo', 'pasto', 'pasti'\]\.includes\(category\)/);
  assert.match(script, /previous\.options\?\.\[option\.code\] \|\| '0'/);
  assert.match(script, /Boolean\(previous\.noAccommodation\)/);
  assert.match(css, /\.mi-registration__service-group\{[^}]*grid-column:1\/-1/);
  assert.match(css, /@media \(max-width:640px\)\{\.mi-registration__service-options\{grid-template-columns:1fr\}/);
});

test('le opzioni pubbliche usano una presentazione leggera con nome e prezzo separati', async () => {
  const script = await read('assets/public.js');
  const css = await read('assets/public.css');
  assert.match(script, /originalName\.replace\(\/\^Alloggio/);
  assert.match(script, /originalName\.replace\(\/\^Pullman/);
  assert.match(script, /descriptor\.textContent = 'Pullman'/);
  assert.match(script, /price\.className = 'mi-registration__option-price'/);
  assert.match(css, /\.mi-registration__service-group\{[^}]*border:0[^}]*border-top:1px solid/);
  assert.match(css, /\.mi-registration__option-price\{white-space:nowrap/);
  assert.match(css, /\.mi-registration \[data-service-category\]\{border-left:0;background:#fff\}/);
});

test('la conferma multipersona anticipa il riepilogo e richiude il dettaglio dei costi', async () => {
  const script = await read('assets/public.js');
  const css = await read('assets/public.css');
  assert.match(script, /participantCosts\.length > 1 && total > 0/);
  assert.match(script, /title\.textContent = 'Riepilogo dell’iscrizione'/);
  assert.match(script, /heading\.textContent = `\$\{cost\.participant\.firstName\} \$\{cost\.participant\.lastName\}`/);
  assert.match(script, /amount\.className = 'mi-registration__booking-amount'/);
  assert.match(script, /amount\.textContent = formatCurrency\(cost\.subtotal\)/);
  assert.match(script, /offeredSeats === 1 \? 'posto' : 'posti'/);
  assert.match(script, /Offre \$\{offeredSeats\}/);
  assert.match(script, /amountCents\(travel\.price\)/);
  assert.match(script, /riceverà.*da ciascun passeggero che accetterà il passaggio/);
  assert.match(script, /compactDescription\(cost\)/);
  assert.match(script, /detailsSummary\.textContent = 'Dettaglio dei costi'/);
  assert.match(script, /line\(parent, 'Totale iscrizione'/);
  assert.match(script, /line\(parent, 'Caparra da versare'/);
  assert.match(script, /line\(parent, 'Saldo successivo'/);
  assert.match(css, /\.mi-registration__booking-overview/);
  assert.match(css, /\.mi-registration__booking-overview li\{display:grid;grid-template-columns:minmax\(0,1fr\) auto/);
  assert.match(css, /\.mi-registration__booking-totals/);
  assert.match(css, /\.mi-registration__cost-details/);
  assert.match(script, /specialRequestsInput\.rows = 2/);
  assert.match(css, /\.mi-registration__special-requests textarea\{min-height:60px;resize:vertical\}/);
  assert.match(css, /\.mi-registration__special-requests\{display:block;width:min\(100%,560px\);margin:1rem auto 1\.25rem\}/);
});

test('la scelta senza passaggio descrive l esito delle persone rimaste senza auto', async () => {
  const script = await read('assets/travel.js');
  assert.match(script, /party\.length > 1 \? 'Parteciperanno solo le persone che avranno un passaggio'/);
  assert.match(script, /party\.length > 1 \? 'Parteciperanno comunque e si organizzeranno diversamente'/);
});

test('il conducente registra la partenza anche viaggiando con soli accompagnatori', async () => {
  const script = await read('assets/travel.js');
  assert.match(script, /driving && \(offeringSeats \|\| party\.length > 1\)/);
  assert.match(script, /priceField\.hidden = !offeringSeats/);
  assert.match(script, /Il conducente e gli accompagnatori viaggeranno insieme/);
});

test('la scheda iscritto omette i controlli economici della prenotazione', async () => {
  const service = await read('includes/class-mi-management-service.php');
  const script = await read('assets/portal-management.js');
  const admin = await read('includes/class-mi-admin.php');
  assert.match(service, /function visible_special_requests/);
  assert.match(service, /\$booking\['is_free_event'\]/);
  assert.match(service, /! \$booking\['is_free_event'\] && MI_Portal_Payments::allowed/);
  assert.match(script, /— Scheda iscritto/);
  assert.doesNotMatch(script, /Registra un pagamento/);
  assert.doesNotMatch(script, /Registra un movimento/);
  assert.match(admin, /'special_requests' => ''/);
});

test('la scheda iscritto segnala gli altri partecipanti senza azioni sulla prenotazione', async () => {
  const script = await read('assets/portal-management.js');
  const css = await read('assets/portal-management.css');
  assert.match(script, /const companions=b\.participants\.filter/);
  assert.match(script, /Iscritto insieme con <strong>/);
  assert.doesNotMatch(script, /data-cancel-registration/);
  assert.match(script, /selectedPerson\?\[selectedPerson\]:\[\]/);
  assert.match(css, /\.mi-detail-back/);
});

test('stampa ed esportazione seguono la scelta dei dati del report', async () => {
  const script = await read('assets/portal-management.js');
  const css = await read('assets/portal-management.css');
  assert.match(script, /<details data-export-settings>[\s\S]*?<\/details><div class="mi-booking-detail__actions" data-report-actions>/);
  assert.match(css, /\[data-report-actions\][^{]*\{[^}]*justify-content:flex-end[^}]*margin:12px 0 0/);
});

test('la scheda raggruppa i servizi presenti e la creazione prevede le assicurazioni', async () => {
  const script = await read('assets/portal-management.js');
  const publicScript = await read('assets/public.js');
  const portal = await read('includes/class-mi-portal.php');
  const fields = await read('includes/class-mi-field-schema.php');
  assert.match(script, /function participantOptionsGroups/);
  assert.match(script, /\['alloggio','Alloggio'\],\['supplemento','Supplementi'\],\['trasferimento','Trasferimenti'\],\['pranzo','Pasti'\],\['altro','Altro'\]/);
  assert.match(script, /code==='colazione'\|\|code\.startsWith\('assicurazione-'\)/);
  assert.match(script, /replace\(\/\\s\*\[—–\]\\s\*\/g,' - '\)/);
  assert.match(script, /participantOptionsGroups\(p\.options,b\.option_definitions\)/);
  assert.match(script, /const selectedOptions=selectedOptionGroups\?/);
  assert.match(portal, /'colazione' => 'Colazione'/);
  assert.match(portal, /'assicurazione-disdetta' => 'Assicurazione disdetta'/);
  assert.match(portal, /'assicurazione-sanitaria' => 'Assicurazione sanitaria'/);
  assert.match(portal, /'Pullman - ' \. \$route_label/);
  assert.match(fields, /'label' => 'Data rilascio documento identità'/);
  assert.match(publicScript, /field\.key === 'document_issue_date' \? 'Data rilascio documento identità' : field\.label/);
  assert.doesNotMatch(publicScript, /Data di rilascio del documento d’identità/);
});

test('le date dei partecipanti vengono validate prima di lasciare la scheda', async () => {
  const publicScript = await read('assets/public.js');
  assert.match(publicScript, /if \(field\.type === 'date'\)/);
  assert.match(publicScript, /input\.min = localDateWithYearOffset\(futureDate \? 0 : -120\)/);
  assert.match(publicScript, /input\.max = localDateWithYearOffset\(futureDate \? 20 : 0\)/);
  assert.match(publicScript, /fields\.find\(\(field\) => field\.willValidate && !field\.validity\.valid\)/);
  assert.match(publicScript, /if \(invalid\) \{ revealInvalidField\(invalid\); return false; \}/);
});

test('le categorie aggiuntive distinguono supplementi e trasferimenti', async () => {
  const services = await read('includes/class-mi-extra-services.php');
  const publicScript = await read('assets/public.js');
  assert.match(services, /'supplemento'/);
  assert.match(services, /'trasferimento'/);
  assert.match(services, /'Supplementi'/);
  assert.match(services, /'Trasferimenti'/);
  assert.match(publicScript, /startsWith\('assicurazione-'\) \? 'supplemento'/);
});

test('la scheda partecipante resta sobria, compatta e senza dicitura richiesto', async () => {
  const script = await read('assets/portal-management.js');
  const style = await read('assets/portal-management.css');
  assert.doesNotMatch(script, /\(richiesto\)/);
  assert.match(style, /form\[data-person\] fieldset\{[^}]*border:1px solid #c9d3e1[^}]*box-shadow:none/);
  assert.match(style, /form\[data-person\] label\{[^}]*font-weight:500/);
  assert.match(style, /form\[data-person\] :is\(input,select,textarea\)\{[^}]*border-radius:var\(--radius-control,10px\)/);
  assert.match(style, /form\[data-person\]\+form\[data-person\]\{[^}]*border-top:1px solid #dce3ec/);
});

test('le domande personalizzate sono distinte dai dati anagrafici nel modulo pubblico', async () => {
  const publicScript = await read('assets/public.js');
  const publicCss = await read('assets/public.css');
  assert.match(publicScript, /filter\(field => !String\(field\.key \|\| ''\)\.startsWith\('custom_'\) &&/);
  assert.match(publicScript, /const answerFields = participantFields\.filter/);
  assert.match(publicScript, /answers\.className = 'mi-registration__answers'/);
  assert.match(publicScript, /answersLegend\.textContent = 'Domande per la partecipazione'/);
  assert.match(publicScript, /answers\.append\(answersLegend, answersGrid\)/);
  assert.match(publicScript, /configuredParticipantQuestion\(field, previous\.fields\?\.\[field\.key\] \|\| '', index, allRequired \|\| index === 0\)/);
  assert.match(publicScript, /if \(requiredScope && field\.required\) return response/);
  assert.match(publicScript, /details\.className = 'mi-registration__optional-question'/);
  assert.match(publicScript, /summary\.textContent = question/);
  assert.match(publicScript, /details\.open = null !== value/);
  assert.match(publicCss, /\.mi-registration__answers\{[^}]*border-top:1px solid/);
  assert.match(publicCss, /\.mi-registration__answers-grid\{grid-template-columns:1fr/);
  assert.match(publicCss, /\.mi-registration__optional-question>summary\{[^}]*cursor:pointer/);
  assert.match(publicCss, /\.mi-registration__optional-question-answer textarea\{min-height:60px;resize:vertical\}/);
});

test('il riepilogo di un evento gratuito mostra soltanto il nome dell iscrizione', async () => {
  const publicScript = await read('assets/public.js');
  const publicCss = await read('assets/public.css');
  assert.match(publicScript, /summary\.classList\.toggle\('is-free', total === 0\)/);
  assert.match(publicScript, /if \(travelPending\(\) && total !== 0\)[\s\S]*pendingTravelNote = travel\.fallback === 'REQUIRED'[\s\S]*Richiesta di passaggio in attesa · Partecipazione subordinata al passaggio[\s\S]*freeRegistrationText\.textContent = `Iscrizione di \$\{buyerName\}`[\s\S]*freeRegistration\.append\(document\.createElement\('br'\), document\.createTextNode\(pendingTravelNote\.trimStart\(\)\)\)[\s\S]*summary\.append\(freeRegistration\);[\s\S]*return;/);
  assert.match(publicCss, /\.mi-registration__confirmation-summary\.is-free/);
});

test('l’esito distingue lo stato dell’iscrizione e resta visibile fino a Termina', async () => {
  const publicScript = await read('assets/public.js');
  const publicCss = await read('assets/public.css');
  assert.match(publicScript, /successHeading\.textContent = 'Iscrizione confermata'/);
  assert.match(publicScript, /successMessage\.append\('Riceverai l’email di conferma a '\)/);
  assert.match(publicScript, /emailAddress\.textContent = confirmationEmail/);
  assert.match(publicScript, /'PENDING_PAYMENT' \? 'Iscrizione ricevuta'/);
  assert.match(publicScript, /Riferimento: /);
  assert.match(publicScript, /finish\.textContent = 'Termina'/);
  assert.match(publicScript, /if \(paymentLink\) completionActions\.append\(paymentLink\)[\s\S]*completionActions\.append\(finish\)/);
  assert.doesNotMatch(publicScript, /La pagina successiva si aprirà automaticamente tra|completionTimer/);
  assert.doesNotMatch(publicScript, /mi-registration__pay-now-notice/);
  assert.match(publicCss, /\.mi-registration__success \{[^}]*font-weight: 400/);
  assert.match(publicCss, /\.mi-registration__completion-actions\{display:flex;flex-direction:column;align-items:stretch/);
  assert.match(publicCss, /@media\(min-width:768px\)\{\.mi-registration__completion-actions\{flex-direction:row;align-items:center;justify-content:space-between/);
});

test('il cambio servizi non richiede né mostra un motivo', async () => {
  const script = await read('assets/portal-management.js');
  const service = await read('includes/class-mi-management-service.php');
  assert.doesNotMatch(script, /Vuoi annotare il motivo/);
  assert.doesNotMatch(script, /data-change-options[^;]+textarea name="reason"/);
  assert.match(script, /const change=\{participant_id:Number\(f\.dataset\.changeOptions\),options,reason:''\}/);
  assert.match(script, /request\('options_preview',[\s\S]*await ask\(message,'Salva servizi'\)[\s\S]*await mutate\('change_options',change\)/);
  assert.match(service, /'reason' => sanitize_textarea_field\( \$data\['reason'\] \)/);
  assert.doesNotMatch(service, /Indica il motivo della variazione/);
});

test('la scheda iscritto non espone il riepilogo economico della prenotazione', async () => {
  const script = await read('assets/portal-management.js');
  assert.doesNotMatch(script, /data-booking-economics>/);
  assert.match(script, /data-adjust-due[\s\S]*participant_id/);
});

test('le presenze si registrano in blocco soltanto per i gruppi con rapporto annuale', async () => {
  const script = await read('assets/portal-management.js');
  const portal = await read('includes/class-mi-portal-management.php');
  const service = await read('includes/class-mi-management-service.php');
  assert.match(script, /data-group-attendance/);
  const panels = await read('templates/portal-management-panels.php');
  assert.match(portal, /templates\/portal-management-panels\.php/);
  assert.match(panels, /data-attendance-select-all>Seleziona tutti/);
  assert.match(panels, /data-attendance-clear-all>Deseleziona tutti/);
  assert.match(script, /attendanceForm\(root, result\.people, esc\)/);
  assert.match(panels, /<template data-mi-panel="attendance-row">\s*<tr>[^]*?data-attendance-state/);
  assert.match(script, /const name = esc\(person\.name\)/);
  assert.doesNotMatch(script, /attendancePanel\.innerHTML/);
  for (const [, key] of script.matchAll(/panelFragment\(root, '([a-z-]+)'\)/g)) {
    const view = key === 'annual-report' ? await read('includes/class-mi-attendance-report.php') : panels;
    assert.equal(view.split('data-mi-panel="' + key + '"').length, 2, key);
  }
  assert.match(script, /attendance_bulk/);
  assert.match(portal, /'attendance_bulk' === \$operation/);
  assert.match(service, /function save_attendance_bulk/);
  assert.match(service, /_mi_annual_attendance_report/);
});

test('presenze: i nomi restano testo anche con virgolette e segnaposto', async () => {
  const script = await read('assets/portal-management.js');
  const panels = await read('templates/portal-management-panels.php');
  const row = panels.match(/data-mi-panel="attendance-row">\s*(<tr>.*?<\/tr>)/)[1];
  const body = {};
  const fragment = (_, key) => key === 'attendance-form' ? {querySelector: () => body} : {
    firstElementChild: {outerHTML: row, querySelector: () => ({options: [{value: 'UNRECORDED'}]})}
  };
  const render = Function('panelFragment', script.match(/const esc = v => .*;/)[0] +
    script.slice(script.indexOf('  function attendanceForm'), script.indexOf('  const crewScript')) +
    'return people => attendanceForm(null, people, esc)')(fragment);
  render([{id: 42, name: 'A & "B" <C> {{id}} $&'}]);
  assert.equal(body.innerHTML.split('A &amp; &quot;B&quot; &lt;C&gt; {{id}} $&amp;').length, 4);
  assert.match(body.innerHTML, /data-attendance-person="42"/);
  render([]);
  assert.equal(body.innerHTML, '');
});

test('anteprima foglio: valori letterali, ordine colonne e dati originali', async () => {
  const script = await read('assets/portal-management.js');
  const panels = await read('templates/portal-management-panels.php');
  const row = panels.match(/data-mi-panel="sheet-row">(<tr>.*?<\/tr>)/)[1];
  const body = {};
  const render = Function('preview', 'row', 'changes', script.match(/const esc = v => .*;/)[0] +
    script.slice(script.indexOf("preview.querySelector('tbody').innerHTML = changes.map"),
      script.indexOf('content.replaceChildren(preview)')));
  const change = Object.freeze({order_code: 'A&B', number: 0, key: 'Nota', before: null, after: '<b>{{number}} $&'});
  render({querySelector: () => body}, row, [change]);
  assert.equal(body.innerHTML, '<tr><td>A&amp;B</td><td>0</td><td>Nota</td><td></td><td>&lt;b&gt;{{number}} $&amp;</td></tr>');
});

test('il formato in euro del portale conserva segni, centesimi e separatori', async () => {
  const script = await read('assets/portal-management.js');
  const format = Function(script.match(/let euroFormatter;[\s\S]*?\n  };/)[0] + 'return money;')();
  for (const cents of [null, undefined, 0, -1, 1, 123, -10000, 123456789, '2010']) {
    assert.equal(format(cents), (Number(cents || 0) / 100).toLocaleString('it-IT', {style:'currency', currency:'EUR'}));
  }
});

test('anteprima cambio camera: importi nulli, zero, differenza negativa e nomi letterali', async () => {
  const script = await read('assets/portal-management.js');
  const panels = await read('templates/portal-management-panels.php');
  const list = {}, body = {};
  const preview = {querySelector: selector => selector === 'ul' ? list : body};
  const fragment = (_, key) => key === 'change-preview' ? preview : {
    firstElementChild: {outerHTML: panels.split('data-mi-panel="' + key + '">')[1].split('</template>')[0]}
  };
  const render = Function('panelFragment', 'money', script.match(/const esc = v => .*;/)[0] +
    script.slice(script.indexOf('function fillPanel'), script.indexOf('function attendanceForm')) +
    'return renderAccommodationPreview;')(fragment, String);
  render(null, {replaceChildren: node => assert.equal(node, preview)}, {
    people: [{name: '<Ada> {{code}}', code: 'A', before_type: 'Singola', after_type: 'Doppia', after_room: 'D1'}],
    orders: [{code: 'A', before_total: 500, after_total: 400, delta: -100, paid: 400, due: 0, refund: null}]
  });
  assert.match(list.innerHTML, /&lt;Ada&gt; {{code}}.*senza codice → <strong>D1/);
  assert.equal(body.innerHTML, '<tr><th scope="row">A</th><td>500</td><td>400</td><td>-100</td><td>400</td><td>0</td><td>Da verificare</td></tr>');
});

test('prospetto individuale: residuo, credito, rimborso e attribuzione incerta', async () => {
  const script = await read('assets/portal-management.js');
  const panels = await read('templates/portal-management-panels.php');
  const panelFragment = (_, key) => ({
    firstElementChild: {outerHTML: panels.split('data-mi-panel="' + key + '">')[1].split('</template>')[0]}
  });
  const renderer = Function('panelFragment', 'position', 'root', 'b', 'money',
    script.match(/const esc = v => .*;/)[0] +
    script.slice(script.indexOf('function fillPanel'), script.indexOf('function attendanceForm')) +
    script.slice(script.indexOf('const amounts = !b.is_free_event'), script.indexOf('if (!b.is_free_event) {', script.indexOf('const amounts = !b.is_free_event'))) +
    'return economics;');
  const position = {quotes_known: true, payments_known: true};
  const render = renderer(panelFragment, position, null, {}, String);
  const person = {total: 300, paid: 200, balance: 100, credit: 0};
  assert.match(render(person), /Residuo<\/dt><dd>100/);
  assert.match(render({...person, credit: 25}), /Credito da restituire<\/dt><dd>25/);
  assert.match(render(person, true), /Rimborso da registrare<\/dt><dd>200/);
  position.payments_known = false;
  assert.match(render(person, true), /Da attribuire.*Rimborso da verificare<\/dt><dd>Da verificare/);
  assert.match(render(null), /Importi individuali non disponibili/);
});

test('numeri camera: disponibilità, scambi, primo vuoto e doppie a inventario', async () => {
  const script = await read('assets/portal-management.js');
  const choices = Function('rooms', 'editableRooms', 'stocked',
    script.slice(script.indexOf('function availableNumbers(prefix)'), script.indexOf('function roomOptions(typeCode')) +
    'return availableNumbers;');
  const rooms = [
    {code: 'D1', occupied: 2, available: 0, config: 'DM'},
    {code: 'D3', occupied: 1, available: 1, config: 'DS'},
    {code: 'D4', occupied: 0, available: 2},
  ];
  assert.deepEqual(choices(rooms, new Set(), false)('D'), [2,3,4,5]);
  const editable = new Set(['D1']);
  assert.deepEqual(choices(rooms, editable, false)('D'), [1,2,3,4,5]);
  assert.deepEqual(choices(rooms, editable, true)('DM'), ['D1','D4']);
  assert.deepEqual(choices(rooms, editable, true)('DS'), ['D3','D4']);
  assert.deepEqual(choices([], editable, false)('S'), [1]);
});

test('camere, stampa e filtri seguono la nuova gerarchia operativa', async () => {
  const script = await read('assets/portal-management.js');
  const css = await read('assets/portal-management.css');
  const service = await read('includes/class-mi-management-service.php');
  const panels = await read('templates/portal-management-panels.php');
  assert.match(panels, /data-room-mode="assign"/);
  assert.match(panels, /data-room-mode="change"/);
  assert.match(panels, /Assegna stanze/);
  assert.match(panels, /Cambia tipo di abitazione/);
  assert.match(script, /mi-room-section-copy[\s\S]*Gestione camere[\s\S]*Assegna o modifica le camere/);
  assert.match(script, /\[\['ordinal','N\.'\]/);
  assert.match(script, /features\.rooms\?\[\['room','Stanza'\]\]/);
  assert.match(script, /allServices\]\.sort\(\(a,b\)=>String\(a\[1\]\.name\)\.localeCompare/);
  assert.match(script, /const requestedRoomCode=person=>/);
  assert.match(script, /data\.room_types\?\.\[option\.code\]/);
  assert.match(script, /x\.room\|\|requestedRoomCode\(x\)\|\|'—'/);
  assert.match(script, /badge\.textContent=label/);
  assert.match(script, /if\(label!=='Partecipante'\)/);
  assert.doesNotMatch(script, /missing\.push\('Camera da assegnare'\)/);
  assert.match(panels, /<tr class="mi-participant-row" data-open=/);
  assert.match(panels, /tabindex="0" aria-label="Apri la scheda di/);
  assert.match(panels, /mi-participant-chevron" aria-hidden="true">›/);
  assert.match(script, /b\.matches\('\.mi-participant-row,\.mi-all-person'\)&&e\.target\.closest\('a,button,input,select,textarea,label'\)/);
  assert.match(script, /\['Enter',' '\]\.includes\(e\.key\)/);
  assert.match(css, /\.mi-participant-row\{cursor:pointer/);
  assert.match(css, /\.mi-participant-row:is\(:hover,:active,:focus-visible\)/);
  assert.match(css, /\.mi-participant-chevron\{display:none/);
  assert.match(css, /@media\(max-width:600px\)\{\.mi-management \.mi-participant-chevron\{display:inline\}\}/);
  assert.match(script, /mi-scroll-hint mi-scroll-hint--bottom/);
  assert.match(script, /viewport\.scrollHeight-viewport\.scrollTop-viewport\.clientHeight/);
  assert.match(css, /\.mi-scroll-hint--bottom\{[^}]*linear-gradient/);
  assert.match(css, /\.mi-scroll-hint\[hidden\]\{display:block!important;opacity:0\}/);
  assert.match(panels, /mi-all-person mi-all-person--openable/);
  assert.match(script, /\.mi-all-person\[data-open\]/);
  assert.doesNotMatch(script, /mi-all-person[\s\S]{0,500}>Gestisci<\/button>/);
  assert.match(css, /\.mi-all-person--openable\{[^}]*cursor:pointer/);
  assert.doesNotMatch(css, /\.mi-participant-table button\[data-open\]/);
  assert.match(css, /\.mi-participant-table tbody tr\{height:48px\}/);
  assert.match(css, /\.mi-participant-table tbody td\{padding-top:2px;padding-bottom:2px;[^}]*vertical-align:middle/);
  assert.match(panels, /mi-room-assignment-actions mi-room-sticky-actions/);
  assert.match(script, /data-accommodation-action-status/);
  const confirmationBinding = script.indexOf('confirmButton.onclick=');
  assert.ok(confirmationBinding > script.indexOf('const previewButton=changeForm.querySelector'));
  assert.ok(confirmationBinding < script.indexOf("content.querySelector('[data-list]').insertAdjacentHTML('beforebegin','<details data-room-inventory>"));
  assert.equal(script.match(/confirmButton\.onclick=/g)?.length, 1);
  assert.match(panels, /data-preview-accommodation[\s\S]*data-confirm-accommodation hidden/);
  assert.match(css, /\.mi-management \.mi-room-sticky-actions \{[\s\S]*position: sticky;[\s\S]*bottom: max\(10px, env\(safe-area-inset-bottom, 0px\)\);/);
  assert.match(css, /@media \(max-height:420px\) \{\s*\.mi-management \.mi-room-sticky-actions \{ position:static \}/);
  assert.match(css, /details\[data-room-section\]\{overflow:visible;overflow:clip\}/);
  assert.match(css, /details\[data-room-section\]\{[^}]*border-left:5px solid var\(--navy/);
  assert.match(css, /\.mi-room-section-chevron/);
  assert.match(service, /foreach \( self::room_types\(\) as \$code => \$type \)[\s\S]*\$selected = array_values\( array_filter\( \$all/);
  assert.match(service, /if \( count\( \$selected \) !== \$capacity \) continue/);
  assert.match(service, /\$groups = array\( \$selected \)/);
});

test('la variazione distingue checkbox dei servizi e assegnazione della sistemazione', async () => {
  const script = await read('assets/portal-management.js');
  const service = await read('includes/class-mi-management-service.php');
  assert.match(script, /Cambia servizi e sistemazione/);
  assert.match(script, /!Object\.prototype\.hasOwnProperty\.call\(b\.room_types\|\|\{\},o\.code\)/);
  assert.match(script, /name="accommodation_type"/);
  assert.match(service, /combined_assignment_plan/);
  assert.match(service, /Per cambiare alloggio o camera usa Cambia sistemazione/);
  assert.match(service, /\$options = array_merge\( array_values\( array_filter\( \$current_options/);
});

test('lo storico servizi mostra soltanto differenze reali senza quantità unitaria', async () => {
  const script = await read('assets/portal-management.js');
  assert.match(script, /function optionChangeText\(change\)/);
  assert.match(script, /if\(oldQuantity===newQuantity\)return ''/);
  assert.match(script, /if\(!oldQuantity\)return 'Aggiunto: '\+esc\(name\)/);
  assert.match(script, /if\(!newQuantity\)return 'Rimosso: '\+esc\(name\)/);
  assert.match(script, /optionHistory\.length\)content\.insertAdjacentHTML/);
});

test('la tessera evento mostra il logo del gruppo quando disponibile', async () => {
  const portal = await read('includes/class-mi-portal.php');
  const css = await read('assets/portal.css');
  assert.match(portal, /group_logo_url\( \$activity_id, 'thumbnail' \)/);
  assert.match(portal, /mi-event-card__group-logo/);
  assert.match(portal, /mi-event-card__date[\s\S]*mi-event-card__group-logo/);
  assert.match(css, /\.mi-event-card__date \.mi-event-card__group-logo\{position:absolute;/);
  assert.match(css, /\.mi-event-card__date \.mi-event-card__group-logo\{bottom:12px;z-index:1;width:30px;height:30px/);
});

test('la copertina della tessera riempie il riquadro senza deformarsi', async () => {
  const css = await read('assets/portal.css');
  assert.match(css, /\.mi-event-card__image\{position:relative;align-self:stretch;flex:0 0 105px;line-height:0;scrollbar-gutter:auto\}/);
  assert.match(css, /\.mi-event-card__image>img:not\(\.mi-event-card__group-logo\)\{position:absolute;inset:0/);
  assert.match(css, /object-fit:cover;object-position:center/);
});

test('gli eventi gratuiti non mostrano riferimenti economici nella conferma', async () => {
  const portal = await read('includes/class-mi-portal.php');
  const script = await read('assets/portal.js');
  const model = await read('includes/class-mi-modello-email.php');
	const service = await read('includes/class-mi-registration-service.php');
	const sender = await read('includes/class-mi-spedizione-email.php');
	const balance = await read('includes/class-mi-public-balance.php');
  assert.match(portal, /data-mi-email-free-placeholders/);
  assert.match(portal, /data-mi-email-paid-placeholders/);
  assert.match(script, /removeFreePaymentEmailReferences/);
  assert.match(script, /paymentEmailPlaceholders/);
  assert.match(script, /freeEvent = pricing\.value === 'ZERO'/);
  assert.match(model, /rimuovi_riferimenti_pagamento_gratuito/);
  assert.match(model, /'_mi_pricing_mode'/);
	assert.match(service, /\$economic_summary\['total_cents'\] > 0/);
	assert.match(sender, /unset\( \$istantanea\['status_url'\] \)/);
	assert.match(balance, /Per questo evento non è previsto alcun pagamento/);
	assert.match(portal, /\$free_result/);
	assert.match(portal, /Controlla iscrizione/);
	const balanceTemplate = await read('templates/public-balance.php');
	const balanceCss = await read('assets/public-balance.css');
	assert.match(balanceTemplate, /esc_html\( \$config\['siteName'\]/);
	assert.doesNotMatch(balanceTemplate, /S\. Eugenio|Banca Profilo/);
	assert.match(balanceTemplate, /Servizi e saldo/);
	assert.match(balanceCss, /--mi-ink:var\(--mi-ui-primary,#151b38\)/);
  for (const placeholder of ['{{ordine.riepilogo_economico}}', '{{pagamento.istruzioni}}', '{{pagamento.scadenza}}', '{{pagamento.causale}}']) {
    assert.match(model, new RegExp(placeholder.replace(/[{}]/g, '\\$&')));
  }
});

test('il wizard distingue salvataggio, anteprima e pubblicazione', async () => {
  const portal = await read('includes/class-mi-portal.php');
  const shortcode = await read('includes/class-mi-shortcode.php');
  const activator = await read('includes/class-mi-activator.php');
  const script = await read('assets/portal.js');
  const css = await read('assets/portal.css');
  assert.match(portal, /if \( \$is_editing \)[\s\S]*?>Salva modifiche<\/button>[\s\S]*?Crea la bozza e vai ad Attiva l’evento/);
  assert.match(portal, /Crea la bozza e vai ad Attiva l’evento/);
	assert.match(portal, /Visualizza anteprima/);
	assert.match(portal, /Apri l’anteprima del modulo di iscrizione/);
	assert.match(portal, /class="mi-preview-action">[\s\S]*<\/a><\/span>/);
	assert.match(css, /\.mi-preview-action\{display:flex/);
	assert.match(portal, /Vuoi personalizzare il testo dell’email di conferma iscrizione\?/);
	assert.match(portal, /name="confirmation_email_subject"/);
	assert.match(portal, /name="confirmation_email_text"/);
	assert.match(portal, /MI_Modello_Email::salva_testo_portale/);
	assert.match(script, /renderConfirmationPreview/);
	assert.match(script, /data-mi-confirmation-text/);
	assert.match(css, /\.mi-confirmation-email\{/);
  assert.match(portal, /mi_portal_outputs/);
  assert.match(portal, /draft_configuration_complete/);
  assert.match(portal, /draft_initial_step/);
  assert.match(portal, /data-mi-initial-step/);
  assert.match(portal, /event_outputs_panel/);
  assert.match(portal, /update_post_meta\( \$event_id, '_mi_ticket_types'/);
  assert.match(portal, /#mi-produzioni-evento/);
  assert.match(portal, /id="mi-produzioni-evento"[^>]*data-mi-event-outputs/);
  const portalScript = await read('assets/portal.js');
  assert.match(portalScript, /eventOutputs\.scrollIntoView/);
	assert.doesNotMatch(portal, />Crea e collega il foglio Google</);
	assert.doesNotMatch(portal, /Salva e continua la produzione|Produci pulsante e foglio Google/);
	assert.match(portal, /Link per le iscrizioni/);
	assert.match(portal, /Collegamento per il pulsante Saldo/);
	assert.match(portal, />Apri <span/);
	assert.doesNotMatch(portal, /Codice e indicazioni per WordPress e Divi/);
  assert.match(portal, /_mi_registration_url/);
  assert.match(portal, /_mi_balance_url/);
	assert.match(portal, /update_post_meta\( \$event_id, '_mi_registration_url', esc_url_raw\( \$registration_url \) \)/);
	assert.match(portal, /update_post_meta\( \$event_id, '_mi_balance_url', esc_url_raw\( \$balance_url \) \)/);
  assert.match(shortcode, /function url_iscrizione/);
  assert.match(shortcode, /function mostra_pagina_iscrizione_pubblica/);
	assert.match(portal, /publish_event_portal/);
	assert.match(portal, />Pubblica evento</);
	assert.match(portal, /prepara_produzioni_workspace\( \$event_id, 'BOZZA' \)/);
	assert.match(portal, /\$result = self::prepare\( \$event_id, 'PUBBLICATO' \)/);
  assert.match(portal, /\$save->revision\(\)/);
  assert.match(await read('includes/class-mi-portal-event-save.php'), /ensure_published_revision\( \$this->id, true \)/);
  assert.match(activator, /mi_registration_manager[\s\S]*mi_publish_events/);
});

test('gli eventi senza copertina ereditano anche l’immagine in evidenza del gruppo', async () => {
  const portal = await read('includes/class-mi-portal.php');
  const service = await read('includes/class-mi-registration-service.php');
  assert.match(service, /\$event_thumbnail_id \?: \( \$group_cover_id \?: \$activity_thumbnail_id \)/);
  assert.match(service, /\$external_group_cover \?: \$external_group_logo/);
  assert.match(portal, /function group_cover_url/);
  assert.match(portal, /get_post_thumbnail_id\( \$activity_id \)/);
  assert.match(portal, /self::group_cover_url\( \$activity_id, 'thumbnail' \)/);
});

test('le tessere evento espongono azioni coerenti nel menu a tre puntini', async () => {
  const portal = await read('includes/class-mi-portal.php');
  const script = await read('assets/portal.js');
  const css = await read('assets/portal.css');
  assert.match(portal, /mi-event-card-menu/);
  assert.match(portal, /Elimina bozza/);
  assert.match(portal, /Elimina questa bozza/);
  assert.match(portal, /mi-draft-resume__delete/);
  assert.match(portal, /Annulla evento/);
  assert.match(portal, /value="archive_event"/);
  assert.match(portal, /Evento annullato spostato nello storico/);
  assert.match(portal, /_mi_event_archived_at/);
  assert.match(script, /mi-event-card-menu\[open\]/);
  assert.match(css, /\.mi-event-card-menu/);
	assert.match(portal, /<span aria-hidden="true">⋮<\/span>/);
	assert.match(css, /\.mi-event-card-menu>summary\{display:flex;width:30px;height:30px/);
});

test('il portale apre le schede evento in modo progressivo e senza query duplicate', async () => {
  const portal = await read('includes/class-mi-portal.php');
  const script = await read('assets/portal.js');
  const css = await read('assets/portal.css');
  assert.match(portal, /mi_portal_event_panel/);
  assert.match(portal, /data-mi-event-open/);
  assert.match(portal, /event_management_card\( \$selected, \$active_count, \$registration_count \)/);
  assert.match(await read('includes/class-mi-portal-repository.php'), /SELECT COUNT\(\*\) AS total_count,SUM\(CASE WHEN status IN/);
  assert.match(script, /fetchEventPanel/);
  assert.match(script, /eventPanelCache/);
  assert.match(script, /pointerenter/);
  assert.match(script, /Apro la scheda dell’evento/);
  assert.match(css, /\.mi-event-inline-panel--loading/);
});

test('la vista gruppi calcola i conteggi eventi con una sola query aggregata', async () => {
  const portal = await read('includes/class-mi-portal.php');
  const groupsView = portal.slice(portal.indexOf('private static function groups_view'), portal.indexOf('private static function operators_view'));
  assert.match(groupsView, /group_event_counts/);
  const repository = await read('includes/class-mi-portal-repository.php');
  assert.match(repository, /COUNT\(DISTINCT p\.ID\) AS event_count/);
  assert.match(repository, /GROUP BY CAST\(pm\.meta_value AS UNSIGNED\)/);
  assert.doesNotMatch(groupsView, /\$event_count = count\( get_posts/);
});

test('l interfaccia degli operatori mostra soltanto l ambito pertinente al ruolo', async () => {
  const portal = await read('includes/class-mi-portal.php') + await read('templates/portal-operators.php');
  const script = await read('assets/portal.js');
  assert.match(portal, /'mi_registration_manager'\s*=>\s*'Gestore iscrizioni/);
  assert.match(portal, /'mi_group_manager'\s*=>\s*'Gestore gruppo/);
  assert.match(portal, /'mi_assigned_event_manager'\s*=>\s*'Gestore evento/);
  assert.match(portal, /data-mi-operator-form/);
  assert.match(portal, /data-mi-operator-groups/);
  assert.match(portal, /data-mi-operator-events/);
  assert.match(portal, /Eventi in corso assegnati/);
  assert.match(script, /role\.value === 'mi_group_manager'/);
  assert.match(script, /role\.value === 'mi_assigned_event_manager'/);
  assert.match(script, /groups\.hidden = !usesGroups/);
  assert.match(script, /events\.hidden = !usesEvents/);
});

test('il portale allinea Ricordami e affida la pulizia al servizio coordinato', async () => {
  const portal = await read('includes/class-mi-portal.php');
  const activator = await read('includes/class-mi-activator.php');
  const css = await read('assets/portal.css');
  assert.match(portal, /Nome utente per l’accesso/);
  assert.match(css, /\.mi-portal-login \.login-remember label\{display:inline-flex;align-items:center/);
  assert.match(portal, /function purge_trashed_drafts/);
  assert.doesNotMatch(portal, /30 \* DAY_IN_SECONDS/);
  assert.match(await read('includes/class-mi-event-deletion.php'), /pre_delete_post/);
  assert.match(activator, /wp_schedule_event\( time\(\) \+ DAY_IN_SECONDS, 'daily', 'mi_pulisci_bozze_cestinate' \)/);
  assert.match(activator, /wp_unschedule_hook\( 'mi_pulisci_bozze_cestinate' \)/);
});

test('il controllo saldo può essere limitato all evento del pulsante', async () => {
  const portal = await read('includes/class-mi-portal.php');
  const service = await read('includes/class-mi-registration-service.php');
  assert.match(portal, /'mi_status' => 'balance', 'evento' => \$event_id/);
  assert.match(service, /public_status\( \$order_code, \$email = '', \$token = '', \$event_id = 0 \)/);
  assert.match(service, /registration\['event_id'\].*\$event_id/);
});

test('la coerenza temporale impedisce nuove scadenze passate e segnala quelle già presenti', async () => {
  const portal = await read('includes/class-mi-portal.php');
	const portalScript = await read('assets/portal.js');
  assert.match(portal, /La chiusura delle iscrizioni non può essere precedente a questo momento\./);
	assert.doesNotMatch(portal, /La chiusura delle iscrizioni non può essere successiva all.inizio dell.evento\./);
  assert.match(portal, /\$is_expired = self::registration_deadline_passed\( \$closes_at \)/);
  assert.match(portal, /dal /);
  assert.match(portal, /current_time\( 'Y-m-d\\TH:i' \)/);
	assert.match(portalScript, /validateWizardRelations = updateDateLimits/);
	assert.match(portalScript, /const formatItalianDateInput = \(field\) =>/);
	assert.match(portalScript, /field\.value\.replace\(\/\\D\/g, ''\)\.slice\(0, 12\)/);
	assert.match(portalScript, /allDateFields\.forEach\(\(field\) => \{[\s\S]*?formatItalianDateInput\(field\); enforceFourDigitYear\(field\); updateDateLimits\(\)/);
	assert.match(portalScript, /parseLocalDateTime/);
	assert.match(portalScript, /dateFields\.forEach[\s\S]*field\.addEventListener\('input',[\s\S]*updateDateLimits\(\)/);
	assert.match(portalScript, /form\.addEventListener\('submit',[\s\S]*validateWizardRelations\(\)/);
});

test('il percorso guidato limita le persone comprese in una prenotazione', async () => {
	const portal = await read('includes/class-mi-portal.php');
	const portalScript = await read('assets/portal.js');
	const publicScript = await read('assets/public.js');
	const service = await read('includes/class-mi-registration-service.php');
	assert.match(portal, /Quante persone può comprendere un’iscrizione\?/);
	assert.match(portal, /name="booking_limit_mode" value="ONE"/);
	assert.match(portal, /name="booking_limit_mode" value="MULTIPLE"/);
	assert.match(portal, /name="max_per_order" min="2" max="20"/);
	assert.match(portal, /'max_per_order' => \$max_per_order/);
	assert.match(portal, /data-mi-max-per-order/);
	assert.match(portalScript, /updateBookingLimit/);
	assert.match(portalScript, /Massimo per iscrizione:/);
	assert.match(service, /\$item_quantity > \(int\) \$allowed\[ \$code \]\['max_per_order'\]/);
  assert.match(publicScript, /max: input\.getAttribute\('max'\) \|\| input\.dataset\.miTicketMax/);
});

test('il wizard usa i selettori data e ora e valida gli anni', async () => {
  const portal = await read('includes/class-mi-portal.php');
  const script = await read('assets/portal.js');
  const css = await read('assets/portal.css');
  const wizardStart = portal.indexOf('<form class="mi-event-wizard"');
  assert.notEqual(wizardStart, -1);
  const wizard = portal.slice(wizardStart);
  assert.equal((wizard.match(/type="datetime-local" name="(?:opens_at|closes_at|starts_at|ends_at)"/g) || []).length, 4);
  assert.doesNotMatch(wizard, /placeholder="gg\/mm\/aaaa hh:mm"/);
  assert.match(portal, /function valid_portal_date/);
  assert.match(portal, /function normalize_portal_date/);
  assert.match(portal, /anno di quattro cifre/);
  assert.match(script, /enforceFourDigitYear/);
  assert.match(script, /slice\(0, 4\)/);
  assert.match(script, /parseLocalDateTime/);
  assert.match(script, /dieci anni nel futuro/);
  assert.match(portal, /modify\( '\+10 years' \)/);
  assert.match(css, /\.mi-event-wizard input:not\(\[type=checkbox\]\):not\(\[type=radio\]\)/);
  assert.match(css, /fieldset\[data-mi-participant-scope\]>\.mi-check>input\[type=radio\]\{flex:0 0 18px;width:18px;height:18px;margin:0\}/);
});

test('la Segreteria eventi gestisce operatori, ruoli, gruppi, password e sospensione', async () => {
  const portal = await read('includes/class-mi-portal.php');
  const access = await read('includes/class-mi-access.php');
  const css = await read('assets/portal.css');
  assert.match(portal, /mi_portal_view', 'operators'/);
  assert.match(portal, /self::can_manage_module_users\(\)[\s\S]*>Operatori</);
  assert.match(portal, /function handle_operator_action/);
  assert.match(portal, /wp_insert_user/);
  assert.match(portal, /wp_update_user/);
  assert.match(portal, /operator_password/);
  assert.match(portal, /_mi_activity_scope/);
  assert.match(portal, /_mi_event_scope/);
  assert.match(portal, /_mi_access_suspended/);
  assert.match(portal, /mi_registration_manager[\s\S]*mi_group_manager[\s\S]*mi_assigned_event_manager/);
  assert.match(access, /wp_authenticate_user/);
  assert.match(access, /function block_suspended_user/);
  assert.match(css, /\.mi-operator-card/);
});

test('i tre ruoli del modulo ricevono capability e ambiti distinti', async () => {
  const activator = await read('includes/class-mi-activator.php');
  const access = await read('includes/class-mi-access.php');
  const eventType = await read('includes/class-mi-event-post-type.php');
  assert.match(activator, /'mi_registration_manager'[\s\S]*'mi_manage_all_events'[\s\S]*'mi_manage_module_users'/);
  assert.match(activator, /'mi_group_manager'[\s\S]*'mi_create_events'/);
  assert.match(activator, /'mi_assigned_event_manager'[\s\S]*'caps'\s*=>\s*\$common/);
  assert.match(activator, /function migrate_legacy_roles/);
  assert.match(activator, /remove_role\( \$legacy_role \)/);
  assert.match(access, /mi_assigned_event_manager[\s\S]*_mi_event_scope/);
  assert.match(eventType, /'create_posts'\s*=>\s*'mi_create_events'/);
});

test('le azioni sensibili verificano capability e ambito sul server', async () => {
  const portal = await read('includes/class-mi-portal.php');
  const access = await read('includes/class-mi-access.php');
  assert.match(portal, /cancel_participant_portal[\s\S]*current_user_can\( 'mi_manage_events' \)[\s\S]*MI_Access::can_access_event/);
  assert.match(portal, /function handle_event_management_action[\s\S]*current_user_can\( 'mi_manage_events' \)[\s\S]*MI_Access::can_access_event/);
  assert.match(portal, /function handle_communication_action[\s\S]*can_manage_communications\(\)[\s\S]*MI_Access::can_access_event/);
  assert.match(portal, /function can_manage_communications[\s\S]*current_user_can\( 'mi_manage_communications' \)/);
  assert.match(portal, /\$required_capability = \$existing_event_id \? 'mi_manage_events' : 'mi_create_events'/);
  assert.match(portal, /Scegli un gruppo organizzatore accessibile\./);
  assert.match(access, /function event_ids[\s\S]*mi_assigned_event_manager[\s\S]*_mi_event_scope/);
  assert.match(access, /scope_event_list[\s\S]*\$scope = self::event_ids\( \$user_id \)[\s\S]*post__in/);
});

test('il normale accesso WordPress non viene sostituito dalla Segreteria', async () => {
  const access = await read('includes/class-mi-access.php');
  const portal = await read('includes/class-mi-portal.php');
  assert.match(portal, /name="mi_portal_action" value="accedi_portale"/);
  assert.doesNotMatch(portal, /wp_login_form\(/);
  assert.match(access, /wp_validate_redirect\( \(string\) \$requested, '' \)/);
  assert.match(access, /false !== strpos\( \$destinazione_richiesta, 'mi_portal=1' \)/);
  assert.match(access, /return \$redirect_to;/);
  assert.doesNotMatch(access, /return MI_Portal::url\(\);/);
});

test('la Segreteria autentica nella propria pagina senza usare wp-login.php', async () => {
  const portal = await read('includes/class-mi-portal.php');
  const css = await read('assets/portal.css');
  assert.match(portal, /'accedi_portale' === \$action/);
  assert.match(portal, /function gestisci_accesso_portale/);
  assert.match(portal, /check_admin_referer\( 'mi_accesso_portale', 'mi_portal_nonce' \)/);
  assert.match(portal, /wp_signon\(/);
  assert.match(portal, /user_can\( \$utente, 'mi_portal_access' \)/);
  assert.match(portal, /set_transient\( \$key[\s\S]*15 \* MINUTE_IN_SECONDS/);
  assert.match(portal, /hash_hmac\( 'sha256'/);
  assert.doesNotMatch(portal, /wp_login_form\(/);
  assert.match(css, /\.mi-portal-login__form/);
});

test('un evento gratuito nasconde realmente pernottamento e quote accessorie', async () => {
  const script = await read('assets/portal.js');
  const css = await read('assets/portal.css');
  assert.match(script, /node\.hidden = pricing\.value !== 'CALCULATED'/);
  assert.match(css, /\.mi-event-wizard \[hidden\]\{display:none!important\}/);
  assert.match(script, /const active = servicePricing && overnight\.checked && accommodation\.checked/);
  assert.match(script, /const active = pricing\?\.value === 'CALCULATED' && service\.checked/);
  assert.match(script, /serviceUpdaters\.forEach/);
});

test('il riepilogo finale nasconde Continua e riporta al campo non valido', async () => {
  const script = await read('assets/portal.js');
  assert.match(script, /next\.hidden = index === steps\.length - 1/);
  assert.match(script, /form\.elements[\s\S]*field\.validity[\s\S]*invalidStep[\s\S]*invalid\.reportValidity/);
});

test('l email non duplica il codice e il collegamento apre la prenotazione nel proprio evento', async () => {
	const model = await read('includes/class-mi-modello-email.php');
	const sender = await read('includes/class-mi-spedizione-email.php');
	const portal = await read('includes/class-mi-portal.php');
	const balance = await read('includes/class-mi-public-balance.php');
	const balanceScript = await read('assets/public-balance.js');
	assert.doesNotMatch(sender, /<strong>Codice:<\/strong>/);
	assert.doesNotMatch(model, /\? 'Codice: ' \./);
	assert.doesNotMatch(model, /\$item_quantity \. ' × '/);
	assert.match(model, /1 === \$item_quantity \? \$name : \$item_quantity \. ' partecipanti — ' \. \$name/);
	assert.match(portal, /'evento' => \$event_id, 'ordine'/);
	assert.match(portal, /public_status\( \$code, '', sanitize_text_field[\s\S]*\$requested_event \)/);
	const repository = await read('includes/class-mi-portal-repository.php');
	assert.match(portal, /\$repo->verified_booking\( \$verified\['order_code'\], \$verified_event \)/);
	assert.match(portal, /\$repo->active_participants\( \$registration\['id'\] \)/);
	assert.match(repository, /WHERE order_code=%s AND event_id=%d LIMIT 1/);
	assert.match(repository, /get_results[\s\S]*SELECT id,first_name,last_name[\s\S]*registration_id=%d[\s\S]*status='ACTIVE'[\s\S]*ORDER BY id/);
	assert.match(portal, /'people' => \$prefill_people/);
	assert.match(portal, /\$verified_event = absint\( \$verified\['event_id'\] \)/);
	assert.match(portal, /MI_Public_Balance::render\( \$verified_event, \$prefill \)/);
	assert.match(balance, /public static function render\( \$event, \$prefill = array\(\) \)/);
	assert.match(balance, /'prefill' => \$prefill/);
	assert.match(balance, /'people' => array_map/);
	assert.match(balanceScript, /async function loadPrefilledBooking/);
	assert.match(balanceScript, /MIBalance\.prefill\?\.people/);
	assert.match(balanceScript, /person\.candidate = Number\(source\.row\)/);
	assert.match(balanceScript, /await lookupPersona\(card, person\.index\)/);
});

test('la gestione usa Cognome Nome e ricorda per evento le colonne del report', async () => {
  const script = await read('assets/portal-management.js');
  const service = await read('includes/class-mi-management-service.php');
  const attendance = await read('includes/class-mi-attendance-report.php');
  assert.match(script, /personName = person => \[person\?\.last_name,person\?\.first_name\]/);
  assert.match(script, /localStorage\.getItem\('mi-report-columns:'\+event\)/);
  assert.match(script, /localStorage\.setItem\('mi-report-columns:'\+event/);
  assert.match(service, /'name' => trim\( \( \$person\['last_name'\]/);
  assert.match(attendance, /\$person\['last_name'\] \. ' ' \. \$person\['first_name'\]/);
});

test('il riepilogo servizi e la barra operativa restano compatti', async () => {
  const script = await read('assets/portal-management.js');
  const portal = await read('includes/class-mi-portal-management.php');
  const css = await read('assets/portal-management.css');
  assert.match(script, /<div data-person-services>/);
  assert.doesNotMatch(script, /Servizi individuali delle persone ammesse/);
  assert.doesNotMatch(script, /Le opzioni della prenotazione restano separate/);
  assert.match(script, /service\.people\+' '\+\(service\.people===1\?'persona':'persone'\)/);
  assert.match(await read('templates/portal-management-panels.php'), />Inserisci nuova iscrizione</);
  assert.match(script, /content\.replaceChildren\(summary\)/);
  assert.match(script, /appendLines\(events, person\.events\)/);
  assert.match(portal, /mi-refresh-icon[\s\S]*mi-refresh-label/);
  assert.match(css, /@media\(max-width:640px\)[\s\S]*\.mi-refresh-label\{display:none\}/);
  assert.match(css, /\.mi-participant-room-code\+td\{padding-left:3px\}/);
});

test('il dettaglio costi di servizi e saldo è una fisarmonica chiusa inizialmente', async () => {
	const template = await read('templates/public-balance.php');
	const script = await read('assets/public-balance.js');
	const css = await read('assets/public-balance.css');
	assert.match(template, /<details id="breakdownBox">\s*<summary>Dettaglio dei costi<\/summary>/);
	assert.doesNotMatch(template, /<details id="breakdownBox" open/);
	assert.match(script, /breakdownBox\.style\.display='block'/);
	assert.doesNotMatch(script, /breakdownBox\.open\s*=\s*true/);
	assert.match(css, /#breakdownBox summary/);
	assert.match(css, /#breakdownBox\[open\] summary/);
});

test('la configurazione locale dei pagamenti viene validata e importata nel database', async () => {
	const balance = await read('includes/class-mi-public-balance.php');
	assert.match(balance, /public-balance-config\.json/);
	assert.match(balance, /MI_IBAN::valid\( \$iban \)/);
	assert.match(balance, /esc_url_raw[\s\S]*array\( 'https' \)/);
	assert.match(balance, /update_option\( 'mi_public_balance_payment', \$defaults, false \)/);
});

test('solo l amministratore può aggiornare IBAN e pagina carta dal pannello', async () => {
	const admin = await read('includes/class-mi-admin.php');
	assert.match(admin, /add_submenu_page[\s\S]*Dati per i pagamenti[\s\S]*manage_options[\s\S]*mi-payment-settings/);
	assert.match(admin, /admin_post_mi_save_payment_settings/);
	assert.match(admin, /save_payment_settings[\s\S]*current_user_can\( 'manage_options' \)[\s\S]*check_admin_referer\( 'mi_save_payment_settings' \)/);
	assert.match(admin, /wp_parse_url\( \$card_url, PHP_URL_SCHEME \)/);
	assert.match(admin, /'cardUrl' => \$card_url[\s\S]*self::store_setting\( 'mi_public_balance_payment', \$payment \)/);
	assert.match(admin, /function store_setting[\s\S]*update_option\( \$key, \$value, false \);\s*return get_option\( \$key \) === \$value/);
	assert.match(admin, /Non vengono richiesti né conservati dati delle carte/);
});

test('il riepilogo servizi indica dove effettuare le variazioni', async () => {
  const script = await read('assets/portal-management.js');
  assert.match(script, /Per modificare i servizi \(colazione, assicurazione, pullman…\)/);
  assert.match(script, /<strong>Gestisci → Cambia servizi e sistemazione<\/strong>/);
  assert.match(script, /<strong>Gestione camere → Cambia tipo di abitazione<\/strong>/);
});

test('Sincronizza resta disponibile nel riepilogo anche per i fogli in sola lettura', async () => {
  const portal = await read('includes/class-mi-portal-management.php');
  const script = await read('assets/portal-management.js');
  assert.match(portal, /data-sheet-sync hidden>Importa modifiche dal foglio<\/button>/);
  assert.match(script, /sheetSyncButton\.addEventListener\('click',syncSheet\)/);
  assert.match(script, /sheetSyncButton\.hidden=!sheetButton\|\|sheetButton\.hidden/);
  assert.match(script, /updateSheetSyncVisibility\(ticket,event\)/);
});

test('il restyling resta circoscritto alla Segreteria eventi e conserva le etichette di ruolo', async () => {
  const portal = await read('includes/class-mi-portal.php');
  const style = await read('assets/portal.css');
  const managementStyle = await read('assets/portal-management.css');
  const script = await read('assets/portal.js');
  const management = await read('assets/portal-management.js');
  assert.match(portal, /<main class="mi-portal" data-mi-portal-scope="reserved">/);
  assert.match(portal, />Eventi<\/a>/);
  assert.match(portal, />Iscrizioni<\/a>/);
  assert.match(portal, /aria-current="page"/);
  assert.match(style, /\[data-mi-portal-scope="reserved"\]\s*\{[\s\S]*--portal-primary:/);
  assert.match(script, /mi-portal-switcher\[aria-label="Segreteria eventi"\]/);
  assert.match(script, /portal\.dataset\.miPortalScope='reserved'/);
  assert.match(management, /globalThis\.crypto\?\.randomUUID/);
  assert.match(management, /header\.classList\.add\('mi-sortable-heading'\)/);
  assert.doesNotMatch(managementStyle, /:has\(button\)/);
  assert.match(managementStyle, /body\.mi-management-printing \*/);
});

test('la scelta sulla bozza conserva le modifiche in caso di chiusura', async () => {
  const view = await read('templates/portal-management-panels.php');
  const dialog = view.split('data-mi-panel="draft-confirm">')[1].split('</template>')[0];
  assert.match(dialog, /<form method="dialog" novalidate>/);
  assert.match(dialog, /value="stay" autofocus/);
  assert.match(dialog, /value="discard".*value="save"/);
  const script = await read('assets/portal-management.js');
  assert.match(script, /panelFragment\(root, 'draft-confirm'\)/);
  assert.match(script, /\['discard', 'save'\]\.includes\(value\) \? value : 'stay'/);
});

test('piano camere: letti in multipla, preferenze e doppie fisiche restano distinti', async () => {
  const script = await read('assets/portal-management.js');
  const source = script.slice(script.indexOf('function roomAvailability('), script.indexOf('function roomList('));
  const calculate = new Function('panelFragment', 'roomTable', source + '; return roomAvailability;');
  for (const enforced of [true, false]) {
    const tables = [];
    const render = calculate((root, key) => {
      assert.equal(key, enforced ? 'room-stock' : 'room-preferences');
      return {querySelectorAll: () => [0, 1]};
    }, (index, rows, totals) => { tables[index] = {rows, totals}; });
    const room = {rooms: 1, beds: 2, committed: 1, unassigned: 1, free_beds: 1};
    render({}, {
      config: {enforced},
      groups: {SINGOLA: room, DOPPIA: room, TRIPLA: room, MULTIPLA: {...room, beds: 5, rooms: 99}},
      doubles: {matrimonial_people: 2, twin_people: 1, matrimonial_rooms: 1, twin_rooms: 1,
        total_booked: 4, unconfigured_rooms: 2},
      physical_doubles: {DM: 1, DS: 1, D: 2}
    });
    assert.deepEqual(tables[0].totals, enforced ? [3, 11, 4, 4, 4] : [4, 4]);
    assert.deepEqual(tables[1].totals, enforced ? [3, 4, 4] : [3, 2]);
    assert.equal(tables[1].rows.length, enforced ? 3 : 2);
  }
});

test('i gestori del portale delegano le letture e fermano le operazioni se il database non risponde', async () => {
  for (const file of ['class-mi-portal', 'class-mi-portal-management', 'class-mi-portal-payments',
    'trait-mi-portal-request-handlers', 'trait-mi-portal-event-actions', 'trait-mi-portal-communication-actions',
    'trait-mi-portal-views', 'trait-mi-portal-public-views', 'class-mi-portal-event-card']) {
    const source = await readFile(new URL('includes/' + file + '.php', root), 'utf8');
    assert.doesNotMatch(source, /\$wpdb->|SELECT .* FROM /, file);
  }
  const actions = await read('includes/trait-mi-portal-event-actions.php');
  assert.match(actions, /registration_count[^]*?failed\(\) [^]*?return self::redirect_result[^]*?wp_trash_post/);
  assert.match(actions, /cancellation_recipients[^]*?failed\(\) [^]*?return self::redirect_result[^]*?MI_Payment_Ledger::positions/);
});

test('le pagine amministrative delegano le letture senza trasferire le transazioni di esportazione', async () => {
  const ui = await readFile(new URL('includes/class-mi-admin.php', root), 'utf8');
  const repo = await read('includes/class-mi-admin-repository.php');
  assert.doesNotMatch(ui, /SELECT .* FROM |\$wpdb->get_/);
  assert.match(ui, /START TRANSACTION WITH CONSISTENT SNAPSHOT/);
  assert.doesNotMatch(repo, /START TRANSACTION|COMMIT|ROLLBACK|\$_GET|\$_POST/);
  for (const [,method] of ui.matchAll(/(?:repository\(\)|\$repo)->(\w+)\(/g)) {
    assert.ok(repo.includes('public function ' + method + '('), method);
  }
});

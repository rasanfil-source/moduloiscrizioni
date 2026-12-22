# Verifica di affidabilità finale — `codex/moduli-portale-saldo`

Data: 2026-12-22  
Versione plugin esaminata: `3.29.54` (nessuna modifica di versione, nessun pacchetto rilasciato)  
Ambiente di collaudo locale: PHP `8.3.33` + `7.4.33`, MariaDB `11.4.8` su `127.0.0.1:33553` (`inv29test`, `mi_cron_test`), Node.js test runner, rete/email/push/Google Workspace isolati su dati sintetici.

---

## 1. Esito della CI e allineamento `main`

- **Commit `8e0007f`**: aggiunto lo stub `delete_transient()` in [event-deletion-innodb.php](file:///C:/Users/romolo/OneDrive/Documenti/SCRIPT/MODULO%20ISCRIZIONI/wordpress-plugin/tests/event-deletion-innodb.php#L23) per `MI_Event_Deletion` (`class-mi-event-deletion.php:272`). Superate le tre suite InnoDB (`event-deletion-innodb.php`, `audit-275-innodb.php`, `travel-token-innodb.php`).
- **Commit `1a2fcfd`**: protetta la chiamata `wp_cache_delete()` con `function_exists('wp_cache_delete')` in [trait-mi-registration-lifecycle.php](file:///C:/Users/romolo/OneDrive/Documenti/SCRIPT/MODULO%20ISCRIZIONI/wordpress-plugin/modulo-iscrizioni/includes/trait-mi-registration-lifecycle.php) e spostato lo stub `wp_cache_delete()` prima del `require` in [travel.php](file:///C:/Users/romolo/OneDrive/Documenti/SCRIPT/MODULO%20ISCRIZIONI/wordpress-plugin/tests/travel.php#L42).
- **Esito CI verificato su `1a2fcfd`**: entrambi i workflow su `codex/moduli-portale-saldo` (run `51052346143`) e su `main` (run `51052696693`) hanno concluso con `status=success` su tutti e 4 i job (`compatibilita-php74`, `tests`, `sanitization`, `economic-innodb`).
- **Verifiche locali aggiornate dopo le correzioni post-commit**:
  - `node --test workspace-apps-script/tests/*.test.mjs wordpress-plugin/tests/*.test.mjs`: **518/518 PASS** (`fail=0`).
  - `node tools/asset-build/build.cjs --check` e `node tools/asset-build/verify.cjs`: **OK** (`28` asset, `7/7 PASS` cache suite).
  - Lint sintattico PHP (`php -l`) su tutti i file di plugin e test: **`php_lint_errors=0`**.
  - Suite unitaria PHP 8.3 (tutti i **105** file del job `tests`, incluso il nuovo [post-commit-transaction-audit.php](file:///C:/Users/romolo/OneDrive/Documenti/SCRIPT/MODULO%20ISCRIZIONI/wordpress-plugin/tests/post-commit-transaction-audit.php)): **105/105 PASS**.
  - [post-commit-transaction-audit.php](file:///C:/Users/romolo/OneDrive/Documenti/SCRIPT/MODULO%20ISCRIZIONI/wordpress-plugin/tests/post-commit-transaction-audit.php) verificato anche su **PHP 7.4.33**: **15/15 asserzioni PASS**.

---

## 2. Approfondimento dell'intermittenza C29 (Caso 03 — «Scadenza prima del pagamento»)

Eseguite **107 ripetizioni** (103 iterazioni uniche `1..107`) del caso 03 su `inv29test` (MariaDB `11.4.8`, `REPEATABLE-READ`, `innodb_lock_wait_timeout=50`, `innodb_deadlock_detect=ON`) con processi PHP 8.3 distinti, connessioni SQL separate (ID connessione indipendenti per worker A, worker B, barriera e verifica finale), diagnostica `auto_prepend_file` (`wp_error_added`, `wpdb->last_error`, `mysqli_errno`, `PROCESSLIST`, `INNODB STATUS`) e verifica indipendente post-run.

### Risultati complessivi
- **Totale esecuzioni registrate**: **107** (durata per iterazione: min `13.61s`, mediana `18.21s`, max `40.37s`).
- **PASS**: **104/107** — Worker A committa `EXPIRED` (`commits=1, rollbacks=0`), Worker B riceve `rejected` (`commits=0, rollbacks=1`), domanda finale `300 -> 299`, `confirmed_count=299`, `capacity_released_at` valorizzato, `expires_at=NULL`, `net_paid=0`, `events_cnt=3`, `p25_room=S1`.
- **Errori del banco di prova (`harness`) — 2/107** (conservati integralmente):
  - **Iterazione 12** (`28.76s`): `Expecting value: line 1 column 1 (char 0)` in `gare.py` su Windows durante la lettura del file barriera ancora vuoto prima dell'esecuzione dei worker (`db_verify`: stato rimasto `PENDING_PAYMENT/300`).
  - **Iterazione 28** (`31.27s`): `worker interrotto` per `json_decode('', true)` su `goB` in `worker.php:27` (race di visibilità del file barriera su Windows; il worker A aveva già completato `EXPIRED/299`).
- **Errori applicativi (`app`) — 1/107** (conservato integralmente):
  - **Iterazione 55** (`35.01s`): `esiti EXPIRED, mi_event_busy`. Durante questa iterazione girava in parallelo su `mi_cron_test` il ripristino della fixture WP-Cron (`DROP TABLE`/`INSERT` con `202 writes/s`, `128 fsyncs/s` osservati in `SHOW ENGINE INNODB STATUS`). Il worker A ha impiegato più di 5 secondi tra `GET_LOCK` e `RELEASE_LOCK`, facendo scadere il `GET_LOCK('mi_event_...', 5)` in `MI_Event_Deletion::enter()` per il worker B (`mi_event_busy`, HTTP 409). Il worker A ha comunque completato regolarmente il `COMMIT` (`db_verify`: `EXPIRED`, `event_confirmed=299`, `ticket_confirmed=299`, `events_cnt=3`, `net_paid=0`).
- **Ripetizioni isolate 73–107** (senza carico esterno su MariaDB): **35/35 PASS**, `0` errori di lock, `0` deadlock.
- **Conclusione sull'intermittenza**: nelle 107 esecuzioni **non** si è mai verificato `mi_status_transition_failed`, nessun deadlock InnoDB e nessuna corruzione di stato. L'unico fallimento non-harness (`iter 55`) è una corretta risposta `mi_event_busy` (409) da contesa oltre 5s sul lock applicativo `GET_LOCK`. Rimane tuttavia vero che prima delle correzioni al punto 3 un'eccezione post-commit dentro `transition_registration_status()` o `expire_unpaid_participants_locked()` poteva restituire `mi_status_transition_failed` pur dopo un `COMMIT` riuscito.

---

## 3. Audit delle transazioni e delle operazioni successive al commit

### Difetti confermati e riprodotti
Nei seguenti percorsi le operazioni successive al `COMMIT` (pianificazione email, accodamento sincronizzazione Workspace, `MI_Sheet_Open::enqueue`, `MI_Travel::maintain`) erano eseguite **all'interno** del blocco `try { ... } catch (Throwable) { $wpdb->query('ROLLBACK'); ... }`:

1. **[trait-mi-registration-lifecycle.php](file:///C:/Users/romolo/OneDrive/Documenti/SCRIPT/MODULO%20ISCRIZIONI/wordpress-plugin/modulo-iscrizioni/includes/trait-mi-registration-lifecycle.php)**:
   - `transition_registration_status()`: in caso di eccezione dopo `COMMIT` eseguiva `ROLLBACK` su transazione già committata e restituiva `WP_Error('mi_status_transition_failed', ...)`.
   - `expire_unpaid_participants_locked()`: chiamata dentro il `try` di `transition_registration_status()`, eseguiva `accoda_sincronizzazione_workspace` e `schedule_email_safely()` prima del ritorno al chiamante; un'eccezione non gestita nei percorsi di uscita (`COMMIT` + `accoda` / `schedule_email_safely`) risaliva al `catch` di `transition_registration_status()`.
   - `cancel_participant()`: eseguiva `accoda_sincronizzazione_workspace()` e `schedule_email_safely()` (inclusa `MI_Spedizione_Email::email_da_spedire()`) dentro il `try/catch`, rischiando `ROLLBACK` post-commit e `WP_Error('mi_participant_cancel_failed', ...)`.
   - `respond_waitlist_offer()`: eseguiva `accoda_sincronizzazione_workspace()` e `schedule_email_safely()` dentro il `try/catch`, rischiando `ROLLBACK` post-commit e `WP_Error('mi_waitlist_offer_failed', ...)`.
2. **[class-mi-public-balance.php](file:///C:/Users/romolo/OneDrive/Documenti/SCRIPT/MODULO%20ISCRIZIONI/wordpress-plugin/modulo-iscrizioni/includes/class-mi-public-balance.php#L475)**:
   - `MI_Spedizione_Email::pianifica_spedizione()` dopo `COMMIT` non era protetto da `try/catch`: un errore del cron avrebbe fatto propagare l'eccezione dopo il salvataggio del riepilogo.
3. **[class-mi-management-service.php](file:///C:/Users/romolo/OneDrive/Documenti/SCRIPT/MODULO%20ISCRIZIONI/wordpress-plugin/modulo-iscrizioni/includes/class-mi-management-service.php#L1075)**:
   - `MI_Sheet_Open::enqueue($event_id)` in `save()` non era racchiuso in `try/catch` (a differenza delle righe adiacenti).
4. **[class-mi-group-contacts.php](file:///C:/Users/romolo/OneDrive/Documenti/SCRIPT/MODULO%20ISCRIZIONI/wordpress-plugin/modulo-iscrizioni/includes/class-mi-group-contacts.php)**:
   - `revoke()` e `revoke_by_token()` eseguivano `self::sync_group($group)` dentro il `try/catch` dopo `COMMIT`; un errore in `sync_group()` tentava un `ROLLBACK` post-commit e rilanciava l'eccezione al chiamante nonostante la revoca già committata.

### Percorsi già isolati correttamente
- `MI_Registration_Service::create()` (`trait-mi-registration-creation.php:395-417`): `COMMIT` chiude il `try/catch`; `MI_Web_Push::schedule_registration()`, `schedule_email_safely()`, `MI_Travel::maintain()`, `accoda_sincronizzazione_workspace()` sono già fuori dal `try/catch` con `try/catch` dedicati.
- `MI_Payment_Ledger::save()` (`class-mi-payment-ledger.php:237-246`): `accoda_iscrizione_workspace()` e `pianifica_spedizione()` sono già fuori dal `try/catch`.
- `MI_Management_Service::change_accommodation()`, `save_event_room()`, `save_attendance_bulk()`, `save_sheet()`: post-commit già fuori dal `try/catch` e idempotenti via `mi_management_requests`.
- `MI_Travel_Decisions::apply_decision()` (`trait-mi-travel-decisions.php`), `MI_Travel::replace_link()`, `MI_Travel_Crews::correct_origin()`, `save_crews()`: post-commit già fuori dal `try/catch`.
- `MI_Event_Deletion::advance()` (`class-mi-event-deletion.php`): fase SQL in transazione separata dalle fasi successive.

### Correzioni applicate e test di regressione
- Spostate tutte le attività post-commit fuori dai rispettivi `try/catch` transazionali nei 4 file sopra elencati e protette le chiamate ai servizi di coda/cron/sync in modo che un guasto post-commit non possa mai tentare `ROLLBACK` né mascherare un `COMMIT` riuscito.
- Aggiunta la suite permanente [post-commit-transaction-audit.php](file:///C:/Users/romolo/OneDrive/Documenti/SCRIPT/MODULO%20ISCRIZIONI/wordpress-plugin/tests/post-commit-transaction-audit.php) (integrata nel job `tests` della CI in [.github/workflows/sanitization.yml](file:///C:/Users/romolo/OneDrive/Documenti/SCRIPT/MODULO%20ISCRIZIONI/.github/workflows/sanitization.yml)) che verifica con iniezione di errori pre-commit e post-commit:
  1. Errore pre-commit in `transition_registration_status(EXPIRED)` -> `ROLLBACK` pulito e `mi_status_transition_failed`.
  2. Errore post-commit in `expire_unpaid_participants_locked()` -> nessun `ROLLBACK` post-commit, ritorno `EXPIRED`, contatori decrementati, retry successivo idempotente (nessun doppio decremento o duplicazione outbox).
  3. Errore post-commit in `cancel_registration()`, `cancel_participant()`, `respond_waitlist_offer(DECLINE)` e `MI_Group_Contacts::revoke_by_token()` -> nessun `ROLLBACK` post-commit, stato persistito e ritorno positivo coerente.

---

## 4. Stato aggiornato dei 30 scenari WP-Cron (completamento dei 12 parziali)

I 18 scenari già completi in [verifica-wp-cron.md](file:///C:/Users/romolo/OneDrive/Documenti/SCRIPT/MODULO%20ISCRIZIONI/docs/verifica-wp-cron.md) (`D01, D02, D04, D05, D06, D08, D09, D12, D17, D18, D19, D21, D24, D25, D26, D27, D28` più `D23` parziale invariato su modifica contatto remota) mantengono l'esito già accertato. Di seguito lo stato aggiornato dei **12 scenari** oggetto di approfondimento su `mi_cron_test`:

| Caso | Stato precedente | Stato aggiornato | Evidenza locale osservata |
| --- | --- | --- | --- |
| **D03** | Parziale | **Completa (CLI)** | `MI_Activator::deactivate()` rimuove tutti gli hook schedulati (`left_after_deactivate=[]`) lasciando intatte `2148` righe in `wp_mi_registrations`; `activate()` ripristina `mi_expire_registrations`, `mi_sync_workspace_pending` (`mi_five_minutes`) e `mi_pulisci_bozze_cestinate` (`daily`). Resta non eseguita solo l'interazione browser sulla schermata Plugin WP. |
| **D07** | Parziale | **Completa (simulato)** | Con `pre_schedule_event` che restituisce `false`: `MI_Event_Workspace_Sync::schedule()`, `MI_Web_Push::schedule_registration()` e `MI_Sheet_Open::enqueue()` registrano diagnostica/non creano job fantasma; `MI_Email_Jobs::enqueue()` con `start_at` futuro restituisce `WP_Error('mi_email_schedule')`. |
| **D10** | Parziale | **Completa** | `token_before` invalido dopo scadenza (`token_changed=true`), hit cache precedente rifiutato con nuovo token (`stale_cache_rejected=true`), `committed_by_option['alloggio-singola']` passa da `300` a `299`, `MI_Management_Service::page()` ricostruisce la pagina senza errori (`page_ok=true`). |
| **D11** | Parziale | **Completa** | Ordine `pay_first`: `MI_Payment_Ledger::save()` salva (`pay_saved=true`), il cron successivo mantiene `CONFIRMED` e `capacity_released_at=NULL`. Ordine `expire_first`: il cron porta a `EXPIRED` (`released` valorizzato), `MI_Payment_Ledger::save()` rifiuta (`pay_saved=false`: *«Partecipante non disponibile per questo versamento.»*). |
| **D13** | Parziale | **Completa** | Ordine multiplo (`2` partecipanti, caparra fissa `50,00 €` ciascuno, incasso `50,00 €` attribuito al solo partecipante 1): dopo `cron1`, ordine passa a `CONFIRMED`, `total_qty=1`, `total_cents=10000`, `initial_due_cents=5000`, `capacity_released_at=NULL`, P1 `ACTIVE`, P2 `EXPIRED` (`deposit_due_cents=0`), `confirmed_count` da `302` a `301`, `1` evento `PAYMENT_PARTICIPANTS_EXPIRED`. `cron2` è idempotente (nessuna variazione). |
| **D14** | Parziale | **Completa (con nota)** | 107 esecuzioni su C29 Case 03: `104 PASS`, `2` errori del banco barriera Windows, `1` `mi_event_busy` sotto forte contesa I/O con commit valido di A (`EXPIRED/299`), `0` `mi_status_transition_failed`, `0` deadlock. |
| **D15** | Parziale | **Completa** | Evento con `_mi_payment_deadline_at` futuro (`+2 giorni`) ma `_mi_event_starts_at` passato (`-10 min`): `expire_due_waitlist_offers()` chiude l'offerta `WAITLIST_OFFERED` in `EXPIRED` con `capacity_released_at` valorizzato. |
| **D16** | Parziale | **Completa** | Con lock applicativo `mi_event_<md5(:91)>` trattenuto da un altro processo (`d16_hold`), il cron salta l'evento (`during_lock`: `exp_status=PENDING_PAYMENT`, `wait_status=WAITLISTED`). Dopo il rilascio del lock, il giro cron successivo scade `exp_id` (`EXPIRED`) e promuove `wait_id` (`WAITLIST_OFFERED`). |
| **D20** | Parziale | **Completa (worker/lock); nota campagna futura** | Con lock `mi_mail_worker_<md5>` occupato, il worker concorrente esce con `sent=0` senza toccare la coda; due worker paralleli (`p1`, `p2`) consegnano al simulatore `5/5` chiavi uniche senza duplicati. Campagna futura (`start_at=+1h`) resta `state=pending` prima della scadenza e si risveglia con `wake_scheduled()` dopo `start_at` (nel test `future_job_state=failed` per assenza destinatari validi nel payload sintetico di prova). |
| **D22** | Completa con rischio | **Approfondita (analisi + simulatore)** | Vedi Sezione 5 dedicata all'idempotenza end-to-end WordPress ↔ Apps Script. |
| **D29** | Parziale | **Completa (limiti PHP/UTC)** | `MI_Travel::local_timestamp()` su `Europe/Rome`: ora inesistente primaverile `2026-03-29T02:30` rifiutata (`false`), salto `01:59 -> 03:00` = `3660s`; ora autunnale `2026-10-25T02:30` ordinata rispetto a `01:59` e `03:01` (ambiguità locale risolta da PHP verso la prima occorrenza). Cron scadenze in UTC (`2026-03-29 00:59:59`) immuni dal cambio d'ora (`EXPIRED`). |
| **D30** | Parziale | **Completa** | `120` ordini scaduti iniziali + `15` iniettati dopo il 2° giro: smaltiti in `4` passaggi (`p50=1507.7 ms`, `p95=2171.3 ms`, query `1606 -> 1573 -> 643 -> 488`, età max da `3613s` a `0s`), cursore azzerato (`after=0, ceiling=0`), `0` scadenze duplicate. |

---

## 5. Analisi approfondita D22 — Idempotenza invii WordPress ↔ Apps Script

Esaminati [class-mi-spedizione-email.php](file:///C:/Users/romolo/OneDrive/Documenti/SCRIPT/MODULO%20ISCRIZIONI/wordpress-plugin/modulo-iscrizioni/includes/class-mi-spedizione-email.php), [class-mi-email-transport.php](file:///C:/Users/romolo/OneDrive/Documenti/SCRIPT/MODULO%20ISCRIZIONI/wordpress-plugin/modulo-iscrizioni/includes/class-mi-email-transport.php), [class-mi-email-outbox-write.php](file:///C:/Users/romolo/OneDrive/Documenti/SCRIPT/MODULO%20ISCRIZIONI/wordpress-plugin/modulo-iscrizioni/includes/class-mi-email-outbox-write.php), [class-mi-web-push.php](file:///C:/Users/romolo/OneDrive/Documenti/SCRIPT/MODULO%20ISCRIZIONI/wordpress-plugin/modulo-iscrizioni/includes/class-mi-web-push.php), [Email.gs](file:///C:/Users/romolo/OneDrive/Documenti/SCRIPT/MODULO%20ISCRIZIONI/workspace-apps-script/src/Email.gs), [WebApp.gs](file:///C:/Users/romolo/OneDrive/Documenti/SCRIPT/MODULO%20ISCRIZIONI/workspace-apps-script/src/WebApp.gs) e la suite [email-delivery.test.mjs](file:///C:/Users/romolo/OneDrive/Documenti/SCRIPT/MODULO%20ISCRIZIONI/workspace-apps-script/tests/email-delivery.test.mjs) (**22/22 PASS**):

### Garanzie presenti
1. **Chiave di consegna stabile per riga outbox**: `MI_Spedizione_Email` calcola `delivery_key = sha256(home_url() . '|outbox|' . $id . $delivery_revision)`. Tutti i retry automatici e il pulsante amministrativo `riaccoda_email` mantengono invariata `delivery_key`; solo `rigenera_consegna` (dopo verifica umana su riga `FAILED`/`TEST_FAILED`) crea una nuova riga `mi_email_outbox` con nuovo ID.
2. **Stato `SENDING` persistito prima del trasporto**: sia WordPress (`MI_Email_Outbox_Write::claim()` imposta `SENDING`/`TEST_SENDING` e `processing_started_at` prima della chiamata HTTP) sia Apps Script (`Email.gs:167` scrive `props.setProperty(key, 'SENDING|'+Date.now()+eventSuffix)` sotto `LockService.getScriptLock()` **prima** di `MailApp.sendEmail`/`GmailApp.sendEmail`).
3. **Blocco dei replay su esito incerto lato Apps Script**: se `sendEmail` solleva eccezione o il processo si interrompe prima di scrivere `ACCEPTED|...`, la proprietà `MI_EMAIL_DELIVERY_<hash>` rimane `SENDING|...`. Un successivo invio con la stessa `delivery_key` trova `previous` e **non** invia nuovamente, restituendo `EMAIL_DELIVERY_UNCERTAIN` (`Email.gs:148-150`).
4. **Esito terminale lato WordPress**: `MI_Spedizione_Email::registra_esito()` tratta `EMAIL_DELIVERY_UNCERTAIN` come errore terminale immediato (`FAILED`/`TEST_FAILED`, senza retry automatici), evitando nuovi invii fino a verifica umana.
5. **Anti-replay buste WebApp**: `WebApp.gs` verifica firma HMAC-SHA256 (protocollo 2), finestra temporale (`120s`) e univocità `nonce` persistita in `PropertiesService` (`MI_USED_NONCES_*`) + `CacheService`.
6. **Conservazione ricevute**: `pulisciRicevuteEmail_()` in `Email.gs` elimina solo ricevute `ACCEPTED` oltre `90` giorni dopo fine evento e invio, conservando sempre `SENDING` e ricevute prive di evento.

### Lacune e rischi residui documentati (non risolvibili senza verifica sul servizio reale)
1. **Finestra di crash tra accettazione Gmail/MailApp e aggiornamento locale WordPress**: se `Email.gs` scrive `ACCEPTED|...` dopo `sendEmail`, ma WordPress va in timeout HTTP o muore prima di eseguire `registra_esito()`, la riga resta `SENDING` in MySQL per `15` minuti (`recover_live()`), poi torna `PENDING` e riprova con la stessa `delivery_key`. Lato Apps Script la chiave `ACCEPTED|...` blocca il duplicato (`replayed: true`) **purché** la ricevuta sia ancora presente in `PropertiesService` o nel foglio archivio `MI_EMAIL_LEDGER_SPREADSHEET_ID`.
2. **Limite di timeout HTTP/network senza risposta (`mi_workspace_unreachable`)**: `MI_Spedizione_Email::registra_esito()` non considera `mi_workspace_unreachable` come terminale se `remote_code` è assente (solo `EMAIL_DELIVERY_UNCERTAIN` è terminale); in caso di interruzione di rete, WordPress ritenta fino a `5` volte con la stessa `delivery_key`, affidandosi al registro `MI_EMAIL_DELIVERY_<key>` su Apps Script.
3. **Web Push (`MI_Web_Push`)**: i push verso endpoint browser (`wp_remote_post`) non dispongono di chiave di idempotenza lato push-service; un crash dopo invio HTTP riuscito con retry cron (`attempt < 3`) può generare una seconda notifica push (mitigato solo dal campo `tag: 'mi-registration-' . $registration_id` nei browser che deduplicano per tag).
4. **Pulizia ricevute `SENDING` su Apps Script**: le ricevute `SENDING` non vengono mai eliminate automaticamente da `pulisciRicevuteEmail_()` (scelta conservativa corretta); nel lungo periodo, se si accumulano molte ricevute `SENDING`, `assicuraSpazioRicevuteEmail_()` le sposta nel foglio archivio `Consegne` evitando l'esaurimento dei 500 KB di `PropertiesService`.

---

## 6. Diff effettivi e regressioni

Modifiche applicate al codice operativo e ai test:
- [trait-mi-registration-lifecycle.php](file:///C:/Users/romolo/OneDrive/Documenti/SCRIPT/MODULO%20ISCRIZIONI/wordpress-plugin/modulo-iscrizioni/includes/trait-mi-registration-lifecycle.php): spostate fuori dai `try/catch` transazionali le chiamate post-commit in `cancel_participant()`, `transition_registration_status()`, `expire_unpaid_participants_locked()` e `respond_waitlist_offer()`.
- [class-mi-public-balance.php](file:///C:/Users/romolo/OneDrive/Documenti/SCRIPT/MODULO%20ISCRIZIONI/wordpress-plugin/modulo-iscrizioni/includes/class-mi-public-balance.php): protetto `MI_Spedizione_Email::pianifica_spedizione()` post-commit con `try/catch`.
- [class-mi-management-service.php](file:///C:/Users/romolo/OneDrive/Documenti/SCRIPT/MODULO%20ISCRIZIONI/wordpress-plugin/modulo-iscrizioni/includes/class-mi-management-service.php): protetto `MI_Sheet_Open::enqueue()` post-commit in `save()` con `try/catch`.
- [class-mi-group-contacts.php](file:///C:/Users/romolo/OneDrive/Documenti/SCRIPT/MODULO%20ISCRIZIONI/wordpress-plugin/modulo-iscrizioni/includes/class-mi-group-contacts.php): spostato `self::sync_group()` fuori dai `try/catch` transazionali in `revoke()` e `revoke_by_token()` con `try/catch` dedicato.
- [post-commit-transaction-audit.php](file:///C:/Users/romolo/OneDrive/Documenti/SCRIPT/MODULO%20ISCRIZIONI/wordpress-plugin/tests/post-commit-transaction-audit.php) e [.github/workflows/sanitization.yml](file:///C:/Users/romolo/OneDrive/Documenti/SCRIPT/MODULO%20ISCRIZIONI/.github/workflows/sanitization.yml): aggiunta e integrazione CI dei test di regressione pre-commit e post-commit.

Nessuna regressione rilevata nei **518** test JS, nei **7** test asset cache, nel lint PHP (`0` errori) e nei **105** test unitari PHP.

---

## 7. Criticità residue ordinate per gravità

1. **Media** — *Contesa sul lock applicativo `GET_LOCK(..., 5)` sotto forte carico I/O* (osservata in C29 Case 03 iter `55` con `mi_event_busy`): operazioni concorrenti sullo stesso evento possono ricevere HTTP 409 se un altro processo tiene `mi_event_<md5>` oltre 5 secondi. Il dato rimane coerente e il client/cron può riprovare, ma in picchi di traffico o cron lenti l'utente vede un invito a riprovare.
2. **Media** — *Dipendenza dalla verifica reale Apps Script per esiti di rete ambigui (`D22`)*: l'idempotenza su retry `mi_workspace_unreachable` dipende dalla persistenza di `MI_EMAIL_DELIVERY_<key>` su `PropertiesService`/foglio `Consegne` in Google Apps Script, non esercitabile verso i servizi reali in questo audit offline.
3. **Bassa** — *Scenari browser/admin non automatizzati*: schermata Plugin WP per `D03` e flusso UI completo con tema Divi restano fuori dal perimetro CLI locale; `Web Push` (`MI_Web_Push`) affida la deduplicazione di eventuali retry al `tag` lato browser.

---

## 8. Valutazione motivata dell'idoneità al rilascio

Il ramo `codex/moduli-portale-saldo` è **idoneo alla validazione finale pre-rilascio** per quanto tecnicamente verificabile in ambiente locale e CI:
- Tutte le suite automatiche (CI 4/4 job su `1a2fcfd`, JS `518/518`, asset `7/7`, PHP unit `105/105`, lint PHP `0` errori) risultano verdi.
- L'intermittenza C29 Case 03 è stata approfondita su 107 ripetizioni reali con MariaDB e processi PHP indipendenti: zero corruzioni di stato, zero deadlock, zero `mi_status_transition_failed`.
- I difetti di isolamento post-commit nei percorsi di lifecycle iscrizioni, revoca contatti di gruppo, saldo pubblico e gestione sono stati corretti e coperti da test di regressione automatici.
- Tutti i 12 scenari WP-Cron precedentemente parziali sono stati completati nel perimetro tecnico locale possibile.

Prima dell'eventuale rilascio pubblico futuro (al di fuori del presente perimetro senza bump di versione), resta consigliabile una sola verifica manuale di smoke test su staging verso Google Workspace reale (email di prova e apertura foglio).

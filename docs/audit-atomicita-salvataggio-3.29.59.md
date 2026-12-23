# Audit e correzione dell’atomicità del salvataggio evento · 3.29.59

## Stato e vincoli

Lavoro eseguito sul ramo dedicato **`codex/atomicita-evento-3.29.59`**, derivato dal commit **`81d23f2`** della candidata interna **`3.29.58`**.

- La **`3.29.58`** e i relativi archivi `dist/modulo-iscrizioni-3.29.58*.zip` restano **intatti e non distribuiti**.
- **Nessuno ZIP generato per `3.29.59`** (in attesa dell’approvazione tecnica dell’utente).
- **Nessuna modifica a `main`, nessun tag, nessuna pubblicazione, nessuna chiamata esterna**.
- **0 file CSS modificati**, **0 modifiche allo schema DB** (revisione `14`).

## Fase 1 — Difetto confermato prima della correzione (preesistente in `3.29.57` e `3.29.58`)

In `trait-mi-portal-request-handlers.php`:
1. Il controllo preliminare di inventario (riga 262) veniva eseguito **solo** per `1 === $effective_overnight && PREBOOKED && KNOWN`, **non** per disattivazione del pernottamento o cambio verso `ON_DEMAND`/`DEFERRED`.
2. Prima di `MI_Room_Availability::apply_inventory_change()` (riga 379) venivano già persistiti: `_mi_portal_edit_version` (+1), `wp_update_post()` (`post_title`, `post_content`), slug, link mappe, `_mi_travel`, `_mi_activity_id`, `MI_Group_Links::EVENT_META`, `_mi_manager_user_id`, date, località, capienza, lista d’attesa, profilo operativo.
3. Un rifiuto di `apply_inventory_change()` eseguiva `ROLLBACK` **solo** sul savepoint interno `mi_inventory`, lasciando il DB in stato **split-brain** rispetto a opzioni, inventario e revisione pubblicata (`ensure_published_revision()` a riga 506).

## Fase 2 — Matrice dei punti di fallimento (prima → dopo `3.29.59`)

| Punto di fallimento | Prima (`3.29.57`/`3.29.58`) | Dopo (`3.29.59`) |
|---|---|---|
| Concorrenza `_mi_portal_edit_version` tra due admin | Controllata solo prima del lock | Ri-verificata **sotto lock `lock_room_event()`** dopo `wp_cache_delete('posts'/'post_meta')`; rollback integrale |
| Errore `wp_update_post()` / `wp_insert_post()` | `_mi_portal_edit_version` già incrementata | Rollback integrale + cache invalidata |
| Errore `MI_Shortcode::save_public_slug()` | Post e versione già persistiti | Rollback integrale + cache invalidata |
| Errore `MI_Place_Links::save_from_request()` | Post, versione e slug già persistiti | Rollback integrale + cache invalidata |
| Rifiuto `MI_Room_Availability::apply_inventory_change()` | Post, versione, slug, luoghi, date, capienza, lista d’attesa, viaggi già persistiti | Rollback integrale del savepoint/transazione esterna + cache invalidata + focus su `accommodation_management` |
| Errore `MI_Modello_Email::salva_testo_portale()` | Post e quasi tutti i metadati già persistiti | Rollback integrale + cache invalidata |
| Errore su `COMMIT` / `RELEASE SAVEPOINT` | Non gestito globalmente | Rollback + cache invalidata + `WP_Error` |
| Post-commit (`save_cover_upload`, `ensure_published_revision`, `accoda_evento_workspace`) | Separati dopo il salvataggio DB | **Mantenuti rigorosamente post-commit**: nessun falso rollback su salvataggio DB confermato |

## Fase 3 — Soluzione implementata

Estratto `wizard_save_event_atomic()` in `includes/trait-mi-portal-request-handlers.php`:
- Apre `START TRANSACTION` (oppure `SAVEPOINT mi_portal_event_save` se `@@in_transaction` è già attivo).
- Acquisisce `MI_Management_Service::lock_room_event( $existing_event_id )` nello stesso ordine di `apply_inventory_change()` e delle iscrizioni (nessun deadlock).
- Invalida cache `posts` e `post_meta` dopo il lock e **ri-verifica `_mi_portal_edit_version`**.
- Esegue **tutte** le scritture DB (incluso `MI_Room_Availability::apply_inventory_change()`, che usa correttamente il savepoint annidato `mi_inventory`) all’interno della transazione coordinata.
- In caso di `WP_Error` o `Throwable`: `ROLLBACK` (o `ROLLBACK TO SAVEPOINT`), invalidazione cache `posts` e `post_meta`, ritorno pulito del `WP_Error` (conservando `$error_field` per il focus sul campo nel wizard).
- **Nessuna nuova classe globale introdotta** (usa `RuntimeException` + parametro `$error_field` per riferimento).
- Le operazioni non transazionali/post-commit (`save_cover_upload`, `ensure_published_revision`, `accoda_evento_workspace`) restano fuori dalla transazione.

## Fase 4 — Test permanenti aggiunti

- [portal-event-save-atomicity.php](../wordpress-plugin/tests/portal-event-save-atomicity.php): **30/30 OK** sia su PHP 8.3.33 sia su PHP 7.4.33, integrato in `.github/workflows/sanitization.yml` (`compatibilita-php74` e `tests`).
- Copre: disattivazione pernottamento con impegni, riduzione inventario, cambio verso modalità non vincolante, concorrenza tra due admin, errori in post/slug/maps/email/commit, savepoint annidato, invalidazione cache e ripetizione valida dopo errore.

## Fase 5 — Conteggio corretto dei 37 scenari di `Matrice.md`

Conteggio rettificato e coerente (`22 + 9 + 6 = 37`):

- **Eseguiti e superati (`22 / 37`):** `A01`, `A02`, `A03`, `W01`, `W02`, `W03`, `W04`, `W06`, `W07`, `W08`, `W09`, `W10`, `W11`, `S01`, `S02`, `S03`, `C01`, `C06`, `D01`, `D02`, `D04`, `R01`.
- **Parziali (`9 / 37`):** `W05` (protetto e reso atomico in `3.29.59` con test dedicato `30/30`; verifica interattiva su doppio processo reale rimandata al collaudo finale), `S04`, `S05`, `C02`, `C04`, `C05`, `D05`, `U01` (`twentytwentyfive` verificato, **Divi** non installato localmente), `U02` (28 combinazioni `420`/`421 px` verificate su fixture sintetica; stampa/zoom 200% su WP reale non ripetuti).
- **Non eseguiti (`6 / 37`):** `C03` (100 ripetizioni C29-03), `D03` (esplorativo stessa revisione ID diversi), `D06` (Europe/Rome outbox), `P01`, `P02`, `P03` (benchmark HTTP parallelo `tempi.cjs`, scalabilità 1.500 partecipanti e `EXPLAIN`).

**Nota:** `portal-option-preservation.php` (`31/31`), `group-contacts-sync-order.php` (`8/8`), `portal-event-save-atomicity.php` (`30/30`) e `public-balance-homonyms.test.mjs` (`4/4`) sono eseguiti sulla nuova candidata **`3.29.59`**. I test C29/WP-Cron completi restano riferiti alla base precedente salvo la copertura CI (`economic-innodb` e `tests`).

# Verifica locale 3.29.55

## Stato

Pubblicazione **tuttora sospesa** in attesa di autorizzazione esplicita dell’utente (nessun commit, push, tag, rilascio, rigenerazione ZIP o modifica CSS eseguiti).

## Cause radice individuate

1. **Perdita delle opzioni `alloggio-*` in ricostruzione (eventi 12 e 91).**
   Sia l’evento sintetico **12** sia il **91** contenevano 7 opzioni in `_mi_options` (tra cui `alloggio-singola`, `alloggio-doppia-separati`, `alloggio-tripla`) senza `_mi_overnight_enabled` né `_mi_accommodations`. Il backend (`class-mi-event-post-type.php` e `class-mi-field-schema.php`) considera presenti gli alloggi anche dalle sole opzioni `alloggio-*`, mentre la vista del wizard (`trait-mi-portal-views.php`, `portal-wizard.php`) leggeva solo i due metadati mancanti. Al salvataggio del solo titolo le 3 opzioni alloggio venivano rimosse silenziosamente (`options_count: [7, 4]`), facendo crollare sul 12 il massimo selezionabile da `150,00 €` a `70,00 €` (respingendo così la caparra valida di `75,00 €`) e provocando sul 91 un `delta: ["options"]`.
2. **Sovrascrittura di denominazioni e proprietà preesistenti delle opzioni.**
   `wizard_priced_options()` e `wizard_quote_limits()` ricostruivano ogni opzione gestita (`colazione`, `pranzo`, `pullman-*`, `alloggio-*`, ecc.) con valori canonici predefiniti, perdendo eventuali `name` personalizzati/legacy, `scope`, `max_quantity`, `category`, `direction`, `choice_group` o altre proprietà salvate dal backend WordPress o da versioni precedenti.

## Correzioni applicate localmente

- Rimossa la diagnostica `00-solo-diagnosi-locale.diff` (0 occorrenze di `MI_LOCAL_EVENT_TRACE` nel codice e in `wp-config.php`).
- Applicati i diff `01-messaggi-php.diff` e `02-wizard-js.diff` (messaggi espliciti con limite in euro della caparra fissa, categorie modificate e `mi_wizard_field=economic_change_confirmed`, avviso nel riepilogo, conferma esplicita `serverEconomicReview` al secondo invio).
- [trait-mi-portal-views.php](../wordpress-plugin/modulo-iscrizioni/includes/trait-mi-portal-views.php) e [portal-wizard.php](../wordpress-plugin/modulo-iscrizioni/templates/portal-wizard.php): recupero di alloggi e pernottamento dalle opzioni `alloggio-*` **solo quando mancano i rispettivi metadati espliciti**, senza riattivare pernottamenti disabilitati intenzionalmente (`_mi_overnight_enabled='0'`) né elenchi alloggi esplicitamente vuoti (`_mi_accommodations=[]`).
- [trait-mi-portal-request-handlers.php](../wordpress-plugin/modulo-iscrizioni/includes/trait-mi-portal-request-handlers.php):
  - aggiunti `wizard_existing_options_by_code()`, `wizard_merge_existing_option()` e `wizard_managed_accommodation_codes()` per preservare integralmente le proprietà delle opzioni esistenti (inclusi `name` non canonici, `scope`, `max_quantity`, `category`, `direction`, `choice_group` e flag legacy) quando l’utente non le modifica;
  - mantenuto il rilevamento delle variazioni reali (es. rinomina esplicita di una tratta pullman o modifica prezzi);
  - evitata la rimozione silenziosa di opzioni `alloggio-*` discordanti quando `_mi_overnight_enabled='0'` o `_mi_accommodations=[]`;
  - fallback `function_exists( 'metadata_exists' )` per compatibilità con gli harness PHP isolati.
- Rigenerati gli asset (`assets/portal.js`, `assets/min/portal.js`, `assets/min/manifest.json`). **0 file CSS modificati.**
- Aggiunto test permanente [portal-option-preservation.php](../wordpress-plugin/tests/portal-option-preservation.php).

## Verifiche eseguite

### Automatiche (PHP 7.4.33, PHP 8.3.33, Node)
- `php -l` (7.4 e 8.3) sui file PHP modificati e sul nuovo test: **0 errori**.
- `wordpress-plugin/tests/portal-option-preservation.php` (7.4 e 8.3): **18/18 OK**.
- `prove/limiti.php` (7.4 e 8.3): **13/13 OK**.
- `prove/wizard.cjs`: **15/15 PASS**.
- `build-mi-pages.cjs --check-assets`: **OK**.
- `test-mi-pages.cjs`: **18/18 PASS**.
- `wordpress-plugin/tests/wizard-race.test.mjs`: **6/6 PASS**.
- `tools/asset-build/build.cjs --check`: **OK** (28 asset, 817298 byte).
- Suite mirate PHP (`room|option|limit|portal|wizard|post-commit`) con `mbstring` e `mysqli`: **16/19 PASS**. I 3 mancati sono preesistenti o richiedono un’istanza MariaDB dedicata:
  - `portal-management-http-status.php`: stub `WP_Error` privo di `get_error_code()` nel test.
  - `portal-startup-local.php`: exit 1 preesistente senza output.
  - `room-postcommit-innodb.php`: richiede il DB isolato `mi_ledger_test` sulla porta `33317` (non attivo; il DB sintetico di collaudo usa la porta `33553`).

### Interattive WordPress + Chromium (`1366×844` e `390×844`, tema Twenty Twenty-Five)
- **Soglie caparra fissa nel riepilogo (`[data-mi-step="review"]` / `[data-mi-review]`, evento 12):**
  - `149,99 €` (1366 e 390): **nessun avviso**, mostra `Sulla quota massima: caparra 149,99 €, saldo 0,01 €`.
  - `150,00 €` (1366 e 390): **avviso esplicito**, nessun saldo fuorviante (`Correggi la caparra fissa prima di salvare. Deve essere positiva e inferiore a 150,00 € (quota massima selezionabile).`).
  - `150,01 €` (1366 e 390): **avviso esplicito**, nessun saldo fuorviante.
- **Modifica del solo titolo sugli eventi originali 12 e 91:**
  - Evento 12 (1366), Evento 91 (1366) ed Evento 91 (390): **salvati direttamente senza finestra di conferma** (`dialogSeen: false`, `postCount: 1`, `mi_portal_error: "0"`, `Salvato in WordPress · sincronizzazione Google in attesa.`).
- **Confronto DB prima/dopo il salvataggio:**
  - `reg` e `pay` invariati (`12`: `1 CONFIRMED`, `4` pagamenti; `91`: `300 PENDING_PAYMENT`, `2` pagamenti).
  - Prezzi, quantità massime, `name` non canonici e `scope` delle 7 opzioni conservati integralmente.
  - **Variazioni tecniche osservate al salvataggio:** aggiunti `_mi_overnight_enabled=1`, `_mi_accommodations=[SINGOLA, DOPPIA_SEPARATI, TRIPLA]`, `_mi_fixed_price_cents=0`, aggiornati `_mi_portal_edit_version` e `_mi_published_revision_id`, aggiunta la chiave `category` sulle opzioni gestite che non la avevano, e su **91** (`_mi_deposit_mode=PERCENTAGE`) `_mi_deposit_fixed_cents` normalizzato da `7500` a `0` (comportamento preesistente del salvataggio).
- **Modifica economica intenzionale (evento 12, `accommodation_price[SINGOLA]=90,00`):** si apre `MIDialog.confirm`; premendo `Torna indietro` vengono inviati **0 POST** (nessuna scrittura).
- **Fixture ripristinate:** ricaricato `.tmp/audit55/baseline.sql` su `mi_release55_6516a178`; eventi 12 e 91 riportati esattamente allo stato iniziale (`_mi_portal_edit_version=1`, revisioni `2` e `9`, `_mi_deposit_fixed_cents=7500`, titoli originali).

## Limiti residui e giudizio

- **Divi** non è installato localmente (collaudo eseguito su `twentytwentyfive`).
- La suite `room-postcommit-innodb.php` (porta `33317`) non è stata rieseguita localmente; verrà verificata dalla CI GitHub quando autorizzerai il commit/push.
- Gli archivi `dist/modulo-iscrizioni-3.29.55*` presenti su disco risalgono al confezionamento precedente e **non contengono ancora** queste correzioni: vanno rigenerati (o promossi a nuova versione `3.29.56` secondo le regole di versionamento del progetto) solo dopo tua autorizzazione.
- **Giudizio:** le cause dei rifiuti su entrambi gli eventi 12 e 91 sono state risolte alla radice senza indebolire le protezioni economiche né alterare i CSS. La base locale è **tecnicamente idonea** al passo successivo (commit su ramo dedicato, CI e nuovo pacchetto installabile) previa autorizzazione dell’utente.

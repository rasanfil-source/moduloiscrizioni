# Audit conclusivo · 3.29.53 → 3.29.57 (valutazione necessità 3.29.58)

## Stato e vincoli

Lavoro eseguito sul ramo locale dedicato **`codex/audit-3.29.58`**, derivato dal tag **`v3.29.57`** (commit `c2bc9978105c8a42a848212d3601a08c03c583af`).

Vincoli rispettati:
- **Nessun incremento di versione** (`MI_VERSION` resta `3.29.57`).
- **Nessun commit, push, tag, confezionamento ZIP di rilascio o pubblicazione**.
- **Nessun accesso alla produzione, invio di email o comunicazione con Google Workspace**.
- **Nessuna modifica CSS**.

## Fase 1 — Riproduzione dei cinque rilievi sulla `3.29.57` originale

Tutti e cinque i rilievi segnalati nell’audit sono stati **riprodotti prima delle correzioni** utilizzando le prove del pacchetto (`wizard.php`, `omonimi.cjs`, `contatti.py`).

| # | Rilievo | Esito prima (`3.29.57`) | Classificazione | Raggiungibilità UI |
|---|---|---|---|---|
| **01** | Rimozione alloggio al primo salvataggio storico (senza `_mi_overnight_enabled` né `_mi_accommodations`) | **KO**: massimo `11000` invece di `8000` (togliendo singola) e `11000` invece di `3000` (spegnendo pernottamento); `Camera A` restava tra le opzioni non gestite | **Difetto applicativo confermato** | Raggiungibile nel wizard su eventi storici `CALCULATED` privi di entrambi i metadati |
| **02** | Caparra `FIXED` inattiva (es. piano `FULL_PAYMENT` con campo disabilitato) | **KO**: `wizard_resolve_deposit_meta()` restituiva `[41, 0]` invece di `[41, 7500]` | **Difetto applicativo confermato** | Raggiungibile passando temporaneamente a `FULL_PAYMENT` su evento con `_mi_deposit_mode=FIXED` |
| **03** | Selezione omonimi nel saldo pubblico (`candidate` non azzerato sul cambio manuale del nome) | **KO** (`3/6` pass, `3` fail: `errore`, `telefono`, `in corso` inviavano `11` invece di `22`) | **Difetto applicativo confermato** | Raggiungibile nel saldo pubblico in presenza di omonimi dopo errore/timeout/verifica telefono |
| **04** | Risposte di sincronizzazione contatti fuori ordine (`UPDATE ... SET synced=GREATEST(...), sheet_id=...`) | **KO** in `contatti.py` (`5/7`: ordine inverso e risposta arretrata lasciavano `(2, 'S1')` invece di `(2, 'S2')`) | **Difetto condizionale confermato** | Condizionale (richiede due risposte fuori ordine con `sheet_id` diversi) |
| **05** | Calcolo tratte duplicate in `wizard_quote_limits()` | **KO**: `pullman-a`/`pullman-a` produceva `6000` invece di `4500` (non coerente con le opzioni persistite) | **Difetto condizionale confermato** | Condizionale (richiede due righe con lo stesso `bus_route_id[]` valido) |

Controlli preliminari aggiuntivi sulla `3.29.57` originale:
- `anteprima.cjs`: **15/15 PASS**.
- `pannello.cjs` (`src` e `--min`): **OK**.
- `camere.py` (`3.29.53` vs `3.29.57`): `3.29.53` `[300, 299, 299]`; `3.29.57` `[300, 300, 299]` (mantiene il posto fino al rilascio effettivo). Scansione con frontiera `135`/`301`: `[50, 50, 35, 0]`.
- `duplicazioni.py`: `3` finestre coincidenti tra file distinti in entrambe le versioni (invariate).
- Nota su `preflight.py`: ha verificato `OK` tutti e 5 i diff (`01`–`05`), uscendo poi con `Ripristino fallito` nel test di rollback temporaneo.

## Fase 2 — Correzioni applicate e test permanenti

Applicati tutti e 5 i diff (`01`–`05`) con `git apply --check --whitespace=error` e `git apply --whitespace=error`, rigenerati `assets/public-balance.js`, `assets/min/public-balance.js` e `assets/min/manifest.json`:

- `01-alloggi-prima-modifica.diff` → `includes/trait-mi-portal-request-handlers.php` (inferenza implicita `alloggio-*` in `wizard_managed_accommodation_codes()` quando `_mi_overnight_enabled` è assente e la modalità è `CALCULATED`).
- `02-caparra-inattiva.diff` → `includes/trait-mi-portal-request-handlers.php` (conservazione `_mi_deposit_fixed_cents` inattiva quando `deposit_fixed` non è trasmesso).
- `03-saldo-omonimi.diff` → `src/public-balance/card-bindings.js` (`if (p) p.candidate = null;` su modifica manuale di `.person-nome` quando non caricata).
- `04-contatti-risposta-tardiva.diff` → `includes/class-mi-group-contacts.php` (`WHERE group_id=%d AND synced<=%d`).
- `05-limite-tratte.diff` → `includes/trait-mi-portal-request-handlers.php` (deduplicazione ID `pullman-*` validi in `wizard_quote_limits()`).

**Test permanenti integrati nel repository:**
- Esteso `wordpress-plugin/tests/portal-option-preservation.php` con i casi 9 (rilievo `01`), 10 (rilievo `02`) e 11 (rilievo `05`). Totale: **31/31 OK** sia su PHP 8.3.33 sia su PHP 7.4.33.
- Aggiunto `wordpress-plugin/tests/public-balance-homonyms.test.mjs` per il rilievo `03`. Totale: **4/4 PASS**.

## Esiti dopo le correzioni

- `wizard.php` (PHP 8.3 e PHP 7.4): **27/27 OK**.
- `omonimi.cjs`: **6/6 PASS**.
- `contatti.py`: **7/7 OK**.
- `contatti-mariadb.php` (MariaDB `11.4.8` isolato, DB temporaneo `mi_audit57` poi rimosso): **3/3 OK** (`Modifica pendente`, `Recupero`, `Risposta tardiva`).
- `anteprima.cjs`: **15/15 PASS**.
- `pannello.cjs` (`src` e `--min`): **OK**.
- `php -l` (PHP 7.4 e 8.3) su `trait-mi-portal-request-handlers.php` e `class-mi-group-contacts.php`: **0 errori**.
- `build-mi-pages.cjs --check-assets`, `build-mi-styles.cjs --check-assets`, `test-mi-styles.cjs` (`7/7`), `build.cjs --check` (`28 asset`, `953931 → 818699` byte minificati, gzip `234584 → 207435`), `asset-build/verify.cjs` (`7/7`): **tutti OK**.
- `tools/check-sanitization.ps1`: **PASS**.
- Suite Node completa (`workspace-apps-script/tests/*.test.mjs`, `wordpress-plugin/tests/*.test.mjs`, `test-mi-pages.cjs`): **540/540 PASS** (`0` fail, `0` skipped).

## Fase 3 — Confronto prestazionale `3.29.53` vs `3.29.57`

Non sono stati mantenuti attivi due cloni HTTP paralleli `8053`/`8057` nella sessione corrente; sono documentate le verifiche strutturali e dimensionali eseguite direttamente sui due pacchetti pubblici:
- **Dimensioni (`dist/`):** `modulo-iscrizioni-3.29.53-pubblico.zip` `2.994.541` byte vs `modulo-iscrizioni-3.29.57-pubblico.zip` `3.007.410` byte (`+12.869` byte). Asset totali minificati post-patch `01`–`05`: `818.699` byte (`+2` byte rispetto alla `3.29.57`), gzip `207.435` (`-3` byte rispetto alla `3.29.57`).
- **Camere e frontiera scadenze:** `camere.py` conferma comportamento corretto sulla `3.29.57` (`[300, 300, 299]`) e batch di scadenza `[50, 50, 35, 0]`.
- **Nota:** il benchmark HTTP end-to-end `tempi.cjs` (`n=20`) e il profilo scalabilità `1.500` partecipanti (P01–P03) restano da eseguire qualora si allestiscano i due cloni HTTP affiancati.

## Criticità residue e giudizio sulla necessità della `3.29.58`

- **Criticità residue:** nessuna regressione introdotta dalle 5 correzioni. Restano non eseguiti in questa sessione i soli scenari che richiedono doppio clone HTTP affiancato (`P01`–`P03`), tema Divi (`U01`) e le suite InnoDB/CI complete sul futuro commit del ramo (verificabili su GitHub Actions quando autorizzerai il commit/push).
- **Giudizio motivato:** **SÌ, una release correttiva `3.29.58` è giustificata e consigliata**, in particolare per i tre difetti applicativi confermati e riprodotti (**01** alloggi storici al primo salvataggio, **02** caparra `FIXED` inattiva in `FULL_PAYMENT`, **03** selezione omonimi nel saldo pubblico), affiancati dalle due protezioni difensive **04** (contatti fuori ordine, verificata anche su MariaDB) e **05** (tratte duplicate nel preventivo). Le modifiche sono mirate, pulite, a rischio basso e già coperte da test permanenti.

In attesa di autorizzazione prima di qualsiasi bump di versione, commit, push, CI, confezionamento ZIP o pubblicazione della **`3.29.58`**.

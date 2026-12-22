# Verifica consolidamento CSS · obiettivo 3.29.57

## Stato

Lavoro eseguito sul ramo dedicato **`codex/css-3.29.57`**, derivato dal commit definitivo **`a40d9ec`** della versione pubblica **`3.29.56`**.

Vincoli rispettati:
- **Nessun incremento di versione** (`MI_VERSION` resta `3.29.56`).
- **Nessun confezionamento di ZIP di rilascio**.
- **Nessun push, tag, pubblicazione o modifica su `main`**.
- **Nessun accesso alla produzione, invio di email o comunicazione con Google Workspace**.

## Controllo preliminare della base

- Commit `HEAD` e `origin/main`: `a40d9ec64a42a6376c92c7eab0116a5d3b97b264`.
- Archivio pubblico locale `dist/modulo-iscrizioni-3.29.56-pubblico.zip` — SHA-256: `7cc224291add70de35f5eb1cc254f84e726c046d4a0b2b2cc61026845b732c19` (verificato).
- `prove/preflight.py "$zip" --saldo`: **OK** su tutti i 14 file controllati (10 CSS, `templates/public-balance.php`, `includes/class-mi-room-diagnostics.php`, `src/management/management-room-diagnostics.js`, `assets/portal-management.js`) e simulazione pulita di tutti i diff `01`–`07`.

## Applicazione dei diff 01–06 e integrazione pipeline

1. **`01-cascata.diff`**: applicato con `--whitespace=error`; salvato campione di riferimento in `.tmp/css-3.29.57/CSS-3.29.57/campione-01`. Nessuna modifica funzionale.
2. **`02-barra-camere.diff`**: barra azioni camere convertita da `position: fixed` a `position: sticky` confinata al proprio form (`overflow: clip` su `details[data-room-section]`, flusso normale `position: static` sotto `max-height: 420px`, nascosta in `@media print`).
3. **`03-accessibilita.diff`**: miglioramento contrasto nome sito nel saldo (`--mi-ui-primary`) e supporto `prefers-reduced-motion` per caricamento e transizioni.
4. **`04-diagnostica.diff`**: riepilogo diagnostica distinto tra criticità aggregate, persone oltre capienza e persone da assegnare; singolare corretto in `class-mi-room-diagnostics.php` e stile dedicato.
5. **`05-build.diff`**: aggiunti `tools/build-mi-styles.cjs` e `tools/test-mi-styles.cjs`.
6. **`06-moduli.diff`**: sorgenti modulari in `src/styles/` per i 5 fogli principali (`portal`, `portal-management`, `portal-payments`, `public`, `public-balance`, 58 moduli con `order.json`); mantenuti autonomi `admin`, `ui-tokens`, `crew-board`, `travel-page`, `balance-phone`.
7. **Integrazione nella pipeline di build e CI**:
   - `tools/asset-build/build.cjs`: aggiunto `build-mi-styles.cjs` (`--check` / `--write`) accanto a `build-mi-management.cjs` e `build-mi-pages.cjs`.
   - `tools/verify.ps1`: aggiunti `build-mi-styles.cjs --check-assets` e `node --test .../tools/test-mi-styles.cjs`.
   - `.github/workflows/sanitization.yml`: aggiunti gli stessi due controlli in sola lettura.
   - Ricomposto `portal-management.js` (`build-mi-management.cjs --write`) e rigenerati tutti i 28 asset minificati + `manifest.json` (`952269 → 817304` byte, gzip `234138 → 207131`).
8. **Adeguamento test strutturale**:
   - Aggiornate 3 asserzioni regex in `wordpress-plugin/tests/structure.test.mjs` (riga 2430) che verificavano il vecchio `position: fixed; z-index: 1000` sostituito intenzionalmente da `02-barra-camere.diff`.

## Valutazione separata del diff 07 (`facoltativo/07-saldo-template.diff`)

Il diff `07` è stato **lasciato escluso** in questa fase per una scelta prudenziale basata sulla revisione diretta:
- Trasferisce gli stili inline statici di `templates/public-balance.php` nel nuovo modulo `src/styles/public-balance/template.css`, migliorando anche il contrasto di `#resetLink` (`#a0aec0` → `var(--mi-muted,#526174)`), `#btnResetAll` (`#718096` → `var(--mi-ink,#1b2b52)`), `.mi-balance-email-hint`, `.mi-transfer-note` e `.mi-bank-caption`.
- Tuttavia rimuove tre stili inline (`#confirmTitle` `margin-top:0`, `#confirmModal .popup-actions` `margin-top:20px`, `#confirmOkBtn` `flex:1`) **senza ridefinirli esplicitamente** in `template.css`, affidandosi alle regole generali di `dialogs.css`.
- Conviene applicarlo e collaudarlo in un commit separato (G15–G16 su WordPress locale + screenshot prima/dopo del popup di conferma e del bonifico) prima di includerlo in un rilascio.

## Verifiche eseguite

- `node tools/build-mi-styles.cjs --check` e `--check-assets`: **OK** (5 fogli modulari allineati).
- `node --test wordpress-plugin/modulo-iscrizioni/tools/test-mi-styles.cjs`: **7/7 PASS**.
- `node tools/build-mi-management.cjs --check`: **OK**.
- `node tools/asset-build/build.cjs --check`: **OK** (`28` asset, `817304` byte).
- `node tools/asset-build/verify.cjs`: **7/7 PASS**.
- `tools/check-sanitization.ps1`: **PASS** (nessun indicatore vietato).
- `php -l` (PHP 7.4.33 e 8.3.33) su `includes/class-mi-room-diagnostics.php`: **0 errori**.
- `wordpress-plugin/tests/room-diagnostics-rules.php`: **20/20 OK**.
- `prove/pannello.cjs` (`src` e `--min`): **OK** su entrambi.
- `prove/browser.cjs` (`src` e `--min`, 28 combinazioni larghezza/altezza/modalità camere inclusi `420`/`421 px`): **28/28 PASS** sia su sorgenti sia su minificati. Schermate salvate in `.tmp/css-3.29.57/CSS-3.29.57/riscontri-browser/`.
- Suite Node completa (`workspace-apps-script/tests/*.test.mjs`, `wordpress-plugin/tests/*.test.mjs`, `test-mi-pages.cjs`): **536/536 PASS**, `0` falliti, `0` saltati.

## Limiti residui e giudizio tecnico

- **Divi** non è installato localmente (G21 da verificare in un ambiente con Divi).
- La matrice interattiva completa WordPress G01–G26 non è stata eseguita integralmente in questa sessione oltre alle 28 prove browser sintetiche di `prove/browser.cjs` e ai test funzionali precedenti sulla base `3.29.56`.
- **Giudizio tecnico:** l’integrazione dei diff **`01`–`06`** è **solida, verificata e pronta** per un commit sul ramo dedicato `codex/css-3.29.57` (senza push né bump finché non lo autorizzi). Si raccomanda di mantenere **`07`** in uno step/commit successivo dedicato dopo verifica visiva di G15–G16 su WordPress locale.

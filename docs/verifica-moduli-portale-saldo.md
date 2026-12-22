# Verifica modularizzazione portale e saldo pubblico e correzione wizard

## Perimetro, ramo e integrazione build/CI

- **Ramo dedicato:** `codex/moduli-portale-saldo` (derivato dalla base locale aggiornata con WP-Cron, C29, diagnostica camere e `3.29.54`; baseline fissata nel commit `7647c4c`).
- **Passaggio 1 — Modularizzazione pura (commit `b62f070`):** applicati in ordine `01-build.diff`, `02-portal.diff`, `03-public-balance.diff` e `04-tests.diff` su `wordpress-plugin/modulo-iscrizioni/`. Nessuna modifica di versione plugin (`3.29.54`), nessun confezionamento ZIP, nessuna pubblicazione e nessun accesso a servizi esterni o produzione.
- **Integrazione build, CI e pacchetto pubblico:**
  - [tools/asset-build/build.cjs](tools/asset-build/build.cjs) esegue `build-mi-management.cjs` e `build-mi-pages.cjs` in modalità `--check` durante `--check` e in scrittura (`--write`) prima di minificare in `assets/min/` e generare `assets/min/manifest.json`.
  - [tools/verify.ps1](tools/verify.ps1) esegue `test-mi-pages.cjs`, `tests/mi-audit/logic.cjs` e `build-mi-pages.cjs --check-assets` prima di `build.cjs --check`.
  - [.github/workflows/sanitization.yml](.github/workflows/sanitization.yml) verifica `test-mi-pages.cjs`, `tests/mi-audit/logic.cjs`, `wizard-race.test.mjs` (via `wordpress-plugin/tests/*.test.mjs`) e `build-mi-pages.cjs --check-assets` in sola lettura prima della verifica dei minificati.
  - [tools/package-3.29.54.ps1](tools/package-3.29.54.ps1) esclude già `^(src|tools|tests)/` dall'artefatto distribuibile.

## Hash SHA-256 prima e dopo

| File (`wordpress-plugin/modulo-iscrizioni/`) | Base locale (`7647c4c`) | Dopo Passaggio 1 (`b62f070`, modularizzazione pura) | Dopo Passaggio 2 (diff 05 + build) | Esito |
|---|---|---|---|---|
| `assets/portal.js` | `8f39aaacb9ef8d1cb803f555f55cc9a2c7e62b9f8b2ca6281209ddd7e2767ea3` | `8f39aaacb9ef8d1cb803f555f55cc9a2c7e62b9f8b2ca6281209ddd7e2767ea3` | `b7397909577457d3c970a33bcd652c325f8bd36157d597015366c09401fd0d00` | Parità esatta al Passaggio 1; aggiornamento intenzionale al Passaggio 2 |
| `assets/public-balance.js` | `837ec6cada4f970aa20cbbb945daeee63992b52ffb0aadd253dc534a9b857605` | `837ec6cada4f970aa20cbbb945daeee63992b52ffb0aadd253dc534a9b857605` | `837ec6cada4f970aa20cbbb945daeee63992b52ffb0aadd253dc534a9b857605` | Invariato in entrambi i passaggi |
| `assets/min/portal.js` | `655e10ae467ca54394838f0f074ca9d461ba2d2091fbe8e9adb0fae8f8d5639a` | `655e10ae467ca54394838f0f074ca9d461ba2d2091fbe8e9adb0fae8f8d5639a` | `f78c1aa2aa2c936e8e0704346dc0b5489dba8e8d439be19ce01c7946d85e7619` | Parità esatta al Passaggio 1; rigenerato con `esbuild` al Passaggio 2 |
| `assets/min/public-balance.js` | `0eebe4ba0e5f8141f17b967be07de3b0c59e6b72dcfd900dbf5d4bd3ed1dad85` | `0eebe4ba0e5f8141f17b967be07de3b0c59e6b72dcfd900dbf5d4bd3ed1dad85` | `0eebe4ba0e5f8141f17b967be07de3b0c59e6b72dcfd900dbf5d4bd3ed1dad85` | Invariato in entrambi i passaggi |
| `assets/min/manifest.json` | `6ee4129ee6c8f1679f5b59f8d80630b60d33e547287faa55cf7583128e9154e2` | `6ee4129ee6c8f1679f5b59f8d80630b60d33e547287faa55cf7583128e9154e2` | `2fa93ef6df2408a27dfa2883ab5bca0f29eb320823c92413cc106b239b52295b` | Aggiornato il solo ingresso di `portal.js` al Passaggio 2 |

## Diff effettivi del Passaggio 2 (correzione wizard)

```diff
--- a/wordpress-plugin/modulo-iscrizioni/src/portal/wizard-payments-progress.js
+++ b/wordpress-plugin/modulo-iscrizioni/src/portal/wizard-payments-progress.js
@@ -5,8 +5,7 @@
     let previewId = 0;
     let paymentIssues = [];
     let quotePreview = null;
-    const refreshPayments = async () => {
-      const requestId = ++previewId;
+    const refreshPayments = async (requestId) => {
       quotePreview = null;
       if (form.elements.namedItem('pricing_mode')?.value === 'ZERO') {
         skipPayments = true;
@@ -37,7 +36,10 @@
       }
     };
     const goTo = async (target, direction = 1) => {
-      if (target >= paymentStep) await refreshPayments();
+      // Anche un ritorno senza anteprima rende obsoleta la navigazione in sospeso.
+      const navigationId = ++previewId;
+      if (target >= paymentStep) await refreshPayments(navigationId);
+      if (navigationId !== previewId) return;
       index = skipPayments && target === paymentStep ? target + direction : target;
       validateWizardRelations();
       show();

--- a/wordpress-plugin/modulo-iscrizioni/src/portal/wizard-submit.js
+++ b/wordpress-plugin/modulo-iscrizioni/src/portal/wizard-submit.js
@@ -59,7 +59,7 @@
 	  }
       event.preventDefault();
       const invalidStep = steps.findIndex((step) => step.contains(invalid));
-      if (invalidStep >= 0) index = invalidStep;
+      if (invalidStep >= 0) { ++previewId; index = invalidStep; }
       invalid.closest('details')?.setAttribute('open', '');
       show();
       invalid.reportValidity();
@@ -72,6 +72,7 @@
       setTimeout(() => { firstInvalidField = null; }, 0);
       const invalidStep = steps.findIndex((step) => step.contains(event.target));
       if (invalidStep < 0) return;
+      ++previewId;
       index = invalidStep;
       event.target.closest('details')?.setAttribute('open', '');
       show();
```

Il bundle ricomposto `wordpress-plugin/modulo-iscrizioni/assets/portal.js` recepisce gli stessi quattro punti diff nei blocchi `wizard-payments-progress` (righe 265–302) e `wizard-submit` (righe 569–585). La regressione dedicata è conservata in `wordpress-plugin/tests/wizard-race.test.mjs`.

## Risultati per scenario e verifiche eseguite

| Controllo / Scenario | Esito | Note |
|---|---|---|
| Parità Passaggio 1 (`confronta-locale.cjs`, `build-mi-pages.cjs --check`, `--check-assets`) | Superato | Corrispondenza esatta dopo normalizzazione LF e hash identici su sorgenti, minificati e `manifest.json` |
| Fallimento intenzionale su modulo modificato senza ricompilazione | Superato | Modifica simulata di `src/portal/wizard-render.js` in copia temporanea respinta con codice `1` (`Bundle divergente: portal.js`) |
| Riproduzione preliminare `facoltativo/wizard-race.cjs` (prima di diff 05) | 2/5 superati, 3/5 falliti | Riprodotti: ritorno senza anteprima (`[0, 2]`), due richieste invertite (`[3, 2]`), errore superato (`[0, 2]`) |
| `facoltativo/wizard-race.cjs` dopo diff 05 | 5/5 superati | Tutti i casi passano con `05-wizard.diff` |
| `wordpress-plugin/tests/wizard-race.test.mjs` | 6/6 superati | Include i 5 casi di navigazione e l'interruzione via evento `invalid` da `wizard-submit.js` |
| `wordpress-plugin/modulo-iscrizioni/tools/test-mi-pages.cjs` | 18/18 superati | Copre builder, errori `@include`, cache portale, saldo pubblico su `src` e `min`, ripristino e date wizard, lookup/anteprima concorrenti |
| `tools/verify.ps1 -SkipPhp` (dopo build finale) | Superato | Suite Node completa (inclusi `wizard-race.test.mjs` e `test-mi-pages.cjs`), `tests/mi-audit/logic.cjs` (9/9), `build-mi-pages.cjs --check-assets`, `build.cjs --check`, `verify.cjs` (7/7) e `check-sanitization.ps1` |
| `wordpress-plugin/tests/room-diagnostics-panel.cjs` | 1/1 superato | Copertura UI C29 preservata |
| Sintassi PHP 7.4.33 e 8.3.33 (`php -l`) su tutto `modulo-iscrizioni` | 0 errori | Controllati tutti i file `.php` con `.tmp/php74-plan/php.exe` e `.tmp/php-runtime/php.exe` |
| Suite PHP CI `compatibilita-php74` (PHP 7.4.33) | 9/9 superati | Tutte le 9 verifiche CI passate |
| Suite PHP CI `tests` (PHP 8.3.33 con `mbstring`, `gd`, `openssl`) | 104/104 superati | Tutte le 104 esecuzioni previste dal job `tests` passate |
| Suite PHP locali aggiuntive (`room-diagnostics-rules.php`, `wp-cron-expiry.php`, `cache-model.php`) | 3/3 superati | Copertura regole C29, WP-Cron e modello cache `3.29.53` |
| Matrice WordPress/browser locale (`P01`–`P08`, `S01`–`S06`, `R01`–`R02`) e suite InnoDB | Non eseguita | Assenza in questo ambiente di MariaDB/MySQL attivo, `ext/php_mysqli.dll`, installazione WordPress locale, modulo Python `playwright`/Chromium e tema Divi originale |

## Limiti residui

1. Tutte le verifiche eseguite su `portal.js` e `public-balance.js` utilizzano simulazioni DOM/rete tramite `node:vm`; la verifica interattiva su browser reali (desktop `1366 × 768` e smartphone `375 × 812`) e l'integrazione end-to-end con WordPress e Divi restano da completare nell'ambiente locale WordPress.
2. In questo ambiente non sono state rieseguite le suite InnoDB con database MariaDB (`economic-innodb`) né i runner WP-Cron: restano pertanto validi i rilievi già documentati in `docs/verifica-wp-cron.md` (inclusi i tre fallimenti InnoDB della base e l'intermittenza C29 segnalata).
3. Alcune suite isolate presenti in `wordpress-plugin/tests/` ma escluse dal workflow CI (come `management-default-event.php`, `portal-management-http-status.php` e alcune suite dipendenti da `mysqli` o stub globali precedenti alla `3.29.53`) non sono eseguibili senza il proprio fixture DB/stub dedicato.

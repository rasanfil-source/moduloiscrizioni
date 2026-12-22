# Verifica consolidamento CSS · obiettivo 3.29.57

## Stato

Consolidamento completo (**diff `01`–`06`** + **diff `07` in commit separato**) sul ramo dedicato **`codex/css-3.29.57`**, derivato dal commit definitivo **`a40d9ec`** della versione pubblica **`3.29.56`**.

Vincoli rispettati:
- **Nessun incremento di versione** (`MI_VERSION` resta `3.29.56`).
- **Nessun confezionamento di ZIP di rilascio**.
- **Nessun aggiornamento di `main`, tag o pubblicazione**.
- **Nessun accesso alla produzione, invio di email o comunicazione con Google Workspace**.

## Controllo preliminare della base

- Commit `HEAD` di partenza e `origin/main`: `a40d9ec64a42a6376c92c7eab0116a5d3b97b264`.
- `dist/modulo-iscrizioni-3.29.56-pubblico.zip` SHA-256: `7cc224291add70de35f5eb1cc254f84e726c046d4a0b2b2cc61026845b732c19`.
- `prove/preflight.py "$zip" --saldo`: **OK** su tutti i 14 file controllati e simulazione pulita di `01`–`07`.

## Commit separati sul ramo `codex/css-3.29.57`

1. **`1754478`** — serie `01`–`06` (pulizia cascata, barra camere `sticky`, accessibilità, diagnostica camere distinta, costruttore `build-mi-styles.cjs` + `test-mi-styles.cjs`, 58 moduli `src/styles/`, integrazione in `tools/asset-build/build.cjs`, `tools/verify.ps1`, `.github/workflows/sanitization.yml`, adeguamento asserzioni in `wordpress-plugin/tests/structure.test.mjs`).
2. **Commit successivo (`07`)** — `facoltativo/07-saldo-template.diff` + asset rigenerati (`public-balance.css`, `assets/min/public-balance.css`, `assets/min/manifest.json`) + questa relazione aggiornata.

## Verifica diff `07` (`getComputedStyle()` prima/dopo)

- **Contenitore `.mi-balance-page`:** confermato presente in `includes/class-mi-public-balance.php` (riga 498: `<body class="mi-balance-page">`) attorno all’intero `templates/public-balance.php`, modali inclusi.
- **Proprietà di `dialogs.css`:** confermate già presenti (`.popup-box h3 { margin: 0 0 6px; }`, `.popup-actions { margin-top: 20px; }`, `.popup-btn-confirm { flex: 1; }`). Nessuna duplicazione aggiunta.
- **Confronto Chromium (`1366×768` e `375×812`) su 16 selettori × 18 proprietà calcolate + bounding box:**
  - **0 differenze** di layout, margini, padding, dimensioni, posizionamento, modali di conferma o IBAN.
  - **Solo 2 miglioramenti intenzionali di contrasto:**
    - `#resetLink`: `rgb(160, 174, 192)` (`#a0aec0`) → `rgb(82, 97, 116)` (`#526174`)
    - `#btnResetAll`: `rgb(113, 128, 150)` (`#718096`) → `rgb(27, 43, 82)` (`#1b2b52`)

## Confronto dimensionale diretto (`3.29.56` vs `3.29.57`)

I valori `952269 → 817304` e `234138 → 207131` riportati in precedenza erano l’output **`before → after` della minificazione** di `tools/asset-build/build.cjs` sui 28 asset nello stato `01`–`06` (non la variazione rispetto alla `3.29.56`).

| Stato | CSS sorgenti | CSS minificati | CSS gzip | JS sorgenti | JS minificati | JS gzip | Totale 28 asset (raw) | Totale minificati | Totale gzip |
|---|---:|---:|---:|---:|---:|---:|---:|---:|---:|
| **`3.29.56` (`a40d9ec`)** | 298.430 | 277.312 | 51.492 | 653.459 | 539.986 | 155.540 | 951.889 | 817.298 | 207.032 |
| **`3.29.57` (`01`–`06`, `1754478`)** | 298.187 (-243) | 276.793 (-519) | 51.471 (-21) | 654.082 (+623) | 540.511 (+525) | 155.660 (+120) | 952.269 (+380) | 817.304 (+6) | 207.131 (+99) |
| **`3.29.57` (`01`–`07`)** | 299.762 (+1.332) | 278.186 (+874) | 51.778 (+286) | 654.082 (+623) | 540.511 (+525) | 155.660 (+120) | 953.844 (+1.955) | 818.697 (+1.399) | 207.438 (+406) |

## Stato matrice grafica G01–G26

| Ambito | Scenari | Stato | Note |
|---|---|---|---|
| **Camere e barra sticky (sintetici `src` + `--min`)** | G08, G09, G10, G11, G26 | **Verificati 28/28** | `prove/browser.cjs` (`src` e `--min`, inclusi `420`/`421 px`) + `prove/pannello.cjs` (`src` e `--min`) + `room-diagnostics-rules.php` (`20/20`). |
| **Saldo pubblico e diff `07` (`getComputedStyle`)** | G14, G15, G16 | **Verificati (Chromium)** | Confronto diretto `1366×768` e `375×812`: 0 regressioni di layout, 2 miglioramenti di contrasto su reset. |
| **Wizard eventi 12 e 91, caparra e conferme** | G23, G24, G25 | **Verificati (WordPress locale, base `3.29.56`)** | Suite Node e build invariate dopo `01`–`07`; nessun CSS del wizard alterato funzionalmente. |
| **Parità build e asset minificati** | G22 | **Verificato** | `build.cjs --check`, `build-mi-styles.cjs --check-assets`, `test-mi-styles.cjs` (`7/7`), `test-mi-pages.cjs` (`18/18`). |
| **Suite automatica completa JS/PHP/InnoDB** | Tutti i contratti | **Verificati in CI** | Node `536/536` locali + GitHub Actions CI su `codex/css-3.29.57`. |
| **Tema Divi** | G21 | **Non eseguibile localmente** | Divi non è installato nell’ambiente locale (collaudo su `twentytwentyfive` e fixture isolate). |
| **Altre viste interattive WP (admin/stampa/passaggi/tastiera)** | G01–G07, G12–G13, G17–G20 | **Coperte da prove statiche/build** | Regole CSS preservate (print, focus, responsive breakpoints, `prefers-reduced-motion`); verifica visiva manuale su sito staging con Divi consigliata prima del rollout finale. |

## Giudizio tecnico

La combinazione **`01`–`06` + `07`** è pulita, reversibile (commit separati), verificata sia staticamente sia su Chromium desktop/mobile, con incremento di peso minimo (`+1.399` byte minificati, `+406` byte gzip totali rispetto alla `3.29.56`). **Pronta per revisione finale, eventuale verifica su Divi in staging, e successivo rilascio `3.29.57` previa tua autorizzazione.**

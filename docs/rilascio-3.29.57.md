# Modulo Iscrizioni 3.29.57

Rilascio dedicato al **consolidamento CSS** (`diff 01–07`), alla modularizzazione dei fogli principali, ai miglioramenti di accessibilità e alla correzione dell’interfaccia e diagnostica camere.

## Modifiche principali rispetto alla 3.29.56

- **Pulizia della cascata CSS (`01`):** unite 7 coppie di regole adiacenti identiche e rimosse 5 regole e 5 dichiarazioni duplicate su 6 fogli CSS, mantenendo invariato l’ultimo valore dichiarato per tutte le 8.436 combinazioni verificate.
- **Barra azioni camere confinata (`02`):** convertita da `position: fixed` a `position: sticky` dentro il proprio form (`overflow: clip` su `details[data-room-section]`, flusso normale `position: static` sotto `max-height: 420px`, nascosta in stampa). Elimina la sovrapposizione con conteggio e comandi diagnostici durante lo scorrimento.
- **Accessibilità (`03` e `07`):**
  - contrasto del nome sito nel saldo pubblico aggiornato al token `--mi-ui-primary` (su `#f5f7fa` rapporto 12,92 vs 4,25 precedente);
  - supporto `prefers-reduced-motion` per indicatori di caricamento e transizioni della gestione;
  - contrasto migliorato su `#resetLink` e `#btnResetAll` nel saldo pubblico.
- **Diagnostica camere distinta (`04`):** conteggi separati per criticità aggregate, persone in camere oltre capienza e persone da assegnare, con correzione del singolare in `class-mi-room-diagnostics.php`.
- **Modularizzazione e pipeline CSS (`05`, `06`):**
  - introdotti `tools/build-mi-styles.cjs` e `tools/test-mi-styles.cjs`, integrati in `tools/asset-build/build.cjs`, `tools/verify.ps1` e nella CI GitHub (sola lettura);
  - separati i sorgenti dei 5 fogli CSS più articolati in 58 moduli ordinati (`src/styles/` con `order.json`); 5 fogli autonomi invariati; zero richieste HTTP aggiuntive.
- **Template saldo pubblico (`07`):** trasferiti gli stili inline statici di `templates/public-balance.php` nel modulo `src/styles/public-balance/template.css` (confermata tramite `getComputedStyle()` la parità su layout, dimensioni e modali di conferma/IBAN su desktop e smartphone).

## Dimensioni asset (misura diretta, 28 asset)

- CSS sorgenti: `298.430` → `299.762` byte (`+1.332`); CSS minificati: `277.312` → `278.186` (`+874`); CSS gzip: `51.492` → `51.778` (`+286`).
- Totale 28 asset minificati: `817.298` → `818.697` byte (`+1.399`); totale gzip: `207.032` → `207.438` (`+406`).
- Nessuna modifica allo schema del database (revisione `14` invariata) e nessun aggiornamento richiesto su Apps Script (`MI_SCHEMA_VERSION` invariato a `1.14.2`).

## Limiti noti

- **Tema Divi (G21):** non disponibile nell’ambiente locale di collaudo. Si raccomanda una rapida verifica visiva in staging con Divi prima dell’aggiornamento in produzione.

# Note di rilascio — Modulo Iscrizioni 3.29.59

**Data:** 23 dicembre 2026  
**Commit:** `20c5436` (ramo `codex/atomicita-evento-3.29.59`)  
**Versione precedente pubblica:** `3.29.57` (la `3.29.58` è rimasta una candidata interna non distribuita)

---

## Novità e correzioni principali rispetto alla 3.29.57

### Salvataggio atomico degli eventi (3.29.59)
- Introdotto `MI_Portal_Event_Save` (`includes/class-mi-portal-event-save.php`): wizard (`create_event`), modifica rapida (`update_event`) e pubblicazione bozze eseguono le scritture compatibili in una singola transazione InnoDB con verifica `FOR UPDATE` di stato e versione, controllo `CONNECTION_ID()` prima del commit, readback SQL dei metadati `_mi_*` e `_thumbnail_id` (individuando anche errori DB silenziosi) e verifica della proprietà degli slug pubblici.
- Le operazioni asincrone (pianificazione Workspace, promozione lista d'attesa, notifica pubblicazione) sono differite a dopo il `COMMIT`: un errore o rifiuto non lascia modifiche parziali, lock residui o notifiche spurie.
- In caso di rollback dopo l'upload di una nuova copertina (`M01`), vengono rimossi soltanto i file appena caricati con il prefisso univoco della transazione.
- Segnalazione esplicita degli errori nei passaggi finali a bozza/archivio (`N02`).

### Protezione dell'inventario camere e bozze copiate (3.29.59)
- Evitata la ricostruzione silenziosa di `wp_mi_rooms` quando la configurazione delle sistemazioni è semanticamente invariata e sono già presenti righe fisiche o assegnazioni storiche (`56dd872`).
- Corretta la creazione di una **nuova bozza copiata** con metadati `KNOWN` e `wp_mi_rooms` inizialmente vuota (`20c5436`): le 300 camere vengono generate correttamente.
- Rilevazione dei codici camera mancanti o non standard nella diagnostica amministrativa.

### Editor nativo WordPress (N01, 3.29.59)
- Estesa la validazione preventiva dei metadati (`MI_Admin::guard_publication()`) anche agli eventi non ancora pubblicati (`3a73bcb`): in presenza di errori di validazione, titolo e contenuto precedenti vengono conservati senza sovrascrivere modifiche concorrenti.

### Correzioni ereditate dalla candidata interna 3.29.58 (`81d23f2`)
- Correzioni audit `01`–`05`: conservazione delle opzioni alloggio e dei parametri economici inattivi durante le modifiche del solo titolo, gestione omonimi nella ricerca saldo pubblico, ordine delle risposte di sincronizzazione contatti e calcolo delle tratte duplicate.

---

## Compatibilità

- **Schema database:** **nessuna migrazione richiesta** rispetto alla `3.29.57`. Le tabelle `wp_posts`, `wp_postmeta`, `wp_options`, `wp_mi_rooms`, `wp_mi_management_state` e `wp_mi_event_revisions` restano invariate (richiesto motore `InnoDB`).
- **Apps Script (`MODULI AUTONOMO`):** **nessun aggiornamento richiesto**. Il protocollo di sincronizzazione e le chiavi `_mi_workspace_event_*` restano compatibili.
- **Hosting condiviso:** verificato con utente MariaDB dotato dei soli privilegi `SELECT, INSERT, UPDATE, DELETE` sul database dell'applicazione.

---

## Istruzioni di aggiornamento e ripristino

### Aggiornamento dalla 3.29.57
1. Effettuare un backup completo del database e della cartella `wp-content/plugins/modulo-iscrizioni`.
2. Caricare e sostituire il plugin tramite **Plugin → Aggiungi plugin → Carica plugin** usando `modulo-iscrizioni-3.29.59-pubblico.zip` (non richiede disattivazione manuale).
3. Verificare la versione `3.29.59` nella bacheca Plugin e svuotare eventuali cache di pagina/oggetto.

### Ripristino (rollback) alla 3.29.57
1. Caricare `modulo-iscrizioni-3.29.57-pubblico.zip` sovrascrivendo il plugin (lo schema database è pienamente compatibile, non occorre rollback SQL).
2. Svuotare la cache di pagina/oggetto e verificare il caricamento del portale.

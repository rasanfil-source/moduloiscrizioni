# Rilascio 3.28.47

## Correzioni dell’audit

- La nuova iscrizione registra il consenso nel registro eventi, ma non crea un token di riattivazione prima di conoscere la modalità email. La riattivazione dopo una revoca viene accodata solo dal percorso che controlla la modalità e non espone token reali in `PROVA` o `ANTEPRIMA`.
- Il gruppo assegnato all’evento resta selezionabile nell’editor WordPress per il gestore dell’evento, anche quando il suo ambito non contiene gruppi.
- Il cron riprende anche i ripristini del foglio gruppo rimasti pendenti con `synced = revision`; il codice del motivo di conferma della riattivazione è stato ripulito.
- La proiezione Google che risponde `{busy: true}` viene trattata come occupata e riprovabile, invece di essere segnalata come foglio invalido.
- Gli aggiornamenti del limite richieste mantengono i lock MySQL fino al commit o al rollback della prenotazione.
- La preparazione dei banner email evita rete, file temporanei e scritture di cache quando è attiva una transazione. La creazione anticipa la preparazione fuori dalle transazioni di iscrizione e promozione.
- La colonna `source_cancellation_id` è dichiarata prima degli indici nello schema `dbDelta()`.

## Rilievi ricontrollati

- Il caso di prenotazione `EXPIRED` durante l’annullamento evento non è riproducibile: annullamento e transizione scadenza usano lo stesso lock per evento, acquisito prima della selezione dei destinatari.
- L’ordine di salvataggio del titolo e dei metadati in `create_event` non dimostra da solo una perdita di dati: le bozze parziali sono riprendibili e le revisioni pubblicate restano la configurazione autorevole fino al completamento del salvataggio. Nessuna modifica applicata a questo punto.

## Verifiche

- Suite Node `structure.test.mjs`: 194 test superati.
- Suite Apps Script `group-contacts-sheet.test.mjs`: 4 test superati.
- `registration-failures.php`: test superati, inclusi i casi `PROVA`/`ANTEPRIMA` senza token e il lock del limite richieste mantenuto fino al commit.
- Lint PHP dei file modificati: senza errori.

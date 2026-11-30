# Spostamento dei partecipanti tra equipaggi

## a) Stato attuale

Il portale WordPress della segreteria apre il pannello «🚗 Equipaggi e passaggi auto» in `wordpress-plugin/modulo-iscrizioni/assets/portal-management.js:6`. Le richieste di lettura e salvataggio arrivano a `wordpress-plugin/modulo-iscrizioni/includes/class-mi-portal-management.php:37` e alla riga 44. I riferimenti seguenti a `class-mi-travel.php` e `class-mi-travel-crews.php` indicano file nella stessa directory PHP.

La tabella InnoDB definita in `class-mi-travel.php:23` associa ciascun partecipante a una prenotazione e a un evento. Il conducente offre un numero di posti, il passeggero indica il conducente con driver_id. La vista per auto è costruita in `class-mi-travel.php:403`. Il foglio evento resta consultabile direttamente.

## b) Esperienza della segreteria

Ogni auto mostra conducente, disponibilità e passeggeri. Si trascina una tessera con il mouse, si trascina la stessa tessera con il dito su touch, oppure si usano le frecce dalla tessera e si conferma con Invio. Durante il trascinamento l’area di rilascio viene evidenziata. Il rilascio prepara la bozza. La barra fissa in basso permette di confermare o annullare tutta la bozza. Le auto piene appaiono in rosso e rifiutano il rilascio. Il riepilogo elenca nominativi, auto di origine e destinazione e dettagli del viaggio. «Conferma modifica equipaggi» apre la conferma. Il ripristino dopo il salvataggio prepara una nuova operazione da confermare.

## c) Regole di assegnazione

Il limite è il numero di posti offerti dal conducente. Le proposte aperte impegnano un posto. Conducenti e accompagnatori già a bordo sono esclusi dal trascinamento. L’assegnazione automatica cerca di tenere nella stessa auto le persone della stessa prenotazione (`class-mi-travel.php:741`). La segreteria può separarle. Le liste d’attesa restano visibili. Lo spostamento manuale riguarda passeggeri già assegnati o con proposta aperta. Servono permesso di gestione e accesso all’evento.

## d) Dati e concorrenza

Il client invia l’intero insieme di movimenti, la versione letta e un identificatore della richiesta. Il servizio `class-mi-travel-crews.php:49` verifica l’accesso, serializza le modifiche, rilegge lo stato e controlla la capienza finale. Assegnazioni, audit, notifiche accodate e ricevuta della richiesta condividono la transazione. Un errore prima del commit provoca rollback. Ripetere la stessa richiesta già registrata evita ulteriori invii.

## e) Date e fusi

La verifica avviene sul server confrontando l’istante corrente con la partenza UTC di entrambe le auto (`class-mi-travel-crews.php:9`). Occorre una partenza determinata e futura. La chiusura delle iscrizioni pubbliche non anticipa questo limite. La scadenza della proposta riemessa viene limitata alla partenza ed esposta nel fuso configurato in WordPress.

## f) Notifiche

Il salvataggio accoda gli avvisi ai recapiti di prenotazione del passeggero e dei conducenti di origine e destinazione. Se più avvisi hanno lo stesso recapito vengono raggruppati. Per una proposta aperta il passeggero riceve l’annullamento della precedente, i dettagli della sostitutiva e il nuovo termine. Il collegamento personale resta utilizzabile. La revisione distingue due proposte anche se coincidono conducente e scadenza. La spedizione segue la modalità email attiva. Si applica la conservazione del registro tecnico prevista in `docs/decisione-conservazione-email-2026-11-10.md`.

## g) Audit

Ogni movimento genera un evento TRAVEL_CREW_MOVE con identità WordPress dell’operatore, partecipante, conducenti, richiesta e condizioni precedenti e aggiornate. L’audit usa il registro cronologico della prenotazione (`class-mi-travel.php:784`).

## h) Compatibilità

Il pannello carica JavaScript, CSS e dati all’apertura. Lo spostamento marca le prenotazioni coinvolte per la sincronizzazione ordinaria con MODULI AUTONOMO. Il saldo pubblico mantiene il flusso esistente. Il rilascio richiede l’aggiornamento del plugin WordPress e della sua tabella viaggi tramite la migrazione automatica.

## i) Verifica

`wordpress-plugin/tests/travel.php` esercita assegnazioni multiple, capienza, concorrenza sull’ultimo posto, scambi, rollback, replay, versione obsoleta e accettazione della proposta aggiornata dal collegamento personale. `tools/test-crew-board-browser.cjs` esercita trascinamento, tastiera, annullamento e conferma in WebKit. Per il collaudo sul sito usare due sessioni di segreteria e recapiti di prova, verificare la ricezione effettiva delle email, il foglio sincronizzato e il gesto su dispositivo fisico.

## j) Rischi, alternative e sforzo

Una bozza resta nella pagina corrente e si perde abbandonandola. Un esito di spedizione incerto richiede il controllo della coda tecnica. Il database autorevole è WordPress, quindi la transazione e i lock sono InnoDB. HTML drag and drop e Pointer Events evitano una libreria aggiuntiva. Stima orientativa per riprodurre il lavoro: analisi e UX 1 giorno, backend e notifiche 2–3 giorni, interfaccia e accessibilità 1–2 giorni, test e confezionamento 1–2 giorni.

## k) File interessati

- `wordpress-plugin/modulo-iscrizioni/includes/class-mi-travel.php`, `class-mi-travel-crews.php` e `class-mi-portal-management.php` nella stessa directory.
- `wordpress-plugin/modulo-iscrizioni/assets/portal-management.js`, `crew-board.js`, `crew-board.css` e le relative copie di distribuzione in `assets/min/`.
- `wordpress-plugin/modulo-iscrizioni/modulo-iscrizioni.php`, `wordpress-plugin/tests/travel.php`, `tools/test-crew-board-browser.cjs`.
- `docs/rilascio-3.27.161.md`, `docs/distribuzioni-conservate.md`, `tools/package-3.27.161.ps1` e i pacchetti con checksum in `dist/`.

## Domande aperte

Nessuna decisione funzionale pendente. La ricezione nella casella reale, la configurazione del sito installato e il comportamento su dispositivi fisici richiedono un collaudo nell’ambiente di destinazione.

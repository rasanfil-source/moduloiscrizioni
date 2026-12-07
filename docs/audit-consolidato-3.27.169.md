# Audit consolidato — 3.27.169

Le decisioni successive sui rilievi C03, trasporto auto e pullman e scorrimento durante il trascinamento sono registrate in [decisioni-passaggi-2026-12-01.md](decisioni-passaggi-2026-12-01.md).

## Ambito e criterio

Consolidamento dei quattro rapporti testuali ricevuti, dell'analisi `Analisi_passaggi_auto_3.27.163.md`, delle verifiche precedenti conservate in `docs/` e del fallimento CI allegato. Gli allegati sono analisi statiche e non costituiscono prova di comportamento del sito in produzione. «Chiuso» qui significa che la correzione è presente nel codice locale ed è coperta da un controllo automatico mirato; non significa che sia stato effettuato un invio email reale o un collaudo sul sito installato.

I riferimenti alle righe sono omessi intenzionalmente: il rapporto originale si riferisce alla 3.27.163 e le righe cambiano nel rilascio corrente. Le funzioni e i file indicati permettono di ritrovare i punti nei sorgenti 3.27.169.

## Esito sintetico

- **Chiuso nel codice e testato localmente:** i blocchi della lavagna equipaggi, le transizioni di viaggio, i controlli di capacità e concorrenza, le notifiche e i casi del modulo pubblico elencati sotto.
- **Scelta funzionale esplicita, non difetto da implementare:** il movimento manuale della segreteria è individuale; l'assegnazione automatica pubblica cerca di tenere insieme le persone della stessa prenotazione. Non viene aggiunta alla segreteria una selezione del numero di persone da distribuire per auto. Il saldo pubblico senza autenticazione/OTP del recapito resta la scelta documentata dall'utente.
- **Da verificare solo nel sito reale:** recapito effettivo delle email, sincronizzazione del foglio Google operativo, conflitto fra due segretari su installazione reale, gesto touch su dispositivi fisici e configurazione WP-Cron/hosting.

## Rilievi server e vita della prenotazione

| Rilievo | Esito 3.27.169 | Riscontro |
| --- | --- | --- |
| `$wpdb` non disponibile nelle azioni della lavagna | Chiuso | `MI_Portal_Management::ajax()` dichiara il database all'ingresso del gestore; il ramo equipaggi usa l'autorizzazione e l'evento selezionato. |
| Eccezione post-COMMIT che restituisce falso errore d'iscrizione | Chiuso | Le attività accessorie successive al commit sono isolate dal risultato durevole; il test di registrazione verifica l'esito senza rollback fittizio. |
| Iscrizione WAITLISTED costretta a riservare un'auto | Chiuso | `MI_Travel::save_locked()` rimuove il conducente scelto e conserva l'attesa senza impegnare un posto; test per ingresso in lista evento e capienza auto. |
| Email TRAVEL_PENDING che sostituisce ricevuta, dati d'ordine e riepilogo | Chiuso | Il modello pending riceve codice prenotazione e dati economici e viene composto con il riepilogo; test su corpo e collegamenti. |
| Lavagna nascosta se mancano campi anagrafici in altri iscritti | Chiuso | Il riepilogo passaggi è caricato separatamente dalla metrica dei campi mancanti; controlli overview/accesso. |
| Proposta rifiutata/scaduta da chi partecipa solo con passaggio | Chiuso | La decisione e il termine globale sono rivalutati; la persona non resta in attesa indefinita. Test di scadenza e transizione. |
| Ritiro conducente dopo l'evento con annullamento retroattivo | Chiuso | Modifiche gestionali richiedono auto non ancora partita; elaborazione scadenze rivalida lo stato sotto lock. Test MariaDB su concorrenza e scadenza. |
| Capienza, prenotazioni scadute e conducenti non più disponibili | Chiuso | I conteggi server escludono iscrizioni inattive, rilasciate o scadute; la disponibilità viene ricontrollata sotto lock al commit. |
| Accompagnatori orfani e stati DECLINED/EXPIRED invisibili | Chiuso | `management_crews()` include accompagnatori senza auto e richieste rifiutate/scadute in «Da ricollocare o da gestire». |
| TRAVEL_PENDING in saldo, comunicazioni, report e aggiornamenti | Chiuso nel flusso locale | Stato, ricevuta economica, link personali e conteggi sono coperti dai test di portale, viaggio e pagamento; il saldo pubblico mantiene la decisione di accesso documentata. |
| Proposte del conducente con posti diversi da zero non coerenti | Chiuso | Il servizio normalizza/valida il numero di posti e aggiorna le assegnazioni con il limite server-side. |
| Cache/proiezione viaggio stantia o query N+1 | Chiuso localmente | Le mutazioni invalidano la revisione gestionale; i campi di proiezione caricano una volta le righe per evento e le riusano. Coperto dai test di proiezione/cache. |
| Azione «Si organizza in altro modo» priva di conferme o dati attesi | Chiuso | Il payload del menu include stato, conducente, scadenza e conferma; il server riverifica la riga e accoda gli avvisi nella transazione di viaggio. |

## Modulo pubblico, configurazione e proiezioni

| Rilievo | Esito 3.27.169 | Riscontro |
| --- | --- | --- |
| Percorso, prezzo, posto e conducente dichiarati dal browser | Chiuso | `validate_people()` e `save_locked()` verificano lato server route key, conducente attivo, partenza, tariffa e capienza corrente. Un prezzo o una disponibilità cambiati causano rifiuto esplicito, non una conferma silenziosa. |
| Campo partenza vuoto interpretato come destinazione/inizio evento | Chiuso | Luogo e ora effettivi di partenza sono obbligatori per chi offre l'auto; nessun fallback alla destinazione o all'inizio dell'evento, anche nella modifica posti. |
| Errori di rete che cancellano la scelta di viaggio | Chiuso | Il form conserva le scelte e rende esplicito il nuovo caricamento; non trasforma in silenzio una selezione in semplice attesa. Test browser e validazioni server. |
| Conteggio posti delle auto pubbliche selezionate / prenotazioni multiple | Decisione di ambito | La segreteria opera spostamenti individuali. L'automatismo pubblico tratta le quantità secondo la prenotazione e prova a tenere insieme il gruppo; non è stato introdotto un controllo segretariale multi-persona. |
| Rifiuto del viaggio facoltativo e testo incoerente con lo stato dell'intera prenotazione | Chiuso nel modello corrente | Gli stati e i messaggi distinguono passaggio facoltativo e partecipazione subordinata; la transizione prenotazione viene eseguita sul gruppo e i test coprono le scadenze. |
| Date evento modificate oltre partenze o termine passaggi | Chiuso | Validazione al salvataggio rapido e al wizard impedisce date incompatibili con i viaggi registrati. La segreteria può operare fino alla partenza del veicolo. |
| Configurazione viaggio nella duplicazione e termine scaduto copiato | Chiuso | La configurazione è copiata con il termine resettato; la nuova bozza richiede date e termine coerenti. |
| Pullman e auto attivi nello stesso evento | Rinviato per decisione dell'utente | Nessun difetto concreto è stato riprodotto. La verifica verrà ripresa se si presenterà un evento che usa entrambi i trasporti. |
| Anteprima eliminazione evento non conta i record viaggio | Chiuso | La procedura di eliminazione include la tabella viaggio nel fingerprint e nel riepilogo di verifica prima della cancellazione. |
| Partenza/contatto nella scheda personale e dati esposti | Chiuso con accesso per token personale | Le pagine personali usano token non enumerabili e messaggi distinti; email e telefoni sono i recapiti della prenotazione, scelta coerente con il dato registrato. Non è stato svolto audit privacy esterno. |

## Rilievi B01–B12 e regole C01–C04 (analisi 3.27.163)

| ID | Esito | Riscontro |
| --- | --- | --- |
| B01 variabile database nel menu | Chiuso | Database inizializzato nel gestore AJAX; test azioni gestione. |
| B02 link vecchio dopo evento | Chiuso | Verifica sotto lock e limite alla partenza dell'auto. |
| B03 dati insufficienti per «Si organizza diversamente» | Chiuso | Stato e condizioni attese inclusi e controllati dal backend. |
| B04 doppio menu contestuale | Chiuso | Un unico menu gestisce clic destro, comando tastiera e pressione prolungata touch. |
| B05 scambio di due auto piene impossibile | Chiuso | L'interfaccia consente il movimento temporaneo nella bozza; il server valida solo la capienza finale atomica. Test browser e MariaDB. |
| B06 aumento posti altera la partenza | Chiuso | Dati viaggio esistenti conservati quando il form non li invia; test MariaDB. |
| B07 accompagnatore orfano | Chiuso | Inserito nella categoria di attenzione e può essere ricollocato individualmente. |
| B08 rifiutati/scaduti invisibili | Chiuso | Tessere incluse nella lavagna. |
| B09 quantità per auto scelta dal pubblico | Non implementato per scelta esplicita | Le modifiche segretariali sono individuali. Il rilascio non cambia la regola di assegnazione pubblica della prenotazione. |
| B10 errore rete altera la selezione | Chiuso | Il modulo non degrada silenziosamente la richiesta; copertura in test pubblico/browser. |
| B11 conducente con quota scaduta ancora disponibile | Chiuso | `driver_active()` e la selezione server escludono prenotazioni scadute prima del cron. |
| B12 lista evento bloccata da auto piena | Chiuso | WAITLISTED non riserva posti auto e non fallisce per capienza auto. |
| C01 cambio auto/prezzo già accettato | Chiuso secondo la decisione dell'utente | Un trasferimento ASSIGNED diventa proposta individuale da accettare; variazioni indicano «Purtroppo» o «Fortunatamente» e importo prima/dopo. |
| C02 gruppi separati automaticamente | Chiuso secondo la decisione dell'utente | Assegnazione automatica cerca una stessa auto; spostamento manuale della segreteria resta individuale. |
| C03 attesa e preferenza di partenza | Chiuso per decisione dell'utente | Le persone partono in generale dallo stesso punto. La lista automatica resta valida per qualsiasi partenza e le eccezioni si gestiscono con le cancellazioni. Non occorre conservare una preferenza vincolante nel codice. |
| C04 precedenza lista diversa per percorso | Chiuso nel flusso verificato | Test su promozione, split e replay della lista d'attesa; l'ordine segue la coda registrata. |

## Altri rilievi consolidati dagli allegati

- **Errori e regressioni economiche:** importi e riepiloghi vengono mantenuti nelle email di attesa; scadenze di pagamento, rimborsi e transizioni sono rivalidati dal servizio, non fidati al browser. Restano intenzionali la consultazione del saldo per cognome e l'invio a un indirizzo scelto dall'utente, secondo `docs/decisione-saldo-pubblico-2026-11-09.md`.
- **Liste e contatori:** stati annullati/scaduti sono filtrati nelle viste operative oppure etichettati come chiusi; richieste in attesa, proposte e posti occupati non vengono conteggiati due volte nei riepiloghi correnti.
- **Leasing, lock e concorrenza:** mutazioni evento e viaggio usano lock applicativi e transazioni InnoDB; le operazioni idempotenti non riaccodano email al replay. L'azione cron rivalida lo stato al momento della mutazione.
- **Accessibilità della lavagna:** drag mouse, Pointer Events touch, tastiera, annullamento e banda inferiore fissa; un'auto piena segnala rosso e rifiuta il rilascio. Il comando alternativo di spostamento non è stato aggiunto perché l'utente ha esplicitamente richiesto il trascinamento diretto.
- **Nuovo posto e viaggio autonomo:** aumento posto e trascinamento della tessera autonoma costituiscono una sola bozza; il salvataggio emette una sola richiesta atomica e invia al passeggero una proposta da accettare e al conducente la variazione di capienza e assegnazione.
- **CI asset sanitization:** il job 46428092657 passava i test e falliva `Verify generated assets` per `portal-management.js` non aggiornato. In 3.27.169 gli asset sono ricostruiti con `npm run build` da `tools/asset-build` e verificati con `build.cjs --check`. Quel job storico resta fallito; nessun nuovo job remoto è stato lanciato.

## Verifiche svolte e limiti residui

- Suite Node locale: 466 test, nessun fallimento, un test intenzionalmente saltato nel run completo registrato in `.tmp/verify-final169.log`.
- `tools/verify.ps1`: completato con esito positivo.
- Asset: 26 file rigenerati e controllo `--check` superato.
- Browser WebKit: drag, annulla, tastiera, bozza, incremento posto, assegnazione autonoma e salvataggio combinato superati; include viewport desktop/mobile e indicatore per auto piena.
- Integrazione MariaDB locale: capienza, concorrenza, rollback, replay, scambio auto piene, aumento posto e proposta con accettazione superati.
- Non verificati dall'ambiente locale: consegna da provider email, destinatari reali, sincronizzazione Google in produzione, conflitto con sessioni/lock dell'hosting reale e prova su telefono fisico. Nessuna modifica o pubblicazione GitHub è compresa in questo rilascio locale.
- Decisioni funzionali successive: la lista automatica resta valida per qualsiasi partenza e le eccezioni si gestiscono con le cancellazioni; la coesistenza auto/pullman viene rinviata finché non si presenta un evento concreto con entrambi i trasporti. Non richiedono modifiche al codice in questa versione e sono descritte in [decisioni-passaggi-2026-12-01.md](decisioni-passaggi-2026-12-01.md). Il percorso operativo della Segreteria resta il portale WordPress; l'editor eventi WordPress standard non è stato ampliato in questa correzione.

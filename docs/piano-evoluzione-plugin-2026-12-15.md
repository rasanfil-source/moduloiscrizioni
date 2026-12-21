# Piano di evoluzione di Modulo Iscrizioni

Revisione del 15 dicembre 2026 sul plugin 3.28.136, commit 49a4c05. Il piano riguarda WordPress e le interfacce che espone. Non richiede cambiamenti a MODULI AUTONOMO. Per misure, limiti e copertura verificata consultare il [rapporto della fase 0](fase-0-3.28.136.md).

## Ordine di lavoro e criteri di prestazione

### Stato dopo la 3.28.144

Il primo controllo ancora aperto nella fase 0 era la versione minima di PHP. Il workflow eseguiva le prove su 8.3. Un nuovo job usa PHP 7.4 per analizzare i sorgenti distribuiti e provare pubblicazione da configurazione salvata, precedenza dei dati organizzativi e gestione dei fogli associati agli eventi. In locale su PHP 7.4.33 sono passati il lint dei 67 file e le tre prove. Su PHP 8.3 con MariaDB è passata anche la sincronizzazione con ricevuta, ripetizione della richiesta, conflitti e confronto del registro pagamenti. Le fixture sono sintetiche. Il job Linux deve ancora essere eseguito da GitHub Actions.

| Area | Stato dei lavori |
|---|---|
| Contatori e pagamenti | I contatori pubblici hanno l'aggiornamento atomico. La 3.28.140 documenta registro, letture e sincronizzazione del foglio. Conservare le prove di concorrenza e di ripetizione durante gli interventi successivi. |
| Regole evento | Prossimo intervento funzionale: completare il contratto sulle scadenze fra editor, wizard e configurazione salvata. Restano da confrontare opzioni e capienza, comprese bozze, eventi con iscritti e conservazione della revisione pubblica dopo errore. |
| Presentazione | Dopo il passo pagamenti del wizard e il selettore camera restano pannelli costruiti da JavaScript e regole CSS duplicate. Estendere le prove alle interazioni di gestione, trasporti e saldo su telefono e desktop. |
| Compatibilità e manutenzione | Dopo la centralizzazione dei dati parrocchiali restano le conversioni dei modelli email, la lettura delle tratte storiche e la verifica dei residui in MI_Admin e della callback pubblica incorpora_codice. Estrarre progressivamente le responsabilità dei monoliti. |
| Database | Ricerca integrata e misurata nella 3.28.144. Per i job si mantiene l'archivio attuale ai volumi misurati. Prestazioni con traffico operativo e tempi del cron restano distinti dalle misure locali. |

| Fase | Risultato da ottenere prima di procedere |
|---|---|
| 0 · Misure e test | Inventario tracciabile delle prove, esiti ripetibili, differenze note fra ambienti e misure iniziali per i percorsi modificati. |
| 1 · Affidabilità | Contatori concorrenti verificati. Pulizia separata dei soli residui dimostrati. |
| 2 · Regole evento | Identica decisione su dati equivalenti nei tre ingressi. Differenze intenzionali documentate. |
| 3 · Pagamenti | Inventario delle scritture, verifica del registro e confronto di totale, versato e residuo in tutte le viste. |
| 4 · Interfaccia | Schermate equivalenti, meno lavoro del browser e nessuna risorsa estranea alla pagina. |
| 5 · Configurazione | Identità e tratte strutturate, modelli storici e personalizzazioni preservati. |
| 6 · Database | Ottimizzazioni guidate dai tempi osservati e verificate a parità di risultati. |

Per ogni fase confrontare la versione candidata con la stessa base, sullo stesso ambiente, con gli stessi dati e condizioni di cache. Distinguere il primo caricamento dalle ripetizioni. Registrare mediana, 95° percentile, query, picco memoria PHP, byte trasferiti, tempi di visualizzazione e risposta alle interazioni. Separare risposta HTML, rendering e lavoro SQL. Ripetere le serie rumorose prima di attribuire una differenza al codice.

Come soglia iniziale, indagare aumenti ripetibili oltre il 5% del 95° percentile o della memoria. Verificare anche peggioramenti della mediana, nuove query e aumento dei byte iniziali. Finché la variabilità non è nota il 5% è un segnale di verifica, non una garanzia statistica. Accettare costi motivati per affidabilità solo dopo averli quantificati. Nessuna tolleranza per importi errati, doppi invii o posti assegnati due volte.

Estrarre responsabilità dai monoliti gradualmente e mantenere compatibili i punti d'ingresso. Separare organizzazione dei sorgenti e risorse consegnate al browser. Evitare caricamenti globali e nuove dipendenze senza beneficio misurato. La cache delle letture deve rispettare l'aggiornamento di importi, posti e disponibilità.

## Dove intervenire

| Evidenza nei sorgenti di wordpress-plugin/modulo-iscrizioni | Valutazione |
|---|---|
| includes/class-mi-portal.php ha 3.043 righe, con una riga di 6.517 caratteri. includes/class-mi-registration-service.php ne ha 2.579. | Il costo nasce dalle responsabilità che cambiano insieme. Spostare tutta la logica nel servizio iscrizioni aggraverebbe il problema. |
| includes/class-mi-admin.php, righe 1076–1164, includes/class-mi-portal.php, righe 363–453, e includes/class-mi-event-post-type.php, righe 333–409 | Caparre, preparazione dei dati e decisione di pubblicare hanno più percorsi. Esistono già funzioni comuni per date, scadenze e capienza. Va verificata anche la pubblicazione da configurazione salvata senza campi del modulo. |
| includes/class-mi-public-balance.php, righe 98–102, e includes/class-mi-portal.php, righe 1940–1945 | Due richieste simultanee possono leggere lo stesso conteggio e perdere un incremento. MI_Rate_Window costruisce la chiave. Accesso e disponibilità viaggio gestiscono diversamente la contesa. |
| assets/portal.js, riga 595, e wordpress-plugin/tests/structure.test.mjs, riga 1717 | Il test esclude già il campo event_email_contact dal markup PHP del portale. La rimozione via JavaScript appare superflua. Verificare anche estensioni e frammenti caricati dinamicamente. |
| assets/portal.css, portal-management.css e public.css contengono rispettivamente 43, 22 e 25 occorrenze di !important | I conteggi servono a orientare la revisione. Per determinare i conflitti reali occorre osservare gli stili applicati nelle diverse schermate e nei temi supportati. |
| includes/class-mi-modello-email.php, righe 14–22, 247–290 e 1693, e includes/class-mi-public-balance.php, riga 188 | Distinguere valori predefiniti, esempi e testi effettivamente inviati. Le località usate per dedurre il verso di un viaggio sono una regola fragile con effetto visibile. |
| includes/class-mi-email-jobs.php, righe 86, 129 e 222, includes/class-mi-event-deletion.php, riga 343, e includes/class-mi-booking-search.php, righe 26–54 | Alcune scansioni sono già suddivise in lotti. Una ricerca per prefisso e una ricerca dentro testo concatenato hanno costi diversi. Verificare i piani di esecuzione prima di cambiare schema. |

## Sequenza proposta

Ogni intervento deve poter essere verificato e annullato separatamente. La correzione dei contatori può procedere indipendentemente dal lavoro sugli eventi.

### Fase 0. Fissare il comportamento da conservare

- Eseguire la suite esistente e registrare gli eventuali errori iniziali. Partire da event-wizard.php, publication-stored-config.php e audit-publication-regressions.php in wordpress-plugin/tests. Distinguere i test sul testo dei file da quelli che eseguono le regole.
- Preparare casi con dati sintetici per editor, portale e pubblicazione di dati salvati. Registrare esito, motivo, importi in centesimi, stato del post, metadati e revisione pubblica. Verificare la visibilità dell'ultima revisione valida dopo un errore.
- Acquisire schermate ripetibili su telefono e desktop per wizard, gestione, iscrizione e saldo. Registrare tempi e numero di query su un archivio rappresentativo.

Il primo risultato utile è una tabella di differenze riproducibili. Classificare ogni differenza come intenzionale, difetto o decisione aperta prima di uniformare gli esiti.

### Fase 1. Rendere affidabili i contatori pubblici

Introdurre una sola operazione che controlla il limite e registra la richiesta in modo atomico per chiave e finestra. Mantenere separati i criteri delle singole pagine, il controllo dei nonce e i messaggi. Valutare il comportamento con cache persistente e senza, inclusi ritardi, indisponibilità e scadenza. Esplicitare cosa accade se il contatore non è disponibile.

Verificare con richieste concorrenti in ambiente isolato che siano rispettate le soglie attuali di 120 in 5 minuti per il saldo e 10 in 15 minuti per lo stato. Controllare il cambio finestra e l'indipendenza tra chiavi. Lasciare invariata la verifica telefonica facoltativa con la sua pausa dedicata.

### Fase 2. Unificare prima le regole economiche

Separare la lettura dei campi WordPress, del wizard e della configurazione salvata. Ogni ingresso produce gli stessi dati normalizzati, distinguendo valori assenti, non validi e zero. Una funzione PHP indipendente da WordPress restituisce esito e codice del problema. Ogni interfaccia conserva i propri messaggi e il collegamento al campo. Mantenere autorizzazioni, salvataggio e gestione delle revisioni nei rispettivi percorsi.

| Caso pilota | Verifica |
|---|---|
| Quota fissa di 100 euro e caparra di 0, 99,99, 100 o 100,01 euro | Solo 99,99 soddisfa il vincolo di importo positivo inferiore alla quota. |
| Quota calcolata con opzioni incompatibili o escluse | Confrontare con il massimo realmente selezionabile. |
| Caparra percentuale di 0, 1, 99 o 100 | Verificare gli estremi e l'arrotondamento per persona. |
| Evento gratuito, pagamento intero, cambio modalità | Verificare che i vecchi campi inattivi non cambino l'esito. |
| Bozza incompleta, pubblicazione, modifica di evento con iscritti | Confrontare operazioni equivalenti mantenendo le differenze intenzionali fra bozza e pubblicazione. |

Estendere il metodo a scadenze, opzioni e capienza una regola alla volta. Riutilizzare MI_Event_Limits e i validatori esistenti. I controlli JavaScript anticipano il riscontro per l'utente. Il server decide se accettare i dati.

### Fase 3. Verificare la coerenza dei pagamenti

Rilevare tutte le scritture, inclusi storni, richieste duplicate, importazioni e operazioni concorrenti. Conservare MI_Payment_Ledger dove già utilizzato. Unificare le eventuali scritture residue e isolare le letture duplicate solo dopo confronto di importi, transazioni e tempi. Provare due richieste simultanee, una risposta persa, il reinvio e il ripristino dopo errore. Verificare registro, ricevute e saldo per persona.

### Fase 4. Consolidare una schermata alla volta

Cominciare dal passo del wizard relativo ai pagamenti. Estrarre il modello dei dati da visualizzare e il template PHP con escaping contestuale. Generare direttamente il controllo corretto e l'ordine iniziale dei campi. Riservare JavaScript alle interazioni, alle anteprime e agli aggiornamenti dinamici. Consolidare le regole CSS del componente usando i valori condivisi di ui-tokens.css dove appropriato.

Verificare a 390 e 1280 pixel, con tastiera, errori di validazione, ritorno al passo precedente e riapertura di una bozza. Confrontare sia l'aspetto sia i dati inviati. Passare poi a gestione e saldo. Tenere le modifiche di sola formattazione in commit separati.

Estendere il confronto visivo ad accesso, elenco eventi, wizard, gestione, pagamenti, iscrizione, saldo e trasporti. Verificare con i temi supportati prima di introdurre livelli CSS. Preferire textContent per testo semplice e protezioni specifiche per HTML, attributi, URL e JSON.

### Fase 5. Isolare compatibilità e configurazione

- Cercare riferimenti diretti, callback dinamici e integrazioni esterne prima di rimuovere codice. Iniziare dagli helper di cache locali di public-balance.js e dai metodi privati di MI_Admin. Verificare separatamente il metodo pubblico incorpora_codice. gasPost è attivo e il suo nome può essere aggiornato insieme ai chiamanti.
- Centralizzare identità, recapiti e luogo di pagamento, mantenendo i valori attuali come predefiniti e rispettando le personalizzazioni. Verificare anteprima, invio e reinvio con modelli storici e personalizzati. Isolare le conversioni dei testi preesistenti prima di valutarne la rimozione.
- Usare un dato esplicito per il verso della tratta quando disponibile. Conservarne la lettura storica per i dati precedenti e prevedere una dicitura neutra per i nuovi casi ambigui.
- Scegliere una convenzione per i nuovi nomi interni. Preservare chiavi JSON, metadati, hook e contratti esterni. Separare in seguito composizione e trasporto email, disponibilità e presentazione del viaggio, query e rendering amministrativo, seguendo la frequenza delle modifiche.

### Fase 6. Decidere gli interventi sul database con misure ripetibili

Distinguere il job di preparazione e programmazione dagli esiti individuali della outbox. Valutare una tabella dedicata ai job soltanto dopo aver misurato contesa e costi di recupero. Separare la ricerca entro evento da quella su tutti gli eventi autorizzati.

Misurare ricerca iscrizioni, apertura elenco eventi, coda email ed eliminazioni con dati sintetici a volume attuale e dieci volte maggiore. Confrontare a cache fredda e calda il tempo entro cui termina il 95% delle richieste, le righe esaminate, la memoria di picco e il ritardo dei job. Usare EXPLAIN sulle query dominanti.

Provare prima filtri per evento, paginazione e lettura dei soli ID dove consentito. Controllare completezza e ordinamento dei risultati. Introdurre indici di ricerca o tabelle dedicate ai job solo in presenza di un problema misurato e di un vantaggio verificato. Per eventuali migrazioni prevedere copia a lotti, confronto dei risultati, prova di ripresa dopo interruzione e ritorno alla lettura precedente senza doppi invii.

## Decisioni operative dopo la 3.29.1

### A. Limiti per IP e proxy

Su indicazione del responsabile del servizio, si esclude dal piano corrente l’intervento sui limiti per IP e sulla configurazione dei proxy. Le persone si iscrivono normalmente da luoghi diversi. Si mantengono le protezioni attuali. La decisione riguarda la distribuzione attesa degli accessi e lascia aperte le prove di concorrenza sulla capienza. Si può riesaminare il punto se emergono segnalazioni di blocchi collettivi.

### B. Scadenze e liberazione dei posti

Il volume di riferimento è di circa 300 iscrizioni al massimo per evento. È una stima operativa, distinta dalla capienza configurabile e dal numero di prenotazioni che scadono insieme. Il dimensionamento va fatto sulle righe effettivamente scadute e ancora da elaborare.

Con 50 prenotazioni per esecuzione e una pianificazione ogni cinque minuti, 300 prenotazioni in scadenza simultanea richiedono sei esecuzioni. Con cron puntuale, l’ultima inizia 25 minuti dopo la prima, quindi entro circa 30 minuti dalla scadenza. La stima presuppone che tutti i lotti vadano a buon fine e che altre scadenze non occupino parte dei lotti. Il tempo effettivo comprende anche l’elaborazione e gli eventuali ritardi del cron.

Priorità ridotta. Prima di introdurre un meccanismo di prosecuzione automatica, misurare su dati sintetici il tempo di rilascio dei posti e di avanzamento della lista d’attesa con 50, 150 e 300 prenotazioni scadute insieme. Verificare separatamente la regolarità del cron sull’hosting. Valutare modifiche in base ai ritardi osservati nei volumi indicati.

## Stato dopo la 3.29.8

La separazione dei sorgenti delle quattro classi indicate è completata per i principali blocchi operativi. I punti di ingresso e lo stato condiviso restano nelle classi originali tramite trait. Il lavoro non introduce servizi con dipendenze iniettate. Il [rapporto di verifica](verifica-scomposizione-3.29.8.md) documenta confronto dei metodi, test e misure locali.

## Verifica successiva alla 3.29.8

Il caricamento differito delle iscrizioni resta escluso per [benefici incerti](verifica-caricamento-iscrizioni-3.29.8.md).
Lo strumento CSS ora conserva ordine, dichiarazioni ripetute e priorità.
Dopo l'installazione delle dipendenze in tools/asset-build, eseguire
`node tools/css-consolidate.mjs --dry-run` per la sola analisi.
Non restano fusioni consecutive nei quattro fogli esaminati. I selettori
distanti richiedono un controllo della cascata per singolo componente.

Con `node tools/compare-portal-css.cjs .tmp/lazy3299` e Playwright WebKit
ho confrontato i frammenti locali create-base.html, events-base.html e
card-base.html prodotti da WordPress 3.29.8 (versione del plugin).
Le sei coppie di screenshot sono identiche senza overflow orizzontale.
Mediane in ms su 20 alternanze dopo due riscaldamenti, sorgente / minificato.

| Larghezza | Wizard | Elenco | Scheda |
|---|---|---|---|
| 390 | 9 / 8 | 21 / 21 | 25 / 24 |
| 1366 | 7 / 7 | 15 / 15 | 19 / 19 |

La misura riguarda applicazione di ui-tokens e portal e calcolo del layout.
Sono esclusi tema, script, rete e tempi server. I frammenti sintetici restano
locali. Le differenze di 1 ms non dimostrano un miglioramento.

Prossimi interventi in ordine di verifica

1. Isolare la lettura delle disponibilità di viaggio dietro una dipendenza
   sostituibile, con confronto sui dati di camere e iscrizioni esistenti.
2. Separare le query delle iscrizioni dalle regole mantenendo invariati
   transazioni, registro pagamenti e sincronizzazione dei fogli.
3. Riesaminare ricerca e code soltanto su evidenza di ritardi misurati.

## Verifica dopo la 3.29.16

Le letture indicate ai punti 1 e 2 sono ora in MI_Travel_Availability_Repository
e MI_Registration_Repository. Resta il criterio del punto 3 per ricerca e code.
Il test Workspace su main (f2eb140) richiede schema 1.14.2 o successivo
della serie 1 e protocollo di firma 1.

Nel portale riservato la regola finale per i link del menu ha specificità
maggiore e copre tutti gli schermi. Rimosse sette dichiarazioni precedenti
su padding, dimensione del testo, interlinea, altezza minima e spazi.
Restano le regole per stampa e dimensionamento flessibile.

Confronto locale WebKit con i frammenti sintetici di lazy3299, menu aperto
fino a 760 px. Wizard, elenco e scheda identici in 24 confronti a 390,
600, 601, 760, 761, 1100, 1101 e 1366 px, senza overflow orizzontale.
Mediane prima/dopo in ms su 20 alternanze per vista, esclusi server e rete.
390 px: 7/8, 15,5/16, 20/21,5. 1366 px: 8/8, 19/17, 16/16,5.
La singola serie non dimostra un vantaggio di velocità.
Per ripetere, usare il checkout precedente e passare il nuovo portal.css
come secondo argomento a tools/compare-portal-css.cjs dopo la cartella HTML.

## Riesame dopo la 3.29.18

La 3.29.17 ha separato le letture di disponibilità e la 3.29.18 ha isolato il trasporto Workspace. La [3.29.19](rilascio-3.29.19.md) isola la compatibilità dei modelli e rimuove i metodi privati inutilizzati di MI_Admin. La vecchia cache lookupCache non compare più nel saldo. gasPost serve ancora le richieste e il metodo pubblico incorpora_codice resta disponibile per integrazioni esterne.

Interventi aperti in ordine proposto

1. Completato nella [3.29.20](rilascio-3.29.20.md) il distacco delle regole di precedenza tra organizzazione, gruppo ed evento dalle letture di WordPress. Verificati logo nascosto, anteprime e modelli personalizzati.
2. Esaminare per componente i blocchi costruiti in portal-management.js e portal.js, con confronto grafico e di prestazioni prima di spostarli. Le occorrenze di innerHTML da sole non indicano un difetto.
3. Isolare la deduzione della direzione dei pullman in MI_Public_Balance. Conservare il riconoscimento delle tratte storiche quando manca la direzione strutturata.
4. Misurare il ritardo dei job in wp_options e i costi della ricerca prima di cambiare persistenza o indici. La prova locale sui messaggi non misura la contesa in produzione.

## Condizioni di rilascio

Ogni rilascio deve superare la suite di riferimento e i nuovi casi interessati, senza differenze funzionali inspiegate. Conservare la consultazione pubblica per cognome, il recapito email scelto dal richiedente, la verifica telefonica opzionale e i link di consultazione senza login. Verificare la compatibilità con PHP 7.4 dichiarata dal plugin. Per ogni variazione distribuita usare una nuova versione e nuovi ZIP secondo le regole del progetto. Questo documento non modifica il plugin.

3.29.21 — Completato il passaggio della sezione alloggi del wizard alla vista PHP. Restano i pannelli dinamici di portal-management.js.

3.29.22 — Spostati in vista i modelli di presenze, filtri, intestazione ed equipaggi. Restano da esaminare assegnazione camere, dettaglio iscrizione e sincronizzazione foglio.

3.29.23 — Consolidati controlli camere, intestazione e avvisi del dettaglio, anteprima del foglio. Restano dinamici, tra gli altri, il prospetto economico individuale e le righe del piano camere.

3.29.25 — Consolidati prospetto economico individuale e righe del piano camere nella vista del portale. Le scelte per tipologia sono riutilizzate solo durante il singolo aggiornamento della tabella.

## Riesame dopo la 3.29.25

La 3.29.26 sposta in vista l’anteprima del cambio camera e completa il punto 3. MI_Option_Rules riconosce le vecchie tratte solo in assenza di una direzione valida. Il saldo mantiene le regole di precedenza tra impostazioni correnti e dati salvati.

Restano da esaminare, in ordine proposto

1. Elenco e ricerca partecipanti, contatti, ordinamento e stampa in portal-management.js. Confrontare anche permessi, filtri e paginazione su archivi con più eventi.
2. Finestra di dettaglio e stati di caricamento in portal.js, regole CSS residue e separazione progressiva dei gestori dalle query e dalle viste.
3. Ritardo dei job email, tempi del cron e costo delle ricerche sotto traffico operativo. Le misure locali non giustificano da sole una migrazione di wp_options o nuovi indici.

## Aggiornamento 3.29.27

Consolidati elenco partecipanti, ricerca, contatti, ordinamento e stampe del punto 1. La paginazione del server resta autorevole. Le [note di rilascio](rilascio-3.29.27.md) riportano i confronti locali. Restano aperti i punti 2 e 3.

## Aggiornamento 3.29.28

Scheda iscrizione e caricamenti del portale consolidati. Vedi [verifiche](rilascio-3.29.28.md).

## Aggiornamento 3.29.29

Separata la vista di conferma delle bozze ([prove](rilascio-3.29.29.md)). Restano il riepilogo evento, il rapporto annuale e le parti dinamiche del piano camere, il CSS residuo per componente e la separazione fra gestori e query. Servono ancora misure operative su cron, ritardi email e ricerca prima di valutare indici o migrazioni.

## Aggiornamento 3.29.30

Consolidati riepilogo evento e rapporto annuale ([prove](rilascio-3.29.30.md)). Restano piano camere, CSS residuo, separazione dei gestori dalle query e misure operative.

## Aggiornamento 3.29.31

Consolidati inventario, preferenze, avvisi, configurazione delle doppie e filtri del piano camere ([prove](rilascio-3.29.31.md)). Restano CSS residuo, separazione dei gestori dalle query e misure operative.

## Aggiornamento 3.29.32

Rimosse le dichiarazioni CSS superate in cinque fogli ([prove](rilascio-3.29.32.md)). Restano la separazione fra gestori e query e le misure operative.

## Aggiornamento 3.29.33

Separazione delle query di gestori e viste del portale. Restano misure di scadenze simultanee e traffico operativo ([prove](rilascio-3.29.33.md)).

## Aggiornamento 3.29.34

Separate le query di amministrazione. Nel test locale delle scadenze a 50, 150 e 300 iscrizioni servono 1, 3 e 6 lotti, con 10 offerte già nel primo lotto. Da verificare separatamente il cron effettivo sul server. ([prove](rilascio-3.29.34.md)).

## Aggiornamento 3.29.35

Ottimizzate le letture di avvio. Prossimi passi: osservatori DOM e sincronizzazione push, hash autonomi per gli asset caricati su richiesta, poi valutazione della prima pagina insieme al riepilogo. ([prove](rilascio-3.29.35.md)).

## Aggiornamento 3.29.36

Ridotte le scansioni DOM e le sincronizzazioni push ripetute. Prossimo intervento: hash autonomi per le risorse degli equipaggi. ([prove](rilascio-3.29.36.md)).

## Aggiornamento 3.29.37

Separata la versione delle risorse equipaggi. Prossimo passo: misurare e sperimentare la prima pagina nella risposta del riepilogo, mantenendo permessi e coerenza. ([prove](rilascio-3.29.37.md)).

## Aggiornamento 3.29.38

Prima pagina integrata nel riepilogo ordinario. Da valutare separatamente il costo della query principale nelle pagine pubbliche, con prove di compatibilità per SEO e tema. ([prove](rilascio-3.29.38.md)).

## Aggiornamento 3.29.39

Ottimizzate le pagine autonome di iscrizione. Resta da verificare la combinazione effettiva di tema e plugin SEO in una copia locale completa. ([prove](rilascio-3.29.39.md)).

## Aggiornamento 3.29.40

Separate le letture di iscrizioni e inviti dei passaggi. Restano da separare altri accessi ai dati in MI_Travel, incluse le operazioni sui collegamenti personali. Da verificare su copia completa Divi e SEO. Restano da misurare con dati operativi cron, ritardi email, ricerca, compressione e cache hosting. Nessuna migrazione dei job, modifica degli indici o esclusione selettiva dei plugin senza evidenze. ([prove](rilascio-3.29.40.md)).

## Aggiornamento 3.29.41

Separata la gestione dei link personali dei passaggi. Restano le ulteriori letture e scritture di MI_Travel e le verifiche operative già indicate. ([prove](rilascio-3.29.41.md)).

## Aggiornamento 3.29.42

Separati gli accessi SQL applicativi di MI_Travel e dei trait di decisione, presentazione e notifica. Schema di installazione invariato. Restano le misure operative e la compatibilità con tema e plugin SEO attivi. ([prove](rilascio-3.29.42.md)).

## 3.29.43

Separata la ricerca trasversale dei partecipanti. Restano da isolare altre query di MI_Management_Service e MI_Spedizione_Email. Da verificare in ambiente dedicato Divi e SEO, cache, compressione, cron, ritardi dei job e costi delle ricerche su traffico reale prima di valutare nuovi indici o migrazioni.

## 3.29.44

Registrazione Divi esclusa nel portale autonomo e nelle sue azioni AJAX. Caricamento su richiesta dei servizi di gestione, elenco e rapporto annuale. Da collaudare con una copia locale del tema Divi e del Visual Builder reali.

## 3.29.45

Separate le letture della scheda iscrizione e unificata la lettura degli storici di presenza e identità. Restano le query di elenco e scrittura in MI_Management_Service, la separazione degli accessi dati in MI_Spedizione_Email e le verifiche di ambiente indicate nelle versioni precedenti.

## 3.29.46

Separate le letture di elenco e riepilogo. Prove su 300 partecipanti in [note di rilascio](rilascio-3.29.46.md). Restano le scritture di gestione, gli accessi dati delle email e le verifiche di ambiente.

## 3.29.47

Separate le scritture dirette di MI_Management_Service nella stessa transazione. Verifiche di concorrenza, rollback ed economia nelle note di rilascio. Restano le letture di supporto alle modifiche, gli accessi dati delle email e le verifiche di ambiente.

## 3.29.48

Eliminate le letture SQL dirette da MI_Management_Service, mantenendo i blocchi e la verifica delle revisioni. Restano la separazione degli accessi dati in MI_Spedizione_Email e le verifiche di ambiente.

## 3.29.49

Separate le letture della coda, delle ricevute e della singola chiave di origine. Restano le query sulle prove del portale e sulle chiavi storiche degli inviti, le letture delle prenotazioni e dei destinatari, le scritture e le verifiche di ambiente.

## 3.29.51

La 3.29.51 include anche il lavoro previsto per la 3.29.50, senza pacchetto intermedio. Separate le letture e le scritture della spedizione email. Verificati recupero e tentativi concorrenti. Restano le prove di ambiente.

## 3.29.52

Separate le query e la gestione del blocco da MI_Email_Jobs. Restano le verifiche di ambiente, in particolare la puntualità del cron e il trasporto effettivo. Ripetere le misure su una macchina con carico stabile prima di trarre conclusioni sulle prestazioni.

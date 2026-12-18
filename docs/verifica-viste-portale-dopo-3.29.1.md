# Viste del portale dopo la 3.29.1

Il markup del wizard, della gestione gruppi e del login è ora in tre template caricati dalla rispettiva vista. Il controller conserva il controllo dei permessi, la preparazione dei dati e i gestori POST. Il wizard continua a includere il template delle caparre. La base del confronto è il commit della release `d1c4306`.

## Resa grafica

Edge ha aperto i documenti generati dal WordPress sintetico della fase 0 a 390×900 e 1280×900. Le 16 coppie di screenshot sono identiche pixel per pixel tra base e modifica. Per le sette pagine con uno screenshot storico (login, eventi, wizard, gestione iscrizioni, pagamenti, iscrizione pubblica e saldo), anche le 14 acquisizioni storiche coincidono. La vista gruppi dispone del confronto diretto con la 3.29.1. Il confronto riguarda la schermata iniziale e le richieste remote sono bloccate.

## Rendering PHP iniziale

Tempi mediani in millisecondi, rilevati dopo il bootstrap di WordPress e la selezione dell’amministratore. Per il confronto diretto sono state usate 17 coppie di processi CLI per pagina con ordine alternato, copie del plugin in directory affiancate e lo stesso database sintetico. La memoria di picco mediana del processo è 48 MiB per entrambe le copie in tutte e quattro le viste. I tempi escludono rete, AJAX e navigazione successiva.

| Vista | Fase 0 | 3.29.1 | Dopo l’estrazione | Query fase 0 / 3.29.1 / ramo |
|---|---:|---:|---:|---|
| Elenco eventi | 34,96 | 19,09 | 18,40 | 11 / 11 / 11 |
| Wizard | 42,76 | 31,08 | 35,28 | 14 / 15 / 15 |
| Gestione iscrizioni | 21,16 | 14,15 | 14,65 | 8 / 8 / 8 |
| Pagamenti | 42,12 | 29,95 | 30,41 | 8 / 8 / 8 |

Il wizard ha richiesto 4,20 ms in più della 3.29.1 nella seconda serie (+13,5%). Anche la prima serie, con sette coppie e il candidato nella directory di lavoro, mostrava una mediana superiore (52,63 contro 42,24 ms). La variazione tra serie invita alla cautela nel trasferire i valori assoluti all’hosting. La query aggiuntiva rispetto alla fase 0 era già presente nella 3.29.1. [Campioni delle due serie](misure-viste-portale-dopo-3.29.1.json)

## Seconda verifica e separazione di elenco e scheda

La prima misura del +13,5% era riferita al rendering iniziale dopo il bootstrap. La 3.29.1 compilava il markup del wizard insieme alla classe, prima del cronometro. Il ramo lo compilava durante il rendering. Una replica con 13 coppie ha dato 39,14 ms per la 3.29.1 e 41,50 ms per il primo refactoring. La porzione dal termine della preparazione dati alla chiusura del documento è passata da 18,50 a 22,51 ms. Le mediane dei segmenti sono calcolate indipendentemente.

Il passo pagamenti ora include direttamente i campi della caparra nel template del wizard. Si evita così di aprire un secondo file dedicato solo a questi campi. Elenco e scheda hanno ciascuno un template. Le query aggregate, la selezione della pagina e il controllo di accesso rimangono in MI_Portal.

| Vista | Documento a freddo 3.29.1 / finale, ms | Query | Rendering ripetuto con OPcache 3.29.1 / primo refactoring / finale, ms |
|---|---:|---:|---:|
| Wizard | 37,73 / 39,02 | 15 | 14,33 / 14,41 / 14,26 |
| Elenco | 28,54 / 27,87 | 11 | 7,69 / 7,50 / 7,51 |
| Scheda aperta | 29,50 / 34,71 | 12 | 7,66 / 7,65 / 7,64 |

Il documento a freddo usa 13 coppie alternate di processi PHP CLI con OPcache disabilitata. Picco mediano di 48 MiB per tutte le copie. Una serie intermedia con i soli template precompilati in processi distinti ha prodotto tempi molto variabili, compresi 31,95 e 41,41 ms per la scheda. Per ridurre la variabilità ho caricato le tre versioni del controller con nomi distinti nello stesso WordPress sintetico. Ho alternato l’ordine di chiamata di render() per 30 cicli dopo due di riscaldamento. La prova ripetuta misura il contenuto del portale con cache applicative già popolate. I valori assoluti delle due colonne riguardano operazioni diverse.

Il +13,5% iniziale non è stabile. A freddo resta uno scarto di 1,29 ms sul wizard e di 5,21 ms sulla scheda. La prova ripetuta con OPcache mostra scarti inferiori a 0,2 ms. Sull’hosting resta da misurare il comportamento alla prima richiesta. [Campioni delle prove](misure-elenco-scheda-wizard.json)

Edge a 390×900 e 1280×900 ha prodotto 18 coppie identiche pixel per pixel rispetto alla 3.29.1. Per la scheda dell’evento sintetico 12 si è attesa la fine dello scorrimento automatico. Le prime acquisizioni durante il movimento mostravano due posizioni diverse. Le sette viste con riferimento storico coincidono anche con la fase 0.

## Terza verifica, scheda evento e risposte pubbliche

Il commit `8a4682d` riusa per la pagina i permessi di duplicazione ed eliminazione, le miniature di ciascun gruppo e la classificazione degli eventi già effettuata per l’elenco. Gli eventi archiviati mantengono la verifica della data effettiva. Ogni badge usa un solo oggetto per il fuso orario. La risoluzione dei percorsi dei template evento parte dalla directory del plugin.

| Scheda aperta, mediana di 21 coppie alternate | 3.29.1 | Ramo prima della correzione | Ramo dopo la correzione |
|---|---:|---:|---:|
| Serie iniziale | 29,75 ms | 37,99 ms | — |
| Serie finale | 32,46 ms | — | 32,30 ms |

Ogni campione parte da un nuovo processo PHP senza OPcache con la stessa installazione WordPress sintetica e la scheda 12. Il tempo misura la generazione del documento dopo il bootstrap. Nella serie finale le mediane di bootstrap sono 1.004,00 e 1.005,71 ms. La scheda ha richiesto 12 query e 48 MiB di picco in entrambe le versioni. Il divario osservato nella prima replica non si ripresenta. Lo scarto finale di 0,16 ms è piccolo rispetto alla variabilità tra esecuzioni.

Le comunicazioni e l’anteprima, lo stato iscrizione, l’annullamento e la dimostrazione, la revoca del consenso, la lista d’attesa e i relativi esiti hanno template separati. Su nove coppie a freddo il rendering delle comunicazioni passa da 21,86 a 19,65 ms (17 query), lo stato da 7,22 a 5,96 ms (2 query) e la scheda da 29,19 a 27,08 ms. Per le altre pagine si dispone di una sola coppia per il controllo funzionale.

Edge ha confrontato 14 pagine a 390×900 e 1280×900. Le 28 coppie coincidono pixel per pixel senza overflow. L’anteprima usa una bozza sintetica. Per i link personali si sono verificati collegamenti non validi, dimostrazioni ed esiti simulati, senza eseguire operazioni su iscritti o inviare messaggi. [Campioni e layout](misure-scheda-risposte.json)

## Interventi aperti

- Restano nel controller gli stati vuoti dell’elenco e la preparazione dei dati. Il template elenco contiene ancora calcoli di presentazione per ogni tessera.
- Nel saldo pubblico rimane la deduzione della direzione da nomi di tratte. Una migrazione richiede una verifica delle opzioni storiche e delle proiezioni nei fogli.
- I modelli email conservano conversioni del testo a runtime. Servono casi di compatibilità con personalizzazioni storiche prima di eliminarle.
- La preparazione dei job email usa ancora le opzioni WordPress. L’eventuale migrazione resta subordinata alle misure di contesa e recupero della fase 6.
- La verifica della frequenza e dell’ultimo esito del cron di sistema richiede il registro delle attività pianificate dell’hosting. Il WordPress sintetico ha il cron disabilitato per rendere confrontabili le misure.

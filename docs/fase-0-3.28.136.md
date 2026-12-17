# Fase 0 · Prestazioni e verifiche del plugin 3.28.136

15 dicembre 2026 · Commit 49a4c05 · Windows, Node 24.12.0, PHP 8.3.33, MariaDB 11.4.8, WordPress locale 7.2.

**Decisione proposta.** Conservare questa versione come riferimento. Prima di intervenire sul registro dei pagamenti, sul saldo o sui dati condivisi, chiarire i cinque esiti aperti. Il primo candidato per una prova di ottimizzazione è la ricerca fra più eventi. I dati raccolti non giustificano una migrazione generale del database.

[Piano aggiornato](piano-evoluzione-plugin-2026-12-15.md) · [Inventario dei 193 file PHP](fase-0-inventario-php.md) · [Campioni delle misure](fase-0-misure-3.28.136.json)

## Caricamento e tempi di esecuzione

| Prova | Campioni | Mediana | Intervallo osservato |
|---|---:|---:|---:|
| Accesso pubblico, primo byte | 10 | 1.559 ms | 1.436–1.898 ms |
| Accesso pubblico, HTML completo | 10 | 1.586 ms | 1.467–1.927 ms |
| WordPress locale, avvio e generazione del modulo di accesso | 11 | 1.822 ms | 1.035–2.973 ms |
| Selettore PHP, 500 righe | 11 | 13,93 ms | 12,04–25,15 ms |
| Selettore PHP, 10.000 righe | 11 | 436,21 ms | 267,09–524,74 ms |

Il punto separa le migliaia. Le dieci GET anonime a https://www.parrocchiasanteugenio.it/?mi_portal=1 sono state sequenziali, ciascuna con un processo curl distinto. Tutte hanno restituito HTTP 200 e 2.879 byte. Il tempo è concentrato prima del primo byte e comprende rete, connessione e server. Non misura la visualizzazione nel browser. Versione installata e stato delle cache del sito non verificati. Nessun accesso autenticato o invio di moduli sul sito.

La copia isolata di WordPress con email, HTTP esterno e cron disabilitati usa il plugin 3.28.136. In ogni processo PHP CLI sono stati impostati host locale, HTTPS e richiesta GET del portale, caricato wp-load.php e chiamato MI_Portal::render() come anonimo. Il cronometro include il caricamento di WordPress. In tutti i casi il modulo contiene il campo password, 1.086 byte di markup, 9 query e 46 MiB di memoria di picco allocata nell'intero processo. Esclusa una prima serie via wp-blog-header.php che non ha prodotto markup verificabile. L'ambiente locale in debug ha segnalato un avviso sul manifest delle icone di WordPress. Il dato locale non è confrontabile direttamente con il sito.

Il [benchmark della gestione](../tools/benchmark-management.php) ordina per nome e restituisce 30 elementi da posizione 300, senza WordPress o SQL. La scansione con filtro sulle richieste ha mediane di 0,62 e 156,51 ms rispettivamente. Esegue un lavoro diverso dal selettore completo. La variabilità del computer e altre attività locali impongono di ripetere una serie di controllo nello stesso momento di ogni confronto. Evitare decisioni su scostamenti del 5% con questi soli campioni.

### Ricerca su MariaDB

| Termine e ambito | Mediana | 95° percentile |
|---|---:|---:|
| Nessuna corrispondenza, un evento | 30,65 ms | 41,02 ms |
| Nessuna corrispondenza, dieci eventi | 123,49 ms | 137,69 ms |
| Nome comune, un evento | 34,90 ms | 56,17 ms |
| Nome comune, dieci eventi | 154,43 ms | 171,27 ms |

Il [nuovo benchmark](../tools/benchmark-booking-scope.php) usa due tabelle temporanee con lo schema del plugin, 10.000 iscrizioni su dieci eventi, un partecipante per iscrizione e dati sintetici. Esegue il predicato MI_Booking_Search::sql con ordinamento e limite di 100. Per ogni combinazione scarta una prima esecuzione, verifica il numero di risultati e misura 20 ripetizioni. Il 95° percentile è il 19° valore ordinato. La misura include il recupero dei risultati ma esclude autorizzazioni, join con i post e ricostruzione dei saldi dell'endpoint completo. La ricerca estesa costa circa 4–4,4 volte quella limitata nel campione. Mantenere la possibilità di cercare su tutti gli eventi autorizzati.

Per ripetere le misure usare PHP con mysqli e mbstring, il database locale di prova mi_ledger_test della fixture e MariaDB con sequenze disponibili. Eseguire il benchmark da solo. Non collegare le suite InnoDB a database operativi perché alcune ricreano le tabelle.

## Copertura osservata

| Gruppo | Esito e significato |
|---|---|
| Node del plugin | 269 superati, nessun errore o salto. Molte verifiche esaminano la struttura dei sorgenti. |
| Asset | Allineati 27 derivati, 7 verifiche aggiuntive superate. 909.019 byte sorgente, 789.956 generati, 197.005 compressi gzip. Totali del catalogo, non di una pagina. |
| Sintassi PHP | Tutti i 63 file PHP del plugin superano php -l su PHP 8.3. |
| PHP del repository | 193 file, esclusi innodb-fixture.php e payment-receipt-email-stub.php. Dei 191 script avviati, 188 hanno concluso con codice zero e 3 con errore. Sono inclusi generatori e script che richiamano altre prove. |
| CI | 90 file PHP distinti richiamati direttamente, tutti terminati localmente con codice zero. Altri 98 con uscita zero e 3 con errore non sono richiamati direttamente. Il conteggio esatto evita di scambiare individual-management-innodb.php per management-innodb.php. |
| Playwright | 4 script selezionati dei 57 individuati. Passano invio dei moduli e wizard desktop/mobile. Due esiti aperti. Le pagine locali e le risposte simulate non coprono un'intera transazione reale. |

Il primo passaggio PHP è stato eseguito su una copia di plugin e test con database dedicato. Ripetuti i casi problematici con estensioni passate al processo principale per evitare duplicazioni nei processi secondari, percorsi del repository completi e ambiente WordPress separato. Il promemoria è stato riconfermato con cartella temporanea disponibile. Nel registro InnoDB due incassi concorrenti da 70 su 100 hanno prodotto un solo incasso e sono passate le prove di storno. Su una copia separata di WordPress, wordpress-multiple-quotes.php ha superato quattro scenari di quote e caparre, ciascuno con cinque stati di pagamento.

Questi conteggi misurano esecuzione e presenza nella CI. Non indicano la percentuale di righe o rami coperti. Nessun tracciatore PHP di copertura trovato nel runtime. Il workflow remoto non è stato eseguito.

## Esito del secondo passaggio

Tutti e cinque i casi seguenti sono stati riprodotti e superati correggendo esclusivamente test e fixture. Il risultato cumulativo è di 191 script PHP con uscita zero e quattro prove browser selezionate superate. I conteggi della prima campagna restano riportati sopra per conservare la cronologia.

| Caso | Diagnosi verificata |
|---|---|
| Campi personali | La decisione della 3.28.132 mantiene i campi ONE sulla persona originaria. Dopo un annullamento si trasferisce la gestione dei servizi comuni. Corrette la simulazione SQL e l'aspettativa obsoleta. Superate anche management-one-scope e public-balance-one-scope. |
| Ricerca | Caricata la classe reale con le sue dipendenze e verificato il contratto attuale su tabelle temporanee InnoDB. Le tre pagine contengono 30, 30 e 5 iscrizioni distinte. Passano ricerca per telefono, autorizzazioni ed esclusione delle iscrizioni gratuite. |
| Apertura foglio | Fornita la funzione WordPress mancante nella simulazione. La pagina produce il markup e il comando di apertura attesi. |
| Pagamento contestuale | Aggiornato il selettore del pulsante. Dopo un errore simulato il secondo tentativo conserva lo stesso identificativo e aggiorna il saldo a 70 euro. |
| Pullman e saldo | La modifica richiede il permesso previsto per la persona. Il test copre ora sia la modifica autorizzata sia la consultazione con controllo disabilitato. Verificati anche IBAN in pagina, annullamento, conferma e carta su desktop e mobile. |

Con phpdbg sono stati raccolti dati di esecuzione per 28 script su 31 file applicativi caricati. Sono state raggiunte 2.136 delle 11.611 righe eseguibili censite nel campione. Il registro economico raggiunge 187/192, la ricerca 28/32 e il portale 163/2.267. I valori si riferiscono alle righe rilevate da phpdbg e ai soli script elencati nel [dettaglio per file](fase-0-copertura-php.json). La copertura dei rami resta da misurare.

## Evidenze iniziali delle cinque verifiche

| Prova | Riscontro | Azione prima del refactoring interessato |
|---|---|---|
| operational-position.php | La simulazione cerca SELECT * mentre il servizio usa SELECT r.*. Anche adeguando il confronto in una copia diagnostica resta fallita la verifica dei campi condivisi dopo l'annullamento del primo partecipante. | Riprodurre su InnoDB con primo partecipante annullato e secondo attivo. Verificare chi deve compilare il campo e il conteggio dei dati mancanti. |
| booking-search-innodb.php | La classe valutata dinamicamente cerca class-mi-payment-deadline.php nella cartella dei test. La prova non arriva alla ricerca. | Caricare le dipendenze reali e verificare anche chiavi di risposta e paginazione attuali. Il benchmark SQL non sostituisce questa prova. |
| sheet-open-render.php | Manca get_post_meta nel contesto simulato. | Completare la simulazione e confrontare il contenuto renderizzato. |
| test-inline-payment-browser.cjs | Attende «Svuota la bozza del movimento», il pulsante usa «Svuota la bozza del pagamento». | Usare un selettore stabile e ripetere il flusso di errore e recupero. |
| test-public-balance-browser.cjs | Il controllo del bus rimane disabilitato. | Verificare dati, scadenze e condizioni di selezione prima di attribuire la causa al plugin. |

## Chiusura della fase 0

La versione 3.28.136 dispone ora di un riferimento per quattro schermate autenticate, quattordici acquisizioni del layout, una prova di concorrenza sui transient e una misura dei rami PHP. I dati precedenti descrivono i passaggi intermedi della campagna.

| Schermata autenticata | Mediana rendering | Minimo–massimo | Query nella prova mediana |
|---|---:|---:|---:|
| Elenco eventi | 34,96 ms | 21,04–63,75 ms | 11 |
| Creazione evento | 42,76 ms | 30,78–65,72 ms | 14 |
| Gestione iscrizioni | 21,16 ms | 13,08–25,14 ms | 8 |
| Pagamenti | 42,12 ms | 32,60–66,75 ms | 8 |

Sette processi CLI per schermata sulla copia locale di WordPress con dati sintetici e utente amministratore. Il cronometro parte dopo il caricamento di WordPress e la selezione dell'utente. Il risultato misura la generazione del documento HTML iniziale. Il caricamento dei dati via AJAX e la latenza di rete richiedono misure distinte. I campioni includono anche accesso, saldo e iscrizione pubblica. [Dati e tempi individuali](fase-0-verifiche-finali.json)

**Layout.** Edge ha caricato i documenti generati da PHP con gli asset del plugin a 390×900 e 1280×900 pixel. In tutti i 14 casi la larghezza del documento coincide con quella dello schermo. Sono state acquisite schermate di accesso, elenco eventi, wizard, gestione, pagamenti, iscrizione pubblica e saldo. Il controllo riguarda la disposizione iniziale con dati sintetici. Le risposte AJAX esterne erano bloccate. Le prove interattive già documentate coprono wizard, pagamento e saldo. [Misure di layout](fase-0-layout.json)

**Contatori pubblici.** Due processi PHP distinti sulla copia WordPress hanno eseguito la stessa sequenza di lettura e aggiornamento dei transient usata dai due percorsi. Una barriera fra lettura e scrittura ha reso deterministico l'ordine concorrente. Per ciascuna durata, 300 e 900 secondi, entrambi hanno letto 0 e scritto 1. Il valore finale era 1 a fronte di due operazioni. La prova conferma la perdita di un incremento nella primitiva usata per saldo e stato. Le chiavi erano sintetiche e isolate. La frequenza in produzione e il comportamento HTTP completo restano fuori da questa misura. Il criterio per la correzione è ottenere 2 in entrambe le prove, mantenendo soglie e finestre deliberate.

**Copertura dei rami.** Xdebug 3.4.7 con PHP 8.3 NTS, modalità coverage e XDEBUG_CC_BRANCH_CHECK. Per ogni funzione degli includes caricati è stata misurata l'unione degli archi uscenti percorsi almeno una volta sul totale degli archi restituiti da Xdebug. Su 14 script selezionati con uscita corretta e senza avvisi rilevati, il risultato è 1.456 su 5.594, pari al 26,0%. Il denominatore riguarda il codice caricato nel campione. La precedente misura con phpdbg quantificava le righe ed aveva un campione diverso. [Elenco dei test e conteggi per file](fase-0-verifiche-finali.json)

## Verifiche da mantenere nelle successive fasi

1. Aggiungere i casi economici e di pubblicazione oggi esterni al workflow dopo averne verificato dipendenze e ordine. Provare la compatibilità minima dichiarata PHP 7.4 separatamente dai test che usano sintassi più recente.
2. Confrontare lo stesso evento in editor, wizard e pubblicazione salvata. Coprire bozze, opzioni incompatibili, scadenze, capienza e revisione precedente dopo errore.
3. Ripetere la prova concorrente dopo l'introduzione dell'operazione atomica e verificare anche la decisione al raggiungimento della soglia.
4. Confrontare le schermate modificate con le acquisizioni a 390 e 1280 pixel. Per interventi sulle interazioni misurare anche AJAX, salvataggi e tempi browser a cache fredda e calda.

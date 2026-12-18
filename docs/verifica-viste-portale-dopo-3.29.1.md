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

## Interventi aperti

- Restano nel controller il rendering dell’elenco e delle schede evento, delle comunicazioni e delle risposte pubbliche, oltre alla preparazione dei dati delle viste già estratte.
- Nel saldo pubblico rimane la deduzione della direzione da nomi di tratte. Una migrazione richiede una verifica delle opzioni storiche e delle proiezioni nei fogli.
- I modelli email conservano conversioni del testo a runtime. Servono casi di compatibilità con personalizzazioni storiche prima di eliminarle.
- La preparazione dei job email usa ancora le opzioni WordPress. L’eventuale migrazione resta subordinata alle misure di contesa e recupero della fase 6.
- La verifica della frequenza e dell’ultimo esito del cron di sistema richiede il registro delle attività pianificate dell’hosting. Il WordPress sintetico ha il cron disabilitato per rendere confrontabili le misure.

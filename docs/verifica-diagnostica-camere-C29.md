# Diagnostica amministrativa camere · verifica locale

## Integrazione

Applicati i diff PHP, sorgenti del pannello e CSS. Bundle, minificati e manifest sono stati rigenerati con gli strumenti del repository. Il primo collaudo WordPress ha rilevato che il percorso AJAX non caricava il repository delle prenotazioni. La nuova classe lo include esplicitamente. Le correzioni C29 sono rimaste presenti.

Nessuna pubblicazione, modifica della versione distribuita o consultazione di prenotazioni reali. WordPress e MariaDB sono locali, con database sintetico dedicato, cron disattivato e trasporti HTTP e posta bloccati.

## Scenari

| Caso | Esito e ambito |
|---|---|
| D01 | Superato · 300 singole regolari, test del calcolo |
| D02 | Superato · 301 impegni su 300, avviso e richiesta senza numero, test del calcolo |
| D03 | Superato · due persone su S1, avviso e righe; riscontro anche nella UI locale |
| D04 | Superato · doppia e tripla regolari, test del calcolo |
| D05 | Superato · disponibilità residua ed esaurita, test del calcolo |
| D06 | Superato · 29/30 minuti, revisione manuale e scomparsa alla conferma, test del calcolo |
| D07 | Superato · inventario differito e offerta parziale con due persone, snapshot WordPress/MariaDB con un solo posto riservato |
| D08 | Superato · codice assente, incompatibilità e quantità fisica diversa, test del calcolo |
| D09 | Superato · numerazione con persona inattiva nel test del calcolo; apertura scheda verificata nel browser |
| D10 | Superato · anonimo, nonce errato, evento fuori ambito e gestore senza pagamenti; nessuna scadenza o motivo economico nel JSON del gestore |
| D11 | Superato · revisione modificata da seconda connessione durante la lettura; errore e risposta tardiva nei test DOM |
| D12 | Parziale · Chrome a 375×812 e 1366×768, 301 righe UI con una riga aggiunta alla risposta sintetica, filtri, pagine, tastiera, stampa e scheda. Divi non installato nell’ambiente locale |
| D13 | Superato · nessuna richiesta diagnostica prima dell’apertura, una all’apertura e una al rinnovo. Misure sotto |
| D14 | Superato · blocco delle scritture SQL durante la lettura e confronto checksum delle tabelle del plugin e dell’opzione cron |

## Prestazioni

Evento sintetico di 300 partecipanti, tutti segnalati per capienza. Le misure riguardano il metodo PHP di lettura, senza bootstrap WordPress, rete o rendering.

| Condizione | Campioni | Mediana | p95 | Query | JSON |
|---|---:|---:|---:|---:|---:|
| Processi PHP separati | 10 | 53,45 ms | 74,98 ms | 14 | 76.758 byte |
| Ripetizioni nello stesso processo | 15 | 36,93 ms | 53,04 ms | 14 | 76.758 byte |

La cache del database e del sistema operativo non è stata svuotata. La lettura avviene solo su richiesta.

## Regressioni

- Concorrenza C29 · 20/20 superate. I casi 03 e 08 hanno richiesto una ripetizione per problemi del banco di prova su file temporanei e timeout di preparazione.
- Suite JavaScript completa · 512/512.
- Test PHP di registrazioni, annullamenti, disponibilità, pagamenti, dipendenze, passaggi e asset · superati.
- Test del pannello sul bundle normale e minificato, ricomposizione e controllo manifest · superati.

## Messaggio MI_TRAVEL_POST_COMMIT_RETRY

Il test registration-failures imposta fail_post_commit_travel e il sostituto di MI_Travel::maintain solleva intenzionalmente una eccezione. Il gestore dopo il commit registra il messaggio. È quindi atteso in questa prova, che verifica anche il commit riuscito. In esecuzione reale lo stesso messaggio segnala un’eccezione della manutenzione passaggi dopo il commit e richiede verifica del contesto.

## Schermate

- [Smartphone](../output/diagnostica-c29/smartphone.png)
- [Desktop](../output/diagnostica-c29/desktop.png)

Schermate del pannello su WordPress locale con dati sintetici. Il controllo completo con il tema Divi resta da eseguire in un ambiente locale che lo includa.

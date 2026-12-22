# Verifica WP-Cron

## Perimetro ed esito

Collaudo locale su WordPress e MariaDB 11.4.8, con dati sintetici e inventario C29. Nessun accesso alla produzione, nessuna prenotazione reale consultata, nessuna comunicazione effettiva con posta, push o Workspace. Le risposte esterne sono simulate o bloccate. Nessuna pubblicazione o modifica della versione distribuita.

**Esito: candidato da completare prima del rilascio.** Restano verifiche parziali, un errore intermittente nella suite concorrente e tre fallimenti riprodotti anche sulla base di partenza. Il recupero dopo accettazione remota incerta può ripetere il tentativo nel simulatore.

Ramo `codex/wp-cron-audit`, punto di ripristino `codex/wp-cron-restore` (`e7c3bf6`). La base comprende gli interventi locali C29 e diagnostica già presenti. Il diff effettivo è in `docs/wp-cron-effective.diff`, relativo al punto di ripristino. Le modifiche locali precedenti restano conservate. Non è stato assegnato un nuovo numero di versione.

## Analisi dei quattro diff

- Calendario e disattivazione. Integrate le modifiche pertinenti, verificando le ricorrenze e la rimozione dei richiami senza cancellare dati applicativi.
- Rotazione. La scansione dei pagamenti usa una soglia superiore fissata per ciascun giro e un cursore persistente. I nuovi ordini entrano nel giro successivo. Il limite di 12 secondi è cooperativo e non interrompe una singola operazione già iniziata. Il lock della scansione evita aggiornamenti concorrenti del cursore. Un errore di lettura non fa avanzare il cursore. La gestione dei lease conserva quelli acquisiti dal chiamante.
- Trasporti e promozioni. Verificata la ripresa della manutenzione dopo errori. Corretta anche la ricerca periodica degli eventi Workspace pendenti privi di richiamo, riproducibile nel clone.
- Errori di pianificazione. Integrata la registrazione degli errori. Il recupero dei singoli richiami dipende dai percorsi periodici disponibili.
- Adattamenti. Il limite superiore del giro e la sincronizzazione del cursore evitano l'esclusione indefinita degli ordini più vecchi con nuovi arrivi. Le operazioni SQL sono passate dal repository esistente. La manutenzione dei trasporti non deve essere considerata riuscita quando restituisce un errore. È stato aggiornato il solo adattatore del test email per il lease già posseduto, mantenendo le asserzioni.

## Matrice di accettazione

Completa significa che il caso indicato è stato esercitato nel perimetro descritto. Parziale segnala una differenza rispetto all'intera matrice. I nomi D01–D30 seguono l'ordine del documento di audit.

| Caso | Esito | Evidenza e limiti |
| --- | --- | --- |
| D01 | Completa | Ricorrenze iniziali e idempotenza di ensure_schedule nel core locale. |
| D02 | Completa | Ricorrenze con frequenza errata riallineate. |
| D03 | Parziale | Routine di disattivazione e cancellazione dei richiami verificate direttamente. Non eseguito il ciclo completo dalla schermata plugin. |
| D04 | Completa | Dispatch degli hook scadenze, code e giornaliero tramite vero wp-cron.php, con ripianificazione. |
| D05 | Completa | Loopback HTTP locale con traffico automatico disabilitato e abilitato. |
| D06 | Completa | Due processi wp-cron.php sovrapposti, lock applicativo mantenuto, un solo lotto applicato. |
| D07 | Parziale | Rifiuto simulato della pianificazione delle tre ricorrenze. Mancano tutti i percorsi singoli previsti. |
| D08 | Completa | 50 ordini A bloccati, ordine B raggiunto al secondo passaggio, A riesaminato dopo lo sblocco. |
| D09 | Completa | Ritardo SQL oltre 12 s, errore di selezione e ripresa; cursore fermo sull'errore. |
| D10 | Parziale | Rilascio singolo, inventario 300 e riepiloghi 300→299; ripetizione stabile. Non collaudati tutti i percorsi di cache amministrativa. |
| D11 | Parziale | Riconciliazione e scadenza nei test C29; non dimostrato ogni ordine deterministico degli interleaving. |
| D12 | Completa | Copertura incerta senza righe, scadenza rimossa, richiesta di verifica, impegno conservato al giro successivo. |
| D13 | Parziale | Suite economiche e C29 eseguite, manca un caso cron dedicato con tutti i controlli su ordine multiplo e pagamento parziale. |
| D14 | Parziale | 20 scenari C29 eseguiti. Il caso 03 ha restituito un errore intermittente al primo giro e superato la ripetizione. |
| D15 | Parziale | 201 offerte con termine comune passato, ripartite su due giri reali. Non isolato il caso del solo inizio evento. |
| D16 | Parziale | Concorrenza sulla capienza e promozioni coperte da C29 e suite dedicate; richiamo cron dopo lock occupato non verificato integralmente. |
| D17 | Completa | Errore di manutenzione trasporti iniettato nel cron, nessuna cancellazione durante l'errore, ripresa al giro seguente. |
| D18 | Completa | Eccezione iniettata dopo il commit di creazione: ordine unico TRAVEL_PENDING e passaggio WAITING. Il cron successivo ha portato il passaggio a CLOSED e l’ordine a CANCELLED. |
| D19 | Completa | 101 promemoria sintetici con chiavi distinte, riconciliazione prima dell'invio simulato, un messaggio superato escluso. |
| D20 | Parziale | Copertura di coda, annullamento e rotazione con suite automatiche; due worker email simultanei con campagna futura non verificati insieme. |
| D21 | Completa | SENDING e TEST_SENDING a 14 e 16 minuti, limiti dei tentativi e recupero verificati su dati sintetici. |
| D22 | Completa con rischio | Arresto dopo accettazione simulata e prima della conferma locale. 110 tentativi di accettazione per 100 chiavi uniche, 10 ripetuti. Il simulatore non deduplica; esito del servizio reale sconosciuto. |
| D23 | Parziale | 12 eventi pendenti raggiunti dalla rotazione. Modifica di contatto durante l'intera sincronizzazione non coperta nello stesso scenario. |
| D24 | Completa | Token modificato durante la chiamata simulata e successivo errore, token nuovo conservato e richiamo riprogrammato. |
| D25 | Completa | Evento pendente senza richiamo riprodotto sulla base e recuperato dal percorso periodico corretto. |
| D26 | Completa | Foglio simulato con errore, rinvio e successo successivo, pulizia del token verificata. |
| D27 | Completa | Quattro fogli e 103 lavori sintetici, 101 eliminabili, due conservati; ripresa dopo errore parziale. |
| D28 | Completa | Errori pubblicazione con limite dei tentativi, push parziale nelle suite e banner mancante, nessun invio reale. |
| D29 | Parziale | Conversione locale Europe/Rome verificata ai cambi d'ora, intervallo inesistente rifiutato e ambiguità autunnale rilevata. Non eseguito cron attraverso entrambi i cambi. |
| D30 | Parziale | 14 giri con arretrato iniziale di 300 e nuovi ordini sintetici. Non dimostrate due rotazioni complete con arretrato misto sostenuto. |

## Difetti e verifiche

Riprodotti l'arresto della scansione sui primi ordini idonei nella base e il richiamo Workspace orfano. Confermata la possibilità di ripetere un tentativo esterno dopo un arresto fra accettazione e conferma locale. La deduplicazione effettiva presso un servizio remoto non è stata misurata.

`MI_TRAVEL_POST_COMMIT_RETRY` segnala una manutenzione non completata dopo il commit. È stato riprodotto forzando un’eccezione nel percorso successivo al commit; il successivo cron ha recuperato la manutenzione. Nel test separato di errore durante il tick, il messaggio osservato è `MI_TRAVEL_MAINTENANCE_FAILED`; il successivo cron ha recuperato il trasporto. Il solo messaggio di test non prova un errore in produzione.

JavaScript 512/512. Controlli sintattici PHP e integrità degli asset superati. Diagnostica camere verificata nelle suite locali, con controlli di permessi, revisione e asset. D12 della precedente diagnostica resta parziale senza Divi. Le suite PHP hanno dato 123/126 dopo la correzione della configurazione delle estensioni nei processi figli. Tre suite InnoDB (`event-deletion-innodb.php`, `audit-275-innodb.php`, `travel-token-innodb.php`) falliscono con «Errore di rilascio non recuperabile» anche sul riferimento locale. La causa ambientale o applicativa non è risolta. Un primo giro C29 ha dato 19/20, con `mi_status_transition_failed` nel caso 03, poi superato isolatamente. Tre ulteriori ripetizioni isolate del caso 03 sono passate. La causa del primo fallimento resta da chiarire.

## Prestazioni

Confronto su fixture da 300 iscrizioni scadute, sei richiami reali di wp-cron.php per variante, database locale ripristinato fra varianti. Tempi della callback complessiva, comprensiva degli altri handler. Il p95 con sei campioni coincide con il massimo secondo il metodo nearest rank.

| Misura | Base | Candidato |
| --- | ---: | ---: |
| p50 callback | 2728,4 ms | 2584,1 ms |
| p95 callback | 4151,9 ms | 2670,5 ms |
| Totale callback | 16668,9 ms | 14965,1 ms |
| Totale processo, inclusa inizializzazione | 27098,9 ms | 23916,3 ms |
| Query nelle callback | 9446 | 9471 |
| Tempo cumulativo SQL GET_LOCK | 225,8 ms | 193,8 ms |
| Giri per smaltire 300 | 6 | 6 |

Il tempo GET_LOCK include il costo SQL e il viaggio al database. Non misura esclusivamente l'attesa. Il campione è piccolo e non dimostra un miglioramento stabile. La scansione con 14 giri e nuovi ordini ha registrato p50 243,0 ms, p95 2895,3 ms, 10058 query e 175,6 ms di SQL lock. Età massima osservata 6301 s, determinata anche dalle date della fixture. La maggior parte dei giri finali aveva poco arretrato. Non è un confronto a carico costante.

## Criticità residue

1. **Alta** — chiarire i tre fallimenti InnoDB della base e l'errore concorrente intermittente prima del rilascio.
2. **Media** — ripetizione di tentativi dopo esito remoto incerto. Verificare le garanzie di idempotenza del destinatario prima di qualsiasi reinvio manuale.
3. **Media** — completare D13, D20 e D30 con fixture e interleaving dedicati. Il limite di 12 s è cooperativo, non una scadenza rigida.
4. **Bassa** — completare i percorsi parziali di calendario, cambio ora, Divi e diagnostica della cache. WP-Cron dipende dai risvegli del sito.

## Riproduzione

Gli script locali sono conservati in `tools/wp-cron-audit` e `wordpress-plugin/tests/wp-cron-expiry.php`. Il README dei tool descrive il clone usa e getta, la fixture sintetica e le protezioni di rete. I dump e le installazioni WordPress restano nell'area temporanea locale. I runner usano dati usa e getta e non devono essere eseguiti su database operativi.

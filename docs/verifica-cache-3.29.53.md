# Invalidazione della cache di Modulo Iscrizioni

Collaudo locale non pubblicato. Matrice 3.29.53, base di sviluppo 3.29.54 (1f4bc92), ramo codex/verifica-cache-53. La correzione Divi locale resta presente.

## Esito

Su 50 casi, **37 verificati per il comportamento indicato, 12 parziali e uno con decisione aperta**. OK riguarda il controllo di cache descritto, senza certificare ogni flusso grafico o remoto. Le righe parziali indicano quali varianti mancano.

### C28 e C29

Prima di intervenire ho popolato la cache pubblica 3.29.53 con 300 prenotazioni di singole, la prima in scadenza dopo 45 secondi. Dopo 46 secondi senza cron, la somma delle revisioni Workspace, la revisione di gestione e il numero di prenotazioni pendenti erano ancora 300 ciascuno. La cache indicava 300 impegni contro 299 con ricostruzione. Ripetendo la prova dopo la modifica il token cambia ed entrambe le letture indicano 299. Il controllo si attiva alla prima consultazione successiva alla soglia UTC. Una pagina già aperta non si aggiorna spontaneamente.

La camera S1 resta occupata anche dopo ricostruzione. La disponibilità aggregata esclude la scadenza maturata, mentre il codice fisico resta assegnato. Ho conservato la regola. Prima di anticipare la riassegnazione serve stabilire cosa fare se il pagamento viene riconciliato prima del cron. Nel frattempo il posto aggregato non garantisce che S1 sia assegnabile.

## Verifica delle modifiche

Letti LEGGIMI e i quattro fogli della matrice. La copia separata coincide con quella inclusa. Riconciliate le 590 occorrenze nei 118 PHP pubblici (427 WordPress, 84 SQL e 79 DB). Una corrispondenza lessicale da sola non dimostra che la scrittura venga eseguita.

- 01. Nella stessa aggregazione SQL conto i pagamenti PENDING_PAYMENT scaduti e con capienza non rilasciata. Il tempo corrente non entra nel token. Ho incluso la versione e precisato il controllo sul fuso, attivo con il valore effettivo 1 o in presenza di passaggi con date locali. Il valore memorizzato 0 non basta. Ricalcolo il link sugli accessi in cache. Nessuna diagnostica provvisoria distribuita.
- 02. La revisione deve aggiornare esattamente una riga in gestione, inventario e saldo pubblico. In C46 ho aggiunto una condizione sempre falsa al solo aggiornamento della revisione con un filtro SQL temporaneo.
- 03. Pulizia del transient nella fase WordPress di eliminazione. Ripresa verificata senza contattare Google.
- 04. Il modulo sorgente invalida i pannelli dopo le quattro operazioni di viaggio e cancel_registration.
- 05. Rigenerati bundle, minificato e manifest con gli strumenti del repository. Controllo inverso del diff 05 riuscito. Esteso lo stub PHP anche per scadenze e fuso.

## Metodo e limiti

WordPress 7.2, PHP 8.3.33, MariaDB 11.4.8. Database sintetico inv53local, richieste HTTP esterne bloccate, posta intercettata, cron automatico disabilitato. Nessun accesso alla produzione o a Google. Evento 91 e controllo 92 con 300 partecipanti, benchmark su 101 con 300 e prima pagina di 30. Le prove di scrittura usano transazioni esterne con punti di ripristino, dati predisposti anche via SQL e ripristino dopo ogni caso. Questi test non certificano la concorrenza fra commit reali.

Per le mutazioni ordinarie ho scaldato il riepilogo, controllato la variazione attesa del token, confrontato il modello normale con quello ricostruito senza transient escludendo updated_at e ricontrollato il secondo evento. Lingua e fuso possono coinvolgere entrambi. Riletti dettaglio, pagina 2 e ricerca Prova come controllo di base, senza confronto puntuale di ogni filtro. C42 verifica invece la scomparsa del post e della cache. Le prove diverse della stessa riga partono da basi distinte.

Nel browser Chrome a 375 e 1366 px ho eseguito le funzioni reali di cache e richiesta con risposte simulate, verificando riapertura entro 30 secondi, successo, saved=false ed errore di rete. Un secondo documento non riceve il segnale di salvataggio. La sua cache può restare valida fino a scadenza o cambio di visibilità. Non ho simulato clic completi su ogni comando di trasporto. Le schermate di dettaglio catturate a cache calda sono identiche per hash a entrambe le larghezze.

512 test Node superati, verifiche asset e bundle, 7 prove sulla cache generata, 138 combinazioni JS, modello PHP, sintassi dei PHP modificati e git diff --check superati.

## Matrice

| ID | Operazione | Esito | Riscontro e limiti |
|---|---|---|---|
| C01 | Nuova iscrizione, anche con più persone | OK | Iscrizione di due persone con capienza evento e quota portate a 310. Da 300 a 302 persone, elenco aggiornato. |
| C02 | Annullamento intero | Parziale | Annullamento intero lato servizio. Promozione collaudata a parte, senza concatenamento. |
| C03 | Annullamento singolo da portale o link | OK | Annullata una persona della coppia. Residuo nel dettaglio da 360 a 180 euro. La riga storica resta presente. |
| C04 | Scadenza definitiva, cron | OK | Scadenza eseguita dal servizio del cron. EXPIRED, totale zero e posto rilasciato. |
| C05 | Scadenza parziale e sospensione per verifica | OK | Con caparra di 54 euro su una coppia, una persona attiva e una scaduta, residuo 126 euro. Copertura ignota iniettata nel metodo interno, due attivi e sospensione in PENDING_PAYMENT. |
| C06 | Promozione totale o parziale | Parziale | Promozione da WAITLISTED a WAITLIST_OFFERED. La riserva parziale e il successore automatico restano da verificare insieme. |
| C07 | Accettazione, rifiuto, scadenza offerta | Parziale | Tre offerte separate. Accettata verso PENDING_PAYMENT, rifiutata verso CANCELLED, scaduta verso EXPIRED. Nessun successore nella fixture. |
| C08 | Divisione della coppia | OK | Accettazione parziale della coppia. Ordine originario in lista, quota 180 euro, ancora 300 persone. |
| C09 | Dati anagrafici e camera da partecipante | OK | Modifica del nome in TestLocale e rimozione della camera. Dettaglio, ricerca e riepilogo riletti. |
| C10 | Revisione richiesta e collegamento identità | Parziale | Revisione della richiesta e azzeramento del collegamento identità. Manca il collegamento positivo a un partecipante di altro evento. |
| C11 | Presenza singola | OK | Presenza PRESENT con rapporto abilitato. Modello aggiornato. |
| C12 | Presenze multiple | OK | Tre persone di due ordini, di cui due nello stesso ordine, con presenze miste. |
| C13 | Opzioni personali, quantità e tariffe | OK | Aggiunta colazione individuale da 5 euro. |
| C14 | Servizio comune e ripartizione | OK | Servizio comune da 10 euro. Provati uno e due destinatari. Ripartizione da 500 + 500 centesimi. |
| C15 | Rettifica dovuto | OK | Rettifica da 180 a 181 euro e verifica del dettaglio. |
| C16 | Incasso | OK | Incassi da 10, 180 e 190 euro. Residui 170, 0 e 0. Ultimo netto 190 euro. |
| C17 | Storno | OK | Storno di 54 euro, netto zero, residuo 180 euro. Secondo storno respinto. |
| C18 | Rimborso | OK | Rimborsati 5 su 190 euro. Netto 185 su 180 dovuti, residuo zero. |
| C19 | Riconciliazione dello stato | OK | Riconciliazione in CONFIRMED, poi caso già confermato con token stabile. |
| C20 | Conferma dal saldo pubblico | Parziale | Anteprima e conferma locale del saldo senza servizi aggiuntivi. Non provata la variazione su più ordini. |
| C21 | Assegnazione automatica | OK | Assegnazione automatica a S301 da posizione libera. |
| C22 | Creazione, modifica o eliminazione da scheda | OK | Creata, rinominata ed eliminata S401 libera. Rifiutata eliminazione di S1 occupata con token stabile. |
| C23 | Salvataggio o eliminazione a livello evento | OK | Creazione S401 a livello evento, anche nella copia senza iscritti, con avanzamento del token della copia. |
| C24 | Assegnazione, cambio o rimozione | OK | Rimozione, cambio da S1 a S401 e assegnazione da posizione libera a S401. |
| C25 | Scambio fra due persone | OK | Scambio S1 e S2 fra ordini diversi nella stessa operazione. |
| C26 | Cambio sistemazione | OK | Da singola a doppia separata DS1. Totale da 180 a 150 euro. |
| C27 | Quantità, modalità inventario e sincronizzazione stanze | Parziale | Percorso annidato con ON_DEMAND e NONE, errore simulato in C46. Manca il ciclo completo con inventario numerato autonomo. |
| C28 | Scadenza del pagamento prima del cron | OK | Difetto riprodotto sulla pubblica e corretto. Alla soglia 299 impegni anche in cache. |
| C29 | Occupazione per codice camera | Decisione | Il codice S1 resta occupato prima del cron. Differenza confermata anche a cache svuotata. |
| C30 | Importazione di modifiche manuali già lette | OK | Importazione locale del nome TestSheet e successivo caso con valore precedente errato respinto. Nessuna chiamata al foglio. |
| C31 | Lettura modifiche, conferma proiezione e ritentativi | Parziale | Cambio SQL controllato del solo stato di sincronizzazione. Token stabile, pendenti riletti. Non provata la conferma remota obsoleta. |
| C32 | Scelte iniziali | OK | Salvataggio iniziale via save_locked, autista con tre posti e passeggero in attesa, contributo zero. |
| C33 | Spostamento fra equipaggi | OK | Spostamento da conducente 25 a 26. Nuova offerta OFFERED, costo invariato. |
| C34 | Origine, passaggio autonomo, annullamento | Parziale | Origine modificata sul conducente libero, rifiutata su quello occupato. Autonomia in C35, manca annullamento da equipaggi. |
| C35 | Modalità di viaggio | OK | Passaggio da NEED assegnato a OWN, conducente liberato dopo conferma esplicita. |
| C36 | Sostituzione collegamento | OK | Nuovo token diverso dal precedente, revisione avanzata, modello invariato. Nessun link aperto online. |
| C37 | Manutenzione, offerte e decisioni | OK | Manutenzione di offerta scaduta. EXPIRED e conducente rimosso. |
| C38 | Titolo, stato, impostazioni, duplicazione | OK | Cambio titolo e stato. Duplicazione in bozza con tipi di quota identici, zero persone e originale invariato. |
| C39 | Schema e profilo ereditati, lingua | OK | Passaggio da MINIMAL a STANDARD con campi ereditati da 0 a 1 e modello diverso. Cambio lingua fr_FR con effetto globale. |
| C40 | Fuso orario con date attive, aggiornamento plugin | Parziale | Con date attive, da UTC a America/New_York. Cambio versione incluso nella chiave, senza simulare upgrade completo. |
| C41 | Alias e URL del sito | OK | Rimozione mappatura con slug fisso. URL aggiornato su hit, token stabile. |
| C42 | Eliminazione definitiva | OK | Ripresa da fase SQL, post e transient eliminati, seconda esecuzione done. Fase Google esclusa. |
| C43 | Revisioni pubblicate, schede del portale | Parziale | Revisione pubblicata forzata e token cambiato. Non verificate tutte le schede del portale. |
| C44 | Proiezione e metadati tecnici del foglio | OK | Metadati tecnici sheet e projection esclusi. Impronta e generazione della proiezione locale invariate. |
| C45 | Reinvio, conflitto e anteprima | OK | Ripetizione idempotente, conflitto di versione e anteprima camera senza modifica alla cache. |
| C46 | Fallimento avanzamento revisione | OK | UPDATE forzato a zero righe in gestione partecipante, inventario e saldo. Nessun successo, stato leggibile invariato, nome originale conservato. |
| C47 | Contatti, gruppi e revoche | OK | Registrazione e revoca tramite token. Rubrica da uno a zero contatti senza invalidazione del riepilogo. |
| C48 | Email, ricevute, promemoria e push | Parziale | Pianificazione di prova e posta intercettata prima della spedizione. Ricevute e push non attraversati integralmente. |
| C49 | Accessi, ruoli, tentativi e sessioni | OK | Accesso negato al riepilogo con cache popolata dopo declassamento di utente sintetico a sottoscrittore. Provato anche anonimo. |
| C50 | Installazione, migrazioni e contatori | Parziale | Ricostruzione dei contatori quota a dati invariati. Nessuna reinstallazione o migrazione completa. |

## Prestazioni locali

Valori in millisecondi, mediana / p95 empirico. Con 10 campioni il p95 corrisponde al massimo. Confronto tra la base locale 3.29.54 e la stessa con le modifiche, senza cambio di versione. Il difetto C28 è stato invece riprodotto sulla pubblica 3.29.53.

| Misura | Campioni per variante | Prima | Dopo |
|---|---:|---:|---:|
| PHP cold | 20 | 383.38 / 443.34 | 344.85 / 445.46 |
| PHP warm | 20 | 31.19 / 37.45 | 29.69 / 39.25 |
| Cache calda 375 px elenco | 10 | 551.60 / 735.40 | 504.25 / 734.90 |
| Cache calda 375 px dettaglio | 10 | 184.20 / 270.80 | 197.80 / 281.20 |
| Cache calda 1366 px elenco | 10 | 584.35 / 742.80 | 507.20 / 738.80 |
| Cache calda 1366 px dettaglio | 10 | 244.10 / 276.50 | 241.00 / 306.30 |
| Mista 1 375 px elenco | 10 | 955.90 / 1689.50 | 1083.15 / 1337.30 |
| Mista 1 375 px dettaglio | 10 | 256.70 / 352.70 | 349.90 / 898.30 |
| Mista 1 1366 px elenco | 10 | 1212.95 / 1626.70 | 1130.00 / 1565.30 |
| Mista 1 1366 px dettaglio | 10 | 353.70 / 459.40 | 322.70 / 366.80 |
| Mista 2 375 px elenco | 15 | 703.50 / 1349.00 | 789.50 / 1284.10 |
| Mista 2 375 px dettaglio | 15 | 214.40 / 852.00 | 235.40 / 284.80 |
| Mista 2 1366 px elenco | 15 | 861.20 / 1369.20 | 1244.20 / 1499.00 |
| Mista 2 1366 px dettaglio | 15 | 286.70 / 418.40 | 300.10 / 377.10 |

PHP misura riepilogo e prima pagina, escluso avvio di WordPress, con otto blocchi alternati di cinque coppie. Query invariate a 31 e 13 rispettivamente a freddo e a caldo. Prima pagina serializzata di 26.506 byte in entrambi i casi. Picco mediano del processo 60 MiB. Il p95 a caldo sale di circa 2 ms.

Nel browser ho alternato le versioni escludendo il primo giro. Misurati il tempo fino alle prime righe visibili e dal clic al pulsante di ritorno. Il telefono è emulato, la rete è locale. Le due serie miste condividono la chiave del transient fra versioni con token diversi, con ricostruzioni e forte variabilità. Nella prima serie si sono sovrapposte altre prove locali. Nella seconda il desktop peggiora sensibilmente. Per isolare la lettura a caldo ho predisposto il riepilogo della versione corrispondente prima di ogni apertura, fuori dal tempo misurato. In questa serie la mediana dell'elenco migliora su entrambe le larghezze, il dettaglio mobile passa da 184,2 a 197,8 ms. Nessuna garanzia di accelerazione generale. Prima di distribuire conviene ripetere anche il browser a freddo con basi separate e verificare le varianti parziali.

Nessun rilascio, push o aggiornamento del sito. Log grezzi e strumenti di prova locali in .tmp/inv53, esclusi dal plugin.

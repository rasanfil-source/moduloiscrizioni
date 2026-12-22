# Collaudo locale concorrenza C29

20 scenari su 20 superati negli ordini di esecuzione provati. Inventario sintetico di 300 camere singole. Il precedente scenario 301/300 era stato riprodotto prima della correzione. Le prenotazioni storiche reali non sono state esaminate e una doppia assegnazione dello stesso codice non è dimostrata.

## Metodo

WordPress locale e MariaDB 11.4, database dedicato ripristinato per ciascun caso. Due processi PHP con connessioni distinte, sincronizzati tramite barriere; connessione separata per osservazione e verifica dello stato persistito. Il runner controlla contatori evento e quota, domanda, inventario, disponibilità, assegnazioni singole, storico e movimenti ove previsti. Le scadenze sono esercitate tramite la transizione interna usata dal processo, senza eseguire l’intero ciclo WP-Cron. I tempi includono ripristino e avvio dei processi, quindi non rappresentano tempi di risposta HTTP.

## Risultati

| Caso | Scenario | Esito A / B | Impegni iniziali → finali | Secondi |
|---|---|---|---|---|
| 01 | Due nuove iscrizioni | PENDING_PAYMENT / mi_room_unavailable | 299 → 300 | 11.68 |
| 02 | Pagamento prima della scadenza | ok / CONFIRMED | 300 → 300 | 11.84 |
| 03 | Scadenza prima del pagamento | EXPIRED / rejected | 300 → 299 | 12.87 |
| 04 | Due scadenze | EXPIRED / EXPIRED | 300 → 299 | 11.78 |
| 05 | Annullamento prima della scadenza | CANCELLED / CANCELLED | 300 → 299 | 14.78 |
| 06 | Scadenza prima dell’annullamento | EXPIRED / EXPIRED | 300 → 299 | 13.13 |
| 07 | Promozione prima della nuova iscrizione | ok / mi_room_unavailable | 299 → 300 | 14.11 |
| 08 | Nuova iscrizione prima della promozione | mi_room_unavailable / ok | 299 → 300 | 14.53 |
| 09 | Riduzione inventario prima della nuova iscrizione | ok / mi_room_unavailable | 299 → 299 | 12.49 |
| 10 | Nuova iscrizione prima della riduzione | PENDING_PAYMENT / mi_room_reduction_blocked | 299 → 300 | 12.65 |
| 11 | Cambio sistemazione prima della nuova iscrizione | ok / mi_room_unavailable | 299 → 300 | 12.38 |
| 12 | Nuova iscrizione prima del cambio | PENDING_PAYMENT / rejected | 299 → 300 | 12.73 |
| 13 | Errore in transizione | mi_status_transition_failed / mi_status_transition_failed | 300 → 300 | 13.9 |
| 14 | Ripetizione della nuova iscrizione | PENDING_PAYMENT / replay | 299 → 300 | 13.0 |
| 15 | Ripetizione del pagamento | ok / replay | 300 → 300 | 13.82 |
| 16 | Offerta non più accettabile | SKIPPED / SKIPPED | 300 → 300 | 14.22 |
| 17 | Errore con partecipanti mancanti | rollback / rollback | 299 → 299 | 13.78 |
| 18 | Doppio annullamento | CANCELLED / CANCELLED | 300 → 299 | 17.72 |
| 19 | Scadenza prima della nuova iscrizione | EXPIRED / PENDING_PAYMENT | 300 → 300 | 14.18 |
| 20 | Nuova iscrizione prima della scadenza | mi_room_unavailable / EXPIRED | 300 → 299 | 12.88 |

## Correzioni

Applicati i tre diff relativi al ricontrollo delle offerte dopo il blocco, alla completezza dei partecipanti in promozione e al decremento condizionato dei contatori. Adeguati i test strutturali e i mock alle nuove condizioni SQL e alla pulizia della cache. Le prove 11 e 12 inizialmente non raggiungevano la gara per dati di prova non validi. Corretta la preparazione, entrambe sono state ripetute con esito positivo.

## Regressioni e limiti

Suite Node 512/512 e test PHP di annullamento lista d’attesa superati. Test PHP registration-failures 89/89, con messaggio diagnostico MI_TRAVEL_POST_COMMIT_RETRY su stderr. Controlli sintattici PHP e asset superati. Il collaudo usa un ordine di acquisizione per scenario, senza carico prolungato o verifica HTTP. Le prestazioni in produzione e gli ordini storici restano da verificare separatamente. Nessuna comunicazione con produzione, email o Google Workspace. Nessuna pubblicazione.

La diagnostica amministrativa resta da implementare. L’eventuale verifica storica va eseguita in sola lettura.

# Fase 6 · Misure locali su MariaDB

## Ricerca iscrizioni

Diecimila iscrizioni sintetiche su dieci eventi, un partecipante per iscrizione. Venti esecuzioni dopo una di riscaldamento. La prova misura il tempo dalla query alla lettura dei risultati da PHP. I valori sono p95 in millisecondi.

| Termine e ambito | Plugin 3.28.143 | Variante sperimentale |
|---|---:|---:|
| Assente, un evento | 11,705 | 8,554 |
| Assente, archivio | 55,562 | 46,419 |
| Persona, un evento | 11,472 | 15,059 |
| Persona, archivio | 64,828 | 22,836 |

La variante separa il confronto dei nomi da quello dei contatti JSON. Venti confronti su dieci termini nei due ambiti hanno restituito gli stessi ID nello stesso ordine, anche con JSON nullo e malformato. Il test di integrazione del plugin distribuito ha superato i controlli su recapiti, permessi, paginazione ed esclusione degli eventi gratuiti. La prova temporale comprende una serie per variante. Il peggioramento osservato nella ricerca per nome entro evento richiede repliche alternate prima di adottarla.

## Recupero dei job

Lo script `tools/benchmark-job-options.php` esegue le selezioni della coda di preparazione email e delle eliminazioni su una tabella temporanea con l'indice WordPress sul nome dell'opzione. Due opzioni su cento rappresentano email pendenti, una su cento un'eliminazione. Venti campioni dopo il riscaldamento. 

| Opzioni | p95 email | p95 eliminazioni | Righe stimate da EXPLAIN, email / eliminazioni |
|---:|---:|---:|---:|
| 1.000 | 0,845 ms | 0,260 ms | 20 / 30 |
| 10.000 | 0,843 ms | 0,605 ms | 200 / 300 |

MariaDB ha scelto l'indice su `option_name` in tutti e quattro i casi. Questi tempi misurano il recupero dei record.

## Confronto finale a ordine alternato

Su MariaDB 11.4.8, una coppia di riscaldamento e 40 coppie per scenario, alternando A/B e B/A sullo stesso dataset e sulla stessa connessione. Ogni coppia verifica anche identità e ordine degli ID. Il p95 è il 38º tempo ordinato. Le righe sono la somma di `r_loops × r_rows` nei nodi tabella del piano effettivamente eseguito da `ANALYZE FORMAT=JSON`. Il picco PHP comprende fixture, driver e risultati.

| Termine e ambito | p95 distribuita | p95 candidata | Righe nel piano, entrambe | Picco PHP massimo, entrambe |
|---|---:|---:|---:|---:|
| Assente, evento | 10,62 ms | 9,75 ms | 1.000 | 570 KiB |
| Assente, archivio | 42,55 ms | 35,10 ms | 20.000 | 583 KiB |
| Persona, evento | 11,96 ms | 7,25 ms | 1.000 | 636 KiB |
| Persona, archivio | 46,48 ms | 19,40 ms | 20.000 | 638 KiB |

Il rallentamento iniziale entro evento non si è ripetuto. Il maggiore vantaggio si osserva nella ricerca per nome sull'archivio. I quattro scenari giustificano una valutazione della candidata per un rilascio successivo. Questa verifica riguarda la versione distribuita 3.28.143 e una variante presente solo negli strumenti di misura.

## Elenco eventi WordPress

Amministratore autenticato, WordPress locale, plugin 3.28.143, metodo di rendering della prima pagina dell'elenco nel portale. Venti coppie per volume. Prima del primo rendering di ogni coppia si svuota la cache oggetti WordPress, poi si ripete il rendering nello stesso processo. I transient persistenti seguono il comportamento del plugin. La fixture comprende otto eventi. Per arrivare a ottanta si aggiungono 72 bozze temporanee. La pagina mostra al massimo venti schede. Si misura l'elaborazione server dopo il bootstrap. I byte HTML sono identici fra le due condizioni a parità di volume.

| Eventi | Cache oggetti | p95 | Query tipiche | Righe lette tipiche | Picco PHP massimo |
|---:|---|---:|---:|---:|---:|
| 8 | Fredda | 14,37 ms | 11 | 420 | 49,1 MiB |
| 8 | Calda | 8,13 ms | 2 | 16 | 49,0 MiB |
| 80 | Fredda | 18,33 ms | 11 | 681 | 46,2 MiB |
| 80 | Calda | 12,59 ms | 2 | 16 | 46,1 MiB |

Il primo rendering con otto eventi dopo l'avvio di MariaDB con ripristino del buffer pool disabilitato ha richiesto 43,11 ms, 19 query e 440 righe lette. Il bootstrap aveva già consultato il database. Il sistema operativo poteva conservare pagine in memoria. Questa singola osservazione descrive il primo accesso e le venti coppie misurano la cache applicativa. I picchi assoluti PHP appartengono a due processi distinti e includono WordPress. Le righe sono differenze del contatore di sessione MariaDB `Rows_read`.

## Ritardo dei job in WordPress

Il test usa una prenotazione confermata locale, accoda comunicazioni in modalità anteprima e richiama il worker di preparazione in sequenza. Per ogni job verifica lo stato finale `prepared`. Tutti gli undici job hanno prodotto una chiave di origine. I tempi di attesa decorrono dal ritorno di `enqueue` all'ingresso del worker. La prova si conclude con rollback.

| Carico | Attesa in coda | Durata preparazione | Righe lette per job | Picco PHP massimo |
|---|---:|---:|---:|---:|
| 1 job | 0,006 ms | 28,37 ms | 29 | 49,0 MiB |
| 10 job | 43,38–202,33 ms | 18,16–29,92 ms | 20–38 | 49,1 MiB |

L'ultimo dei dieci job ha terminato la preparazione circa 232 ms dopo il suo accodamento. In produzione, la frequenza dei risvegli del worker, il traffico concorrente e il trasporto email contribuiscono separatamente al tempo percepito. La prova locale copre l'attesa con worker disponibile. I risultati supportano il mantenimento dell'attuale archivio dei job per questi volumi.

### Ripetizione

Usare PHP CLI 8.2 o successivo per azzerare il contatore di picco a ogni campione. Servono le estensioni mysqli e mbstring, il database di fixture sulla porta 33317 e il WordPress locale della fase 0 sulla porta database 33536.

```text
php tools/benchmark-booking-scope.php tools/benchmark-booking-candidate.php
php tools/benchmark-phase6-wordpress.php 1
php tools/benchmark-phase6-wordpress.php 10
php tools/benchmark-job-options.php
```

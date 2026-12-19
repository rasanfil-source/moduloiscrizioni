# Modulo Iscrizioni 3.29.24

Il contatore delle richieste al saldo pubblico e allo stato iscrizione legge l’ora dopo aver ottenuto il lock. Una richiesta rimasta in attesa conserva così le ammissioni già registrate da quelle che l’hanno preceduta. Soglie, finestre mobili, attesa massima di cinque secondi e formato dei dati restano invariati.

Su MariaDB 11.4.8 locale con InnoDB e 12 processi PHP, ogni configurazione è stata provata 20 volte per versione con una chiave nuova per prova. Per il saldo ogni prova comprendeva 11 gruppi di 12 richieste.

| Soglia e finestra | Ammissioni 3.29.23 | Ammissioni 3.29.24 |
|---|---:|---:|
| Test, 5 in 60 secondi | 5–11 | 5 |
| Stato, 10 in 15 minuti | 10–12 | 10 |
| Saldo, 120 in 5 minuti | 131–132 | 120 |

Tutte le 60 prove sulla versione corretta hanno rispettato sia il numero di ammissioni sia il conteggio persistito. Aggiunti test sull’inversione delle richieste con archivio e cache simulati e sull’istante registrato dopo 2,5 secondi di attesa su MariaDB.

Su 1.000 chiamate ammesse per versione, alternate e senza contesa, la mediana del solo contatore passa da 2,16 a 2,06 ms e il 95° percentile da 3,59 a 3,62 ms. Misure locali, senza traffico verso il sito. Superati 498 test automatici e la verifica degli asset. Nessuna migrazione o modifica a Google Apps Script.

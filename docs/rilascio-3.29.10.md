# Modulo Iscrizioni 3.29.10

## Disponibilità dei passaggi

Le letture delle righe, dei contatori di gestione, della presenza di passaggi e delle richieste ancora da soddisfare sono raccolte in MI_Travel_Availability_Repository. La classe riceve la connessione già in uso per conservare i blocchi della transazione. MI_Travel mantiene le regole di assegnazione e la ricostruzione dei legami degli accompagnatori. Nessuna migrazione o modifica alle camere, ai fogli evento o al codice Google.

## Verifiche

- 490 test Node e 84 script PHP locali superati. [CI del codice](https://github.com/rasanfil-source/moduloiscrizioni/actions/runs/50459422164) superata, comprese le prove InnoDB sulle camere e sulle iscrizioni.
- Due connessioni MariaDB verificano che la lettura pubblica consenta scritture, che FOR UPDATE impedisca la modifica concorrente e che il rollback liberi le righe. Verificati ordine, separazione degli eventi, campi pubblici e contatori.
- Confronto di 17 eventi con iscrizioni nel database locale di prova, privi di passaggi. Per i casi popolati sono state usate tabelle temporanee con 300 iscrizioni sintetiche. Confronto esatto tra le due versioni con 100 conducenti, 100 assegnazioni, 100 richieste in attesa e 200 posti liberi. Nessun accesso alla produzione.
- Sei coppie di screenshot WebKit identiche su wizard, elenco e scheda evento a 390 e 1366 px, su frammenti WordPress con CSS minificati senza tema o script del sito.

## Prestazioni locali

Mediane in millisecondi, 160 coppie alternate sulla stessa connessione dopo un confronto preliminare di 40 coppie. La lettura completa inizialmente passava da 8,85 a 9,70 ms durante altri test. La ripetizione isolata non ha confermato il rallentamento.

| Operazione | 3.29.9 | 3.29.10 |
|---|---:|---:|
| Disponibilità pubblica con calcolo posti | 7,249 | 7,272 |
| Righe complete | 11,496 | 11,252 |
| Righe con blocco | 17,925 | 17,879 |
| Riepilogo gestione | 3,948 | 3,785 |

Le tre schermate WordPress hanno mantenuto 15, 10 e 11 query di vista e un massimo allocato di 52 MiB. Su dieci coppie alternate dopo riscaldamento, mediane PHP in ms rispettivamente 1458 e 1288, 1937 e 1661, 1932 e 1817. Il carico locale era variabile, quindi questi tempi non dimostrano un'accelerazione in produzione.

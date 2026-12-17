# Modulo Iscrizioni 3.28.144 · Ricerca iscrizioni

La ricerca confronta separatamente i nomi dei partecipanti e i recapiti conservati nel JSON. Il controllo di validità del JSON per i recapiti testuali viene eseguito una sola volta per partecipante. Gli ambiti autorizzati e i criteri di ordinamento restano applicati dai chiamanti.

Su MariaDB locale, il test attraverso il portale pagamenti verifica tre pagine da 30, 30 e 5 iscrizioni, la sequenza degli ID a parità di nominativo, la ricerca telefonica e l'esclusione di una prenotazione spostata fuori dall'ambito dell'operatore. Superati anche 269 test Node.

Su 10.000 iscrizioni sintetiche e 40 coppie alternate per scenario, ogni coppia ha restituito gli stessi ID nello stesso ordine. Tempi p95 in millisecondi.

| Ricerca | 3.28.143 | 3.28.144 |
|---|---:|---:|
| Nome, evento | 13,92 | 8,84 |
| Nome, archivio | 72,48 | 31,33 |
| Nessun risultato, evento | 21,42 | 19,70 |
| Nessun risultato, archivio | 75,28 | 80,62 |

Il vantaggio più ampio riguarda i nomi sull'intero archivio. Per il termine assente sull'archivio il p95 è peggiorato in questa serie, con miglioramento nella prima ripetizione. I risultati si riferiscono alla query locale a cache calda. Il confronto è ripetibile con `php tools/benchmark-booking-scope.php --integrata`.

### Verifica successiva del risultato sull'archivio

Cinque esecuzioni consecutive del benchmark, ciascuna con nuova connessione e fixture sintetica di 10.000 iscrizioni su dieci eventi. Dopo il riscaldamento, 40 coppie A/B e B/A per scenario e replica. La tabella riporta la mediana dei cinque p95 in millisecondi.

| Ricerca | 3.28.143 | 3.28.144 | Repliche con p95 inferiore nella 3.28.144 |
|---|---:|---:|---:|
| Termine assente, archivio | 117,42 | 97,06 | 5/5 |
| Termine assente, evento | 39,76 | 36,52 | 3/5 |
| Nome, archivio | 131,46 | 68,03 | 5/5 |
| Nome, evento | 34,66 | 22,21 | 5/5 |

Per il termine assente sull'archivio anche la mediana dei cinque p50 migliora, da 78,21 a 66,18 ms. I p95 delle singole repliche variano sensibilmente anche per la versione di riferimento (83,85–266,78 ms). Entrambe le versioni leggono 20.000 righe in questo scenario. Le repliche non permettono di attribuire una causa certa al singolo +7% precedente. La query distribuita è confermata.

Tutte le 800 coppie hanno restituito gli stessi ID nello stesso ordine. Ripetuto con esito positivo il test MariaDB del portale pagamenti per contatti, ordinamento, paginazione 30/30/5, esclusione delle prenotazioni fuori ambito e degli eventi gratuiti. [Dati per replica](misure-fase-6/repliche-ricerca-3.28.144.jsonl)

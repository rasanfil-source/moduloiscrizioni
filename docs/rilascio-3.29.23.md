# Modulo Iscrizioni 3.29.23

La vista PHP definisce i controlli di assegnazione e cambio camera, l’intestazione della scheda, gli avvisi sulle scadenze, il recupero del collegamento di viaggio e l’anteprima delle modifiche al foglio. Il pannello camere prepara ogni persona una sola volta. Le regole economiche e il protocollo di sincronizzazione restano invariati.

Su WebKit locale i sei confronti grafici dei componenti con la 3.29.22 sono identici. Verificati cambio di modalità, ricerca, selezione, precedenza degli avvisi, ritorno all’elenco come presenza dei due pulsanti, dati inoltrati e richiesta di rilettura in caso di conflitto simulato. Superati 498 test automatici e la verifica degli asset.

Mediane in millisecondi su 20 prove alternate per versione e larghezza, con 300 persone sintetiche, 300 modifiche e dettaglio ripetuto 30 volte per campione.

| Componente | 390 px, prima → dopo | 1366 px, prima → dopo |
|---|---:|---:|
| Controlli camere e cambio | 97 → 58,5 | 101,5 → 64 |
| Intestazione, avvisi e strumenti scheda | 1,73 → 1,73 | 1,87 → 1,75 |
| Anteprima foglio | 59,5 → 62 | 55 → 61,5 |

Misure di costruzione e impaginazione dei componenti isolati. Nessuna prova su dispositivi fisici o scrittura sul sito e sui fogli reali. Nessun aggiornamento richiesto di Google Apps Script o dello schema dati.

# Modulo Iscrizioni 3.29.3

Include le modifiche della 3.29.2, rimasta senza pacchetto. Nel wizard scegliendo di prenotare camere è possibile dichiarare le quantità oppure raccogliere preferenze. La gestione delle camere consente la dichiarazione successiva, il confronto con le necessità e la configurazione delle doppie. I due tipi di doppia condividono la disponibilità e mantengono prezzi distinti.

Nessuna migrazione massiva. Le quantità, la modalità, la scelta obbligatoria e le configurazioni delle doppie sono metadati evento. Si utilizzano le tabelle esistenti. Gli eventi privi di dichiarazione conservano la gestione precedente. Nessuna modifica a Google Apps Script. Usare sul sito il pacchetto locale con la configurazione del saldo. Il pacchetto pubblico la esclude.

## Prove su dati sintetici

Numeri riferiti al documento Modulo-Iscrizioni-Camere. Le verifiche parziali non attestano l’intero scenario.

| Caso | Ingresso e atteso | Osservato | Esito |
|---|---|---|---|
| 1 | 6 S e 7 D, 20 posti | S1–6 e D1–7, più T1 nella fixture a 300 posti. Nel wizard 4/16/3 danno 23 camere e 45 posti a 390 e 1280 px | Parziale |
| 2 | Preferenze differite senza blocco | 4 DM accolte senza quantità. Nessun invio esterno | Parziale |
| 3 | Ripetizione senza duplicati | Due salvataggi, medesimi codici. Duplicazione con nomi non collaudata | Parziale |
| 4 | Settima singola respinta | 6 accolte e una respinta | Superato |
| 5 | Tripla piena | Gruppo di tre ammesso, successivo rifiutato | Superato |
| 6 | Esaurimento condiviso con singole libere | Settima coppia DM ammessa, ottava respinta. Combinazione mista verificata solo nel motore | Parziale |
| 7 | 9 DM e 11 DS | 11 camere, DM dispari rifiutata in pubblico | Superato nel motore |
| 8 | Due letti DS separati | Ammesso singolo, bloccate coppie DS e DM | Superato nel motore |
| 9 | Quattro DS | Due camere impegnate, assegnazione progressiva provata su DM | Parziale |
| 10 | Triple 1+2 e posti sparsi | Accolta la prima, respinta la seconda | Superato nel motore |
| 11 | Scelta omessa o rinuncia | Omissione respinta, rinuncia accolta. Variante lista non ripetuta | Parziale |
| 12 | Rinuncia con obbligo | Rifiutata anche via servizio diretto | Superato |
| 13 | Cancellazione di una persona su quattro DM | Con e senza numeri assegnati restano due camere e avviso di gruppo | Superato |
| 14 | Scadenza ripetuta | Da sette a sei doppie, poi ancora sei | Superato |
| 15 | Cambio verso singola esaurita | Rifiutato, totale 320 e saldo 224 euro invariati | Superato |
| 16 | D1 da DS a DM | Conservato Albergo del Sole, 203. D3 oltre limite respinta | Superato |
| 17 | Quattro DM e dichiarazione di una doppia | Una camera mancante, due persone da sistemare, nessun nominativo escluso. Anteprima grafica non collaudata | Parziale |
| 18 | Aumenti e riduzioni | 1→2→3→2 ammessi, 2→1 e cambio di regime respinti. Rollback esterno conservato. Errore SQL interno non iniettato | Parziale |
| 19 | Assegnazioni e rimozione | Quattro assegnazioni e una rimozione, impegno stabile. Scambio simulato in JS | Parziale |
| 20 | Offerta singola o tripla con un posto | Una sola persona idonea, singola riservata e accettazione riuscita. Scadenza della specifica offerta non ripetuta | Parziale |
| 21 | Due processi PHP e connessioni distinte per ultima doppia | Un successo e mi_room_unavailable. Sette coppie registrate. Test del servizio senza trasporto HTTP | Superato |
| 22 | LEGACY | Suite wizard superata. Evento storico con assegnazioni non riprodotto integralmente | Parziale |
| 23 | ON_DEMAND | Percorso storico conservato. Fabbisogno non collaudato sul browser | Parziale |
| 24 | Cambio DS a singola e reinvio | Totale 600→630 euro, saldo 420→441, secondo invio riconosciuto senza duplicare. Nessuna replica Google reale | Parziale |

Test browser con Edge e fixture locali, non con il sito in produzione. Nel modulo pubblico verificati esaurimento singola, matrimoniale per due e riepilogo importi. Restano da verificare sul sito di prova i flussi completi di duplicazione, ripresa bozza, passaggi auto, comunicazioni personalizzate e sincronizzazione esterna.

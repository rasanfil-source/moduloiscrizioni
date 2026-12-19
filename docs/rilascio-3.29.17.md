# Modulo Iscrizioni 3.29.17

- Consolidati gli stili del menu riservato, intestazione, elenco, schede evento, collegamenti di iscrizione e wizard.
- Il calcolo dei posti e della lista d'attesa riceve una sorgente di contatori sostituibile. Il lettore dei passaggi separa l'accesso ai dati dal ripristino degli accompagnatori storici. Restano le stesse query, connessioni e opzioni di blocco.
- Nessuna migrazione dei dati o nuova distribuzione di MODULI AUTONOMO.

## Verifiche locali rispetto alla 3.29.16

WebKit su frammenti sintetici del wizard, elenco e scheda evento. Nessuna differenza di pixel o eccedenza orizzontale a 390, 600, 601, 760, 761, 1100, 1101 e 1366 px. Menu aperto fino a 760 px. Altri 12 confronti identici con CSS minificato nelle due serie a 390 e 1366 px.

Mediane in millisecondi per applicazione CSS e layout, 20 alternanze dopo il riscaldamento. Ordine delle colonne per vista: 3.29.16 → 3.29.17.

| Larghezza e serie | Wizard | Elenco | Scheda |
|---|---|---|---|
| 390, prima | 22 → 26 | 57 → 62 | 78,5 → 76,5 |
| 390, seconda | 9 → 9 | 15 → 15 | 21 → 20,5 |
| 1366, prima | 12,5 → 12 | 19,5 → 20 | 24 → 23 |
| 1366, seconda | 9 → 9 | 27,5 → 31 | 23 → 24 |
| 390, terza | 10 → 10 | 15,5 → 15 | 18 → 17 |
| 1366, terza | 7 → 7 | 15 → 14,5 | 19 → 19 |

Anche i sei confronti grafici della terza serie coincidono. Lo scarto dell'elenco desktop cambia segno.

La variabilità tra serie limita le conclusioni, soprattutto per l'elenco desktop. Esclusi rete, server, tema e dispositivi fisici. Per ripetere usare tools/compare-portal-css.cjs con directory dei frammenti, CSS minificato precedente e opzioni --min --compact. Lo strumento stampa prima il valore corrente.

Superati 496 test Node, i casi PHP su camere e accompagnatori storici e il test delle dipendenze anche su PHP 7.4.

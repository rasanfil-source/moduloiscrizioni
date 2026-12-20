# Modulo Iscrizioni 3.29.33

I gestori e le viste del portale delegano le letture a MI_Portal_Repository. I controlli dei permessi restano nei gestori. Se il conteggio non è disponibile la bozza viene conservata. L’annullamento si ferma prima dei calcoli economici se manca l’elenco delle iscrizioni.

507 test locali superati. PHP 7.4 per sintassi dei file del portale, PHP 8.3 e MariaDB per ricerche, permessi, paginazione, aggregati, lock, pagamenti, gestione, fogli simulati e invii simulati. Asset e schema dati invariati.

Confronto locale con 3.29.32 su 300 iscrizioni sintetiche. Nella serie finale 161 campioni per versione dopo due passaggi iniziali. Identici SQL, ordine delle query e risposte. Mediane e p95 in ms, valori precedente → nuovo.

| Scenario | Mediana | p95 | Query | Byte JSON |
|---|---|---|---|---|
| Cognome | 12,61 → 12,41 | 19,60 → 18,07 | 6 | 9313 |
| Due termini | 9,82 → 10,13 | 14,93 → 16,38 | 6 | 995 |
| Nessun risultato | 6,83 → 7,05 | 10,09 → 10,13 | 1 | 50 |
| Coda incassi | 11,19 → 11,25 | 16,68 → 16,18 | 6 | 2686 |

Il p95 della ricerca con due termini era 9,93 → 10,82 e 11,77 → 11,47 nelle due serie precedenti. Variabilità da monitorare. Picchi PHP tra 1,02 e 1,99 MB, variazioni sotto 2 KB. Primo giro influenzato dall’ordine di esecuzione e dalla cache condivisa. Nessuna misura in produzione.

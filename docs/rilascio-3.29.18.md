# Modulo Iscrizioni 3.29.18

Il nuovo servizio MI_Email_Transport riceve le funzioni per contattare Workspace, aggiornare quota e diagnostica e registrare gli esiti. La coda conserva la responsabilità delle transazioni, delle chiavi di consegna e della gestione dei tentativi. Testo e SVG del messaggio preparato per Workspace sono locali alla singola chiamata.

Non servono migrazioni dei modelli, modifiche ai fogli o aggiornamenti di MODULI AUTONOMO.

## Verifiche

- Confronto con 3.29.17 su 17 modelli e una conferma personalizzata. Stessa impronta SHA-256 dei dati serializzati in tutte le prove. Verificati anche mittenti, firme, segnaposto e ricevute HTML e testuali per caparra parziale, saldo e scadenza aggiornata.
- MariaDB 11.4 locale e trasporto simulato. 198 destinatari in 20 lotti, esclusione del secondo worker, ripresa dopo quota esaurita e risposta persa, isolamento della consegna incerta, priorità delle prove e nessun doppio invio accettato. Verificate le ricevute dei fogli e la ripetizione delle richieste.
- Sei coppie di esecuzioni invertendo l'ordine a ogni giro. Preparazione dei 18 messaggi, mediana delle mediane di 30 iterazioni dopo due riscaldamenti, da 3,36 a 3,16 ms. Picco PHP 4 MiB in entrambi i casi.
- Campagna da 198 destinatari, mediana da 687 a 700 ms. Intervalli 607–1663 e 629–3112 ms. La dispersione non consente di concludere che le prestazioni siano cambiate. Esclusi rete, Gmail e recapito reale.

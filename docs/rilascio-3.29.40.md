# Modulo Iscrizioni 3.29.40

Separazione delle quattro letture di partecipanti, stato iscrizione e inviti dopo cancellazione da MI_Travel. Stessa connessione, stessi blocchi FOR UPDATE, nessuna modifica a dati, interfaccia o foglio evento.

WordPress e MariaDB locali, HTTP esterno bloccato. 512 test Node, test PHP di lock ed errori e integrazione passaggi con contesa ultimo posto, cancellazioni, caparre, rollback e lista di attesa. Verificati SQL e risultati identici per le quattro letture. Prime due serie di 101 coppie alternate con mediane da 1,17 a 1,18 ms e da 1,28 a 1,43 ms. Su 501 coppie con controlli di errore, mediana 1,080 contro 1,091 ms e P95 2,191 contro 2,082 ms. Microbenchmark su quattro partecipanti e invito assente, escluso caricamento della pagina.

Non adottato il conteggio raggruppato per conducente. Due serie di 31 coppie con 50, 150 e 300 persone, cinque distribuzioni. Conteggi identici, ma con 50 partecipanti e 10 conducenti mediane da 1,98 a 2,27 e da 2,39 a 3,37 ms. A 300 persone con 75 conducenti miglioramento incostante in entità, con 5 e 150 conducenti peggioramento. Nessuna modifica alla query di riepilogo.

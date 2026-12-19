# Modulo Iscrizioni 3.29.22

Sette modelli nella vista PHP del portale definiscono l’intestazione dei partecipanti, i filtri, l’apertura degli equipaggi e le presenze. Il caricamento delle presenze resta su richiesta. Il browser prepara una variante di riga per stato e inserisce la tabella in un solo passaggio, con nomi codificati per HTML e identificativi numerici.

Su WebKit locale quattro confronti grafici con la 3.29.21 hanno restituito immagini identiche a 390 e 1366 px, con filtri aperti e chiusi. Verificati i tre stati, la selezione collettiva, la deselezione, il blocco a selezione vuota e i dati inviati per una sola persona selezionata.

Con 300 partecipanti sintetici e 40 misure alternate per versione e larghezza, la mediana di costruzione e impaginazione delle presenze è passata da 83 a 88 ms a 390 px e da 87 a 92 ms a 1366 px. Prove isolate dei componenti con richieste simulate, senza rete, dispositivi fisici o scritture sul sito.

Superati 497 test automatici e la verifica degli asset minificati. Nessun aggiornamento dello schema dati o di Google Apps Script.

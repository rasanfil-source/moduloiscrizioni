# Modulo Iscrizioni 3.29.32

Rimosse 147 dichiarazioni CSS superate e 23 blocchi rimasti vuoti in admin, portal, portal-management, public e public-balance. Risparmio complessivo di 4107 byte minificati prima della compressione HTTP. Conservate le differenze di contesto e priorità. Il test del logo verifica ora la distanza effettiva di 12 px già applicata nella 3.29.31.

506 test superati. WebKit locale con dati simulati e CSS minificati. Identici 24 confronti su wizard, elenco e scheda evento a 390, 600, 601, 760, 761, 1100, 1101 e 1366 px, più 20 confronti su cinque componenti a 390 e 1366 px con stili schermo e stampa. Provati selettore quantità, apertura camere, campo di ricerca e passaggio sul pulsante del saldo.

Mediane in ms di applicazione CSS e layout su 20 campioni alternati, 3.29.31 → 3.29.32. A 390 px wizard 19 → 19,5, elenco 26 → 32, scheda 25,5 → 24. A 1366 px wizard 7,5 → 6,5, elenco 14 → 15, scheda 18 → 18. Nei test isolati ripetuti in serie di otto, invertendo anche l’ordine per portale e gestione, differenze inferiori a 1 ms. Nessuna misura di rete o produzione.
Approfondimento elenco a 390 px. Seconda serie 35,5 → 39,5 ms. Invertendo i fogli su 80 campioni 42,5 → 45 ms. Ricreando anche il contenuto su 40 campioni 29 → 31 ms, poi 19 → 19 ms. Resta un piccolo costo ripetibile nella riapplicazione artificiale dello stile al DOM esistente. Queste prove non misurano il caricamento del sito.

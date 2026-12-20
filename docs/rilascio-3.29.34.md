# Modulo Iscrizioni 3.29.34

Separazione delle query amministrative in MI_Admin_Repository. Compatibilità di iscrizioni, ricerca, dettaglio, pagamenti, coda e CSV verificata su WordPress e MariaDB locali. 508 test superati. Due serie di 41 coppie alternate dopo riscaldamento, HTML identico e query invariate (8/17/8/3/2). Ultima serie, mediane in ms dalla 3.29.33 alla 3.29.34 rispettivamente 36,76→35,17, 25,33→24,20, 21,24→21,72, 5,18→5,30 e 7,72→7,86. P95 elenco variabile (70,97→113,09 contro 46,91→45,33 nella prima serie). Nessun miglioramento sistematico rivendicato.

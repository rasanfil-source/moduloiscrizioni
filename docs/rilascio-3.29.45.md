# Modulo Iscrizioni 3.29.45

Le letture della scheda iscrizione sono separate dalle regole applicative e dai controlli di accesso. Lo storico delle presenze e dei collegamenti personali viene letto in ordine con una sola query. Restano distinti gli ultimi valori per persona e per tipo. Nessuna modifica allo schema, alle scritture, al foglio evento o agli asset.

Confronto locale su WordPress e MariaDB isolati con la 3.29.44. Tre iscrizioni da quattro partecipanti, 31 coppie alternate per scheda dopo riscaldamento. Risposte identiche e accesso anonimo negato. Da 12 a 11 query per scheda. Mediane del metodo detail in millisecondi da 7,000 a 6,783, da 7,300 a 7,025 e da 7,268 a 7,229. Il confronto esclude rete e browser.

Superati 512 test, la prova con Builder simulato e due suite InnoDB, compreso lo storico misto.

# Modulo Iscrizioni 3.29.28

La scheda iscrizione e i messaggi di apertura di evento e iscrizione usano nodi DOM al posto di stringhe HTML. Invariati stili, dati e collegamenti.

504 test superati. WebKit locale con due iscrizioni simulate, apertura, frecce e chiusura con Esc. Screenshot della prima scheda identici alla 3.29.27 a 390 e 1366 px, anche con asset minificato. Mediana di 11 serie da 8 cambi in cache, incluso layout, in ms (precedente sorgente / nuovo sorgente / nuovo minificato): 14 / 11 / 11 a 390 px, 14 / 17 / 14 a 1366 px. Misure indicative, senza rete reale. Esclusa la prima prova che superava il limite di WebKit sulla cronologia.

# Rilascio 3.28.53

7 dicembre 2026.

- Corregge l'errore critico nel salvataggio degli eventi quando WordPress invoca il filtro `wp_insert_post_data` con quattro argomenti; negli aggiornamenti non validi recupera il post precedente per conservarne i dati.
- Nel wizard, sostituisce “Automatica” con “A/R” tra Andata e Ritorno; la scelta viene salvata come andata e ritorno e il riepilogo la indica esplicitamente.
- Sostituisce “Supplemento (€)” con “Costo (€)” per la quota del pullman.

La versione viene incrementata per distribuire la correzione senza alterare gli archivi già assegnati.
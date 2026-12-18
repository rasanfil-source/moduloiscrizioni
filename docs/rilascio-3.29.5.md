# Modulo Iscrizioni 3.29.5

Consolida tre blocchi `@media` CSS adiacenti mantenendo l’ordine delle regole. La scheda evento del portale delega ora caricamento dei dati e rendering a `MI_Portal_Event_Card`; restano invariati HTML, criteri di accesso, conteggi, collegamenti e logica di scadenza.

Confronto visuale delle nove schermate del portale a 390 e 1280 pixel: nessun overflow orizzontale; intestazioni, numero di moduli e fogli CSS invariati rispetto alla rilevazione iniziale. La verifica automatica di generazione degli asset minificati è superata. Le misure browser descrivono fixture locali e non il sito di produzione.

Il consolidamento CSS è limitato ai blocchi consecutivi equivalenti, senza riordinare selettori. La scomposizione di `MI_Portal` prosegue per viste isolate e verificabili nelle release successive.

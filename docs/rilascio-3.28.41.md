# Rilascio 3.28.41

## Destinatari delle comunicazioni

- Rende riconoscibili le tre platee: tutti i destinatari senza filtro sul consenso, gli interessati tra gli iscritti all’evento e tutti gli interessati del gruppo.
- Aggiorna la didascalia in base al tipo di messaggio e alla platea scelta, con indicazioni brevi sul consenso attivo e sull’inclusione dei contatti non iscritti all’evento.
- Evita che la scelta obbligatoria di `SIMILAR_EVENTS_INVITE` venga riutilizzata come filtro predefinito passando a un tipo di messaggio personalizzato.

La selezione dei destinatari lato server resta invariata: la prima platea non filtra per consenso agli inviti futuri; la seconda richiede consenso attivo e riguarda gli iscritti all’evento; la terza comprende tutti i contatti consenzienti del gruppo.

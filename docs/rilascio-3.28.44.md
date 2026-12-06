# Rilascio 3.28.44

## Correzioni dell’audit

- Conserva lo stato `CANCELLED` e azzera tutte le scadenze quando viene annullato l’ultimo partecipante di una prenotazione a pagamento.
- Incrementa i tentativi dei riepiloghi passaggi e li porta a errore definitivo al quinto fallimento; mantiene corretti gli stati di prova durante la verifica del consenso.
- Mantiene il link di riattivazione nella conferma anche per le prenotazioni in attesa di passaggio e invia un messaggio separato se la conferma è già partita.
- Evita il testo duplicato sull’annullamento, consente al gestore assegnato di salvare il proprio evento in WP Admin e inizializza i timestamp anche sulle nuove bozze non valide.
- Rende il ripristino del foglio di gruppo ripetibile dopo un errore temporaneo, senza creare un foglio duplicato quando Drive non è raggiungibile.
- Usa un formato decimale valido nel campo numerico della caparra e rende espliciti gli stati ammessi per gli inviti agli interessati dell’evento.

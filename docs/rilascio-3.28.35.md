# 3.28.35 – Consenso eventi simili e chiusura audit

La scelta di ricevere informazioni su eventi futuri è raccolta solo nelle nuove iscrizioni degli eventi che la attivano. L’email del referente è obbligatoria in quel caso; il consenso resta facoltativo. Il foglio evento conserva la scelta storica e lo snapshot dell’iscrizione registra il testo esatto accettato e il relativo hash.

Nel database resta un solo contatto attivo per gruppo, identificato dall’email normalizzata o, se assente, dal cellulare. I contatti senza recapito non vengono creati. Una coda durevole aggiorna la rubrica dopo il commit dell’iscrizione e ritenta gli errori senza bloccare la prenotazione. Il foglio del gruppo è una proiezione protetta e riparabile.

La revoca richiede conferma esplicita, elimina il contatto attivo, registra una prova pseudonimizzata e aggiorna il foglio di gruppo. Gli invii e le revoche sono serializzati per contatto. Una nuova iscrizione dopo una revoca non riattiva il contatto senza una conferma inviata via email. Amministratore e Gestore iscrizioni possono amministrare le rubriche; il Gestore gruppo opera sui soli gruppi assegnati. Nei messaggi, il destinatario è indicato come “Avvisabili del gruppo”.

Il rilascio include inoltre le correzioni validate per trasferimenti condivisi, lista d’attesa, proposte parziali, scadenze di pagamento, bozze, sessioni e ambiti degli operatori, code email, deduplicazione dei destinatari, anteprime e validazione del modulo pubblico. Le eccezioni documentate sul saldo pubblico restano invariate.

La build degli asset è stata verificata con `esbuild 0.28.2`; la suite Node locale ha 474 test superati, nessun fallimento e un test saltato perché richiede PHP. Il controllo PHP/InnoDB e gli esiti GitHub Actions vanno considerati verificati solo quando eseguiti nell’ambiente che li supporta.

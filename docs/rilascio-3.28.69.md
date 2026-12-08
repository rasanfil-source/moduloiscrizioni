# Rilascio 3.28.69

8 dicembre 2026.

- Il wizard di creazione e modifica conserva i dati già compilati quando il server segnala un errore; mantiene anche le righe aggiunte per servizi e pullman. Per sicurezza il browser richiede nuovamente l’immagine selezionata.
- Il gruppo organizzatore è obbligatorio e il profilo operativo già configurato viene mantenuto. Il menu degli eventi da copiare è limitato e filtrato per gruppo; lo slug di una bozza mai pubblicata viene liberato quando la bozza è cestinata.
- Le scadenze di pagamento vengono validate rispetto all’apertura e all’inizio dell’evento. Le nuove iscrizioni chiudono alla prima tra la chiusura configurata e il termine comune di pagamento.
- Un retry può cambiare tra pagamento immediato e successivo senza creare un doppio ordine. L’esito e il collegamento Tinaba seguono la scelta già registrata dal server.
- Con più tipologie di iscrizione, le quantità partono da zero e il modulo mostra nome e quota. Le opzioni extra nascoste dal wizard non restano addebitabili; capienza e lista d’attesa proteggono le prenotazioni già presenti.
- Aggiornati i controlli di pubblicazione, il riepilogo di conferma e la gestione dei collegamenti e delle operazioni concorrenti dell’evento.
- Il codice GAS non cambia.

Creati gli ZIP locale e pubblico con checksum e l’esportazione del codice pubblico corrente suddivisa in otto parti.

# 3.28.24 – Iscrizioni, attesa, saldo e scadenze

Questo rilascio applica le correzioni confermate nell’audit a partire dalla 3.28.23.

- La lista d’attesa promuove i gruppi compatibili prima di ammettere una nuova iscrizione e riceve una promozione programmata quando viene pubblicato un aumento di capienza. L’ordine, le preferenze per restare insieme e le proposte parziali seguono le [regole della lista d’attesa](REGOLE_LISTA_ATTESA.md).
- Le proposte non superano l’inizio dell’evento. La scadenza di una prenotazione avvisa sia il partecipante sia la segreteria e mostra gli importi già versati.
- La gestione dell’invio email e dell’eliminazione dell’evento usa un blocco di consegna dedicato: le iscrizioni possono proseguire durante l’invio remoto, mentre l’eliminazione resta serializzata.
- Il saldo pubblico mantiene la ricerca per cognome e l’invio del riepilogo all’indirizzo valido scelto dal richiedente, come da decisione del 9 novembre 2026. Le modifiche ai dati di pagamento richiedono invece il collegamento personale o la verifica telefonica prevista dall’evento.
- Il cronometro del modulo usa tempo trascorso monotono; le finestre di limitazione sono corrette ai cambi di intervallo. Gli errori Apps Script non espongono dettagli diagnostici, e la protezione dei tentativi telefonici considera IP e nome utente.
- Sono corretti i totali dopo l’accettazione in lista d’attesa, la persistenza della direzione dei percorsi bus e alcuni rami di assegnazione camere che non potevano essere raggiunti.

Verifiche: suite Node, suite PHP, controlli degli asset e integrazione MariaDB dedicata. I test mirati coprono l’aumento di capienza con coda già presente, le scadenze e gli importi, i limiti di richiesta, l’invio remoto concorrente e la conservazione dei requisiti intenzionali del saldo pubblico.

# Rilascio 3.28.49

6 dicembre 2026.

- I decrementi dei contatori di posti gestiscono i contatori `UNSIGNED` disallineati senza underflow, in annullamento, scadenza, rifiuto e promozione.
- La promozione della lista d’attesa avviene dopo il commit dell’annullamento o della scadenza. Un errore di promozione non annulla più l’operazione principale; il sistema tenta il recupero tramite il cron con tentativi limitati.
- In Messaggi, per un evento passato sono nascosti i promemoria prima dell’evento, il promemoria del saldo, la verifica della partecipazione e il riepilogo dei passaggi condivisi. La stessa regola è applicata anche al server.
- Sistemati i bordi e la messa a fuoco dei campi Evento e Oggetto nella schermata Messaggi.

Il numero di release è stato incrementato perché la 3.28.48 era già stata confezionata e resta invariata.

# 3.27.199 — Correzioni dei passaggi condivisi in auto

- Il processo periodico chiude anche dopo l’inizio dell’evento le partecipazioni subordinate con un termine di decisione esplicito già trascorso. In questo recupero non promuove persone dalla lista d’attesa dell’evento.
- Dopo la partenza il conducente può consultare il viaggio. I comandi per ritirare o modificare i posti si chiudono anche nelle pagine aperte in precedenza.
- Il ritiro parziale verifica quanti posti erano offerti quando è stato aperto il modulo. Se il totale cambia, il conducente può rileggere la disponibilità e confermare la nuova scelta.
- Una prenotazione scaduta per mancato pagamento viene esclusa dai nuovi abbinamenti e dall’accettazione delle proposte.
- Una proposta scaduta durante uno scambio richiede di aggiornare la bacheca. La segreteria può riemetterla dall’elenco delle proposte scadute. Il rinnovo sulla stessa auto comunica al conducente la nuova prenotazione del posto.
- Le operazioni sulle camere che lasciano invariati gli equipaggi conservano la validità della bozza.
- Ripristinata l’anteprima del conducente con i recapiti dei passeggeri e degli accompagnatori. Aggiunti test di regressione su MariaDB e sulla pagina generata.

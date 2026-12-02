# 3.27.200 — Passaggi condivisi dopo la partenza e alla scadenza

- Se il conducente annulla dopo la partenza, i passeggeri già assegnati conservano il passaggio e lo stato della loro prenotazione.
- La perdita del passaggio conserva le scadenze di pagamento già trascorse. La richiesta può ricevere una nuova proposta solo con una prenotazione valida.
- Quando il cron riparte dopo l’inizio dell’evento, chiude le richieste scadute. Il passaggio indispensabile comporta l’annullamento della partecipazione interessata. Chi aveva scelto di partecipare comunque passa al viaggio autonomo.
- La chiusura del passaggio dopo l’inizio viene registrata nello storico della prenotazione.
- L’aggiornamento dei posti verifica il totale mostrato al conducente prima di salvare.
- La pagina personale mostra la proposta riemessa con le sue condizioni e il termine per rispondere.

I sei casi sono coperti dalla suite di regressione su MariaDB.

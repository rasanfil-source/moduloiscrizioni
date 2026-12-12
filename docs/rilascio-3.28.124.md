# Modulo Iscrizioni 3.28.124

- Se l’iscrizione si interrompe durante i controlli, il sistema rilascia subito il blocco acquisito per quella richiesta. Conserva i blocchi già in uso dal chiamante.
- La duplicazione azzera le scadenze fisse di pagamento, caparra e saldo. Prima di pubblicare la copia, impostare le nuove date. La durata relativa della prenotazione resta invariata.
- La ricerca amministrativa delle iscrizioni e il CSV usano gli stessi filtri per codice, referente, partecipanti, email e telefono. L’esportazione include l’intera iscrizione trovata.
- La ricevuta indica «La partecipazione è confermata» quando l’incasso porta l’iscrizione da in attesa di pagamento a confermata. Può bastare la caparra. I test verificano il banner dell’evento nell’HTML della ricevuta e dell’avviso di scadenza.
- Gli eventi archiviati sono riconoscibili nei filtri dei pagamenti e dei report. La ricerca pagamenti permette di consultare anche le iscrizioni già saldate degli eventi archiviati. La coda «Da incassare» continua a mostrare solo posizioni da regolare. Restano validi i permessi e gli eventi assegnati all’operatore.

È sufficiente aggiornare il plugin WordPress.

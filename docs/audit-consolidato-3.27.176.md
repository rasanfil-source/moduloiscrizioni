# Chiusure audit passaggi — 3.27.176

Sono stati applicati i rilievi confermati 1, 2, 3, 5, 6 e 9 del rapporto esaminato:

1. Il richiedente che sceglie un’auto viene processato prima della coda automatica anche dopo la rilettura dei dati.
2. Il modulo non invalida più un termine passaggi passato se resta identico a quello già salvato; il controllo server continua a rifiutare un termine passato modificato.
3. La selezione pubblica multipla non rifiuta più una capacità complessiva superiore al numero di persone. L’assegnazione server si ferma comunque al numero effettivo degli iscritti e mantiene un gruppo nella stessa auto se una singola auto può contenerlo.
5. La notifica di aggiornamento sceglie il link di viaggio di un partecipante attivo della prenotazione, non della prima riga eventualmente annullata.
6. La finestra da 12 o 24 ore dipende dalla stessa regola temporale in disponibilità, validazione e scadenza effettiva.
9. L’audit conserva lo stato precedente effettivo; il dettaglio equipaggio esclude persone non ammesse, pagamenti scaduti e proposte già scadute.

Il rilievo 4 resta governato dalla scelta documentata di non annullare automaticamente partecipazioni dopo l’evento. I rilievi 7 e 8 sono descritti nel rapporto ma non fanno parte di queste correzioni confermate: il 7 dipende dall’ordine delle mosse nella bozza client; l’8 richiede di definire il passaggio da stati di attesa/rifiuto/scadenza a una nuova proposta, comprese conferme e notifiche.


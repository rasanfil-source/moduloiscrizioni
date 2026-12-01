# 3.27.176 — Correzioni audit passaggi auto

- La richiesta pubblica di un posto su un’auto selezionata mantiene la priorità anche dopo la rilettura delle righe, prima della distribuzione automatica degli altri passaggi.
- Un evento esistente può essere salvato lasciando invariato un termine passaggi già trascorso; se il termine viene cambiato, resta richiesta una data futura e precedente all’evento.
- Una prenotazione multipla può selezionare più auto quando nessuna offre da sola posti sufficienti. Il server assegna solo le persone effettivamente iscritte; se un’auto può ospitare l’intero gruppo, resta preferita per tenere insieme la prenotazione.
- Gli aggiornamenti della partecipazione usano il collegamento di viaggio di una persona attiva.
- La finestra di risposta è coerente tra disponibilità, invio e scadenza: 24 ore, oppure 12 ore quando l’evento inizia entro tre giorni.
- Il quadro di gestione mostra solo accompagnatori e passeggeri ammessi; nasconde proposte scadute e registra nell’audit lo stato precedente reale.

Il rilascio non modifica la politica sulle cancellazioni retroattive dopo l’inizio dell’evento né i flussi delle tessere in attesa, rifiutate o scadute.


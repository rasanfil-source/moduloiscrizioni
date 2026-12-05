# 3.28.32 – Revoca confermata per gli inviti a eventi simili

Ogni invito operativo a eventi simili inviato a un contatto con consenso attivo include un collegamento personale di revoca. Il collegamento apre una pagina di conferma; la sola apertura non modifica il consenso. Dopo la conferma, il sistema elimina il contatto e i suoi collegamenti di revoca per il solo gruppo, quindi aggiorna subito il foglio contatti del gruppo. Se Workspace non è disponibile, la modifica resta registrata e viene riprovata dal normale ciclo di sincronizzazione.

Gli inviti preparati sia dall’elenco del gruppo sia dagli iscritti a un evento usano la rubrica attiva del gruppo. Una revoca esclude quindi il contatto anche dagli invii già accodati o ripetuti. Le richieste di revoca concorrenti sono serializzate per gruppo e contatto; il nuovo schema si aggiorna automaticamente senza importare consensi storici.

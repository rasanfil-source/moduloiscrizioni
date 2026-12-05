# 3.28.25 – Consenso per gli eventi simili del gruppo

Aggiornare la distribuzione Apps Script di MODULI AUTONOMO e installare il plugin WordPress 3.28.25. Dalle nuove iscrizioni, quando l’evento propone la domanda, il foglio evento mostra la scelta del referente sulla riga della prenotazione. «Sì» indica il consenso e «Non selezionato» indica che la casella è rimasta vuota. Le iscrizioni precedenti restano senza indicazione.

WordPress conserva un elenco per gruppo. Una nuova adesione aggiorna nome, recapiti, data e ultimo evento. L’email viene confrontata ignorando maiuscole e spazi esterni. In assenza di email si usa il telefono normalizzato. Se manca ogni recapito resta solo la scelta dell’iscrizione. Lasciare la casella vuota in un’altra iscrizione conserva il consenso precedente.

Il cron WordPress sincronizza i gruppi modificati con MODULI AUTONOMO, normalmente ogni cinque minuti. Il foglio nasce nel Drive dell’account che esegue il progetto. Per consentire l’accesso ad altri gestori usare la condivisione Drive. Dal portale, in **Gruppi → Configura → Contatti del gruppo per eventi simili**, si apre il foglio e si revoca la scelta selezionando il contatto nell’elenco. La revoca rimuove il contatto dall’elenco e blocca anche gli inviti già in coda, conservando la scelta storica dell’iscrizione.

Nella sezione **Messaggi**, per il tipo «Invito eventi simili», la lista dei destinatari permette di scegliere gli iscritti interessati del singolo evento oppure i contatti attivi del gruppo. La seconda scelta usa soltanto indirizzi email validi, aggiorna i contatti al momento della preparazione e mostra gli indirizzi nell’anteprima.

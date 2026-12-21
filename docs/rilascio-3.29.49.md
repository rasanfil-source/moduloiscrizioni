# Modulo Iscrizioni 3.29.49

Separate da MI_Spedizione_Email le letture della coda, delle ricevute e della ricerca per singola chiave di origine. Restano nel gestore le verifiche delle prove del portale e delle chiavi storiche degli inviti. La connessione e le query restano identiche, compreso FOR UPDATE. Nessuna modifica allo schema o agli asset.

Prove locali con MariaDB e trasporto simulato. Nove suite InnoDB superate, incluse campagne da 198 destinatari, priorità dell'email di prova, recupero dei tentativi interrotti, limite di cinque tentativi e deduplicazione. Nessuna email reale spedita.

Microbenchmark locale dei sei metodi di lettura con database simulato, 10.000 chiamate ciascuno, da 2,38 a 8,64 ms per gruppo di 10.000. La misura esclude il tempo del database e del trasporto e non confronta le due versioni.

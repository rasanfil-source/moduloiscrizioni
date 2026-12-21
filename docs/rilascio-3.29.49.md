# Modulo Iscrizioni 3.29.49

Separate da MI_Spedizione_Email le letture della coda, delle ricevute e della deduplicazione per chiave origine. La connessione e le query restano identiche, compreso FOR UPDATE. Nessuna modifica allo schema o agli asset.

Prove locali con MariaDB e trasporto simulato. Nove suite InnoDB superate, incluse campagne da 198 destinatari, priorit� dell'email di prova, recupero dei tentativi interrotti, limite di cinque tentativi e deduplicazione. Nessuna email reale spedita.

Microbenchmark locale dei sei metodi di lettura con database simulato, 10.000 chiamate ciascuno, da 2,38 a 8,64 ms per gruppo di 10.000. Il costo dei round trip SQL resta dominante e la separazione non introduce query aggiuntive.

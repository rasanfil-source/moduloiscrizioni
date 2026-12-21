# Modulo Iscrizioni 3.29.51

Rilascio unico per gli interventi previsti nelle versioni 3.29.50 e 3.29.51. Separate le letture di prenotazioni, destinatari e inviti storici e le scritture della coda. Il controllo dello stato e del numero di tentativi protegge l'acquisizione e la registrazione degli esiti dopo il recupero. Schema invariato.

Prove locali MariaDB con trasporto simulato. Verificati esclusione di un secondo processo tramite blocco su altra connessione, acquisizione duplicata, recupero, esito tardivo, inviti tra lotti, esaurimento quota, risposta persa e stato incerto. Nessuna email reale.

Confronto in 20 coppie alternate di campagne da 198 destinatari, 20 lotti per campagna. Ogni esecuzione ha registrato 198 accettazioni distinte. Mediana del completamento dopo accodamento da 557,51 ms nella 3.29.49 a 551,57 ms nella 3.29.51. Intervalli rispettivi 446–1470 ms e 460–2133 ms. La variabilità impedisce di attribuire un guadagno stabile alla modifica.

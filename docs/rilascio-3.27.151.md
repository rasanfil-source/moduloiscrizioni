# 3.27.151

Risolta la segnalazione sulle notifiche di richiesta passaggio: il test cercava una formulazione non più usata e identica per destinatari che ricevono contenuti distinti. Le notifiche applicative erano presenti e corrette; non occorre modificarne il testo.

Il controllo ora legge l’istantanea della richiesta per ciascun destinatario e verifica partenza, testo appropriato, esito in attesa, passaggio necessario, collegamento alla gestione e assenza del codice prenotazione visibile nel corpo HTML.

Include il cambio amministrativo da viaggio autonomo a conducente con posti offerti introdotto nella 3.27.150.

Verifica superata: suite completa travel.php con MariaDB, inclusi conversione amministrativa, notifiche, quote, versamenti, stati e audit. Verificati anche i collegamenti nelle notifiche, gli asset e i checksum dei pacchetti.

Installare il nuovo ZIP WordPress. Nessun aggiornamento richiesto a MODULI AUTONOMO.

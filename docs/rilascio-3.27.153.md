# 3.27.153

Nel cambio amministrativo da viaggio autonomo a conducente, data e ora di partenza sono facoltative quando sono presenti impostazioni comuni valide dell’evento. Lasciando vuoto il campo vengono ereditate e riportate nella conferma email. Il modulo mostra il valore comune utilizzato.

Se le impostazioni comuni non sono disponibili, il campo è obbligatorio e il server richiede una partenza esplicita valida. Resta il controllo che la partenza sia successiva al termine dei passaggi e, se configurato, non oltre l’inizio dell’evento.

La compilazione del campo testuale è assistita: digitando le cifre vengono inseriti automaticamente slash, spazio e due punti nel formato gg/mm/aaaa hh:mm.

Verifiche superate: suite travel.php su MariaDB, obbligatorietà condizionale del modulo, ereditarietà della partenza comune e riepilogo email, controllo della digitazione/incolla/cancellazione/cursore e verifica degli asset generati.

Installare il nuovo ZIP WordPress. Nessun aggiornamento richiesto a MODULI AUTONOMO.

# Modulo Iscrizioni 3.28.125

## Promemoria di pagamento

In Spedizione email, l’anticipo predefinito è 48 ore. Si può scegliere da 1 a 720 ore o inserire 0 per disattivare. Il controllo usa il cron WordPress delle scadenze, previsto ogni cinque minuti. L’orario effettivo dipende dall’esecuzione del cron e dalla coda.

In modalità Operativo, già dal primo controllo possono ricevere il promemoria le iscrizioni in attesa di pagamento per eventi pubblicati con scadenza nella finestra indicata. In Prova la consegna avviene solo alla casella di prova. In Anteprima non si generano promemoria automatici.

L’avviso riguarda la quota intera o la caparra necessaria a confermare il posto. Il saldo successivo alla conferma resta gestibile con i promemoria manuali. La chiave univoca distingue iscrizione, scadenza e modalità di invio. Prima della consegna vengono ricontrollati stato, recapito, scadenza e importi. Se i dati economici sono incerti il promemoria automatico viene escluso.

## Altre email

Il referente riceve l’esito della rinuncia e della scadenza anche per la proposta di un posto a due persone. La scelta di attendere insieme mantiene la posizione in lista. Resta attiva la verifica delle proposte prima dell’invio.

Il mittente del gruppo resta separato dall’indirizzo per le risposte. In mancanza di un mittente personalizzato si usa quello predefinito. In assenza di un Reply-To valido nella copia in coda, si usa la segreteria configurata. Corretti i colori dei pulsanti e delle relative celle, alcuni testi di conferma, il formato in euro e le date degli avvisi di viaggio e di prova. I test verificano il banner dell’evento nelle comunicazioni agli iscritti.

È sufficiente aggiornare WordPress se MODULI AUTONOMO è già aggiornato alla 3.28.120. Il sorgente Google conservato con questo rilascio è identico.

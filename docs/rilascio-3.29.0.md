# Modulo Iscrizioni 3.29.0

La preparazione e l'apertura del foglio rilasciano il lock MySQL dell'evento prima della richiesta di proiezione a Google. Alla risposta vengono ricontrollati identità del foglio, generazione e impronta prima di certificare la proiezione. Le celle manuali segnalate da Workspace restano da sincronizzare. Dal portale si può rileggere il riepilogo dopo uno scambio camere o una sincronizzazione dall'esito incerto.

Editor, wizard e pubblicazione da configurazione salvata controllano i codici delle opzioni. La pubblicazione da bozza verifica i posti assegnati e la lista d'attesa. Nell'editor un invio parziale conserva capienza e opzioni assenti dal modulo. La cache dei passaggi utilizzata per il foglio appartiene alla singola proiezione. Il caricamento dei passaggi prevede un timeout di 15 secondi e il salvataggio del modello email conserva l'identità storica quando i campi sono assenti.

Le verifiche locali usano due sessioni MariaDB, trasporto Workspace simulato, test della sincronizzazione Apps Script e fixture con iscritti e ricevute. La verifica riguarda i componenti dell'integrazione in ambiente di prova.

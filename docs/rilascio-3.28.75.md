# Rilascio 3.28.75

9 dicembre 2026.

- Il wizard e la modifica rapida confrontano la versione dell’evento prima di salvare. Se un altro operatore ha già modificato la scheda, il salvataggio obsoleto viene rifiutato; anche i salvataggi dall’editor WordPress aggiornano la versione.
- Se un evento ha iscrizioni, il wizard avvisa che quelle già salvate mantengono gli importi registrati. Una modifica a quote o condizioni economiche richiede conferma prima del salvataggio.
- Il controllo antiabuso e il limite per IP ed email vengono applicati prima del lock dell’evento. È stato rimosso il tempo di compilazione dichiarato dal browser, mantenendo invariato il controllo idempotente sotto lock.
- Le scadenze di pagamento, i relativi avvisi e i campi dell’email vengono renderizzati direttamente dal wizard, senza le sostituzioni fragili sul markup.

Creati gli ZIP locale e pubblico con checksum e l’esportazione del codice pubblico corrente suddivisa in otto parti.

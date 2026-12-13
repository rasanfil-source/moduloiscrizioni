# Modulo Iscrizioni 3.28.132

- In «Tutti gli eventi» la ricerca per numero di telefono riconosce le cifre anche se il numero è salvato con prefisso e separatori. Il telefono personale identifica il singolo partecipante, quello del referente può restituire più persone della stessa iscrizione. Restano applicati i permessi sugli eventi.
- Le verifiche preliminari della coda email sono separate per ogni messaggio. Un errore prima della presa in carico non provoca il rinvio globale dovuto alla riga precedente. Per gli inviti da evento, l’abbinamento e la lettura dei contatti sono nella stessa transazione. Una bozza destinata al gruppo riapre una sola scelta di destinatari.
- Il portale gestisce il caricamento di form-submit.js anche con PWA attiva, evitando la doppia inclusione.
- Se il collegamento al saldo è valido ma una lettura successiva non restituisce l’iscrizione o i partecipanti, si apre il saldo dell’evento verificato senza precompilazione. Le regole di accesso rimangono invariate.

## Precisazione sul primo partecipante

Con raccolta dei campi personali limitata a una persona, i campi obbligatori rimangono associati alla persona originaria. In caso di annullamento, il primo attivo può gestire i servizi comuni. I test del saldo e della gestione verificano entrambe le regole. Questa distinzione è stata mantenuta.

## Installazione

Aggiornare solo il plugin WordPress. MODULI AUTONOMO e i modelli delle email non richiedono modifiche. Restano attivi i controlli del banner dell’evento.

# Modulo Iscrizioni 3.29.1

Gli amministratori gestiscono i Gestori iscrizioni. Un Gestore iscrizioni può creare e aggiornare operatori con assegnazioni di gruppo o evento. Un account con altri ruoli o con poteri di amministrazione degli operatori è protetto anche quando possiede un ruolo assegnato.

Il login mantiene i limiti di cinque errori per coppia utente e IP e sessanta per IP. Dopo venti errori sullo stesso nome nella finestra di quindici minuti, il primo tentativo da una coppia senza errori rimane disponibile. Un errore da quella coppia limita i tentativi successivi.

Il portale chiede conferma per le operazioni distruttive e pubblica la configurazione della modifica rapida dopo il salvataggio dei metadati. Gli inviti allo stesso contatto vengono deduplicati tra lotti, anche nelle campagne riprese dopo l’aggiornamento. Sono inclusi i controlli su intervalli dei pagamenti, importi di rimborso, stampa, scadenze e pagine pubbliche.

Per verificare le scadenze sull’hosting, controllare nel pannello delle attività pianificate la presenza, la frequenza e l’ultimo esito del comando che esegue WP-Cron. Con WP-CLI si possono controllare gli eventi WordPress con `wp cron event list`. Il calendario applicativo e il registro delle esecuzioni dell’hosting forniscono due riscontri distinti.

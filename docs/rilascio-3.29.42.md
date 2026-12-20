# Modulo Iscrizioni 3.29.42

MI_Travel_Repository raccoglie le operazioni SQL residue dei passaggi, incluse decisioni, notifiche, viste, scadenze, transazioni e blocchi. La creazione e verifica dello schema resta in MI_Travel. Nessuna modifica allo schema o agli URL.

WordPress e MariaDB locali, HTTP esterno bloccato. 512 test Node e prove InnoDB su contesa ultimo posto, iscrizione e invio simultanei, eliminazione serializzata, rollback, revoca individuale, caparre e scadenze. Aggiunto controllo del rollback dopo errore della coda.

Due serie da 301 coppie alternate dopo riscaldamento su iscrizione sintetica con quattro persone. Transazione con tre letture, scrittura caparra e rollback. Sei comandi SQL e risultati identici. La prima scrittura WordPress a freddo richiede anche SHOW FULL COLUMNS. Mediane in ms 4,197→4,313 e 3,998→4,091. P95 5,917→5,943 e 5,810→6,178. Lieve aumento nel microbenchmark. Nessuna misura sul sito.

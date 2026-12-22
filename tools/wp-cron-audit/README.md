# Collaudo locale WP-Cron

Script di collaudo usa e getta. Non eseguire su installazioni operative. Alcuni script ripristinano l'intero database sintetico `mi_cron_test`. I file PHP verificano nome e host del database e ambiente locale; i runner Python usano esclusivamente il client MariaDB su 127.0.0.1:33553. Prima di eseguirli verificare anche la configurazione dei percorsi.

I runner sono predisposti per Windows e cercano PHP, MariaDB e il clone WordPress sotto `.tmp`. Copiarli in `.tmp/wp-cron-audit` mantenendo i nomi. Occorrono un clone WordPress locale isolato, il marcatore `.mi-cron-sandbox` nella radice WordPress, `DISABLE_WP_CRON`, ambiente `local`, il plugin candidato e la fixture sintetica di 300 iscrizioni (`fixture.sql`). Il clone di riferimento può essere impostato con `MI_TEST_PLUGIN_DIR`. Il dump è conservato soltanto nell'ambiente locale di prova e non è incluso nel repository.

Il clone deve bloccare posta e richieste HTTP tramite MU plugin. I test di integrazione usano risposte simulate, senza credenziali reali. Eseguire i processi PHP con mail e accessi esterni disabilitati. I runner che invocano il core richiedono `MI_CRON_SANDBOX=solo-dati-sintetici`. I comandi e i percorsi possono richiedere adattamento all'ambiente. La relazione documenta le prove effettivamente svolte e le limitazioni.

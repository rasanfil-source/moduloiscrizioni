# Modulo Iscrizioni 3.29.15

## Limiti pubblici e rimborsi

- Il rate limit in `MI_Rate_Window::consume()` applica le soglie esistenti su una finestra mobile: 120 richieste in 5 minuti per la consultazione del saldo e 10 in 15 minuti per la ricerca dello stato. Il contatore resta condiviso e atomico tramite `GET_LOCK`; gli altri limiti che usano `MI_Rate_Window::key()` conservano il comportamento precedente.
- Un rimborso che porta una posizione confermata sotto la caparra la riporta in attesa di pagamento. Se la vecchia scadenza è trascorsa, viene assegnata una nuova scadenza; se è ancora futura, viene conservata.
- Il comportamento già introdotto per le eccedenze nei pagamenti resta invariato.

## Verifiche

- Aggiunti test deterministici del limite mobile sui percorsi database e cache, compreso il confine temporale.
- Aggiunta una prova concorrente MariaDB/InnoDB: 12 richieste simultanee, con massimo 5 ammesse.
- Aggiunto un test di regressione per il rimborso sotto caparra e la riapertura con scadenza valida.
- CI: compatibilità PHP 7.4, test, asset e MariaDB/InnoDB.

Restano deliberatamente invariati i requisiti approvati per saldo pubblico e invio del riepilogo a un recapito scelto dal richiedente. La verifica della firma delle risposte Workspace richiede una modifica coordinata e il rilascio del progetto MODULI AUTONOMO prima che il plugin possa rifiutare risposte non firmate. L'assenza di foreign key non è modificata: la cancellazione dei dati segue il flusso applicativo e viene verificata nei test di eliminazione.

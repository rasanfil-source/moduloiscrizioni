# 3.28.36 – Correzione del parsing PHP e della concorrenza dei consensi

Ripristinata la chiusura del blocco che calcola la quota residua durante l’annullamento di un partecipante. Il file `class-mi-registration-service.php` torna valido e non interrompe più il caricamento delle verifiche PHP successive.

La rubrica dei contatti per gruppo ora legge il contatto e le corrispondenze telefoniche con `FOR UPDATE`. La riga del gruppo serializza già gli aggiornamenti; le letture bloccanti evitano che lo snapshot `REPEATABLE READ`, aperto dal controllo della revoca prima del lock, nasconda un contatto appena inserito da un’altra transazione. Iscrizioni simultanee con la stessa email aggiornano così il singolo record anziché tentare un inserimento duplicato.

Aggiunto al workflow un controllo `php -l` su tutti i file PHP prima delle altre verifiche, per individuare subito errori di sintassi.

La suite JavaScript/Node locale del rilascio precedente aveva 474 test superati, 1 saltato e nessun fallimento. Le nuove verifiche PHP e InnoDB vanno confermate sul workflow GitHub di questo rilascio.

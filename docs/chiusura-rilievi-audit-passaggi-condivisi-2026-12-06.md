# Chiusura dei rilievi confermati – messaggi sui passaggi condivisi

Riferimento: audit del 6 dicembre 2026. Le correzioni sono incluse nella versione 3.28.40.

| Rilievo | Esito |
| --- | --- |
| P2 – euristiche testuali che potevano alterare aggiornamenti attuali | Le notifiche nuove riportano `travel_update_schema_version`. La compatibilità testuale resta limitata a istantanee vecchie, prive di marcatori strutturati. |
| P4 – un riepilogo non ricostruibile annullava l’intero invio | La sola ricostruzione di una scheda viene isolata e conteggiata tra gli esclusi. Errori di database o di persistenza continuano a provocare rollback. |
| P7 – errori prima del trasporto consumavano tentativi | Il contatore viene riportato al valore precedente se la ricostruzione fallisce prima della richiesta di consegna. |
| P9 – anteprima respinta con messaggio sui saldi | Il blocco cautelativo resta; per il riepilogo conducenti il messaggio indica la variazione dei dati di viaggio. |
| P11 – avviso di rimborso basato sul prezzo previsto | Il testo dipende dai pagamenti effettivamente attribuiti alla persona. Se i movimenti sono aggregati e non attribuibili, l’email chiede una verifica senza affermare che quella persona abbia pagato. |
| P12 – conferma senza indicazione di offerte o richieste ritirate | La conferma indica se l’annullamento ritira l’offerta di posti, una proposta pendente o una richiesta di passaggio. |

P5 resta una scelta funzionale: il riepilogo è indirizzato al sottoscrittore e non automaticamente al recapito personale del conducente. P8 era parziale: gli indirizzi non validi erano già esclusi dalla lista di anteprima; l’anteprima continua intenzionalmente a non mostrare link personali utilizzabili. Gli altri rilievi dell’audit non sono stati confermati nel codice esaminato.

# Modulo Iscrizioni 3.29.46

Separate le query dell’elenco e del riepilogo in MI_Management_List_Repository. Il servizio mantiene autorizzazioni, controllo della versione e composizione dei risultati. Nessuna modifica a schema, asset o sincronizzazione.

In locale su WordPress e MariaDB, 300 partecipanti in 300 ordini. Risposte identiche alla 3.29.45 per 18 configurazioni, cinque offset (0, 30, 190, 270, 300), con e senza cache del riepilogo. Accesso anonimo negato. Il test di coerenza in CI copre entrambe le viste, cinque ordinamenti nelle due direzioni, scadenza della cache, esportazione e modifiche concorrenti simulate.

Mediane del metodo page in ms, 31 coppie alternate dopo riscaldamento. La serie iniziale da 11 coppie mostrava un aumento del 3–7% senza cache che non si è ripetuto invertendo la partenza. Con cache il cronologico era inizialmente passato da 16,56 a 14,64 ms. Nessuna variazione sistematica dimostrata.

| Caso | 3.29.45 | 3.29.46 | 3.29.45 con cache | 3.29.46 con cache |
| --- | ---: | ---: | ---: | ---: |
| Cronologico | 71,15 | 71,18 | 15,75 | 16,50 |
| Nome | 210,07 | 209,58 | 15,34 | 15,18 |
| Ordini per referente | 187,86 | 184,76 | 14,48 | 14,60 |
| Ricerca con 11 risultati | 210,75 | 211,02 | 16,11 | 16,16 |

Query invariate, 22 per il cronologico e 30 per gli altri casi, 10 con cache. Esclusi browser e rete.

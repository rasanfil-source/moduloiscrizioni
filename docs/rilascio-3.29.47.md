# Modulo Iscrizioni 3.29.47

MI_Management_Write_Repository esegue le scritture di gestione su partecipanti, prenotazioni, caparre, opzioni, camere, revisioni e richieste già elaborate. Il servizio conserva i controlli, le regole e la decisione di confermare o annullare la transazione. Schema e asset invariati.

Verifiche locali su MariaDB InnoDB. Sei suite di integrazione e 512 test superati. Contesa sull'ultimo posto, progressivi automatici concorrenti, scambio di camere piene tramite modifiche simulate del foglio, caparre, rettifiche, credito e ripetizione delle richieste. Un errore forzato nella registrazione finale della richiesta annulla la camera e la revisione. Il nuovo tentativo riesce una sola volta.

Mediane in millisecondi per operazioni sull'inventario inizialmente vuoto, escludendo il riscaldamento. Confronto alternato con la 3.29.46 in due serie con ordine iniziale invertito. Nessuna chiamata a Google o al sito.

| Operazione | 3.29.46 prima serie | 3.29.47 prima serie | 3.29.46 seconda serie | 3.29.47 seconda serie |
| --- | ---: | ---: | ---: | ---: |
| Salvataggio | 3,133 | 3,178 | 2,867 | 2,796 |
| Eliminazione | 3,270 | 3,418 | 2,939 | 2,850 |
| Ripetizione | 0,726 | 0,687 | 0,612 | 0,597 |

51 e 151 coppie rispettivamente per salvataggio ed eliminazione, 102 e 302 per le ripetizioni. I tempi riguardano il metodo applicativo su dati sintetici, esclusi rete e browser.

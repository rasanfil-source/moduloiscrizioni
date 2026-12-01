# 3.27.190 — Ripristino della modalità email

Corretto il salvataggio nella pagina WordPress «Spedizione email». Una richiesta di passaggio a Operativo respinta dalla verifica della casella di prova modificava il recapito e attivava automaticamente la modalità generale Prova. Ora la validazione precede gli aggiornamenti e, se fallisce, tutte le impostazioni precedenti vengono conservate. Il messaggio di errore indica esplicitamente la modalità rimasta attiva.

Le differenze di sole maiuscole nel recapito conservano la verifica esistente. La modalità Prova generale resta una selezione esplicita dell’amministratore.

Test con impostazioni in memoria riproducono il difetto precedente e verificano il ritorno operativo, l’accodamento reale dopo il ripristino, gli indirizzi errati e la conservazione della verifica. Passati anche i controlli sulla coda e sull’isolamento delle prove puntuali, con trasporto simulato.

Il difetto è stato riprodotto localmente. La causa dello specifico invio segnalato richiede l’esito del salvataggio e lo stato della coda sul sito. Nessun messaggio storico è stato reinviato e nessuna configurazione del sito è stata modificata durante la verifica.

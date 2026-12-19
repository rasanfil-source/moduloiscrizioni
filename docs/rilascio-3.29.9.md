# Modulo Iscrizioni 3.29.9

## Affidabilità della segreteria

- Le impostazioni di pagamento vengono rilette prima della conferma. Se il salvataggio del luogo per i contanti fallisce dopo quello dei dati bancari, il messaggio distingue i due esiti.
- La preparazione email alterna prove e campagne, riprende dopo il lavoro occupato e conserva le chiavi di deduplicazione.
- Duplicazione e proiezioni rilasciano solo i lock acquisiti in proprio. Il blocco comune delle copie protegge la scelta del titolo e la creazione della bozza.
- La preparazione del foglio rilascia il lock prima della chiamata a Google e protegge il confronto e le scritture al rientro. Se il chiamante mantiene un lock esterno, la preparazione segnala di riprovare.
- La revoca ricontrolla il token dopo l'attesa sul gruppo. Il logo QR di riserva viene validato prima dell'uso.

Nessuna modifica allo schema dei fogli, ai dati delle iscrizioni o alle regole economiche. Nessun aggiornamento dello script Google richiesto.

## Collaudo locale

Superati 490 test Node e 84 script PHP. Quattro richieste WordPress simultanee con la stessa chiave hanno restituito la stessa bozza senza ereditare il foglio. Due connessioni MariaDB hanno verificato il rilascio del lock, la conservazione di un lock esterno e la revoca con token invalidato tra lettura e blocco. Test simulati per la rotazione di lotti da 10 con campagne da 300 destinatari e per le modifiche concorrenti durante la proiezione. Nessun invio reale o intervento sui fogli di produzione.

Confronto con 3.29.8 su WordPress locale, PHP CLI, dieci coppie alternate dopo una coppia di riscaldamento. Mediane in millisecondi comprensive dell'avvio WordPress. Le query sono misurate nella vista.

| Vista | 3.29.8 | 3.29.9 | Query per versione |
|---|---:|---:|---:|
| Wizard | 967,8 | 966,0 | 15 |
| Elenco | 1111,8 | 1144,7 | 10 |
| Scheda | 1173,8 | 1141,1 | 11 |

Picco massimo allocato 52 MiB per entrambe. Il campione non dimostra un cambiamento stabile. WebKit ha restituito sei coppie di immagini identiche a 390 e 1366 px, senza scorrimento orizzontale, sui frammenti HTML delle tre viste con CSS minificato, senza tema e script del sito.

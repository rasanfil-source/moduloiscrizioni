# Modulo Iscrizioni 3.29.13

## Registro dei pagamenti e ricerca pubblica

- Un'eccedenza sul pagamento complessivo può essere registrata quando viene attribuita a una sola persona. Il registro conserva l'intero importo ricevuto e la scheda mostra la parte eccedente come credito individuale. Le caparre restano entro la rata dovuta; per pagamenti riferiti a più persone resta richiesto l'importo esatto.
- La registrazione di un pagamento mantiene il lock dell'evento necessario contro modifiche ed eliminazioni concorrenti, ma non viene respinta dal lock di un invio massivo email.
- La ricerca pubblica per cognome limita le righe lette alla stessa iniziale; la normalizzazione esatta già esistente continua a decidere i risultati.
- README e annotazioni sulla sicurezza Workspace riportano correttamente che le richieste sono firmate, mentre le risposte Apps Script non sono ancora firmate né verificate.

## Verifiche

- Eseguiti tutti i 491 test Node del repository: passati.
- Verifica degli asset generati e parsing JavaScript: 28 asset, passati.
- Aggiunte regressioni PHP per credito individuale, filtro SQL e lock durante gli invii. La macchina locale non dispone di PHP; i test PHP e quelli InnoDB vanno confermati dal flusso GitHub Actions prima di considerare conclusa la distribuzione.
- I test InnoDB richiedono MariaDB e PHP mysqli. Non è stato eseguito alcun accesso ai fogli di produzione.

## Limiti aperti

- La firma delle risposte richiede un aggiornamento coordinato e una nuova distribuzione della Web App MODULI AUTONOMO; questo rilascio non presume che l'endpoint sia già aggiornato.
- Restano le finestre fisse del rate limiting pubblico e il limite di attesa di due secondi del contatore. Le scelte già approvate per la consultazione per cognome e l'invio del riepilogo a un indirizzo scelto dall'utente restano invariate.
- Le tabelle continuano a non usare foreign key: l'integrità dei dati resta gestita dai percorsi applicativi e dalla cancellazione controllata.

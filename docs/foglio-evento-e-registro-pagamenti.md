# Foglio evento e registro pagamenti

Per riportare in WordPress le correzioni di un foglio evento operativo, usare **Sincronizza** nel portale e confermare le differenze. L'operatore deve avere i permessi di modifica. Un collegamento di consultazione continua ad aprire il foglio in lettura.

| Colonna | Effetto della modifica manuale |
|---|---|
| Nome, cognome, cellulare | Sincronizzabili per il partecipante identificato da ordine e numero tecnico. Il telefono viene validato. |
| Camera | Sincronizzabile secondo disponibilità, compatibilità e vincoli della partecipazione. |
| Email, nascita, documento, rilascio, scadenza, nazionalità, trasporto, pranzo, assicurazione e campi personalizzati | Il profilo determina le colonne visibili. WordPress accetta i campi previsti per quella prenotazione e applica le validazioni del tipo. Un campo anagrafico del partecipante e il recapito del referente hanno destinazioni distinte. |
| Progressivo visibile | Modificabile per organizzare il foglio. Il valore resta locale. |
| Totale, versato, contanti, bonifico, carta, saldo | Colonne di consultazione. Una variazione dell'importo viene respinta. Incassi e storni si registrano nei Pagamenti del portale. |
| Evento, identificativi, stato, orari di iscrizione e annullamento, richieste speciali, presenze, riepilogo opzioni, colonne option_* e travel_* | Il confronto del foglio esclude queste colonne dalle modifiche inviabili. Una riga aggiunta, eliminata o duplicata genera un'anomalia. |

### Verifica della sincronizzazione

Su MariaDB locale la sincronizzazione del nome ha prodotto una ricevuta con il valore normalizzato e la revisione salvata. Lo stesso valore è stato riletto nel riepilogo usato dal portale. Ripetuti sia l'identificativo originale sia una richiesta nuova con lo stesso valore. Dopo sei tentativi di modifica delle colonne economiche è stata verificata l'identità di tutte le righe del registro prima e dopo le prove. Il replay di una ricevuta precedente conserva una successiva correzione del database. Sono passati anche i test degli scambi di camera e dei conflitti. Le 18 verifiche Apps Script sul confronto e sulle ricevute sono state eseguite localmente. La verifica riguarda i componenti del flusso e il database sintetico, con verifica delle altre colonne per ispezione delle regole. Il foglio Google in esercizio non è stato modificato.

### Registro pagamenti

L'azione di salvataggio del portale richiama MI_Payment_Ledger::save. Il registro applica transazione, controlli sull'importo, collegamento allo storno e idempotenza prima dell'inserimento in mi_payments. La cancellazione di un evento tratta i movimenti come dati dipendenti dell'evento. È distinta dalla registrazione di uno storno.

Otto letture dello storico individuale ordinate per ID utilizzano ora MI_Payment_History::for_registration. Restano ai chiamanti il controllo degli errori e il confine transazionale. Le letture con blocco, quelle aggregate e quelle ordinate per data mantengono le rispettive query. La modifica conserva SQL e numero di interrogazioni per ciascuna chiamata.

Verificati 269 test Node del plugin e quattro suite InnoDB su concorrenza del registro, attribuzione individuale, ricerca e ricevute del foglio.


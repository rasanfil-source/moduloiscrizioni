# Verifica dell’audit del 10 dicembre 2026

Confronto con i sorgenti locali del plugin, comprese le modifiche della 3.28.96. La numerazione riprende il testo ricevuto. Le osservazioni sul funzionamento reale di dispositivi e servizi esterni richiedono prove distinte.

## Creazione e modifica dell’evento

| Voce | Esito |
|---|---|
| 1. Errore al passo sbagliato | Parzialmente confermata. Il wizard conserva campi e passo al submit e può ripristinarli dopo un errore. Torna però al passo salvato, spesso il riepilogo, senza identificare il campo respinto. Esiste già un’anteprima server dei problemi di pagamento. Conviene associare ogni errore al campo e portare lì il focus. |
| 2. Campi obbligatori nei pannelli chiusi | Il gestore di `invalid` apre già il pannello e seleziona il passo. Utile una prova da tastiera sui browser supportati prima di cambiare il codice. |
| 3. Domande a scelta | Confermata. La normalizzazione scarta le domande con meno di due opzioni e il salvataggio può riuscire. È una perdita di configurazione. Il controllo deve precedere la scrittura della bozza. |
| 4. Scadenze a quota zero | Distinguere la modalità gratuita esplicita, già gestita, da un evento configurato come pagante con tutte le quote a zero. Il secondo caso richiede una prova completa di compilazione. |
| 5, 6, 10. Struttura dei passi | Riordinare le date e dividere il passo economico sono scelte di usabilità. Il rimando al pullman dovrebbe comparire solo quando la configurazione lo consente. |
| 7. Riepilogo | Confermata in parte. Mostra modalità di calcolo e termini di caparra e saldo, ma legge date tecniche e omette luogo, importo esatto della quota o della caparra e metodi accettati. |
| 8. Uscita e modello precedente | Il ripristino dopo un errore di invio non protegge in generale l’abbandono prima del salvataggio. Dare precedenza al caso di chi cambia modello dopo avere compilato più passi. |
| 9. Calendario desktop | Il controllo nativo ha effettivamente posizione fissa nell’angolo della finestra. Il punto in cui si apre il calendario dipende dal browser. |
| 11. Iscrizioni dopo l’inizio | Una chiusura tardiva può essere intenzionale, soprattutto per eventi di più giorni. Un avviso all’organizzatore è preferibile a un divieto generale. |
| 12. Messaggi via URL | Confermata. Il testo visualizzato è ripulito ma può comunicare un successo che non è avvenuto. È un problema di attendibilità del messaggio. La scrittura dell’evento richiede comunque i controlli previsti. |
| 13. Accessibilità date | I campi hanno etichette e controlli di validità. Migliorare l’associazione con le istruzioni sul formato e con gli errori. La presenza di un placeholder, da sola, non dimostra l’accessibilità. |

Tra le voci minori è confermata la differenza tra quattro domande mostrate e venti gestite. Il salvataggio conserva quelle esistenti che non erano nel form, ma la segreteria non può modificarle da lì. La conferma economica dell’organizzatore è effettiva: il server confronta la configurazione precedente con quella candidata. Il caricamento di un evento inaccessibile può ricadere nella vista di creazione, mentre il salvataggio effettua controlli separati. La preferenza di attesa rapida può azzerarsi se il relativo campo non viene inviato.

Restano da riprodurre le differenze sul giorno corrente con fusi diversi, la rimozione dell’ultima tratta, il doppio invio della creazione e il ripristino dei pulsanti dopo Indietro. Il nome di una variabile e le etichette tecniche meritano manutenzione con priorità inferiore.

## Iscrizione pubblica

| Voce | Esito |
|---|---|
| 1 e 5. Abusi e limiti | Esistono controlli per evento, rete e recapito. Alcuni errori successivi alla validazione del referente consumano un tentativo. Il percorso dell’operatore autorizzato è distinto. Il numero di posti occupabili citato nell’audit è una stima teorica, non un risultato osservato. Valutare i rifiuti legittimi e le anomalie sulle iscrizioni gratuite prima di scegliere nuove soglie o introdurre attrito per tutti. |
| 2 e 3. Codice e redirect | Superate. Il riferimento testuale è aggiunto per ogni esito con codice. La schermata attende il comando «Termina», anche per lista d’attesa e passaggi. |
| 4. Prezzi cambiati | Risolta nella 3.28.96 locale. Il server rifiuta il riepilogo superato prima della creazione. Il nuovo invio deve contenere le condizioni aggiornate. |
| 6. Errore di rete | Parzialmente confermata. Compare già «Stiamo salvando l’iscrizione…». Un errore di trasporto può ancora mostrare il testo inglese del browser e il POST non ha un timeout esplicito. Un nuovo tentativo deve mantenere la stessa chiave, perché il server potrebbe aver completato il primo. |
| 7. Riepilogo economico | L’assenza di un selettore storico non dimostra che manchi il riepilogo. La funzione attiva costruisce le righe nel passo di conferma. |
| 8. Perdita di tutti i dati | Superata come affermazione generale. Esiste una bozza per evento e scheda, salvata anche uscendo dalla pagina. Il recupero dipende dalla disponibilità della memoria di sessione. |
| 9. Errori partecipante | Fondata per alcuni rifiuti lato server. Indicare numero del partecipante e campo ridurrebbe il lavoro necessario per correggere un’iscrizione familiare. |
| 10. Privacy ed email | Il consenso marketing è facoltativo. Attivare la funzione rende comunque obbligatoria l’email del referente su client e server. L’informativa incompleta può bloccare la creazione. Conviene verificare la configurazione prima di aprire il modulo. Il testo per minori richiede una decisione sul ruolo del dichiarante. |
| 11. Referente e primo partecipante | Il caso del genitore che iscrive un figlio merita un percorso esplicito. La raccolta dei campi extra per una sola persona è configurabile. |
| 12. Fine evento e tipologie esaurite | Migliorie informative da verificare sulle diverse viste pubbliche. L’omissione di una tipologia esaurita non dimostra un errore nei contatori. |
| 13. Lista d’attesa | I test verificano il controllo di capienza sotto lock, il consenso esplicito per l’attesa e la risposta quando il posto è stato preso da altri. Per la richiesta piccola che entra mentre una grande attende serve una regola esplicita di precedenza e una prova con quell’ordine di arrivo. |
| 14. Caparra | La caparra fissa è limitata alla quota individuale. La suite verifica anche il termine personale con caparra scoperta, il passaggio al termine del saldo e l’assenza della data a residuo zero. |
| 15. Conteggi nascosti | Confermata la distinzione tra visibilità in pagina e dati restituiti dall’API. Se «nascondi conteggi» deve valere anche sui dati pubblici, restituire solo ciò che serve a verificare la selezione. |
| 16. Accessibilità e mobile | Il modulo usa già errori associati ai campi e `aria-invalid`. Contrasto dei colori scelti dall’organizzatore, focus, ordine di lettura e spazio occupato dalla barra richiedono verifiche visive, in particolare a 360 × 640. |

Il limite cumulativo di venti partecipanti è già controllato nel browser. Lo stato finale esiste. Rimane la differenza fra byte e caratteri per alcuni nomi e per le richieste particolari. La lettura pubblica può rigenerare una revisione mancante o contrassegnata per la ripubblicazione. Il ramo normale legge la revisione già pronta. Non è stato eseguito un test di carico sul sito operativo.

## Ordine di intervento suggerito

1. Prevenire la perdita silenziosa delle domande e ricondurre gli errori del wizard al campo corretto.
2. Completare il riepilogo dell’organizzatore con luogo, importi, rate, metodi e date leggibili.
3. Gestire l’esito incerto dopo una disconnessione e distinguere gli errori dei singoli partecipanti.
4. Verificare su browser e dispositivi reali navigazione, calendario, focus e contrasto. Decidere separatamente la politica per conteggi pubblici, marketing e precedenza in lista.

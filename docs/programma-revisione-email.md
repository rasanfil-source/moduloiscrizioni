# Programma di revisione delle email

14 dicembre 2026 · Base verificata 3.28.133 · [Interventi realizzati e prove del rilascio 3.28.134](rilascio-3.28.134.md)

Il primo audit è indicato con A, la revisione del 14 dicembre con B. I riferimenti ai sorgenti riguardano [gli include del plugin](../wordpress-plugin/modulo-iscrizioni/includes/). Le verifiche coprono il codice e i due ZIP locali. Restano da eseguire le prove su WordPress, sul canale di consegna e nei client di posta.

## 1. Correttezza dei messaggi e affidabilità delle iscrizioni

| Intervento | Decisione e prova di accettazione |
|---|---|
| Scadenze (B1) | Generare la frase completa in base alla disponibilità della data. «Può versare la caparra entro il 12 maggio» oppure «Per concordare la scadenza, può contattare la segreteria». Mantenere il significato del segnaposto esistente per i modelli salvati. Verificare anche caparra e saldo con una sola data disponibile, compreso il ricalcolo in coda. |
| Contanti (A2, B6) | Condividere luogo e orari fra gruppo, evento, editor, conferma, promemoria e saldo pubblico. Prevedere orari configurabili con precedenza all’evento. Preservare i luoghi che già includono orari, senza aggiungere fasce fisse. Provare solo contanti, metodi misti e informazioni mancanti. |
| Bonifico (A3, B4) | Applicare la regola comune descritta sotto a conferma, modelli, promemoria, pagina stato e saldo pubblico. Nessuna istruzione di bonifico se il metodo è disattivato o nulla è dovuto. |
| Carta e gratuità (A4, A6) | Collegare la presenza del blocco carta al metodo attivo e a un URL valido, indipendentemente dal nome del fornitore. Verificare HTML e testo personalizzati senza link. Per gli eventi gratuiti eliminare i riferimenti economici anche dall’anteprima in casella. |
| Modelli (A14, B2) | Rendere esplicita la scelta standard o personalizzato. Nello standard mostrare oggetto, anteprima in casella e chiusura effettivi come valori automatici. Conservare le personalizzazioni salvate quando si cambia modalità. Riprodurre il salvataggio senza modifiche e verificare la riapertura di eventi esistenti in editor e wizard. |
| Anteprima e prova (A9, A13, B10) | Usare lo stesso generatore dell’invio con dati dimostrativi e azioni non operative. Mostrare il saluto una volta, risolvere i segnaposto e distinguere i dati di esempio. Nella prova in coda mettere l’avviso prima dei blocchi, anche in testo semplice. Nella prova delle impostazioni distinguere «Email di prova» da «Evento dimostrativo» e rimuovere l’aggancio PHPMailer superfluo per quel percorso. |
| Passaggi (A1, A11) | Passare i dati dell’auto ai blocchi della conferma standard. Elencare una volta i partecipanti, conservare un solo accesso alla scheda di viaggio e le singole azioni di annullamento. Verificare anche il modello personalizzato. Per passaggi proposti e accettati distinguere esplicitamente chi riceve il messaggio da chi viaggia, incluse le istruzioni sui mezzi propri. |
| Inviti (A10) | Applicare gli stessi criteri a conteggio e accodamento, verificando di nuovo il consenso al momento dell’invio. Mostrare indirizzi distinti ed esclusioni. Provare iscrizioni storiche senza contatto di gruppo, indirizzi condivisi e revoche dopo l’anteprima. |
| Banner (B5) | Preparare l’immagine al cambio della sorgente o in un processo separato. Durante la registrazione usare una copia pronta o il PNG locale. Verificare a cache vuota che tra apertura e conferma della transazione non avvengano download o ridimensionamenti, anche per la notifica interna. |

### Regola proposta per la causale

Determinare il tipo dall’importo che si chiede effettivamente di versare. Usare codici distinti delle prenotazioni interessate in ordine stabile, seguiti da «Caparra», «Saldo», «Quota» o «Caparra e saldo». Esempio per due prenotazioni con importi misti, `MON-2763 MON-2764 - Caparra e saldo`. La presenza di un saldo futuro non rende mista la sola caparra odierna.

Usare separatori semplici e un massimo prudenziale di 140 caratteri. Aggiungere il titolo abbreviato solo se resta spazio. Se i soli riferimenti superano il limite, proporre causali separate con importi per prenotazione, verificando che la somma coincida con il dovuto. Non troncare i codici. Prima di mostrare codici nel saldo pubblico verificare quali riferimenti sono già visibili e quali abilitano altre azioni. Escludere token e collegamenti personali dalla causale.

Riferimenti EPC per la [causale non strutturata](https://www.europeanpaymentscouncil.eu/sites/default/files/kb/file/2025-09/EPC125-05%202025%20SCT%20Rulebook%20version%201.1.pdf#page=139) e i [caratteri aggiuntivi](https://www.europeanpaymentscouncil.eu/document-library/guidance-documents/sepa-requirements-extended-character-set-unicode-subset-best?documents_id=332).

## 2. Testi e informazioni operative

- **Voce e identità (A5, B3, B8).** Lei cordiale e pulsanti all’infinito per gli iscritti, Tu nelle notifiche interne. «Buongiorno Anna,» oppure «Buongiorno,» se manca il nome. Dopo la virgola può seguire la minuscola. «Un saluto,» con firma configurata del gruppo o della segreteria. Usare «Abbiamo registrato la sua iscrizione all’evento “…”». Date italiane indipendenti dalla lingua del sito, fuso dell’evento o del sito secondo il dato di origine, importi come 50,00 €. Distinguere prenotazione complessiva e partecipazione individuale.
- **Oggetti e anteprime (A7, A12).** Includere il titolo dell’evento anche per pubblicazione e attesa di passaggio. Indicare il pagamento richiesto solo quando condiziona effettivamente la conferma. Usare importo e scadenza aggiornati oppure luogo e ora del viaggio. Evitare di estrarre l’anteprima eliminando testo fino alla prima virgola. Provare apostrofi, entità HTML, saluti con punto e corpi su più righe.
- **Ricevute e modifiche (B7).** Distinguere incasso, rimborso e storno. Per tipi sconosciuti produrre una descrizione neutra e una segnalazione tecnica. Omettere il metodo se ignoto. Esplicitare il netto quando ci sono rimborsi. Per i servizi usare «aggiunto» e «rimosso» nei casi 0/1 e indicare entrambe le quantità negli altri casi.
- **Promemoria e annullamenti (A8).** Inserire nome e codice quando disponibili, data, luogo e ritrovo nella pre-partenza. Dare priorità all’azione richiesta dal messaggio. Evitare il pulsante saldo nelle informative prive di richieste economiche. Indicare come contattare la segreteria senza promettere rimborsi, ricontatti o nuove iscrizioni.
- **Lista d’attesa e viaggi.** Distinguere proposta, accettazione, rinuncia, scadenza e passaggio dalla lista all’iscrizione. Esporre cosa è cambiato, termine effettivo e azioni disponibili. Non annunciare la riassegnazione di un posto se non è avvenuta.
- **Notifiche interne.** Aggiungere codice e stato operativo al riepilogo. Chiarire il motivo della notifica di pubblicazione. Mantenere i recapiti e i dettagli personali nel portale salvo necessità documentata per il ruolo.

## 3. Grafica e verifiche finali

1. Portare il riepilogo essenziale e il codice vicino all’inizio della conferma, con importo, termine e azione ben visibili. Usare tabelle leggibili anche per ricevute, modifiche e saldo. Consentire a IBAN e causale di andare a capo senza alterare il valore copiato.
2. Adottare un titolo semantico e una scala controllata di 24, 18, 17, 16 e 14–15 px per titolo, sezioni, corpo, pulsanti e note. Includere i blocchi della conferma negli stili incorporati e adeguare il test tipografico.
3. Usare un’azione primaria quando esiste una priorità reale. Conservare ben visibili le scelte equivalenti per persona. Separare gli annullamenti dalle altre azioni. Uniformare i pulsanti con celle di tabella, colore del gruppo quando previsto e contrasto verificato. Impostare esplicitamente i colori di testo, sfondo e link nell’intestazione.
4. Conservare le proporzioni di banner e logo. Evitare ritagli automatici delle locandine con testo. Verificare a 320 e 360 px, con immagini disattivate e in modalità scura. Valutare il riempimento invisibile dell’anteprima e la dichiarazione della modalità scura solo dopo prove sui client.
5. Confrontare HTML e testo semplice, anteprima, prova e contenuto finale dopo l’aggiornamento della coda. Aggiornare i test di pubblicazione, passaggi e tipografia. Distinguere le prove in browser da quelle in Gmail web e app, Apple Mail, Outlook classico e Outlook.com.

## Riscontri e limiti

- **B2.** Il ramo che adatta l’oggetto può servire ai modelli personalizzati. Nello standard il valore viene sovrascritto. Verificare entrambi prima di eliminare codice.
- **B5 e B9.** Il PNG predefinito è escluso dall’ottimizzazione e presente in entrambe le varianti ZIP 3.28.133, 25.447 byte ciascuna. Resta da controllare la raggiungibilità HTTPS sull’installazione effettiva. Il rischio di attesa interessa le immagini personalizzate.
- **Saldo pubblico.** Il percorso esaminato applica una soglia per IP di 120 richieste in cinque minuti. Non è emerso un limite specifico per indirizzo in quel percorso. Verificare eventuali controlli a valle prima di valutare una soglia antiabuso. Restano valide le [scelte sul saldo pubblico](decisione-saldo-pubblico-2026-11-09.md) e la [verifica telefonica facoltativa](decisione-verifica-telefono-saldo-2026-11-13.md).
- **QR e codici a barre.** La coda disabilita l’identificativo. Nessuna riattivazione prevista.

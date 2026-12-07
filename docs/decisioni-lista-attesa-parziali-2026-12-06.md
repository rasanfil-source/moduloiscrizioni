# Decisioni su proposte parziali, lista d’attesa e auto — 6 dicembre 2026

Questa nota registra le decisioni funzionali concordate per le proposte parziali nelle liste d’attesa degli eventi e dei passaggi in auto. Sono state introdotte nel rilascio 3.28.50 e completate nella 3.28.51.

## Prenotazioni per un evento

- Se una prenotazione multipla non può essere accolta interamente, il sistema può proporre la disponibilità a una persona per volta tra i componenti collocabili.
- Se la persona rifiuta o non risponde entro la scadenza, la prenotazione non viene cancellata e non deve essere reinserita manualmente. Il sistema passa al componente successivo della stessa prenotazione.
- Il rifiuto di una proposta parziale deve essere esplicito e deve spiegare che si resta in lista. Il mancato riscontro entro il termine vale come rifiuto della sola proposta corrente, non come rinuncia alla lista.
- Non si passa a prenotazioni altrui prima di aver considerato i componenti della prenotazione corrente per i posti disponibili in quel momento. Dopo averli considerati tutti, i posti liberi possono essere proposti **ad altri in lista d’attesa**.
- La parte della prenotazione che resta senza posto mantiene la propria priorità e resta in coda per una disponibilità sufficiente ad accoglierla. L’assegnazione parziale accettata riguarda soltanto le persone che hanno ottenuto e accettato il posto.
- Il sistema deve ricordare quali componenti sono già stati proposti nella tornata di disponibilità corrente: non deve ripetere subito la stessa proposta alla stessa persona mentre sta passando agli altri componenti. Una nuova disponibilità può avviare una nuova tornata secondo l’ordine della coda.

### Testo guida per la proposta parziale

> Al momento possiamo offrirti [N] dei [T] posti richiesti. Puoi accettare questa proposta oppure rifiutarla e restare in lista in attesa di una disponibilità sufficiente per le persone ancora in attesa della prenotazione. Se rifiuti o non rispondi entro la scadenza, la richiesta non viene cancellata: l’offerta passerà, una persona alla volta, agli altri componenti della stessa prenotazione. Dopo averli considerati tutti, i posti liberi potranno essere proposti ad altri in lista d’attesa. Le persone della tua prenotazione ancora in attesa conserveranno la priorità per una disponibilità sufficiente.

Il testo completo di riferimento è in `proposta-un-posto-per-due.md`; è reso dinamico e non assume che la prenotazione sia composta sempre da due persone.

## Promemoria e chiusura della lista evento

- Otto ore prima dell’inizio previsto, inviare a chi è ancora in lista un aggiornamento che spieghi che non si sono liberati i posti richiesti e che, salvo cambiamenti dell’ultimo momento, è improbabile che si liberino in tempo.
- Il promemoria non chiude la posizione: le persone restano in lista fino all’inizio e possono ancora ricevere un’offerta se si libera capienza.
- All’inizio dell’evento, chiudere automaticamente le posizioni rimaste in lista e avvisare le persone interessate.
- Il promemoria e la chiusura devono essere idempotenti. Se l’evento viene spostato, il calcolo deve seguire la data e l’ora correnti dell’evento.

### Testo guida per il promemoria a otto ore

> Ci dispiace, ma al momento non si sono liberati abbastanza posti per la tua prenotazione. Mancano circa otto ore all’inizio dell’evento: salvo cambiamenti dell’ultimo momento, è improbabile che si liberi in tempo una disponibilità sufficiente. La tua posizione resta attiva fino all’inizio; se si liberano posti compatibili, potremmo ancora contattarti.

### Testo guida per la chiusura all’inizio dell’evento

> L’evento è iniziato e non si è liberata una disponibilità sufficiente per la tua prenotazione. Abbiamo quindi chiuso la posizione in lista d’attesa. Ci dispiace di non averti potuto accogliere questa volta.

## Richieste di passaggio in auto

- Il rifiuto o la scadenza di una proposta non cancellano la richiesta di passaggio e non richiedono un nuovo inserimento manuale in lista.
- L’offerta passa al componente successivo della stessa prenotazione. La collocazione può avvenire su auto diverse quando nessuna singola auto ha posti sufficienti per tutti.
- Dopo aver considerato i componenti della prenotazione per i posti disponibili, i posti possono essere proposti ad altri richiedenti in lista. La richiesta della prenotazione iniziale resta disponibile per successivi posti compatibili.
- Anche qui il sistema deve tenere traccia dei componenti già contattati per la disponibilità corrente, così un rifiuto o un timeout non causano un ciclo di offerte ripetute alla stessa persona.

## Formula da usare nelle comunicazioni

Usare «i posti liberi potranno essere proposti **ad altri in lista d’attesa**»; evitare «alla prenotazione successiva», che non chiarisce che si passa agli altri richiedenti dopo aver esaurito i componenti della prenotazione corrente.

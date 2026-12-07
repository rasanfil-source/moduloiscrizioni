# Regole della lista d’attesa

Le iscrizioni in coda mantengono l’ordine originale. Quando si libera capienza o viene pubblicato un aumento, il sistema esamina le richieste nell’ordine della coda e propone i posti a chi è compatibile con la capienza generale e con i limiti delle tipologie.

## Regole implementate nella versione 3.28.51 — decisioni del 6 dicembre 2026

Se una prenotazione non può essere accolta tutta insieme, la proposta parziale viene presentata a una persona per volta. Il rifiuto o la mancata risposta entro la scadenza non cancella la prenotazione e non richiede una nuova iscrizione: il sistema passa al componente successivo della stessa prenotazione.

Dopo aver considerato tutti i componenti per la disponibilità corrente, i posti liberi possono essere proposti **ad altri in lista d’attesa**. La prenotazione originaria resta in coda per una disponibilità sufficiente ad accogliere le persone che vi sono ancora in attesa. Il testo rivolto all’utente deve dire esplicitamente che i posti saranno proposti ad altri, evitando la formula ambigua «alla prenotazione successiva».

Lo stesso principio vale per le richieste di passaggio in auto: rifiuto o timeout lasciano la persona in lista e l’offerta passa al componente successivo della prenotazione. Le persone della stessa prenotazione possono essere collocate in auto diverse quando non è disponibile un’unica auto con capienza sufficiente. Esauriti i tentativi sui componenti della prenotazione, i posti possono essere proposti ad altri richiedenti; la richiesta iniziale resta in coda e può essere considerata di nuovo se si libera una nuova disponibilità compatibile.

Otto ore prima dell’inizio previsto dell’evento, chi è ancora in lista riceve un aggiornamento: al momento non si sono liberati i posti richiesti e, salvo cambiamenti dell’ultimo momento, è improbabile che si liberino in tempo. L’avviso non chiude la posizione. All’inizio dell’evento le posizioni ancora in lista vengono chiuse automaticamente e gli interessati vengono avvisati.

Ogni proposta scade al primo tra il termine configurato, la scadenza comune dei pagamenti e l’inizio dell’evento. Dopo l’inizio non vengono create nuove proposte né accettate quelle scadute.

## Comportamento precedente

Le versioni precedenti consentivano proposte parziali solo a una prenotazione di due persone che non avesse chiesto di restare insieme; se il gruppo non entrava, lo saltavano per quella disponibilità. Il rifiuto o la scadenza di una proposta potevano togliere l’intera richiesta dalla coda. Queste regole sono state sostituite da quelle sopra.

# Rilascio 3.28.50

7 dicembre 2026.

- Per una prenotazione multipla, le disponibilità parziali sono proposte una persona alla volta nell’ordine della prenotazione. Rifiuto e mancata risposta conservano la richiesta in lista; dopo aver considerato i componenti compatibili, i posti possono essere proposti ad altri in attesa. Una nuova disponibilità avvia una nuova tornata. Chi accetta viene separato dalla prenotazione residua, che mantiene la priorità per posti sufficienti.
- La stessa regola sequenziale si applica ai passaggi in auto: rifiuto o timeout mantiene la richiesta in coda, si passa al successivo componente e i posti possono poi essere offerti ad altri. Una nuova auto, un posto aggiunto o un posto assegnato che si libera rende nuovamente valutabili le richieste in attesa. Le persone della prenotazione possono essere assegnate ad auto distinte.
- Otto ore prima dell’evento viene inviato un aggiornamento realistico; all’inizio dell’evento le posizioni d’attesa residue vengono chiuse automaticamente e ne viene accodata la comunicazione. La chiusura è idempotente e considera l’orario corrente dell’evento, anche dopo un rinvio.
- Il ricalcolo dei contatori distingue il singolo posto parziale riservato dal resto della prenotazione. L’aggiornamento dello schema verifica la presenza delle colonne necessarie prima di dichiararsi completato.

La versione è incrementata perché i pacchetti 3.28.48 e 3.28.49 erano già stati confezionati e restano invariati.

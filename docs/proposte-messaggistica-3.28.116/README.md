# Proposte di correzione della messaggistica · 3.28.116

**Per la valutazione della parrocchia, 11 dicembre 2026.** Le prime due proposte correggono una richiesta economica ambigua e un invito ormai inutilizzabile. Ogni file contiene una proposta indipendente e il relativo test. La proposta 04 aggiunge un nuovo messaggio al referente e può essere valutata separatamente dalle altre sei. [Rapporto di verifica della 3.28.116](../verifica-messaggistica-3.28.116.md)

## 01 · Caparra parzialmente versata

**Caso da valutare.** Anna ha versato 20 € su una caparra di 60 €. Il totale provvisorio della prenotazione è 140 €. Oggi la ricevuta indica 120 € da versare seguiti dalla scadenza. La proposta conserva l’importo del movimento e indica la parte della caparra ancora dovuta. La data è esplicitamente riferita alla caparra.

Con saldo in definizione, il testo proposto contiene queste tre frasi:

> Per completare la caparra restano da versare 40,00 €.  
> Il saldo successivo è ancora da definire.  
> La scadenza per completare la caparra è il 15/05/2027, 14:00.

Se il totale è definitivo, la seconda frase diventa «Il saldo successivo è di 80,00 €.» Per i dati storici senza indicazione esplicita sul saldo, la ricevuta indica la caparra mancante e omette l’importo successivo. La frase «Caparra incassata. Saldo ancora da versare.» continua ad apparire quando la caparra è interamente coperta e il saldo è in definizione.

**Regressione eseguita.** Il test fallisce sulla 3.28.116 originale e passa sulla proposta in HTML e testo semplice per saldo provvisorio, definitivo e storico. La stessa prova esegue anche le verifiche esistenti di caparra coperta e residuo definitivo zero. [Patch e test della caparra](01-caparra.patch)

## 02 · Offerta di posto in coda oltre la scadenza

**Comportamento proposto.** Al prelievo dalla coda il gestore legge il collegamento già incluso nell’email, verifica che appartenga alla prenotazione e usa lo stesso controllo del percorso pubblico per token, stato e termini. Questo vale anche per le offerte già accodate dalla 3.28.116. Un’offerta superata passa a `SUPERSEDED`. In caso di errore di lettura l’email resta in attesa di un nuovo tentativo. Un messaggio senza un collegamento verificabile viene scartato.

**Regressione eseguita.** A evento futuro, la 3.28.116 passa l’offerta scaduta al trasporto simulato e registra `SENT`. La proposta la scarta prima del trasporto. Nove scenari verificano anche l’invio singolo di un’offerta valida, un’offerta accettata, un token sostituito, la scadenza comune, un collegamento di altra prenotazione, un errore temporaneo, un evento iniziato e un evento annullato. Il controllo riguarda il momento della preparazione dell’invio. Una proposta valida può comunque scadere durante la consegna o prima che il destinatario apra l’email. [Patch e test delle offerte](02-offerta.patch)

## Altre cinque decisioni

| Proposta | Comportamento proposto | Regressione e risultato |
|---|---|---|
| **03 · Causa della scadenza** | Nel riepilogo pubblico e nel dettaglio amministrativo, l’ultima transizione registrata verso lo stato scaduto distingue «Offerta di posto scaduta» da «Scaduta per mancato pagamento». In assenza di una causa documentata compare «Scaduta». L’elenco amministrativo usa la forma breve «Scaduta» per evitare una lettura aggiuntiva per riga. | Provate le due cause e l’assenza di cronologia sul metodo introdotto. La prova passa sulla proposta. Resta aperto il controllo visivo della pagina pubblica e del dettaglio WordPress. [Patch e test](03-causa-scadenza.patch) |
| **04 · Conferma della chiusura dell’offerta, facoltativa** | Per un’offerta ordinaria, alla rinuncia il referente riceve «Rinuncia al posto registrata»; alla scadenza automatica riceve «Offerta di posto scaduta». Entrambi gli avvisi indicano evento, codice prenotazione, liberazione dei posti e assenza di azioni successive. L’accodamento avviene nella transazione di chiusura. Un errore di scrittura fa fallire la transazione; senza email valida la chiusura può proseguire. Le offerte parziali per due persone conservano il loro percorso specifico. | Provati destinatario, oggetto, HTML, testo, indirizzo mancante ed errore di accodamento. La prova del nuovo metodo passa. L’introduzione di una comunicazione automatica dopo la scadenza richiede una scelta della parrocchia. [Patch e test](04-esito-offerta-facoltativo.patch) |
| **05 · Banner su telefono** | Il contenitore HTML mantiene il limite di 600 px e distribuisce le colonne entro la larghezza disponibile. | Con immagini bloccate, il banner originale occupa 626 px a 375 px. Con la proposta, sette anteprime rientrano a 375 e 800 px, compresi i collegamenti testuali. Verifica eseguita con Edge headless. [Patch e test browser](05-banner.patch) |
| **06 · Doppio avviso di pagamento scaduto** | Se referente e ufficio usano la stessa casella, parte un solo avviso con il ruolo del referente. Con due recapiti validi distinti partono entrambi gli avvisi. Con referente senza email valida resta l’avviso all’ufficio. | Il test riproduce le due righe originarie anche con indirizzi che differiscono solo per maiuscole. Tutti e tre gli scenari passano sulla proposta. [Patch e test](06-recapiti-scadenza.patch) |
| **07 · Test dell’annullamento** | Il test controlla la destinazione effettiva dei collegamenti e il loro ordine nei due formati. Nell’HTML legge gli attributi degli elementi cliccabili. Mantiene i controlli su nomi, separazione dei link personali e destinazione dimostrativa. Questa proposta modifica esclusivamente il test. | Il test originale fallisce sui testi dei pulsanti. Quello proposto passa sullo stesso comportamento del plugin, sia per il messaggio dimostrativo sia per il messaggio operativo con due persone. [Patch del test](07-test-annullamento.patch) |

## Base, prove e limiti

- Base verificata: ZIP locale 3.28.116, SHA-256 `412c7bf64f54423581d2422fa9569673e8a13bbaaa5129ca4aaacc0e281a9429`. I test esistenti provengono dal repository. I percorsi delle patch sono relativi alla radice del progetto.
- Verificata l’applicabilità di ogni patch da sola sulla base, poi di tutte e sette insieme su una copia estratta. Eseguiti i sei test PHP mirati anche sulla copia ricostruita dalle patch finali. I casi 03 e 04 esercitano metodi nuovi: sulla base originale quei metodi sono assenti.
- Dieci test esistenti hanno superato le verifiche di conferme, registro pagamenti, scadenze personali, lista d’attesa, coda, messaggi familiari e ripresa dell’annullamento evento. La suite passaggi su MariaDB locale ha superato anche i casi dell’equipaggio già assegnato e del collegamento precedente conservato in assenza di email valida.
- Dati sintetici, database locale e trasporto simulato. Nessun invio esterno. Restano da verificare la consegna tramite un ambiente di prova di MODULI AUTONOMO e la resa in Gmail, Outlook e Apple Mail. Non è stato prodotto un pacchetto da installare.


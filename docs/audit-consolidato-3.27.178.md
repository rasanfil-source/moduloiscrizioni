# Audit consolidato — 3.27.178

## Rilievo 7 — capienza nella bozza

Lo spostamento tra due auto piene ora è selezionato con un rilascio diretto sulla tessera trasferibile da scambiare. Entrambi i movimenti entrano nella stessa bozza e vengono salvati insieme. Per sequenze con più di due passaggi è disponibile il parcheggio temporaneo nella sezione «Si organizzano diversamente»; finché una tessera è parcheggiata, la bozza non si può confermare. Nessuna posizione intermedia viene scritta o notificata. Il server convalida la capienza dell'assetto conclusivo nella stessa transazione.

## Rilievo 8 — persone con proposta rifiutata o scaduta

Le iscrizioni ancora attive in stato `DECLINED` o `EXPIRED` compaiono come tessere trasferibili nel quadro. Il server accetta una nuova proposta solo per un partecipante ammesso, non scaduto, senza auto collegata e con un recapito email valido; controlla la capienza e l'auto di destinazione. Al comando di conferma aggiorna lo stato a `OFFERED`, registra l'audit e accoda gli avvisi al partecipante e ai conducenti. Il partecipante deve accettare la proposta. Nessun aggiornamento o invio avviene durante la bozza.

## Etichette capienza

La riga dell'auto mostra la capienza totale e la sua composizione, per esempio `5 posti · 2 prenot. + 3 assegn.`. La dicitura per le proposte in attesa appare solo quando il conteggio è maggiore di zero; il badge dei posti liberi continua a mostrare la capienza residua.

Non sono stati eseguiti test automatici o un collaudo WordPress di produzione in questo rilascio.

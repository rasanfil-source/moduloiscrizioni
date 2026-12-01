# 3.27.178 — Scambi equipaggi e nuove proposte

- La riga sintetica di ogni auto mostra la capienza totale prevista e come si compone: per esempio `5 posti · 2 prenot. + 3 assegn.`. Le proposte in attesa sono riportate solo quando presenti; i posti liberi restano indicati dalla tessera dedicata.
- Lo scambio fra due auto piene può essere composto trascinando una tessera direttamente su quella del passeggero da scambiare. L'interfaccia lo presenta come una singola operazione e il server valida insieme l'assetto finale.
- Per sequenze più complesse, una tessera può essere parcheggiata temporaneamente nell'area grigia «Si organizzano diversamente». È solo una bozza locale: non modifica il database e non invia email. La conferma resta disattivata finché il parcheggio non è vuoto; Annulla ripristina la disposizione iniziale.
- Le tessere dei passeggeri con proposta rifiutata o scaduta restano visibili e possono essere trascinate verso un'auto. Salva registra una nuova proposta, da accettare o rifiutare dal partecipante, e invia le comunicazioni previste al partecipante e ai conducenti. Il server richiede anche un recapito email valido.
- Capienza, permessi, partenza, versione dei dati, concorrenza, idempotenza e notifiche sono nuovamente controllati lato server nel salvataggio atomico.

La rigenerazione degli asset minificati è inclusa nel pacchetto. Il collaudo con WordPress, MySQL, posta reale e dispositivi fisici resta da eseguire; i test automatici non sono stati eseguiti in questo rilascio.

# 3.27.177 — Scambi equipaggi e nuove proposte

- La riga sintetica di ogni auto mostra le persone a bordo, il gruppo di prenotazione e i passeggeri assegnati. Le proposte in attesa sono conteggiate solo quando presenti; i posti liberi restano indicati dalla tessera dedicata.
- Lo scambio fra due auto piene può essere composto trascinando una tessera direttamente su quella del passeggero da scambiare. L'interfaccia lo presenta come una singola operazione e il server valida insieme l'assetto finale.
- Per sequenze più complesse, una tessera può essere parcheggiata temporaneamente nell'area grigia «Si organizzano diversamente». È solo una bozza locale: non modifica il database e non invia email. La conferma resta disattivata finché il parcheggio non è vuoto; Annulla ripristina la disposizione iniziale.
- Le tessere dei passeggeri con proposta rifiutata o scaduta restano visibili e possono essere trascinate verso un'auto. Salva registra una nuova proposta, da accettare o rifiutare dal partecipante, e invia le comunicazioni previste al partecipante e ai conducenti.
- Capienza, permessi, partenza, versione dei dati, concorrenza, idempotenza e notifiche sono nuovamente controllati lato server nel salvataggio atomico.

La rigenerazione degli asset minificati è inclusa nel pacchetto. Il collaudo con WordPress, MySQL, posta reale e dispositivi fisici resta da eseguire; i test automatici non sono stati eseguiti in questo rilascio.

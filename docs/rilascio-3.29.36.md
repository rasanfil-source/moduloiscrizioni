# Modulo Iscrizioni 3.29.36

Portale: osservatori limitati ai nodi inseriti per gestione, presenze e QR. Sincronizzazione push differita per lo stesso operatore con conferma recente e valida, al massimo 12 ore. Nuova verifica per cambio operatore, chiavi o sottoscrizione, scadenza e invalidazione lato server dopo 404/410. Senza memoria locale o impronta disponibile si mantiene la POST. Nessun endpoint in chiaro nella conferma locale.

Prove locali: 509 test superati e asset rigenerati. Push simulato con passaggi A→B→A, chiavi, revisione, scadenza, errore e riattivazione. WebKit senza rete, frammenti degli osservatori con inizializzatori simulati su 300 sezioni, 200 inserimenti irrilevanti e tre controlli riconosciuti, sei campioni per variante dopo riscaldamento. Selezioni globali dopo avvio da 603 a 1. Mediana del blocco di inserimenti da 10 a 6,5 ms a 390 px e da 6 a 3,5 ms a 1440 px. Non misura il caricamento complessivo né la consegna reale delle notifiche.

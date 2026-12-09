# Rilascio 3.28.80

9 dicembre 2026.

- Rimosso dal plugin e dalla configurazione di esempio il collegamento operativo predefinito per i pagamenti con carta; i link validi restano quelli configurati dall’organizzazione.
- Corretto il fixture di integrazione lista d’attesa, assegnando persone distinte alle prenotazioni di occupazione e attesa, così da non attivare correttamente il controllo anti-duplicato.
- Allineate le asserzioni di struttura Node alle correzioni dell’audit: riepilogo economico pubblico, modalità PRICE_ONLY, campi email condizionali, etichette correnti e date del wizard.
- Il controllo di sanitizzazione esamina i sorgenti correnti e lascia intatti gli export versionati storici, che non vanno rigenerati o alterati.

Creati gli ZIP locale e pubblico con checksum e l’esportazione del codice pubblico corrente suddivisa in otto parti.

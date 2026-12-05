# 3.28.33 – Consenso eventi simili: revoca, concorrenza e permessi

La rubrica attiva resta nel database WordPress, con un contatto per gruppo identificato dall’email normalizzata o, soltanto quando manca, dal cellulare. I recapiti non validi non vengono salvati; numeri condivisi ambigui non uniscono persone diverse. Il foglio di gruppo è una proiezione protetta, riparabile dopo interruzioni e sincronizzata a blocchi; gruppi eliminati o cestinati vengono ripuliti. Un foglio nel cestino viene rigenerato. Se Drive non consente di distinguere un ID inesistente da un problema di accesso, la sincronizzazione resta in attesa e conserva l’ID: i dati autorevoli restano nel database e non viene creato un duplicato.

La coda ricontrolla il consenso attivo fino all’avvio dell’invio e serializza invio e revoca per contatto. Una revoca completata rende superati gli inviti ancora in attesa; gli errori temporanei di lettura lasciano invece la spedizione in attesa. Le selezioni future deduplicano le email e i gruppi espongono conteggi coerenti degli esclusi.

Gli amministratori e i Gestori iscrizioni possono consultare e gestire le rubriche. Il Gestore gruppo può vedere e revocare i consensi dei soli gruppi assegnati; il Gestore evento non riceve accesso generalizzato alla rubrica. Email del referente obbligatoria e identificativo del consenso sono verificati anche nel backend quando l’evento pone la domanda; l’adesione rimane facoltativa.

La proiezione del foglio evento conserva la scelta storica soltanto sulle iscrizioni attive e la etichetta come scelta raccolta all’iscrizione. La revoca aggiorna la rubrica di gruppo senza riscrivere il registro storico dell’evento.

La pipeline aggiunge test di concorrenza InnoDB, deduplicazione, identità ambigue, recupero dei fogli, permessi, anteprima e sincronizzazione. Gli esiti runtime sono quelli registrati nel flusso GitHub Actions di questo rilascio.

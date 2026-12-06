# 3.28.39 – Ripristino idempotente del foglio contatti di gruppo

Dal portale, l’amministratore, il Gestore iscrizioni o il Gestore del gruppo assegnato possono ricreare la proiezione dei contatti partendo dal database se il foglio è stato eliminato o non è più accessibile. L’operazione è protetta da nonce e ambito del gruppo; un token persistente consente retry sicuri. Il worker riusa il foglio associato all’operazione o quello di gruppo già recuperato, evitando duplicati anche dopo interruzioni o richieste sovrapposte.

La rubrica resta autorevole in MySQL: la proiezione viene riscritta, protetta e sincronizzata prima di aggiornare lo stato locale. La migrazione aggiunge i token di ripristino senza modificare i consensi esistenti.

Il rilascio chiude il percorso di ripristino dei fogli di gruppo rimasto incompleto negli audit. Restano intenzionali la consultazione pubblica del saldo secondo la decisione registrata e la permanenza dei consensi di gruppo attivi fino alla revoca esplicita o all’eliminazione del gruppo; i rilievi non riproducibili o non verificabili sono elencati separatamente nel registro di chiusura.

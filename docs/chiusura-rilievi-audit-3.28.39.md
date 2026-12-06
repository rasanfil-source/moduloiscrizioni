# Chiusura rilievi audit – 3.28.39

Il registro raggruppa i rilievi ripetuti tra gli audit ricevuti e indica il percorso di verifica. Le correzioni già presenti nelle versioni 3.28.35–3.28.38 restano parte del rilascio 3.28.39; il cambiamento funzionale di questa versione è il ripristino idempotente del foglio contatti del gruppo.

| Area degli audit | Esito implementativo | Copertura di verifica |
| --- | --- | --- |
| Consenso a eventi simili, deduplicazione per gruppo, revoca, soppressione, identità email/cellulare, coda durevole, accessi e destinatari | Corretto in 3.28.35 e successive; il contatto attivo resta unico per gruppo e la revoca blocca gli inviti non spediti | `group-contacts-innodb.php`, `email-recipients-audit.php`, test di consenso e `group-contacts-sheet.test.mjs`; job CI `economic-innodb` |
| Foglio contatti del gruppo cestinato, mancante o accessibile solo dopo ripristino | Il cestino era già recuperato; 3.28.39 aggiunge il comando esplicito per file mancanti/inaccessibili, con token persistente e retry idempotente | `group-contacts-sheet.test.mjs`: file mancante, errore a metà, retry, richieste ripetute; percorso portale limitato al gestore autorizzato del gruppo |
| Trasferimenti condivisi, messaggi al conducente, aggiornamento del riepilogo, cancellazione e destinatari | Corretto nei rilasci di audit 3.28.35–3.28.37 | `travel-driver-*.php`, `travel.php`, `travel-availability-audit.php`; job CI `tests` |
| Lista d’attesa, offerte parziali e priorità dei posti | Corretto in 3.28.35, 3.28.37 e 3.28.38; il caso `UPDATE` senza variazione non fallisce più | `waitlist-fast.php`, `portal-waitlist-cancellation.php`, `tools/test-waitlist-choice-browser.cjs`; job CI `tests` |
| Gruppi, eventi, gestori/operatori, accesso al portale, pubblicazione e cancellazione | Corretto nei rilasci di audit 3.28.35–3.28.37 | test `management-*`, `event-*`, `audit-management-innodb.php`, `audit-publication-regressions.php`; job CI `economic-innodb` |
| Modulo pubblico, validazioni, REST, quantità/prezzi, rate limiting, URL e payload | Corretto nei rilasci di audit 3.28.35–3.28.37 | test di registrazione/pubblicazione e `workspace-command-envelope.php`; job CI `tests` e `economic-innodb` |
| Pagamenti, partecipanti, riepiloghi economici e proiezioni | Corretto nei rilasci di audit 3.28.35–3.28.38, mantenendo le scelte esplicite sul saldo pubblico | test `payment-*`, `economic-*`, `registration-*`, `audit-registration-regressions.php`; job CI `economic-innodb` |
| Sanitizzazione, transazioni, InnoDB, schema, cron e retry delle code | Coperto dai controlli di rilascio e dai test regressivi; il workflow verifica PHP prima dei test | job CI `sanitization`, `tests`, `economic-innodb` |

## Rilievi non trattati come difetti confermati

- La consultazione del saldo per cognome e l’invio al recapito scelto dal richiedente restano requisiti intenzionali, come da `docs/decisione-saldo-pubblico-2026-11-09.md`.
- La conservazione dei consensi attivi per gruppo non è legata alla cancellazione del singolo evento: un contatto può aver aderito tramite più eventi. I rapporti di audit non hanno dimostrato una regola di retention ulteriore; non viene inventata una scadenza che potrebbe cancellare consensi ancora validi. La revoca esplicita rimuove il contatto attivo.
- Gli scenari dichiarati dagli audit come non eseguiti o non verificabili in WordPress/Google in produzione restano limiti di copertura, non vengono conteggiati come difetti riprodotti. La CI verifica l’implementazione con fixture e database di prova.

## Esito del rilascio

La suite locale deve terminare senza errori; l’host locale può non avere PHP/InnoDB, quindi in quel caso il verdetto PHP è demandato al workflow GitHub. Il rilascio è considerato chiuso solo dopo esito positivo dei job `tests`, `sanitization` ed `economic-innodb` sul commit taggato.

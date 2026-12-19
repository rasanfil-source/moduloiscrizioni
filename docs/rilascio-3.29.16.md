# Modulo Iscrizioni 3.29.16

## Risposte Workspace autenticate

- MODULI AUTONOMO restituisce una busta con HMAC-SHA-256, hash del contenuto e associazione a timestamp, nonce e azione della richiesta.
- WordPress verifica firma, freschezza, integrità e corrispondenza della richiesta prima di usare la risposta; dopo la prima risposta firmata salva l'attivazione permanente del rifiuto delle risposte non firmate.
- La transizione è compatibile con la Web App precedente: le risposte non firmate sono accettate soltanto fino alla prima risposta firmata. Il nuovo progetto Apps Script deve essere distribuito in **MODULI AUTONOMO** affinché la protezione diventi effettiva.
- Il controllo `tools/verifica-deployment-workspace.php` ora richiede schema 1.14.2, progetto autonomo e firma di risposta valida.

## Contatori sotto richieste concorrenti

- I lock dei contatori di rate limit per consultazione pubblica, iscrizioni e disponibilità viaggio attendono fino a cinque secondi prima di restituire un errore temporaneo.
- Soglie, durata e forma della finestra non cambiano. Il limite è ancora esplicito: una contesa più lunga di cinque secondi può ancora produrre una risposta occupata.
- Nessun lock delle operazioni lunghe è stato esteso.

## Verifiche

- Test Node.js per firma e correlazione delle risposte Apps Script, inclusi esiti occupati e rifiuti non autenticati.
- Test PHP di regressione per l'autenticazione e il preflight; eseguiti nella CI, poiché PHP CLI non è installato nell'ambiente locale.
- Test MariaDB/InnoDB concorrente dei contatori: 12 richieste con massimo cinque ammesse e una richiesta che attende oltre 2,5 secondi per poi completare entro il limite di cinque secondi.
- Compatibilità PHP 7.4, test completi, verifica asset e prova economic-innodb in GitHub Actions.

## Aggiornamento MODULI AUTONOMO

Prima o insieme al plugin, generare `dist/Codice-Workspace-Progetto-3.29.16.gs` con `node tools/prepara-codice-workspace.mjs`, caricare quel sorgente nel progetto **MODULI AUTONOMO**, aggiornare la Web App e verificare il deployment con `tools/verifica-deployment-workspace.php`. MODULI e DB_MODULI non fanno parte di questo aggiornamento.

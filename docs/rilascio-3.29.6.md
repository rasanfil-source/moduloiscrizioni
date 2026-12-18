# Modulo Iscrizioni 3.29.6

Estrae da `MI_Portal` il ciclo di proiezione degli eventi in Google Workspace: accodamento, pianificazione, tentativi e retry, preparazione dei dati e risoluzione del gestore passano a `MI_Event_Workspace_Sync`. I metodi statici del portale restano facciate compatibili per i chiamanti esistenti.

La richiesta del payload continua a essere preparata sotto il lock evento e la chiamata HTTP a Google avviene dopo il rilascio del lock. Restano invariati chiavi e metadati persistiti, token di accodamento, backoff, controlli di generazione e fingerprint, validazione del foglio restituito e sincronizzazione dei dati esistenti.

Verificare la suite di regressione del portale, i casi PHP su configurazioni salvate e fogli evento, la CI con MariaDB/InnoDB e la compatibilità PHP 7.4.

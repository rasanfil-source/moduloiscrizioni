# Analisi dei bug — 26 ottobre 2026

**Aggiornamento:** le tre anomalie descritte sotto sono state corrette nel rilascio 3.26.263. La verifica completa ora passa, con 71 script PHP; dettagli in [note 3.26.263](rilascio-3.26.263.md). Il resto del documento conserva i risultati dell'analisi precedente alla correzione.

Analisi dei sorgenti locali del plugin **3.26.262** e dei flussi Google destinati a **MODULI AUTONOMO**. Le modifiche locali preesistenti sono state conservate. Nessuna modifica ai sorgenti del plugin, ai pacchetti ZIP o ai sistemi remoti.

Sono state riprodotte tre anomalie usando le classi PHP effettive e adattatori locali con dati sintetici. Le prove non costituiscono un collaudo del sito distribuito: non sono stati usati un database WordPress reale, un browser collegato alla produzione o i servizi Google.

## 1. P1 — La sospensione non blocca la gestione degli operatori nelle sessioni già aperte

**Riferimento:** `wordpress-plugin/modulo-iscrizioni/includes/class-mi-portal.php`, righe 710–712; sospensione salvata alla riga 751. Lo stesso controllo incompleto compare nella gestione gruppi, righe 978–995.

**Condizione:** un Gestore iscrizioni ha una sessione aperta e un nonce valido per la gestione degli operatori; successivamente viene sospeso senza cambiare la password.

**Comportamento:** `handle_operator_action()` controlla login, capacità e nonce, ma non `MI_Access::is_suspended()`. La sospensione salva solo `_mi_access_suspended`; il percorso non revoca le sessioni. Il controllo della sospensione presente in `render()` nasconde la pagina, ma `handle_actions()` viene eseguito prima del rendering.

**Riproduzione:** con sospensione attiva, `MI_Access::can_access_event(42)` restituisce `false`, mentre una richiesta `create_operator` con lo stesso account raggiunge `wp_insert_user()` per creare un nuovo Gestore iscrizioni. Nella prova la scrittura è intercettata: nessun account viene effettivamente creato.

**Impatto:** la sospensione può essere aggirata tramite un nuovo account, oppure continuando a gestire altri operatori da una sessione ancora valida.

**Correzione suggerita:** bloccare gli operatori sospesi sul server prima delle azioni gestionali riservate, includendo operatori e gruppi. Revocare le sessioni al momento della sospensione costituisce una protezione aggiuntiva. Mantenere distinti i percorsi pubblici autorizzati tramite token.

## 2. P2 — L'incasso per una persona proroga anche la scadenza delle persone che non hanno pagato

**Riferimento:** `wordpress-plugin/modulo-iscrizioni/includes/class-mi-payment-ledger.php`, righe 167–170; calcolo della proroga in `class-mi-registration-service.php`, righe 35–39.

**Condizione:** prenotazione con due persone, quota di 100 € e caparra di 30 € a persona; termine di pagamento tra un'ora; finestra per le rettifiche di 48 ore. Si registra la caparra di una sola persona.

**Comportamento:** la prenotazione resta correttamente `PENDING_PAYMENT`, ma `save()` chiama sempre `reopened_payment_deadline()` quando il nuovo stato non è `CONFIRMED`. Questo applica la finestra di rettifica anche a un normale incasso, benché il dovuto non sia cambiato e la posizione fosse già in attesa.

**Riproduzione:** il pagamento viene salvato e `expires_at` passa da un'ora a 48 ore nel futuro: **47 ore di proroga**, estese anche alla persona che non ha versato nulla.

**Impatto:** ritardo della decadenza dei partecipanti non coperti e della liberazione dei posti. Il pagamento di una persona cambia il termine applicato agli altri membri della prenotazione.

**Correzione suggerita:** conservare la scadenza corrente per gli incassi che lasciano una prenotazione già pendente in `PENDING_PAYMENT`; applicare la finestra di riapertura quando si riapre effettivamente una posizione o ricorrono le condizioni previste per una rettifica. La suite del registro pagamenti usa una sostituzione del servizio delle scadenze e non verifica questo comportamento integrato.

## 3. P2 — Il rapporto presenze unisce persone diverse con un telefono condiviso

**Riferimento:** `wordpress-plugin/modulo-iscrizioni/includes/class-mi-attendance-report.php`, righe 59–64.

**Condizione:** Anna Esempio e Luca Esempio indicano lo stesso cellulare familiare; Anna è presente all'evento A e Luca all'evento B. Non esistono collegamenti di identità confermati dall'operatore.

**Comportamento:** `aggregate()` unisce automaticamente tutti i partecipanti con lo stesso numero normalizzato, prima di elaborare gli eventuali collegamenti espliciti. Non verifica se le persone sono distinte.

**Riproduzione:** richiedendo almeno due eventi frequentati, il rapporto produce un unico elemento con entrambi i nomi e due eventi. Nessuna delle due persone, singolarmente, ha frequentato due eventi.

**Impatto:** conteggi individuali e inclusione nel rapporto possono essere errati per famiglie o persone che condividono un recapito. Il comportamento contrasta con `UX-CONTRACT.md`, che richiede il controllo dell'identità e precisa che i contatti familiari condivisi non bastano.

**Correzione suggerita:** usare il telefono per proporre una corrispondenza e applicare l'unione solo con un'identità verificata. I test attuali verificano intenzionalmente l'unione per cellulare: occorre riallinearli alla regola del contratto operativo e aggiungere il caso di persone diverse con recapito condiviso.

## Verifiche e limiti

- **409/409** test Node del progetto superati.
- **7/7** controlli aggiuntivi sulla cache degli asset generati superati.
- Generazione degli asset verificata con `build.cjs --check`, senza ricostruirli.
- Sintassi di tutti i file PHP del plugin e controllo di sanitizzazione superati.
- Eseguiti separatamente tutti i **70** test PHP elencati in `tools/verify.ps1`: **65 superati, 5 falliti**.
- Tre riproduzioni mirate delle anomalie sopra descritte: tutte confermate. Nessun invio email, accesso a Google o scrittura sul sito.
- Non eseguite le suite aggiuntive che richiedono il database InnoDB locale né prove nel browser. La revisione non garantisce l'assenza di altri bug.

I cinque test PHP falliti vanno distinti dalle tre anomalie funzionali:

| Test | Evidenza del fallimento |
| --- | --- |
| `accommodation-deadline.php` | L'adattatore `DeadlineAuditDatabase` non implementa `get_var()`, ora richiesto dal servizio delle scadenze. |
| `none-service-pricing.php` | Stessa mancanza nell'adattatore `AuditDatabase`. |
| `public-balance-audit-regressions.php` | Il caso `economic_increase_reopens_payment` si aspetta una nuova scadenza dopo aver esplicitamente rimosso la fonte della scadenza; attesa incompatibile con il contratto corrente. |
| `admin-economics.php` | Il test si aspetta zero per importi non validi, mentre il parser restituisce `null` per distinguerli dallo zero valido. |
| `assets.php` | Nel runtime PHP locale `is_readable()` restituisce `false` per gli asset minificati; il test si aspetta gli URL minificati. Gli stessi asset sono stati letti e verificati correttamente da Node. Questo esito locale non dimostra un guasto sul server distribuito. |

`tools/verify.ps1` si arresta al primo test PHP fallito, quindi il controllo completo attualmente non termina con successo.

## Ripetizione delle prove locali

Il file `.tmp/audit-2026-10-26-repro.php` carica i sorgenti effettivi e riproduce i tre problemi. Tutti i servizi esterni e le scritture sono sostituiti con adattatori locali; il percorso di creazione dell'operatore viene interrotto prima di qualsiasi scrittura reale.

```powershell
pwsh.exe -NoLogo -NoProfile -Command "& ./.tmp/php-runtime/php.exe -n -d extension_dir=.tmp/php-runtime/ext -d extension=mbstring .tmp/audit-2026-10-26-repro.php"
```

Il risultato è conservato in `.tmp/audit-2026-10-26-repro.jsonl`. I risultati dei test PHP sono in `.tmp/audit-2026-10-26-php.json`; il log della verifica generale è in `.tmp/audit-2026-10-26-verify.log`. Sono file temporanei locali, non inclusi nei pacchetti di distribuzione.

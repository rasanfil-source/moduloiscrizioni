# Istruzioni permanenti del progetto

## Unico progetto Google operativo

- Il progetto operativo è MODULI AUTONOMO. MODULI e DB_MODULI sono dismessi e conservati soltanto come archivio di rollback.
- Non proporre aggiornamenti, codici o pacchetti per MODULI o DB_MODULI e non rimetterli in discussione nei normali rilasci. Un eventuale ripristino richiede una richiesta esplicita dell'utente.
- Consegnare esclusivamente i sorgenti destinati a MODULI AUTONOMO; non fornire varianti generali/storiche che generino ambiguità.
- Non chiedere di aggiungere Segreteria.html a MODULI AUTONOMO: le vecchie schermate non fanno parte del flusso operativo attuale. L'uso diretto dei fogli evento resta supportato.

## Comandi Windows

Usare sempre PowerShell 7 (`pwsh.exe`), mai `powershell.exe`. Eseguire i comandi PowerShell nella forma `pwsh.exe -NoLogo -NoProfile -Command "<comando>"`.

## Saldo pubblico — scelta esplicita del 9 novembre 2026

- E accettato per scelta che chiunque, digitando un cognome nella pagina pubblica di verifica del saldo, possa consultare quanto deve pagare la persona individuata, senza autenticazione o verifica del recapito.
- E accettato esplicitamente anche l'invio del riepilogo a un indirizzo email valido scelto dal richiedente nella pagina, anche diverso da quello registrato nella prenotazione, senza verifica OTP del recapito.
- Per il momento mantenere entrambi i comportamenti. Non introdurre login, OTP, collegamenti personali obbligatori o vincoli al solo recapito registrato come correzione automatica degli audit. Una modifica di questa scelta richiede una successiva indicazione dell'utente.
- La consultazione per cognome e l'invio al recapito scelto sono requisiti intenzionali accettati, non difetti da correggere d'ufficio. La decisione non impedisce le correzioni delle altre segnalazioni valide degli audit, successivamente autorizzate dall'utente.
- Decisione e ambito: `docs/decisione-saldo-pubblico-2026-11-09.md`.
- Successiva scelta esplicita: l'organizzatore può attivare per l'intero evento la verifica delle ultime quattro cifre del telefono prima di accedere al saldo. È facoltativa e inizialmente disattivata; mostra il numero tranne le quattro cifre finali. Dopo cinque errori impone una pausa di cinque minuti, senza contatori o annunci dei tentativi disponibili. Caricare il relativo codice solo nella pagina saldo degli eventi che la attivano. Non modifica la libertà del recapito email scelto. Riferimento: `docs/decisione-verifica-telefono-saldo-2026-11-13.md`.

## Collegamenti inviati — scelta dell'11 novembre 2026

- I collegamenti di consultazione inviati devono aprire i contenuti senza richiedere autenticazione al destinatario.
- Per i fogli evento mantenere la lettura mediante "chiunque abbia il link può visualizzare". Questa modalità soddisfa il requisito funzionale dell'utente.
- Le operazioni di modifica continuano a seguire i permessi applicativi e Drive previsti.

## Registro tecnico email — scelta del 10 novembre 2026

- Le ricevute degli invii accettati possono essere eliminate 90 giorni dopo la conclusione dell'evento; se la conclusione non è indicata, vale la data di inizio.
- Usare le date correnti dell'evento, così un rinvio sposta anche la scadenza. Per prudenza un invio successivo all'evento conserva comunque almeno 90 giorni dall'accettazione.
- Conservare gli esiti incerti SENDING e le ricevute per cui evento o data non sono determinabili. Non cancellare la casella email, la coda autorevole o i riepiloghi WordPress applicando questa regola al registro tecnico Google.
- Riferimento: `docs/decisione-conservazione-email-2026-11-10.md`.

## Versioni e ZIP — richiesta esplicita dell'utente

- Ogni variazione del plugin da distribuire, anche minima o correttiva, richiede SEMPRE un nuovo numero di versione e un nuovo nome ZIP. Non riutilizzare un numero già assegnato a un pacchetto generato o consegnato.
- Non sovrascrivere, ricostruire con contenuto diverso o sostituire uno ZIP mantenendone il numero. I numeri non vanno risparmiati: incrementare la versione per ogni nuova variazione.
- Prima del confezionamento verificare versione del plugin, archivi già presenti e note di rilascio; usare un numero successivo al massimo già assegnato. Allineare intestazione Version, MI_VERSION, nome ZIP e note del nuovo rilascio.
- Le varianti locale e pubblica dello stesso rilascio possono condividere la versione, distinguendosi con il suffisso `-pubblico`. Per entrambe, non alterare archivi già generati.
- Questa regola è permanente: applicarla senza chiedere all'utente di ripeterla o riconfermarla.
- Il pacchetto 3.26.226 gia consegnato non va modificato o rigenerato. La successiva richiesta del 9 novembre 2026 autorizza l'eliminazione delle vecchie distribuzioni, compresa questa, mantenendo gli ultimi cinque rilasci.

## Conservazione delle distribuzioni — 9 novembre 2026

- Conservare gli ultimi cinque rilasci nelle distribuzioni locali e nel materiale di rilascio del repository. In aggiunta, mantenere come copie di sicurezza la 3.28.55 e la 3.28.56, su richiesta dell'8 dicembre 2026: servono per tornare alla situazione precedente se la valutazione delle modifiche recenti non è soddisfacente.
- Per le copie di sicurezza 3.28.55 e 3.28.56 conservare entrambe le varianti ZIP, i checksum e le relative note/script di rilascio anche quando escono dalla finestra degli ultimi cinque. Non eliminarle, sovrascriverle o ricrearle con contenuto diverso finché l'utente non ne richiede esplicitamente la rimozione.
- Eliminare i vecchi pacchetti, le esportazioni versionate, i checksum e gli helper/note relativi ai rilasci precedenti, salvo le copie di sicurezza indicate sopra. Non rigenerare o alterare gli archivi conservati; i numeri eliminati restano gia assegnati e non possono essere riutilizzati.
- La pulizia non cambia i sorgenti operativi e non richiede una nuova versione del plugin. Conservare documentazione operativa, test e decisioni funzionali.
- La cancellazione dei file dall'albero corrente e delle release GitHub non riscrive automaticamente la cronologia dei commit. Un'eventuale riscrittura va definita separatamente.
- Riferimento: `docs/distribuzioni-conservate.md`.

## Efficienza dello sviluppo e dei collaudi

- Utilizzare prioritariamente gli strumenti di verifica già presenti nel repository.
- Evitare di ricostruire ambienti di collaudo già disponibili e riutilizzabili.
- Durante lo sviluppo eseguire localmente i test direttamente interessati dalle modifiche.
- Demandare a GitHub Actions le verifiche complete, i collaudi multiprocesso, Redis, MariaDB e la compatibilità tra versioni PHP.
- Automatizzare le prove ripetitive mediante script deterministici.
- Acquisire inizialmente risultati sintetici e approfondire i log dettagliati in presenza di anomalie.
- Evitare interrogazioni eccessivamente frequenti sullo stato delle CI.
- Riutilizzare le relazioni tecniche precedenti, verificandone la corrispondenza con il codice corrente.
- Evitare la duplicazione di strumenti e ambienti temporanei.
- Preservare sempre il livello di affidabilità dei controlli, indipendentemente dalle esigenze di risparmio delle risorse.

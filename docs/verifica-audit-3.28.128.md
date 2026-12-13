# Verifica dell’audit sulla 3.28.128

12 dicembre 2026. Analisi dei sorgenti locali. I riferimenti PHP indicano i file in `wordpress-plugin/modulo-iscrizioni/includes`, con il prefisso `class-mi-` sottinteso. I file JavaScript sono in `assets`. Nessuna modifica al plugin, a Google o ai dati operativi.

## Priorità consigliate

1. **Pubblicazione dall’editor classico** — Confermato il disallineamento. In `admin.php:1050–1136` il ramo con nonce controlla solo parte delle condizioni. In `event-post-type.php:371–417,581–584` alcuni errori arrivano dopo il cambio di stato. Il rifiuto blocca la revisione, senza riportare il post in bozza. Sono controllati formato, futuro e ordine delle rate, ma manca il confronto completo con apertura e inizio previsto in `registration-service.php:356–401`. In `spedizione-email.php:60–74` la transizione predispone la notifica. Non è provato che un messaggio parta sempre o che il modulo accetti iscrizioni. Eseguire i controlli senza effetti collaterali prima della transizione e verificare sia prima pubblicazione sia aggiornamento.
2. **Caparre e passaggi** — Confermata l’incoerenza in attesa, condizionale il blocco all’uscita. `travel.php:1433–1465` azzera la quota iniziale, poi la ricalcola sui soli attivi. `payment-people.php:126–164` somma le caparre memorizzate anche per chi è annullato. Con quota 100 € e caparra 30 €, il calcolo PHP restituisce `ready=false` e copertura indeterminata con iniziale zero. Rimettendo 30 € risulta coerente e semplicemente non pagata. Con 35 € torna indeterminata. Il controllo a riga 1454 può quindi interrompere l’operazione se rimane una differenza. Provare l’intera transizione con una persona annullata. Conservare separatamente il dovuto storico e quello esigibile.
3. **Da incassare** — Tre problemi distinti in `portal-payments.php:49–53,138–152,166–207`. Con una persona attiva, una annullata, dati incerti e versato zero, la prova PHP di `economic_actions` restituisce zero azioni. Rendendo entrambe attive torna «Importo da verificare». La ricerca conserva un’eccezione per gli eventi archiviati. La data proviene dalla prima scadenza o dalla scadenza dell’iscrizione. Per il saldo occorrono i dati della rata successiva, come in `payment-deadline.php:11–30`. Manca anche il controllo su saldo da definire previsto a righe 6–8. Distinguere le posizioni da verificare dagli importi realmente esigibili, tenendo visibili le caparre ancora dovute.
4. **Intestazione HTML delle email** — Confermato in `modello-email.php:1490–1503,1548–1554`. La doppia apertura è presente nelle tre varianti di conferma provate. Ciascuna ha un tag `tr` e un tag `td` aperti in eccesso. La resa in Outlook non è stata misurata. Lasciare la riga esterna al solo `email_document`, preservare il banner evento e verificare separatamente avvisi interni, immagini personalizzate e PNG di riserva.

## Altri rilievi

| Rilievo | Verifica e limiti |
|---|---|
| Accompagnatore | `travel.php:1727–1737,1749–1778,1828`. Nei due rami indicati la scrittura finale può ripristinare il vecchio collegamento. Richiede un valore precedente non nullo e accesso alla conversione. Da provare tramite gestione. |
| Scadenze dopo errore | `portal.php:2851–2853`, `portal.js:148–180,855,936–939,992–1017`. I display privi di nome restano fuori dalla bozza. La sincronizzazione può sovrascrivere i valori ripristinati con dati vuoti o precedenti. |
| Filtro evento | `portal.php:1866`, `portal.js:1698–1705`, `portal-payments.php:249–253`. I nomi dei parametri divergono. I link che già includono `payment_event_id` funzionano. |
| Scambio camere | `portal-management.js:498–517`. Il conteggio include chi sta uscendo. Considerare la disposizione finale, inclusi gli occupanti esclusi dai filtri. |
| Rettifica e ripartizione | `portal-management.js:965,1015–1022`. Con `1.200,50` la conversione genera NaN e JSON lo serializza come null. La conferma può mostrare zero. `management-service.php:905` rifiuta null nella rettifica. Nessuna prova di azzeramento contabile. Validare anche i campi vuoti prima della conversione. |
| Dettaglio pagamenti WordPress | `admin.php:623`. Mancano tipo e segno del movimento. Difetto di visualizzazione, senza modifica del registro. |
| Chiusura manuale | `event-post-type.php:430–436`, `portal.php:540,1387,2811`. Il salvataggio classico non aggiorna il flag di chiusura automatica. Distinguere data modificata da semplice salvataggio senza modifiche. |
| Indirizzo breve | `event-deletion.php:279`, `shortcode.php:62–63,88–94`. L’eliminazione diretta salta il rilascio previsto per il cestino. Limitare l’eventuale rilascio alle bozze mai pubblicate e verificare il proprietario. Gli indirizzi già distribuiti devono restare riservati. |
| Dimensione banner | `modello-email.php:135–146`. Manca un’invalidazione esplicita dopo la seconda scrittura. Il rischio dipende dall’editor. Il sostituto usato in `tests/email-banner-optimization.php` pulisce già la cache. Nessuno scarto errato dimostrato. |
| Identificativo nella coda | `spedizione-email.php:705–771,899–901,995–1017`. Il controllo può usare un identificativo rimasto valorizzato. La funzione rilegge l’ID della riga corrente. Il rischio riguarda il rinvio globale dopo un’eccezione precoce. |
| Contatti per inviti | `spedizione-email.php:404,422–428`. La prima selezione precede la transazione. La seconda blocca i contatti, ma non ripete l’intero abbinamento con le iscrizioni. Verificare nuovamente l’idoneità all’interno della transazione. |
| Destinatari della bozza | `portal.php:2305`. Due opzioni possono avere selected. L’effettivo destinatario errato non è dimostrato. |
| Ricerca telefono | `management-service.php:24`, `booking-search.php:9–35`. La ricerca globale non usa la stessa normalizzazione. |
| Doppio script PWA | `portal-pwa.php:125–132`, `portal.php:172,200,1584,1593`. Due inclusioni possibili con PWA HTTPS. Il listener di `form-submit.js:18` riguarda le decisioni di lista d’attesa. Nessuna prova di doppi invii. |
| Saldo con riga mancante | `portal.php:1542–1549`. La seconda lettura può restituire null. L’accesso finale a event_id è privo di controllo. |
| Eventi su più giorni | `group-links.php:89–110,168`. Esclusione confermata dal giorno dopo l’inizio. Il testo promette il prossimo evento. È una scelta funzionale da chiarire prima di includere eventi in corso. |
| Primo partecipante | Rettifica dopo la verifica per la 3.28.132. Con ambito ONE i servizi condivisi passano al primo attivo, mentre i campi personali obbligatori restano associati al partecipante originario. I test `public-balance-one-scope.php` e `management-one-scope.php` confermano la distinzione. Nessuna modifica funzionale. |

## Due affermazioni smentite

- **Lock durante la chiamata Google.** `sheet-open.php:96,115–117,137` delega il rilascio. `event-projection.php:166` passa event_id e `workspace-client.php:74–75` chiama `event-deletion.php:56–62` prima della richiesta HTTP. Non è dimostrato un blocco per tutta la durata del refresh.
- **Rilascio anticipato su MariaDB.** Prova locale su MariaDB 11.4.8 con due acquisizioni nella stessa connessione. Dopo il primo rilascio il proprietario era ancora la connessione corrente. Solo il secondo rilascio ha liberato il lock. Il conteggio ricorsivo funziona nella versione provata.

## Limiti della verifica

Prove mirate sulle funzioni PHP, su tre HTML prodotti dalle fixture di conferma e su MariaDB isolato. Gli altri esiti derivano dalla lettura dei percorsi applicativi. Nessuna pubblicazione reale, prova di concorrenza sul sito, spedizione email o simulazione completa di browser e client di posta.

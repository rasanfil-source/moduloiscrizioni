# Modulo Iscrizioni 3.28.136

14 dicembre 2026 · Correzioni dell’audit del plugin WordPress

## 1. Configurazioni

- Il passaggio temporaneo a quota fissa o gratuita conserva la selezione del pullman. Se il salvataggio elimina tratte già configurate, il portale chiede conferma.
- L’editor WordPress segnala i codici duplicati. La generazione automatica delle chiavi riserva prima i codici già assegnati, anche nelle righe successive.

## 2. Procedura guidata

- Il confronto economico parte dai campi inizializzati, prima del ripristino delle modifiche. Ignora lo stato di abilitazione dei controlli.
- La validazione delle date italiane resta attiva per quota unica, caparra e saldo. Il comando «Rimuovi domanda» azzera anche tipo, opzioni e obbligatorietà e comunica la rimozione al server.
- L’editor WordPress rende disponibili le ore successive alla rettifica anche per quote fisse e biglietti a pagamento.

## 3. Saldo e gestione

- La maschera email segue l’ultima persona caricata ancora presente in elenco e rispetta un indirizzo manuale. La protezione telefonica e il collegamento di verifica usano l’evento del risultato. Restano valide le scelte sull’accesso pubblico e sul destinatario libero.
- Nei passaggi di gruppo prevale l’ultima auto selezionata che può ospitare tutti. Le rettifiche sulle prenotazioni annullate o scadute includono le persone non attive, con gli stessi controlli contabili del servizio.
- I dati dimostrativi rispondono correttamente alle domande obbligatorie Sì/No.

## 4. Comunicazioni

- Le prove puntuali includono una sola copia del testo. Il portale conserva le barre inverse nei testi dello stile email.
- Le modifiche delle copertine avviano la preparazione in background. In attesa della copia ottimizzata si usa la copertina originale. Il sistema rinnova in background la cache delle immagini utilizzate in prossimità della scadenza.
- Il generatore QR cerca prima il logo locale e verifica formato, dimensioni e peso. Rimane disponibile il recupero HTTP per i file remoti.
- Gli inviti a eventi simili disabilitano la scelta generica dei destinatari. Il caricamento distingue eventi passati e attivi.

## 5. Robustezza

- Le decisioni di viaggio e le migrazioni di gruppo rilasciano solo il blocco acquisito dalla singola operazione. La pianificazione dell’invio dopo la decisione segue il rilascio.
- Gli ascoltatori globali degli equipaggi restano attivi solo mentre il menu è aperto. Il comando delle notifiche attende il completamento della sincronizzazione iniziale.
- Eliminato il ramo irraggiungibile nell’avviso di pubblicazione. Resta la protezione del gruppo originario per gli eventi con iscrizioni.

## Verifiche e distribuzione

Superati la verifica del progetto con PHP 8.3, 481 test Node, 7 controlli aggiuntivi sugli asset, la sanitizzazione, i test MariaDB locali sui viaggi e la prova di ottimizzazione delle immagini con GD. In Edge sono stati verificati il confronto economico, le tratte, la validazione e il ripristino delle scadenze e la rimozione delle domande. Il vecchio test generale del wizard si è fermato sul primo passaggio perché presuppone una sequenza precedente. I casi dell’audit sono coperti dal nuovo collaudo mirato.

Lo ZIP locale comprende public-balance-config.json. La variante pubblica lo esclude. Nessun aggiornamento del sito, invio reale o intervento su MODULI AUTONOMO.

## Collaudo successivo del wizard

Il 14 dicembre 2026 il test generale aggiornato ha superato le quattro combinazioni in Edge a 390 e 1280 px, con asset originali e minificati. Ha verificato le nove schermate, il salto di Pagamenti per gli eventi gratuiti, la navigazione a ritroso e il riepilogo. La prova usa dati sintetici e simula la risposta del server per l’anteprima delle quote. Entrambi gli ZIP conservano i checksum del rilascio.

## Anteprima delle quote con WordPress reale

Il 14 dicembre 2026 il [test di integrazione](../tools/test-wizard-quotes-wordpress.cjs) ha verificato il plugin dello ZIP locale in Edge su WordPress 7.2, PHP 8.3.33 e MariaDB 11.4.8. Tutti i 130 file installati corrispondevano ai sorgenti. Il browser ha effettuato il login e inviato i dati del wizard ad admin-ajax.php tramite HTTPS locale. Le risposte di mi_wizard_payment_preview provenivano dal plugin attivo.

| Prova per una persona | Totale | Primo versamento | Saldo residuo |
|---|---:|---:|---:|
| Base 300 €, colazione 5 €, pullman 15 € | 320,00 € | 150,00 € | 170,00 € |
| Pullman aggiornato a 18,75 € nella stessa sessione | 323,75 € | 150,00 € | 173,75 € |
| Quota fissa con caparra del 30% | 99,95 € | 29,99 € | 69,96 € |
| Versamento unico | 42,70 € | 42,70 € | 0,00 € |
| Alloggi e visite alternativi, guida e due tratte, caparra del 50% | 130,25 € | 65,13 € | 65,12 € |
| Quota calcolata a zero, passaggio Pagamenti saltato | 0,00 € | 0,00 € | 0,00 € |

Il massimo di 130,25 € comprende 10,10 € di base, 80,90 € per l’alloggio più caro, 22,50 € per la visita più cara, 4,25 € per la guida e 12,50 € per le due tratte. Le alternative da 45 € e 12 € sono escluse. Il massimo selezionabile può superare la quota di chi sceglie meno servizi.

Il PHP restituisce base, massimo, caparra fissa e segnalazioni. Il wizard calcola la percentuale e il residuo. I sei risultati corrispondono ai valori attesi e a un controllo separato con MI_Registration_Service::riepilogo_economico per una persona. Nessun evento o pagamento è stato registrato.

## Iscrizioni multiple e pagamenti individuali

Il [test PHP delle prenotazioni multiple](../wordpress-plugin/tests/wordpress-multiple-quotes.php) ha creato quattro eventi e quattro prenotazioni sintetiche nel database locale isolato con WordPress 7.2, PHP 8.3.33, MariaDB 11.4.8 e plugin 3.28.136. Il test chiama direttamente i servizi del plugin. Invii e richieste esterne sono disattivati.

Tre partecipanti scelgono rispettivamente singola, pullman e colazione (100 € oltre la base), doppia e pranzo (60 €), tripla e colazione (25 €). Gli importi nelle due colonne individuali seguono questo ordine.

| Caso | Quote individuali | Caparre individuali | Totale | Caparre | Saldo dopo le caparre |
|---|---|---|---:|---:|---:|
| Base 30 €, caparra 30% | 130 / 90 / 55 € | 39 / 27 / 16,50 € | 275 € | 82,50 € | 192,50 € |
| Base 30 €, caparra fissa 75 € | 130 / 90 / 55 € | 75 / 75 / 55 € | 275 € | 205 € | 70 € |
| Base 30,05 €, caparra 30% | 130,05 / 90,05 / 55,05 € | 39,02 / 27,02 / 16,51 € | 275,15 € | 82,55 € | 192,60 € |
| Base 30 €, servizio comune 10 €, caparra 30% | 133,34 / 93,33 / 58,33 € | 40 / 28 / 17,50 € | 285 € | 85,50 € | 199,50 € |

Il test confronta la risposta di creazione, gli importi memorizzati, il registro pagamenti e il saldo pubblico individuale e aggregato. Tutti i 20 controlli di stato sono passati. Per ogni ordine sono stati verificati l’iscrizione, un acconto di 10 € attribuito solo al secondo partecipante, il completamento delle caparre, il saldo del primo e la chiusura delle quote rimanenti. Tutti i residui finali sono zero.

# Modulo Iscrizioni 3.29.62

Candidata correttiva per la rimozione delle domande del wizard portale. Base pubblica 3.29.61. Nessuna migrazione di schema e nessuna modifica alla gestione grafica delle camere.

## Correzioni

- La rimozione esplicita di una domanda del wizard portale resta applicata anche se il wizard non invia `custom_questions_present`. Una modifica parziale che omette la sezione domande continua a conservare le domande già salvate.
- Una domanda nuova creata nello stesso posto di una domanda rimossa riceve una chiave nuova. La chiave ritirata non viene riusata e le risposte storiche restano associate alla domanda cancellata.
- Una modifica della sola etichetta conserva la chiave originale.
- Le regressioni di rimozione, sostituzione, conservazione della chiave e salvataggio parziale entrano in `tools/verify.ps1` e in sanitizzazione.

## Aggiornamento

Verificare il checksum SHA-256, l’integrità del backup coordinato di database e file, la disponibilità della versione precedente e la configurazione privata del saldo fuori dalla cartella da sostituire. Lo ZIP pubblico non contiene questa configurazione. Provare su clone senza posta né integrazioni attive.

In una finestra senza scritture installare lo ZIP mediante il gestore plugin WordPress con sostituzione della versione corrente. Ripristinare la configurazione locale autorizzata, verificare versione, dati esistenti, cache, modifica rapida, wizard, copertina e inventario.

## Ripristino

In caso di errore sospendere le operazioni, conservare i log e ripristinare file e configurazione del backup. Valutare separatamente il ripristino del database per evitare di perdere nuove registrazioni. La 3.29.61 resta il rollback pubblico precedente. Mantenere sospesi i salvataggi interessati fino alla verifica.

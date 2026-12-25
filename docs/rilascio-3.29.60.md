# Modulo Iscrizioni 3.29.60

Candidata per la compatibilità transazionale. Base pubblica 3.29.59. Nessuna migrazione di schema o modifica alla gestione grafica delle camere.

## Correzioni

- Sonda sulla connessione di scrittura per MySQL e MariaDB. Lo stato sconosciuto interrompe il salvataggio. I savepoint distinguono la transazione posseduta da una sostituzione sulla stessa connessione.
- Durante le transazioni gestite, le eccezioni mysqli impediscono la ripetizione automatica delle scritture su una nuova connessione. I flag precedenti sono ripristinati all’uscita.
- Dopo una disconnessione con copertina, la pulizia è limitata al prefisso casuale dell’upload. Nei casi incerti richiede una nuova sessione sullo stesso server, la fine della precedente e l’assenza di riferimenti. In mancanza di prova i file restano sul disco.
- Se l’esito è incerto, ricaricare l’evento e controllare titolo, revisione, inventario e copertina prima di riprovare. Un COMMIT esterno già riuscito non è annullabile.

## Aggiornamento

Verificare il checksum SHA-256, l’integrità del backup coordinato di database e file, la disponibilità della versione precedente e la configurazione privata del saldo fuori dalla cartella da sostituire. Lo ZIP pubblico non contiene questa configurazione. Provare su clone senza posta né integrazioni attive. Verificare anche i componenti del sito che usano transazioni, proxy SQL o gestori di cache personalizzati.

In una finestra senza scritture installare lo ZIP mediante il gestore plugin WordPress con sostituzione della versione corrente. Ripristinare la configurazione locale autorizzata, verificare versione, dati esistenti, cache, modifica rapida, wizard, copertina e inventario.

## Ripristino

In caso di errore sospendere le operazioni, conservare i log e ripristinare file e configurazione del backup. Valutare separatamente il ripristino del database per evitare di perdere nuove registrazioni. La 3.29.59 ripristina anche il problema transazionale originale su MySQL. Mantenere sospesi i salvataggi interessati fino alla verifica.

# Modulo Iscrizioni 3.28.129

## Pubblicazione dall’editor WordPress

Prima della pubblicazione, l’editor verifica le scadenze di pagamento rispetto all’apertura delle iscrizioni e all’inizio dell’evento, le date dei passaggi e il segnaposto di Google Maps. In caso di errore una nuova pubblicazione resta in bozza. Per un evento già pubblicato vengono conservati titolo, contenuto, estratto e configurazione precedenti nei casi coperti da questi controlli.

## Passaggi e caparre

Durante l’attesa di un passaggio obbligatorio la caparra è sospesa. Quando il passaggio si sblocca, le caparre individuali già assegnate restano memorizzate. Quelle mancanti sono calcolate per le persone attive secondo il piano dell’iscrizione. Lo storico conserva le quote già attribuite alle persone annullate. Soltanto i versamenti riferiti alle persone attive concorrono alla verifica della loro copertura.

## Pagamenti

La coda «Da incassare» usa la prossima scadenza applicabile. Esclude i saldi da definire, mantenendo visibili le eventuali caparre mancanti. La ricerca permette di individuare anche le posizioni con saldo da definire. In caso di attribuzione incerta con persone annullate viene mostrato «Importo da verificare» senza suggerire una cifra.

## Email

Rimossa la riga duplicata nell’intestazione. Il banner personalizzato dell’evento, il logo e il PNG di riserva restano gestiti dal modello esistente. Aggiunti ai controlli automatici la verifica della struttura delle tabelle nelle conferme e il test della coda incassi su MariaDB.

## Installazione

Aggiornare il plugin WordPress con la variante locale. Nessuna modifica a MODULI AUTONOMO. Non sono previste migrazioni retroattive, riaperture automatiche di iscrizioni né nuove spedizioni di email già inviate.

# Modulo Iscrizioni 3.29.61

Candidata per la coerenza dei salvataggi. Base pubblica 3.29.60. Nessuna migrazione di schema e nessuna modifica alla gestione grafica delle camere.

## Correzioni

- Un evento storico privo di `_mi_capacity` e `_mi_pricing_mode` non è più trattato come nuovo se conserva domande, tariffe, opzioni o altre impostazioni. Una modifica parziale non applica più capienza 30, tariffa NONE, metodi di pagamento vuoti o altri predefiniti distruttivi.
- Una modifica parziale di domande, tariffe o opzioni economiche conserva l’ordine originale. Il riordino esplicito, l’aggiunta e la cancellazione restano distinti. Identificativi, obbligatorietà, attributi storici delle tariffe e delle opzioni, e le risposte associate alle chiavi restano disponibili.
- La matrice di coerenza e la regressione degli eventi storici incompleti entrano in `tools/verify.ps1`. Il controllo C29 delle regole di diagnostica camere entra nella verifica locale e in sanitizzazione.

## Aggiornamento

Verificare il checksum SHA-256, l’integrità del backup coordinato di database e file, la disponibilità della versione precedente e la configurazione privata del saldo fuori dalla cartella da sostituire. Lo ZIP pubblico non contiene questa configurazione. Provare su clone senza posta né integrazioni attive.

In una finestra senza scritture installare lo ZIP mediante il gestore plugin WordPress con sostituzione della versione corrente. Ripristinare la configurazione locale autorizzata, verificare versione, dati esistenti, cache, modifica rapida, wizard, copertina e inventario.

## Ripristino

In caso di errore sospendere le operazioni, conservare i log e ripristinare file e configurazione del backup. Valutare separatamente il ripristino del database per evitare di perdere nuove registrazioni. La 3.29.60 resta il rollback pubblico precedente. Mantenere sospesi i salvataggi interessati fino alla verifica.

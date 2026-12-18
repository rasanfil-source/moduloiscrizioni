# 3.29.2 — Apertura delle iscrizioni

Rimosso il comando di copia dell’importo dal passo 3 del modulo pubblico. Rimangono visibili importo e istruzioni. Il modello email standard usa una dicitura neutra per la carta e riconosce le precedenti versioni standard. Rimossi il gestore amministrativo add_payment ritirato e i controlli duplicati sulle risorse. Nel registro pagamenti si controlla il permesso prima di acquisire il blocco. L’apertura rapida del foglio rilascia il proprio blocco anche in caso di errore, prima del reindirizzamento.

## Prove locali

WordPress e MariaDB 11.4.8, dati sintetici, 12 processi PHP CLI sullo stesso evento, 25 chiamate ciascuno, recapiti e IP distinti per ordine. Una persona per ordine, sette opzioni configurate, caparra al 30%. Cron e invii esterni esclusi. Tempi della creazione lato servizio, senza rete o browser.

| Prova | Nuovi ordini nella serie | Mediana | p95 | Snapshot in byte | Totale byte |
|---|---:|---:|---:|---:|---:|
| Prima, con un ordine già presente e reinviato | 299 | 357,59 ms | 644,11 ms | 3657–3667 | 1099340 |
| Dopo, evento vuoto | 300 | 367,16 ms | 622,28 ms | 3658–3668 | 1099640 |

In entrambi i casi risultano 300 chiavi distinte, 300 posti occupati in attesa di pagamento e zero in lista. Dopo la serie, due richieste nuove respinte per esaurimento e due reinvii della stessa chiave accettati senza duplicare. Le due serie non bastano a dimostrare una variazione di velocità.

Nella seconda prova la configurazione occupa 2739 byte nello snapshot campionato. Il massimo osservato è l’8,15% del limite per ordine. Gruppi numerosi o risposte estese possono produrre valori maggiori. Il test di regressione usa JSON con spazi finali per controllare il confine esatto. A 45000 byte il salvataggio riesce, a 45001 si annulla la transazione con errore specifico 422. Nessun nuovo limite di 300 imposto dal plugin.

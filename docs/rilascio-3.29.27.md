# Modulo Iscrizioni 3.29.27

L’elenco dei partecipanti genera telefono ed email direttamente nella riga. I risultati già paginati dal server mantengono ordine e totale. La ricerca locale filtra solo la vista attiva. Le schede dell’archivio, i comandi di ordinamento e le impaginazioni di stampa ordinaria e compatta usano i modelli della vista del portale.

Su WebKit locale gli otto confronti grafici con la 3.29.26 sono identici. Verificati collegamenti telefonici ed email, dati mancanti, iscrizioni chiuse, ricerca senza risultati, paginazione, ordinamento, vista per iscrizione, colonne di stampa e ripristino dopo la stampa. Superati 504 test automatici e i controlli degli asset.

Mediane in millisecondi di dieci misure alternate per versione e larghezza. L’archivio mostra i primi 30 risultati. Elenco e stampe usano 300 persone sintetiche.

| Componente | 390 px, prima → dopo | 1366 px, prima → dopo |
|---|---:|---:|
| Archivio | 8 → 10 | 13,5 → 14,5 |
| Elenco partecipanti | 183 → 183 | 302 → 272 |
| Stampa ordinaria | 7,5 → 6 | 9 → 8,5 |
| Stampa compatta | 57 → 51,5 | 56 → 58 |

Prove dei componenti isolati con risposte simulate e anteprime in modalità stampa. Nessuna misura di rete, stampa fisica o operazione sui dati di produzione. Invariati permessi lato server, struttura del database e sincronizzazione dei fogli.

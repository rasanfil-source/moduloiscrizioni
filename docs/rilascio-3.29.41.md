# Modulo Iscrizioni 3.29.41

MI_Travel_Links gestisce creazione, lettura, verifica e sostituzione dei token dei passaggi sulla stessa connessione. Permessi, transazione, audit e accodamento della comunicazione restano coordinati da MI_Travel. Nessuna migrazione o rotazione al caricamento. Invariata la finestra storica dei collegamenti precedenti.

WordPress e MariaDB locali isolati. 300 URL sintetici creati con la logica 3.29.40, tutti identici e validi dopo la separazione. Provati token preesistente, scadenza storica, revoca individuale, isolamento tra persone, destinatario, recapito assente, rollback e contesa ultimo posto. 512 test Node superati. Nessun accesso al sito né invio reale.

Due serie da 501 coppie alternate di lettura URL e verifica, sempre due query. Mediane in ms da 0,484 a 0,501 e da 0,572 a 0,572. P95 da 1,498 a 1,532 e da 1,129 a 1,059. Misure delle funzioni, esclusa la rete.

# Modulo Iscrizioni 3.29.20

MI_Email_Style risolve la precedenza delle impostazioni già sanificate, senza interrogare WordPress. MI_Modello_Email conserva la lettura delle opzioni, dei metadati e delle immagini, la scelta del recapito tramite MI_Spedizione_Email e l'ottimizzazione del banner.

- Lo stile dell'organizzazione è la base. Il gruppo e poi l'evento possono personalizzare colori, firma e identità grafica. L'evento non sostituisce mittente e recapito del gruppo.
- Il banner esplicito dell'evento precede foto evento, banner gruppo, copertina gruppo e valore predefinito.
- Il logo può essere mostrato, nascosto o ereditato. Restano supportati i moduli precedenti e i colori storici.

Non occorrono migrazioni, salvataggi dei modelli o aggiornamenti di MODULI AUTONOMO.

## Confronto con 3.29.19

Identiche le impronte delle tre anteprime HTML e testo insieme alla conferma con logo e banner, e dei 18 messaggi preparati incluso il modello personalizzato. Prove con dati sintetici e trasporto simulato, senza recapiti reali. Su MariaDB verificati destinatari, Reply-To, deduplicazione e campagna di 198 destinatari in 20 lotti.

Otto coppie alternate con email-style-precedence.php --benchmark, due riscaldamenti e 30 misure di 300 risoluzioni per esecuzione. Mediana delle mediane da 10,42 a 10,29 ms, picco PHP di 6 MiB in entrambe. Lo scarto è inferiore alla variabilità. La prova usa metadati simulati ed esclude il caricamento remoto delle immagini e il tempo di invio.

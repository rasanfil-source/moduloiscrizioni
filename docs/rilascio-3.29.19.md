# Modulo Iscrizioni 3.29.19

Separata in MI_Email_Template_Compatibility la conversione in lettura delle formule storiche, dei riferimenti standard e dei segnaposto. Quando la scelta standard o personalizzata è esplicita, il plugin evita il confronto con le varianti storiche. Per scelte assenti o sconosciute resta il riconoscimento precedente. Nessuna riscrittura dei dati, migrazione o modifica di MODULI AUTONOMO.

Rimossi da MI_Admin due metodi privati privi di chiamanti per il totale dei pagamenti e la ricerca di numeri di carta. Conservata l'interfaccia pubblica email.

## Confronto locale

Otto coppie alternate tra 3.29.18 e 3.29.19. Per ogni esecuzione, due riscaldamenti e 30 misure di dieci conferme personalizzate e 18 preparazioni per Workspace. Mediana delle mediane da 13,18 a 4,42 ms, picco PHP di 4 MiB in entrambe. Il carico privilegia i modelli personalizzati e non misura rete, Gmail o intere richieste WordPress.

Per ripetere usare lo stesso test email-payload-compatibility.php con --benchmark --build-custom su entrambi i checkout. Impronta SHA-256 dei 18 messaggi identica nelle 16 esecuzioni. Verificati anche attributi HTML, segnaposto storici, firme, ricevute per caparra e saldo, modalità esplicita e automatica.

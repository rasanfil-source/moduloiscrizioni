# Caricamento del servizio iscrizioni sulla 3.29.8

Confronto locale su WordPress fra a02f48b e una copia che carica
MI_Registration_Service al primo utilizzo tramite autoload. Per ogni pagina
ho escluso una coppia iniziale e misurato dieci coppie invertendo l'ordine
a ogni giro. Ogni richiesta avvia un processo PHP CLI senza attivare OPcache.
I tempi comprendono avvio di WordPress, autenticazione simulata come
amministratore e rendering PHP. Sono esclusi rete e browser.

| Vista | Mediana originale (ms) | Mediana variante (ms) | Coppie più veloci con la variante | Query di rendering per entrambe |
|---|---:|---:|---:|---:|
| Wizard | 708,6 | 694,1 | 6/10 | 15 |
| Elenco | 708,6 | 664,7 | 6/10 | 11 |
| Scheda evento 12 | 745,7 | 728,3 | 5/10 | 12 |

Picco di memoria allocata di 48 MiB in tutte le misure successive al
riscaldamento. Ultima coppia HTML identica per ciascuna pagina dopo aver
normalizzato gli UUID. Nessuna verifica visiva in browser in questa prova.

Solo il wizard evita il caricamento della classe. Anche qui i tempi variano
da circa 567 a 1.394 ms e il vantaggio mediano di circa 15 ms non è stabile.
Manteniamo il caricamento esplicito. Prima di introdurre un autoloader
conviene ripetere il confronto su processi persistenti con OPcache caldo.

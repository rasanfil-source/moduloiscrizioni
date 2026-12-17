# Modulo Iscrizioni 3.28.141 · Wizard pagamenti

Il template PHP genera il selettore della modalità di caparra e i campi percentuale e importo. Il browser gestisce i cambi di modalità e la validazione interattiva.

Su Edge locale, con la stessa configurazione sintetica e il passo Pagamenti visibile, gli screenshot a 390 e 1280 pixel coincidono pixel per pixel con la 3.28.136. Il test di navigazione del wizard ha superato i nove passaggi su desktop e mobile. Superati anche 269 test Node.

| Mediana | Base 3.28.136 ripetuta | Candidata |
|---|---:|---:|
| Rendering WordPress locale dopo il bootstrap | 27,55 ms | 24,18 ms |
| DOMContentLoaded a 390 pixel | 94,55 ms | 95,45 ms |
| DOMContentLoaded a 1280 pixel | 99,65 ms | 94,95 ms |

Il rendering usa sette ripetizioni dopo il riscaldamento e 14 query in entrambe le versioni. Il riferimento storico della fase 0 era 42,76 ms. La comparazione contemporanea riduce l'effetto delle variazioni del computer. La risposta HTML cresce di 422 byte per i controlli emessi dal server. Il JavaScript minificato diminuisce di 1.019 byte. Le misure del browser riguardano il documento sintetico locale con viewport mobile e desktop.

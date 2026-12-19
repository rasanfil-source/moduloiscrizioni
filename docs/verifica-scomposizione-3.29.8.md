# Verifica della scomposizione 3.29.8

## Ambito

Le responsabilità del portale, del viaggio, delle iscrizioni e dei modelli email sono state distribuite in dodici file di trait. Le classi originali conservano le API pubbliche, la visibilità dei metodi e lo stato condiviso. I trait non introducono servizi indipendenti e mantengono le dipendenze interne tra metodi.

Il confronto dei metodi con la 3.29.7 ha trovato 122 metodi del portale, 106 del viaggio, 77 delle iscrizioni e 86 dei modelli email, tutti identici. Le verifiche funzionali e strutturali locali hanno superato 487 test Node e 83 test PHP. I test su database InnoDB sono affidati alla CI.

## Tempi su WordPress locale

Sono state usate due copie isolate del plugin, con lo stesso database sintetico e cron e HTTP esterno disabilitati. Ogni campione avvia un processo PHP con OPcache CLI attiva. Le due versioni sono alternate. Dopo due passaggi di riscaldamento sono stati raccolti dieci campioni per pagina. Il tempo comprende il caricamento di WordPress e la generazione della vista.

| Pagina | Mediana 3.29.7 | Mediana candidata | 95° percentile 3.29.7 | 95° percentile candidata | Query vista |
|---|---:|---:|---:|---:|---:|
| Creazione | 1047,56 ms | 1042,96 ms | 1100,45 ms | 1110,11 ms | 15 |
| Eventi | 1000,95 ms | 1013,59 ms | 1143,37 ms | 1186,29 ms | 11 |
| Scheda evento | 1005,64 ms | 1010,76 ms | 1087,67 ms | 1069,61 ms | 12 |

Il picco di memoria allocata è rimasto 10 MiB. Il markup coincide dopo la normalizzazione degli UUID casuali delle richieste. Il 95° percentile dell’elenco eventi è aumentato del 3,8%. Il campione è piccolo e non misura il tempo di visualizzazione del browser. CSS e JavaScript sono invariati.

Nel test isolato del caricamento delle sole quattro classi, il tempo mediano è passato da 42,44 a 51,18 ms senza OPcache e da 23,13 a 31,38 ms con cache su file. Il costo dei file aggiuntivi è visibile in questa misura. Il confronto delle pagine complete non ha mostrato un aumento superiore al 5% nei campioni raccolti.

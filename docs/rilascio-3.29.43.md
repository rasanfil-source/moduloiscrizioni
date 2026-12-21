# Modulo Iscrizioni 3.29.43

La ricerca partecipanti del portale usa una classe dedicata per le letture. Il servizio mantiene il controllo dei permessi e risolve il titolo una volta per evento nella singola risposta. Nessuna modifica a schema, fogli o interfaccia.

Prove locali con 512 test superati e due suite InnoDB. Confronto con la 3.29.42 su WordPress isolato, 31 coppie alternate dopo riscaldamento per scenario. Risposte identiche, una query per chiamata a cache calda e accesso anonimo negato in entrambe le versioni.

| Scenario | Mediana precedente (ms) | Mediana attuale (ms) |
| --- | ---: | ---: |
| Un evento | 7,452 | 7,123 |
| Due eventi, offset 30, ordine nome | 11,131 | 9,939 |
| Nessuna corrispondenza | 5,456 | 5,469 |
| Filtro confermati senza righe | 1,082 | 1,074 |
| Offset 50 | 8,310 | 8,367 |

Tempi del metodo, esclusi rete e rendering. Su 30 righe di due eventi le chiamate al titolo passano da 30 a 2.

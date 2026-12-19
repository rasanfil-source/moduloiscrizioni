# Modulo Iscrizioni 3.29.8

## Scomposizione dei sorgenti

- Il portale separa richieste, azioni evento, comunicazioni, viste operative e viste pubbliche.
- Il viaggio separa presentazione, notifiche e decisioni sui passaggi.
- Il servizio iscrizioni separa creazione, ciclo di vita e sincronizzazione Workspace.
- Il modello email separa la composizione HTML e testuale del documento.
- Le classi mantengono le API e lo stato condiviso. I metodi sono organizzati in trait per conservare la visibilità e le transazioni esistenti.

## Verifiche

- Confronto automatico con la 3.29.7 di 391 metodi, tutti identici.
- 487 test Node e 83 test PHP locali superati.
- Asset minificati verificati, senza modifiche ai file CSS e JavaScript.
- Le pagine di creazione, elenco e scheda evento hanno mantenuto query e memoria. Il confronto dei tempi e i limiti delle misure sono nel [rapporto](verifica-scomposizione-3.29.8.md).

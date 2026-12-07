# Audit consolidato — 3.27.171

Questo aggiornamento aggiunge al [rapporto 3.27.169](audit-consolidato-3.27.169.md) e all'[integrazione 3.27.170](audit-consolidato-3.27.170.md) due chiusure verificate:

1. `PRE_DEPARTURE_REMINDER` e `SIMILAR_EVENTS_INVITE` non comprendono più le prenotazioni `TRAVEL_PENDING`; anteprima del portale e selezione effettiva nella coda applicano la stessa regola. Il test `wordpress-plugin/tests/operational-email-deadline.php` verifica il filtro del worker e quello del portale; `email-recipients-audit.php` verifica il filtro inviti.
2. Il menu equipaggi distingue iscrizioni a pagamento e gratuite. Prima della conferma di annullamento avvisa che l'importo non si riduce automaticamente e che gli eventuali rimborsi vanno registrati separatamente. La risposta server ripete l'avviso. `tools/test-crew-board-browser.cjs` controlla il dialogo; `wordpress-plugin/tests/travel.php` controlla i dati economici restituiti alla lavagna.

Il rilascio 3.27.170 è stato creato prima di queste modifiche e resta immutato. Il pacchetto aggiornato è 3.27.171.

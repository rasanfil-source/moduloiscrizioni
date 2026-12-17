# Modulo Iscrizioni 3.28.145 · Scadenze di pagamento

Editor e wizard trasmettono al validatore di pubblicazione le scadenze attive e quelle già registrate per lo stesso evento. Una scadenza trascorsa può essere conservata. Una nuova scadenza o una modifica devono cadere nel minuto corrente del sito o successivamente. Le copie di evento e i cambi di modalità ripartono senza eccezione storica. I vecchi eventi possono ancora usare il metadato generico per quota intera o caparra.

La pubblicazione da configurazione salvata verifica formato, ordine e finestra anche per le scadenze storiche. Restano applicabili gli altri requisiti di pubblicazione, inclusa la chiusura delle iscrizioni. La scadenza deve seguire l'apertura e può coincidere con l'inizio dell'evento. Il saldo deve seguire la caparra. Il server decide il confronto con l'ora corrente del sito e restituisce il campo da correggere al wizard.

Verificati su fixture i dati storici e moderni, le scadenze modificate nel passato, il minuto corrente, un giorno impossibile, le date fuori finestra e il cambio di modalità. La prova MariaDB del foglio copre ricevute, ripetizioni, conflitti, chiavi storiche e conservazione del registro pagamenti.

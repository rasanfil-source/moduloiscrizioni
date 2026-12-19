# Modulo Iscrizioni 3.29.14

## Eccedenze nel registro pagamenti

- La segreteria può registrare un versamento superiore al residuo quando seleziona una sola persona e il pagamento non è una caparra. L'intero importo viene salvato nel registro; la parte eccedente compare come credito individuale.
- Nell'interfaccia, l'eccedenza è ammessa solo per una persona; i pagamenti multipli richiedono ancora l'importo esatto e le caparre non possono superare la rata.
- Sono confermate anche le correzioni di 3.29.13: pagamenti non bloccati dall'invio email, filtro SQL per la ricerca pubblica, documentazione corretta sulla firma delle risposte Workspace.

## Verifiche

- Test Node, inclusa regressione per l'interfaccia e credito individuale.
- Test PHP e MariaDB/InnoDB, sintassi compatibile PHP 7.4 e sanificazione in GitHub Actions.
- Verifica e rigenerazione degli asset minificati; verifica dei due ZIP e dei checksum.

Il saldo pubblico mantiene le scelte già approvate. La risposta Apps Script resta priva di firma verificata; le finestre fisse del rate limiting e l'assenza di foreign key restano punti aperti. Nessun foglio di produzione è stato consultato.

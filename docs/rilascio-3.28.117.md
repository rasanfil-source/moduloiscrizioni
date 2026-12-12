# Modulo Iscrizioni 3.28.117

11 dicembre 2026. Il rilascio integra le proposte 01 e 02 della verifica di messaggistica sulla 3.28.116.

- La ricevuta di un versamento parziale indica quanto manca per completare la caparra e riferisce la scadenza a tale importo. Il saldo successivo compare separatamente quando è definito. Con una caparra di 60 € e 20 € incassati, la prossima rata è di 40 €.
- Prima di spedire un’offerta di posto in lista d’attesa, la coda verifica prenotazione, collegamento e validità dell’offerta. Scarta gli inviti superati e mantiene in attesa quelli per cui si è verificato un errore temporaneo di lettura.

I test di regressione dedicati sono `receipt-partial-deposit.php` e `waitlist-offer-dispatch.php`.

# Rilascio 3.28.79

9 dicembre 2026.

- Il salvataggio del wizard conserva la modalità economica PRICE_ONLY, i limiti di prenotazione supportati e la modalità senza quota quando restano solo servizi gratuiti.
- Il ripristino dopo errori server ricrea prima i controlli condizionali, mantiene lo step raggiunto e confronta i dati con lo snapshot iniziale persistito.
- Allineate le regole del trasporto, le scadenze di pagamento, i limiti di capienza e gli errori del modulo pubblico e del carpooling.
- Ripristinato il riepilogo economico pubblico e chiarito sul pulsante PAY_NOW quando si paga una caparra.
- Migliorati contrasto e controlli di accessibilità, messaggi di pagamento, campi dinamici e moduli separati nella scheda viaggio; la validazione della descrizione non elimina più il testo inserito.
- Il titolo della pagina concentrata include il nome dell’evento; il testo sui pulsanti si adatta al colore scelto e la barra delle azioni è più compatta su mobile.

Creati gli ZIP locale e pubblico con checksum e l’esportazione del codice pubblico corrente suddivisa in otto parti. I comportamenti dipendenti da browser/WebView per window.confirm() e showPicker() restano da riprodurre sui browser operativi.

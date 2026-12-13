# Verifica del 13 dicembre 2026

Verifiche cumulative sulla 3.28.133 dei flussi modificati dalla 3.28.127 alla 3.28.132. Le versioni storiche non sono state reinstallate singolarmente.

- Pagamenti e sessioni (.127 e .128). Verificati elenco pagamenti, gestione individuale e sessioni del portale.
- Viaggi e moduli (.129 e .130). Verificati caparra storica, cambio accompagnatore, proposte e passaggi del modulo.
- Gestione e consultazione (.131 e .132). Verificati cambi camera, importi, ricerca, coda email, PWA e saldo senza precompilazione.
- Email. Per 17 casi esterni verificati banner evento unico, mittente, Reply-To, testo, segnaposto e chiusura delle tabelle. Per le due offerte controllate anche scadenza e azioni. Test separati per gruppo, segreteria, promemoria, pubblicazione e campagna sintetica da 198 destinatari.
- Banner. Sul JPEG sintetico ad alto dettaglio da 1600 × 900 pixel la copia GD misura 1200 × 675 pixel e 517527 byte contro 1698441. Controllati anche immagine leggera, risparmio insufficiente, cache e integrità del file originale. La precedente anomalia della cache delle dimensioni non si è riprodotta con GD. La nuova logica elimina la seconda compressione.
- Collegamenti. Verificate fine pubblicata, intera giornata finale e date assenti, non valide o precedenti all’inizio.

Superati 477 test JavaScript, 74 script PHP del controllo principale e 20 script nell’ambiente MariaDB isolato. Sintassi verificata su 60 file PHP del plugin. Nessuna email reale inviata. La resa sui client di posta e sugli specifici banner in produzione resta da osservare.

# Rilascio 3.28.46

## Correzioni dell’audit

- La sincronizzazione ordinaria non sostituisce più automaticamente un foglio gruppo che Drive segnala come mancante: conserva l’ID e richiede il ripristino esplicito, evitando copie scollegate.
- Il ripristino esplicito continua a sostituire i fogli mancanti in modo idempotente e a riusare il file creato dopo un’interruzione.
- Allinea il test al comportamento Drive reale: `404` è rappresentato come file mancante (`null`), mentre errori di accesso restano distinti.

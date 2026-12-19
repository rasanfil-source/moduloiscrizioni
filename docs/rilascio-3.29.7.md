# Rilascio 3.29.7

## Modifiche

- Estratta da `MI_Modello_Email` la formattazione del testo, la gestione del Markdown, la normalizzazione grafica e la riparazione delle istantanee email in `MI_Email_Text_Renderer`.
- Mantenuti i metodi esistenti di `MI_Modello_Email` come facciata, senza modificare il formato dei dati salvati o i percorsi di invio.

## Verifiche

- Suite Node: 487 test superati.
- Test PHP email: `communication-bold.php`, `email-model-audit.php`, `email-newlines.php`, `email-group-identity.php`, `email-impersonal.php`, `email-recipients-audit.php`, `email-template-matrix.php` e `email-settings-transition.php` superati.
- Sintassi PHP verificata per il renderer e la facciata email.
- Asset generati: controllo di allineamento e verifica JavaScript superati; nessun asset da rigenerare.

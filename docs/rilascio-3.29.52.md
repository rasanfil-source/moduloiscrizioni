# Modulo Iscrizioni 3.29.52

MI_Email_Job_Store centralizza le query per invii programmati, lotti in attesa, conteggio degli esiti e pulizia dei riepiloghi. Gestisce anche il blocco condiviso per annullamento e pulizia. Restano invariati schema, chiavi, priorità delle prove e criteri di conservazione.

Su MariaDB locale con trasporto simulato sono passati i controlli su duplicati, concorrenza, recupero, quota e destinatari. Un test PHP distingue gli errori SQL dai risultati vuoti.

In 16 coppie alternate di campagne da 198 destinatari ogni campagna ha prodotto 198 accettazioni distinte in 20 chiamate. Tempo mediano dopo accodamento di 958,48 ms nella 3.29.51 e 1.022,99 ms nella 3.29.52 (+6,7%). Il rapporto mediano tra tempi nella stessa coppia è 0,972 (−2,8%). Gli intervalli di 596–1.651 e 601–2.309 ms e i due indicatori discordanti impediscono di concludere che la variazione sia stabile. Nessun accesso al sito.

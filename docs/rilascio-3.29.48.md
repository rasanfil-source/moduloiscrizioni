# Modulo Iscrizioni 3.29.48

Completata la separazione delle letture dirette da MI_Management_Service. Le classi di accesso ai dati verificano gli errori delle letture di prenotazioni, movimenti, presenze, richieste precedenti e revisioni del foglio. Restano invariati ordine dei blocchi, transazioni, schema, asset e protocollo Workspace.

Prove locali con dati sintetici su MariaDB InnoDB. Superati 512 test e sette suite di integrazione. Contesa sull'ultimo posto, numerazione camere concorrente, rettifiche, credito, caparre, rollback e scambio camere dal foglio simulato. Aggiunto alla CI il controllo delle presenze con errori di lettura simulati e ripetizione della richiesta.

Confronto con 3.29.47, 61 coppie alternate per operazione dopo riscaldamento. Mediane dei metodi applicativi in millisecondi.

| Operazione | 3.29.47 | 3.29.48 |
| --- | ---: | ---: |
| Anteprima economica | 3,237 | 3,128 |
| Salvataggio presenza | 1,530 | 1,543 |
| Ripetizione della richiesta | 0,605 | 0,570 |

Risposte identiche nelle coppie. Compreso il riscaldamento, 124 salvataggi e 124 ripetizioni hanno generato 124 registrazioni di presenza. Totale fermo a 625 euro e credito previsto in anteprima di 25 euro. Nessuna chiamata al sito o ai fogli reali.

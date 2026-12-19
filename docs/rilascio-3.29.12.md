# Modulo Iscrizioni 3.29.12

## Separazione delle letture delle iscrizioni

MI_Registration_Repository raccoglie in 60 metodi le 78 chiamate SELECT del servizio e dei tre trait di creazione, ciclo di vita e sincronizzazione. Usa la connessione del chiamante. Il servizio mantiene le regole, le scritture, il controllo degli errori e le transazioni. Nessun aggiornamento dello schema o dello script Google.

## Verifiche su WordPress locale

Dodici processi PHP hanno inviato 302 richieste distinte per evento, con 300 posti e una sola tipologia. In una prima prova della 3.29.12 sono riuscite 294 iscrizioni e 8 richieste hanno ricevuto evento occupato. Due richieste ulteriori hanno occupato altri due posti. Ripetendo le otto con le chiavi originali sono stati assegnati gli ultimi quattro posti e quattro risposte hanno segnalato esaurimento. Le ripetizioni simultanee di un ordine già acquisito non hanno creato duplicati. Un errore temporaneo resta possibile sotto carico.

Confronto successivo in ordine invertito, su eventi nuovi, senza includere la prima prova. Mediane del tempo di esecuzione di create comprensive dell'attesa dei lock, su 302 richieste per prova. Ogni prova ha prodotto 300 iscrizioni e due risposte di esaurimento.

| Prova | 3.29.11 | 3.29.12 |
|---|---:|---:|
| Prima la 3.29.11 | 670 ms | 753 ms |
| Prima la 3.29.12 | 809 ms | 654 ms |

La variabilità non consente di attribuire una variazione stabile al refactoring.

Sui cinque eventi sintetici, entrambe le versioni hanno restituito disponibilità, conteggi economici e impronte delle proiezioni identiche. Per evento sono stati verificati 300 codici ordine e 300 chiavi distinte, 54.000 euro di quote, 16.200 di caparre e 37.800 di saldi. Importi dovuti, senza incassi reali. Altri quattro casi con più partecipanti hanno superato 20 verifiche sulle quote, gli arrotondamenti e i versamenti progressivi.

Prove su database isolato e simulazioni Workspace, senza accesso ai fogli di produzione. La CI include un test MariaDB su due connessioni per i blocchi di evento e tipologia, l'isolamento tra eventi e la visibilità dopo il commit.

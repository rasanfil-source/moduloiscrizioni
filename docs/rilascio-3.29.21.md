# Modulo Iscrizioni 3.29.21

Il wizard genera nella vista PHP le scelte di gestione degli alloggi, la tabella e la casella per l’alloggio obbligatorio. JavaScript clona una riga di modello e assegna i valori tramite proprietà DOM. Rimossi quattro usi di innerHTML. Nessuna migrazione o modifica ai fogli evento.

Nel confronto locale con la 3.29.20 su WebKit, a 390 e 1366 px, sei confronti delle schermate della sezione e dei valori del modulo hanno dato risultati identici. Verificati 14 posti, conteggio comune delle doppie, disponibilità rinviata e ritorno alle quantità inserite.

Su 20 prove alternate per versione e larghezza, l'undicesimo tempo in ordine crescente per la sequenza di selezione e calcolo è rimasto a 8 ms su smartphone e 9 ms su desktop. Misure su dati di prova e finestre simulate, senza rete o salvataggio sul sito.

Superati 496 test automatici, il test PHP del wizard e la verifica degli asset minificati.

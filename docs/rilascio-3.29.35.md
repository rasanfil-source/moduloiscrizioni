# Modulo Iscrizioni 3.29.35

Avvio del portale. Cache dell’ID della pagina con verifica dello shortcode e invalidazione al salvataggio e alla cancellazione. Se manca la pagina, il percorso virtuale resta valido e la ricerca viene ripetuta dopo sei ore o alla modifica delle pagine. Opzioni di versione precaricate, avviso di migrazione differito, gruppi riusati per sito, utente e ambito permessi nella richiesta.

Prove locali WordPress/MariaDB con HTTP esterno bloccato. 508 test, controllo di 28 asset, CSV e pagamenti InnoDB. Test aggiuntivo portal-startup-local.php con amministratore locale nel database di prova senza pagina dedicata, inclusi shortcode, cestino, ripristino, cache corrotta e scaduta, passaggio ad anonimo e avviso schema.

Microbenchmark PHP con 5 gruppi, senza pagina dedicata. Per serie 41 misure dopo due riscaldamenti, cache oggetti svuotata a ogni iterazione nello stesso processo. Caricamento opzioni, maybe_upgrade, URL e tre letture gruppi. 3.29.34 mediana 6,82 ms, P95 9,74 ms, 8 query. 3.29.35 tre serie con mediane 6,29 / 5,97 / 6,65 ms e P95 9,28 / 7,28 / 8,32 ms, 6 query. La misura riguarda solo queste funzioni, esclusi browser, rete e bootstrap completo.

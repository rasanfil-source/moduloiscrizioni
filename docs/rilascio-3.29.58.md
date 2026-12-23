# Modulo Iscrizioni 3.29.58 (candidata locale)

Versione correttiva derivata dalla `3.29.57` (tag `v3.29.57`, commit `c2bc9978105c8a42a848212d3601a08c03c583af`) in seguito all’audit indipendente `3.29.53 → 3.29.57`.

## Correzioni incluse

- **01 · Alloggi al primo salvataggio storico (`trait-mi-portal-request-handlers.php`):** in `wizard_managed_accommodation_codes()`, per eventi `CALCULATED` privi sia di `_mi_overnight_enabled` sia di `_mi_accommodations`, il gestore applica la stessa inferenza implicita della vista così da rimuovere correttamente le tipologie deselezionate alla prima modifica, preservando i flag espliciti (`'0'`, `[]`) e i vincoli di inventario.
- **02 · Caparra `FIXED` inattiva (`trait-mi-portal-request-handlers.php`):** in `wizard_resolve_deposit_meta()`, preserva `_mi_deposit_fixed_cents` preesistente anche quando il piano attivo è `FULL_PAYMENT` e il campo `deposit_fixed` è disabilitato.
- **03 · Omonimi nel saldo pubblico (`src/public-balance/card-bindings.js`):** azzera `p.candidate` quando l’utente modifica manualmente `.person-nome` prima del caricamento, evitando l’invio della selezione precedente dopo errore, verifica telefono o richiesta in corso.
- **04 · Risposte contatti fuori ordine (`class-mi-group-contacts.php`):** aggiunge la guardia `AND synced<=%d` nell’`UPDATE` così che una risposta tardiva non possa sovrascrivere `sheet_id` di una revisione già sincronizzata.
- **05 · Tratte duplicate nel preventivo (`trait-mi-portal-request-handlers.php`):** replica in `wizard_quote_limits()` la deduplicazione per ID `pullman-*` valido già presente nel salvataggio.

## Regressioni permanenti integrate in CI

- `wordpress-plugin/tests/portal-option-preservation.php` (31/31 su PHP 7.4 e 8.3: copre 01, 02 e 05 oltre ai casi 3.29.56).
- `wordpress-plugin/tests/group-contacts-sync-order.php` (8/8 su PHP 7.4 e 8.3: copre 04, modifiche durante invio, recupero revisioni pendenti e riparazione `sheet_id`).
- `wordpress-plugin/tests/public-balance-homonyms.test.mjs` (4/4: copre 03).

## Impatto

- Nessuna modifica CSS.
- Nessuna modifica allo schema del database (revisione `14` invariata).
- Nessuna modifica richiesta su Apps Script (`MI_SCHEMA_VERSION` invariato a `1.14.2`).
- Asset rigenerati: `assets/public-balance.js`, `assets/min/public-balance.js`, `assets/min/manifest.json`.

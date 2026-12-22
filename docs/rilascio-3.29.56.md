# Note di rilascio 3.29.56 (candidata locale)

Versione candidata successiva alla 3.29.55 (mai pubblicata; i cui archivi restano conservati e invariati secondo le regole permanenti di versionamento in `AGENTS.md`).

## Correzioni incluse

- **Conservazione opzioni alloggio e denominazioni preesistenti:**
  - `trait-mi-portal-views.php` e `portal-wizard.php`: recupero di alloggi e pernottamento dalle opzioni `alloggio-*` solo quando mancano i rispettivi metadati espliciti (`_mi_accommodations`, `_mi_overnight_enabled`), senza riattivare configurazioni disabilitate intenzionalmente.
  - `trait-mi-portal-request-handlers.php`: aggiunti `wizard_existing_options_by_code()`, `wizard_merge_existing_option()` e `wizard_managed_accommodation_codes()` per preservare integralmente nomi non canonici, `scope`, `max_quantity`, `category`, `direction`, `choice_group` e proprietà extra delle opzioni esistenti.
- **Conservazione parametri economici inattivi:**
  - `wizard_resolve_deposit_meta()`: in modalità `PERCENTAGE` conserva `_mi_deposit_fixed_cents` preesistente invece di azzerarlo; in modalità `FIXED` conserva `_mi_deposit_percentage` preesistente invece di riportarlo al default `30`.
- **Chiarezza degli avvisi del wizard:**
  - Applicati i diff `01-messaggi-php.diff` e `02-wizard-js.diff` con segnalazione delle categorie variate, soglia esplicita della caparra fissa nel riepilogo e conferma esplicita `serverEconomicReview` al secondo tentativo.
- **Asset rigenerati:** `assets/portal.js`, `assets/min/portal.js`, `assets/min/manifest.json`. Nessuna modifica CSS.

## Regressioni e CI

- Nuovo test permanente `wordpress-plugin/tests/portal-option-preservation.php` integrato nella CI (`compatibilita-php74` e `tests`).
- Riparato lo stub `WP_Error::get_error_code()` in `wordpress-plugin/tests/portal-management-http-status.php` e integrato nella CI (`tests`).

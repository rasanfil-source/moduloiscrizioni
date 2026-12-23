# Audit prestazionale 3.29.60 — Relazione (smoke + matrice core)

**Ramo:** `codex/audit-prestazioni-3.29.60` (base `v3.29.59` / `2fc561d1e257f0f1d6e1acfc4fd9e9bb75ca7168`)
**Run GitHub Actions (smoke):** [`51441456558`](https://github.com/rasanfil-source/moduloiscrizioni/actions/runs/51441456558) (43s, **✓ success**)
**Run GitHub Actions (core 100/300/1.500, n=30):** [`51442681933`](https://github.com/rasanfil-source/moduloiscrizioni/actions/runs/51442681933) (48s, **✓ success**)
**Ambiente:** Ubuntu 24.04 · PHP `8.3.38` · MariaDB `11.4.14-MariaDB-ubu2404` · WordPress `6.8.3` · seed `32960`
**Fase:** sola misurazione (nessuna modifica al codice applicativo, `main`, tag, release o ZIP).

## 1. Versioni confrontate (SHA completi verificati)

| Versione | SHA | Origine |
|---|---|---|
| `3.29.53` | `c4edfbadfb3087110cef3b5dbea7bc6b6b874fcc` | `git archive` (esclusi `src/`, `tools/`, `tests/`, `public-balance-config.json`) |
| `3.29.57` | `c2bc9978105c8a42a848212d3601a08c03c583af` | `git archive` (tag `v3.29.57`) |
| `3.29.59` | `2fc561d1e257f0f1d6e1acfc4fd9e9bb75ca7168` | `git archive` (tag `v3.29.59`) |

## 2. Risultati matrice `core` (`N = 100, 300, 1.500`, `n = 30`, `warmup = 3`)

### Confronto sintetico a `N = 1.500`

| Scenario | `.53` `p50_ms` (q) | `.57` `p50_ms` (q) | `.59` `p50_ms` (q) | `.59` `p95_ms` | Δ `.59/.57` p50 |
|---|---:|---:|---:|---:|---:|
| `L01_list_page_1` | `0.906` (3) | `0.781` (3) | `0.770` (3) | `0.805` | **−1,4%** |
| `L04_list_page_last` | `0.854` (3) | `0.914` (3) | `0.774` (3) | `0.806` | **−15,3%** |
| `L02_event_summary` | `0.839` (3) | `0.916` (3) | `0.780` (3) | `0.803` | **−14,8%** |
| `C01_room_snapshot` | `0.921` (2) | `0.945` (2) | `0.907` (2) | `0.971` | **−4,0%** |
| `C01_room_config` | `0.010` (0) | `0.010` (0) | `0.010` (0) | `0.011` | **0,0%** |

### Scalabilità `100 → 300 → 1.500` sulla `3.29.59`

| Scenario | `N = 100` `p50` (q) | `N = 300` `p50` (q) | `N = 1.500` `p50` (q) | Memoria picco |
|---|---:|---:|---:|---:|
| `L01_list_page_1` | `0.760 ms` (3) | `0.792 ms` (3) | `0.770 ms` (3) | `43.551 KB` |
| `L04_list_page_last` | `0.762 ms` (3) | `0.851 ms` (3) | `0.774 ms` (3) | `43.551 KB` |
| `L02_event_summary` | `0.842 ms` (3) | `0.848 ms` (3) | `0.780 ms` (3) | `43.551 KB` |
| `C01_room_snapshot` | `0.933 ms` (2) | `0.954 ms` (2) | `0.907 ms` (2) | `43.551 KB` |
| `C01_room_config` | `0.010 ms` (0) | `0.010 ms` (0) | `0.010 ms` (0) | `43.551 KB` |

## 3. Conclusioni e limiti metodologici

1. **Nessuna regressione sulle letture interne `3.29.59`:** `page()`, `summary()`, `snapshot()` e `config()` mantengono numero di query SQL **costante** (`3`, `3`, `2`, `0`) e memoria di picco piatta (`+0,22%` rispetto a `.57`, `+0,42%` rispetto a `.53`) passando da `100` a `1.500` partecipanti.
2. **Limite dei microbenchmark:** i tempi misurati in `51442681933` riguardano le chiamate PHP/SQL dirette (`L03_detail` ha richiesto un `reg_id` diverso/non trovato e va rieseguito insieme ai percorsi HTTP/AJAX/Playwright/Redis/EXPLAIN previsti dalla matrice completa di 19 scenari).
3. **Priorità candidate (solo analisi, nessuna patch):**
   - **P1:** Estendere il banco agli endpoint HTTP/AJAX reali (`mi_portal_management`) e al salvataggio wizard con foto (`W03`) per isolare il costo effettivo dell'upload miniature dentro transazione.
   - **P2:** Profilare `EXPLAIN` e cache Redis sulle query principali a `N = 1.500`.

## 4. Verifica di integrità del ramo

Unici file aggiunti/modificati rispetto a `v3.29.59`:
- `.github/workflows/mi-perf-32960.yml`
- `tools/audit-perf-32960/bench.php`
- `tools/audit-perf-32960/control.json`
- `tools/audit-perf-32960/run.sh`
- `docs/audit-perf-32960/Relazione.md`

**Nessuna modifica al codice applicativo del plugin.**

# Audit prestazionale 3.29.60 — Relazione (profilo smoke)

**Ramo:** `codex/audit-prestazioni-3.29.60` (base `v3.29.59` / `2fc561d1e257f0f1d6e1acfc4fd9e9bb75ca7168`)  
**Run GitHub Actions (smoke):** [`51441456558`](https://github.com/rasanfil-source/moduloiscrizioni/actions/runs/51441456558) (43s, **✓ success**)  
**Ambiente:** Ubuntu 24.04 · PHP `8.3.38` · MariaDB `11.4.14-MariaDB-ubu2404` · WordPress `6.8.3` · seed `32960`  
**Fase:** sola misurazione (nessuna modifica al codice applicativo, `main`, tag, release o ZIP).

## 1. Versioni confrontate (SHA completi verificati)

| Versione | SHA | Origine |
|---|---|---|
| `3.29.53` | `c4edfbadfb3087110cef3b5dbea7bc6b6b874fcc` | `git archive` (esclusi `src/`, `tools/`, `tests/`, `public-balance-config.json`) |
| `3.29.57` | `c2bc9978105c8a42a848212d3601a08c03c583af` | `git archive` (tag `v3.29.57`) |
| `3.29.59` | `2fc561d1e257f0f1d6e1acfc4fd9e9bb75ca7168` | `git archive` (tag `v3.29.59`) |

## 2. Risultati `smoke` (`N=300`, `n=10`, `warmup=3`)

| Versione | Scenario | `p50_ms` | `p95_ms` | `p50_q` | `p50_sql_ms` | `p50_mem_kb` |
|---|---|---:|---:|---:|---:|---:|
| `3.29.53` | `C01_room_snapshot` | `0.573` | `0.594` | `2` | `0.497` | `43364` |
| `3.29.57` | `C01_room_snapshot` | `0.642` | `0.665` | `2` | `0.544` | `43452` |
| `3.29.59` | `C01_room_snapshot` | `0.635` | `2.284` | `2` | `0.548` | `43547` |
| `3.29.53` | `C01_room_config` | `0.006` | `0.006` | `0` | `0` | `43364` |
| `3.29.57` | `C01_room_config` | `0.006` | `0.007` | `0` | `0` | `43452` |
| `3.29.59` | `C01_room_config` | `0.007` | `0.007` | `0` | `0` | `43547` |

**Nota metodologica (harness):** `L01_list_page_1` e `L04_list_page_last` hanno restituito `0.001 ms` / `0 query` perché nel banco smoke il nome metodo `MI_Management_Service::list_registrations` non esiste; vanno collegati all’endpoint effettivo `mi_portal_management` (`list_page`) nella prossima iterazione `core` prima di trarre conclusioni sull’elenco.

## 3. Osservazioni preliminari

1. **`MI_Room_Availability::snapshot()` (`N=300`):** stabilmente **2 query SQL** su tutte e tre le versioni, con mediana `0.573 ms` (`.53`) → `0.642 ms` (`.57`) → `0.635 ms` (`.59`, **−1,1%** rispetto a `.57`).
2. **`MI_Room_Availability::config()`:** `0.006–0.007 ms` e `0` query aggiuntive (cache WordPress calda).
3. **Memoria di picco:** crescita contenuta e lineare tra `.53` (`43364 KB`), `.57` (`43452 KB`) e `.59` (`43547 KB`, **+0,22%** su `.57`).
4. **Tempo CI smoke:** **43 secondi** totali (incluse 3 installazioni WordPress 6.8.3 e 3 seed da 300 partecipanti). Stima per la matrice `core` completa (100/300/1.500 × 30 campioni): **~8–12 minuti-runner**.

## 4. Verifica di integrità del ramo

Unici file aggiunti/modificati rispetto a `v3.29.59`:
- `.github/workflows/mi-perf-32960.yml`
- `tools/audit-perf-32960/bench.php`
- `tools/audit-perf-32960/control.json`
- `tools/audit-perf-32960/run.sh`
- `docs/audit-perf-32960/Relazione.md`

**Nessuna modifica al codice applicativo del plugin.**

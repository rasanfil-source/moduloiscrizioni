# Audit prestazionale 3.29.60 — Relazione validata (microbenchmark PHP/SQL)

**Ramo:** `codex/audit-prestazioni-3.29.60` (base `v3.29.59` / `2fc561d1e257f0f1d6e1acfc4fd9e9bb75ca7168`)
**Run GitHub Actions validato (`n=30`, tutte le precondizioni superate):** [`51446560663`](https://github.com/rasanfil-source/moduloiscrizioni/actions/runs/51446560663) (1m27s, **✓ success**)
**Run precedenti invalidati:** `51441456558` (smoke con metodo errato) e `51442681933` (evento non pubblicato / `event_id=0` scoperto dalle asserzioni obbligatorie di `51446052641`, più collisione `order_code` risolta in `51446257514`).
**Ambiente:** Ubuntu 24.04 · PHP `8.3.38` · MariaDB `11.4.14-MariaDB-ubu2404` · WordPress `6.8.3` · seed `32960`
**Fase:** sola misurazione (nessuna modifica al codice applicativo, `main`, tag, release o ZIP).

## 1. Versioni confrontate (SHA completi verificati)

| Versione | SHA | Origine |
|---|---|---|
| `3.29.53` | `c4edfbadfb3087110cef3b5dbea7bc6b6b874fcc` | `git archive` (esclusi `src/`, `tools/`, `tests/`, `public-balance-config.json`) |
| `3.29.57` | `c2bc9978105c8a42a848212d3601a08c03c583af` | `git archive` (tag `v3.29.57`) |
| `3.29.59` | `2fc561d1e257f0f1d6e1acfc4fd9e9bb75ca7168` | `git archive` (tag `v3.29.59`) |

## 2. Risultati validati a `N = 1.500` (`n = 30`, `warmup = 3`)

| Scenario (PHP/SQL diretto) | `.53` `p50_ms` (q) | `.57` `p50_ms` (q) | `.59` `p50_ms` (q) | `.59` `p95_ms` | `.59` `sql_ms` |
|---|---:|---:|---:|---:|---:|
| `L01_list_page_1` (`page()`) | `66.108` (22) | `66.938` (22) | `66.352` (22) | `72.757` | `24.144` |
| `L04_list_page_last` (`page()`) | `65.493` (22) | `66.506` (22) | `67.252` (22) | `72.239` | `24.477` |
| `L02_event_summary` (`summary()`) | `22.097` (5) | `22.752` (5) | `22.504` (5) | `23.580` | `2.220` |
| `L03_detail` (`detail()`) | `29.409` (11) | `29.723` (11) | `29.750` (11) | `31.013` | `6.982` |
| `C01_room_snapshot` (`snapshot()`) | `29.124` (2) | `29.220` (2) | `30.869` (2) | `32.583` | `7.360` |
| `C01_room_config` (`config()`) | `0.042` (0) | `0.040` (0) | `0.043` (0) | `0.053` | `0.000` |

## 3. Scalabilità `100 → 300 → 1.500` sulla `3.29.59`

| Scenario | `N = 100` `p50` | `N = 300` `p50` | `N = 1.500` `p50` | Rapporto `1500/100` | Memoria picco `1500` |
|---|---:|---:|---:|---:|---:|
| `L01_list_page_1` (`22 q`) | `21.083 ms` | `28.070 ms` | `66.352 ms` | **3,1×** | `49.049 KB` |
| `L04_list_page_last` (`22 q`) | `15.776 ms` | `28.244 ms` | `67.252 ms` | **4,3×** | `49.075 KB` |
| `L02_event_summary` (`5 q`) | `3.870 ms` | `6.609 ms` | `22.504 ms` | **5,8×** | `64.094 KB` |
| `L03_detail` (`11 q`) | `6.001 ms` | `9.662 ms` | `29.750 ms` | **5,0×** | `64.094 KB` |
| `C01_room_snapshot` (`2 q`) | `2.805 ms` | `6.822 ms` | `30.869 ms` | **11,0×** | `64.094 KB` |
| `C01_room_config` (`0 q`) | `0.044 ms` | `0.043 ms` | `0.043 ms` | **1,0×** | `64.094 KB` |

## 4. Scoperte principali

1. **Nessuna regressione tra `.53`, `.57` e `.59`:** a parità di taglia (`100`, `300`, `1.500`) le tre versioni hanno tempi, query (`22`/`5`/`11`/`2`/`0`) e memoria praticamente sovrapponibili.
2. **Il costo è preesistente e cresce con `N` anche su operazioni a pagina fissa (30 righe) o singolo partecipante (`L03`):**
   - `L01_list_page_1` passa da `21 ms` (`N=100`) a `66 ms` (`N=1.500`) pur mostrando solo 30 righe, perché ricalcola dati/snapshot sull’intero evento.
   - `L03_detail` (1 solo partecipante) passa da `6 ms` a `30 ms` (`22,8 ms` in PHP, `7,0 ms` in SQL).
   - `C01_room_snapshot` passa da `2,8 ms` a `30,9 ms` (**11×**), di cui `23,5 ms` in PHP e solo `7,4 ms` in SQL.
   - `L02_event_summary` fa salire il picco di memoria di **+19,3 MB** da `N=100` (`44,8 MB`) a `N=1.500` (`64,1 MB`).

## 5. Priorità candidate (solo analisi, nessuna patch applicativa)

1. **P1 — `MI_Room_Availability::snapshot()` in PHP:** a `N=1.500` spende `~23,5 ms` di elaborazione PHP (su `30,9 ms` totali) e viene richiamato indirettamente anche da elenco e dettaglio.
2. **P2 — `MI_Management_Service::detail()` (`L03`):** evitare di caricare lo snapshot completo dell’evento quando serve aprire un solo partecipante (`30 ms` a `N=1.500`).
3. **P3 — `MI_Management_Service::summary()` (`L02`):** ridurre l’allocazione di memoria (`+19,3 MB` a `N=1.500`).
4. **P4 — Completamento prove browser/HTTP/Redis/EXPLAIN/W03/concorrenza:** la matrice dei 19 scenari resta aperta per le misure end-to-end HTTP, Playwright, Redis, `EXPLAIN`, wizard con foto e contesa.

## 6. Curva completa eventi ordinari `N = 20, 50, 100` vs `300, 1.500` (Run [`51450216928`](https://github.com/rasanfil-source/moduloiscrizioni/actions/runs/51450216928))

*Dato gestionale: il 90% degli eventi reali ha meno di 100 partecipanti.*

| Scenario (`3.29.59`, `n=30`) | `N=20` `p50` | `N=50` `p50` | `N=100` `p50` | `N=300` `p50` | `N=1.500` `p50` (stress) |
|---|---:|---:|---:|---:|---:|
| `L01_list_page_1` (`22 q`) | **`11.9 ms`** | **`14.3 ms`** | **`15.4 ms`** | `20.5 ms` | `46.6 ms` |
| `L04_list_page_last` (`22 q`) | **`11.5 ms`** | **`12.6 ms`** | **`11.4 ms`** | `20.4 ms` | `48.0 ms` |
| `L02_event_summary` (`5 q`) | **`1.9 ms`** | **`2.1 ms`** | **`2.6 ms`** | `4.3 ms` | `19.3 ms` |
| `L03_detail` (`11 q`) | **`3.4 ms`** | **`3.5 ms`** | **`4.3 ms`** | `6.7 ms` | `21.7 ms` |
| `C01_room_snapshot` (`2 q`) | **`1.0 ms`** | **`1.4 ms`** | **`2.0 ms`** | `4.4 ms` | `25.5 ms` |
| `C01_room_config` (`0 q`) | `0.029 ms` | `0.028 ms` | `0.029 ms` | `0.028 ms` | `0.029 ms` |

**Conclusione gestionale:** per il 90% degli eventi (`N < 100`), tutte le operazioni PHP/SQL interne richiedono tra **`1,0 ms` e `15,4 ms`**. Non emergono colli di bottiglia che giustifichino refactoring strutturali ad alto rischio prima di un eventuale bisogno reale oltre i 300–1.500 partecipanti.

## 7. Profilazione cache `MISS` vs `HIT` e `state()` (Run [`51449723195`](https://github.com/rasanfil-source/moduloiscrizioni/actions/runs/51449723195))

| Taglia (`3.29.59`) | `miss_ms` (`miss_q`) | `hit_ms` (`hit_q`) | `state_ms` (`state_q`) | Transient `mi_read_267_*` presente |
|---|---:|---:|---:|---|
| `N = 300` | `36.235 ms` (`23`) | `29.034 ms` (`22`) | `1.195 ms` (`5`) | `false` |
| `N = 1.500` | `40.376 ms` (`24`) | `29.672 ms` (`22`) | `1.271 ms` (`5`) | `false` |

- La differenza tra `22` query (`bench.php` / `profile_cache.php`) e `10` query (`profile_sql.php`) è ora confermata sperimentalmente: **`state()` da solo costa `5` query (`1.2–1.3 ms`)**; quando `read_page()` esegue il percorso completo senza transient `mi_read_267_*`, le query salgono a **`22–24`** (`29–40 ms`).

## 7. Verifica di integrità del ramo

Unici file aggiunti rispetto a `v3.29.59`:
- `.github/workflows/mi-perf-32960.yml`
- `tools/audit-perf-32960/bench.php`
- `tools/audit-perf-32960/control.json`
- `tools/audit-perf-32960/profile_cache.php`
- `tools/audit-perf-32960/profile_sql.php`
- `tools/audit-perf-32960/run.sh`
- `docs/audit-perf-32960/Relazione.md`
- `docs/audit-perf-32960/sql.md`

**Nessuna modifica al codice applicativo del plugin.**

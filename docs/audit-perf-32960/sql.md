# Audit prestazionale 3.29.60 — Profilazione SQL, EXPLAIN e memoria incrementale

**Run GitHub Actions:** [`51447696617`](https://github.com/rasanfil-source/moduloiscrizioni/actions/runs/51447696617) (1m0s, **✓ success**)
**Artefatto:** `profile-59-1500.json` (`3.29.59`, `N = 1.500`, WordPress `6.8.3`, PHP `8.3.38`, MariaDB `11.4.14`)
**Memoria base WordPress prima delle operazioni:** `42.229 KB` (~41,2 MB)

## 1. Suddivisione tempo PHP / SQL e memoria incrementale (`N = 1.500`)

| Operazione | `total_ms` | `sql_ms` | `php_ms` | Quota PHP | Query | `mem_delta_kb` |
|---|---:|---:|---:|---:|---:|---:|
| `L01_list_page_1` (`page()`, 30 righe) | `38.047` | `2.454` | `35.593` | **93,5%** | `10` | `+152 KB` |
| `L02_event_summary` (`summary()`) | `13.771` | `1.114` | `12.657` | **91,9%** | `5` | **`+12.668 KB`** |
| `L03_detail` (`detail()`, 1 iscrizione) | `14.212` | `3.541` | `10.671` | **75,1%** | `11` | `+1.072 KB` |

## 2. Query ripetute rilevate in `L01_list_page_1`

`MI_Event_Read_Cache::state()` viene richiamato **2 volte** dentro la stessa chiamata `MI_Management_Service::page()`, raddoppiando tutte e 5 le query di stato:

| Impronta SQL normalizzata | Freq. | `ms` tot | Chiamante |
|---|---:|---:|---|
| `SELECT COUNT(*) total, COALESCE(MAX(id),?) max_id, COALESCE(SUM(workspace_revision),?) revisions, COALESCE(SUM(workspace_status<>'?'),?) pending FROM wp_mi_registrations WHERE event_id=?` | **2×** | `1.421` | `MI_Management_Service::page → MI_Event_Read_Cache::state` |
| `SELECT participant_id,driver_id,... FROM wp_mi_travel WHERE event_id=? ORDER BY participant_id` | **2×** | `0.313` | `MI_Management_Service::page → MI_Event_Read_Cache::state` |
| `SELECT * FROM wp_posts WHERE ID = ? LIMIT ?` | **2×** | `0.264` | `MI_Event_Read_Cache::state → get_post` |
| `SELECT post_id, meta_key, meta_value FROM wp_postmeta WHERE post_id IN (?) ORDER BY meta_id ASC` | **2×** | `0.240` | `MI_Event_Read_Cache::state → update_meta_cache` |
| `SELECT revision FROM wp_mi_management_state WHERE event_id=?` | **2×** | `0.216` | `MI_Management_Service::page → MI_Event_Read_Cache::state` |

## 3. Piani `EXPLAIN` principali (`N = 1.500`)

| Tabella / Query | `type` | `key` | `rows` | `Extra` | Note |
|---|---|---|---|---|---|
| `wp_posts` (`ID = ?`) | `const` | `PRIMARY` | `1` | — | Ottimale |
| `wp_postmeta` (`post_id IN (?) ORDER BY meta_id`) | `index` | `PRIMARY` | `65` | `Using where` | Usa scansione `PRIMARY` per evitare filesort su `meta_id` |
| `wp_mi_registrations` (`id = ?`) | `const` | `PRIMARY` | `1` | — | Ottimale |
| `wp_mi_registration_events` (`registration_id = ?`) | `ref` | `registration_id` | `1` | `Using where` | Ottimale |
| `wp_mi_participants` (`registration_id = ?`) | `ref` | `registration_id` | `1` | `Using where` | Ottimale |
| `wp_mi_rooms` (`event_id = ? ORDER BY code`) | `range` | `PRIMARY` | **`1500`** | `Using where` | Carica tutte le 1.500 camere anche per `L03_detail` |
| `wp_mi_participants p JOIN wp_mi_registrations r` (occupazione) | `range` / `eq_ref` | `room_occupancy` / `PRIMARY` | **`1898`** | `Using where; Using index` | Scansiona l'intero evento anche aprendo 1 sola iscrizione (`L03_detail`) |

## 4. Graduatoria rivalutata dei 5 interventi candidati (solo analisi, nessuna patch)

> **Rettifica importante sulla verifica di `MI_Event_Read_Cache::state()` (sezione A):**
> In `class-mi-management-service.php:174-177`, la **seconda** chiamata a `MI_Event_Read_Cache::state()` è una **protezione intenzionale contro modifiche concorrenti** durante la costruzione della pagina (`mi_management_changed`). Pertanto **non** va memoizzata ciecamente per l'intera richiesta.

1. **Priorità 1 — Ottimizzare `MI_Room_Availability::snapshot()` in PHP (`class-mi-room-availability.php`)**
   - *Evidenza:* scala **11×** (`2.8 → 30.9 ms`) da `N=100` a `N=1.500`, di cui `~23,5 ms` in PHP e solo `7,4 ms` in SQL.
   - *Rischio:* medio (proteggere tutti i controlli C29). *Complessità:* media.
2. **Priorità 2 — Ridurre il lavoro PHP in `MI_Management_Service::page()` (`class-mi-management-service.php`)**
   - *Evidenza:* `35.593 ms` PHP (**93,5%** del totale) per restituire 30 righe a `N = 1.500`.
   - *Rischio:* medio. *Complessità:* media.
3. **Priorità 3 — Alleggerire `MI_Management_Service::summary()` (`class-mi-management-service.php`)**
   - *Evidenza:* `+12.668 KB` (~12,4 MB) di memoria incrementale in una sola chiamata e `12.657 ms` PHP a `N = 1.500`.
   - *Rischio:* medio. *Complessità:* media.
4. **Priorità 4 — Caricamento selettivo camere in `MI_Management_Service::detail()` (`class-mi-management-service.php`)**
   - *Evidenza:* `L03_detail` legge **1.500 righe** da `wp_mi_rooms` e scansiona **1.898 righe** su `room_occupancy` anche per 1 sola iscrizione.
   - *Rischio:* medio. *Complessità:* media.
5. **Priorità 5 — Valutare solo in esperimento separato il costo di `MI_Event_Read_Cache::state()` (`class-mi-event-read-cache.php`)**
   - *Evidenza:* la doppia lettura (`5 + 5 = 10` query in `profile-59-1500.json`, `22` query in `51446560663` a seconda di cache HIT/MISS e ricostruzione) è **intenzionale** per rilevare modifiche concorrenti (`mi_management_changed`). Qualsiasi alleggerimento deve preservare il controllo di coerenza del token tra inizio e fine lettura.
   - *Rischio:* **alto** se si rimuove il doppio controllo. *Complessità:* media.

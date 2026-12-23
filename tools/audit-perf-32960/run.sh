#!/usr/bin/env bash
set -euo pipefail

OUT="${MI_PERF_OUT:-$RUNNER_TEMP/perf-out}"
mkdir -p "$OUT"
DB_HOST="127.0.0.1"
DB_PORT="33560"

echo "version,size,scenario,round,ok,ms,queries,sql_ms,mem_kb" > "$OUT/campioni.csv"

for ver in 53 57 59; do
  DB_NAME="mi_perf_${ver}"
  WP_ROOT="$RUNNER_TEMP/wp-${ver}"
  PLUGIN_SRC="$RUNNER_TEMP/baselines/plugin-${ver}"
  mysql -h "$DB_HOST" -P "$DB_PORT" -u root -e "DROP DATABASE IF EXISTS \`${DB_NAME}\`; CREATE DATABASE \`${DB_NAME}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
  mkdir -p "$WP_ROOT"
  cp -a "$RUNNER_TEMP/wp-core/." "$WP_ROOT/" 2>/dev/null || (
    cd "$WP_ROOT"
    wp core download --version=6.8.3 --quiet
    if [ ! -d "$RUNNER_TEMP/wp-core" ]; then
      mkdir -p "$RUNNER_TEMP/wp-core"
      cp -a "$WP_ROOT/." "$RUNNER_TEMP/wp-core/"
    fi
  )
  cd "$WP_ROOT"
  wp config create --dbname="$DB_NAME" --dbhost="${DB_HOST}:${DB_PORT}" --dbuser=root --dbpass='' --skip-check --quiet
  wp config set DISABLE_WP_CRON true --raw --quiet
  wp config set WP_HTTP_BLOCK_EXTERNAL true --raw --quiet
  wp core install --url="http://127.0.0.1:80${ver}" --title="Perf${ver}" --admin_user=lab --admin_email=lab@example.invalid --quiet --skip-email
  ln -s "$PLUGIN_SRC" "$WP_ROOT/wp-content/plugins/modulo-iscrizioni"
  wp plugin activate modulo-iscrizioni --quiet
  cd "$GITHUB_WORKSPACE"
  for size in 20 50 100 300 1500; do
    php tools/audit-perf-32960/bench.php "$WP_ROOT" "$ver" "$size" seed > "$OUT/seed-${ver}-${size}.json"
    php tools/audit-perf-32960/bench.php "$WP_ROOT" "$ver" "$size" measure 30 3 > "$OUT/measure-${ver}-${size}.json"
    php -r '
      $rows = json_decode(file_get_contents($argv[1]), true);
      foreach ($rows as $r) {
        echo $r["version"].",".$r["size"].",".$r["scenario"].",".$r["round"].",".$r["ok"].",".$r["ms"].",".$r["queries"].",".$r["sql_ms"].",".$r["mem_kb"]."\n";
      }
    ' "$OUT/measure-${ver}-${size}.json" >> "$OUT/campioni.csv"
  done
  php tools/audit-perf-32960/profile_sql.php "$WP_ROOT" "$ver" 300 > "$OUT/profile-${ver}-300.json"
  php tools/audit-perf-32960/profile_sql.php "$WP_ROOT" "$ver" 1500 > "$OUT/profile-${ver}-1500.json"
  php tools/audit-perf-32960/profile_cache.php "$WP_ROOT" "$ver" 300 > "$OUT/cache-${ver}-300.json"
  php tools/audit-perf-32960/profile_cache.php "$WP_ROOT" "$ver" 1500 > "$OUT/cache-${ver}-1500.json"
done

php -r '
  $lines = array_slice(file($argv[1], FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES), 1);
  $groups = [];
  foreach ($lines as $line) {
    [$ver, $size, $sc, $round, $ok, $ms, $q, $sql, $mem] = explode(",", $line);
    $groups["$ver|$size|$sc"][] = [(float)$ms, (int)$q, (float)$sql, (int)$mem, (int)$ok];
  }
  echo "version,size,scenario,n,ok_n,p50_ms,p95_ms,p50_q,p50_sql_ms,p50_mem_kb\n";
  foreach ($groups as $k => $vals) {
    [$ver, $size, $sc] = explode("|", $k);
    $n = count($vals);
    $okn = array_sum(array_column($vals, 4));
    $ms = array_column($vals, 0); sort($ms);
    $qs = array_column($vals, 1); sort($qs);
    $sq = array_column($vals, 2); sort($sq);
    $mm = array_column($vals, 3); sort($mm);
    $p50 = fn($a) => $a[(int)floor((count($a)-1)*0.5)];
    $p95 = fn($a) => $a[min(count($a)-1, (int)ceil(count($a)*0.95)-1)];
    echo "$ver,$size,$sc,$n,$okn,{$p50($ms)},{$p95($ms)},{$p50($qs)},{$p50($sq)},{$p50($mm)}\n";
  }
' "$OUT/campioni.csv" > "$OUT/riepilogo.csv"

cat > "$OUT/ambiente.json" <<JSON
{
  "php": "$(php -r 'echo PHP_VERSION;')",
  "mariadb": "$(mysql -h $DB_HOST -P $DB_PORT -u root -BN -e 'SELECT VERSION();')",
  "sha_53": "$(cat "$RUNNER_TEMP/baselines/sha-53.txt")",
  "sha_57": "$(cat "$RUNNER_TEMP/baselines/sha-57.txt")",
  "sha_59": "$(cat "$RUNNER_TEMP/baselines/sha-59.txt")",
  "seed": 32960,
  "profile": "smoke"
}
JSON
cat "$OUT/riepilogo.csv"

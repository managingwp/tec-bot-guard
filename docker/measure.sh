#!/usr/bin/env bash
# =============================================================================
# measure.sh — Run the abuser against the Docker site and measure resource
# usage, comparing baseline (plugin disabled) vs plugin-active.
#
# Usage:
#   ./measure.sh baseline   # disable plugin, run abuser, capture metrics
#   ./measure.sh plugin     # enable plugin, run abuser, capture metrics
#   ./measure.sh compare    # run both and print a comparison
#
# Metrics captured:
#   - Response time (from the abuser client)
#   - Status code distribution
#   - DB query count (via MySQL general log)
#   - Peak CPU / memory (via docker stats)
# =============================================================================

set -euo pipefail

cd "$(dirname "${BASH_SOURCE[0]}")"

WP="docker compose exec -T wordpress wp --path=/var/www/html --allow-root"
DB="docker compose exec -T db"
ABUSER="python3 ../abuser/abuser.py"
URL="http://localhost:8081"
REQUESTS="${REQUESTS:-200}"
CONCURRENCY="${CONCURRENCY:-20}"
BOT="${BOT:-googlebot}"
RESULTS_DIR="results"
mkdir -p "$RESULTS_DIR"

log()  { printf '\033[1;36m==> %s\033[0m\n' "$*"; }
warn() { printf '\033[1;33m!!  %s\033[0m\n' "$*"; }

# ---------------------------------------------------------------------------
# Plugin state control
# ---------------------------------------------------------------------------
disable_plugin() {
    log "Disabling TEC Bot Guard (baseline)..."
    # Deactivate the companion plugin (removes drop-in + mu-plugin via hooks).
    $WP plugin deactivate tec-bot-guard 2>/dev/null || true
    # Remove the drop-in and mu-plugin manually (deactivation hook may not run
    # in all cases).
    docker compose exec -T wordpress sh -c \
        'rm -f /var/www/html/wp-content/advanced-cache.php \
               /var/www/html/wp-content/mu-plugins/tec-bot-guard-mu.php \
               /var/www/html/wp-content/tec-bot-guard-cache/config.php' 2>/dev/null || true
    # Flush any cached pages.
    docker compose exec -T wordpress sh -c \
        'rm -f /var/www/html/wp-content/tec-bot-guard-cache/page-*.html' 2>/dev/null || true
}

enable_plugin() {
    log "Enabling TEC Bot Guard (plugin-active)..."
    $WP plugin activate tec-bot-guard 2>/dev/null || true
    # Re-run the seed script to reinstall drop-in/mu-plugin/config + perms.
    docker compose exec -T wordpress /usr/local/bin/tec-seed.sh >/dev/null 2>&1 || true
}

# ---------------------------------------------------------------------------
# DB query counting (MySQL general log)
# ---------------------------------------------------------------------------
start_db_log() {
    log "Enabling MySQL general query log..."
    $DB mariadb -uroot -prootpass -e \
        "SET GLOBAL general_log = 'ON'; SET GLOBAL log_output = 'TABLE';" 2>/dev/null || true
    # Clear the general log table.
    $DB mariadb -uroot -prootpass -e \
        "TRUNCATE TABLE mysql.general_log;" 2>/dev/null || true
}

count_db_queries() {
    local count
    count=$($DB mariadb -uroot -prootpass -N -e \
        "SELECT COUNT(*) FROM mysql.general_log WHERE command_type='Query';" 2>/dev/null | tr -d '\r' || echo 0)
    echo "${count:-0}"
}

stop_db_log() {
    $DB mariadb -uroot -prootpass -e \
        "SET GLOBAL general_log = 'OFF';" 2>/dev/null || true
}

# ---------------------------------------------------------------------------
# Run the abuser and capture metrics
# ---------------------------------------------------------------------------
run_abuser() {
    local label="$1"
    local outfile="$RESULTS_DIR/${label}.txt"

    log "Running abuser ($label): $REQUESTS requests, concurrency $CONCURRENCY, bot $BOT"

    # Capture peak CPU/mem during the run.
    docker stats --no-stream --format '{{.Name}} {{.CPUPerc}} {{.MemUsage}}' \
        tec-bot-guard-wp tec-bot-guard-db > "$RESULTS_DIR/${label}-stats-before.txt" 2>/dev/null || true

    start_db_log
    local q0
    q0=$(count_db_queries)

    # Run the abuser.
    $ABUSER --url "$URL" --requests "$REQUESTS" --concurrency "$CONCURRENCY" --bot "$BOT" \
        > "$outfile" 2>&1 || true

    local q1
    q1=$(count_db_queries)
    stop_db_log

    docker stats --no-stream --format '{{.Name}} {{.CPUPerc}} {{.MemUsage}}' \
        tec-bot-guard-wp tec-bot-guard-db > "$RESULTS_DIR/${label}-stats-after.txt" 2>/dev/null || true

    local queries=$(( q1 - q0 ))
    echo "DB queries during run: $queries" >> "$outfile"

    log "Results written to $outfile"
    cat "$outfile"
}

# ---------------------------------------------------------------------------
# Commands
# ---------------------------------------------------------------------------
cmd_baseline() {
    disable_plugin
    run_abuser "baseline"
}

cmd_plugin() {
    enable_plugin
    run_abuser "plugin"
}

cmd_compare() {
    cmd_baseline
    echo ""
    cmd_plugin
    echo ""
    log "=== COMPARISON ==="
    echo "Baseline:"
    grep -E "Requests/sec|Avg response|DB queries|Status codes|  4[0-9][0-9]|  2[0-9][0-9]" "$RESULTS_DIR/baseline.txt" || true
    echo ""
    echo "Plugin-active:"
    grep -E "Requests/sec|Avg response|DB queries|Status codes|  4[0-9][0-9]|  2[0-9][0-9]" "$RESULTS_DIR/plugin.txt" || true
}

case "${1:-compare}" in
    baseline) cmd_baseline ;;
    plugin)   cmd_plugin ;;
    compare)  cmd_compare ;;
    *) echo "Usage: $0 {baseline|plugin|compare}"; exit 1 ;;
esac

#!/usr/bin/env bash
# =============================================================================
# control.sh — TEC Bot Guard Docker test environment
#
# Usage:
#   ./control.sh up        build + start the stack (WordPress + MySQL)
#   ./control.sh start     start the stack
#   ./control.sh stop      stop the stack
#   ./control.sh restart   restart the stack
#   ./control.sh rebuild   rebuild images and recreate containers
#   ./control.sh seed      re-run the seed script (install plugins + 50 events)
#   ./control.sh logs      tail logs (all services)
#   ./control.sh logs wp   tail WordPress logs
#   ./control.sh status    show container status
#   ./control.sh wp <cmd>  run a WP-CLI command (e.g. ./control.sh wp post list)
#   ./control.sh login     generate a magic SSO login link (default user: admin)
#   ./control.sh login bob  generate a magic login link for user 'bob'
#   ./control.sh reset     DESTRUCTIVE: wipe DB volume + rebuild fresh
#   ./control.sh help      show this help
# =============================================================================

set -euo pipefail

cd "$(dirname "${BASH_SOURCE[0]}")"

log()  { printf '\033[1;36m==> %s\033[0m\n' "$*"; }
warn() { printf '\033[1;33m!!  %s\033[0m\n' "$*"; }
die()  { printf '\033[1;31mERROR: %s\033[0m\n' "$*" >&2; exit 1; }

cmd_up() {
    log "Building and starting the stack..."
    docker compose up -d --build
    log "Stack is up. WordPress: http://localhost:8081 (admin/admin)"
}

cmd_start() {
    log "Starting the stack..."
    docker compose up -d
}

cmd_stop() {
    log "Stopping the stack..."
    docker compose down
}

cmd_restart() {
    log "Restarting the stack..."
    docker compose restart
}

cmd_rebuild() {
    log "Rebuilding images and recreating containers..."
    docker compose up -d --build --force-recreate
}

cmd_seed() {
    log "Re-running the seed script..."
    docker compose exec wordpress /usr/local/bin/tec-seed.sh
}

cmd_logs() {
    local svc="${1:-}"
    if [ -n "$svc" ]; then
        docker compose logs -f "$svc"
    else
        docker compose logs -f
    fi
}

cmd_status() {
    docker compose ps
}

cmd_wp() {
    if [ $# -eq 0 ]; then
        die "Usage: ./control.sh wp <wp-cli-args>"
    fi
    docker compose exec wordpress wp --path=/var/www/html --allow-root "$@"
}

cmd_login() {
    local user="${1:-admin}"
    log "Generating magic SSO login link for user: $user"

    # Uses the aaemnnosttv/wp-cli-login-command package (`wp login`).
    # If the package isn't installed yet, install it and its companion plugin.
    if ! docker compose exec -T wordpress wp --path=/var/www/html --allow-root login --help >/dev/null 2>&1; then
        log "Installing wp-cli-login-command package..."
        docker compose exec -T wordpress wp --path=/var/www/html --allow-root \
            package install aaemnnosttv/wp-cli-login-command 2>&1 | tail -3
    fi

    # Ensure the companion plugin is installed and active.
    if ! docker compose exec -T wordpress wp --path=/var/www/html --allow-root \
        plugin is-active wp-cli-login-server >/dev/null 2>&1; then
        log "Installing wp-cli-login-server companion plugin..."
        docker compose exec -T wordpress wp --path=/var/www/html --allow-root \
            login install --activate 2>&1 | tail -3
    fi

    # Generate the magic login link.
    log "Magic SSO login link:"
    docker compose exec -T wordpress wp --path=/var/www/html --allow-root \
        login create "$user" --url-only 2>&1 | tail -1
}

cmd_reset() {
    warn "This will DESTRUCTIVELY wipe the database volume and rebuild fresh."
    read -r -p "Type 'yes' to continue: " confirm
    if [ "$confirm" != "yes" ]; then
        die "Aborted."
    fi
    log "Wiping DB volume and rebuilding..."
    docker compose down -v
    docker compose up -d --build
    log "Reset complete. WordPress: http://localhost:8081 (admin/admin)"
}

cmd_help() {
    sed -n '2,20p' "$0"
}

case "${1:-help}" in
    up)      cmd_up ;;
    start)   cmd_start ;;
    stop)    cmd_stop ;;
    restart) cmd_restart ;;
    rebuild) cmd_rebuild ;;
    seed)    cmd_seed ;;
    logs)    cmd_logs "${2:-}" ;;
    status)  cmd_status ;;
    wp)      shift; cmd_wp "$@" ;;
    login)   cmd_login "${2:-admin}" ;;
    reset)   cmd_reset ;;
    help|-h|--help) cmd_help ;;
    *) die "Unknown command: $1 (try ./control.sh help)" ;;
esac

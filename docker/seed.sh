#!/bin/bash
# TEC Bot Guard test environment seed script.
# Installs WordPress (if needed), activates plugins, installs the companion
# plugin's drop-in + mu-plugin, and creates 50 events spread across a wide
# date range (default ±12 months, so the ±6-month date window is covered).
#
# Idempotent: safe to run multiple times.

set -e

WP="wp --path=/var/www/html --allow-root"

echo "=== TEC Bot Guard seed script ==="

# 1. Install WordPress if not already installed.
if ! $WP core is-installed 2>/dev/null; then
    echo "Installing WordPress..."
    $WP core install \
        --url="http://localhost:8081" \
        --title="TEC Bot Guard Test" \
        --admin_user="admin" \
        --admin_password="admin" \
        --admin_email="admin@example.com" \
        --skip-email
else
    echo "WordPress already installed."
fi

# 2. Activate the TEC plugins.
echo "Activating The Events Calendar plugins..."
$WP plugin activate the-events-calendar event-tickets event-tickets-plus 2>/dev/null || \
    echo "Note: some TEC plugins may not be present; continuing."

# 2b. Ensure pretty permalinks so TEC's /events/... URLs actually resolve.
#     With plain permalinks, /events/month/2025-08/ falls through to the home
#     page (HTTP 200) and the drop-in caches that — a confusing stale cache.
if [ "$($WP option get permalink_structure 2>/dev/null)" != "/%postname%/" ]; then
    echo "Setting pretty permalinks (/%postname%/)..."
    $WP option update permalink_structure '/%postname%/'
fi

# 3. Activate the companion plugin.
echo "Activating TEC Bot Guard..."
$WP plugin activate tec-bot-guard 2>/dev/null || \
    echo "Note: tec-bot-guard plugin not found; continuing."

# 4. Install the drop-in and mu-plugin via the companion plugin's Activator.
#    The plugin's activation hook should have done this, but ensure it.
echo "Ensuring drop-in and mu-plugin are installed..."
if [ -f /var/www/html/wp-content/plugins/tec-bot-guard/tec-bot-guard.php ]; then
    # Re-run activation to (re)install drop-in/mu-plugin/config.
    $WP plugin deactivate tec-bot-guard 2>/dev/null || true
    $WP plugin activate tec-bot-guard 2>/dev/null || true
fi

# 5. Ensure the cache directory is writable by the web server (www-data).
#    The drop-in's output-buffer callback runs as www-data and must be able
#    to write page cache files.
echo "Ensuring cache directory permissions..."
if [ -d /var/www/html/wp-content/tec-bot-guard-cache ]; then
    chown -R www-data:www-data /var/www/html/wp-content/tec-bot-guard-cache
    chmod -R 0755 /var/www/html/wp-content/tec-bot-guard-cache
fi

# 5b. Ensure the log directory (outside the web root) is writable by the
#     web server. The logger writes as www-data.
echo "Ensuring log directory permissions..."
if [ -d /var/www/tec-bot-guard-logs ]; then
    chown -R www-data:www-data /var/www/tec-bot-guard-logs
    chmod -R 0755 /var/www/tec-bot-guard-logs
fi

# 5. Seed 50 events across a wide date range if not already present.
#    Prefer the plugin's seed-events command (idempotent, wide ±12-month
#    spread); fall back to the inline loop when the plugin is not active.
#    Note: wp post list --format=count is NOT reliable here — TEC's query
#    filters hide past events — so count via wp_count_posts instead.
if $WP plugin is-active tec-bot-guard 2>/dev/null; then
    echo "Seeding events via wp tec-bot-guard seed-events (wide date range)..."
    $WP tec-bot-guard seed-events --count=50 --months=12
else
    echo "tec-bot-guard not active; using inline seed loop."
    EVENT_COUNT=$($WP eval 'echo wp_count_posts("tribe_events")->publish;' 2>/dev/null || echo 0)
    echo "Current event count: $EVENT_COUNT"

    if [ "$EVENT_COUNT" -lt 50 ]; then
        echo "Seeding 50 events..."
        for i in $(seq 1 50); do
            # Spread events across the past and future months.
            OFFSET_DAYS=$(( (i - 25) * 3 ))
            START_DATE=$(date -d "+${OFFSET_DAYS} days" +%Y-%m-%d 2>/dev/null || date -v+${OFFSET_DAYS}d +%Y-%m-%d)
            END_DATE=$(date -d "+$((OFFSET_DAYS + 1)) days" +%Y-%m-%d 2>/dev/null || date -v+$((OFFSET_DAYS + 1))d +%Y-%m-%d)

            $WP post create \
                --post_type=tribe_events \
                --post_title="Test Event $i" \
                --post_status=publish \
                --post_content="This is test event number $i for the TEC Bot Guard test environment." \
                --meta_input="{
                    \"_EventStartDate\": \"$START_DATE 10:00:00\",
                    \"_EventEndDate\": \"$END_DATE 12:00:00\",
                    \"_EventStartDateUTC\": \"$START_DATE 10:00:00\",
                    \"_EventEndDateUTC\": \"$END_DATE 12:00:00\",
                    \"_EventTimezone\": \"UTC\",
                    \"_EventDuration\": 7200
                }" >/dev/null
        done
        echo "Seeded 50 events."
    else
        echo "Events already present; skipping seed."
    fi
fi

# 6. Flush rewrite rules so the /events/ URLs resolve.
echo "Flushing rewrite rules..."
$WP rewrite flush --hard 2>/dev/null || true

# 7. Ensure an "Events" nav-menu item points to the events archive (/events/).
#    Idempotent: finds or creates the menu, and only adds the item if no item
#    already targets the events archive URL. Pure WP setup, independent of the
#    companion plugin's active state.
echo "Ensuring Events nav-menu item..."
SITE_URL=$($WP option get siteurl 2>/dev/null || echo "http://localhost:8081")
EVENTS_URL="${SITE_URL%/}/events/"

# Find an existing "Events" menu, or create one.
MENU_ID=$($WP menu list --fields=term_id,name --format=csv 2>/dev/null | awk -F, 'NR>1 && $2=="Events" {print $1; exit}')
if [ -z "$MENU_ID" ]; then
    MENU_ID=$($WP menu create "Events" --porcelain 2>/dev/null || true)
fi

if [ -n "$MENU_ID" ]; then
    # Only add the item if no existing item already points at the events URL.
    if ! $WP menu item list "$MENU_ID" --fields=url --format=csv 2>/dev/null | grep -qF "$EVENTS_URL"; then
        $WP menu item add-custom "$MENU_ID" "Events" "$EVENTS_URL" >/dev/null 2>&1 && \
            echo "Added 'Events' menu item -> $EVENTS_URL" || \
            echo "Note: could not add 'Events' menu item."
    else
        echo "'Events' menu item already present; skipping."
    fi
else
    echo "Note: could not create 'Events' nav menu."
fi

echo "=== Seed complete ==="

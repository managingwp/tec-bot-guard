#!/bin/bash
# TEC Bot Guard test environment entrypoint.
# Runs the default WordPress entrypoint, then installs/activates plugins and
# seeds events on first boot.

set -e

# Run the default WordPress docker-entrypoint with the original args.
# The official image's entrypoint is at /usr/local/bin/docker-entrypoint.sh.
if [ -f /usr/local/bin/docker-entrypoint.sh ]; then
    /usr/local/bin/docker-entrypoint.sh apache2-foreground &
    WP_PID=$!
else
    echo "ERROR: docker-entrypoint.sh not found" >&2
    exit 1
fi

# Wait for WordPress to be ready.
echo "Waiting for WordPress to become ready..."
for i in $(seq 1 60); do
    if wp --path=/var/www/html core is-installed --allow-root >/dev/null 2>&1; then
        echo "WordPress is installed."
        break
    fi
    sleep 2
done

# Run the seed/install script (idempotent).
/usr/local/bin/tec-seed.sh || echo "Seed script reported an issue (continuing)."

# Keep Apache running in the foreground.
wait $WP_PID

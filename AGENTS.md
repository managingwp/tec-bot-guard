# AGENTS.md

Guidance for AI coding agents working in this repository.

## Project Overview

This repository contains a **companion WordPress plugin** for The Events Calendar (TEC) suite. Its purpose is to **reduce server resource usage** caused by AI bots and scraping bots hammering dynamic, query-string-driven event archive URLs (e.g. `/events/list/?tribe-bar-date=...`, `/?post_type=tribe_events&eventDisplay=day&paged=2&eventDate=...`).

The plugin must intercept, cache, rate-limit, or fully disable these dynamic requests **before** WordPress boots the full request lifecycle, so that bot traffic never reaches the expensive dynamic rendering path.

## Repository Layout

```
.
├── AGENTS.md          # This file
├── README.md          # Docs doorway, quick start, generated docs index
├── release.sh         # Builds dist/tec-bot-guard-<version>.zip (version auto-detected)
├── docs/              # Docusaurus docs content
│   ├── getting-started/       # Installation and configuration
│   ├── guides/                # How layers work, caching, date window, logging, tag filter, server-side config
│   ├── commands/              # WP-CLI reference
│   ├── reference/             # Settings, actions, headers, hooks
│   ├── contributing/          # Development and load testing
│   └── history/               # Changelog, research, results, Calendar Crawl Guard analysis, plan index
├── website/           # Docusaurus 3 site (reads ../docs via docs.path)
├── scripts/           # check-docs-site.sh documentation gate
├── plans              # Gitignored symlink to external shared PGF plans directory
├── .github/workflows/ # GitHub Pages docs deploy
├── docker/            # Local dev/test environment (WordPress + 50 seeded events)
│   ├── docker-compose.yml     # WordPress (port 8081) + MariaDB
│   ├── Dockerfile             # WordPress 6.7 + WP-CLI
│   ├── entrypoint.sh          # Boots WP then runs seed script
│   ├── seed.sh                # Installs plugins + seeds 50 events
│   ├── control.sh             # up/start/stop/rebuild/seed/logs/wp/reset
│   ├── measure.sh             # baseline vs plugin-active measurement
│   └── results/               # Raw measurement data
├── abuser/            # Bot/scraper simulation client (load generator)
│   └── abuser.py              # Python load generator (burst + measure modes)
├── plugins/           # Upstream TEC plugins (reference only, do NOT edit)
│   ├── event-tickets/
│   ├── event-tickets-plus/
│   └── the-events-calendar/
└── tec-bot-guard/     # Our plugin (target of this project)
    ├── tec-bot-guard.php      # Main plugin file (header + bootstrap)
    ├── src/
    │   ├── autoload.php       # PSR-4 autoloader (TEC_Bot_Guard\ → src/)
    │   ├── Plugin.php         # Singleton bootstrap
    │   ├── Settings.php       # Settings page + options
    │   ├── Activator.php      # Activation/deactivation (installs drop-in/mu-plugin)
    │   ├── Bot_Detector.php   # UA detection + URL classification
    │   ├── Blocker.php        # Blocks bots on template_redirect
    │   ├── Cache.php          # File-based page cache + config writer
    │   ├── Cache_Invalidator.php # Flushes cache on event changes
    │   └── Cli.php            # WP-CLI commands
    ├── dropin/advanced-cache.php   # Self-contained drop-in (Layer 1)
    ├── mu-plugin/tec-bot-guard-mu.php # Self-contained rate limiter (Layer 2)
    ├── tests/                 # PHPUnit tests
    ├── lang/                  # i18n (.pot template)
    ├── readme.txt, changelog.md, composer.json, phpunit.xml
```

### `plugins/` — Upstream reference (READ-ONLY)

The `plugins/` folder contains the actual The Events Calendar plugins:

- `the-events-calendar/` — main events plugin (v6.17.2)
- `event-tickets/` — tickets/RSVP plugin (v5.29.2.1)
- `event-tickets-plus/` — premium tickets add-on

**These are upstream vendor code. Do NOT modify them.** They exist here so we can:
- Reference the exact URL structures and query args the bots hit.
- Understand TEC's rewrite rules, template hooks, and caching APIs.
- Test our companion plugin against the real plugin suite.

## The Problem (from real access logs)

Bots generate unbounded dynamic URLs that each trigger a full WordPress bootstrap + TEC query:

- `GET /events/list/?tribe-bar-date=2024-04-09` (Googlebot)
- `GET /?post_type=tribe_events&eventDisplay=day&paged=2&eventDate=2025-07-23` (Baiduspider)
- `GET /events/list/page/2/?tribe-bar-date=2023-12-07&outlook-ical=1`
- `GET /robots.txt` (Bytespider)
- `GET /` (Better Stack uptime bot)

Each request forces WordPress to run the full init, load TEC, and run a fresh DB query — even when the bot is just probing. The goal is to serve these cheaply (cache) or not at all (block/rate-limit) **without** paying the full WordPress init cost.

## Key Design Constraint

> **Rate limiting alone still costs resources** — WordPress must boot the full init before any PHP-level limiter runs.

Therefore the solution must push the decision **as early as possible** in the request path. Candidate layers, in order of "cheapest first":

1. **Web server / reverse proxy layer** (nginx/OpenLiteSpeed/Cloudflare) — block/cache before PHP runs. Cheapest, but outside the plugin's control.
2. **`mu-plugins` early hook** — a must-use plugin hooked on `plugins_loaded` or earlier can short-circuit before TEC loads. Still boots WP core, but avoids TEC + DB.
3. **`advanced-cache.php` drop-in** — runs before WP core fully loads; can serve cached responses or short-circuit. This is the standard WordPress "page cache" hook point.
4. **Plugin-level** — full WP + TEC init already happened; only useful for caching/rate-limit *within* the dynamic path.

The companion plugin should implement the deepest layers it can (drop-in / mu-plugin) and degrade gracefully.

## Final Architecture (implemented)

The plugin implements three protection layers, ordered cheapest-first:

1. **Layer 1 — `advanced-cache.php` drop-in** (`dropin/advanced-cache.php`):
   - Runs before WordPress core fully loads.
   - Reads a config file written by the plugin (`wp-content/tec-bot-guard-cache/config.php`).
   - Serves cached HTML for protected URLs and `exit()`s — no WP boot.
   - Otherwise sets up an output buffer to capture and cache the rendered page.
   - **Self-contained** (no WP functions — they aren't loaded yet).

2. **Layer 2 — mu-plugin** (`mu-plugin/tec-bot-guard-mu.php`):
   - Runs on `plugins_loaded` before TEC loads.
   - Rate-limits by IP + URL pattern using transients (429 with `Retry-After`).
   - **Self-contained** — reads options directly from the DB.

3. **Layer 3 — plugin-level** (`src/Blocker.php`):
   - On `template_redirect`, blocks known bots on protected URLs (403/410/429).
   - Disables `ical`/`outlook-ical` exports (410).
   - Optional JS proof-of-work challenge mode.

**Layer 0 (server-side)** is documented in `docs/guides/server-side-config.md` as a
recommended complement (nginx/OpenLiteSpeed/Cloudflare) — it blocks bots before
PHP runs, which the plugin cannot do.

### Key implementation notes

- The drop-in and mu-plugin are **self-contained** because they run before the
  plugin's classes load. They read a config file / options directly.
- The drop-in config is written by `Cache::write_config()` on activation and
  settings change.
- The mu-plugin reads the raw `tec_bot_guard_options` option, so the plugin
  **persists defaults on activation** (otherwise the mu-plugin has no patterns).
- Cache invalidation hooks `save_post_tribe_events` (and trash/delete) to flush.

## Lessons Learned

- **`WP_CACHE` must be enabled** for the drop-in to load. In Docker, set it via
  `WORDPRESS_CONFIG_EXTRA` (the plugin can't edit wp-config.php in a container).
- **Cache dir permissions**: the drop-in's output-buffer callback runs as the
  web server user, so the cache dir must be writable by that user (chown to
  www-data in Docker).
- **`tribe-bar-date` is a raw GET param**, not a WP query var — match on
  `$_GET`/`$_REQUEST`.
- **TEC's HTML cache is Month-only by default**; List/Day are not cached.
- **Rate limiting only triggers on uncached requests** — the drop-in serves
  cached 200s first, which is the correct layered behavior.
- **Bot blocking at `template_redirect` still boots WP+TEC** — for maximum
  savings, add a server-side (Layer 0) rule to block bots before PHP.

## Coding Conventions

- **Language:** PHP 7.4+ (match upstream TEC minimums), WordPress 6.7+.
- **Plugin header:** follow the TEC style (see `plugins/the-events-calendar/the-events-calendar.php`).
- **Namespacing:** prefix everything with a unique slug, e.g. `TEC_Bot_Guard`. Avoid generic names.
- **Text domain:** use a dedicated text domain (e.g. `tec-bot-guard`).
- **No direct DB writes in hot path.** Use transients/object cache for rate-limit counters.
- **Escape/sanitize** all output and input per WordPress standards.
- **Never edit `plugins/`.** All work happens in `tec-bot-guard/`, `docker/`, and `abuser/`.

## Development Workflow

- **Commit and push after every meaningful change** (one commit per phase/feature).
- Keep `PLAN.md` checkboxes in sync with actual progress.
- After any code change, run the Docker test environment and the abuser client to validate behavior.
- Prefer small, reviewable commits over large monolithic ones.

## Testing / Validation Environment

- **`docker/`** — a Docker Compose stack that boots a default WordPress site and seeds **50 events** (via WP-CLI or a seed script) so the dynamic event URLs actually resolve.
- **`abuser/`** — a client that mimics the abuser: fires many concurrent requests at the same dynamic URL patterns seen in the logs, so we can measure resource usage before/after.

## Measuring Success

The goal is to **limit server resource usage** from these dynamic requests. Validate with:

- CPU / memory / DB query counts during an abuser run.
- Response time and cache hit ratio for the dynamic URLs.
- Confirmed that bots get blocked/cached responses without full WP+TEC init.

## Useful Reference Points in `plugins/`

- TEC rewrite rules & query vars: `plugins/the-events-calendar/src/Tribe/`
- TEC template/archive rendering: `plugins/the-events-calendar/src/views/`
- TEC caching utilities: search for `tribe_cache`, `transient`, `wp_cache_` in `plugins/the-events-calendar/src/`
- Event post type registration: `tribe_events` (see `plugins/the-events-calendar/src/Tribe/`)

## Guardrails

- **Do not** modify anything under `plugins/`.
- **Do not** run destructive commands against the Docker DB without confirmation.
- **Do not** hardcode any client or production domain into the plugin — make it configurable.
- Keep the plugin **opt-in / configurable** so it can be disabled if it interferes with legitimate SEO.

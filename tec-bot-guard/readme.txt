=== TEC Bot Guard ===
Contributors: managingwp
Tags: events, the-events-calendar, bots, caching, rate-limit, security
Requires at least: 6.7
Tested up to: 6.7
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Companion plugin for The Events Calendar that limits server resource usage from AI and scraping bots hitting dynamic event archive URLs.

== Description ==

TEC Bot Guard is a companion plugin for The Events Calendar (TEC) that reduces
server resource usage caused by AI bots and scraping bots hammering dynamic,
query-string-driven event archive URLs (e.g. `/events/list/?tribe-bar-date=...`,
`/?post_type=tribe_events&eventDisplay=day&paged=2&eventDate=...`).

It works by pushing the block/cache/rate-limit decision as early as possible in
the WordPress request path:

* **advanced-cache.php drop-in** — serves cached HTML before WordPress core fully loads.
* **mu-plugin** — blocks known bots and rate-limits before TEC loads.
* **Plugin-level** — enables TEC's built-in HTML cache for List and Day views.

== Features ==

* Blocks known AI/scraping bot user-agents on dynamic event URLs.
* Serves cached pages before WordPress boots (advanced-cache.php drop-in).
* Rate-limits requests per IP (429 with Retry-After).
* **Date window (canonical window)** — rejects calendar dates outside a
  configurable window (default: current month ±6 months) with 410 Gone,
  collapsing the infinite date tree crawlers walk. Enforceable at any layer
  (mu-plugin / Blocker / drop-in), scoped to bots only or all requests.
* **Cache headers on rejects** — sends Cache-Control / Expires on 403/410
  rejections so a front cache (nginx, Cloudflare, Varnish) serves repeat bot
  hits without PHP.
* **Cache hints on cached pages** — cached calendar pages carry
  Cache-Control / Expires `<meta http-equiv>` tags in the HTML, and drop-in
  cache hits send Cache-Control / Expires / Last-Modified HTTP headers and
  answer If-Modified-Since with 304 Not Modified (saves bandwidth for
  re-crawling bots). Both independently toggleable on the Caching tab.
* **iCal / Outlook exports** — dedicated iCal tab with a block-scope option:
  `off` (allow all), `bots` (block bots only), or `all` (block everyone,
  default) on the `?ical=1` / `?outlook-ical=1` endpoints (410 Gone).
* **Performance tab** — front-end tag filter option (`off` / dropdown form /
  AJAX autocomplete) that replaces TEC's per-tag canonical URL building (~2
  database queries per tag) with a single-query filter, rendered via the
  `[tec_bot_guard_tag_filter]` shortcode. When enabled, existing per-tag
  links are also short-circuited so they skip the per-tag queries.
* **Potential Issues section** on the General tab — warns when the site has
  more than 100 tags and the improved tag filter is off (with the exact
  query math), and confirms when the filter is active.
* Optional JS proof-of-work challenge mode.
* **Request logging** — opt-in JSONL log of every protected-URL request and
  what the plugin did with it (cache hit/miss/stored, rate-limited, blocked,
  challenged, iCal disabled, passed). Stored in an auto-detected folder
  **outside the WordPress root**; buffered in memory and written once per
  request so it never slows the site. Viewable in a dedicated **Logs tab** on
  the settings page (filter, paginate, auto-refresh, clear).
* Configurable protected URL patterns and bot user-agent list.
* mu-plugin status bar on the General tab of the settings page (Active /
  Outdated / Not installed).
* **Detected TEC slugs** on the General tab — the Events URL slug and Single
  event URL slug are read from The Events Calendar settings and shown with
  preview links; the example out-of-window URLs and default protected
  patterns follow custom slugs (e.g. `/calendar/`) instead of hardcoded
  `events`.
* **Tabbed settings page** — General / Bot Blocking / Caching / Date Window /
  Rate Limiting / iCal / Advanced / Performance tabs, with a no-JS fallback
  (all sections shown).
* WP-CLI commands for status, cache flush, IP blocking, and log management.

== Installation ==

1. Upload the `tec-bot-guard` folder to `/wp-content/plugins/`.
2. Activate the plugin through the Plugins screen.
3. Configure under the TEC Bot Guard menu.

== Frequently Asked Questions ==

= Does this hurt SEO? =

No. The Events Calendar already adds a `noindex` directive to dated List view
URLs (`?tribe-bar-date`), so blocking or caching them does not affect indexing.
You can allow Googlebot specifically via the settings.

= What is the advanced-cache.php drop-in? =

It is a WordPress "page cache" hook point that runs before WordPress core fully
loads. TEC Bot Guard uses it to serve cached HTML for protected URLs without
booting WordPress, saving significant server resources.

= How do I flush the cache? =

Use the WP-CLI command: `wp tec-bot-guard flush-cache`. The cache is also
flushed automatically whenever an event is created, updated, or deleted, and
on plugin (re)activation.

= Are pages cached for logged-in users? =

No. The drop-in detects WordPress auth cookies (`wordpress_logged_in_*`,
`wp-postpass`) and never serves or caches pages for logged-in users, so the
admin bar and personalized content never leak into the page cache. If you
upgraded from an earlier version, deactivate and reactivate the plugin to
update the installed drop-in and flush any stale entries.

= How does request logging work? =

Request logging is **disabled by default** — enable it on the TEC Bot Guard
settings page (Advanced tab → Request Logging). Every request to a protected
TEC URL is logged
as JSON Lines (one JSON object per line) with the action taken: `cache_hit`,
`cache_miss`, `cache_stored` (drop-in), `rate_limited` (mu-plugin), `blocked`,
`challenge`, `ical_disabled`, or `passed` (plugin).

The log lives in an **auto-detected folder outside the WordPress root** (a
sibling of the web root, e.g. `/var/www/tec-bot-guard-logs`), so it is never
web-accessible. If that location is not writable, the plugin falls back to
`wp-content/tec-bot-guard-logs` with `.htaccess` protection.

For performance, entries are **buffered in memory and written once per
request** with a single append (no locking, no fsync) — logging has
negligible impact on response time. The log is informational only: it is
never read back for enforcement decisions. It rotates at the configured max
size (default 5 MB, 5 files kept).

View entries in the **Logs tab** on the settings page (filter by action,
paginate, auto-refresh every 5 s, clear), or via WP-CLI:

    wp tec-bot-guard log status
    wp tec-bot-guard log path
    wp tec-bot-guard log tail --lines=50
    wp tec-bot-guard log clear

Entries include IP and user-agent for rate-limit forensics; the
`tec_bot_guard_log_data` filter lets you redact or remove fields before they
are written.

== Changelog ==

= 1.0.0 =
* Initial public release: early bot blocking, drop-in page caching, rate limiting, date-window enforcement, iCal/Outlook blocking, settings tabs, WP-CLI, request logging, tag filter, tests and docs.

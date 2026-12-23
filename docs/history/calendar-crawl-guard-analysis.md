---
title: Calendar Crawl Guard analysis
description: How the Calendar Crawl Guard plugin handles calendar crawlers, and what TEC Bot Guard borrowed from it.
---

> Analysis of `plugins/calendar-crawl-guard-main/` (v1.0.0, by Shawn DeWolfe / Web321 Marketing Ltd.)
> Companion plugin for **The Events Calendar (TEC)** and **All-in-One Event Calendar (AI1EC)**.

## 1. What It Does

Event calendars generate a near-infinite URL space: every view (month/day/week/list/photo/map) can be combined with almost any date, and each view renders prev/next links — so crawlers can walk forward and backward through dates indefinitely. Each of those URLs is a distinct, usually empty, dynamic page that fires PHP and queries the database.

**Calendar Crawl Guard** intercepts these requests **early in the request lifecycle — at `parse_request`, before the main query runs** — and applies one of three responses:

| Response | Used for |
|---|---|
| **301 redirect** | Alternate-but-equivalent paths with a clear canonical target (duplicate query strings, alternate presentation views, recurring-event instance permalinks) |
| **410 Gone** (or 404) | The infinite date tree — calendar dates outside a configurable window (default: current month ±6 months). 410 tells crawlers to drop the URL permanently |
| **403 Forbidden** (optional) | Known bad bots, matched by user-agent |

It also **feeds indexing authority** to canonical pages via `rel=canonical` tags, `noindex` hints on non-primary views, and targeted `robots.txt` Disallow rules.

## 2. File Layout

```
calendar-crawl-guard-main/
├── calendar-crawl-guard.php        # Main plugin file: constants, requires, bootstrap
├── uninstall.php                   # Opt-in cleanup (only if delete_on_uninstall)
├── assets/
│   ├── admin.css / admin.js        # Settings page styling + "Test a URL" AJAX
│   └── images/
└── includes/
    ├── class-ccg-interceptor.php   # Request interceptor + provider-agnostic decision engine
    ├── class-ccg-provider-tec.php  # TEC request normalizer (provider)
    ├── class-ccg-provider-ai1ec.php# AI1EC request normalizer (provider)
    ├── class-ccg-settings.php      # Options schema, Settings API, admin page
    ├── class-ccg-seo.php           # Canonical tags, noindex hints, robots.txt rules
    ├── class-ccg-logger.php        # Optional MySQL request logging
    ├── class-ccg-activator.php     # Activation: docs page + log table lifecycle
    ├── class-ccg-docs.php          # Auto-generated documentation page content
    └── class-ccg-cli.php           # WP-CLI commands (test / scan / providers)
```

## 3. Bootstrap Flow

```mermaid
flowchart TD
    A[Plugin loaded] --> B[Define constants CCG_*]
    B --> C[Require all includes/ classes]
    C --> D{WP-CLI?}
    D -->|yes| E[Register wp ccg commands]
    D -->|no| F[Register activation/deactivation hooks]
    E --> F
    F --> G[plugins_loaded priority 20]
    G --> H[CCG_Settings::hooks - admin screen always loads]
    H --> I{Any supported calendar active?}
    I -->|no| J[Admin notice: rules dormant]
    I -->|yes| K[CCG_Interceptor + CCG_SEO instantiated with saved options]
    K --> L[Interceptor hooks parse_request priority 1]
    K --> M[SEO hooks wp_head / robots_txt]
```

Key points:

- **`plugins_loaded` at priority 20** — deliberately after TEC/AI1EC have loaded, so calendar detection and slug lookups work.
- **Calendar detection** is duck-typed: `ccg_is_tec_active()` checks for `Tribe__Events__Main` / `tribe_get_option`; `ccg_is_ai1ec_active()` checks for `AI1EC_VERSION`, `Ai1ec_Calendar_Controller`, or the `ai1ec_event` post type.
- **If no supported calendar is active**, the settings screen still loads but the interceptor/SEO layers never hook — rules stay dormant.
- **Slugs are never hardcoded**: `ccg_events_slug()` / `ccg_single_slug()` read TEC's configurable `eventsSlug` / `singleEventSlug` options.

## 4. The Provider Pattern (Normalized Context)

The core design idea: **one provider per calendar plugin**, each normalizing a request into a common "context" array. The decision engine (`evaluate()`) is provider-agnostic — the same engine powers the live `parse_request` hook, the admin "Test a URL" tool, and the WP-CLI tester.

### The context vocabulary

| Key | Meaning |
|---|---|
| `is_match` | Is this a managed calendar request at all? |
| `provider` | `tec` or `ai1ec` |
| `is_single` | Single event page (real content — always kept) |
| `is_recurring` | Recurring instance permalink (date suffix or `/all/`) |
| `is_feed` | iCal / export / feed request |
| `view` | Normalized view name (see table below) |
| `date` | Effective `YYYY-MM` or `YYYY-MM-DD` (empty = "current") |
| `cat` | Category slug / `cat_ids` |
| `url` / `path` / `query` | Rebuilt request URL, path, and parsed query params |
| `has_pretty` | Whether pretty permalinks are active |
| `ua` | Sanitized user agent |
| `primary_archive` | Canonical archive URL (list view, current) |
| `primary_view` | Canonical URL for the same scope (preserves category) |
| `base_event` | Base event URL for recurring instances |

### Normalized view vocabulary

| Normalized | TEC | AI1EC | Handling |
|---|---|---|---|
| `month` | month | month | date-checked |
| `day` | day | oneday | date-checked |
| `week` | week | week | date-checked |
| `list` | list / upcoming / past | agenda | **primary (kept)** |
| `photo` | photo | posterboard | redirected to primary |
| `map` | map | stream | redirected to primary |

### TEC provider specifics

- Reads WP query vars: `post_type`, `eventDisplay`, `eventDate`, `tribe_events_cat`, `tribe_events`, `name`, `ical`, `feed`, plus the raw `outlook-ical` GET param.
- Matches path segments against the events slug and single-event slug (e.g. `/events/2031-05/`, `/event/slug/2025-07-23/`, `/event/slug/all/`).
- Recurring detection: single event + `eventDate` set, or `view === 'all'`, or a date/`all` tail segment.
- Canonical targets built from TEC's own helpers (`tribe_get_listview_link()`, `tribe_get_gridview_link()`) with `home_url()` fallbacks.

### AI1EC provider specifics

- AI1EC drives a single "calendar page" via navigation query params: `action` (view), `exact_date`, `month_offset` / `week_offset` / `oneday_offset` / `page_offset`.
- Detects the calendar page from `ai1ec_settings.calendar_page_id` (best effort).
- **Date resolution**: `exact_date` (normalized from `YYYY-MM-DD`, unix timestamp, or `m-d-Y`) or derived from the offset params — so deep prev/next navigation falls outside the window and gets rejected.
- Feed detection: `action` containing "export", or `plugin=all-in-one-event-calendar`.

## 5. The Decision Engine (`CCG_Interceptor::evaluate()`)

Evaluated in this exact order — first match wins:

```mermaid
flowchart TD
    A[Request context] --> B{Plugin enabled?}
    B -->|no| ALLOW
    B -->|yes| C{is_match?}
    C -->|no| ALLOW
    C -->|yes| D{Bad user-agent?<br/>enable_403 on}
    D -->|yes| REJECT[403 Forbidden]
    D -->|no| E{is_single?}
    E -->|yes| F{Recurring instance?<br/>recurring_redirect on}
    F -->|yes| REDIRECT[301 to base_event]
    F -->|no| ALLOW[Allow - single event]
    E -->|no| G{is_feed?}
    G -->|yes| H{allow_feeds?}
    H -->|yes| ALLOW
    H -->|no| REJECT2[410/404/403 per feed_status]
    G -->|no| I{View in redirect_views?<br/>photo/map}
    I -->|yes| J{primary_view exists?}
    J -->|yes| REDIRECT2[301 to primary view]
    J -->|no| REJECT3[410]
    I -->|no| K{Date-checked view<br/>or explicit date?}
    K -->|yes| L{date_in_window?<br/>±window_months}
    L -->|no| M{out_of_window_status}
    M -->|301| REDIRECT3[301 to primary archive]
    M -->|410/404| REJECT4[410/404]
    L -->|yes| N{reject_querystrings?<br/>pretty permalinks only}
    N -->|yes| O{Strip params present?}
    O -->|yes| REDIRECT4[301 to stripped URL]
    O -->|no| ALLOW2[Allow - canonical / in-window]
    N -->|no| ALLOW2
```

### Decision rules in detail

1. **Plugin disabled** → allow everything.
2. **Not a managed calendar request** → allow (the plugin only ever touches calendar URLs).
3. **Bad user-agent** (optional) → 403. Case-insensitive substring match against a newline-separated block list.
4. **Single events** → always allowed (real content). Only *recurring instance* permalinks (per-date or `/all/`) get 301'd to the base event, and only if `recurring_redirect` is on.
5. **Feeds** → allowed by default; if disabled, rejected with 410/404/403.
6. **Alternate presentation views** (`photo`, `map`) → 301 to the primary (list) view of the same scope, preserving category. If no canonical target exists → 410.
7. **Date-tree views / explicit dates** → checked against the canonical window (default: current month ±6 months, computed in site timezone). Out-of-window → 410 (default), 404, or 301 to the archive.
8. **Duplicate filter query strings** (pretty permalinks only) → 301 to the URL with configured params stripped (`tribe-bar-date`, `tribe-bar-search`, `tribe-bar-geoloc*`, `eventDisplay`, `tribe_event_display`, `outlook-ical`).
9. **Everything else** → allow (canonical / in-window).

### Enforcement on the live request

```php
// parse_request, priority 1 — before the main query runs
$context  = $this->detect_context( $wp );   // first matching provider wins
$decision = $this->evaluate( $context );

if ( 'allow' === $decision['action'] ) return;   // normal request continues

// optional log write, then cache headers (Cache-Control/Expires)
// redirect  → wp_safe_redirect( $target, $status ); exit;
// reject    → status_header( 403|404|410 ); minimal text body; exit;
```

- **Skips**: admin, AJAX, cron, REST requests, and (optionally) logged-in users.
- **Cache headers** (`Cache-Control: public, max-age=TTL` + `Expires`) are sent on intercepted responses so a front cache (Varnish, nginx FastCGI, caching plugin) can serve repeat bot hits without touching PHP.
- **Never redirects a URL to itself** — every redirect checks `target !== url` first.
- Rejected responses carry `X-Robots-Tag: noindex` and a minimal plain-text body.

## 6. The SEO Layer (`CCG_SEO`)

Complements the interceptor by shaping crawler behavior on the URLs that are *kept*:

- **`noindex` on non-primary views** — via TEC's own `tribe_events_add_no_index_meta` filter (respects TEC's own decision), or a `wp_head` meta tag for AI1EC. Applies to dated views, date-checked views, and paginated pages (`paged` / `tribe_paged` / `page_offset` > 1).
- **`rel=canonical` on kept archive views** — month → grid view link, list → list view link; AI1EC calendar-page views canonicalize to the bare calendar page. **Skipped entirely if Yoast or Rank Math is active** (they manage canonicals).
- **`robots.txt` rules** — appends Disallow rules scoped to **feeds and filter parameters only** (e.g. `/*ical=1`, `/*tribe-bar-date=`, `/*month_offset=`). Deliberately *never* disallows the URLs the plugin 301/410s — a disallowed URL can't be crawled, so the redirect/Gone signal would never be seen.

## 7. Settings & Admin

- **Options schema**: single array option `ccg_settings`, merged over defaults via `wp_parse_args` (so new defaults appear even if the option predates them).
- **Settings page**: Settings → Calendar Crawl Guard. Sections: Core, Date window & views, Duplicates & feeds, Authority signals, Performance & bots, Logging.
- **"Test a URL" tool**: AJAX (`wp_ajax_ccg_test_url`, nonce + `manage_options` capability) that runs a pasted URL through the *same* `context_from_url()` → `evaluate()` engine and returns the verdict, reason, and parsed context as JSON.
- **Log panel** (when logging enabled): 24-hour summary grouped by status, last 25 intercepted requests, and a purge button (`admin_post_ccg_purge_log`).

### Key defaults

| Setting | Default |
|---|---|
| `enabled` | 1 |
| `window_months` | 6 |
| `date_views` | month, day, week |
| `redirect_views` | photo, map |
| `out_of_window_status` | 410 |
| `redirect_status` | 301 |
| `allow_feeds` / `feed_status` | 1 / 410 |
| `recurring_redirect` | 1 |
| `reject_querystrings` | 1 |
| `strip_params` | `tribe-bar-date`, `tribe-bar-search`, `tribe-bar-geoloc`, `tribe-bar-geoloc-lat`, `tribe-bar-geoloc-lng`, `eventDisplay`, `tribe_event_display`, `outlook-ical` |
| `enable_403` / `bad_user_agents` | 0 / empty |
| `add_canonical` / `noindex_nonprimary` / `robots_txt` | 1 / 1 / 1 |
| `cache_headers` / `cache_ttl` | 1 / 3600 |
| `log_enabled` | 0 (adds a DB write per intercept) |
| `delete_on_uninstall` | 0 |

## 8. Lifecycle: Activation / Deactivation / Uninstall

- **Activation** (`CCG_Activator::activate()`):
  - Idempotently creates a public **documentation page** (`calendar-crawl-guard-docs`), restoring it if trashed; stores the ID in `ccg_docs_page_id`.
  - Creates the `{prefix}ccg_log` table via `dbDelta` (only used if logging is enabled).
  - Sets `ccg_flush_needed` → rewrite rules flushed on the next `admin_init`.
- **Deactivation**: intentionally non-destructive — docs page, table, and settings survive a deactivate/reactivate cycle.
- **Uninstall** (`uninstall.php`): only removes data (log table, docs page, options) if `delete_on_uninstall` is set.

## 9. WP-CLI Commands

| Command | Purpose |
|---|---|
| `wp ccg test <url>... [--file=] [--only=] [--format=]` | Run URLs through the same decision engine as live requests; supports files/STDIN, filtering by action, and table/csv/json/count output |
| `wp ccg scan [--provider=] [--months=] [--base=]` | Probe month URLs across a range of offsets to find where the canonical window flips from allow to reject |
| `wp ccg providers` | List detected calendars |

## 10. Design Notes & Trade-offs

- **Interception point**: `parse_request` at priority 1 runs *before the main query and template render*, so rejected requests cost far less than a normal page load — but WordPress core and the calendar plugin have already booted. It's a **plugin-level (Layer 3) solution**; it cannot match the savings of a drop-in (`advanced-cache.php`) or mu-plugin that short-circuits before WP core loads (which is what our `tec-bot-guard` companion plugin does).
- **Provider pattern** is the key extensibility win: adding a third calendar = one new provider class, zero changes to the engine.
- **One engine, three front-ends**: live request, admin tester, and CLI all share `evaluate()`, so the "Test a URL" verdict is exactly what a crawler would get.
- **410 over 404** for out-of-window dates: 410 is a permanent signal — crawlers drop the URL and stop revisiting; 404 invites retries.
- **robots.txt discipline**: only feeds/filters are disallowed, never the 301/410'd URLs, so crawlers can still see and process the redirect/Gone signals.
- **Cache headers on rejects** make the plugin cheap to front with a page cache — repeat bot hits never reach PHP.
- **Safety rails**: skips admin/AJAX/cron/REST/logged-in users; never redirects a URL to itself; single events are always allowed; slugs are read from TEC options, never hardcoded.
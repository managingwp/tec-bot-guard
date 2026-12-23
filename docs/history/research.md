---
title: Phase 0 research
description: URL structures, TEC hooks, early-boot layers, and caching options behind TEC Bot Guard.
---

This document captures the findings from Phase 0 research. It maps the exact URL structures and query args the bots hit, identifies TEC's rewrite rules and post type, documents WordPress early-boot hooks, evaluates caching options, and proposes a strategy per URL class.

---

## 1. URL Structures & Query Args (from real access logs)

The bots hit two families of dynamic URLs:

### 1a. Pretty permalink form (`/events/...`)

```
GET /events/list/?tribe-bar-date=2024-04-09
GET /events/list/page/2/?tribe-bar-date=2023-12-07&outlook-ical=1
```

- Base slug is configurable (`eventsSlug`, default `events`).
- View slugs: `list`, `month`, `day` (also `week`, `map`, `photo` in TEC Pro).
- Pagination: `/page/N/` maps to `paged=N`.
- Date in path: `/events/2024-04/` (month), `/events/2024-04-09/` (day).

### 1b. "Ugly" / query-string form (`/?post_type=tribe_events...`)

```
GET /?post_type=tribe_events&eventDisplay=day&paged=2&eventDate=2025-07-23
```

This is the `uglyLink()` form (used when permalinks are off, or via `tribe_events_force_ugly_link`). It hits the **front page** with `post_type=tribe_events`.

### 1c. Other bot targets

```
GET /robots.txt          (Bytespider)
GET /                   (Better Stack uptime bot)
GET /wp-content/uploads/...mov   (static asset, 304 — not a concern)
```

---

## 2. TEC Rewrite Rules & Post Type

### Post type

- `Tribe__Events__Main::POSTTYPE = 'tribe_events'` (see `src/Tribe/Main.php:40`).
- Registered via `registerPostType()` → `register_post_type( 'tribe_events', ... )`.
- Taxonomy: `tribe_events_cat`; also supports `post_tag`.

### Rewrite rules (`src/Tribe/Rewrite.php`)

The core rules (lines 114–192) map path segments to query vars:

| Path pattern | Query vars |
|---|---|
| `/events/` (archive) | `eventDisplay=default` |
| `/events/list/` | `eventDisplay=list` |
| `/events/list/page/N/` | `eventDisplay=list`, `paged=N` |
| `/events/month/` | `eventDisplay=month` |
| `/events/YYYY-MM/` | `eventDisplay=month`, `eventDate=YYYY-MM` |
| `/events/today/` | `eventDisplay=day` |
| `/events/YYYY-MM-DD/` | `eventDisplay=day`, `eventDate=YYYY-MM-DD` |
| `/events/YYYY-MM-DD/ical` | `ical=1`, `eventDisplay=day`, `eventDate=...` |
| `/events/list/?outlook-ical=1` | `outlook-ical=1` (via `$_GET`) |

### Query var aliases (from `src/Tribe/Service_Providers/Context.php`)

TEC normalizes many aliases into a single context value. Key ones for our matching:

- **`event_display` / `view`** ← `view`, `tribe_view`, `tribe_event_display`, `eventDisplay`
- **`event_date`** ← `eventDate`, `tribe-bar-date` (REQUEST_VAR); `eventDate` (QUERY_VAR / WP_PARSED)
- **`ical`** ← `ical` (REQUEST_VAR + QUERY_VAR)
- **`outlook-ical`** ← `outlook-ical` (REQUEST_VAR + QUERY_VAR)
- **`paged` / `page`** — pagination key (`View::$page_key`, default `paged`)

**Important:** `tribe-bar-date` is a **raw GET parameter**, not a WP query var. It is read via `tribe_get_request_var( 'tribe-bar-date' )` / `tec_get_request_var()`. This means it appears in `$_GET`/`$_REQUEST` but not in `$wp_query->query_vars`.

---

## 3. WordPress Early-Boot Hooks (candidate layers)

Ordered from "cheapest" (least WP booted) to "most expensive":

### Layer 0 — Web server / reverse proxy (nginx / OpenLiteSpeed / Cloudflare)
- Blocks/caches **before PHP runs**. Cheapest possible.
- **Outside the plugin's control** — document as a recommended complement, not implemented in the plugin.

### Layer 1 — `advanced-cache.php` drop-in
- Loaded by `wp-settings.php` **before** WP core fully loads (right after `wp-load.php` includes `wp-settings.php`).
- Runs before `plugins_loaded`, before the DB is queried for the main request, before TEC loads.
- Standard WordPress "page cache" hook point (WP Super Cache, W3TC, etc. use it).
- Can serve a cached response and `exit()` without booting the rest of WP.
- **This is the deepest layer a plugin can control.** It is installed by copying a file into `wp-content/` and defining `WP_CACHE` in `wp-config.php`.

### Layer 2 — `mu-plugins` (must-use plugin)
- Loaded by `wp-settings.php` via `wp_get_mu_plugins()` **before** regular plugins.
- Hooks like `plugins_loaded` fire, but TEC (a regular plugin) has **not** loaded yet.
- Can short-circuit on `plugins_loaded` / `template_redirect` before TEC's query runs.
- Still boots WP core (DB connection, options, etc.), but avoids TEC + the expensive event query.

### Layer 3 — Regular plugin
- Full WP + TEC init already happened.
- Only useful for caching/rate-limiting **within** the dynamic path (e.g. `template_redirect`).
- Cheapest to build, most expensive to run.

### Layer 4 — TEC's own HTML cache (bonus)
- TEC ships an `HTML_Cache` trait (`src/Tribe/Views/V2/Views/Traits/HTML_Cache.php`).
- **By default only Month view is cached** (`get_cached_views()` returns `['month' => true]`).
- List and Day views are **not** cached by default — exactly the views bots hammer.
- Can be enabled per-view via the `tribe_events_views_v2_cached_views` filter.
- Cache invalidation triggers: `TRIGGER_SAVE_POST`, `TRIGGER_UPDATED_OPTION`, `TRIGGER_GENERATE_REWRITE_RULES`.
- Cache TTL default: `DAY_IN_SECONDS` (filterable via `tribe_events_views_v2_cache_html_expiration`).
- `should_enable_html_cache()` only caches dates within ~2 months past to 12 months future, and only `YYYY-MM` format dates.

---

## 4. Caching Options Evaluated

| Option | Layer | Pros | Cons |
|---|---|---|---|
| **Full-page drop-in cache** (`advanced-cache.php`) | 1 | Serves cached HTML before WP core; cheapest plugin-controlled layer | Must implement cache store + invalidation; risk of stale content |
| **TEC HTML cache** (enable List/Day via filter) | 4 | Reuses TEC's tested cache + invalidation; minimal code | Still boots full WP + TEC; only caches in-date-range views; Month-only by default |
| **Object cache / transients** | 3–4 | Simple; good for rate-limit counters | Not full-page; still boots WP |
| **Rate limiting (transient counter)** | 2–3 | Simple; blocks abusive IPs | Still boots WP init before limiter runs (the core problem) |
| **Bot UA blocking** | 2–3 | Cheap to implement; kills known bots | UA spoofing; must allowlist legit SEO |
| **Server-side (nginx/OLS/Cloudflare)** | 0 | Cheapest; before PHP | Outside plugin control |

---

## 5. Proposed Strategy per URL Class

The strategy combines layers to push decisions as early as possible.

### URL classification

A request is a **"dynamic event URL"** if it matches any of:

1. **Pretty archive path** — path matches `/events/` (or configured slug) with any of:
   - `eventDisplay` in `{list, month, day, week, map, photo}` (path or query)
   - `tribe-bar-date` present (raw GET param)
   - `eventDate` present
   - `paged` / `page` > 1
   - `ical` / `outlook-ical` present
2. **Ugly front-page form** — `post_type=tribe_events` present in query, with any of the above.
3. **`/robots.txt`** — static, cheap; leave to server layer (already served from cache per logs).

### Per-class action

| URL class | Bot UA? | Action | Layer |
|---|---|---|---|
| Dynamic event URL | Yes (known bot) | **Block** → 403 (or 410 for `ical`/`outlook-ical` exports) | 2 (mu-plugin) |
| Dynamic event URL | No (legit) | **Cache** full-page HTML (drop-in) or enable TEC HTML cache | 1 / 4 |
| Dynamic event URL | Unknown/aggressive | **Rate-limit** by IP (transient counter) → 429 | 2 |
| `ical` / `outlook-ical` export | Any | **Disable** → 410 Gone (spam target) | 2 |
| `/robots.txt` | Any | Leave to server cache | 0 |
| Static assets (`.mov`, images) | Any | Leave to server cache | 0 |

### Recommended layering (cheapest-first)

1. **Layer 0 (document only):** nginx/OLS/Cloudflare rules to block known bot UAs on `/events/*` and cache `/robots.txt`.
2. **Layer 1 (drop-in):** `advanced-cache.php` that:
   - Detects dynamic event URLs.
   - If a cached copy exists → serve it, `exit()`.
   - If not cached → let WP continue; capture output and store (with TTL + invalidation on event save).
3. **Layer 2 (mu-plugin):** on `plugins_loaded`:
   - If bot UA + dynamic URL → 403/410, `exit()`.
   - Rate-limit by IP via transient → 429.
4. **Layer 4 (TEC HTML cache):** enable List/Day view caching via `tribe_events_views_v2_cached_views` filter as a fallback for legit traffic.

---

## 6. Key Findings & Implications

1. **TEC already noindexes dated List URLs** (`?tribe-bar-date`) via `Events/SEO/Controller.php` — so blocking/caching them does not hurt SEO; they're already marked duplicate content.
2. **TEC's HTML cache is Month-only by default** — enabling List/Day caching is a low-hanging win for legit traffic.
3. **`tribe-bar-date` is a raw GET param**, not a WP query var — must match on `$_GET`/`$_REQUEST`, not `$wp_query->query_vars`.
4. **The ugly front-page form** (`/?post_type=tribe_events...`) is the hardest to intercept cheaply because it hits the homepage; the drop-in must check `post_type=tribe_events` in the query string.
5. **`outlook-ical` / `ical` exports** are a common spam target and can be disabled outright (410) with minimal downside.
6. **Rate limiting alone is insufficient** (per the design constraint) — it must be paired with the drop-in cache and/or bot blocking to avoid booting WP for every request.

---

## 7. Open Questions (carried to PLAN.md)

- Hard-block (403) vs soft challenge (JS proof-of-work) for bots — to avoid false positives on legit SEO.
- Full-page drop-in cache vs enabling TEC's HTML cache — drop-in is cheaper but more complex to invalidate.
- Whether to disable `ical`/`outlook-ical` exports entirely (410).
- Acceptable cache TTL given events change over time (TEC default is 1 day).
- Whether a server-side (nginx/OLS/Cloudflare) layer is in scope (recommended: document only).

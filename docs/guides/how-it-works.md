---
title: How the layers work
description: The request path through TEC Bot Guard's drop-in, mu-plugin, and plugin blocker layers.
---

Event calendars create a near-infinite URL space: every view can be combined with almost any date, and each URL renders a dynamic page that boots WordPress, loads The Events Calendar, and queries the database. TEC Bot Guard decides what to do with those requests as early as possible.

## URL families

Bots mostly hit two dynamic URL shapes:

- **Pretty archive paths** such as `/events/list/?tribe-bar-date=2024-04-09`, `/events/list/page/2/`, and `/events/2024-04-09/`.
- **Ugly front-page links** such as `/?post_type=tribe_events&eventDisplay=day&paged=2&eventDate=2025-07-23`.

`tribe-bar-date` is a raw GET parameter, not a WordPress query var, so matching checks `$_GET` and the raw request URI.

## Protection layers

Cheapest first:

| Layer | Runs | What it does |
|-------|------|--------------|
| Layer 0: web server or reverse proxy | Before PHP | Blocks or caches bot traffic at nginx, OpenLiteSpeed, or Cloudflare; not implemented by the plugin, documented in [Server-side configuration](server-side-config.md) |
| Layer 1: `advanced-cache.php` drop-in | Before WordPress core fully loads | Serves cached HTML for protected URLs, or captures output to cache it; can reject out-of-window dates for all requests when selected as a Date Window layer |
| Layer 2: mu-plugin | `plugins_loaded`, before TEC loads | Enforces the date window and rate-limits by IP on protected URLs |
| Layer 3: plugin blocker | `template_redirect` | Blocks known bots, disables iCal/Outlook exports, serves the JS challenge, and optionally enforces the date window |

## Request flow

1. **Drop-in cache hit** — if a fresh cached file exists for the protected URL and the request is not logged in, the drop-in serves it with `X-TEC-Bot-Guard: HIT` and exits without loading WordPress.
2. **Drop-in date window** — if the Date Window is enabled, scoped to all requests, and assigned to the drop-in layer, out-of-window dates get `410 Gone` before WordPress loads.
3. **Mu-plugin date window** — when the mu-plugin is selected as an enforcement layer, out-of-window dates get `410 Gone` during `plugins_loaded`.
4. **Mu-plugin rate limiter** — protected URLs are counted per IP per minute. Over the limit gets `429 Too Many Requests` (or `403`) with `Retry-After: 60`.
5. **Plugin blocker** — iCal and Outlook exports are handled according to their scope, known bots are blocked on protected URLs, and the date window can be enforced here as a fallback.
6. **Cache capture** — a normal `200` response for a protected URL is buffered and written to the file cache for the next request.

Logged-in requests skip both cache serving and cache capture so admin bar and personalized content never leak into the page cache.

## Why layering matters

Plugin-level blocking at `template_redirect` still boots WordPress and TEC before blocking. The mu-plugin avoids loading TEC, and the drop-in avoids loading WordPress at all on cache hits. For the largest savings on known bot traffic, add the server-side rules from [Server-side configuration](server-side-config.md).

## History and measurements

- [Phase 0 research](../history/research.md) covers the original URL analysis and TEC hooks.
- [Validation results](../history/results.md) compares baseline and plugin-active load tests.
- [Calendar Crawl Guard analysis](../history/calendar-crawl-guard-analysis.md) explains the date-window idea borrowed from that plugin.

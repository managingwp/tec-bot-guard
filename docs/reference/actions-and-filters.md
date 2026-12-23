---
title: Actions, headers, and hooks
description: Log actions, HTTP responses and headers, shortcode, filter, and filesystem paths used by TEC Bot Guard.
---

## Log actions

| Action | Layer | Meaning |
|--------|-------|---------|
| `cache_hit` | drop-in | Served a cached page before WordPress loaded |
| `cache_miss` | drop-in | Protected URL not in cache; WordPress will render it |
| `cache_stored` | drop-in | Rendered page written to the cache |
| `rate_limited` | mu-plugin | Request exceeded the per-IP rate limit |
| `blocked` | mu-plugin or plugin | Date window, bot block, or other rejection |
| `challenge` | plugin | Served the JavaScript proof-of-work challenge |
| `ical_disabled` | plugin | Blocked an iCal or Outlook export endpoint |
| `passed` | plugin | Protected URL reached normal rendering |

A cache-miss request can log several entries in one request, such as `cache_miss`, `cache_stored`, and `passed`. A repeat request served by the drop-in logs only `cache_hit`.

## HTTP responses and headers

| Condition | Status | Notes |
|-----------|--------|-------|
| Bot blocked on a protected URL | `block_status` (`403` default) | `X-Robots-Tag: noindex`; cache headers on `403` when enabled |
| Out-of-window date | `410` | `X-Robots-Tag: noindex`; cache headers when enabled |
| iCal or Outlook export blocked | `410` | `X-Robots-Tag: noindex`; cache headers when enabled |
| Rate limit exceeded | `rate_limit_status` (`429` default) | `Retry-After: 60`; never given public cache headers |
| Drop-in cache hit | `200` | `X-TEC-Bot-Guard: HIT`; `Cache-Control`, `Expires`, `Last-Modified` when `cache_hit_headers` is on |
| Conditional cache hit | `304` | Sent instead of `200` when `If-Modified-Since` is at least as fresh as the cache file |

## Shortcode

`[tec_bot_guard_tag_filter]` renders the front-end tag filter in `form` or `autocomplete` mode. It outputs nothing when `tag_filter_mode` is `off`. See [Front-end tag filter](../guides/tag-filter.md).

## Filter

`tec_bot_guard_log_data` receives each log entry array before it is written. Return the array (or modify fields in place) to redact or add data. See [Request logging](../guides/request-logging.md).

## AJAX action

`wp_ajax_tec_bot_guard_tag_search` and `wp_ajax_nopriv_tec_bot_guard_tag_search` serve the public, read-only tag lookup for autocomplete mode. It accepts `q` and returns up to 20 `{slug, name}` objects.

## Filesystem paths

| Path | Purpose |
|------|---------|
| `wp-content/advanced-cache.php` | Page-cache drop-in copied from the plugin |
| `wp-content/mu-plugins/tec-bot-guard-mu.php` | Rate limiter and date-window mu-plugin |
| `wp-content/tec-bot-guard-cache/config.php` | Auto-generated drop-in config |
| `wp-content/tec-bot-guard-cache/` | Cached page files |
| `dirname(ABSPATH)/tec-bot-guard-logs/tec-bot-guard.log` | Default request log outside the web root |
| `wp-content/tec-bot-guard-logs/tec-bot-guard.log` | Fallback request log inside `wp-content` |

## WP option

All settings live in `tec_bot_guard_options`. `wp tec-bot-guard block` stores a transient keyed by `tec_bot_guard_blocked_<md5(ip)>` for one day.

---
title: Settings reference
description: Every TEC Bot Guard option key, default, and tab location.
---

All options are stored in one WordPress option, `tec_bot_guard_options`, merged over defaults at read time. The settings page saves every tab at once.

## General

| Key | Default | Description |
|-----|---------|-------------|
| `enabled` | `true` | Master switch; disables all plugin protection when off |

The tab also shows read-only status: mu-plugin state, detected TEC slugs, and the potential-issues warning.

## Bot Blocking

| Key | Default | Description |
|-----|---------|-------------|
| `block_bots` | `true` | Block known bot user agents on protected URLs |
| `bot_ua_list` | 20 common bots | One user-agent match string per line (Googlebot, Baiduspider, Bytespider, GPTBot, ChatGPT-User, OAI-SearchBot, CCBot, ClaudeBot, Claude-Web, PerplexityBot, Amazonbot, Applebot-Extended, facebookexternalhit, ia_archiver, MJ12bot, AhrefsBot, SemrushBot, DotBot, YandexBot, bingbot) |
| `allow_googlebot` | `false` | Let Googlebot through even when bot blocking is on |
| `block_status` | `403` | Reject status for blocked bots: `403`, `410`, or `429` |
| `challenge_mode` | `block` | `block` returns the reject status; `challenge` serves the JavaScript proof-of-work challenge page |

## Caching

| Key | Default | Description |
|-----|---------|-------------|
| `enable_cache` | `true` | Enable the `advanced-cache.php` page cache |
| `cache_ttl` | `86400` | Cache lifetime in seconds; minimum `60` |
| `enable_tec_html_cache` | `true` | Enable TEC's HTML cache for List and Day views |
| `cache_headers` | `true` | Send `Cache-Control` and `Expires` on `403` and `410` rejects |
| `cache_meta_tags` | `true` | Inject cache meta tags into cached page HTML |
| `cache_hit_headers` | `true` | Send `Cache-Control`, `Expires`, and `Last-Modified` on cache hits and answer `If-Modified-Since` with `304` |

## Date Window

| Key | Default | Description |
|-----|---------|-------------|
| `date_window_enabled` | `false` | Enable the canonical date window |
| `window_months` | `6` | Months before and after the current month that stay allowed; `0` to `120` |
| `date_window_scope` | `bots` | `bots` checks only bot user agents; `all` checks every request |
| `date_window_layers` | `['mu']` | Enforcement layers: `mu`, `blocker`, `dropin`; falls back to `mu` when empty |

## Rate Limiting

| Key | Default | Description |
|-----|---------|-------------|
| `enable_rate_limit` | `true` | Rate-limit protected URLs by IP in the mu-plugin |
| `rate_limit_per_min` | `30` | Maximum requests per minute per IP; minimum `1` |
| `rate_limit_status` | `429` | Reject status: `429` or `403`; rate-limited responses include `Retry-After: 60` |

## iCal

| Key | Default | Description |
|-----|---------|-------------|
| `ical_scope` | `all` | Who is blocked on export endpoints: `off` allows all, `bots` blocks bots only, `all` blocks everyone |
| `disable_ical` | `true` | Block `?ical=1` exports with `410` |
| `disable_outlook_ical` | `true` | Block `?outlook-ical=1` exports with `410` |

## Advanced

| Key | Default | Description |
|-----|---------|-------------|
| `logging_enabled` | `false` | Enable the JSONL request log (opt-in, zero overhead when off) |
| `log_dir` | empty | Optional log directory override; empty auto-detects a writable folder outside the web root |
| `log_max_size` | `5` | Rotate the log at this size in MB; minimum `1` |
| `protected_patterns` | 6 patterns | Regex patterns (one per line) matching protected URLs |

Default protected patterns:

```text
#/<events-slug>(/[a-z0-9\-/]*)?(\?|$)#i
#[?&]post_type=tribe_events#i
#[?&]eventDisplay=#i
#[?&]tribe-bar-date=#i
#[?&]eventDate=#i
#[?&](ical|outlook-ical)=#i
```

The first pattern uses the detected TEC events slug. Existing installs keep their saved patterns after an upgrade; reset them on the Advanced tab to use the detected slug.

## Performance

| Key | Default | Description |
|-----|---------|-------------|
| `tag_filter_mode` | `off` | Front-end tag filter mode: `off`, `form`, or `autocomplete` |

## Related pages

- [Configuration tour](../getting-started/configuration.md)
- [Page caching](../guides/caching.md)
- [Date window](../guides/date-window.md)
- [Request logging](../guides/request-logging.md)
- [Front-end tag filter](../guides/tag-filter.md)

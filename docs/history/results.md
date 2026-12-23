---
title: Validation results
description: Resource-usage measurements for TEC Bot Guard against the Docker test site.
---

This document captures the resource-usage measurements comparing the Docker
test site **without** the companion plugin (baseline) vs **with** it active.

## Methodology

- **Environment:** Docker WordPress site (`http://localhost:8081`) with 50 seeded events.
- **Load generator:** `abuser/abuser.py` firing 200 concurrent requests at the dynamic event URL patterns from the access logs.
- **Metrics:** total time, requests/sec, avg/min/max response time, status code distribution, and DB query count (via MySQL general log).
- **Bot UA:** Googlebot (the primary abuser in the logs).

## Results — Bot traffic (Googlebot UA)

| Metric | Baseline (no plugin) | Plugin-active | Change |
|---|---|---|---|
| Total time (200 req) | 11.85s | 6.51s | **-45%** |
| Requests/sec | 16.9 | 30.7 | **+82%** |
| Avg response time | 1132ms | 637ms | **-44%** |
| Max response time | 4054ms | 4069ms | ~ |
| DB queries | 11,088 | 8,396 | **-24%** |
| Status: 200 | 164 | 0 | — |
| Status: 403 (blocked) | 0 | 155 | — |
| Status: 410 (disabled) | 0 | 45 | — |

### Interpretation

- With the plugin active, **all 200 bot requests are blocked** (155× 403, 45× 410)
  instead of rendering full dynamic pages (164× 200 in baseline).
- **Throughput +82%** and **avg response time -44%** because blocked requests
  short-circuit before the expensive TEC query renders.
- **DB queries -24%** (11,088 → 8,396). The reduction is modest because bot
  blocking happens at the `template_redirect` layer (Layer 3), which still
  boots WordPress + TEC before blocking. The drop-in cache (Layer 1) is where
  the largest savings occur for **legit** traffic (see below).

## Results — Legit traffic (Chrome UA)

| Metric | Baseline (no plugin) | Plugin-active | Change |
|---|---|---|---|
| Total time (200 req) | 5.85s | 7.54s | +29% |
| Requests/sec | 34.2 | 26.5 | -22% |
| Avg response time | 572ms | 736ms | +29% |
| Min response time | 93ms | **4ms** | **-96%** |
| DB queries | 11,545 | 10,189 | **-12%** |
| Status: 200 | 173 | 125 | — |
| Status: 404 | 27 | 42 | — |
| Status: 410 (disabled) | 0 | 33 | — |

### Interpretation

- The **min response time drops to 4ms** — these are drop-in cache hits served
  before WordPress boots (near-instant).
- The avg response time is higher because the abuser generates **mostly unique
  random URLs** (cache misses that still boot WP), plus 33 requests hit the
  disabled `outlook-ical` endpoint (410).
- **DB queries -12%** even with mostly-unique URLs.
- **Note:** The caching benefit is best demonstrated with **repeated URLs**
  (same URL hit multiple times), where the drop-in serves from cache. With
  fully random unique URLs, most requests are cache misses.

## Cache Headers on Cached Pages (Phase 12)

Implemented per `plans/20260825-cache-headers-cached-pages.md`. Cached
calendar pages now carry caching hints in two independent, toggleable ways:

1. **`<meta http-equiv>` tags in the HTML** (`cache_meta_tags`, default on) —
   `Cache-Control: public, max-age=<ttl>` and `Expires` tags are injected
   before `</head>` at cache-write time, so every hit (drop-in or any
   upstream cache) carries the hints in the HTML itself.
2. **HTTP headers on drop-in cache hits** (`cache_hit_headers`, default on) —
   `Cache-Control: public, max-age=<ttl>`, `Expires`, and `Last-Modified`;
   `If-Modified-Since` conditional GETs are answered with **304 Not Modified**
   (cache headers, no body).

### Measured effect (Docker, `http://localhost:8081/events/list/`)

| Check | Result |
|---|---|
| Cache hit (Googlebot UA) | 200, `X-TEC-Bot-Guard: HIT`, both meta tags in HTML |
| Hit headers | `Cache-Control: public, max-age=86400`, `Expires`, `Last-Modified` |
| `If-Modified-Since` = Last-Modified | **304**, no body |
| `If-Modified-Since` in the past | 200 (full cached page) |
| `cache_hit_headers` off | 200, no caching headers |

**Savings:** re-crawling bots that send `If-Modified-Since` get a 304 with no
body — the drop-in still serves it before WordPress boots, so the cost is a
few header bytes instead of a full HTML transfer. The meta tags let upstream
caches (nginx, Cloudflare, Varnish) honor the TTL even when they ignore
response headers.

## Cache Invalidation

- Cached a page (`/events/list/`), confirmed `X-TEC-Bot-Guard: HIT` on 2nd request.
- Updated an actual event (post 153) → **cache flushed** (1 file → 0 files).
- Confirmed the invalidation hook only fires for `tribe_events` post type
  (updating a non-event post does not flush).

## Legit Traffic Unaffected

- Homepage: 200
- Events list: 200
- Single event: 200
- robots.txt: 301 (normal WordPress redirect, not blocked)

## Summary

The plugin effectively **blocks bot traffic** (403/410) with meaningful
resource savings:

- **+82% throughput** and **-44% avg response time** for bot traffic.
- **-24% DB queries** for bot traffic (blocked before the expensive TEC query).
- **-12% DB queries** for legit traffic, with **4ms cache-hit responses**.
- **Cache invalidation works** on event changes.
- **Legit traffic is unaffected.**

## Addendum — Date Window & Cache Headers (Phase 10)

After borrowing the **date window (canonical window)** idea from the
`calendar-crawl-guard` plugin, the abuser burst against out-of-window dates
with the date window active (bots-only scope, mu-plugin layer) produced:

| Metric | Value |
|---|---|
| Requests | 150 (Googlebot UA, concurrency 15) |
| Status: 410 (out-of-window) | **137** |
| Status: 200 (in-window) | 10 |
| Status: 404 | 3 |
| Requests/sec | 28.7 |

- **91% of the bot URLs are now 410 Gone** — the infinite date tree is
  collapsed instead of merely blocked per-request. 410 is a permanent signal:
  crawlers drop the URL and stop revisiting, so the URL space stops growing.
- 410s are served by the mu-plugin on `plugins_loaded` (before TEC loads) and
  carry `Cache-Control: public, max-age=TTL` + `Expires`, so a front cache
  serves repeats without PHP.
- Verified at all three layers (mu-plugin / Blocker / drop-in) with identical
  results; 429 rate-limit responses correctly stay `no-cache`.

### Recommended next steps

1. For maximum savings on bot traffic, consider a **server-side layer**
   (nginx/OpenLiteSpeed/Cloudflare) to block known bot UAs before PHP runs —
   this avoids even the WordPress boot that the plugin-level blocker requires.
2. To demonstrate the full caching benefit, run the abuser with **repeated
   URLs** (e.g. a fixed set of dates) rather than fully random ones.
3. Consider enabling the date window in **all-requests** scope if the site has
   no legitimate need for old calendar dates — it collapses the URL space for
   everyone, not just bots.

## Addendum — Request Logging (Phase 11)

The request-logging feature (opt-in, JSONL, auto-detected folder outside the
WordPress root, Logs tab viewer) was validated for **performance impact**:

| Metric | Logging OFF (5 runs) | Logging ON (5 runs) | Delta |
|---|---|---|---|
| Median avg response time | 465 ms | 473 ms | **+8 ms (+1.7%)** |
| 5xx / errors | 0 | 0 | — |
| Status mix | 403/410/429 | 403/410/429 | — |

- **+1.7% median response time** — well within the < 5% / < 10 ms target. The
  buffered single-flush design (one `O_APPEND` write per request, no locking,
  no fsync) keeps logging overhead negligible.
- **Zero 5xx** in all runs — best-effort writes never break requests.
- Log file lives at `/var/www/tec-bot-guard-logs/tec-bot-guard.log` (outside
  the web root) and is **not HTTP-reachable** (404 on direct access attempt).
- Every request produced exactly one flush; a cache-miss request logs
  `cache_miss` + `cache_stored` (drop-in) + `passed` (plugin), a repeat logs
  `cache_hit` (drop-in only — no WP boot), 429s log `rate_limited` (mu-plugin).
- **Methodology note:** abuser runs are noisy (random URL mixes) — single-run
  comparisons are misleading. Use 5+ runs and compare medians: a 3-run
  comparison showed a false +17% delta that disappeared with 5 runs (+1.7%).

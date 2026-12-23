---
title: Page caching and cache headers
description: How the advanced-cache.php drop-in stores pages, invalidates them, and sends caching hints.
---

## How the page cache works

When caching is enabled and `WP_CACHE` is true, the plugin installs `wp-content/advanced-cache.php`. The drop-in reads its configuration from `wp-content/tec-bot-guard-cache/config.php` and stores cached pages as files in `wp-content/tec-bot-guard-cache/`.

- **Key:** a hash of the full request URI, so query strings such as `tribe-bar-date` are part of the key.
- **Protected URLs only:** the drop-in matches the Protected URL Patterns on the Advanced tab before serving or capturing a page.
- **Status and content:** only non-empty `200` HTML responses are stored.
- **TTL:** default `86400` seconds (one day); minimum `60` seconds.
- **Logged-in users:** requests with `wordpress_logged_in_*` or `wp-postpass` cookies are never served from or written to the cache.
- **Hit header:** cache hits include `X-TEC-Bot-Guard: HIT`.

The plugin also enables TEC's built-in HTML cache for List and Day views (`enable_tec_html_cache`, default on). TEC only caches Month view by default; this option turns on List and Day caching through TEC's filter.

## Cache invalidation

The page cache is flushed when:

- An event is created, updated, trashed, or deleted.
- The plugin is activated or deactivated.
- You click **Clear cache** on the Caching tab, use the admin bar dropdown, or run `wp tec-bot-guard flush-cache`.

Cache settings are rewritten to the drop-in config whenever settings change, so changes take effect on the next request.

## Cache headers on rejects

When **Cache headers on rejects** is enabled (default on), `403` and `410` rejections from every layer send:

```http
Cache-Control: public, max-age=<cache_ttl>
Expires: <date>
```

A front cache such as nginx, Cloudflare, or Varnish can then serve repeat bot hits without PHP. `429` rate-limit responses are never given public cache headers and keep `Retry-After`.

## Cache hints on cached pages

Two independent toggles on the Caching tab control how cached responses advertise their freshness:

### Meta tags in cached HTML

**Cache meta tags in cached pages** (`cache_meta_tags`, default on) injects `Cache-Control` and `Expires` `<meta http-equiv>` tags before `</head>` when a page is written to the cache. Every later hit, whether served by the drop-in or an upstream cache, carries the hints in the HTML itself.

### HTTP headers and 304 responses

**Cache headers on cached responses** (`cache_hit_headers`, default on) makes drop-in cache hits send:

- `Cache-Control: public, max-age=<cache_ttl>`
- `Expires`
- `Last-Modified`

A conditional request whose `If-Modified-Since` is at least as fresh as the cache file gets `304 Not Modified` with headers and no body. This saves bandwidth for re-crawling bots. When the toggle is off, cache hits are plain `200` responses with no caching headers.

## Clearing the cache

- **Caching tab:** the Cache status row shows the live cache file count and size next to a **Clear cache** button.
- **Admin bar:** the TEC Bot Guard dropdown has **Clear cache** (admins only).
- **WP-CLI:** `wp tec-bot-guard flush-cache`.

Clearing the page cache does not remove rate-limit transients.

## Related settings

- `enable_cache`, `cache_ttl`, `enable_tec_html_cache`
- `cache_headers`, `cache_meta_tags`, `cache_hit_headers`

See the full [settings reference](../reference/settings.md).

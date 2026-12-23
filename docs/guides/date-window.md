---
title: Date window
description: Reject calendar dates outside a canonical window with 410 Gone to collapse the crawler date tree.
---

## What it does

The Date Window rejects calendar dates outside a configurable window around the current month with `410 Gone`. Crawlers treat `410` as permanent and drop those URLs instead of retrying them, so the infinite prev/next date tree stops growing.

The feature is **disabled by default**. Enable it on the **Date Window** tab.

- **Window:** current month ±`window_months` months, default `6`. The site timezone is used for boundary calculations.
- **Status:** `410 Gone` with a short plain-text body and `X-Robots-Tag: noindex`.
- **Cache headers:** when **Cache headers on rejects** is on, the `410` response carries `Cache-Control: public, max-age=<cache_ttl>` and `Expires`.
- **Example URLs:** the settings tab shows five example URLs with dates outside the current window, computed relative to today, ready to test with a bot user-agent.

## Scope

The **Scope** option decides who is checked:

| Scope | Behavior |
|-------|----------|
| `bots` (default) | Only requests whose user agent matches the configured bot user-agent list |
| `all` | Every request, including logged-in or normal browser traffic |

Choose `all` only when the site has no legitimate need for calendar dates outside the window.

## Enforcement layers

You can assign the date window to one or more layers:

| Layer | Runs | Notes |
|-------|------|-------|
| `mu` (default) | `plugins_loaded`, before TEC loads | Cheapest plugin-controlled enforcement; checks both `bots` and `all` scopes |
| `blocker` | `template_redirect` | Fallback inside WordPress; supports both scopes |
| `dropin` | Before WordPress core loads | Supports `all` scope only; best for blocking dates before any PHP boot |

If no layer is selected, the plugin falls back to `mu` so the date window is never silently unenforced. The mu-plugin check runs before the rate limiter, so out-of-window dates get `410` rather than `429`.

## Date formats understood

The date extraction logic recognizes dates from:

- `tribe-bar-date=YYYY-MM-DD`
- `eventDate=YYYY-MM-DD` or `eventDate=YYYY-MM`
- Pretty paths such as `/events/2024-04/` and `/events/2024-04-09/`
- Month and day path segments under the configured events slug

## Related settings

- `date_window_enabled`, `window_months`, `date_window_scope`, `date_window_layers`
- `cache_headers`

See the full [settings reference](../reference/settings.md) and [how the layers work](how-it-works.md).

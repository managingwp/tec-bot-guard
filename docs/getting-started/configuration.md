---
title: Configuration
description: Tour the TEC Bot Guard settings page and choose sensible defaults for your event site.
---

TEC Bot Guard adds a top-level **TEC Bot Guard** admin menu directly below **Events**. The settings page uses tabs and saves every option in one form, so switching tabs never loses changes. Without JavaScript, all tab panels are shown in sequence.

A **Settings** action link on the plugin's row in **Plugins** opens the same page. On the front end and in the admin, an icon-only **TEC Bot Guard** item in the admin bar opens a dropdown with **Clear cache** and **Settings** (admins only).

## Settings tabs

| Tab | What you configure |
|-----|--------------------|
| General | Master switch, mu-plugin status, detected TEC slugs, potential issues warning |
| Bot Blocking | Known bot blocking, Googlebot exception, reject status, challenge mode, bot user-agent list |
| Caching | Page cache, TEC HTML cache, TTL, cache headers on rejects, cache meta tags, cache hit headers, live cache status and Clear cache |
| Date Window | Canonical date window, scope, enforcement layers, example out-of-window URLs |
| Rate Limiting | Per-IP rate limit and reject status |
| iCal | Scope for `?ical=1` and `?outlook-ical=1` endpoints and per-endpoint toggles |
| Advanced | Request logging and protected URL patterns |
| Performance | Front-end tag filter mode |
| Logs | Separate tab showing the request log viewer |

## Recommended first configuration

1. Confirm the **General** tab shows **TEC Bot Guard** enabled and the mu-plugin **Active**.
2. Check the detected **Events URL slug** and **Single event URL slug** on the General tab. The default protected patterns and example out-of-window URLs use the detected slug.
3. On the **Caching** tab, make sure caching is enabled and `WP_CACHE` is `true`. Clear stale entries after upgrading.
4. On the **Bot Blocking** tab, review the user-agent list. Leave **Allow Googlebot** off unless you need Googlebot to crawl dated archive URLs.
5. Optionally enable the **Date Window** to return `410 Gone` for dates outside the configured window.
6. If you want request history, enable **Request Logging** on the Advanced tab and open the **Logs** tab.

Every option and its default is listed in the [settings reference](../reference/settings.md).

## Detected TEC slugs

The General tab reads the **Events URL slug** and **Single event URL slug** from **Events → Settings → General → Viewing** and shows preview links. New installs build default protected URL patterns from the detected events slug, so custom slugs such as `/calendar/` are protected without editing regexes.

If you upgraded from an earlier version, stored Protected URL Patterns keep their old values. Reset them on the Advanced tab to pick up the detected slug.

## Potential issues warning

The General tab warns when the site has more than 100 tags and the improved tag filter is off. The Events Calendar builds one canonical URL per tag on its front-end tag filter, running about two database queries per tag. The warning includes the query estimate for the current tag count. See [Front-end tag filter](../guides/tag-filter.md).

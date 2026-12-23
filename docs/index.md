---
title: TEC Bot Guard
description: Companion WordPress plugin for The Events Calendar that blocks, caches, and rate-limits bot traffic on dynamic event archive URLs.
slug: /
---

TEC Bot Guard is a companion WordPress plugin for [The Events Calendar](https://theeventscalendar.com/) (TEC). It reduces server resource usage from AI and scraping bots that hammer dynamic, query-string-driven event archive URLs such as `/events/list/?tribe-bar-date=...` and `/?post_type=tribe_events&eventDisplay=day&paged=2&eventDate=...`.

The plugin pushes the block, cache, and rate-limit decision as early as possible in the WordPress request path, so expensive TEC queries never run for traffic that does not need them.

## What it does

- **Page cache drop-in** — `advanced-cache.php` serves cached HTML for protected URLs before WordPress core loads.
- **Mu-plugin** — blocks out-of-window dates and rate-limits requests before TEC loads.
- **Plugin-level blocker** — blocks known bots on protected URLs and disables iCal/Outlook exports.
- **Date window** — returns `410 Gone` for calendar dates outside a configurable window, collapsing the infinite date tree crawlers walk.
- **Cache headers** — sends `Cache-Control` and `Expires` on rejected requests, embeds meta tags in cached pages, and answers `If-Modified-Since` with `304 Not Modified`.
- **Request logging** — opt-in JSONL log with a Logs tab and WP-CLI commands.
- **Performance tab** — replaces TEC's per-tag canonical URL building with a single-query tag filter shortcode.
- **WP-CLI** — status, cache flush, IP block/unblock, URL test, log management, and wide-range event seeding.

## Start here

- [Install and activate](getting-started/installation.md)
- [Configure the plugin](getting-started/configuration.md)
- [How the layers work](guides/how-it-works.md)
- [Settings reference](reference/settings.md)
- [WP-CLI commands](commands/wp-cli.md)

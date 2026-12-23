# TEC Bot Guard

Companion WordPress plugin for [The Events Calendar](https://theeventscalendar.com/) that limits server resource usage from AI and scraping bots hitting dynamic event archive URLs. **Documentation:** https://managingwp.github.io/tec-bot-guard/

<!-- BEGIN docs-index -->
| Section | Start here |
|---------|------------|
| Getting started | https://managingwp.github.io/tec-bot-guard/getting-started/installation |
| Guides | https://managingwp.github.io/tec-bot-guard/guides/how-it-works |
| Commands | https://managingwp.github.io/tec-bot-guard/commands/wp-cli |
| Reference | https://managingwp.github.io/tec-bot-guard/reference/settings |
| Contributing | https://managingwp.github.io/tec-bot-guard/contributing/development |
| History | https://managingwp.github.io/tec-bot-guard/history/changelog |
<!-- END docs-index -->

## Quick start

1. Download `tec-bot-guard-<version>.zip` from the [latest release](https://github.com/managingwp/tec-bot-guard/releases/latest).
2. Upload and activate it in WordPress under **Plugins → Add New Plugin → Upload Plugin**.
3. Make sure `WP_CACHE` is `true` in `wp-config.php`.
4. Configure it under **TEC Bot Guard** in the admin sidebar. The settings page has tabs for General, Bot Blocking, Caching, Date Window, Rate Limiting, iCal, Advanced, Logs, and Performance.

## What it does

- Serves cached event archive pages before WordPress boots (`advanced-cache.php` drop-in).
- Blocks known bot user agents on protected URLs and disables iCal/Outlook exports.
- Rate-limits by IP before The Events Calendar loads (mu-plugin).
- Rejects dates outside a configurable window with `410 Gone`.
- Adds cache headers on rejects and cache hits, including `304 Not Modified`.
- Logs protected-URL requests as JSONL with a Logs tab and WP-CLI commands.
- Offers a single-query front-end tag filter via `[tec_bot_guard_tag_filter]`.

## Development

- Plugin code and tests live in `tec-bot-guard/`.
- The Docker test site lives in `docker/` (`./control.sh up`).
- The load generator lives in `abuser/`.
- Build a release zip with `./release.sh`.
- The documentation site lives in `website/`; run `npm ci && npm run build && npm run verify` there.

Read the [development guide](https://managingwp.github.io/tec-bot-guard/contributing/development) before contributing.

## Licence

GPL-2.0-or-later.

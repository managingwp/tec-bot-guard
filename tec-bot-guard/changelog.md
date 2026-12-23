# Changelog

All notable changes to the TEC Bot Guard plugin.

## [1.0.0] - 2026-12-23

Initial public release.

### Highlights

- Early bot blocking, rate limiting, and date-window enforcement through the
  `advanced-cache.php` drop-in and mu-plugin layers, plus plugin-level
  fallbacks.
- Full-page cache for event archive URLs served before WordPress boots, with
  cache headers, expiry, and `304 Not Modified` support.
- iCal and Outlook export blocking, configurable bot user-agent blocking, and
  optional JS proof-of-work challenge mode.
- Tabbed settings page with cache controls, admin bar actions, cache status,
  and a single-query front-end tag filter.
- Opt-in JSONL request logging with a Logs tab, redaction filter, and WP-CLI
  log management.
- WP-CLI commands for status, cache flushing, IP block/unblock, log commands,
  and event seeding.
- PHPUnit test suite, Docker test environment, load generator, and Docusaurus
  documentation site.

---
title: Request logging
description: Enable the JSONL request log, view it in the Logs tab, and manage it with WP-CLI.
---

## Enabling logging

Request logging is **disabled by default** and adds no overhead while off. Enable it on the **Advanced** tab under **Request Logging**.

Each entry is one JSON object per line (JSON Lines) with these base fields:

| Field | Meaning |
|-------|---------|
| `ts` | ISO 8601 UTC timestamp |
| `ip` | Client IP address |
| `method` | HTTP method |
| `uri` | Request URI including query string |
| `ua` | User agent |
| `action` | What the plugin did (`cache_hit`, `blocked`, `passed`, and others) |
| `status` | HTTP status code where applicable |
| `layer` | `dropin`, `mu`, `plugin`, or similar |
| `note` | Extra context such as a cache key or reason |
| `ms` | Elapsed time in milliseconds when recorded by the plugin |

See [Actions and filters](../reference/actions-and-filters.md) for the full action list.

## Where logs live

The plugin resolves the log directory in this order:

1. **Manual override** in `log_dir` on the Advanced tab.
2. A sibling of the WordPress web root: `dirname(ABSPATH)/tec-bot-guard-logs/tec-bot-guard.log`. This directory is outside the web root and not HTTP-reachable.
3. `wp-content/tec-bot-guard-logs/tec-bot-guard.log`, protected with `.htaccess` deny rules and an empty `index.php`.

The first writable candidate wins. The logger writes best-effort: a failed write is dropped and never affects the response.

## Performance design

- Entries are buffered in memory and flushed once per request with a single append (`O_APPEND`), with no locking and no `fsync`.
- At most 10 entries are buffered per request; excess entries are dropped.
- The log rotates at `log_max_size` (default 5 MB), keeping the current file plus `.1` through `.4` rotated files.
- The log is informational only and is never read for enforcement decisions.
- Validation measured a median response-time impact of about 1.7% (+8 ms) with logging enabled. See [Validation results](../history/results.md).

## Logs tab

Open **TEC Bot Guard → Logs** to see:

- Status, directory, file size, entry count, and rotated file count.
- A filter by action and pagination (newest first, 50 entries per page by default).
- A clear-log control and 5-second auto-refresh via AJAX.

## Personal data

Request logs can contain personal data: client `ip`, `ua` (user agent), and request `uri` including query strings. To limit exposure:

- Logging is **disabled by default**; enable it only when you need request forensics.
- Use the `tec_bot_guard_log_data` filter above to redact, anonymize, or remove fields (for example, replace `ip` with `redacted` and unset `ua`).
- Keep the log directory outside the web root with restrictive permissions, and review or clear old log files with `wp tec-bot-guard log clear` according to your retention policy.

## Redacting entries

Use the `tec_bot_guard_log_data` filter to modify or remove fields before an entry is written:

```php
add_filter( 'tec_bot_guard_log_data', function ( $entry ) {
    $entry['ip'] = 'redacted';
    unset( $entry['ua'] );
    return $entry;
} );
```

## WP-CLI

```bash
wp tec-bot-guard log status
wp tec-bot-guard log path
wp tec-bot-guard log tail --lines=50
wp tec-bot-guard log clear
```

The log viewer and WP-CLI commands are documented on the [WP-CLI commands](../commands/wp-cli.md) page.

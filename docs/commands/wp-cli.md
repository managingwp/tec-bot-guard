---
title: WP-CLI commands
description: Manage status, cache, IP blocks, URL tests, logs, and seed events with wp tec-bot-guard.
---

All commands are registered under `wp tec-bot-guard`. In the Docker test environment, run them through `./control.sh wp tec-bot-guard ...` from `docker/`.

## `wp tec-bot-guard status`

Shows the plugin's enabled state and key options, plus whether the drop-in, mu-plugin, and `WP_CACHE` constant are present.

```bash
wp tec-bot-guard status
```

## `wp tec-bot-guard flush-cache`

Deletes cached page files. Rate-limit transients are not touched.

```bash
wp tec-bot-guard flush-cache
```

## `wp tec-bot-guard block <ip>`

Blocks an IP address by setting its rate-limit transient counter very high for one day.

```bash
wp tec-bot-guard block 192.168.1.100
```

## `wp tec-bot-guard unblock <ip>`

Removes the transient set by `block`.

```bash
wp tec-bot-guard unblock 192.168.1.100
```

## `wp tec-bot-guard test <uri>`

Checks whether a URI matches the plugin's protected URL patterns and reports whether it is protected.

```bash
wp tec-bot-guard test "/events/list/?tribe-bar-date=2024-04-09"
```

## `wp tec-bot-guard log`

| Command | Purpose |
|---------|---------|
| `wp tec-bot-guard log status` | Logging enabled/active state, directory, file path, file size, entry count, max size |
| `wp tec-bot-guard log path` | Print the resolved log file path; errors if no writable directory exists |
| `wp tec-bot-guard log tail [--lines=<n>]` | Print the newest entries as JSONL (default 50 lines) |
| `wp tec-bot-guard log clear` | Truncate the request log |

```bash
wp tec-bot-guard log status
wp tec-bot-guard log path
wp tec-bot-guard log tail --lines=20
wp tec-bot-guard log clear
```

## `wp tec-bot-guard seed-events`

Creates a deterministic spread of test events from `-months` to `+months` around today, including dates beyond the default ±6-month date window. Useful for testing date-window behavior end to end.

| Option | Default | Description |
|--------|---------|-------------|
| `--count=<n>` | `50` | Number of events to create |
| `--months=<n>` | `12` | Spread range in months; minimum 7 |
| `--force` | off | Delete previously seeded events (marked with `_tec_bot_guard_seed`) and recreate them |

```bash
wp tec-bot-guard seed-events
wp tec-bot-guard seed-events --count=100 --months=24
wp tec-bot-guard seed-events --force
```

By default the command is idempotent: if enough `tribe_events` posts already exist, it logs that the site is already seeded and exits.

---
title: Load testing
description: Use the abuser client and measure.sh to compare the Docker site with and without TEC Bot Guard.
---

A load generator that mimics the AI/scraping bot traffic seen in the real
access logs. It fires many concurrent requests at the dynamic event archive
URLs so we can measure server resource usage before/after the companion
plugin is active.

## Setup

```bash
cd abuser
pip install -r requirements.txt
```

## Usage

```bash
# Burst mode: fire a fixed number of requests.
python3 abuser.py --url http://localhost:8081 --requests 200 --concurrency 20

# Measure mode: run for a fixed duration and report throughput.
python3 abuser.py --url http://localhost:8081 --mode measure --duration 30

# Mimic a specific bot.
python3 abuser.py --url http://localhost:8081 --bot baiduspider --requests 100
python3 abuser.py --url http://localhost:8081 --bot bytespider --requests 100
```

## Options

| Flag | Default | Description |
|------|---------|-------------|
| `--url` | `http://localhost:8081` | Base URL to attack |
| `--requests` | `200` | Number of requests (burst mode) |
| `--concurrency` | `20` | Concurrent workers |
| `--timeout` | `10.0` | Request timeout (seconds) |
| `--bot` | `googlebot` | Bot UA to mimic: `googlebot`, `baiduspider`, `bytespider`, `chrome` |
| `--mode` | `burst` | `burst` (fixed count) or `measure` (fixed duration) |
| `--duration` | `30` | Duration for measure mode (seconds) |

## URL patterns generated

Mimics the exact patterns from the access logs:

- `/events/list/?tribe-bar-date=YYYY-MM-DD`
- `/?post_type=tribe_events&eventDisplay=day&paged=N&eventDate=YYYY-MM-DD`
- `/events/list/page/N/?tribe-bar-date=YYYY-MM-DD&outlook-ical=1`
- `/events/month/YYYY-MM/`
- `/events/YYYY-MM-DD/`

## Measuring resource usage

To measure the impact, run the abuser against the Docker site:

1. **Baseline** (plugin disabled): run the abuser and record CPU/mem/DB queries.
2. **With plugin**: re-run and compare.

See [Validation results](../history/results.md) for the comparison methodology.

From the `docker/` directory, `./measure.sh compare` runs both the baseline and
plugin-active passes and prints the comparison. Use `./measure.sh baseline` or
`./measure.sh plugin` for a single pass; `REQUESTS`, `CONCURRENCY`, and `BOT`
override the defaults (`200`, `20`, `googlebot`).

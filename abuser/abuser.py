#!/usr/bin/env python3
"""
TEC Bot Guard — Abuser client.

Mimics the AI/scraping bot traffic seen in the real access logs by firing many
concurrent requests at the dynamic event archive URLs. Used to measure server
resource usage before/after the companion plugin is active.

Usage:
    python3 abuser.py --url http://localhost:8081 --requests 200 --concurrency 20
    python3 abuser.py --url http://localhost:8081 --mode measure --duration 30
    python3 abuser.py --url http://localhost:8081 --bot googlebot --requests 100

Requires: requests (pip install requests)
"""

import argparse
import concurrent.futures
import random
import sys
import time
from collections import Counter
from datetime import datetime, timedelta

try:
    import requests
except ImportError:
    sys.exit("Error: 'requests' is required. Install with: pip install requests")


# ---------------------------------------------------------------------------
# Bot user-agents (from the real access logs)
# ---------------------------------------------------------------------------
BOT_AGENTS = {
    "googlebot": (
        "Mozilla/5.0 (Linux; Android 6.0.1; Nexus 5X Build/MMB29P) "
        "AppleWebKit/537.36 (KHTML, like Gecko) Chrome/151.0.7922.137 "
        "Mobile Safari/537.36 (compatible; Googlebot/2.1; "
        "+http://www.google.com/bot.html)"
    ),
    "baiduspider": (
        "Mozilla/5.0 (compatible; Baiduspider/2.0; "
        "+http://www.baidu.com/search/spider.html)"
    ),
    "bytespider": (
        "Mozilla/5.0 (Linux; Android 5.0) AppleWebKit/537.36 (KHTML, like Gecko) "
        "Mobile Safari/537.36 (compatible; Bytespider)"
    ),
    "chrome": (
        "Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 "
        "(KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36"
    ),
}

# ---------------------------------------------------------------------------
# Dynamic URL templates (from the real access logs)
# ---------------------------------------------------------------------------
def random_date(start_year=2020, end_year=2026):
    """Return a random date string in YYYY-MM-DD format."""
    start = datetime(start_year, 1, 1)
    end = datetime(end_year, 12, 31)
    delta = end - start
    return (start + timedelta(days=random.randint(0, delta.days))).strftime("%Y-%m-%d")


def random_month(start_year=2020, end_year=2026):
    """Return a random month string in YYYY-MM format."""
    return random_date(start_year, end_year)[:7]


def build_urls(base_url, count):
    """Build a list of dynamic event URLs mimicking the abuser patterns."""
    urls = []
    for _ in range(count):
        choice = random.randint(0, 4)
        if choice == 0:
            # /events/list/?tribe-bar-date=YYYY-MM-DD
            urls.append(f"{base_url}/events/list/?tribe-bar-date={random_date()}")
        elif choice == 1:
            # /?post_type=tribe_events&eventDisplay=day&paged=N&eventDate=YYYY-MM-DD
            paged = random.randint(1, 5)
            urls.append(
                f"{base_url}/?post_type=tribe_events&eventDisplay=day"
                f"&paged={paged}&eventDate={random_date()}"
            )
        elif choice == 2:
            # /events/list/page/N/?tribe-bar-date=YYYY-MM-DD&outlook-ical=1
            paged = random.randint(1, 5)
            urls.append(
                f"{base_url}/events/list/page/{paged}/"
                f"?tribe-bar-date={random_date()}&outlook-ical=1"
            )
        elif choice == 3:
            # /events/month/YYYY-MM/
            urls.append(f"{base_url}/events/month/{random_month()}/")
        else:
            # /events/YYYY-MM-DD/ (day view)
            urls.append(f"{base_url}/events/{random_date()}/")
    return urls


# ---------------------------------------------------------------------------
# Request worker
# ---------------------------------------------------------------------------
def make_request(session, url, user_agent, timeout):
    """Perform a single request and return (url, status, elapsed_ms)."""
    headers = {"User-Agent": user_agent}
    start = time.perf_counter()
    try:
        resp = session.get(url, headers=headers, timeout=timeout, allow_redirects=True)
        elapsed = (time.perf_counter() - start) * 1000
        return (url, resp.status_code, elapsed)
    except requests.RequestException as exc:
        elapsed = (time.perf_counter() - start) * 1000
        return (url, f"ERR:{type(exc).__name__}", elapsed)


# ---------------------------------------------------------------------------
# Main runner
# ---------------------------------------------------------------------------
def run_abuse(args):
    """Fire concurrent requests and report results."""
    session = requests.Session()
    user_agent = BOT_AGENTS.get(args.bot, BOT_AGENTS["googlebot"])

    # Build the URL list.
    urls = build_urls(args.url, args.requests)
    print(f"Target: {args.url}")
    print(f"Bot:    {args.bot} ({user_agent[:40]}...)")
    print(f"Requests: {args.requests}, Concurrency: {args.concurrency}")
    print("-" * 60)

    results = []
    start_time = time.perf_counter()

    with concurrent.futures.ThreadPoolExecutor(max_workers=args.concurrency) as executor:
        futures = [
            executor.submit(make_request, session, url, user_agent, args.timeout)
            for url in urls
        ]
        for i, future in enumerate(concurrent.futures.as_completed(futures), 1):
            results.append(future.result())
            if i % 50 == 0:
                print(f"  ...{i}/{args.requests} done")

    total_time = time.perf_counter() - start_time

    # Aggregate results.
    status_counts = Counter()
    errors = Counter()
    timings = []
    for url, status, elapsed in results:
        if isinstance(status, int):
            status_counts[status] += 1
            timings.append(elapsed)
        else:
            errors[status] += 1

    # Report.
    print("-" * 60)
    print(f"Total time: {total_time:.2f}s")
    print(f"Requests/sec: {len(results) / total_time:.1f}")
    if timings:
        print(f"Avg response time: {sum(timings) / len(timings):.0f}ms")
        print(f"Min response time: {min(timings):.0f}ms")
        print(f"Max response time: {max(timings):.0f}ms")
    print("Status codes:")
    for status, count in sorted(status_counts.items()):
        print(f"  {status}: {count}")
    if errors:
        print("Errors:")
        for err, count in errors.items():
            print(f"  {err}: {count}")

    return status_counts


def run_measure(args):
    """Run for a fixed duration and report throughput."""
    session = requests.Session()
    user_agent = BOT_AGENTS.get(args.bot, BOT_AGENTS["googlebot"])
    urls = build_urls(args.url, args.requests)

    print(f"Measuring for {args.duration}s against {args.url}...")
    start_time = time.perf_counter()
    end_time = start_time + args.duration
    count = 0
    status_counts = Counter()

    with concurrent.futures.ThreadPoolExecutor(max_workers=args.concurrency) as executor:
        futures = set()
        while time.perf_counter() < end_time:
            # Keep the pool saturated.
            while len(futures) < args.concurrency and time.perf_counter() < end_time:
                url = random.choice(urls)
                futures.add(executor.submit(make_request, session, url, user_agent, args.timeout))
            done = {f for f in futures if f.done()}
            for f in done:
                _, status, _ = f.result()
                if isinstance(status, int):
                    status_counts[status] += 1
                count += 1
            futures -= done

    total_time = time.perf_counter() - start_time
    print("-" * 60)
    print(f"Requests: {count}")
    print(f"Duration: {total_time:.2f}s")
    print(f"Requests/sec: {count / total_time:.1f}")
    print("Status codes:")
    for status, c in sorted(status_counts.items()):
        print(f"  {status}: {c}")


def main():
    parser = argparse.ArgumentParser(description="TEC Bot Guard abuser client")
    parser.add_argument("--url", default="http://localhost:8081", help="Base URL to attack")
    parser.add_argument("--requests", type=int, default=200, help="Number of requests")
    parser.add_argument("--concurrency", type=int, default=20, help="Concurrent workers")
    parser.add_argument("--timeout", type=float, default=10.0, help="Request timeout (s)")
    parser.add_argument(
        "--bot",
        choices=list(BOT_AGENTS.keys()),
        default="googlebot",
        help="Bot user-agent to mimic",
    )
    parser.add_argument(
        "--mode",
        choices=["burst", "measure"],
        default="burst",
        help="burst = fixed request count; measure = fixed duration",
    )
    parser.add_argument("--duration", type=int, default=30, help="Duration for measure mode (s)")
    args = parser.parse_args()

    if args.mode == "measure":
        run_measure(args)
    else:
        run_abuse(args)


if __name__ == "__main__":
    main()

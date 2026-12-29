---
name: upgrade-large-shop-figures
description: How long the update from 2026.4.10 to 2026.11.0 takes on a large shop, its longest statements, what a 30/60/120 s server limit, a closed tab and a second press do, and opcache behind PHP-FPM
---

## How big was the shop, and where was it run?
- Made-up rows: about 100,000 orders with lines, 200,000 contacts, 965,000 visitor rows, 20,000 products; 1.1 GB. MariaDB 10.11, Apache with PHP-FPM 8.3; once more on MySQL 8.0.46.

## How long does it take?
- Full speed: 29 s in one request, no pause (confirmed 1, 2026-12-29). 6.9 s of it was the join `data/information-schema-no-join.md` removed; next the two new `visitor_content_hourly` indexes, 1.6 s each.
- MySQL 8.0, other work beside it: 43 s with one pause; the same columns, indexes and money figures as on MariaDB (confirmed 1, 2026-12-29).
- Database held to a tenth of a core: 232 s, the longest statement about 15 s (one of those indexes).

## What does a server limit do?
- PHP-FPM's `request_terminate_timeout` on that slow database (confirmed 1, 2026-12-29): 120 s and 60 s never cut it, the runner's own pause (30 s) comes first; 30 s cut it four times, each time further on, and the page then asks for Continue.
- After each run the schema was the same as the uncut run's, and so were the table checksums, but for times and the password hash of the account that signed in.
- PHP's `max_execution_time` and a proxy's limit were not tried.

## And a closed tab or a second press?
- The request on the server goes on without the tab. Opened again, the screen says another upgrade is running, asks every 5 s and goes on by itself. A second press is refused the same way.

## Does the new code answer at once after the files are replaced?
- Yes, also with `opcache.validate_timestamps=0`: the updater of 2026.4.10 resets the cache. While that old updater copies in place (0.6 s), single requests can answer 500; the replacement of today has no such window (`platform/update-replace-window.md`).

Related: docs/memory/release/migration-long-steps.md, docs/memory/release/upgrade-test-from-tag.md

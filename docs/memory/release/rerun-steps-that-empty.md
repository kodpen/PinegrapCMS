---
name: rerun-steps-that-empty
description: Which steps of the versions Repair Software offers for a rerun (2026.1 on) empty, drop or reset something, and what each does the second time
module: update
---

## Which steps lose something when they run again?
- None that matters now: 2026.3.4 and 2026.3.8 (visitor statistics) and 2026.4.1 (article views) leave a site alone that is past them (`visitors/visitor-rollup-consistency.md`, `visitors/article-view-backfill-once.md`).
- Left as they are: 2026.3.2 and 2026.3.3 empty `perf_log` and `perf_stats` (they fill again), 2026.2.7 drops the automatic IP bans, 2026.2.6 turns a firewall log kept 30 days into 14.

## Which ones look like it and do not?
- Guarded or empty the second time: `waf_log` (2026.2.6), the cache `page_translations` (2026.4.9), the dashboard note's column (2026.4.2), `custom_apps` and `local_sale_history*` (retired tables), event subscriptions without an application (2026.4.4).
- 2026.4.2 builds the pages' tag cloud rows again from the same keywords.

## How was it checked (2026-12-28)?
- Every TRUNCATE, DROP, DELETE and UPDATE of the 2026 steps read; a filled site run again from 2026.4.10, 2026.4.2, 2026.3.8, 2026.3.7, 2026.3.3 and 2026.1 and every table compared with the copy before.

Related: docs/memory/release/rerun-upgrade-steps.md

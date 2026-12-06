---
name: page-revisions-retention
description: How long page revisions are kept: the count and age rules, the trim after each write, the daily sweep and which pages it picks (#12850), the Features settings
module: page_revisions
---

## How long are revisions kept?
- `PAGE_REVISIONS_KEEP` (30) and `PAGE_REVISIONS_DAYS` (90) from config, clamped by `pg_page_revisions_retention()` (1–500, 1–3650). A row goes only when beyond the last `keep` AND older than `days` (`pg_page_revisions_expired()`, pure). `pg_page_revisions_trim()` runs after every write (`LIMIT keep, 1000`).

## What does the daily sweep do?
- `job.php` runs `pg_page_revisions_sweep()` daily (state `data/temp/page_revisions_sweep.json`): rows of deleted pages (no delete path knows this table; a new page drops the rows of its id at once: `page-revisions-reused-id.md`), then up to 1,000 pages over `keep` whose oldest row is past the `days` cutoff (`pg_page_revisions_sweep_pages_sql()`, #12850). Before, pages with only young extra rows took the 1,000 places daily.

## Where are the settings?
- Site Settings › Features › Page Revisions (`pgset-revisions`); an empty or non-numeric box keeps the stored value (1 would let the sweep keep one revision).

Related: docs/memory/designer/page-revisions.md, docs/memory/designer/collection-revisions.md

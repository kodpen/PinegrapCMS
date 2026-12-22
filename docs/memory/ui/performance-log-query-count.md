---
name: performance-log-query-count
description: Cost of opening the Performance Log: 33 queries, none a row; on a slow server the wait is perf_stats pages read from disk; the hour-first key (11.0.341), its warm cost and the cure
---

## How many queries does the Performance Log run?
- 33, none a row, the same for every period, area, search and sort. Two are the screen's own (one grouped read of `perf_stats`, 50 rows of `perf_log`); the rest is the shared frame (sign-in, menu, footer, the monitor's own row).
- About 0.02 s CPU on the average opening. There are no tabs and no next page: 25, 25 and 50 rows by design (`performance-log-hunt.md`).

## Then what does it wait for on a slow database server?
- For pages of `perf_stats` read from disk, not for the number of queries. Sandbox (MariaDB 10.11, 128 MB buffer pool), 220,000 buckets of 6,000 pages over 30 days (62 MB of data) and 60,000 `perf_log` rows; "cold" is the first opening after a restart of the server, pages are 16 KB:

| View | Warm | Cold | Pages read cold |
|---|---|---|---|
| Last 24 hours | 0.08 s | 0.22 s | 2,714 |
| Last 7 days (first opening) | 0.19 s | 0.38 s | 3,778 |
| Last 30 days | 0.44 s | 0.62 s | 4,741 |
| 30 days, Backend | 0.18 s | 0.32 s | 2,669 |
| 30 days, a search | 0.24 s | 0.46 s | 4,741 |

- An estimate, not a measurement: at 5 ms a page 3,778 pages are 19 s, the size of the reported 18 s.
- Measured with the old primary key (`bucket_key`, `hour_start`): it began with a hash, so the buckets of one hour lay all over the table. Seven days read the whole table; 24 hours (a thirtieth of the rows) still touched three quarters of its pages through `idx_hour`.
- No rewrite of the query lowers the pages: every view needs the sums of its period.

## Which key does `perf_stats` have now, and what did it change?
- PRIMARY KEY (`hour_start`, `bucket_key`), no `idx_hour`: step 11.0.341 (`upgrade_2026_11_0_perf_stats_key()`), one ALTER, about 1 s for 200,000 buckets; a new site gets it from the same step. Decision: `workflow/decisions-made-schema-79.md`.
- Pages of the grouped read, cold: 24 hours 2,656 to 138, 7 days 3,465 to 952, 30 days no better.
- With the table in memory (200,000 buckets, 6,000 pages) 24 hours went from 109 to 61 ms, but 7 days from 195 to 402 ms and 30 days from 0.39 to 1.6 s: rows come hour by hour, so each one looks up another long label in the temporary table; before, a page's buckets came together.
- The cure, measured, same sums: group by `bucket_key` first (`MIN(label)`, `MIN(area)` and the sums), then the outer query by `label, area`: 7 days 0.19 s, 30 days 0.58 s. A larger `tmp_table_size` does not help.
- `perf_log` KEY (`duration_ms`) was refused: 24 hours read more pages (42 to 171) and every slow request pays for it (`platform/performance-monitor-cost.md`).

## Were the reported 18 s today's screen?
- Probably not: the reports run to 2026-12-21, and the one grouped read in place of three (`performance-log-screen.md`) landed that evening. Reports of later builds show what is left.

## What would the report have had to hold?
- The script's average query count and CPU beside its average time (`perf_stats.total_queries`, `total_cpu_ms`): 33 queries and 0.02 s of CPU in 18 s say at once "not the count, a heavy read".
- The size of `perf_stats` and `perf_log`, the server's buffer pool size, the median answer time of a read by key, and the build each slow hit was on.

Related: docs/memory/ui/performance-log-screen.md, docs/memory/platform/database-answers-slowly.md, docs/memory/platform/performance-monitor-cost.md

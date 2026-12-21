---
name: database-answers-slowly
description: Every screen of a site takes many seconds while PHP, CPU and disk are free: the database server answers each query slowly; how it was told apart on one shared host (2026-12-21) and what follows
---

## What was seen?
- Owner (2026-12-21): every screen of a running site took 20 to 30 s and the notes page did not open for minutes; "no problem for years, then at once".
- The account of `cron-jobs-start-together.md`. Outside the cron bursts it sat at a quarter of its CPU, 0.1 % of its disk rate and a fifth of its memory, and a light request still took 0.5 to 11 s.

## How was the database told apart?
- Two requests sampled side by side every eight seconds for six minutes. A URL-called PHP file that only defines a function (no `init.php`, no query) answered in 0.3 to 0.5 s nearly every time, as a static file did; `manifest.php` (`init.php` and its queries) took 0.4 to 7.7 s in the same seconds. So PHP, the web server and the network were not the wait.
- The Performance Log: the average time is many times the CPU. The public blog list 3.6 s with 0.46 s CPU and 144 queries, the dashboard 3.1 s / 0.54 s / 202, a settings pane 2.7 s / 0.54 s / 495. A public page has no session, so the session lock is not the base cost: it multiplies it in the panel.
- In the host's database tool `SELECT * ... LIMIT 25` on tables of the site took 18 to 26 ms, the one-row `config` table 4 ms, a second run no faster. A healthy server answers these in under a millisecond.
- So the count of queries is the page's time: at 4 to 25 ms each, 150 queries are 0.6 to 4 s and 500 are 2 to 12 s, before any burst. One heavy screen opened beside the samples (the Site Log with its error lines) slowed every database request of the site for a minute.
- The server: InnoDB buffer pool 128 MB (the default) for the whole shared server, beside a MyISAM key buffer of 8.5 GB. The site's database: 484 tables, 305 MB, all but three InnoDB; the account 11 GB. In the three and a half days since its restart the server had read 11.5 TB from disk for InnoDB (about 36 MB a second); 5 % of page requests missed the pool.
- `max_user_connections` was 25: the site's log held error 1203 twice in half an hour, when slow requests piled up.
- Not known: whether the pool was larger before that restart; only the host can say. No row lock explains it: the longest row lock wait on the server was 4.6 s.

## What follows for a site?
- The host is asked for a larger `innodb_buffer_pool_size`, or the site moves. The product moved its tables to InnoDB in 2026.4.8 (`data/table-engines-and-row-size.md`); a server tuned for MyISAM serves them from disk.
- Fewer cron starts at once (`cron-jobs-start-together.md`) and fewer queries a screen help. They do not cure it.

## What follows for the product?
- On such a host a screen's query count is its cost. The steps that cut it (`ui/settings-pane-later-parts.md`, the finished slow-screen steps of `platform/problem-report-first-reading.md`) weigh more than their sandbox milliseconds say: with the database on the same machine a query is 0.1 ms and 500 of them hide.
- A figure for a slow screen is given as queries and CPU beside the time, never the time alone.
- The site says it itself, and the Performance Log opens there: `plans/database-answer-time.md`.

Related: docs/memory/platform/cron-jobs-start-together.md, docs/memory/platform/session-lock-light-requests.md, docs/memory/platform/performance-monitor-cost.md, docs/memory/data/table-engines-and-row-size.md

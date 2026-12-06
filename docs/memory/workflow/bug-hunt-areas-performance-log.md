---
name: bug-hunt-areas-performance-log
description: Bug hunt of the Performance Log screen (2026-12-06, #13945): five faults fixed, no issue opened, what was read clean and what was left
---

## What was the area?
- `view_performance_log.php`: the period and area filters, the search over `perf_stats.label` and `perf_log.request_url`/`script_name`, the sort whitelists of the two page tables, the clear action, the summary cards read from `perf_stats`. Rules of the screen: `ui/performance-log-screen.md`; of the monitor: `platform/performance-monitor-cost.md`. Tests: `tests/performance_log_screen_test.php`.

## What was fixed?
- The clear notice "Performance log data has been cleared." came back on every later visit: the screen never called `remove_form()`. It does after drawing.
- Status buckets (`[410]`) were printed in both page tables as a page of that name; they now read "Error responses (410)" through `pg_perf_label_display()`, as on the dashboard.
- Changing the period, area or search reset the sort of both tables: the toolbar form now carries `slow_sort`, `slow_dir`, `mem_sort`, `mem_dir` as hidden fields.
- A sort with ties (Area, Hits) let `LIMIT 25` keep any rows among them, changing between loads. Ties order by the table's default key (`avg_ms` / `max_kb` DESC), then label and area; the slow requests by `id DESC`.
- Average time and CPU were cut with `(int)` (1.9 ms showed as 1 ms); they are rounded.

## What was read clean?
- The whitelists: only listed keys reach ORDER BY, the query-count keys are added after the upgrade check. The search escapes with `escape_like()` then `escape()`. Array values in the address fall back to defaults. The clear is POST + token + `pg_log_clear_allowed()`.

## What was left, and why?
- The 24-hour period reads `perf_stats` buckets with `hour_start >= now - 86400`, so the first partial hour is left out of the cards and page tables (the slow requests list counts exact times). Under one hour of 24; a wider bound would count up to an hour too many instead. Not changed.
- The screen has no paging: the page tables show 25 rows and the slow requests 50 by design.

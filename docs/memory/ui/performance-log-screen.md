---
name: performance-log-screen
description: Performance Log screen (view_performance_log.php): who may clear it, the period select, the search box's character cap, the slowest requests table's labels and dates
---

## Who may open and who may clear the Performance Log?
- Opening: `validate_area_access($user, 'manager')` (role 2 and above).
- Clearing (the trash button and the `submit_clear` branch, which TRUNCATEs `perf_stats` and `perf_log`): `pg_log_clear_allowed(MASS_DELETION, USER_ROLE)` (`includes/fn/forms.php`), the activity log's rule: administrators, or everyone when mass deletion is on. Others see no button, and a post is refused with "Access denied" and logged (decision in `workflow/decisions-made-product-21.md`, #5843). Before, any screen user could clear it.

## Which period does the select show?
- `range` is `1`, `7` (default) or `30` days, read as a string from the address. The option loop compares `(string) $value === $range`: PHP holds the numeric keys of `$range_options` as integers, and the strict compare without the cast never matched, so the select showed "Last 24 hours" over the 7-day list and changing Area sent `range=1` (#9041). `view_waf_log.php` builds its period select the same way.

## How is the search term cut?
- `pg_log_search_term($value, 200)`: trimmed, cut by characters with `mb_substr()`; the box carries `maxlength="200"`. Before, `substr()` cut 200 bytes, a Turkish letter could be split, `h()` printed the broken text as an empty box and nothing was found (#5839).

## How does the slowest requests table read?
- The HTTP method column is `lang('HTTP method')` ("Yöntem"): the short key `Method` is "Metod" for other screens (`erp/erp-translation-traps.md`).
- Its time is `prepare_form_data_for_output(…, 'date and time')`, the site's format as on the audit trail, not a fixed `Y-m-d H:i:s` (#5840).

## How does the screen read its summary and page tables?
- One grouped read of `perf_stats` for the period (`pg_perf_report_sql()`, a row per page and area, unbuffered; its two forms: `performance-log-query-count.md`); `pg_perf_report()` (`includes/fn/seo.php`) makes the summary cards, Slowest Pages and Most Memory-Intensive Pages from it, keeping the best 25 of each while the rows stream in (`tests/performance_log_screen_test.php`).
- `pg_perf_report_read()` answers null when the read failed or ended among its rows: a notice above the cards says "The database did not finish reading these records.", cards and tables show a dash, never zeros or part sums.
- Each table keeps the order it had in SQL: the chosen column, then its default key (average time, top memory) descending, then page and area ascending, page compared without case as the collation did.
- Why: the screen grouped `perf_stats` three times, twice sorted by an aggregate; on a site with 60 MB tables it hit the server's 60 s limit (plan `database-answer-time`, DA3).
- Measured on a sandbox (MariaDB 10.11) with 247,000 buckets / 12,000 pages (139 MB) and 154,000 `perf_log` rows: the three reads took 5.0–6.0 s for 30 days and 1.3 s for 7; the one read and `pg_perf_report()` take 0.5–0.6 s and 0.3 s, at 1 MB peak memory. The whole screen: 30 days 6.3–7.4 s before, 1.3–1.7 s after.
- Slowest Individual Requests keeps its query (`perf_log`, `ORDER BY duration_ms DESC, id DESC LIMIT 50`): 0.4 s for 30 days on `idx_timestamp` plus a sort, not the cost there; what the screen reads from disk and which keys would cut it: `performance-log-query-count.md`.

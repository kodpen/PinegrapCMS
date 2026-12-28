---
name: site-log-performance-log-hunt
description: Bug hunt of the Site Log and the Performance Log after their rewrites for fewer queries (2026-12-22): six faults fixed, how each showed, what read clean, what was left
module: site_log_merged, site_log_list, seo
---

## What was looked at?
- The Site Log on the list table driver, plain and with Show Error Logs on (#17464), and the Performance Log's one grouped read (#17344, #17499), on a sandbox: 1,500 log rows six to a second, a 400-entry `error_log` over 41 days, 200,000 `perf_stats` buckets. Every sort walked batch by batch, the ids counted against the total.

## What was fixed on the Site Log?
- Sorted by description, the plain list lost rows and showed others twice (1,501 rows: 1,288 distinct read) once messages shared a long beginning. MySQL orders a LONGTEXT by its first `max_sort_length` bytes, the keyset compared whole values. The column sorts by `LEFT(log_description, 120)`.
- An error log entry with a byte outside UTF-8 had an empty message, was found by no search and, sorted by description, ended the list and the Excel file: the cursor could not be written. `pg_site_log_error_entries()` replaces the bytes (`pg_json_utf8_substitute()`).
- Rows picked, then a type button: the bar kept "2 selected", the Excel file held one. The type no longer narrows picked rows.
- "All 1,790 rows selected" exported 1,791: every action, the export too, writes a log line. The source names `created`, and the merged list keeps to the selection's `as_of`.
- View All with Show Error Logs on started at the oldest row of the log table; older entries of the files were left out, and after Delete All Site Logs it showed fewer than Last 30 Days. `pg_site_log_error_oldest()` reads the first entry of each file.

## What was fixed on the Performance Log?
- A grouped read the server refused or cut off (a statement time limit, a killed query) showed zeros and "No data yet for the selected period.", or a part of the sums as the whole: a loop over an unbuffered result ends the same way for an error as for the last row. `pg_perf_report_read()` asks the error number after it; cards and tables show a dash under a notice that the records were not read (in a table's cell a phone cut the sentence).

## What read clean?
- Time order both ways, user, IP address and two-level sorts, plain and merged: no row lost or twice, equal seconds and rows without a user or an address included; the count equals the rows read.
- Search with Turkish letters (`ışık`, `İrem`, `ILETISIM`, `SIFRE`, `!admin`), alone and with a type; the range and the row times in the site's time zone; a manager gets the log table alone whatever the request says.
- `pg_perf_report()`'s order and ties, a search that finds nothing.

## What was left, and why?
- The Show Error Logs switch and the delete buttons returned the list to Last 30 Days until #22475: their forms now post to the address of the period (`pg_site_log_list_address()`) and the redirect keeps it.
- An error entry's id shifts when its file is rotated or its start leaves the range between picking and exporting; the ids are made per request.

Related: docs/memory/ui/site-log-merged-batches.md, docs/memory/ui/site-log-paging.md, docs/memory/ui/performance-log-screen.md, docs/memory/ui/list-table-driver-hunt.md

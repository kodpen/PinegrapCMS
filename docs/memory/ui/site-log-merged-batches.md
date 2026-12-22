---
name: site-log-merged-batches
description: Site Log (view_log.php) with Show Error Logs on: read in batches instead of a 52 MB page (#17464), the driver's page source, order, type filter, search, Excel export, figures before and after
module: site_log_merged
---

## Why was the Site Log slow?
- Not its queries: 36 a visit, the panel's own among them, none a row. With "Show Error Logs" on (kept in the session) every log row of the range and every entry of the error log files was read, sorted, drawn and sent as one page. View All ended at the 512 MB memory limit with HTTP 500.
- The plain list was light already. It only lost a `COUNT` over the whole `log` table, asked to know whether Delete All Site Logs is drawn: one query now reads the oldest time and whether a row exists.

## What are the figures?
- Sandbox, MariaDB on the same machine, 200,000 log rows (33,000 in 30 days) and a 3.3 MB `error_log` of 20,000 entries:

| View | Before | After |
|---|---|---|
| Error logs on, 30 days | 36 queries, 2.4 s CPU, 2.6 s, 52.6 MB sent, 438 MB memory | 35 queries, 0.10 s, 0.28 MB sent |
| Error logs on, View All | HTTP 500 after 3.2 s | 35 queries, 0.12 s, 0.28 MB sent |
| Plain, 30 days | 36 queries, 0.04 s | 35 queries, 0.03 s |

- A next batch in time order takes 0.1 s. Another sort or a search still reads the range: 0.3 to 1.2 s for 30 days, up to 3.7 s for View All sorted by description.

## How are the batches made?
- `pg_site_log_list_source()` with the parameter `error_logs` = `1` and role 0 gives the driver a `page` callable (`pg_list_table_source()`): `pg_list_table_page()` hands every batch to it. Any other role gets the plain list, whatever it sends.
- `pg_site_log_merged_page()` in time order asks the table for 101 rows after the cursor and adds the files' entries after it. For another sort it reads the range and sorts in PHP, since the files' entries are not in the database; an export reads and sorts once.
- The files are read whole for each batch (the php.ini log: its last 10 MB). The rows request raises its memory limit to 512 MB, as the screen does.
- An entry's id is a whole number above every `log_id` (`pg_site_log_error_first_id()`), so a selection can name it; it counts from the start of the range, not a key to store.

## Where does View All start?
- At the older of the log table's first row and the first entry of each file (`pg_site_log_error_oldest()`, read from the start of the file; the php.ini log from its last 10 MB).

## What do the type buttons and the search do?
- All, Site Log, Error Log and Warning send `type` with the rows request; the count beside the title follows.
- The search reads all a row shows (`pg_site_log_merged_text()`: relative time, badge, user label, message, its buttons, IP address) by the rule of `pgListTurkishMatch()`, as the browser did on the whole page. A change to the row's cells changes that function too: `tests/site_log_merged_test.php` compares the two.

## What about "Export this view to Excel"?
- It failed here before ("The Excel file could not be written."): the screen never answered a printed list's ticket. Now the server list's action writes it, picked rows included (`pg_list_view_export_scope()` hands them over as the source's `selection`), whatever type button is pressed; "Select all" stops at its moment.

## What would the problem report have had to hold?
- The size of the answer or the peak memory beside the time: 16 s with 36 queries looks like a slow database, 52 MB does not. `perf_log` has both the memory and the query count of a slow request; the report sends neither.

Related: docs/memory/ui/site-log-paging.md, docs/memory/ui/list-table-driver.md, docs/memory/platform/database-answers-slowly.md

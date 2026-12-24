---
name: export-file-whole
description: ERP Audit Trail, Visitor Report, Orders and Submitted Forms exports: the file is sent only once every row was read; a failed read gives an error page and no file, and marks no order
module: export_hold
---

## What does an export do when a read of its rows fails half way?
- No file is sent: the person gets the error page "The export file could not be created. Please try again." (500, or the busy page when the connection is lost). Export to Excel answers the same. The error is recorded in the error log with the query's place.
- The Site Log line is written only for a whole file.
- Before (#18753, #18754, PR #18756) the headings went out first: the error page was printed into the CSV, the workbook opened as if whole, and the visitor report just ended early, all with status 200.

## How does an export use it?
- `pg_list_excel_capture()` (if the list has an Excel form), `pg_export_hold_start()`, the rows, `pg_export_hold_ready()`, then the log line and what the export changes, `pg_export_hold_send($headers)`. The module is required by the screens that use it, not by `functions.php`.
- Between start and send `output_error()` throws (`pg_error_throws()`) and the uncaught exception lands in `pg_export_hold_stop()`; so `db_items()`, `... or output_error()` and a PHP error all end the same way, with no `try` in the screen.
- No header of the file is sent before `pg_export_hold_send()`: `header()` or `pg_csv_download_start()` in between would name the error page a CSV. The byte order mark is echoed by the export itself.
- A request that dies (no memory, no time) gives no row either: after a fatal error PHP skips the output handler and prints what the buffer holds, so `pg_export_hold_died()` empties it at shutdown; `pg_list_excel_finish()` calls it first, being registered earlier.
- A function that answers a failed read with an empty list does not throw: ask `mysqli_errno(db::$con)` after it (the field columns of Submitted Forms).

## Does a large report fill the memory?
- No: the rows go to `php://temp` in pieces of 64 KB (a file past 2 MB) and are sent in the same pieces. The Excel form shares the capture's stream, so its rows are stored once. A full temporary folder gives the error page.
- The visitor report's read stays unbuffered (`MYSQLI_USE_RESULT`). Its loop ends the same way on the last row and on a broken-off read, so `mysqli_errno()` is asked after the loop.
- The download starts only after the last row was read; before, the first rows arrived at once.
- `pg_list_excel_send_stream()` sends the file's size first (`Content-Length`, with `zlib.output_compression` off), so a browser whose download was cut off reports it. No size goes out when a foreign output handler may change the bytes.

## When is an order marked as exported?
- Orders screen: after the whole file was sent and the connection still stands (`commerce/orders-export-portions.md`); ShipWorks: once the file is whole. `pg_order_export_done()` (`includes/fn/order_status.php`) moves complete orders to exported and clears their card data, for the single file, the Excel file, the zip and the ShipWorks feed. Before, both were done row by row, so an export that failed left orders exported and their card data gone, with no file.
- An error inside it does not stop the file, which may be the only place left with the card data: it is recorded, and the orders not reached stay complete.
- An order without a tax amount (NULL on a cart) is written as 0.00; on PHP 8 it ended both order exports.

Tests: `tests/export_hold_test.php`.

Related: docs/memory/platform/export-file-whole-lists.md (the other lists, ShipWorks), docs/memory/platform/list-excel-export.md, docs/memory/core/csv-exports.md, docs/memory/visitors/visitor-report-sql-pitfalls.md

---
name: orders-export-portions
description: Orders › Export reads and writes the orders in portions of 500, for the single file, the Excel file and the multiple files; time limit, when an order is marked exported, the zip on disk
module: order_export, zip_stream
---

## Why does Orders › Export read the orders in portions?
- It read every order, recipient and line, and the answers of every form of the site, into memory before the first row: with `memory_limit` 128M the export of about 9,000 orders ended in an empty page with status 500 (#19367).
- Now `includes/fn/order_export.php` reads the ids of the filtered orders first, then 500 orders (or 5,000 lines) at a time with their recipients, lines, taxes, tracking numbers and form answers, and writes their rows before it reads the next. All reads share one snapshot transaction, so an order changed meanwhile is not half old, half new.
- 30,000 orders with 92,000 lines at 128M: 7.4 s for the single file, 6.1 s for the multiple files. Excel of that size is sent as CSV (`list-excel-export-limits`).

## What stays the same in the file?
- The bytes: columns, their order, encoding and the order of the rows. The custom billing and shipping columns stand in the headings, so their names are read for all orders before the first row.
- `tests/fixtures/order_export/` holds the files the export wrote before the portions; the test compares them at portions of 500, 3 and 1. A wanted change of a column changes the fixtures too.
- Orders without a number (carts) had no fixed order among themselves; ties are now sorted by id.

## Where does the file name the payment provider?
- `payment_provider`, before `order_note` (`order-buyer-note.md`) and, when an order of the file holds its tax, `prices_include_tax` (`prices-with-tax-papers.md`), at the end of an order's row in the single file, the Excel file and the zip's `orders.csv`: after the custom billing fields, so a program that reads the file by position finds every other column where it was.
- After them, when an order of the file goes by one, `tax_number` and `tax_office` (`order-own-tax-number-papers.md`); `tax_lines` stays last.
- `pg_order_export_provider()`: the provider's name (`payment-provider-of-order.md`), empty for a cart, an order with nothing to pay, one whose money has not arrived, and an order that does not say who took the payment.
- After them `certificate_on_file`, only when an order of the file was sold exempt by the box (`order-no-certificate-on-file.md`).

## When is an order marked as exported?
- After the last byte was sent and only if the visitor is still connected (`connection_aborted()`): a closed page or a cut download leaves every order complete, its card data in place. The marking goes on if the page is closed after that, 500 orders a transaction, so the list shows the last orders as exported some seconds after a very large file.
- What the network holds on its way counts as sent: a file of a few MB cut in its last part can still be marked.

## What happens when the server's time limit is too short?
- The limit is lifted where the host allows it. Otherwise the export stops at 80 % of `max_execution_time`, and in any case at 50 seconds, before the usual 60 seconds of a web server: the page says about how many orders one export takes and asks for a shorter period. No file, no order marked.

## Where are the multiple files kept?
- `includes/fn/zip_stream.php` packs each CSV into a temporary file while the rows are written (`tmpfile()`-like, gone when the request ends, also after an error). A full temporary folder gives the error page.

Tests: `tests/order_export_test.php`.

Related: docs/memory/platform/export-file-whole.md, docs/memory/commerce/order-export-filter-joins.md, docs/memory/platform/list-excel-export-limits.md

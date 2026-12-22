---
name: erp-series-clash
description: Why Settings refuses an invoice series that returns or invoices already hold numbers in (PGF to PGFI and back), and what a wait for the series row says (#17626)
---

## Which invoice series does Settings refuse?
- Site Settings › Accounting › Documents › Invoice series: `erp_series_refusal($series, $current)` (`includes/erp/numbering.php`), asked in `accounting.save.php` before anything is written; the error on the field names the series and the kind.
- Invoices and returns of one direction share `erp_invoices.uniq_number` (direction, series, number, issue_year), and each kind counts on its own `erp_document_series` row. Refused: a series the change gives to one kind while the other kind holds numbers in it, in any year, cancelled documents included.
- PGF to PGFI with sales returns in PGFI; PGFI to PGF with sales invoices in PGFI (the next return would meet them); the same for purchase invoices (`A`) and their returns (`AI`).
- Allowed: a series the store's own invoices used (PGF to ABC and back), and a series left as it is, so the other settings of the screen stay savable. A store already stuck on PGFI with no invoice there may go back to PGF.
- Delivery notes, quotes and purchase orders have tables, and so keys, of their own: PGFS or PGFT is not refused.
- Before: the change was saved, then every issue was refused with "Duplicate entry … for key 'uniq_number'", the counter rolled back each time.

## Why does erp_next_number() not start after the highest number in the table?
- It would move the clash, not end it: a return starting after invoice 5 takes 6, and the next invoice, counting on its own row, asks for 6 and is refused. Now sales stop instead of returns.
- Reading the table at every take would leave each kind's own run with holes, and a series must run without gaps. Two kinds in one series are kept apart, not interleaved.

## Why is PGFI refused before the first return? (#17782)
- A return takes its own invoice's series + `I` (`erp_return_series()`), so invoices issued in PGF send their returns to PGFI after any change. A series that is an earlier sales series + `I` is refused with or without returns; a store that issued nothing in PGF may take PGFI.
- A store that made the change on an older version is not repaired: returns of its PGF invoices stay refused. `ERP_RETURN_SERIES` in `config.php`, set to a series nothing uses (for example PGR), numbers all returns there and lets them through.

## What does a save say when the wait for the series row runs out?
- "Another document is still taking its number; try again in a moment. No number has been used." (`erp_number_error_text()`, for 1205 and 1213). The save rolls back; the API sends the sentence in its own error (422 `validation_failed`).
- The `INSERT … ON DUPLICATE KEY` waits first, not the locking read. Its error reached the person as the database's own English text; the read went through `db_item()`, which ends the request with "Query failed.".

Tests: `tests/erp_document_numbers_test.php`. Related: docs/memory/erp/erp-document-numbering.md, docs/memory/erp/erp-return-documents.md, docs/memory/erp/erp-lock-order.md

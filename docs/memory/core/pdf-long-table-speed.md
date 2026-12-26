---
name: pdf-long-table-speed
description: Why a PDF with a long table (the ERP reconciliation letter, an account's statement) was slow in dompdf, how its rows are held back page by page, which papers take it, figures
module: pdf_long_table
---

## Where did the time of a long letter go?
- Into dompdf, not the database. A letter lists at most 400 movements, so an account of 30,000 costs the PDF as much as one of 400 (#21497).
- At each page break dompdf resets every row still to come and measures it again: rows times pages. The columns' widths are locked after the table's first page, so that work changes nothing on paper.

## What keeps it quick?
- `pg_pdf_long_table_prepare($dompdf)` (`includes/fn/pdf_long_table.php`), after `pg_pdf_rtl_prepare()` and before `render()`. From a table's second page on, `begin_page_reflow` takes the rows the page cannot hold out of the table and gives them back for the next page. The embedded library is not changed.
- A page is given twice the rows it holds of the lowest row on the page before, and ten more.
- After `render()` ask `pg_pdf_long_table_failed($rows)`: true when a page took all it was given (rows suddenly far lower). Such a paper is drawn again without it, so it costs both drawings.

## Which papers take it?
- Every one through `erp_invoice_pdf()`: invoice, quote, purchase order, delivery note, reconciliation letter, an account's statement.
- Not `pg_privacy_export_pdf()` and `ws_talk_document_pdf()`: not measured with a long table.
- Left to dompdf as before: a table's first page, a table with a `<tfoot>`, with several `<tbody>` still to come, or inside another table.

## Is the paper the same?
- Byte for byte but for creation time and file id: letters and statements in English, Turkish, Arabic (also mirrored) and of a euro account, tables with rows of uneven height, row spans, counters (2026-12-26). Test: `tests/pdf_long_table_test.php`.

## Why is its state a new stdClass?
- Cast from a written-out array (`(object) array('held' => array(), …)`) it crashed PHP 7.1 (7.1.33) or read back wrong values once several papers were drawn in one process; with `new stdClass` and its fields set, the same tests pass three times out of three. An object that holds others in a ring is built that way.

## What are the figures?
- `GET /erp/accounts/{id}/reconciliation` at 30,000 movements: 2.5 s before, 1.4 s after, on MariaDB and MySQL 8.0 alike (PHP 8.6 with OPcache, 2026-12-26). About 1.0 s of it is the PDF, the rest reads the 30,000 movements for the running balance.
- The API renders the letter's HTML once and hands it to `erp_pdf_letters_api_warn()`; before, the check for letters the font lacks rendered it again.

Related: docs/memory/core/dompdf-embedding.md, docs/memory/erp/erp-reconciliation-letter.md, docs/memory/erp/erp-statement-pdf.md

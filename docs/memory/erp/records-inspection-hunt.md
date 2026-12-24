---
name: records-inspection-hunt
description: Bug hunt of a tax inspection (2026-12-23, PR #19194): two years of invoices, returns, receipts, expenses and counts from the lists, ERP Export, the Accountant pack and the reports
---

## Which path was hunted?
- The tax office or an auditor asks a firm for two years of its records within a week. A sandbox held about 20,000 documents over two years, in USD and EUR, with returns, cancelled documents, receipts and expenses; PHP had 128 MB. It held no delivery notes; those were read in code only.

## What did it fix?
- A return kept no name, tax number or address of its own: after the customer was renamed, an old return showed today's. `erp_invoice_return()` copies them as an invoice does (`erp-manual-invoice-form-and-snapshot.md`).
- ERP Export of two years of invoices ended in a memory error (302 MB). The documents are read and written in slices, 30 MB; the file is the same byte for byte.
- The Accountant pack of a busy year ended in a memory error (152 MB, now 62 MB) or at the time limit: the limit is renewed for each document's PDF (`erp_accountant_more_time()`).
- Stock counts listed 200 with no word: all are listed. Incoming e-invoices (2,000) and Profit and loss (500 products, 500 accounts) now say under the list that it is cut.

## What read clean?
- Count, net, VAT and total of sales, returns, purchases and expenses are the same in the pack, the VAT report and the tables, over four periods with foreign documents and the edges of a month and a year; the pack's balances are the ledger's.
- The CSV files of invoices and receipts hold the documents of 31 December and 1 January on the right side. Tax numbers keep their leading zeros, and a typed text that begins with `=` is guarded (`pg_csv_formula_guard()`).
- The Invoices list, its drawer, the files list and the API show the name stored on the document.

## What was left?
- Net sales in Profit and loss differ from the pack by 2 to 3 minor units in a period with foreign documents: one rounds each line, the other each document.
- The export of the Audit trail, Excel or CSV (`erp_audit_csv()`) stops at 50,000 lines with no word (issue #19248).
- Receipts, cheques and delivery notes store no customer name of their own, so they show the account's name of today.
- The pack has no sheet of delivery notes or stock counts, and does not explain gaps in the numbers; a cancelled document is listed with its number.
- Returns written before the fix have no copy and still show the account's name of today.

Tests: `tests/erp_return_hunt_test.php`, `tests/erp_export_long_period_test.php`, `tests/erp_accountant_long_period_test.php`, `tests/erp_lists_say_cut_test.php`.

Related: docs/memory/erp/erp-accountant-pack.md, docs/memory/erp/erp-export-direction-and-dates.md, docs/memory/erp/erp-long-lists-hunt.md

---
name: erp-screens-speed-census
description: Speed census of the ERP screens, measured again 2026-12-26: which are cured and by which cut, what is still slow, the figures with a year of rows and how they were measured
---

## How was it measured?
- Sandbox, MariaDB 10.11, Performance Log figures with its limit at 1 ms, average of five openings. 772 accounts, 4,250 invoices (10,200 lines), 3,600 till movements, 913 each of quotes, orders, notes and expenses, 560 shop orders. The frame alone is about 38 queries.

## Which screens were cut, and how much?
Before → after, a year of rows. The bytes of every page stayed the same but the till's.

| Screen | Queries | CPU ms | Time ms |
|---|---|---|---|
| Tax report, year | 121 → 91 | 291 → 171 | 447 → 295 |
| Tax report, Excel | 99 → 69 | 477 → 328 | 623 → 444 |
| Receipt, 55 open invoices | 194 → 84 | 20 → 17 | 60 → 47 |
| ERP home | 95 → 93 | 35 → 28 | 141 → 111 |
| Invoices, Overdue | 56 → 54 | 54 → 51 | 122 → 103 |
| Till of 3,164 movements, no period | 46 → 46 | 51 → 14 | 91 → 36 |

- Tax report: `erp_vat_report()` reads neighbouring months together up to `ERP_VAT_BLOCK_DOCUMENTS` (1,000) documents (`erp_vat_blocks()`); a document's lines are gone through once (`erp_vat_document_line_bases()`).
- `erp_accountant_documents_where()` names every direction and live status, so the read uses `idx_status`.
- Receipt: `erp_open_invoices()` sums the returns once and `erp_settlement_suggest()` takes the list it is handed.
- ERP home and Overdue: `erp_aging_invoices()` runs once; `erp_aging_summary()` takes its rows, the `overdue_or_on_road` filter serves the list and its count.
- Till: the latest 200 movements first (`erp-till-period.md`).

## What was cured before it?
- Cash forecast: `erp_cash_forecast_terms()` reads the accounts' terms once. Delivery Notes: rows in parts. Bank statement suggestions: the open invoices are read once for the statement.

## What is still slow?
- Profit and loss with 46,953 invoices: 466 queries, 1.9 s; what belongs to the documents was read in lists of 500 ids (#23246).
- Profit and loss, year: 136 queries, 96 ms CPU, 213 ms: `erp_stock_cost()` and `pg_bundle_items()` in `includes/erp/profit.php` still run for one product at a time.
- Tax report, Excel: about 140 of its 190 ms of writing is the zip compression. A lower level would make a larger file; left.
- Tax report, year: one document at a time is still added up in PHP; its queries that remain are the frame and one group a block.
- Bank statement, 60 lines naming an account: 104 queries at the first census, each line compared with every account's name; not measured again.
- Audit trail CSV 276 ms (14,400 rows), invoices CSV 361 ms at the first census; not measured again.

## Is an index missing?
- No. The till's latest movements read `idx_book` alone, the returns `idx_parent_invoice`, the tax documents `idx_status`.

Tests: `tests/erp_slow_reads_cut_test.php`, `erp_held_deposit_test.php`, `erp_on_behalf_reports_test.php`.

---
name: erp-screens-speed-census
description: Speed census of the ERP screens (2026-12-25): queries, CPU and time with one row and a year of rows, what grows, in which function, the cut and its size, worst first
---

## How was it measured?
- Sandbox, MariaDB 10.11, Performance Log figures, average of three openings. One record of each kind, then 772 accounts, 4,250 invoices (10,200 lines), 3,600 till movements, 913 each of quotes, orders, notes and expenses, 560 shop orders. The frame alone is about 38 queries.

## Which screens cost too much?
One row → a year of rows. "After" is queries; (m) was tried on the sandbox with the same page bytes, the rest is an estimate.

| Screen | Queries | CPU ms | Time ms | Excess | After |
|---|---|---|---|---|---|
| Profit and loss, year (its Excel 49→399) | 69→419 | 11→105 | 22→308 | A | 199 (m), about 125 with all of A |
| Cash forecast | 50→193 | 9→49 | 17→139 | B | 59 (m) |
| Receipt with money unallocated, 55 open invoices | 57→182 | 9→15 | 18→49 | C | 70 (m) |
| Bank statement, 60 lines naming an account | 45→104 | 9→108 | 16→156 | D | 45 |
| Bank statement, 45 lines naming none | 45→90 | 9→75 | 16→275 | E | 46, 200 ms less |
| ERP home | 84→93 | 11→48 | 24→177 | F, A | 86 (m), 150 ms |
| Tax report, year | 58→90 | 10→174 | 19→301 | G | 60 |
| Tax report, Excel | 38→70 | 5→322 | 13→432 | G | 40 |

- A: `erp_profit_report()` (`includes/erp/profit.php`) asks `erp_stock_cost()` once a product, and `pg_bundle_items()` and `erp_profit_costless_products()` once a product with no cost: up to 3 a product sold. Read the three for all products first.
- B: `erp_account_due_date()` once a coming repeat (45 repeats, 3 months: 135), from `erp_cash_forecast_items()`. Read the accounts' terms once.
- C: `erp_open_invoices()` (`includes/erp/settlement.php`) reads each invoice's returns, and `erp_receipt.php:363-364` calls it twice: 2 an open invoice, 400 at most. `erp_invoices_returned_totals()` does it in one.
- D: `erp_bank_statement.php:378`, the accounts of one name, 1 a line: one read. The CPU is each line compared with every account's name.
- E: `erp_bank_line_suggestion()` (`bank_import.php`), 1 a line of 4 ms, adding up all returns each time: read the open invoices once.
- F: `erp_aging_summary()` runs twice and reads all open invoices both times with the same text (26 ms each).
- G: lines and returns in blocks (`erp_vat_report()`, `erp_vat_with_return_rests()`), 1 a block; the CPU is every document drawn or written.

## Which are heavy with few queries?
- Delivery Notes print every note, no limit: 913 are 1.5 MB, 89 ms. A till without a period prints its whole book: 3,163 rows, 1.7 MB, 94 ms. Give both a limit that is said.
- Invoices, Overdue: 52 queries, 153 ms; `erp_aging_invoices()` twice, once for the "on the road" count: take it from the first.
- Audit trail CSV 276 ms (14,400 rows); invoices CSV 361 ms, 46 queries.

## Which pass 60 with none a row?
- Invoice of an order 101, invoice 86, return 72, account 67, supplier 64, accountant 63, reconciliation letter 62, Profitability 61.

## Which are fine (23 to 60, none a row)?
- Accounts and its next rows, account prices, Invoices, purchase and draft invoice, new invoice and return, repeats, quotes, purchase orders, a delivery note, expenses, tills, Receipt form, cheques, statements list, aging, cash flow, stock value, moves, plan, minimums, counts, orders without an invoice, inbox, drawers, prints, list exports.

## What is asked of the architect?
- No index. The month's read in `erp_profit_report()` walks `erp_invoices` (`type ALL`, 3.7 ms); naming both directions and the live statuses lets it use `idx_status` (2.0 ms).
- `pg_db_keeping()` (#20835): only the ERP home and the receipt repeat enough; F and C cure them without it.

## Which open PRs hold the files?
- `profit.php` #20862 #20468; `settlement.php`, `aging.php` #20511 #20387; `erp_receipt.php` #20584 #20511 #20387; `vat_report.php` #20636; `accounts.php` #20874; `edit_erp_till.php` #20607 #20584. The others are free.

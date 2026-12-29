---
name: site-grown-large-hunt
description: Bug hunt of a site grown large (2026-12-24, PR #19330): time, queries, memory of shop, lists, reports, exports, job with 20,000 products and 120,000 orders; what was fixed, what is left
module: tax_oss_report, bulk_result, list_table
---

## What was the site?
- 20,047 products (3,000 in 600 variant sets), 120,000 orders over four years, 60,000 contacts, 200,000 visitors, 30,027 forms, 15,000 file rows, 40,000 messages, 5,000 tasks, 40,000 ERP invoices; `memory_limit` 128M, one machine with its database.

## What was fixed (PR #19330)?
- Products export held the catalog and died at 128 MB: `pg_export_rows()` reads in batches; 255 MB → 10 MB, same file.
- VAT report of a year: `erp_vat_month_parts()`, a month at a time; 154 → 57 MB, same figures.
- OSS report: one query an order; `pg_oss_report_read()` reads the lines of 500 orders at once; half a year 14,375 → 31 queries, 3.0 → 1.0 s, same figures.
- ERP profit of a year with its uninvoiced orders ended in a 500: `erp_profit_order_lines()` gives its lines one by one (a generator, `erp_profit_order_batches()`, 500 orders); 94 MB, same figures.
- "Too many products are selected" named no number: `pg_bulk_result_limit_text()` says `PG_LIST_SELECTION_MAX` (10,000) for products, contacts, pages and forms.

## What does it measure?
Lists and ERP pages: 2026-12-29 (`large-site-before-release-hunt.md`); the rest 2026-12-24.

| Page | Time | Memory | Queries |
|---|---|---|---|
| Welcome, first / again | 2.3 / 0.17 s | | 103 |
| Products list | 0.43 s | | |
| Orders, all years: list / a word | 0.3 / 3–4 s (#23247) | | |
| Contacts list | 0.21 s | | |
| ERP profit, 47,000 invoices | 1.9 s (#23246) | | 466 |
| ERP expenses | 0.10 s | | |
| ERP dashboard, 12,000 opening lines | 1.2 s | | |
| Export: contacts | 1.2 s | 24 MB | |
| Export: all forms | 3.2 s | 36 MB | 30,050 |
| Export: orders of a month | 2.0 s | 28 MB | 15,712 |
| 500 products: price and stock | 1.0 s | 50 MB | 6,525 |
| 500 orders: cancel | 5.5 s | 18 MB | 33,051 |
| Workspace channel / search | 0.11 / 0.05 s | | 125 / 57 |
| Backup (337 MB database) | 24 s | 42 MB | 26 |
| `job.php` | 45 s | 60 MB | |
| Shop list / cart | 0.3–0.6 / 0.1 s | | |
| Site search, common word | 8.7–16 s | | |

## What reads clean?
- 171 panel screens: no error, at most 46 MB. Search and sort of every column of the lists: under 1 s.
- Bank statements say "The latest 200 statements are shown."
- Orders marked shipped: the invoices are made after the answer (`pg_erp_auto_invoice_defer`); only PHP's built-in server makes the browser wait.
- The cancel notice names every order whose money must be returned by hand: not shortened.

## What is left, as issues?
- #19367 orders export dies at about 9,000 orders; #19369 To ship count; #19370 site search prints all products; #19371 eight-digit totals cut off on a phone (Orders, Order Report, Profit and loss).
- ERP profit still asks the cost of each product by itself (`erp_stock_cost()`), most of its queries.
- The refusal of too many orders or users still names no number (`view_orders.php`, `delete_users.php`); the forms export reads each form with its own query.

Tests: `tests/site_grown_large_hunt_test.php`.

Related: docs/memory/erp/erp-long-lists-hunt.md, docs/memory/ui/many-rows-one-action-hunt.md, docs/memory/commerce/tax-oss-report.md, docs/memory/erp/erp-vat-report.md

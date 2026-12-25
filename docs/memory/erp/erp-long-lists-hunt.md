---
name: erp-long-lists-hunt
description: Bug hunt of a site ten years old (2026-12-22): 50,000 contacts, 20,000 orders, 18,000 invoices; what was slow or cut without a word in the ERP and was fixed, what read clean, what was left
---

## How was it measured?
- A sandbox with 50,000 contacts, 20,000 orders, 5,000 products, 3,000 pages and files, 30,000 submitted forms, 100,000 visitors and log rows, 4,000 events, 12,000 accounts, 18,400 invoices and returns, 25,000 expenses, 3,000 cheques; PHP with 128 MB.

## What did the hunt fix?
- The overdue count of the main menu took 15 to 25 s on every panel page: for each open invoice its returns were read with a subquery, and `parent_invoice_id` had no index then (`docs/memory/data/screen-read-indexes.md`). The returns are summed once a query and joined (`pg_erp_returns_join_sql()`, 0.04 s). The aging list and the Workspace's scheduled figures use the same join.
- The Receipt form (`add_erp_receipt.php`) asked for each open invoice's returns with its own query: 15 s, now 0.2 s (`erp_receipt_open_invoices_sql()`).
- Cheques and Notes drew 500 of the matching ones with no word, the oldest closed first, so the newest closed could not be reached. Now the open come first by due date, then the closed from the latest, and a line under the list says how many match (`erp_cheque_rows()`, `erp_cheque_count()`).
- The expenses Excel file stopped at 5,000 rows with no word in it. It holds the whole period.

## Why does the workbook writer use temporary files?
- `erp_accountant_write_workbook()` writes each sheet to a temporary file as its rows come and adds that file to the zip: 25,000 rows took 53 MB in memory, now 0.2 MB. A caller that wants a long export frees its own rows as it hands them over (`erp_expenses.php`).

## What was read clean?
- Paging of Contacts, Products, Submitted Forms and the site log: no row skipped, none twice. Bulk choices above 10,000 rows are refused with a message, not cut.
- The exports of contacts (50,000 rows, 1 s), one form (27,000, 3 s) and products; the panel search (0.1 to 0.16 s), File Manager (0.24 s for all files), dashboard, visitors, calendars, sitemap.

## What was left?
- Issue #17939: Orders prints every order of the range; about 6,000 end in a memory error. #17940: ERP Accounts does so at about 10,000 accounts.
- #17941: twelve screens write every account, product or page into a plain select.
- A list region set to show all its items (`/blog` of the starter design) ends in a memory error at 27,000 posts; the number is the page's own setting.

Test: `tests/erp_long_lists_test.php`, `tests/erp_overdue_badge_test.php`.

Related: docs/memory/erp/erp-money-screens-hunt.md, docs/memory/erp/erp-cheques-hunt.md, docs/memory/erp/erp-receipts-hunt.md

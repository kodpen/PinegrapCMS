---
name: erp-overdue-menu-count
description: The ERP row's overdue count in the main menu, and the Workspace's scheduled overdue count and amount, read only settlements and live returns dated up to today
---

## Why does the ERP count include an invoice that reads paid?
- `pg_erp_overdue_badge_sql()` (`includes/fn/ecommerce.php`) keeps an issued sales invoice whose status is open, or whose status reads paid only because of a settlement dated after today (a cheque receipt keeps the date written on it).
- What is still owed is the total less settlements dated up to today and live returns; the stored `paid_total` and `status` count every settlement whatever its date, so the count never reads them for the amount.
- A live return dated after today (the return form takes any date from the invoice's on) is treated the same way: it keeps an invoice that reads paid in the count, and only returns dated up to today come off what is owed. Before PR #15666 an invoice part-paid and covered by a later-dated return left the count and the Workspace's figures while the Overdue list still showed it, and a later-dated return was taken off the amount early.
- Before, such an invoice was missing from the count while still owed today. It follows the Overdue list's own rule (`erp_aging_invoices()`, `erp-aging-and-due-date.md`). Test: `tests/erp_overdue_badge_test.php`.
- The returns are joined once a query (`pg_erp_returns_join_sql()`, alias `ret`), never read with a subquery an invoice: the subquery would run again for each invoice and the count stands on every panel page (`erp-long-lists-hunt.md`).

## Do the Workspace's scheduled counts read the same rule?
- Yes. "Overdue sales invoices" and "Amount overdue on sales invoices" (`ws_scheduled_metric_value()`, `includes/workspace/scheduled.php`) run `pg_erp_overdue_badge_sql()` and `pg_erp_overdue_amount_sql()`; both share `pg_erp_overdue_where_sql()`.
- The amount is in the base currency: of each booked `grand_total_base` the share still open in the invoice's own currency, less settlements and live returns dated up to today (the aging's `open_base`, `erp_aging_open_base()`).
- Before, the Workspace counted an invoice returned in full as overdue, skipped one with no due date, and summed `grand_total - paid_total` across currencies. Test: `tests/erp_overdue_badge_test.php`.

## Are the open lines of an opening balance counted?
- Yes, in both figures: `pg_erp_overdue_lines_from_sql()` adds them by their due date, and the menu entry then opens the aging report, which shows them (`erp-opening-lines-overdue.md`). On 60,000 ledger rows the added part read 4 of them, through `idx_document`.

Related: docs/memory/erp/erp-opening-lines-overdue.md, docs/memory/ui/main-menu-counts.md, docs/memory/erp/erp-aging-and-due-date.md

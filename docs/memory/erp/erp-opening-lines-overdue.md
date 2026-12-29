---
name: erp-opening-lines-overdue
description: An open line of an opening balance past its due date counts in every overdue sum (aging, My Invoices, menu count, Workspace figures, order warning, letter); why the reminders do not read it yet
module: erp_opening_lines
---

## Where is an open line overdue?
- One account, one overdue sum (#23305): the aging report, the ERP Dashboard, My Invoices, the ERP row's count in the main menu, the dashboard's Next up card, the Workspace's "Overdue sales invoices" and "Amount overdue on sales invoices", and the warning on an order of the account (`erp_overdue_accounts()`). Each takes what is not allocated on the line, by its due date.
- PHP readers join the lines with `erp_opening_lines_joined()`; the menu and the Workspace ask in SQL (`pg_erp_overdue_lines_from_sql()`), which finds the openings by `doc_type = ''`, `doc_id = 0`, as `kind` has no index and the count stands on every panel page.
- Before, an old document months past due was in the aging report and nowhere else: the customer read that nothing was overdue.
- A joined line has `id` 0. Where rows are told apart by id, take `erp_overdue_row_key()`.

## What does the customer see of it?
- My Invoices lists an open line among the documents, "Opening balance" with its number, date and due date. It has no PDF of its own: the link opens the account's statement from the day the opening was booked (`booked_on` of the joined row), which names it. From the first of the fiscal year, the statement's own default, it would name it only until the year turns. A line that is paid is no longer listed.

## And the reconciliation letter?
- Its movements name each line by number and due date (the line's own description). The letter states no overdue sum; its sentence on money not matched yet reads the open lines too, as `erp_held_money()` joins them itself. Before, that sentence left them out and the figures did not add up to the balance.

## Where does the menu's "Overdue" lead?
- The invoice list does not show a line, so with an overdue one it opens the aging report (`pg_erp_overdue_list_url()`), as the ERP Dashboard's "Overdue receivables" does. The Next up card does the same: "N document(s) past due" with "Show", and "Remind" only while invoices alone are late.

## Why do the reminders not read them?
- What was announced, announced again, put off and mailed is kept in four columns of `erp_invoices`. A line has none, and without them it would be mailed at every run. No further schema step goes into 2026.11.0 (architect, 2026-12-29); the columns and the reasons are in #23306.
- Working it out from the last run's time is no way round: a line whose money goes away later would never be told.

Tests: `tests/erp_opening_lines_overdue_test.php`, `tests/dashboard_v2_queue_test.php`. Related: docs/memory/erp/erp-opening-balance-lines.md, docs/memory/erp/erp-overdue-menu-count.md, docs/memory/erp/erp-overdue-reminders.md, docs/memory/erp/erp-held-money-named.md

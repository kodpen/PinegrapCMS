---
name: erp-repeat-and-signature-notices
description: Bell notices of a repeating invoice (erp_invoice_repeat) or expense (erp_expense_repeat) that ended, waits or was left out, a quote signed by link (erp_quote_signed); a repeat's days to pay
---

## When does a repeating invoice ring the bell? (#19308)
- `erp_alert_invoice_repeat($recurrence_id, $kind, $date)` (`includes/erp/alerts.php`), called by `erp_invoice_recurring_run()` for each kind in the answer's `tell`, after the date's commit.
- `ended`: the last invoice was written, or the last date left out. `failed`: refused (a passive account, no rate); tried by every run, told once per date. `skipped`: a locked period. `stopped`: its invoice was cancelled.
- A row held by another run tells nothing: that run writes the date.
- Before, the end and the reason stood only on the repeat's card and list, so a contract ended or stood unbilled unseen.
- The row keeps codes: `title` the kind, `form_id` the repeat, `order_total` the date. The sentence and the link (`edit_erp_invoice.php?id=<source>#erp-recurring`) are made in `pg_notification_display()`. For users with `manage_erp`.

## When does a repeating expense ring it? (#21244, #21303)
- As the invoice's, by the same function body (`erp_alert_repeat()`): `erp_alert_expense_repeat($recurrence_id, $kind, $date)`, called by `erp_expense_recurring_run()` for each kind in the answer's `tell`, after the date's commit or its rollback.
- `skipped`: the date falls into the locked period. `failed`: the write was refused (a till or a category switched off, no rate); told once per date, the reason is on the repeat's card. `ended`: the last date was written or left out.
- No `stopped`: cancelling the source stops the repeat in the cancel itself, which says so to whoever pressed it (erp-expense-recurring-source-cancelled.md); an expense is never deleted. Stopping a repeat by hand tells nothing.
- Before, a waiting date and the end stood only on the repeat's card: a rent missing from the books was seen by nobody who did not open that expense.
- "Once per date" is a look through `notifications` (no index fits it): 18 ms over 100,000 rows, only for a date that was refused (confirmed 1, 2026-12-26).
- Same row and readers (`manage_erp`) as the invoice's; the link is `edit_erp_expense.php?id=<source>#erp-recurring`. The name is the supplier, else the description, else the category.

## When does a signed quote ring it?
- `erp_alert_quote_signed()` after the commit of `erp_quote_link_accept()`. A quote signed or accepted on the panel rings nothing: whoever pressed it knows. Declining it or asking for a change through the link rings too: erp-quote-link-decline-and-change.md.

## When does a repeat's invoice fall due?
- As many days after its date as its source invoice (`due_days` in the repeat's `form_data`, `erp_invoice_recurring_due_days()`). Before, a due date typed on the source was lost and each repeat fell due by the account's term, or on its own day.
- No `due_days` is stored when the source fell due by the account's term: the repeats follow the term as it stands. A repeat started before #19308 has none either; stop and start it to give it the days.

Tests: `tests/erp_invoice_repeats_run_test.php`, `tests/erp_invoice_recurring_test.php`, `tests/erp_expense_repeats_hunt_test.php`, `tests/erp_repeat_bell_test.php`, `tests/erp_quote_links_test.php`, `tests/bell_row_test.php`.

## What does the card say of a second repeat? (#20235)
- A price that goes up is a new invoice repeated; the old repeat runs on until it is stopped, and both were billed. "Repeat this invoice" names the account's other running repeats with a link to each (`erp_invoice_recurrences_beside()`, `erp_invoice_recurring_beside_html()`) and refuses nothing: an account may well have two.

Related: docs/memory/erp/erp-alerts.md, docs/memory/erp/erp-recurring-invoice-run.md

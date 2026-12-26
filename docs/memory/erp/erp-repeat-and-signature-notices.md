---
name: erp-repeat-and-signature-notices
description: Bell notices of a repeating invoice (erp_invoice_repeat), a repeating expense left out by the lock (erp_expense_repeat) and a quote signed by link (erp_quote_signed); the days to pay a repeat keeps
---

## When does a repeating invoice ring the bell? (#19308)
- `erp_alert_invoice_repeat($recurrence_id, $kind, $date)` (`includes/erp/alerts.php`), called by `erp_invoice_recurring_run()` for each kind in the answer's `tell`, after the date's commit.
- `ended`: the last invoice was written, or the last date left out. `failed`: refused (a passive account, no rate); tried by every run, told once per date. `skipped`: a locked period. `stopped`: its invoice was cancelled.
- A row held by another run tells nothing: that run writes the date.
- Before, the end and the reason stood only on the repeat's card and list, so a contract ended or stood unbilled unseen.
- The row keeps codes: `title` the kind, `form_id` the repeat, `order_total` the date. The sentence and the link (`edit_erp_invoice.php?id=<source>#erp-recurring`) are made in `pg_notification_display()`. For users with `manage_erp`.

## When does a repeating expense ring it? (#21244)
- When its date falls into the locked period and is left out: `erp_alert_expense_repeat($recurrence_id, $date)`, called by `erp_expense_recurring_run()` after the commit that moved the date on, so once a date and never again by a later run.
- Before, only the repeat's card said it: a rent missing from the books was seen by nobody who did not open that expense.
- Same row as the invoice's (`title` is `skipped`, `form_id` the repeat, `order_total` the date), same readers (`manage_erp`); the link is `edit_erp_expense.php?id=<source>#erp-recurring`. The name is the supplier, else the description, else the category.
- Not told: a date that waits (a till, a rate, a category) and the end of the repeat; those stand on the card.

## When does a signed quote ring it?
- `erp_alert_quote_signed()` after the commit of `erp_quote_link_accept()`. A quote signed or accepted on the panel rings nothing: whoever pressed it knows. Declining it or asking for a change through the link rings too: erp-quote-link-decline-and-change.md.

## When does a repeat's invoice fall due?
- As many days after its date as its source invoice (`due_days` in the repeat's `form_data`, `erp_invoice_recurring_due_days()`). Before, a due date typed on the source was lost and each repeat fell due by the account's term, or on its own day.
- No `due_days` is stored when the source fell due by the account's term: the repeats follow the term as it stands. A repeat started before #19308 has none either; stop and start it to give it the days.

Tests: `tests/erp_invoice_repeats_run_test.php`, `tests/erp_invoice_recurring_test.php`, `tests/erp_expense_repeats_hunt_test.php`, `tests/erp_quote_links_test.php`, `tests/bell_row_test.php`.

## What does the card say of a second repeat? (#20235)
- A price that goes up is a new invoice repeated; the old repeat runs on until it is stopped, and both were billed. "Repeat this invoice" names the account's other running repeats with a link to each (`erp_invoice_recurrences_beside()`, `erp_invoice_recurring_beside_html()`) and refuses nothing: an account may well have two.

Related: docs/memory/erp/erp-alerts.md, docs/memory/erp/erp-recurring-invoice-run.md

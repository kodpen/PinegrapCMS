---
name: erp-opening-lines-reminders
description: The overdue reminders of an opening balance's open lines: stamps on the ledger, what the first run after the update writes to nobody, one mail a day with the invoices, putting a line off
module: erp_opening_lines, erp_opening_line_reminder
---

## Which lines are reminded of?
- An open line the customer owes, past the account's threshold, as an invoice is (#23306): the panel's notice, the digest, the customer's e-mail and text message, the reminder sent by hand. Paid, put off, covered by money on the account, not due: not asked for.
- The stamps stand on the line's own row, `erp_account_transactions` (`overdue_notified_at`, `overdue_second_notified_at`, `overdue_snoozed_until`, `customer_notified_at`, step 11.0.460). Until the step has run `erp_overdue_lines_ready()` is false and the invoices go on alone: a line without stamps would be announced at every run.
- A line's row has `id` 0: `erp_overdue_row_key()` is below zero for it, `erp_overdue_ids()` and `erp_overdue_stamp()` write each document in its own table.

## Who is told on the first run after the update?
- The panel (bell, device, digest) is told of every line past its threshold, once. No customer is written to about a line that was due before that day: a site may have carried lines overdue for years, and all of those customers would get a mail in one night.
- The first run that reads the lines notes its day in `config_text` as `erp_overdue_lines_since`. The run writes to a customer about a line only when it falls due on or after that day and on or after the day the line was entered (`erp_overdue_lines_passed()`). The second notice keeps the same rule.
- The digest and the line's card say so in words. A reminder a person sends from the Workspace names such a line too.
- Money on the account pays the oldest document first, lines among them: an invoice the money covered may be asked for now, as an older line takes the money.

## How many mails a day does a customer get?
- One, with the account's invoices and lines in it. `erp_overdue_customers_mailed_at()` reads both tables, so a mail about a line holds back an invoice's until the next day, and the other way round.

## Where is a line put off?
- On the line's own screen (Accounts, Opening balances, "Change" at the line), in the card "Overdue reminders" under the form: "Put off" and "Let the reminders resume" (`erp_overdue_line_snooze()`). The list of the lines shows the crossed bell.
- A due date moved ahead clears the three announcement stamps, as on an invoice.

## What is not there for a line?
- The flow event `erp.invoice.overdue` and the Workspace follow-up task: both are about an invoice.
- A line has no document to open: the digest links its number to the account.

Tests: `tests/erp_overdue_lines_test.php`. Related: docs/memory/erp/erp-opening-lines-overdue.md, docs/memory/erp/erp-overdue-second-notice.md, docs/memory/erp/erp-overdue-reminders.md, docs/memory/workspace/assistant-chain-overdue-reminder.md

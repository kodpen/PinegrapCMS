---
name: erp-opening-lines-day
description: The day an account's opening balance in lines is booked on is corrected for all lines at once (Opening balances, "In lines", "Opening day"; API opening_date): refusals, the rate, the log, reminders
module: erp_opening_lines_day
---

## How is a wrong opening day of lines corrected?
- Accounts, "Opening balances", "In lines" at the account: the card of its lines has the box "Opening day" with "Change the day". It moves the day of every line in one record (#23898, PR #23949).
- Architect (2026-12-31): in one place and for all lines together; the writer is `erp_opening_change()` (`all_lines` and `doc_date`), no counter movement is written, and a line's own date, due date and amount stay.
- Before, the day stood in no form: a first save dated 31/12/2025 for 31/12/2026 stayed for good, as every further line takes the day of the first.

## When is it refused?
- `erp_opening_lines_day_refusal()`: the period lock covers the old or the new day; a line is dated after the new day (named); money on a line is dated before it (the receipts are named; the receipt's own date counts); the account is in another currency and money is on any line (the rate of a closed line must not change).
- The lock on the old day and money on a foreign account's line are said before anything is typed, with the box disabled.
- In another currency also where money that is on no line brought the account to zero and a rate would change (`erp_opening_lines_day_closed()`): the exchange difference was written at the old rates. Tried without it: 0.00 EUR stood with -5.00 in the home currency, as the commit settles only what its own last movement closed.

## Which rate does each line take?
- A recorded rate follows the new day, one typed by hand (or from the API) stays with its amount in the home currency. Without a recorded rate for the day the change is refused.

## What about the reminders and the log?
- The stamps on the lines stay, so nothing is sent again.
- One Site Log line: account, how many lines, old day, new day, who; through the API who is the application's owner. The audit trail knows it.

## What does the API do?
- `erp.accounts.update` with `opening_date` alone, on an account with lines, goes through the same checks and moves all lines (dry run too). With `opening_balance` it is refused as before: an amount is corrected at its line.

## What if two people save at once?
- The account is locked first. "Change" at a line keeps the day and the rate the line has then, not those its form was read with; before, a stale form would have put one line back on the old day. New lines read for another day than the lines stand on are refused.

Tests: `tests/erp_opening_lines_day_test.php`.

Related: docs/memory/erp/erp-opening-balance-lines.md, docs/memory/erp/erp-opening-balance-correction.md, docs/memory/erp/erp-opening-lines-reminders.md

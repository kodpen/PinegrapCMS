---
name: housing-estate-year-hunt
description: Bug hunt of a housing estate's year (2026-12-24): members' files, notices to one block, the fault form, dues of eighty flats, a board with limited rights; more than fifty repeats due on one day
module: cron
---

## What does the management of a housing estate use for its year?
- Residents are contacts with an account in the User role. A private folder holds the rules, the minutes and the budget; one contact group for everybody and one for each block carry the announcements.
- Dues are a repeating ERP invoice for each flat, or a subscription product where the residents pay by card.

## What happens when more than fifty repeats fall due on one day?
- `erp_invoice_recurring_job` and `erp_expense_recurring_job` write a batch of 50 and, while repeats are left, come back in a minute (`pg_cron_due_again(…, 60)`). Before, the next batch waited for the next day: 30 of 80 dues invoices and their mails were a day late every month.
- `pg_cron_due_batch()` (`includes/fn/cron.php`) runs the batch. A repeat that fails keeps its date and stays first in the list; a batch full of failures alone is taken again with a higher limit, so fifty broken repeats do not hold back the rest.
- Repeats that only fail ask for no new run: they wait for the next day.
- Batches, not one long run: the invoice mails go out when the run ends, and nothing sends the ones a cut-off run leaves queued.

## What was read clean?
- The fault form with a photo on a phone: a refused answer keeps the text, both mails go out, the photo is private to a stranger. The board member without money rights reads the entry and is refused on every ERP screen.
- A notice to one block: twenty addresses, once each; a couple with one address gets one. The meeting as an event, from the calendar to the order page.
- Files of the private folder: a resident reads them, one whose access ended is refused with the date, a stranger is sent to sign in.
- A repeat on a passive account writes nothing; once the account is active again the missed months are written and mailed together.

## What was left?
- An account's unallocated receipt lowers its balance but not Aging or the customer's reminder (no automatic allocation: erp-not-built-on-purpose.md).
- Not in the product: an invoice run over a group of accounts, a printed receipt for a received payment, a site poll for residents (polls are in the Workspace; a custom form serves).
- Not walked: the booking of the common room (the booking hunts cover it).

Tests: `tests/cron_due_batch_test.php`.

Related: docs/memory/commerce/membership-one-year-hunt.md, docs/memory/core/limited-role-panel-hunt.md, docs/memory/erp/erp-recurring-documents.md

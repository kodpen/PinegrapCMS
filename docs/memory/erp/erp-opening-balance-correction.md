---
name: erp-opening-balance-correction
description: An account's opening balance typed wrong is corrected in place (Accounts, Opening balances, Entered; API erp.accounts.update): when it is refused, what covers it, the rate, the log line
module: erp_opening_change
---

## How is an opening balance typed wrong corrected?
- Accounts, "Opening balances", "Entered" (`erp_accounts.php?view=openings&entered=1`) lists the booked ones; "Change" (`&change=<account id>`) changes amount, date, side and, in another currency, the rate. Before, it could be corrected nowhere: the entry cannot be cancelled and an account with one is not listed for a second.
- Architect (2026-12-28): the ledger row itself is rewritten (`erp_opening_change()`, `includes/fn/erp_opening_change.php`), with no opposite movement beside it. It is the one exception to the ledger's append-only rule (`erp_account_post()`).
- 0 is a figure: nothing was owed. The entry stays, with an amount of 0, and can be changed again.

## When is it refused?
- While the period lock covers its old or its new day (`erp_lock_refusal()` for both; the till's rule is `erp-till-opening-lock.md`).
- Once money covers any of it. No record ties a receipt to an opening: settlements link money to invoices only, and money no document has taken covers the opening first. So what is covered is the opening less what the account's position holds beside its open documents, on its side (`erp_account_open_deposits()` of the other direction).
- The refusal names the receipts (`erp_open_deposit_rows()`, `erp_open_deposit_pick()`): allocate them to an invoice or cancel them first. A return or another entry has no receipt to name and is told as such. The form says it before anything is typed, with its boxes disabled; the account is locked and asked again at the save.

## Which rate does it take?
- As in every document opened again (`erp_fx_rate_pick()` with the stored rate): a recorded rate follows the new date, one typed by hand stays. The commit settles the exchange difference of a position that came to zero, as after a posting.

## What does the log keep?
- One Site Log line, so one of the ERP audit trail too: account, old day, side, amount and rate, the new ones, and who changed it.

## Is it aged?
- No. The aging report ages invoices by their due dates; an opening has none and is named under the report. The opening screens say so. An opening of several lines, each with its old document's number and due date, needs a schema step and waits for the owner.

## What does the API do?
- `erp.accounts.update` takes `opening_balance` and `opening_date`, either alone, with the same checks before anything on the card is written (dry run too). An account without an opening entry is refused.
- `erp.accounts.create` booked an opening in another currency at a rate of 1: 100.00 EUR stood in the balance as 100.00 of the store's currency. It takes the recorded rate of `opening_date` now, and without one the request is refused before the card is opened.
- Openings booked before are not corrected by themselves: under "Entered" and on the form an amber sentence marks one in another currency at a rate of 1 without a source, where its day has a recorded rate (`erp_opening_change_rate_doubt()`). It is left to a person, as an old version's row can hold an amount in the home currency under a fixed code.

Tests: `tests/erp_opening_change_test.php`.

Related: docs/memory/erp/erp-start-mid-year-hunt.md, docs/memory/erp/erp-period-lock.md, docs/memory/erp/erp-open-deposit-note.md

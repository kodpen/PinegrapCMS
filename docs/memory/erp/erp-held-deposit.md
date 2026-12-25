---
name: erp-held-deposit
description: A receipt or supplier payment marked "Deposit, to be given back": what it does not cover, "Give back", "Set against a document", when a mark is refused, API fields (#20387)
---

## What is a held deposit?
- Money taken, or paid to a supplier, that is to be given back: a tenant's deposit, a key deposit. The box "Deposit, to be given back" stands on Record a Receipt and Record a Payment (owner, 2026-12-25, `workflow/decisions-made-schema-108.md`).
- `erp_account_transactions.held_deposit`: 0 ordinary money, 1 a deposit, 2 a movement that closes one (money given back, a cancellation, a bounced cheque). Code: `includes/erp/held_deposit.php`.

## What does it not cover?
- Nothing: the overdue reminder, Aging, the late payment fee and the reconciliation letter weigh the debt whole. Before, a tenant behind with the rent who had left a deposit got no reminder and no late fee.
- One fragment keeps it out: `erp_held_deposit_free_sql()`. It counts of a deposit only what a document was given, and stands in both definitions of the money no document has taken (`erp-money-on-account.md`). The late fee's day-by-day history leaves the marked row out and counts what was set against an invoice from that day.
- An order's "still owed back" guess and the store credit left on an account leave it out too (`erp_held_deposit_position()`).
- The credit limit weighs the debt without it too (`erp-credit-owed.md`). The account's balance is the ledger's and still holds it.

## Where is it named?
- On a line of its own, per currency, never added to other money: Aging (under the table; "Deposits held" in the file), the Balance card of Edit Account, an open invoice, the reminder and the staff's digest, the late fee panel, the letter, My Invoices (token `__held_deposit`, flag `has_held_deposit`), the invoice's e-mail (the invoice's currency alone).
- The Statement of Edit Account and the letter's movements (`erp_held_deposit_statement()`): the payments, "Total owed, without the deposits", then the deposits, ending on the ledger's balance. What was set against an invoice is a payment there from its day.

## How does it leave?
- Only by a person's step on the receipt's screen, whole or in part, each written to the site log. "Allocate to open invoices", the automatic settlement and the API's `/allocate` are refused.
- "Give back" (a supplier's: "Record it given back") writes a movement the other way through `erp_post_receipt()`. Its till row names the deposit's (`erp-cash-row-pair.md`), as nothing else tells which of two deposits a part belongs to.
- "Set against a document" counts from the day it is done, not from the receipt's date as other allocations do: until then the money covered nothing. A second part on the same invoice keeps the first one's day, as the pair is one row.
- Taking the allocation off, or cancelling the movement that gave back, holds the money again.
- The period lock holds for both steps.

## When is a mark or a step refused?
- "Hold as a deposit" / "Not a deposit" on an older movement: refused once a document took any of the money, on a cancelled one, a bounced cheque, an order's payment (it pays that order's invoice), or while a part is given back. It moves no money, so the period lock does not stop it.
- A deposit is not cancelled while a part is given back: that movement is cancelled first.
- A cheque the bank has not paid is not given back here; it goes back on its own screen, or a bounce would return it twice.

## What does the API say?
- `POST /erp/receipts` takes `held_deposit`. A receipt answers `held_deposit`, `deposit_left`, `gives_back_receipt_id`, and `unallocated` 0 for a deposit; an account `held_deposits`; aging `held_deposit`; the late fee `held_deposits`. No route gives back or sets against: that is a person's step in the panel.

Tests: `tests/erp_held_deposit_test.php`.

Related: docs/memory/erp/erp-money-on-account.md, docs/memory/erp/erp-open-deposit-note.md, docs/memory/erp/erp-held-money-named.md, docs/memory/erp/erp-api-allocate-receipt.md

---
name: erp-held-deposit
description: A receipt or supplier payment marked "Deposit, to be given back": how it leaves, "Give back", "Set against a document", when a mark is refused, API fields (#20387)
---

## What is a held deposit?
- Money taken, or paid to a supplier, that is to be given back: a tenant's deposit, a key deposit. The box "Deposit, to be given back" stands on Record a Receipt and Record a Payment (owner, 2026-12-25, `workflow/decisions-made-schema-108.md`).
- `erp_account_transactions.held_deposit`: 0 ordinary money, 1 a deposit, 2 a movement that closes one (money given back, a cancellation, a bounced cheque). Code: `includes/erp/held_deposit.php`.

## What does it cover, and where is it named?
- Nothing owed, and on a line of its own everywhere: `erp-held-deposit-readers.md`.

## How does it leave?
- Only by a person's step on the receipt's screen, whole or in part, each written to the site log. "Allocate to open invoices", the automatic settlement and the API's `/allocate` are refused.
- The line under the box on Record a Payment speaks of "the account", not "the supplier": money goes back to customers too (#23097).
- "Give back" (a supplier's: "Record it given back") writes a movement the other way through `erp_post_receipt()`. Its till row names the deposit's (`erp-cash-row-pair.md`), as nothing else tells which of two deposits a part belongs to.
- "Set against a document" counts from the day it is done, not from the receipt's date as other allocations do: until then the money covered nothing. A part on an invoice that has, or had, some of it follows the one writer: one row while its day is open, a row of the first open day once that is closed (`erp-settlement-change-day.md`).
- Taking the allocation off, or cancelling the movement that gave back, holds the money again.
- The period lock holds for giving back, which moves money out of a till. Setting against is an allocation and is never refused by it (before, a second part on an invoice whose first part was of a closed period was refused).

## When is a mark or a step refused?
- "Hold as a deposit" / "Not a deposit" on an older movement: refused once a document took any of the money, on a cancelled one, a bounced cheque, an order's payment (it pays that order's invoice), or while a part is given back. It moves no money, so the period lock does not stop it.
- A deposit is not cancelled while a part is given back: that movement is cancelled first.
- The "Give back" dialog lists the tills its save takes the deposit's currency from (`erp_receipt_tills_offered()`, as Record a Receipt); with none it says so and its button is off.
- A cheque the bank has not paid is not given back here; it goes back on its own screen, or a bounce would return it twice.

## What does the API say?
- `POST /erp/receipts` takes `held_deposit`. A receipt answers `held_deposit`, `deposit_left`, `gives_back_receipt_id`, and `unallocated` 0 for a deposit; an account `held_deposits`; a ledger row `held_deposit` and `closes_deposit`; aging and the dashboard's `top_overdue` `held_deposit`; the late fee `held_deposits`. No route gives back or sets against: that is a person's step in the panel.

Tests: `tests/erp_held_deposit_test.php`.

Related: docs/memory/erp/erp-held-deposit-readers.md, docs/memory/erp/erp-cash-row-pair.md, docs/memory/erp/erp-api-allocate-receipt.md

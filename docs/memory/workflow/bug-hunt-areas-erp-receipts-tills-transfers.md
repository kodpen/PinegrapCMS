---
name: bug-hunt-areas-erp-receipts-tills-transfers
description: The bug hunt of ERP receipts, payments, tills and transfers (2026-12-04): the four faults fixed, what was read clean and what was left
---

## Which area was hunted?
- A coordinator's hunt (2026-12-04): Record a Receipt / Record a Payment (`add_erp_receipt.php`), the receipt screen (`erp_receipt.php`) with its cancel and allocations, Transfer (`add_erp_transfer.php`), Open a Till and the till edit screen (`add_erp_till.php`, `edit_erp_till.php`, `includes/erp/till_form.php`), and the receipt and transfer parts of `includes/erp/cash.php`, `api_cash.php` and `api_resources.php`.

## What did the hunt's PR fix?
- Two receipts at once on one invoice each closed its whole open amount: `erp_post_receipt()` read the invoice without a lock (`erp/erp-receipt-rate-and-invoice-lock.md`).
- A panel transfer between two foreign-currency tills on a day without a recorded rate was written at a rate of 1, so its base figure equalled the foreign amount. It is refused now, as the API already did.
- A till holding money (or a card till still owing) could be set to passive, and the money left the Cash and Bank total and the forecast (`erp/erp-till-passive-empty.md`).
- A receipt rate too large for the rate column, or one whose base figure overflowed, was written; `erp_post_receipt_check()` keeps the manual invoice's bounds now.

## What was read clean?
- A double click: the panel's form guard in `backend.src.js` stops a second submit; the API asks for an Idempotency-Key.
- A receipt larger than the open invoice: only what the invoice is short of is allocated, the rest stays on the account (by design).
- A receipt in another currency than the till or the invoice, a transfer between tills of different currencies, a transfer to the same till, a missing or passive till, a date after today, a locked period, a cash till going below zero: each refused in `erp_post_receipt_check()` / `erp_post_transfer()`, the screens and the API alike.
- Cancel: the double cancel is locked; the allocations come off first and each invoice is worked out again, so no cancelled receipt leaves its invoice paid; the read-only accountant's POST is refused by `validate_erp_access()`.
- Late allocation: `erp_settlement_allocate()` refuses a cancelled receipt and locks the ledger row and the invoice.
- A till is deleted only with no movements.

## What was left?
- `erp_receipt_cancel_check()` words a payment as a receipt ("That receipt has already been cancelled."); the panel uses its own words, the API's cancel endpoint does not. Wording only.
- The opening figure stays a free correction (`erp/erp-till-below-zero.md`): a cash till can still be opened, or corrected, below zero.
- No database run: the lock and the refusals are pinned by `tests/erp_receipt_till_hunt_test.php`.

Related: docs/memory/workflow/bug-hunt.md

---
name: erp-free-over-allocated
description: Money a return left on an ERP invoice: "more than the invoice asks for" on the receipt and the invoice, the button that frees it for a later invoice, what bounds it (#19117)
---

## What happens to money a return leaves on an invoice?
- Nothing by itself: the allocation stays until somebody frees it (`erp-invoice-settlement.md`). The receipt and the invoice say "200.00 more than the invoice asks for", and "Free 200.00 from this invoice" takes exactly that off the allocation. The receipt then reads it as unallocated and offers the open invoices.
- Before #19784 the receipt read "Unallocated: 0.00" and nothing said where the money was, so a later invoice stayed overdue while the account's balance was 0 (#19117).
- Code: `includes/erp/over_allocated.php`: `erp_over_allocated($invoice)` reads, `erp_over_allocated_free()` writes.

## How much is named?
- The money allocated beyond the total less its returns, but never more than the account's credit that stands on no receipt: `total` less `named` of `erp_account_open_deposits()`. An allocation does not know that its money was paid back or given as store credit; the account does. So after a refund nothing is said, and two invoices never free the same money.
- Several receipts: the newest first, as the earlier money paid the invoice; this also reaches the receipts outside a closed period first.
- Never freed: a gift card's allocation, a closed remainder (no money), a bounced cheque or note, a receipt in another currency than the invoice.

## What does the press write?
- The allocation is lowered, or deleted when nothing is left of it, and one audit line. No ledger row, no balance, no till.
- An invoice in another currency: its exchange difference is reversed and posted again for what is left (`erp_settlement_after_reopen()`), as after "Remove allocation". When the receipt came at another rate, the home currency balance moves by that rate's gap on the freed part; the balance in the document's currency does not.
- A receipt freed whole keeps the invoice's order (`erp_cash_transactions.order_id`) when all of it stood there and it named none: a refund of the order still finds where the money went (`commerce/refund-money-used-elsewhere.md`).
- An invoice returned in full and freed in full reads Issued with nothing open, as one never paid.

## When is it refused?
- Without `erp_can_record_receipt()`, the right to allocate. The note stays, without the button.
- For a receipt dated in the closed period: the button is disabled with the lock's sentence. Other receipts of the invoice are still freed. "Remove allocation" follows the same rule (`erp-period-lock.md`).
- A second press, or another amount than the question named: read again under the locks of an allocation (`erp-lock-order.md`).

## Where else is the money named?
- The note on a later open invoice and the Balance card of Edit Account link to the invoice that holds it (`erp_over_allocated_invoices()`).
- API: `totals.over_allocated` of an invoice, `settlements[].over_allocated` of a receipt. `POST /erp/invoices/{id}/free-over-allocated` frees it, `POST /erp/receipts/{id}/allocate` and `/unallocate` move it by hand (`erp-api-allocate-receipt.md`).

## What does the order's Refund step see?
- `erp_order_flow_money()` counts an order's receipt less what of it went to other invoices. Before, a fully returned order whose money was put on a later invoice was still owed all of it.

## Which figures of the past change?
- The aging report of a past day and the late payment fee read an allocation by its receipt's date, so for the days before the return the invoice shows the freed part as open. The same holds for "Remove allocation".

Tests: `tests/erp_over_allocated_test.php`.

Related: docs/memory/erp/erp-open-deposit-note.md, docs/memory/erp/erp-return-store-credit.md, docs/memory/erp/erp-close-remainder.md

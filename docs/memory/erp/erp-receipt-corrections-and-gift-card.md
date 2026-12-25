---
name: erp-receipt-corrections-and-gift-card
description: ERP receipt cancel, settlement removal/late allocation, FX reversal, and the gift card as the only automatic settlement.
---

## How is the gift card settled?
- It is the only automatic settlement. The gift-card part of an order was paid at order time against that order.
- When the invoice is issued, `erp_settle_gift_card()` posts a credit row on the account (`kind = collection`, `doc_type = gift_card`, `doc_id = invoice_id`) and settles it to the invoice, in the same transaction. No cash movement (money already taken).
- An order fully paid by gift card is born `paid`; partly paid is `partially_paid`.
- This settlement does not block cancel: `erp_invoice_receipt_count()` does not count it. On cancel, `erp_unsettle_gift_card()` reverses with a counter entry what a return given as store credit has not already taken back of it (erp-return-store-credit.md) and deletes the settlement row.
- `erp_invoice_settlements()` also joins cash on `doc_type`; a gift-card row shows an empty cash name.

## How are receipts corrected? (`erp_receipt.php`, gate `manage_erp_cash`)
- Cancel = cash + account counter entries (`doc_type='cancel'`, `doc_id` = the cash movement, original `amount_base`, dated today; `erp_receipt_cancel()`).
- Its allocations go first through `erp_txn_unsettle_all()` (`includes/erp/cash.php`), which the cheque bounce shares; each invoice is worked out again. The stored description says "payment" for money out ("Cancellation of payment #N dated …"), "receipt" for money in; before #4438 (PR #4517) every cancel read "receipt", kept on old rows.
- An order whose invoice stops being paid waits for its payment again, and the screen names it: `erp-order-waits-again.md`.
- Cancelled state is derived from the counter-entry row (`erp_receipt_is_cancelled()`; a subquery in lists).
- A double cancel (two presses, two tabs, two API calls) is refused under a lock: inside its transaction `erp_receipt_cancel()` locks the till and the receipt's till row and asks for the reversal again, before any write (`erp-lock-order.md`). Before this, both requests passed the check made outside the transaction and each posted a reversal pair, moving the till and the account back twice. Test: `tests/erp_receipt_cancel_once_test.php`.
- Remove a settlement: `erp_settlement_remove()` → `erp_unsettle()`.
- Late settlement: `erp_settlement_allocate()` (same checks as at receipt time, `amount_base` at the receipt's rate).
- FIFO is only a suggestion (`erp_settlement_suggest()`); the write happens on the user's save.
- A foreign-currency invoice leaving `paid` calls `erp_fx_reverse_difference()`; `erp_fx_post_difference()` does not count a reversed original. One that loses an allocation and stays paid, because its returns cover it, calls `erp_fx_refresh_difference()`: reversed and posted again for what is left. Before #18843 the difference of the money taken back stayed on the account.
- `erp_txn_reopened_ids()` names the invoices a cancel, a cheque's bounce or the API's rehearsal reopens: only those that ask for money again.
- An invoice that is no longer `paid` (or a cancelled/draft one left with no settlement) gets its `payment_date` reset, except internet sales, so the next closing receipt dates it again: a cancelled closing receipt left its date on the document, the API and the e-document (bug #6805, `erp_invoice_payment_date_next()`).

Related: docs/memory/erp/erp-invoice-settlement.md

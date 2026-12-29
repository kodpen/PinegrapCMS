---
name: erp-return-store-credit
description: A return given back as store credit on the ERP account, its opposite entries, when they are written, what a cancel reverses, an old record corrected by hand (#18436)
module: returns, store_credit_refunds
---

## What does a return given as store credit post? (#18436)
- Debits on the customer's account, no till movement, written by `erp_store_credit_given()` (`includes/erp/settlement.php`), all `kind = adjustment`, so no schema change:
  - gift card part (`return_gift_card`): `doc_type = gift_card`, at most what is left of the invoice's gift card credit;
  - payment part (`return_credit`): `doc_type = store_credit`, at most the order's money on the account.
- Currency and rate are the invoice's (an order paid in another one: erp-store-credit-other-currency.md); the last piece of a gift card credit takes the rest of its base value (`erp_credit_take()`). `doc_id` is the invoice's latest standing return, else the invoice.
- The settlements stay: the invoice was paid, its return takes it back.
- Why: the return document credited the whole sale while the gift card's and the receipt's credits stood, so the shop seemed to owe what the card had already given back. Symptom: the account in credit by the whole refund, and the order's Refund step offering the payment again.
- `manual` and `driver` refunds post nothing here: their money out is recorded as a payment.

## When is it written?
- With the refund: `pg_return_refund()` moves the return, then writes the entries, the card and the `order_refunds` rows in one transaction, under the order's invoicing lock (`erp_order_invoice_lock()`). Refused books (period lock) put the return back to received and write no card.
- With the invoice, when the refund came first (`erp_invoice_from_order_locked()`).
- With the receipt, when the payment was not recorded yet: `erp_store_credit_catch_up()` in `erp_post_receipt()` and `erp_settlement_allocate()`. Without a receipt there is no credit to turn round.
- Not by the return document: a refund made before it leaves the account owing the goods until the document is issued. The order's documents card asks for it: it measures the return invoices against `erp_order_flow_refunded()`, the payment money and the gift card part. Before, a gift card's refund alone brought up no step.
- The refund, the receipt and the allocation lock the account before the transaction's first plain read (erp-lock-order.md). Before, a receipt allocated during the refund left the payment part open: each side read a snapshot from before the other's commit.

## What does a cancelled invoice reverse?
- `erp_unsettle_gift_card()` reverses only what is left of the gift card credit (`erp_gift_card_credits()`), nothing twice; the settlement goes.

## What else reads it?
- `erp_order_flow_money()` counts `store_credit` entries as paid back.
- `erp_fx_difference()` leaves out the money collected beyond the invoice less its returns; before, a paid foreign invoice returned in full could post everything collected as a difference.

## How is a record from before #18436 corrected by hand?
- Old records are not repaired. The panel has no free entry on an account, so a till opened for it carries the correction, and neither the cash total nor Profit and Loss moves:
  1. Cash and Bank > Open a Till: a bank account named for it, in the invoice's currency, its opening balance the amount the account is wrongly in credit by.
  2. Record a Payment to the customer from that till: the same amount, at the invoice's rate, with the return's number in the description.
  3. The till is at 0: make it inactive.
- Not from the order's card: that payment would be read as money sent back.

Tests: `tests/erp_store_credit_refund_test.php`. Related: erp-cancelled-order-store-credit.md (a cancelled order), erp-receipt-corrections-and-gift-card.md, erp-order-invoice-currency.md, erp-lock-order.md, `commerce/store-credit-refunds.md`

---
name: erp-auto-receipt-taken-back
description: "How a refunded or cancelled order takes its automatic receipt back out of the till: a payment out for the money that really went back, once, and the note on the ERP card"
module: order_auto_receipt
---

## How does a refund or a cancel take an automatic receipt back?
- Architect (2026-12-24): a part refund takes its amount out of the same till by a payment out, a cancel whose money goes back takes the rest. The receipt is never edited and never cancelled (#20005).
- `includes/erp/auto_receipt_back.php` writes it: the receipt's account, currency and method, `order_id` the order, `created_by` 0, never more than the receipt still holds. Rate: the one recorded for the day, else the receipt's.
- The switch does not matter: a receipt written by itself is taken back with Automatic receipts off too.
- Dated today, or the first open day (`erp_fx_open_day()`).

## How is a refund announced twice written once?
- No door says how much. `erp_auto_receipt_gone()` reads what the order's records say went back so far, `erp_auto_receipt_back_due()` takes off the payments out it has, under the order's invoicing lock. A refund that could not be written goes with the next one.

## Which doors ask?
- `pg_order_auto_receipt_back($order_id)`, one line where a refund is written: Refund on View Order, `pg_return_refund()`, `process_order_cancellation()` (staff, buyer, API, Workspace), `pg_order_refund_mark_processed()`, and `payment_callback.php`. A test lists every file that writes a refund, so a new one is noticed.
- A provider's own message gives the total refunded on the payment so far: a refund made on the provider's screen leaves the till although the order does not record it. If the till refuses that one, only the Site Log says so.

## Which money counts?
- A payment a person recorded after the refund is its record. One recorded before a refund that took it off its ceiling is other money, and the refund gets its own payment out (#24144, `commerce/order-refund-after-erp-paid-back.md`). Before, it counted as the record too.
- A payment a person made from a till in another currency counts at the rate of its own day (`erp_fx_money_sum()`, #24033). Before, at the receipt's: ¥3,300 paid back in full with $22.00 took another ¥157.14 out of the yen till.
- `refunded_amount` less store credit; all of `total` once a cancelled order reads refunded (a void and "Mark refund as processed" do not raise `refunded_amount`). A gift card's part is in neither. A cancel that waits for its refund takes nothing.
- "Mark refund as processed" leaves the same till: the banner tells staff to give the money back the way it came.
- A return "Record a refund made another way" leaves the same till only when the provider cannot send refunds (a bank transfer). Where it could, staff chose another way and no record names the till: the card asks for it.
- A refund the provider gave no clear answer about is not written; the card asks to record it once confirmed.

## What does the order's ERP card say?
- `erp_auto_receipt_back_note()`: the amount no till shows and why (till taken off, not enough money, another way, not confirmed), with Record a Payment filled in. A payment a person records for the order ends the note.

## Is the money counted twice with an invoice standing?
- No. The payment out carries the order's id, so `erp_order_money_rows()` counts it as given back and "Refund of the money" owes nothing once the return or the cancel is made.
- An order given back in full reads as having no receipt (`erp_order_payment_has_receipt()`), but gets no second automatic one while the first stands.

## What is known and left?
- A transfer that also paid what gift cards left short: a cancel gives back `orders.total`, the figure its dialog names; that extra part is recorded by hand.

Tests: `tests/erp_auto_receipt_back_test.php`.

Related: docs/memory/erp/erp-auto-receipt-on-payment.md, docs/memory/erp/erp-order-cancel-and-refund.md

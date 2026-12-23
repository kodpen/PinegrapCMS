---
name: order-nothing-to-pay-hunt
description: Bug hunt of an order whose total is 0 (free product, whole discount, gift cards): paid_at stays 0, how it is told from an unpaid order, what was fixed, what read clean
module: ecommerce
---

## How is an order with nothing to pay told from an unpaid one?
- `orders.paid_at` stays 0 for it for ever, and the `orders.payment_method` of an older order may keep a method chosen before a code or a gift card took the total to 0. `paid_at = 0` alone, or with `Offline Payment`, never means unpaid: ask `orders.total > 0` too.
- `orders.total` is already net of the gift cards; what they left unpaid is `orders.gift_card_short`, which still holds the order.
- A cart's `total` is 0 until it is placed, so a rule that takes 0 as settled asks the status as well (`pg_order_payment_settled_sql()`).

## What was fixed?
- Pick waves, Pack and To ship left it out as unpaid (`pg_order_payment_waits_sql()`); the automatic label never came (`pg_shipment_label_auto_payable_sql()`).
- With a bank transfer left on it: the daily sweep cancelled it as unpaid (`pg_offline_payment_cancel_sql()`), it read Awaiting Payment on the order screens, the list filter and the ERP invoice picker (`pg_order_payment_not_arrived()`), and its buyer could not review.
- A form's fee and a booking's deposit stayed unpaid when the gift cards were to pay all of it and staff recorded the missing part (`pg_order_gift_card_short_paid_runs_steps()`).
- A form's fee and a booking's deposit of an order with nothing to pay stayed unpaid, their e-mails and the booking held for ever: the completion settled them only when it wrote `paid_at`. It asks `pg_order_nothing_owed()` now: paid, or a total of 0, and no gift card shortfall (#18487). Both marks write only an unpaid record, so the e-mails go out once.
- The receipt, its plain-text mail, the classic order screen and Print Order named a payment method nobody pays with (`pg_order_payment_method_shown()`).
- The checkout stored that method: `submit_order.php` now empties it when nothing is charged. A priced recurring line and the return from a payment service keep it.

## What read clean?
- View Order's payment state, Orders' quick filters, the digest sheet; the cancel form's refund warning and a return's refund (nothing to give back).
- The automatic ERP invoice (nothing to pay counts as paid), Xero and QuickBooks zero parts, a counter sale at zero.
- The order report's shares of a period of free orders. The Site API has no call that writes an order.
- The Order View widget asks `pg_order_payment_method_shown()` too, so an old order with nothing to pay names no method there, and `pg_ov_stamp_payment_card()` leaves its payment card out.

Related: docs/memory/commerce/cash-on-delivery-pick-pack.md, docs/memory/commerce/offline-payment-hunt.md, docs/memory/commerce/gift-card-short-awaiting-payment.md

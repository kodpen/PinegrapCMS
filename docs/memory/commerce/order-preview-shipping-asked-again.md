---
name: order-preview-shipping-asked-again
description: Purchase Now on the order preview checks each recipient's arrival day and shipping method again before any payment starts (#19297): when it runs, when it does not, what the buyer reads
module: cart_restored_shipping
---

## Is an order still placed after its shipping cut-off passed on the order preview?
- No. `submit_order()` (`submit_order.php`) runs `pg_cart_checkout_shipping_check()` (`includes/fn/cart_restored_shipping.php`) right before it looks for an incomplete recipient. It looked at `ship_tos.complete` alone before, so a day closed while the page was open still let the order in (#19297).
- A recipient fails when its address, arrival day or method no longer holds: the cut-off passed, the arrival date was disabled, ended or moved to another day, the pickup place closed that day, the method was switched off. It becomes incomplete; the others stay complete and are not asked again.
- The buyer goes to the shipping step of the first such recipient.

## When is it not asked?
- On every way back from a payment (`pg_payment_is_return_mode()`: 3-D Secure, a payment page, PayPal, also by way of Express Order) and in the payment notices, which never run `submit_order()`: the money is authorised or taken, so the order is completed as it was shown.
- While the order keeps a payment that was started and is not known yet (`pg_payment_earlier_driver()`): it may have been paid. The check comes later on that road (next question).
- Express Order checks its own fields on every submit.

## What when the buyer left the bank's page unpaid and presses Purchase Now again? (#20347)
- `pg_order_preview_unpaid_shipping_check()` runs right after `pg_payment_earlier()`: only when the service said nothing of the payment is left (`unpaid` in its answer) is the shipping asked, before a new payment starts. Taken, still open or unknown: the order goes on with that answer.
- A null `answer` alone does not mean unpaid: Stripe and PayPal ask about their own payment inside the new one. They are asked first, only when the shipping would be refused.
- It only looks (`pg_cart_checkout_shipping_check($order_id, false)`): the order is totalled by then, so no recipient may be priced anew there. A refusal releases the stock hold.

## What does the buyer read?
- Which day or method no longer holds, by name, with the recipient's name when there are several; one sentence for each recipient that failed. A recipient that was already incomplete gets the general "the shipping info is incomplete".

## What do the cart's Checkout buttons say?
- Nothing (#20348): they clear `complete` and open the shipping step without a sentence. The classic cart (`shopping_cart.php`) has its own copy, which does not look at whether the arrival date is still offered; the order preview catches it.

## Does it ask the carrier for a second rate?
- Not within a day: the rate and the delivery date answers are kept in the database (`shipping-rate-paths.md`).

Architect (2026-12): the check runs before the incomplete recipient check, and only before money moves.

Related: docs/memory/commerce/checkout-arrival-date-offered.md, docs/memory/commerce/shipping-rate-paths.md, docs/memory/commerce/payment-iyzico-earlier-payment.md

---
name: bug-hunt-areas-payment-order-currency
description: Bug hunt of the payment drivers charging and refunding in the order's currency (area 49, 2026-12-04, PR #13262): three faults fixed, one issue, what read clean
---

## Which area and files?
- Stripe, PayPal Checkout, PayTR and iyzico charging and refunding a market's order in its own currency (MK7, MK8), and the Stripe connection page's key save: `includes/payments/`, `includes/fn/payments.php`, `includes/fn/order_completion.php`, `get_express_order.php`, `get_order_preview.php`.

## What was fixed? (PR #13262)
- A Stripe secret key pasted into Publishable Key was saved and printed on every checkout page. Key fields may declare a `pattern`; Stripe's three keys are refused when they do not start as Stripe gives them (`ui/connections-stripe-page.md`).
- The iyzico installment table under the card printed a euro market's figures with the lira symbol; it follows the cart's display now (`commerce/market-payment-gateways.md`).
- A part refund with a fraction of a yen: Stripe rounded it (the order recorded another amount than went back), PayPal said "must be greater than 0". Both refuse it now; the whole rest goes back without an amount (`commerce/market-payment-gateways.md`).

## What became an issue?
- #13270: a yen market's totals carry a fraction of a yen (converted shipping, offers): PayPal refuses the order, Stripe charges it rounded and its message does not complete the order. Needs a decision on where to round.

## What read clean?
- Each driver's `order_settings()` in authorize, complete, refund and cancel; the capture, intent and 3-D Secure checks against the order's currency; PayTR's TL code and its refund without a currency; iyzico's protected currency left out of a market's order and still refused for a base order's card refund; fees in the order's currency.
- Partial refund then a second one: idempotency keys carry `refunded_amount`; cancel after a part refund gives back what is left (Stripe, PayPal).
- The callback's known refund: Stripe's cumulative amount against `refunded_amount`; a refund of the same charge is always in the order's currency, so no currency check is missing.
- The Stripe connection page saves only key fields and keeps the switches (`pg_payment_driver_page_post()`).

## What was not run?
- No Stripe, PayPal, PayTR or iyzico sandbox; no browser.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/commerce/market-payment-gateways.md

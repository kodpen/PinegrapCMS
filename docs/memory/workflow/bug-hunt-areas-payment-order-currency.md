---
name: bug-hunt-areas-payment-order-currency
description: Bug hunt of the payment drivers charging and refunding in the order's currency (area 49, 2026-12-04): what was fixed, what read clean
---

## Which area and files?
- Stripe, PayPal Checkout, PayTR and iyzico charging and refunding a market's order in its own currency (MK7, MK8): `includes/payments/`, `includes/fn/payments.php`, `includes/fn/order_completion.php`, `get_express_order.php`, `get_order_preview.php`.
- Hunted in PR `[iş] Bug hunt: payment drivers in the order's currency`.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/commerce/market-payment-gateways.md

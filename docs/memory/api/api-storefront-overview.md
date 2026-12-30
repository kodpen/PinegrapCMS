---
name: api-storefront-overview
description: Start here for the storefront API (/storefront/*): what a call may do, whose data it opens, the rules every step keeps, and which file tells the rest
---

## What is it?
- A shop front of an application's own (a headless shop, an agent) for one shopper: cart, checkout, order, the customer's own account. Routes in `includes/api/storefront.php`, handlers in `includes/api/resources/storefront_*.php`.

## Which rules hold for every step?
- The amounts come from the code the website's checkout uses; it is called, never copied.
- A call opens only the cart its token names, or the signed-in customer's. The cart is held for the call and closed while it is being paid for.
- What the website refuses, the API refuses, by the website's own checks.
- No call takes a card number. MCP is closed on these routes.

## Which file tells what?
- The cart and its token: [[api-storefront-cart]]; the shipping: [[api-storefront-cart-shipping]]; codes tried: [[api-storefront-coupon-limit]].
- The checkout: [[api-storefront-checkout]]; its amounts, ways to pay and documents: [[api-storefront-checkout-totals]] (tax number and exemption: [[api-storefront-checkout-tax]]); placing the order: [[api-storefront-confirm]]; a card at Stripe (not offered): [[api-storefront-card-fields]].
- A repeated call: [[api-storefront-idempotency-key]].
- Where a shopper may come back to after a payment: [[api-storefront-return-hosts]].
- The customer: [[api-storefront-customer-token]], [[api-storefront-customer-account]], [[api-storefront-customer-addresses-returns]].

## What is not there yet?
- Paying at a payment service (Stripe, PayPal, iyzico, PayTR), over the API: [[api-storefront-payment-services]], `plans/storefront-api-agentic-commerce.md`.

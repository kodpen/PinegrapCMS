---
name: api-storefront-payment-hunt
description: Paying an order over the storefront API, read and walked for faults: what was fixed, what read clean, what was left
module: storefront_payment
---

## What did the hunt of the storefront API's payment look at?
- `POST /storefront/checkout/payment-intent`, `POST /storefront/checkout/confirm`, the return from a payment page (`payment_return.php`), the service's message, and the job's part `storefront_payments`.

Related: docs/memory/api/api-storefront-overview.md, docs/memory/api/api-storefront-confirm.md

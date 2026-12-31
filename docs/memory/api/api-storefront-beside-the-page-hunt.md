---
name: api-storefront-beside-the-page-hunt
description: Bug hunt of the same cart ordered over the storefront API and on the website's own pages (2026-12-31): billing details, unanswered charges, amounts, mails, what may not be bought; fixed, clean, left
module: storefront_payment
---

## What was looked at?
- The same cart placed once with `POST /storefront/checkout/confirm` and once on the website's own pages, after the billing and payment rules of 2026-12-29 to 2026-12-31.

Related: docs/memory/api/api-storefront-confirm.md, docs/memory/api/api-storefront-checkout-hunt.md, docs/memory/api/api-storefront-payment-hunt.md

---
name: order-preview-asks-billing-rule
description: The Order Preview of a site without a billing page asks the e-mail address, name, phone and, where needed, the address: what is asked, how submit_order() takes it, the tax, old pages
---

## When does the Order Preview ask the billing details?
- Only where the site has no page that takes them (`pg_checkout_billing_page_id()` is 0).

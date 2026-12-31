---
name: order-without-address-mail-and-visit
description: What an order's completion does when the order has no billing address, e-mail address or name: the form's submitter e-mail, the visit's place, the abandoned-cart campaigns, the log line (#23849)
module: order_completion
---

## What does the completion do with an order that has no billing address?
- An empty value counts as "not known", never as a value: nothing is mailed to it, nothing is matched by it and nothing kept is overwritten with it.

Related: docs/memory/commerce/order-without-billing-page-hunt.md, docs/memory/commerce/order-completion-after-lines.md

---
name: customer-cancel-nothing-given
description: Until when a customer may cancel their own order: only while nothing of it was handed over, used or begun; the reason codes, who asks the one function, who does not
---

## Until when may a customer cancel their own order?
- A customer cancels their own order only while nothing of it has been handed over, used or begun.
- One function answers yes, or no with a reason; the order page and the customer's path of `process_order_cancellation()` both ask it.
- Staff, the API with a staff key, the unpaid-order job and a marketplace are not asked.

Related: docs/memory/commerce/order-cancellation-flow.md, docs/memory/commerce/order-cancel-shipping-gate.md

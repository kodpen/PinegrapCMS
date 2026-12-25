---
name: order-cancel-deposit-owed
description: What a cancelled order owes back when only a part of its bank transfer or counter sale came in: the receipts less refunded_amount, never the whole total
module: order_part_payment, ecommerce
---

## What does a cancelled order owe back when only a deposit came in?
- What came in, less `refunded_amount`, never more than the order asked for: an order of 1,545.00 with 463.50 received owes 463.50, whether Payment Received was pressed or not. Before, it owed nothing while unmarked and 1,545.00 once marked.
- Architect (2026-12-25): the deposit is owed as a whole; nothing is refunded by itself, the order is flagged `manual_required`.

Related: docs/memory/commerce/order-cancel-refunded-payment.md, docs/memory/erp/erp-order-part-payment.md

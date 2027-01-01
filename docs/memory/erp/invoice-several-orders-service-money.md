---
name: invoice-several-orders-service-money
description: Which receipt on an invoice of several orders is the money a payment service took for one of them: one measure for the order's ERP card and for all that asks the customer; known limits
---

## When is a paid order's money counted beside the receipts?
- Architect (2027-01-01, #24016): as long as the invoice holds no receipt of that order's own amount, nor one of the sum of its paid orders. Once it does, the receipts alone count. It is the order's ERP card's measure: while the card says the receipt is missing, the readers take the order for paid.
- Before, the larger of the paid orders' totals and the receipts was taken off: a customer who had paid all they were asked for was asked again for the order the service had taken (120.00 + 84.00 + 65.40, the 84.00 by a service, 185.40 received: 84.00 asked, now nothing).
- Reason: asking a customer for more than they owe is a heavier fault than asking too little for a while, and the store sees the open amount in Aging, on the invoice and on the card.

## What was weighed and not taken?
- Counting the service's money only until the receipts reach some sum: after a part payment of the rest it goes on asking too much.
- Marking the other orders paid at that moment: a part receipt is the invoice's. The service's receipt closes the invoice, and that marks them.

Related: docs/memory/erp/invoice-several-orders-money.md, docs/memory/erp/invoice-several-orders.md, docs/memory/erp/erp-auto-receipt-on-payment.md

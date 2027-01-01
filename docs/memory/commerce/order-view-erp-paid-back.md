---
name: order-view-erp-paid-back
description: View Order's Payment card names what the order's ERP card paid back ("Refund of the money"), which moves no refunded_amount; when it stays silent, and what a reader without the ERP right gets
---

## How does View Order say that money went back from the ERP card?
- One sentence under the payment method on the Payment card, in the order's currency: "$39.95 of this order's money was already paid back to the customer from the ERP."
- "Refund of the money" on the ERP card writes nothing on the order: its payment pill, Total Refunded, the Orders list, the API, the reports and the printed order know nothing of it. Before, View Order said nothing either until the order was cancelled.

Related: docs/memory/commerce/order-cancel-erp-paid-back.md, docs/memory/commerce/refund-credit-after-till.md, docs/memory/erp/erp-restored-order.md

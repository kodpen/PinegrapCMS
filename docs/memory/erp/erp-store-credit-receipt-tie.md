---
name: erp-store-credit-receipt-tie
description: Store credit given for a cancelled order whose receipt names no order: the message after the refund, and "This order's receipt" on the order card's Refund of the money step (#18594)
---

## What happens when store credit is given and no receipt names the order? (#18594)
- The card is written, and the ERP posts nothing on a guess (erp-cancelled-order-store-credit.md): the account stays in credit by that payment. Before, nothing said so and no screen settled it.

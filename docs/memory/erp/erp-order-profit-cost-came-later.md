---
name: erp-order-profit-cost-came-later
description: An order sold before its product had a cost: the order profit job finds it once the cost is known (opening cost, purchase invoice, supplier feed price) and works its Profit card out again
---

## When is an "Incomplete" order worked out again after its product got a cost?
- On the next run of the order profit job, whatever gave the product its cost. The job looks for the costs that changed since it last looked, not for the incomplete orders, so orders whose goods have no cost to come are not read again.

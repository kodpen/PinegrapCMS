---
name: counter-sale-who-owes
description: The words of the counter sale (Create Order) on who owes the unpaid part, on cash short of the total, and on a tax number another account holds
module: local_order
---

## What does Create Order say about an unpaid sale with no customer?
- The debt goes to the walk-in account and names nobody (`local_sale_walkin_account()`); the payment card says so while nobody is picked.

Related: docs/memory/commerce/counter-sale-overview.md, docs/memory/erp/erp-local-sale.md

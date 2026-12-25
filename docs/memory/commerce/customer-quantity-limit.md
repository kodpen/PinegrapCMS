---
name: customer-quantity-limit
description: Max. Quantity of a product may count the customer's earlier orders, all time or the last N days (products.maximum_quantity_scope): what counts, and the one function every door asks
---

## How many of a product may this customer still take?
- `pg_customer_quantity_left()` (`includes/fn/customer_quantity_limit.php`) answers it for every door. Scope 0, the default, is the limit of one order as before (`cart-quantity-limits-offer-gift.md`).

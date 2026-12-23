---
name: sold-out-and-back-hunt
description: A product sells out and comes back, followed end to end: a cart quote or reorder link pressed again after the restock adds the product that was missing; the "out of stock since" day of an API, supplier feed or ERP write; stored pages after a sale or cancel applied by the job
module: cart_quotes, customer_rhythm_link, stock_sales
---

## A cart quote or reorder link pressed again after a restock?
- Symptom: a product sold out at the first press came back, the link's page listed it with an "Add to Cart" button, and the press added nothing: the same cart was answered "already there" before the products were looked at.
- Now `pg_cart_quote_apply()` and `pg_customer_rhythm_link_apply()` add to the cart they filled the planned products it has no line of (`pg_cart_quote_plan_missing()`, pure; a line saved for later counts as a line). What is there is neither doubled nor topped up, and a double click still adds once.
- `cart_quote.applied` is announced only for the first press into a cart.

## The "out of stock since" day after an API or ERP write?
- Symptom: a product emptied by `POST /inventory`, a supplier feed or an ERP document was marked out of stock with the day it last ran out, or 1970: wrong on the Products list's out-of-stock view (which sorts by it) and the dashboard card.
- Writers that work the count out in SQL use `pg_stock_out_flag_sql($quantity_sql)` before `inventory_quantity` in the SET list: the stamp first, only on the way in, then the flag.

Related: docs/memory/commerce/cart-quotes.md, docs/memory/commerce/customer-rhythm-reorder-link.md

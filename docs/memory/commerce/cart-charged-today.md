---
name: cart-charged-today
description: The cart's "Charged Today" and "Each Period" figures: what they hold (discount, tax, shipping) and when the line says that the tax is added at the payment step
module: widgets_cart
---

## What does the cart's "Charged Today" hold?
- The amount that is charged with the order, as the checkout works it out from the same lines: `pg_order_charged_today_totals()` ([[order-discount-charged-today]]), and the shipping of the chosen methods. The tax comes from the cart's own estimate ([[cart-tax-estimate]]); no second calculation.

Related: docs/memory/commerce/cart-widget-rows-and-groups.md, docs/memory/commerce/express-order-widget-totals.md

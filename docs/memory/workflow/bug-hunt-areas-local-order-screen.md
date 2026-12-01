---
name: bug-hunt-areas-local-order-screen
description: Bug hunt of the counter sale screen (Create Order, add_order.php) and includes/local_sale.php: cart, VAT, discounts, total, change, completion
---

## What was the area?
- The counter sale screen (Create Order, `add_order.php`, `assets/js/add_order.js`) and what it calls: `includes/local_sale.php`, the cart lines, VAT per line and in total, discounts, the total, change for cash, completion (order, stock, receipt). Money rounding and the site's currency and decimal settings.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/commerce/counter-sale-cart-session.md

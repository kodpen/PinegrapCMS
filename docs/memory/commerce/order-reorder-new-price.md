---
name: order-reorder-new-price
description: Reorder of the order history names a product whose price is not the old order's any more, dearer or cheaper; when the two prices are not compared
module: order_reorder
---

## Is the shopper told of a new price when an order is repeated?
- Yes, with the open cart's sentence "The price of … has changed from … to ….", dearer or cheaper (`pg_order_reorder_price_notices()`, #20422). Before, only an open cart said it; a repeated order came back dearer without a word.
- The offers are weighed first, so the price named is the one charged, a quantity price included.

## When is nothing said?
- The two cannot be compared (`pg_order_reorder_prices_comparable()`): another currency, or the tax inside the price on one side only.
- A donation: the giver sets it. Two old lines that became one, when the new price is one of theirs.

Tests: `tests/produce_wholesaler_test.php`. Related: docs/memory/commerce/order-history-reorder.md, docs/memory/commerce/cart-product-changes-hunt.md

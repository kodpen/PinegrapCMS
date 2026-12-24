---
name: sale-by-weight-hunt
description: Bug hunt of a farm shop that sells by weight: where a fraction of a unit is taken (ERP documents) and where only whole units are (cart, till, orders, stock), what the screens say of it
---

## Can a product be sold by the kilo with a fraction?
- Not in the store: `order_items.quantity` and `products.inventory_quantity` are whole numbers. The cart, the till and the order take whole units, so a shop sells a pack of a set weight (250 g, 500 g) as the unit.
- In the ERP yes: a document's line keeps four decimal places (`erp/erp-line-quantity-places.md`) and a unit such as KGM.

Related: docs/memory/commerce/cart-posted-quantity.md, docs/memory/erp/erp-stock-moves-and-cost.md

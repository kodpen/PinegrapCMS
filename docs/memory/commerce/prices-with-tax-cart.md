---
name: prices-with-tax-cart
description: "Prices include tax" (plan shop-prices-with-tax) in the cart and the checkout: the tax said and not added, the unit price of a buyer who pays no tax, the order's mark at submit
---

## What does a cart cost when the shop's prices include tax?
- The lines less the order discount plus the fees. The tax is worked out of the lines and said, never added; `pg_order_tax_added()` answers what a tax adds to a total and every page that sums a cart asks it.
- With the setting off (no config_text row `ecommerce_prices_include_tax`) every figure is what it was.

## What does a buyer who pays no tax pay for a line?
- The unit price without the tax inside it, at the shop's own rate for that product. The cart's price pass writes it to the line once the buyer is known to pay none, and the typed price back when that changes.

## Which rule does an order follow?
- An open cart follows the setting; `submit_order()` writes `orders.prices_include_tax` with the order's final figures, and a placed order follows that mark.

Related: docs/memory/commerce/prices-with-tax-rule.md, docs/memory/plans/shop-prices-with-tax-rules.md, docs/memory/commerce/cart-tax-estimate.md

---
name: product-insights-bundle-pieces
description: Edit Product's Performance card says how many pieces of the product went out inside bundles ("Also sold in bundles: N"), beside its own sales; what N counts, when the line stands
module: product_insights
---

## What does "Also sold in bundles: N" on the Performance card count?
- The product's pieces that went out inside sold bundles in the card's period: the part's quantity per bundle times the line's quantity, from `order_item_components`, the parts a bundle's line kept when it was sold. A later change of the bundle changes no figure.
- The orders and lines are the card's own (`pg_product_insights_counted_sql()`, active lines): a cancelled or fully refunded order is out, a returned piece stays counted, as in Units sold; a piece taken back in an exchange is taken off, on the exchange's day ([[order-exchange-revenue]]).
- The card's other figures do not change: Units sold, Revenue, Orders and the chart count the product's own lines, and on the bundle's card a bundle counts as one.

## When does the line stand?
- When the product is a part of a bundle now (then also with 0), or pieces of it went out in one in the period. It stands also under "No sales in this period". Else `in_bundles` is `null` and nothing is drawn.

## Where is it?
- `pg_product_insights_in_bundles()` reads it, `figures.in_bundles` of the panel action `product_insights` carries it, `pg_product_insights_in_bundles_html()` draws it under the chart. The external API has none of the card's figures, so not this one either.
- `order_item_components` has no index on `product_id`; the read is kept ten minutes with the card's others.

Related: docs/memory/commerce/product-insights.md, docs/memory/commerce/product-insights-module.md

---
name: offer-group-tree
description: An offer on a product group counts the products of the group and of every group under it, variant sets included; the discount, the condition and the offer editor's count read one function (#18975)
module: ecommerce
---

## Which products does an offer on a group reach?
- Those placed in the group and those placed in any group under it, however deep, variant sets included. The result "discount on a product group" and the condition "Cart contains a product from these groups" read the same way, and so do offers stored before (Owner, 2026-12-23, poll 404).
- There is no box for it on the screen, no column and no migration step.
- Symptom before: 20% off "Spring", whose 300 products stand in 100 variant sets under it, discounted nothing (#18975, PR #19262).

## Which function answers it?
- `pg_offer_group_products($group_ids)` (`includes/fn/ecommerce.php`): one group or a list, a flat list of product ids. New code that asks which products an offer's group holds asks it, never `products_groups_xref`.
- It reads `pg_offer_products_by_group($group_ids)`: the tree once a request, each group's products once, one query for all the groups asked together. The walk itself is `pg_offer_group_tree_ids()` (pure); a group that is its own ancestor ends it.
- Who asks: the cart's product discount, `pg_offer_cart_conditions_met()`, the up-sell (`pg_offer_group_upsell_met()`), `get_discounted_product_prices()` (lists, product page, feeds, the price history's offer rows), the quantity prices, the cart widget's offers, the ERP counter sale.

## What about the Recycle Bin and what is switched off?
- A product in the bin is not counted. A group in the bin gives none of its products, though they may be on sale elsewhere; a live group below it (restored alone) counts. The group the offer itself names is always read, in the bin or not (`offer-deleted-products.md`).
- A disabled group under it counts: its products may be on sale through another group.

## What does the offer editor say?
- Under a chosen group, in the condition and in the result: "Products reached in {group} and the groups under it: N.", products on sale only (`_pg_offer_product_groups_with_reach()`); a warning when N is 0.

Tests: `tests/offer_group_tree_test.php`, `tests/offer_quantity_breaks_test.php`.

Related: docs/memory/ui/offer-editor.md, docs/memory/commerce/product-quantity-prices.md, docs/memory/commerce/product-price-history-offers.md

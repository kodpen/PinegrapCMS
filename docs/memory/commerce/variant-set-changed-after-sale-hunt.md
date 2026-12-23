---
name: variant-set-changed-after-sale-hunt
description: Bug hunt (2026-12-23) of a variant set changed after it was sold (size added, colour removed, option renamed, picture, SKU, off sale): what was fixed, what read clean, what was left
module: variant_set_members, order_reorder
---

## What was fixed?
- An old order's product form answers after the set's form changed, and the form on a variant added later: `variant-set-form-joins-and-orders.md`.
- Edit Product Attribute took an option off products without a word: `product-attribute-options-save.md`.
- Designed product page: a variant without a picture kept the pictures of the variant picked before it. `pg_civ_variants.js` now shows `no-image.svg`, as the variant's own page does, and a page drawn with the placeholder shows the first picture of the variant picked.
- Reorder's notice named a left-out variant by a name the other variants share: `order-history-reorder.md`.

## What read clean?
- Tried on a sandbox: the classic product page with the default option's variant off sale, its own address (410), old orders in the panel and My Account after a SKU change (the code of the day of sale), Reorder.
- Product feed after a renamed option, a changed SKU and picture (the item id is the product's id, the set's id stays), wish list, the waiting stock notice of a variant off sale (kept, sent once it is on sale and in stock), Merchant Center map.
- In the code: marketplace orders match by the listing's own code first, sales figures group by product id.

## What was left?
- The designed page's quantity box keeps the stock of the first variant as its limit (#18847).
- Renaming an option does not touch the variants' Product Names and codes, which hold the old word from their creation; the operator changes them on each product.

Related: docs/memory/commerce/variant-set-members-hunt.md, docs/memory/commerce/product-off-sale-hunt.md

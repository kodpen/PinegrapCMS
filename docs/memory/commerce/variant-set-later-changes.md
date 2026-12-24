---
name: variant-set-later-changes
description: Changing a variant set after it was made - variants added or taken out, an option added to an axis - by the variant_set update and the API route; what taking a variant out leaves standing
---

## How is a variant added to a set that exists?
- By the Workspace's `variant_set` update and by `POST /product-groups/variant-sets/{id}`; both go through `includes/fn/variant_set_change.php`, which plans the whole change first and writes it in one transaction.
- A new variant names one option of every attribute the set varies on, by word or by id, and a combination no member has. Members that are switched off or in the Recycle Bin count too, as on Edit Product.
- An option the axis has not yet is made with the change, after the axis's last one. An attribute the set does not vary on is refused: a new axis would leave every present member without an option of it.

## What does taking a variant out do?
- What Edit Product Group does when a product is taken off its list: only its place in the set goes. The product stays, with its orders, stock, marketplace listings and the carts that hold it, and can still be bought at its own address while it is published.
- It is not a deletion. To stop selling it, the product itself is switched off or deleted.

## Why a route of its own?
- `product_groups_variant_sets_create` is within a few bytes of what an MCP tool may take (`api/mcp-brief-params.md`), and making a set and changing one ask for different things: a change needs no name, no category and no two variants.

Related: docs/memory/commerce/variant-set-whole.md, docs/memory/commerce/variant-set-group-switch.md, docs/memory/workspace/workspace-variant-set-change.md

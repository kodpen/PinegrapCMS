---
name: variant-set-later-changes
description: Changing a variant set after it was made (PR #20301): variants added or taken out, options added, by the variant_set update and the API route; prices, stock, what stays of one taken out
module: variant_set_change
---

## How is a variant added to a set that exists?
- By the Workspace's `variant_set` action `update` (`workspace/change_variant_set.php`: variants, axes, remove, weight, length, width, height) and by `POST` or `PATCH /product-groups/variant-sets/{id}` (`api/resources/variant_set_changes.php`). Both plan with `pg_variant_change_plan()` and write with `pg_variant_change_write()`, one transaction behind the lock a new set takes.
- A new variant names one option of every attribute the set varies on, by word or id, and a combination no member has. Members switched off or in the Recycle Bin count too, as on Edit Product.
- An option the attribute has not is made with the change, after its last one. An attribute the set does not vary on is refused: the present members would be left without an option of it.
- At most 100 variants in one card, 250 in one call, 250 in the set.

## What does a new variant start with?
- What the members have alike (`pg_variant_change_shared()`), their zones, and the set's pictures when it has none of its own. What they differ in is not guessed: the card and `warnings` name it.
- Price: its own, else the price rules the set keeps, while more than half of the members still have the price these give, and more than half of those with the new variant's own priced option (after a rise for one metal alone, a new size of that metal needs a price). An option the rules say nothing of needs a price. Nothing rewrites kept rules when prices change later, so rules nobody follows would sell at an old price.
- Stock: a variant that names none is at 0 where every member keeps stock, never unlimited.

## What does taking a variant out do?
- What Edit Product Group does when a product is taken off its list: only its place in the set goes. The product stays with its orders, stock, marketplace listings and the carts that hold it, and can be bought at its own address while it is on sale. The card says it and asks again on Apply.
- To stop selling it, the product itself is switched off or deleted. At least one variant stays in a set.

## What does the route refuse with?
- 404 no such group; 409 a group in the Recycle Bin, a SKU or combination taken; 422 anything else, a group that is no variant set included. A refusal changes nothing.

## Why a route of its own?
- `product_groups_variant_sets_create` is within a few bytes of what an MCP tool may take (`api/mcp-brief-params.md`), and a change needs no name, no category and no two variants.

## Why is each refusal its own `lang()` call?
- A text handed to a helper that calls `lang($string)` is not seen by `tools/check_lang.php`: its missing Turkish passed the check and stood in English on the panel.

Related: docs/memory/commerce/variant-set-whole.md, docs/memory/commerce/variant-set-group-switch.md, docs/memory/workspace/workspace-variant-set-change.md

---
name: product-shown-in
description: A product on sale in no product group: "Shown in" on Create Product, the sentence and its button after a save and on the product's screen, the view "On sale, in no group", the assistants' card
module: product_shown_in
---

## What tells an owner that no visitor finds a new product?
- Architect (2026-12-24, `workflow/decisions-made-product-326.md`): the shop's lists and its search walk the product groups down from the top one, so a product in no group is on sale and shown nowhere. A first product was "created" and nobody could find it.
- No stored product is changed, nothing starts ticked: a payment link or a donation in no group is a real use.

## When is a product "in no product group"?
- It has no link to a group that exists and is not in the Recycle Bin. A group that is switched off, or that hangs under no top group, is a group: the product was filed, the group is what hides it, and the sentence would be false. That second fact is not told here.
- The one condition is `pg_product_no_group_sql()` (`includes/fn/product_shown_in.php`): an uncorrelated `NOT IN` over the links, 39 ms on 50,000 products. `product` of the link table may be NULL, so the subquery leaves NULLs out.

## Where is it said?
- Create Product, first section: "Shown in" beside the price. The box has no name: `assets/js/product_shown_in.js` copies the choices of "Parent Product Groups" lower down and keeps the two alike, and only the lower one is posted. With variants a second box stands for the set's parent group. A site without a product group has no box.
- The saved notice (`pg_product_saved_notice()`) and Edit Product while it holds (`pg_product_no_group_after()`; not twice on one screen): "It is in no product group, so the shop's lists and its search do not show it."
- Products list: the view "On sale, in no group" (`no_group_products`).
- The Workspace's proposed change and record drawer (`includes/workspace/product_picture_line.php`), behind the picture's sentence. The API and the import write what they wrote.

## What does the button do?
- "Add to <top group>" opens `add_product_to_top_group.php` with the token and files the product last in the shop's top group; one statement asks and writes, so a second press adds nothing and says the product is already in a group. Without a usable top group (none, switched off, a variant set) the button leads to Product Groups.
- Whoever may edit a product may edit its groups: both ask `validate_ecommerce_access()` alone.
- `get_token_query_string_field()` is escaped already: escaped again, the address loses its token and the press ends in "session expired".

Tests: `tests/product_shown_in_test.php`. Related: [[product-own-picture]]

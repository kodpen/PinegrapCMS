---
name: new-item-lists
description: What a person is told on making a variant set no shop list shows, or a product that takes over a list of one product: the panel, the Workspace's card, which lists count
module: new_item_lists
---

## What is said of a new variant set?
- "No list of the site shows this variant set…", with the pages whose list draws its product group as "None (products only)" and the setting to change ("Group navigation"). A variant set is a product group, and such a list draws no group.
- Architect (2026-12-28): that setting keeps its meaning on running sites, so the maker is told; the ready designs' own lists change for new sites only (#22784).
- Not said while a list with group navigation, or a classic catalog page, leads to the set's group from any group above it, nor when a list of the whole shop shows the variants one by one.
- Not said when no list draws the parent group at all (a set put into the top group): the setting named would not help there.

## What is said of a new product?
- "A list of one product shows the new product in place of …", with the product shown until now, the pages, and the group whose screen holds the order.
- Architect (2026-12-28): a new product stays first in its group (`sort_order` 0; equal numbers put the newer first), and its maker is told. A buy button that keeps its product when the group grows is an open question.
- Only lists of one product (`max_results` 1, the placement's own value too) ordered by the group's order or by newest. One ordered by price or name is left out: a "from" price means to show the lowest.

## Where does it stand?
- `includes/fn/new_item_lists.php`: `pg_new_variant_set_text()` and `pg_new_product_text()` before the item is there, `pg_new_item_text()` after.
- The panel: the warning after Create Product (a product or a set) and after Add Product Group with a variant set.
- The Workspace, before: the assistant's card of a new product or set, and of several, in the line that speaks of the picture (`product_picture_line.php`).
- The Workspace, after a person made a product: `ws_quick_create_save()` asks `pg_new_item_text()` once and answers the sentence twice. In `picture`, joined to the picture's line, for the notice of the `/product` card; alone in `warnings`, for the drawer's new mode, which opens the new product, draws the picture's line itself and adds these lines once (`quickEditSaid()`), as after a save. Until #23180 the drawer said only "Created.".
- The Site API and the import answer as before: nobody stands in front of them.
- Off sale, nothing is said, neither then nor when it is put on sale later.
- A product changed in the drawer: nothing. Its product groups are no field there (`group_ids` is asked of a new product alone).

## Which pages count?
- Those on the site: no draft, no Recycle Bin, no archived folder. A list inside another component counts for its page. 17 lists on a site of three designs were read in 21 ms (2026-12-28).

Tests: `tests/new_item_lists_test.php`. Related: [[product-shown-in]]

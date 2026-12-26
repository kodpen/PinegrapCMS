---
name: chosen-list-drag-order
description: A chosen list put in order by dragging or the arrow keys (ES12): Product group's Sorting in Chosen, the Featured view's places; how the order boxes are renumbered, what is posted
---

## Which lists are ordered by dragging?
- Create and Edit Product Group, "Products to Include": in Chosen with no search, each chosen row (ticked product, child group) has a grip (`.pg-order-move`) beside its tick box; Sorting shows the place (1 first). Chosen lists the rows in the catalog's order: order value, then name.
- Edit Featured & New Items, Featured with no search and no product: the featured items flat, in their places (`pg_featured_new_place_rows()`: Featured Order, a tie by name, as `pg_catalog_featured_new_pick()`), each with its groups in a line (`pg_featured_new_row_group_names()`), a grip before its Featured Order box. A later page is not led by groups (`pg_featured_new_page(…, false)`).
- Before (ER6, ER10): a number was typed in every row.

## How does a move work?
- `assets/js/pg_order_list.js` (`pgOrderList.attach()`): SortableJS on the tbody (handle `.pg-order-move`, items `.pg-order-row`), and Up/Left, Down/Right on the focused grip; focus stays, `pgAnnounce()` says "Position {position} of {total}". The grip is a button named "Move {name}", described by `#pg_order_hint`.
- `pgOrderList.places()` renumbers the rows in their new order from the numbers they held, sorted, each at least one above the one before (1, 2, 3 stays 1, 2, 3; ties broken; empty reads 0; past 65535 from 1). So rows on other Featured pages keep their places.
- A group of more than 100 members gives `attach()` a `renumber` and a `position`, so members without a row are numbered too (`commerce/product-group-members-in-parts.md`).
- Featured: a row whose box was cleared is being taken off and is left out of the renumbering.

## What is posted?
- The same names and kinds of values: `sort_order_product_N` / `sort_order_product_group_N` (now a hidden box, no longer typed) and `featured_sort_order_…` (still a box one can type in or clear). Nothing is renumbered unless something is moved.
- On a phone the products table scrolls sideways; the grip leads the row so it stays in view.

## What was not verified (#15250)?
- A Featured list longer than one page (over 100 items) on the sandbox; `places()` keeping the page's own numbers is covered by the unit test.

Tests: `tests/chosen_order_test.php`, `tests/product_group_pick_test.php`, `tests/featured_new_items_test.php`. Related: docs/memory/ui/sortable-init-pitfall.md, docs/memory/ui/product-group-ease-round.md, docs/memory/ui/featured-new-items-paged.md

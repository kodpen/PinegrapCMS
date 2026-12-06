---
name: featured-new-items-catalog-and-save
description: Which featured and new items a catalog page shows (enabled groups only, each product once before the cut) and which items an Edit Featured & New Items save changes
module: ecommerce
---

## Which items does a catalog page show as featured and new?
- `get_featured_and_new_items()` (`get_catalog.php`) reads enabled product groups and enabled products, then `pg_catalog_featured_new_walk()` (`includes/fn/ecommerce.php`) walks from the page's group down through browse groups; a disabled group is skipped with everything under it.
- `pg_catalog_featured_new_pick()` sorts featured by Featured Order, new by New on Date newest first, a tie by name, keeps a product in two groups once and only then cuts to the page's number of items (bug hunt #13957). Before, a duplicate took a place and the page showed fewer items.

## Which items does a save of Edit Featured & New Items change?
- Only the items whose two boxes were posted (`pg_featured_new_item_posted()`). An item that came into the list after the screen was opened keeps its featured mark and new date; before, its missing boxes read as empty and cleared them (bug hunt #13957).
- Box names come from `pg_featured_new_field_names()`: `featured_sort_order_product_group_<g>` / `new_date_product_group_<g>`, a product's with `_product_<id>` after its group.

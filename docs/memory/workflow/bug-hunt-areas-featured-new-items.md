---
name: bug-hunt-areas-featured-new-items
description: Bug hunt of Edit Featured & New Items and the catalog page's featured and new items (2026-12-06): the three faults it fixed and what read clean
---

## What was read?
- `edit_featured_and_new_items.php`, the featured and new helpers of `includes/fn/ecommerce.php`, the panel menu entry in `includes/fn/output.php` and `get_featured_and_new_items()` with its caller in `get_catalog.php`. Tests: `tests/featured_new_items_test.php`, `tests/get_catalog_top_item_test.php`.

## Which faults did it fix?
- A disabled product group stayed featured or new on the catalog page, and the walk went on into it and showed its featured and new products: the group query read no `enabled`. Now the query reads enabled groups only and `pg_catalog_featured_new_walk()` skips a disabled group with its subtree.
- A product featured or new in two groups took two places: the list was cut to the page's number of items before the duplicate was dropped, so the page showed fewer items than set. `pg_catalog_featured_new_pick()` sorts, keeps each product once, then cuts.
- A save cleared the featured mark and new date of an item that came into the list after the screen was opened (product added to a group, a group copied or switched to browse): its missing boxes read as empty. The save now skips an item whose boxes were not posted (`pg_featured_new_item_posted()`).

## What read clean?
- Access: the screen and its save call `validate_ecommerce_access()` (role below User or `manage_ecommerce`); the save checks the CSRF token and the `max_input_vars` guard.
- The Featured Order check (`pg_featured_sort_order_value()`), the New on Date check, the change test before each UPDATE, the binned rows left out of the list.
- The new window: an item is new from its New on Date on, compared as `Y-m-d` with `date()` in the site's time zone (`init.php` sets it), so no month end or time-zone shift; the catalog page has no 30-day end, the number of new items limits it.
- Products are read with `products.enabled = '1'`; the catalog has no product dates or markets to check.

## What was left?
- `pg_sw_catalog_is_new()` (`includes/fn/widgets_catalog.php`, the system widget's 30-day `is_new`) is outside this area; it was not changed.

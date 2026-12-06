---
name: bug-hunt-areas-product-groups
description: Bug hunt of the product group screens (2026-12-06, PR #13919): add, edit, duplicate, status switch, list, get_product_group_for_product; four faults fixed, what read clean
---

## What did the hunt read?
- `add_product_group.php`, `edit_product_group.php`, `duplicate_product_group.php`, `update_product_group_status.php`, `view_product_groups.php` (the Catalog Manager shell, hunted in `bug-hunt-areas-catalog-manager.md`), `get_product_group_for_product.php`, `includes/forms/product_group_form.php`, `duplicate_product()` and their tests. Code only; no screen changed.

## What did it fix?
- Saving a disabled group on Edit Product Group switched its sub-groups and products off again every time: the switch posts nothing when off and '' compared with the stored '0' as a change. Now `pg_product_group_form_status_change()` (pure, `tests/product_group_form_test.php`) decides, and only a real change cascades.
- A status switch on Edit Product Group left the group's own SEO score marked current: the save wrote `enabled` before `update_product_group_status()` read it. The save now marks it stale itself.
- A product copy (Edit Product's Duplicate, Duplicate Products, Duplicate Product Group with products) dropped its fixed prices in other markets and sold there at the base price converted. `duplicate_product()` and `duplicate_products()` now copy `market_prices` (`commerce/product-duplicate.md`).
- Duplicate Product Group's product copies sent no `product.created` (`commerce/product-created-panel.md`).

## What read clean?
- Edit and copy rights (`validate_ecommerce_access()`), CSRF tokens on all three forms, escaped names in the rows, the copy summary and the heading, the parent ring check, the Recycle Bin on every path, member rows the form did not list, child and product sort orders, attribute defaults on save and copy, the copy's own product links.

## What was left?
- Create Product Group links a product binned or deleted after the screen opened (Edit keeps such rows apart); a refused create comes back without the typed name, because `add_fields_to_session()` is never called. Both small, not fixed here.

---
name: bug-hunt-areas-product-editing
description: The bug hunt of product editing in the panel (2026-12-01): four faults fixed, what was read clean, what earlier hunts had read
---

## Which area was hunted?
- Product editing in the panel: the product form's save (`edit_product.php`, `add_product.php`, `pg_pb_update_product()`, `pg_pb_save_new_product()`, `pg_pb_create_product()`, `pg_pb_common_from_post()`), its number readers (prices, weight, counts), images and categories on save, the product list's quick edit (`pg_pb_quick_update()`, `pg_pb_quick_more_change()`), Duplicate, Duplicate Products and delete (`pg_pb_delete_product()`).
- Read before by other hunts and left: uploads (`bug-hunt-areas-product-form-uploads.md`), variants and stock (`bug-hunt-areas-product-variants-stock.md`), the stock views (`bug-hunt-areas-screen-product-stock.md`), Modify Selected (`commerce/product-mass-edit-checks.md`).

## What was fixed?
- A copy (Duplicate, Duplicate Products) of a sold-out product was not flagged out of stock: missing from All Out of Stock Products and the dashboard's count. `pg_product_copy_extra_sql()` writes the flag (`commerce/product-duplicate.md`).
- Create Product, Duplicate and Duplicate Products announced no `product.created`: webhooks and flows never heard of panel products (`commerce/product-created-panel.md`).
- Deleting a product for good left its `product_stock` rows; a product given the same id again (MySQL 5.7 after a restart) was not seeded from its own total and held the old units by location. `pg_pb_delete_product()` deletes them.
- A weight or size typed ",5" was stored as 0: `pg_pb_decimal_from_input()` took max() of two `strrpos()` answers, and false beat position 0.

## What was read clean?
- The stock count's guard against a sale while the screen is open, the group links kept by `pg_pb_group_links_change()`, the image list rewritten with the cover first, the address kept unless changed, the price and compare-at readers and their column tops, the count boxes, quantity range and sign checks.
- Quick edit: bundles and stock by location refused, the default quantity held to the stored range, money and decimals by the screen's readers, the product code checked for another holder.

## What was not run?
- PR #12693. No database or sandbox: each fix is pinned by a unit test of the pure rule or of the source.

Related: docs/memory/workflow/bug-hunt.md

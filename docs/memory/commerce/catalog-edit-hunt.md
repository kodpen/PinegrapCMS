---
name: catalog-edit-hunt
description: Bug hunt of the Catalog Manager catalog pages and quick edit (catalog_pages.php, handle_catalog_edit.php), 2026-12-08, #14551: three page-list faults, what read clean
---

## What was looked at?
- `includes/explorer/catalog_pages.php` whole: the pages a group or product shows on (`pg_catalog_widget_pages()`, `pg_catalog_pages_for_group()`, `pg_catalog_pages_for_product()`), the search page tag cloud rebuild, the group copy `pg_catalog_copy_group()`.
- `includes/explorer/handle_catalog_edit.php` whole: quick edit of price, stock and name, Commerce access get and set. Tests: `tests/explorer_catalog_pages_test.php`, `tests/explorer_handle_catalog_edit_test.php`.

## What was fixed in #14551?
- The preview panel's page list named pages in the Recycle Bin or the Drafts folder: a binned page keeps its `catalog_pages` row and tree. Both routes now leave out `pg_page_off_site_folder_ids()` through `pg_catalog_pages_off_site_sql()`.
- A subgroup said "No page shows this yet." while its parent's catalog page reaches it (the product route already walked the parents). `pg_catalog_pages_for_group()` walks the group and its parents with `pg_catalog_group_lineage()`; the exact lookup is `pg_catalog_pages_listing_group()`.
- A designer Catalog listing set to no group shows the whole catalog but was skipped, so every item said "No page shows this yet.". `pg_catalog_widget_group()` reads it as the root group, as `_civ_resolve_catalog_listing_root_group_id()` does on the storefront.

## What does Undo of a quick edit do when the value moved meanwhile (#23448)?
- It is refused and says what the value is now: Undo of a stock edit wrote the old figure over the sales made since (stock 50, typed 48, three sold, Undo wrote 50). The step sends `was`, the value it expects to find; `pg_explorer_catalog_quick_moved()` compares, the UPDATE repeats it in its WHERE, the list reloads.
- The first edit sends `was` too, so a figure that moved under an open list is not typed over. A request without `was` writes as before.

## What read clean?
- Quick edit: bundle price and stock refusals, untracked stock, stock per location, grouped amounts, too-large price and stock, name column width, SEO stale mark, price history (deduplicated), stock events and bundle refresh through `pg_marketplace_product_changed()`.
- Commerce access: catalog right on all three handlers, writes for roles 0-2, only basic users, Offline Payment written only while it is on, JSON body (booleans are real booleans).
- Group copy: bin filters, address suffix, attribute default option, variant set copy, copy into itself refused by the paste handler.

## What was left, and why?
- A quick edit sent with the same value in another spelling (12,50 for 12.50) still writes the timestamp and logs "was updated"; the screen skips an unchanged text, so the case is rare and harmless.
- Page links go to `edit_page.php` whatever the user's folder rights; the page screen refuses on its own.

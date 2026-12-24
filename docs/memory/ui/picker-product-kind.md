---
name: picker-product-kind
description: The picker's product kind (ES11), a catalog product by id without a tree, and the screens that search through it
module: picker_products
---

## What is the product kind?
- Row `product` of `pg_picker_kinds()` (`pg_picker_product_kind()`, `includes/fn/picker_products.php`): source `products`, stores the product id, no tree, no upload. The first record kind (`picker-overview.md`: "a later record kind brings its own search and list").
- Every request of the kind goes to `pg_picker_product_answer()`: `search` (the picker's LIKE term and folded match, see below; binned products left out by `pg_catalog_bin_live_sql('products')`), `list` (every product by name, paged), `tree` (no nodes, the count), `resolve` (`pg_picker_product_resolve_answer()`: missing, binned or ok).
- The search matches the ID / SKU (`name`) or the name the Product screen calls "Product Name" (`short_description`), `pg_picker_product_matches()`: "isik" finds "Işık", "pen" finds "Leather Pen Case"; and what the shared product search finds by a code (`data/product-code-spelling-search.md`), marked `by_code` in the query, after those.
- An item: id, value, text (name), type `product`, detail (short description, "Disabled" for a disabled product), thumb (the product picture's panel thumbnail). The field's line under the name is `detail` (`pg_picker_field_meta()` and `fieldMeta()` in `pg_picker.js`).

## Who may ask for it?
- Roles 0 to 2, and a role 3 user with the commerce right (`manage_ecommerce`), as `validate_ecommerce_access()`. The kind's `commerce` field makes `pg_picker_role_rights()` ask that right instead of folder edit rights (`picker.php`, `picker_frame.php`).

## How is the field drawn for it?
- `pg_picker_field('product', …, array('browse' => false))`: no Browse button and no Browse row (`data-pg-picker-browse="off"`); the dialog does not list products. The result count says "{n} results", not "in every folder" (`record_kinds` in the picker's config). A stored id gone reads "Product not found"; a binned one has the red note.

## Which screens search through it?
- Create and Edit Product Group, "Products to Include": the search asks `picker.php?kind=product&request=search` (100 at most) and then `get_unselected_products` with `ids` for the rows the table lacks; the action no longer takes a text (`pg_product_group_form_ids_sql()`). Before, it had its own name `LIKE` (`q`), which missed "Işık" for "isik".
- The card's in-browser filter keeps the rows the server found and folds the same way (case, the Turkish i, accents): before, it hid the "Işık" row the search had brought.
- Edit Featured & New Items: the "Feature a product" field above the search. A pick (or ×) sends the GET form `#pg_fn_product_form` with `product`; the screen then lists that product's rows in each of its groups with the groups above (`pg_featured_new_product_rows()`); the save and the pager keep `product` in the address (`pg_featured_new_product_query()`). The field's value never goes to the save form; the field is at most 32rem wide (`.pg-fn-product`).
- The short link and campaign profile forms: `picker-long-selects.md`.
- A product that is only a select group's choice has no row in "Feature a product"; the empty state names that group (`commerce/featured-new-items-hunt.md`).

## What pins it?
- `tests/picker_product_test.php` (kind, rights, item, field, both screens and their posted names), `tests/picker_js_test.php` (`fieldMeta` detail, `resultsKey` for a record kind), `tests/product_group_pick_test.php`, `tests/featured_new_items_test.php`.

## What was not verified (#15234)?
- No before and after pictures: both screens were checked on the new code only; the old search's miss ("isik" not finding "Işık Lamba") was read from the old code.
- Left: the picker field's Browse button is still `btn btn-outline theme-secondary` (shared by every picker field); the product field has no Browse.

Related: docs/memory/ui/picker-overview.md, docs/memory/ui/product-group-ease-round.md, docs/memory/ui/featured-new-items-ease-round.md

---
name: product-code-unique
description: Product screen and Catalog Manager rename refuse a product code (products.name) another product holds, with a live field check; variant sets, Recycle Bin, what still renames; typed barcodes
---

## What does the product screen do with a code another product has?
- `pg_pb_validate_product_post()` (`product_builder.php`, run by `add_product.php` and `edit_product.php` before anything is written) refuses it with `output_error()` and "Go back", which keeps what was typed. The text names the holder by its short description, else `#id` (`pg_product_name_taken_text()`).
- The codes checked are the ones the post writes (`pg_pb_posted_product_names()`):
  - on edit, the product's own code, and only when it differs from the stored one, so a catalogue that already holds a duplicate still saves;
  - on create, the typed code or a single matrix row's own code;
  - for a variant set, every row's code. The typed code is then only the rows' prefix and is not checked. Two rows of one code are refused too (`pg_product_names_repeated()`, case aside).
- `pg_product_name_holder($name, $except_id)` (`includes/fn/ecommerce.php`) compares by the column's collation, like the API's `api_products_name_or_fail()`: a case difference is the same code. A product in the Recycle Bin still holds its code, and the text says so. Another product's barcode holds it too (barcode-product-code-overlap.md).

## And the Catalog Manager's rename?
- `pg_explorer_handle_catalog_rename()` (`includes/explorer/handle_catalog.php`, F2, the row menu and bulk rename) asks `pg_product_name_holder($name, $item_id)` when the code changes and refuses with `pg_product_name_taken_text()`; the name stays. Bulk rename shows the refusals beside the renamed count (#4442, PR #4515).

## And a card of the Workspace or an assistant? (#22605)
- `ws_change_check()` asks `ws_pf_code_refusal()` (`product_reach_fields.php`) when a product's code changes or one is made, at the proposal and at Apply, single and bulk: another product's code or barcode is refused. A code over 100 characters is refused, not cut. Before, an update wrote any code.

## What does the field do while typing?
- `assets/js/product_name_check.js`, loaded after `product_builder.js` on the product screen, asks `api.php` `product_name_check` 400 ms after typing stops and on change.
- It writes the holder and an "Open it" link into the field's `.invalid-feedback`, and stops a save while the typed code is the one found taken.
- The edited product's id comes from the input's `data-pg-name-except`. The field is not checked when the code is unchanged or in variant set mode (the `.pg-pb-group-only` hint is visible).
- `product_name_check` is exempt from the general gate: role 0–2 or `manage_ecommerce` with the token, as the barcode actions are (`core/panel-action-table.md`).

## Why?
- Before this, create renamed a taken code to `CODE[1]` without telling anyone, and edit wrote any code. The owner asked that the code field never take a code another product has.
- An import, a marketplace match or an order line cannot tell two products of one code apart.

## What still renames?
- `pg_pb_create_product()` keeps `get_unique_name()` as the last guard for callers without this check: the designer's demo products, and the Workspace and the API, which refuse first anyway. Product group names (`pg_pb_create_group()`) are still made unique by renaming.

## And a typed barcode on Create Product?
- `pg_pb_validate_product_post()` also checks the barcodes the create will apply when barcodes are on (`pg_pb_posted_barcodes()`: the Barcode field for a single product, each row's code for a variant set; blank means generate). `pg_pb_barcodes_problem()` refuses a code that fails `pg_barcode_matches_format()`, one two rows share (case aside) or one `product_barcodes` holds, with `output_error()` and "Go back".
- Why: `pg_assign_product_barcode()` returns '' for such a code after the product row exists, and the product was created without a barcode while the notice said it was created.

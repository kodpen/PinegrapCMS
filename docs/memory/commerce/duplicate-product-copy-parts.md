---
name: duplicate-product-copy-parts
description: What pg_product_copy_parts() adds to a product copy after its row and fields: a running pre-order, the order form fields' upload folder, file rule, pattern and translation switch
module: product_copy_parts
---

## What does it write?
- `pg_product_copy_parts($product_id, $new_product_id)` (`includes/fn/product_copy_parts.php`) runs after `duplicate_product()` in Duplicate and Duplicate Product Group, and inside `duplicate_products()` in the bulk screen, before the copy is announced. A new screen that copies a product calls it too.
- `preorder` and `preorder_date` while the original's pre-order runs (`pg_preorder_active_date()`), with its limit (`preorder_limit`).
- For each copied order form field, the settings the copies' column lists leave out: `upload_folder_id`, `rules`, `validation_regex`, `validation_message`, `translate_values` (`pg_product_copy_field_columns()`). A later column goes there.

## Why is the copy's barcode empty? (architect, 2026-12-23)
- A GTIN names one trade item and the copy is another one, so `gtin` is emptied in all three ways of copying; `product_barcodes` rows are not copied either. The notice after copying says so when an original had one (`pg_product_copy_barcode_notice()`). Before, two products shared one barcode.

## How is a field matched to its copy?
- By name, type, label and sort order; two alike in id order (`pg_product_copy_field_changes()`, pure). Only what differs is written.

## What was wrong before #18490?
- A copy of a pre-order product kept the back order switch and lost the date: it sold goods that had not arrived and did not say when they ship.
- A File Upload field of the copy lost its folder and its allowed file types and size.

## Tests?
- `tests/product_copy_parts_test.php`. No database here: the copy itself was not run.

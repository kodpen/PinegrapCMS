---
name: product-import-keywords-form-values
description: Import Products, Update Existing Products on: tag cloud keywords come back when the file puts a product on sale again; an sfc_ or sfu_ column writes only its own submit form value (#18824, #18825)
module: sheet_import
---

## When does an update give a product its tag cloud keywords back?
- When the row turns `enabled` from 0 to 1: `pg_pb_sync_tag_cloud_keywords()` runs with the keywords the product has after the row, so a `keywords` cell in the same row wins. As on the product screen, only a product that is in a cloud (`tag_cloud_keywords_xref`) gets them.
- A product that stays on sale, a new product and a row without an `enabled` value write nothing here. When the row takes the product off sale: `product-import-row-refusals.md`.
- Before (#18824), the cloud stayed without the keywords until the product was saved on its own screen.

## Which submit form values does an update write?
- Only the fields whose `sfc_` (create) or `sfu_` (update) cell holds a value: the stored value of that field and action is replaced. A field without a column, an empty cell and a cell the workbook cut keep the stored value, the rule of every other column.
- So a file cannot empty a submit form value; the product screen does.
- Before (#18825), one such column deleted every submit form value of the product and wrote back only its own.

## What happens when the row gives the product another custom form?
- The values of fields that are not on the product's custom form go, when the file has an `sfc_` or `sfu_` column. Order completion reads a product's values without asking which form the field is on, so a value left from the old form would be written into a submitted form of the new one.

## Where is it?
- `pg_products_import_submit_form_write()` in `import_products_f.php`, called for an updated and a new product. Tests: `tests/import_products_keywords_form_values_test.php`.

Related: docs/memory/commerce/product-file-every-week-hunt.md, docs/memory/commerce/product-import-row-refusals.md

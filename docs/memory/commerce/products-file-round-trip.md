---
name: products-file-round-trip
description: Products file round trip: fixed headings win over custom field labels (#13964); a workbook cell over 32,767 characters is cut with a mark the import refuses (#13965)
---

## Which name wins, a fixed heading or a custom field's label?
- The fixed heading. `convert_column_name()` (`import_products.php`) asks `pg_products_import_fixed_column()` (`includes/fn/ecommerce.php`) first: every fixed heading read with `pg_import_heading()`, plus `custom_field_1` to `custom_field_4`, which always mean the custom fields. A custom field's label is matched (case-insensitive) only when the heading is no fixed one.
- The export (`pg_products_export_custom_heading()`, `export_products_f.php`) writes a custom field whose label reads as a fixed heading ("Brand", " notes ", "Weight", "custom_field_2") under `custom_field_<n>`; every other label stays the heading, as in older files. A label like "Length (cm)" reads as a fixed heading too (`products-sheet-units.md`).
- The product settings refuse no label: a site with such a label keeps saving its settings.
- Symptom fixed (#13964, PR #14007): a custom field labelled "Brand" took both `Brand` and `brand` of an exported file; the later `brand` cell overwrote the custom value and the fixed column was never written. An old file holding both now fills the fixed column and leaves the custom field as stored.
- Architect (2026-12-06): fixed heading wins; export moves only a label that reads as a fixed heading; no refusal in the settings. Why: an exported file then comes back whole.

## Where is the fixed heading list?
- Only in `pg_products_import_fixed_column()`'s map (heading => column; nine differ, e.g. `required_product_id` => `required_product`). A new importer column is added there; `tests/export_import_columns_test.php` reads that map and checks the export writes each column.
- `compare_at_price`, `hs_code`, `origin_country`, `content_amount` and `content_unit` are in the map always; `convert_column_name()` returns false for them until their upgrade step has run.

## What happens to a cell longer than Excel holds?
- The Catalog Manager's `.xlsx` (`pg_products_export_sheet()`) passes each value through `pg_products_export_cell_cut()`: over 32,767 characters, counted as `pg_list_excel_text()` counts (bytes that are no UTF-8 replaced first, then letters), it is cut to 32,767 characters ending with `PG_PRODUCTS_FILE_CUT_MARK` (`[Pinegrap: cut at 32767 characters]`, a constant, never translated).
- The CSV is never cut.
- A value that itself starts with an apostrophe and a formula sign gets one apostrophe more in the `.xlsx`, as in the CSV: the import takes one off (#23527).
- Import Products empties every cell carrying the mark (`pg_products_import_cut_positions()`, name column excluded) before the row is written: that field is left as stored, empty on a new product. A submit form field (`sfc_`/`sfu_`) with the mark keeps its stored row (left out of the DELETE). The result's warning names each "row (name): heading" and points to the CSV.
- Symptom fixed (#13965, PR #14007): a full description over 32,767 characters made Excel repair the workbook.
- Architect (2026-12-06): cut with one fixed mark shared by export and import; the import never writes a marked value and names it; CSV whole. Why: nothing is shortened without a line saying so.

## Tests
- `tests/products_file_round_trip_test.php`.

Decision: docs/memory/workflow/decisions-made-product-178.md
Related: docs/memory/platform/list-excel-export-limits.md

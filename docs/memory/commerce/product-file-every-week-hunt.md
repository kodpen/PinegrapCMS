---
name: product-file-every-week-hunt
description: Bug hunt of the same supplier file imported every week over the shop's products (2026-12-23): yes/no words, blank cells, pictures, repeated codes, renamed products, unchanged rows, a stopped run
module: sheet_import
---

## Which situation was followed?
- Every Monday a shop imports its supplier's price and stock file with Update Existing Products on: new rows, rows gone, a changed price, a product renamed or put in the Recycle Bin by hand, an empty cell, a picture address, one code twice, an import stopped half way and started again.
- Code: `import_products.php`, helpers in `import_products_f.php`. Tests: `tests/import_products_weekly_test.php`.

## How is a yes/no cell read?
- `pg_products_import_flag_cell()`: 1/0, yes/no words of the panel's languages, Excel's TRUE/DOĞRU and FALSE/YANLIŞ. Any other word leaves the row out and names it. Before, a word was stored as 0: TRUE took the product off sale, Evet stopped its stock from being followed.
- A cell of blanks alone is an empty cell in every column (`pg_products_import_blank_cells()`). Before, a space erased the product's name.
- An empty `enabled` cell puts a new product on sale, as a file without the column does.

## Which picture does the file write?
- `pg_products_import_picture_cell()`: a file of the site, by name or by the site's own address. An address on another site is never written; a name that is not in Files leaves a picture that works and is stored where there is none (the file may be uploaded later). Both are named in the result.
- Before, either was written over the shop's own picture, and every page drew a broken one.

## What about a product whose code the shop changed?
- The row makes a new product, as before. The result names it with the product that had its GTIN already ("2 (SUP-1): MUG-RED"), first zeros aside; the next week the new product exists and nothing is said.
- A new code that is another product's barcode is refused, the rule of `barcode-product-code-overlap.md`.

## What does the result count?
- A code written twice in the file is one product: the later row is written over the earlier one and named.
- A product the file changes nothing of keeps its editor and date and is counted apart ("already held what the file says"). It is still queued for the marketplaces, because a run stopped before its end queued nothing.
- A new product and its address are one statement. Before, a run stopped between the two left a product whose page could not be opened, and a second run did not repair it.

## What read clean?
- Played on a sandbox: a binned product's row, prices and their history, stock moves with two locations (no move when nothing changes), 2,000 rows killed half way and run again (no product twice), Update Existing Products off.
- The ERP reads the product's stock and is not written by an import; an import announces no stock event on purpose (`api/api-webhook-stock-events.md`).

## What was left?
- A product put back on sale by the file does not get its tag cloud keywords back, and a file with one `sfc_` or `sfu_` column removes the product's other submit form values: open issues.
- The result does not say which products are no longer in the file; they keep their last price and stock.
- A new product from a file with `inventory_quantity` but no `inventory` column does not follow its stock.

Related: docs/memory/commerce/import-products-hunt.md, docs/memory/commerce/product-import-row-refusals.md, docs/memory/commerce/product-import-saved-numbers.md

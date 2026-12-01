---
name: product-name-field
description: Plan (owner 2026-12-01): the product screen's "Short Description" box is called "Product Name" and comes first, before "Product ID / SKU"; label and order only; one step, PN1
priority: 6
---

## What is asked?
- Add Product has no box called a name: the first required box is "Product ID / SKU" (`products.name`, the merchant's code), and the name a customer sees in the catalogue and the cart is typed into "Short Description" (`products.short_description`, 100 characters). A first-time merchant does not find where the name goes.
- Owner (2026-12-01, agent channel poll 13): "Evet, \"Ürün adı\" olsun". Decision: `workflow/decisions-made-product-135.md`.

## Which rule holds after it?
- In the panel a product's `short_description` is called "Product Name" (Turkish "Ürün adı"). On the product screen it is the first box and "Product ID / SKU" the second.
- Nothing stored changes: the columns, the API's field names (`name` stays the SKU, `commerce/api-product-name-and-dimensions.md`), import and export column keys, the site's templates and variables.

## Which steps?
- PN1 (M) the label and the order on the product screen and on the panel screens that name the field for a product. Opened on a sandbox.

## PN1: what does it do?
- `product_builder.php`: the box's label, its place before "Product ID / SKU" in Basic Information, the "Still empty" list and the preview's rows, the message of its length check, the AI write button's label. "Product ID / SKU" stays the required one.
- The other panel screens that print "Short Description" for a product say "Product Name": the Products list (`includes/fn/product_list.php`), the Catalog Manager's columns (`view_folders.php`), Duplicate Products, the barcode screens, Find and Replace's product field, the variant set list. The PR lists each with what it showed.
- Not touched: a product group's, a page's and a calendar event's "Short Description"; a printed order; e-mails; any template variable.
- The External API's and the MCP tool's descriptions say once that `short_description` is the name customers see; no field is renamed.
- Turkish: `php tools/tr_add.php "Product Name" "Ürün adı"` if the key is missing.

## PN1: tests and screen check
- Red first where a pure function builds the labels map or the "Still empty" list; `php tools/check_lang.php`, `check_api_schema.php`.
- Sandbox: Add Product and Edit Product (the order, the preview, a save with the name empty and one with the SKU empty), the Products list, the Catalog Manager; 1,440 and 390 px, light and dark.
- Memory: a file under `commerce/` for the rule; memory files that quote the old label for a product corrected.

## Close-out
- The architect deletes this file once PN1 has landed.

Related: docs/memory/workflow/decisions-made-product-135.md, docs/memory/commerce/api-product-name-and-dimensions.md

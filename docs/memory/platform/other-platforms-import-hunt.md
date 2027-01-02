---
name: other-platforms-import-hunt
description: Bug hunt of shops and sites brought in from Shopify, Squarespace, Webflow, Wix and WooCommerce (2027-01-02): what was fixed, what read clean, what was left
module: importers
---

## What was fixed (#24404)?
- A product with variants sent its old address to one variant without a choice of size or colour: it now opens its select group (`pg_import_redirect_product_set()`).
- A file saved by a spreadsheet program in Turkish or German writes TRUE/FALSE as DOĞRU/YANLIŞ or WAHR/FALSCH: products came in switched off, drafts came in published. Every yes/no cell of these readers goes through `pg_opt_in_answer($cell, true)`.
- A stock of `1,000` or `1.000` came in as 1: `pg_import_stock_count()` (`includes/fn/importers.php`).
- Webflow's `Product Taxable` false was not read.
- Shopify `Variant Grams` with a decimal comma lost its weight: `pg_import_shopify_weight()`; a lone dot stays a decimal point, as Shopify writes one.
- The apostrophe Shopify puts before a postcode or telephone number was kept in the contact.
- The reason a picture could not be fetched was English in every panel language: `pg_import_media_transport_text()`.

## What read clean?
- Every platform's plain file: counts, prices, compare-at prices, weights, Turkish and German letters; the same four product files and the customers re-saved with `;` and local words give the same rows.
- 9,000 products with 3,000 redirects (71 s, 9 steps): price and stock sums as in the file. The same file twice, a second month's file with one new product and an emptied stock column, a file cut in the middle, an empty one, UTF-16.
- A run of 4,500 products left after its first step and continued from another sign-in, its undo in two steps: nothing twice, nothing left.
- An imported variant bought to the receipt (tax, stock down by one), saved in the panel with its weight unchanged; a collection read into the blog form and opened at its name.

## What is not there to walk?
- No platform's order file is read (`import-product-kinds.md`), so no imported order can be refunded or stand in a report.

## What was not tried?
- The real export of a live shop (the files were made by each platform's documented columns); Imagick; a Squarespace site XML through a form in the browser.

Tests: `tests/import_platforms_hunt_test.php`.

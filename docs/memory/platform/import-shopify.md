---
name: import-shopify
description: Shopify products and customers CSV import (2026.11.0, #6236): rows grouped by handle, product items as WooCommerce, the contact writer, e-mail and SMS consent, tag groups, undo
module: importers
---

## Where is it?
- Reader `includes/import/shopify.php`, contact writer `includes/import/write_contact.php`; products go to `write_product.php` (`import-woocommerce.md`, #6206). Tests: `tests/import_shopify_test.php` on `tests/fixtures/import/shopify_products.csv` and `shopify_customers.csv`. Framework: `import-framework.md`.

## Which file is it?
- Both files detect as `shopify`; `pg_import_shopify_file_kind()` tells them apart by the header: `handle` → products, `email` with `first name` or `customer id` → customers. One upload is one file.

## How are products read?
- The rows of a handle stand together in the export; `_next()` reads them all and stops at the next handle (the cursor is the byte offset of that row). Key `shopify:product:<handle>`.
- Option1-3 names of the first row are the axes; every row with a price or SKU is a variant, a row with neither carries only a picture. One variant whose axis is `Title` ("Default Title") is a simple product.
- Variant price and compare-at price through `pg_products_import_price_cents()` (a compare-at price not above the price is dropped).
- Tracked stock (`Variant Inventory Tracker` set) below 0 is 0, 1.000 a thousand; `Variant Grams`, a decimal comma read too, stored in pounds (`pg_import_measure()`, `includes/fn/importers.php`), the unit `products.weight` holds, whatever `Variant Weight Unit` the shop shows; `Variant Image` is the variant's picture, `Image Src` rows the product's in `Image Position` order.
- A file without the `Variant Inventory Qty` column (a shop with more than one location) gives no count: the variant is untracked, not sold out (#13340), and the report says so.
- Body (HTML) → description, Tags → keywords, Type → one category, Published `true` (or its word in a panel language) with Status empty or active → enabled. A SKU-less variant takes `<handle>-<n>`.
- Tax, gift cards, shipping, brand, barcode, search texts and the renamed columns: `import-product-kinds.md`.

## How are customers written?
- Key `shopify:customer:<id>` (the leading apostrophe dropped), else by address, else by line. The default address is the business address (the older `Address1`… columns are read too), `Phone` (the person's own, not `Default Address Phone`) the mobile, `Note` the description.
- An address a contact holds already is skipped and named; nothing is overwritten but a no to marketing e-mail or SMS (`import-skipped-rows.md`). Values are cut to the `contacts` column lengths (`SHOW COLUMNS`, as `import_contacts.php`).
- `opt_in` is "Accepts Email Marketing" (or the older "Accepts Marketing"); a consent log line records it granted or refused, source `import`, no IP. A file with neither column asked nobody: `opt_in` is null, the contact starts not subscribed with the mark `opt_in_unasked` and no line is written (#19902; before, a plain 0 and a `refused` line).
- "Accepts SMS Marketing" is the SMS answer: `import-sms-consent.md`. "Tax Exempt" makes nobody exempt, the report names them: `import-tax-exempt.md`.
- Each tag is a contact group found by name or made (not removed by undo); the joins are announced once a group at the end of each run slice (`core/contact-import-group-joins.md`).
- Undo deletes the contact, its group links and `opt_in` rows as the contact list does, unless it is in use (`pg_import_contact_in_use()`: a user account, an order, a form or another holder of `pg_contact_holders()` points at it, or a contact was merged into it): then it is Kept in the report. Mailings, visits, scores and flow runs, which the software writes by itself, do not count.

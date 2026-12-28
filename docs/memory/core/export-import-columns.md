---
name: export-import-columns
description: Contacts and Products exports write every column their importer reads, and Import Products reads every heading its export writes (tests/export_import_columns_test.php); new columns at the end
---

## Does an export write every column its importer reads?
- Yes for contacts and products. `tests/export_import_columns_test.php` reads the `convert_column_name()` returns of `import_contacts.php` and `import_products.php` and requires each one in the `view_contacts.php` export (header, SELECT and row) and in `pg_products_export_columns()` (`export_products_f.php`, shared by Products > Export CSV/XLSX and the File Manager export).
- Before 2026.11.0 contacts left out `salutation` and `suffix`, products `minimum_quantity` and `maximum_quantity`. A record exported and imported as new (another site, or after Delete All; Import Contacts always creates) came back with them blank: a product with Min. 6 / Max. 12 got 0 / 0 and the cart took 1.

## Does Import Products read every heading the export writes?
- Yes. The same test reads the `'heading'` literals of `pg_products_export_columns()` and requires each as a key of `pg_products_import_fixed_column()` (`includes/fn/ecommerce.php`), or on `export_import_columns_products_ignored_headings()`, a list kept empty; a heading put there needs its reason beside it.
- `mpn` was written but not read until #16456: every re-import warned "These columns were not recognised and were left out: mpn" and the manufacturer part number was never stored. It is now read like `gtin` and `brand`; a value past `varchar(50)` is cut to 50 by the non-strict session, as the Edit Product field (`maxlength="50"`) cuts it.

## What does the contact export write for the opt-in status?
- 1 or 0, and an empty cell for a contact nobody asked (`opt_in_unasked`): a 0 is a clear no to the importer and opts out every contact of the address (`contact-import-opt-in.md`).

## Where does a new column go?
- At the end: contacts after the affiliate columns, products after the last one there. No older column moves; the importers read headings, not positions (`csv-exports.md`).
- A column the importer reads only where the table has it (`compare_at_price`, `hs_code`, `origin_country`, `content_amount`, `content_unit`) is exported on the same `*_ready()` condition.

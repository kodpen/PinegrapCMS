---
name: import-woocommerce-headings
description: WooCommerce products export in another language (#20296): the columns are told by the exporter's order and their cells, no word list; when it is refused and what the person reads; the decimal comma
module: importers
---

## What does the exporter translate?
- Read in WooCommerce's source (2026-12-25, `includes/export/class-wc-product-csv-exporter.php`, 3.1 to 11.x): every heading goes through `__()` in the language of the WordPress user, `ID`, `SKU`, `Attribute %d name`, `Meta: %s` and the units too. No heading is the same in all languages.
- Never translated: the Type words, Published (`1`, `0`, `-1`, `2`), the 0/1 flags, `visible`, `taxable`, `backorder`, `parent`, `id:11`.
- The order is fixed: the 39 columns of 3.5, GTIN after SKU (between 9.2 and 9.6 on), MPN after it (newest), more after Position (cost, customs, Brands), then numbered attributes and downloads as products bring them. The person can leave columns out.

## How is such a file read?
- `pg_import_woocommerce_header()` gives the English headings, so the rest of the reader knows one language. A file with every English heading is not looked at; an English one with columns left out keeps its own headings.
- `pg_import_woocommerce_layout()` puts the exporter's order on the file and checks every row (`pg_import_woocommerce_columns()`): a column left out or added between two others breaks a pattern. One doubtful cell refuses the file.
- `pg_import_woocommerce_numbered()`: an attribute is four columns side by side with its number, name and global filled in the same rows.
- The only heading text read: the codes GTIN/EAN/ISBN, MPN, the unit in brackets, the numbers. A unit in other letters ("кг") is asked (`import-measures.md`).

## Why no list of headings by language?
- WooCommerce has over 50 translations and their wording changes; a list would be a second copy to keep, and a language nobody listed would still fail. A new exporter version with a column between two old ones is refused, not misread: add it to `pg_import_woocommerce_columns()`.

## What does the person read when it is refused?
- `pg_import_detect_file()` (called by `import.php`; `pg_import_detect_kind()` is its first step): a file with a column of WooCommerce's Type words is named as such an export, with the first column in doubt and what to do (WordPress profile Language to English (United States), export all columns). Without a Type column the general refusal stands.

## How are the prices written?
- With the shop's decimal mark, all the decimals typed and no thousands separator (`wc_format_localized_price()`); stock, weight and sizes with a point. A comma alone is therefore the decimal mark in `pg_import_woocommerce_money()`, in an English file too: "8,4034" was read as 84,034.00 and "12,500" as 12,500.00.

## Do the other kinds translate their headings?
- Not found (2026-12-25): Shopify's Spanish help lists the customers' headings in English; for Squarespace, Webflow and Wix no page says it.

Tests: `tests/import_woocommerce_language_test.php`.

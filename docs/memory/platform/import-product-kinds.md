---
name: import-product-kinds
description: What a shop import keeps of tax, tax class, gift cards, shipping, back order, brand, barcode and search texts, by platform; Shopify's renamed columns; what the report names, what no column carries
module: importers
---

## Which cells say whether a product is taxed or shipped?
- Shopify: `Charge tax` (before `Variant Taxable`) and `Requires shipping`, on each variant's row; an empty cell is a yes.
- WooCommerce: `Tax status` `none` and `shipping` (the delivery alone is taxed) are untaxed goods, empty is taxable. `virtual` in the `Type` cell is not shipped; `downloadable` alone is, as WooCommerce ships it.
- Squarespace and Webflow: a service is not shipped; Webflow's `Requires Shipping` is read. Wix and Squarespace document no tax or gift card column; Webflow's help page could not be read (403, 2026-12-24).
- A file without the column takes what a new product starts with (`includes/fn/new_product_defaults.php`). A variation's own answer stands before the set's (`pg_catalog_variant_set_product()`).
- Symptom before 2026-12-24: untaxed goods came in taxed, a gift card as an ordinary taxed product, a download asked for an address. Products imported before are not changed: undo the import and run it again.

## How is a gift card told?
- Shopify: `Gift card` true, or the fulfilment service `gift_card`. Each amount is a variant and gives a card of its price.
- WooCommerce: the column `Meta: _gift_card` = `yes` of its Gift Cards extension, there only when "export custom meta" was ticked. Unconfirmed: no help page names that key. Other plugins write a product type of their own, skipped by name in the report.
- It is untaxed and not shipped unless the file says otherwise in words. With Gift Cards off in Site Settings the report says so.
- Codes already sold are in neither file.

## What happens to a tax class?
- `reduced-rate` and `zero-rate` become the Rate Class while that field is drawn (`commerce/product-tax-class.md`). Any other class, Shopify's `Tax code`, and all of them without that field are named in the report: check Tax Rate (%).

## What else is kept?
- "Sold individually?" is Max. Quantity 1, counted for one order, on the product and each variation.
- Back order (`Continue selling when out of stock`, `Backorders allowed?`), brand (`Vendor`, `Brands`), barcode (the first of Shopify's several, Squarespace's `GTIN`; a valid EAN or UPC is the product's GTIN too, which the feeds and structured data read, also on a site that uses barcodes), search title and description (Shopify's SEO columns; Yoast's or Rank Math's meta without `%placeholders%`).
- WooCommerce writes a line break as `\n` and an apostrophe before `= + - @`: both are read back.

## Which names do Shopify's columns have?
- Renamed (read on its help page and template, 2026-12-24): `Handle` is `URL handle`, `Body (HTML)` `Description`, `Variant Price` `Price` and so on. `pg_import_shopify_columns()` turns them into the old names, which the reader uses. Before, such a file was refused.

## What does the report name as left out?
- No stock count (a shop with several locations), one stock shared by all variations, files to download, a product hidden from the old catalog.
- The customers marked Tax Exempt, by name: `import-tax-exempt.md`.

## What is still left out unsaid?
- Shopify: cost, picture texts, metafields, Google columns, market prices. WooCommerce: shipping class, upsells, cross-sells, purchase note, MPN. No order file of either is read.

Tests: `tests/import_shopify_test.php`, `tests/import_woocommerce_test.php`.

Related: docs/memory/platform/import-shopify.md, docs/memory/platform/import-woocommerce.md, docs/memory/commerce/new-product-defaults.md

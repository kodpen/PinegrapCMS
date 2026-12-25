---
name: import-woocommerce-headings
description: WooCommerce's products export in another language: every heading is translated, the Type words, the flags and the order of the columns are not; how prices are written
module: importers
---

## What does the exporter translate?
- Read in WooCommerce's source (2026-12-25, `includes/export/class-wc-product-csv-exporter.php`): every heading goes through `__()` in the language of the WordPress user, `ID`, `SKU`, `Attribute %d name` and `Meta: %s` too. No heading is safe to look for in all languages.
- Never translated: the Type words (`simple`, `variable`, `variation`, `grouped`, `external`, with `downloadable` and `virtual`), Published (`1`, `0`, `-1`, `2`), `In stock?` (`1`, `0`, `backorder`), Stock `parent`, a parent as `id:11`.
- The person can leave columns out on the export screen; those left stay in the exporter's order. The numbered attribute and download columns follow, then `Meta:`.

## How are numbers written?
- Regular and sale price with the shop's decimal separator and no thousands separator (`wc_format_localized_price()`); stock, weight and sizes always with a point; sale days as Y-m-d.

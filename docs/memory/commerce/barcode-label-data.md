---
name: barcode-label-data
description: What a product's barcode label prints beside the code (picture, price, attributes), the same from Edit Product's Barcode card and the products list's Print Barcode; the Label Designer's size names
---

## What does a label print beside the barcode?
- `pg_product_label_data()` (`includes/fn/product_label.php`) answers it for both screens, Edit Product's Barcode card and the products list's Print Barcode. A new field goes there, never into one screen's own array.

## What does "Product Image" print for a product without a picture?
- Nothing: no broken picture, no empty frame, and never another product's picture. A main picture whose file was deleted counts as none (`pg_product_picture_shown()`).

## How is the price written on a label?
- As the panel writes the shop's own prices: the shop's currency with its sign, its decimals and the site's separators.

Related: docs/memory/commerce/product-picture-deleted.md, docs/memory/commerce/barcode-label-print-escaping.md, docs/memory/ui/panel-money-base-currency.md

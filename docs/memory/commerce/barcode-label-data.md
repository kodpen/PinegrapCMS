---
name: barcode-label-data
description: What a barcode label prints beside the code (picture, price, attributes), the same from Edit Product and the products list; the Label Designer's size names
module: product_label
---

## What does a label print beside the barcode?
- `pg_product_label_data()` (`includes/fn/product_label.php`) answers it for both screens, Edit Product's Barcode card and the products list's Print Barcode. A new field goes there, never into one screen's own array. It reads the stored product, for many products at once.

## What does "Product Image" print for a product without a picture?
- Nothing: no broken picture, no empty frame, and never another product's picture. A main picture whose file was deleted counts as none (`pg_product_picture_shown()`). The template never keeps a product's picture: one saved with it is not read.

## How is the price written on a label?
- As the panel writes the shop's own prices: the shop's currency with its sign, its decimals and the site's separators (`pg_product_label_price()`), never a visitor's currency.

## Which attributes does a label print?
- The product's options in their order, without the attributes a product can have several of (`docs/memory/commerce/product-attribute-several.md`) and without a "No Thanks" option, which before #22560 was printed as if it were a color or a size.

## How does the Label Designer name an element's place and size?
- "Left (mm)", "Top (mm)", "Width (mm)", "Height (mm)", never one letter: "Y" stood twice in Turkish, for the place from the top and for Yükseklik. The words are also in the `pgLang()` list of `includes/fn/output.php`.

Related: docs/memory/commerce/unit-price-shelf-label.md, docs/memory/commerce/product-picture-deleted.md, docs/memory/commerce/barcode-label-print-escaping.md, docs/memory/ui/panel-money-base-currency.md

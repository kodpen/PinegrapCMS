---
name: unit-price-shelf-label
description: The price per kilo, litre, metre or piece and the content on a printed shelf label: the Label Designer's Unit Price and Content fields, the line the shipped label draws by itself (#23392)
module: product_label
---

## Where does a label's price per kilo or litre come from?
- From `pg_product_label_data()`, which asks `includes/fn/unit_price.php`, as the product page does. No label works it out itself.

## What does a product without a content print?
- Nothing: no line, no lone "/".

Related: docs/memory/commerce/barcode-label-data.md, docs/memory/commerce/product-content-unit-price.md

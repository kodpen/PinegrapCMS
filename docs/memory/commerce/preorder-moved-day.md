---
name: preorder-moved-day
description: A pre-order whose day was moved after the sale: when the line takes the moved day, and which day the Shipping Report, its order lists and the API read for an address that still waits
module: preorder
---

## Which day does a line name once its goods are in?
- The day its product had when the line stopped waiting, not the one it was sold with (#24264).

## Which day do the Shipping Report and the API read for an address that waits?
- Its product's day of now; the dates kept on the order are not written anew (#24265).

Related: docs/memory/commerce/preorder-ship-dates.md, docs/memory/commerce/product-preorder.md, docs/memory/commerce/shipping-report.md

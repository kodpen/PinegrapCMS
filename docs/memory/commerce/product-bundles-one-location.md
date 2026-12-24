---
name: product-bundles-one-location
description: A bundle's stock is the most that any one stock location open to sale can give (issue #19842): the one function, what refreshes it, pickup, parts lying apart on the Bundle card
module: bundles
---

## What is a bundle's stock on a site with stock locations?
- The most sets that any ONE location that is on and open to sale can give, never the parts' totals added over locations: an order is never put together from two locations, so the cart took out a set the page sold.
- It stays the cached `products.inventory_quantity` of the bundle, so page, cart, feeds, marketplaces and API read one figure. A site without locations counts from the parts' totals, as before.

Related: [[product-bundles]], [[product-bundles-refresh]], [[stock-locations-decisions]].

---
name: supplier-feed-stock-location
description: A supplier feed's stock is the stock at the default location: compared with it and written there, the other stock locations never touched; what closed and reopened mean when they hold goods
module: supplier_feed_sync
---

## Which stock does a supplier feed's figure stand for?
- Architect (2027-01-01, #24294): the stock at the default location. It is compared with that and written there; the other stock locations are never touched. On a site with one location, or none, nothing differs: that figure is the product's total. A feed that names its own location would need a new setting.
- Before, the figure was compared with the total and written to the default location alone: with 5 at Main and 3 at Store a feed's 8 changed nothing, after one sale at Store the same 8 made Main 8 (total 10), and every later pull counted the product as changed or closed with nothing written.

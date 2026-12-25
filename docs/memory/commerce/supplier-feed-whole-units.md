---
name: supplier-feed-whole-units
description: A supplier feed's selling price in a shop whose currency has no decimals (JPY, KRW, CLP): whole, rounded once, never under the floor; the buy price keeps its fraction
module: supplier_feed, supplier_feed_choice, supplier_feed_screen
---

## What does a feed's price come to in a yen shop?
- A whole amount: 1,999 yen with a margin of 10% sells at 2,199, not 2,198.90.

Related: docs/memory/commerce/supplier-feed-price-rule.md, docs/memory/commerce/own-currency-whole-units.md

---
name: reference-price-before-first-price
description: Reference price: history rows of price 0 from before a product's first price above 0 are no price it was offered at and leave the lowest of the last 30 days alone
module: price_history
---

## Does a 0 from before the first price count in the lowest price?
- No: a bundle priced by its parts is saved with 0 first, and that row is no price it was offered at. A 0 after a real price counts as any other row.

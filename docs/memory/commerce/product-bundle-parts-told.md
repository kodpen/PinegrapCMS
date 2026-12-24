---
name: product-bundle-parts-told
description: What a bundle does with a part that gives something when sold, a part on pre-order and a part with a price of its own in a market or an account, and where the buyer reads the contents
module: bundles, preorder
---

## Which products cannot be a part because of what they give?
- A product that gives something when it is sold (private access, membership days, tickets, an e-mailed page, a submitted form …): `pg_order_complete_lines()` reads the bundle's own switches only, so the part's gift would be paid for and never delivered.

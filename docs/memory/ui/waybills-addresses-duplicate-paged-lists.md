---
name: waybills-addresses-duplicate-paged-lists
description: Delivery Notes, All Verified Shipping Addresses and Duplicate Products are read by the server 100 rows at a time: sources, search, sorts, how the products chosen to copy are kept
---

## Why are these three lists not printed whole?
- With 20,000 to 30,000 rows the page grew to 30 to 43 MB and took a minute to open or never did (issues #21386, #21387, #21388). They are server lists of the list table driver, as Gift Cards and Products are.

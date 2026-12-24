---
name: api-item-ids-whole
description: An id inside a batch item of the site API is read whole or refused, never by the digits at its front ("500-BLK" is not product 500): the shared helper, both product batches, what else was looked at
---

## How is the product of a batch item read?
- `POST /products/prices` and `POST /products/inventory` read an item with the same helper, so `id`, `sku` and `barcode` mean the same in both. An `id` that is no whole number is `invalid` and nothing is written; before, the price batch cast it and `"500-BLK"` or `501.9` wrote the price of product 500 or 501 and answered `ok` (#19203).

Related: docs/memory/api/api-developer-first-week-hunt.md, docs/memory/api/api-unread-list-fields.md

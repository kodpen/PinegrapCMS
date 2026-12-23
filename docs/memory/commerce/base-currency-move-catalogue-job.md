---
name: base-currency-move-catalogue-job
description: How the base currency move's catalogue part (BC5a) tells an amount of the old base from one saved meanwhile: a copy of the amounts taken when the move is opened, compared value by value
---

## How does the job know that an amount is still in the old base?
- When the move is opened, before the new base is written, the catalogue's amounts are copied into `config_text` rows. An amount is converted only while it is what the copy says; another one was saved since and is in the new base. A row that is not in the copy was made since.
- Value by value, not row by row: a form posts every amount of its row back, so a saved row's date says nothing of the amounts nobody touched.
- `products.timestamp` and the like are no sign for the same reason: a change of a name moves them too.

## What can it not tell?
- An amount typed anew as the same number (24.00 dollars saved as 24.00 euros while the job runs) reads as untouched and is converted.

Related: docs/memory/commerce/base-currency-move-catalogue.md, docs/memory/commerce/base-currency-move-parts.md, docs/memory/commerce/base-currency-move-job.md

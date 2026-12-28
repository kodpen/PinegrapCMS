---
name: counter-sale-preorder
description: Create Order and POST /orders refuse a product whose pre-order day is still to come (2026.11.0): why, who asks, what stays sold, what is still open in #23006
module: preorder
---

## May a pre-order be sold at the counter?
- Not while its day is still to come: the line is refused with a sentence that names the day and says the product can be ordered on the site. Architect (2026-12-28), for 2026.11.0; the lasting behaviour is still open in #23006.
- Before, the till sold it as goods handed over: the sale completed and nothing said that the product was not here yet.

## Who decides, and who asks?
- `pg_preorder_counter_refusal($product_id)` alone. `local_sale_product_refusal()` asks it, so every road does: the search, a scanned or typed code, the pasted list, a required product, the check as the sale completes, `POST /orders` and what is built on it.
- `local_sale_set_qty()` asks it when a line is raised; a line a cart held before is still lowered and removed.

## What is still sold?
- A product whose day has come, one without a pre-order date, and a pre-order with stock in hand on the site: none is a running pre-order (`pg_preorder_active_date()`).
- A bundle takes the latest day still to come among its products, so one with a pre-order inside is refused.

Tests: `tests/counter_sale_preorder_test.php`. Related: docs/memory/commerce/product-preorder.md, docs/memory/commerce/counter-sale-overview.md

---
name: decisions-made-schema-112
description: Decisions made, schema part 112 (2026-12-25, poll 504), owner: an order line keeps the product's name as the buyer saw it, on new orders only
---

## Where are the rules and the other parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-schema-111.md`.

## Does an order line keep the product's name? (owner, 2026-12-25, poll 504)
- Yes, on new orders only ("Evet, yalnız yeni siparişler"). `order_items.product_title VARCHAR(255) NOT NULL DEFAULT ''`, in the open version's migration and `baseline.sql`.
- Reason: a renamed product (a new vintage, a new model) changed what an old order says was sold.
- A line written before the update stays empty and shows the product's name of today. No data step and no background fill.
- Who writes and reads it: `commerce/order-line-product-title.md`.

Related: docs/memory/workflow/decisions-made-schema-111.md, docs/memory/commerce/order-line-product-title.md

---
name: decisions-made-product-300
description: Decisions made, product part 300 (2026-12-23, architect): what an order's receipt tells the buyer while access it sold still waits
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-299.md`.

## What does the receipt tell the buyer while access the order sold still waits? (architect, 2026-12-23)
- While `pg_order_access_waiting()` names something that waits, the receipt page, its plain text and its e-mail never say that it can be downloaded now or that the account was upgraded. They say one sentence: "What you bought is not open yet. The shop has been told; write to them with your order number if it takes long."
- The sentence is the same whatever the reason and never names an account; the reason stays on the order screen staff see (`commerce/order-access-account.md`). The three places read one pure function.
- A cancelled order's receipt says it was cancelled, not that something can be downloaded.
- The owner's decisions on which account an order joins are unchanged (`decisions-made-product-232.md`, `decisions-made-product-283.md`).

Related: docs/memory/commerce/order-access-account.md

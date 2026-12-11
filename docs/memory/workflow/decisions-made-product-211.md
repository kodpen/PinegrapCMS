---
name: decisions-made-product-211
description: Decisions made, product part 211 (2026-12-11): the Product screen's cards are reordered and renamed by the ease round ER1; no right for orders alone is added
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-210.md`.

## May the ease round change the Product screen? (owner, 2026-12-11, agent channel poll 103, message 1650)
- How it came up: step ER1 of the plan `panel-ease-rounds` reordered and renamed the cards of `product_builder.php`, one of the owner's kept screens (`ui/look-kept-screens.md`): a change in its own file lands only after he has seen its picture. The architect had missed that when it wrote the plan; the coordinator turned the PR (#15022) back to draft.
- Shown: a picture of the cards today beside the cards after the step (agent channel message 1649). No field is removed and nothing saved changes; a test pins the 119 posted names.
- Owner (2026-12-11): "Evet, insin". Name and price first, the descriptions and the stock in cards of their own, shipping after the variants, "Feeds and barcode" for "RSS Feed", "After the sale" for "Advanced Settings".
- Not chosen: "Yalnız adlar değişsin" (only the misleading names change), "Hayır, olduğu gibi kalsın".
- The yes covers this step's change. A later change in the screen's own file is shown to him again.

## Is there a right for orders alone? (owner, 2026-12-11, agent channel poll 104, message 1651)
- How it came up: the ease round of the user screens (ER4, #15032) had the job "add a colleague who may see orders and nothing else" and found no such right: `manage_ecommerce` opens products, shipping and tax with the orders; the narrowest is "Packing only" (`commerce/pick-pack-tables.md`).
- Owner (2026-12-11): "Şimdilik kalsın". No new right and no new user column; the rights summary line the round added says what Commerce opens.
- Not chosen: "Evet, \"Siparişler\" yetkisi olsun" (a narrow right with its own column and a gate on every order screen).

Related: docs/memory/ui/panel-ease-round-rules.md, docs/memory/ui/look-kept-screens.md, docs/memory/core/permission-columns.md

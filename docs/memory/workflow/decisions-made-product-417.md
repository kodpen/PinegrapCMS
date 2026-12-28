---
name: decisions-made-product-417
description: Decisions made, product part 417 (2026-12-28): the ERP's "Make" entry starts now and is in 2026.11.0 if it lands in time; no further cost, shares by weight or quantity, what it refuses
---

## Where are the rules and the other parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-416.md`.

## Which version does the "Make" entry go into? (owner, 2026-12-28, agent channel poll 617, message 11561, #20547)
- Asked because the work came out larger than poll 614 had named: about 4,000 lines in five steps, three new kinds in the stock ledger, and the helpers of the average cost that every purchase invoice runs change, four days before the launch with no person free to try it.
- He chose "Şimdi başlasın, yetişirse bu sürüme". Not chosen: "Sonraki sürüme, kesimden hemen sonra", the architect's recommendation.
- So the steps land one after the other as they are ready. If the screens miss the cut, the tables and the kinds stand empty in 2026.11.0 and the rest follows in the next version.

## What did the architect settle for it? (architect, 2026-12-28)
- No further cost in the first version: the owner approved "what went in leaves at its average cost, what came out enters with that sum shared". Labour and energy stay expenses; packaging that is a product goes in as what went in. Profit and loss gets no row.
- Shares: by weight when every made product has one, else by quantity; "Share by" under Advanced, no typed shares.
- Too little stock and parts of a unit are refused for products that track stock: a make would create value from goods the stock does not hold, and counts are whole.
- A saved make is never edited: undo with a reason, then a new entry. Base currency only.
- Each step leaves the product working if the next one misses the cut, and for a shop without a make every cost helper answers as before.

Related: docs/memory/plans/erp-make-entry.md, docs/memory/erp/erp-stock-moves-and-cost.md

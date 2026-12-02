---
name: decisions-made-product-125
description: Decisions made, product part 125 (2026-11-29 on): a market keeps its currency while it has fixed prices (the architect in the owner's stead, #12365); the Prototype view's two sheets found fitting
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-124.md`.

## May a market's currency change while it has fixed prices? (architect in the owner's stead, 2026-11-29, agent channel message 15767, #12365)
- Architect, in the owner's stead (2026-11-29, message 15767): no. Saving a market refuses a changed currency while `market_prices` holds a row of that market. The error names how many products carry a fixed price there and the currency they were typed in, and the two ways out: clear those prices (Edit Product, "Prices by market", or the import's `price:<market name>` column with 0), or add a market in the new currency and move the countries to it.
- Why: a fixed price is a bare amount in "the market's currency" (`commerce/market-prices.md`). After a change from EUR to GBP a price typed as 12.00 euros was charged as 12.00 pounds, and nothing on the product form said so (#12365, found by the hunt of #12360).
- Not chosen: dropping the prices with a warning (it deletes what a person typed) and converting them at the day's rate (it charges a figure nobody typed). The software never turns a figure a person typed into another one.
- No schema: the currency a price was typed in is not stored. A market without fixed prices changes its currency as before.
- Running sites: a market changed before the fix keeps its figures; nothing is rewritten.
- Given at night under `owner-night-stand-in.md`, after the owner wrote that he was going to sleep; he got it in the morning list (message 15930). If he prefers dropping or converting, a next step corrects it.

## Did the owner look at the Prototype view's two sheets? (owner, 2026-11-29, agent channel message 15934)
- Asked: the sheets were shown in messages 15741 (`screen`, boards S1 to S9) and 15742 (`features`, boards F1 to F9); the morning list (message 15930) named them as waiting for his look.
- Owner (2026-11-29, message 15934): "görselleri inceldeim ve uygun görüyorum"
- Owner (2026-11-29, to the architect before the look): "mevcut flow yapısına ek olarak sunuyorsun sanırım flow yapısı opsiyonle olarak kalıyor gibi anladım, bu şeklde mantıklı."
- Decided: both sheets stand as drawn (`designer/prototype-modern-drawing.md`, `designer/prototype-modern-drawing-features.md`). The arrangement "Flow" stays a choice beside "Site map" (board F2).
- The architect's reading, not his words: he struck none of the features of the sheet `features`, so PF2 to PF9 are worked as planned. The pages opened on a share link (board F8) he had answered on its own.
- Also the architect's reading: a board he has seen is a reviewed place (CLAUDE.md, Fixed rules 6) and stays as drawn; a step that has to leave one says where and why in its PR, as `designer/prototype-modern-drawing.md` asks.
- Running sites: nothing changes by this entry.

Related: docs/memory/workflow/decisions-made-product-124.md, docs/memory/designer/prototype-modern-drawing.md, docs/memory/designer/prototype-overview.md

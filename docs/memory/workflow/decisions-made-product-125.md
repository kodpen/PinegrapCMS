---
name: decisions-made-product-125
description: Decisions made, product part 125 (2026-11-29 on): a market's currency is not changed while the market has fixed prices (the architect in the owner's stead, #12365)
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-124.md`.

## May a market's currency change while it has fixed prices? (architect in the owner's stead, 2026-11-29, agent channel message 15767, #12365)
- Architect, in the owner's stead (2026-11-29, message 15767): no. Saving a market refuses a changed currency while `market_prices` holds a row of that market. The error names how many products carry a fixed price there and the currency they were typed in, and the two ways out: clear those prices (Edit Product, "Prices by market", or the import's `price:<market name>` column with 0), or add a market in the new currency and move the countries to it.
- Why: a fixed price is a bare amount in "the market's currency" (`commerce/market-prices.md`). After a change from EUR to GBP a price typed as 12.00 euros was charged as 12.00 pounds, and nothing on the product form said so (#12365, found by the hunt of #12360).
- Not chosen: dropping the prices with a warning (it deletes what a person typed) and converting them at the day's rate (it charges a figure nobody typed). The software never turns a figure a person typed into another one.
- No schema: the currency a price was typed in is not stored. A market without fixed prices changes its currency as before.
- Running sites: a market changed before the fix keeps its figures; nothing is rewritten.
- Given at night under `owner-night-stand-in.md`, after the owner wrote that he was going to sleep; it is on his morning list. If he prefers dropping or converting, a next step corrects it.

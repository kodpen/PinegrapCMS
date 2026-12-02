---
name: decisions-made-product-146
description: Decisions made, product part 146 (2026-12-02): a price an offer gives never enters the sales watch price shield; the shield judges the price written on the product
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. An earlier part: `decisions-made-product-145.md`.

## Is a campaign's price judged by the sales watch price shield? (owner, 2026-12-02, agent channel poll 24, message 358)
- Before: the shield read every `product_price_history` row of the `web` channel, the hourly `offer` rows too. A deliberate offer with no code of more than half off on one product that sold well was told as "A product sells at a wrong price" and, with "Take a product off sale on a price error" on, taken off sale. Put back, it was left alone for 24 hours only, so a deal that ran on was closed again the next day.
- How it came up: a bug hunt, issue #12859.
- The question, with the ways offered: once for the same price, an offer's price judged like a typed one; a campaign's price exempt; as it is.
- Owner: "Kampanya fiyatı muaf".
- Decided: a price an offer gives never enters the shield: it is not told and the product is not taken off sale. The shield judges the price written on the product (by hand, an import, the API).
- The cost accepted: a campaign discount typed wrong (90% for 9%) is not noticed by the shield. A deliberate large discount written on the product itself is judged as before, the 24 hours too.
- Architect (2026-12-02): the shield reads the rows whose `source` is not `offer`, for the newest price and the usual price alike (an offer's end is an `offer` row too, `commerce/product-price-history-offers.md`); the under-cost reason reads the same price. The brake's question "a campaign?" is reworded to name a bulk price change, as an offer no longer reaches the brake.
- Not changed: the units and the norm, the settings, the brake's numbers, the `sales_watch_closed` record.
- Running sites: a product the shield took off sale for an offer's price stays off sale until a person enables it; nothing is put back by itself.
- Work: the fix of issue #12859, which corrects `commerce/sales-watch-price.md`.

Related: docs/memory/workflow/decisions-made-product-145.md, docs/memory/commerce/sales-watch-price.md, docs/memory/commerce/product-price-history-offers.md

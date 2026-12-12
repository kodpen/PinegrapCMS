---
name: decisions-made-product-214
description: Decisions made, product part 214 (2026-12-12): a marketplace order's line cancelled after import leaves the order unless shipped or invoiced; the Product screen's Bundle card change let in
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-213.md`.

## What happens to one line a marketplace cancels after the import? (owner, 2026-12-12, agent channel poll 112, message 1743)
- How it came up: the bug hunt of TikTok Shop orders opened issue #15034. Only a whole package's cancel was applied; a single cancelled item stayed on the local order, to be picked and packed, in the total, with its stock taken.
- Why it needed him: the product has no cancel of one line, and what the total, the stock and an issued invoice do is the store's behaviour.
- Owner (2026-12-12): he chose "Kalem siparişten düşsün". On a package neither shipped nor invoiced the line leaves the order, the total is worked out again and its stock comes back; no refund and no e-mail to the customer, as for a whole package. A shipped or invoiced order is left as it is and only warns.
- Not chosen: "Yalnız uyarı" (the person corrects every order by hand), "Şimdilik kalsın".

## What did the architect settle around it?
- Only a line the connector names as cancelled leaves; one that is merely missing from the answer never does. A connector says so by an ability; without it nothing changes.
- No schema. Stock goes back once, and only what that sale took (`commerce/order-stock-taken.md`).
- An invoice on paper counts as invoiced: its total would no longer match.
- The warning is never written to `marketplace_order_map.last_error`: that field takes a package out of the auto-accept and out of the shipment report (`mp_sync_ship_pending()`), and a warned package must still be reported as shipped. It is kept with the lines.
- The detail is written by the fix (#15140, issue #15034).

## May the Product screen's Bundle card change? (owner, 2026-12-12, agent channel poll 113, message 1750)
- How it came up: #15131 (bug #15086) changes `product_builder.php`, a kept screen (`ui/look-kept-screens.md`): its own file changes only after he has seen the picture.
- Owner (2026-12-12): "Onaylıyorum", shown the before and after pictures at 1440 and 390 px, light and dark.
- What he let in: a bundle with no contents says it cannot be sold until a product is added; a refused save's message names the product to take out; "Discount on the Sum (%)" shows only while the bundle's price is the sum of its products.
- The refused save still ends on the error page with "Go back", which keeps what was typed. Staying on the screen was dropped before his answer, because the redrawn screen lost the typed values; he was told under the poll.
- The yes covers this change. A later change in the file is shown to him again.

Related: docs/memory/workflow/decisions-made-product-213.md, docs/memory/ui/look-kept-screens.md

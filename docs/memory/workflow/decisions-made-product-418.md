---
name: decisions-made-product-418
description: Decisions made, product part 418 (2026-12-28): the unit price's rules; an on-behalf line waits for its account in the accounting sync; a subscription paid after midnight; a monthly plan's day
---

## Where are the rules and the other parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-417.md`.

## What did the architect settle for the price per kilo or litre? (architect, 2026-12-28, #19491)
- The base is always the whole unit (1 kg, 1 l, 1 m, 1 m2, 1 m3, 1 piece): the two columns the owner approved suffice, and the strictest market asks exactly that.
- A group card shows the unit price of the variant whose price it shows, so an advertised price never stands without it (98/6/EC, article 3.4).
- Shown on the cart and checkout line too. No content is suggested from the shipping weight: that one is gross, and a wrong unit price is worse than none.
- The product screen comes after the shop window, so that no field shows before it has an effect if the release is cut between two steps.

## Does a document wait while the account for money paid on the customer's behalf is not chosen? (architect, 2026-12-28, #22491)
- Yes, and only that one. With Xero or QuickBooks connected the account is one more role on the Connections page; a document with such a line waits for it and is named there with its reason, as a gift card sale waits for its account (`api/accounting-sync-gift-cards.md`). Everything else is sent as before.
- Why not the sales account: the owner decided that such money is kept apart from sales (poll 518). The mark is new in 2026.11.0, so nothing waits on a site that updates.

## Where is the day a buyer was sent to the bank kept? (architect, 2026-12-28, #22481)
- In a place that keeps free values already, without a column; allowed in 2026.11.0. A column is asked first.
- Why: a subscription ordered before midnight with the next day as its start and completed after midnight lost its first payment.

## Does a monthly plan keep its day after "This and the following"? (architect, 2026-12-28, #22494)
- A plan on the 31st changed on a shorter month's last day stays on the 28th. If `ws_personal_plans.repeat_of` can give the day of the series it was cut from, it is mended now; if it needs a column, in the next version, asked of the owner then.

Related: docs/memory/commerce/product-content-unit-price.md, docs/memory/api/accounting-sync-gift-cards.md, docs/memory/workspace/workspace-personal-plan-repeat.md

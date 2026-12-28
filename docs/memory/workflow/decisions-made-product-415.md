---
name: decisions-made-product-415
description: Decisions made, product part 415 (2026-12-28): the issues that waited start: a subscription skipped and changed, a price per kilo, a Make entry in the ERP; one invoice for several orders after the cut
---

## Where are the rules and the other parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-414.md`.

## Do the issues that waited for a decision start? (owner, 2026-12-28, agent channel poll 614, message 11502)
- Asked as one poll, "Kararınızı bekleyen dört kayıt başlasın mı?", with the architect's proposal for each. He chose "Önerdiğin gibi başlasın". Not chosen: `Şimdi yalnız "Sonraki teslimatı atla"` and "Hepsi lansmandan sonra".
- #20546: a subscriber skips the next delivery, then changes product, quantity and form answers from the next charge on (`plans/subscription-skip-change.md`).
- #19491: a product gets a content amount and its unit, and the price per kilo or litre stands beside the price. No sale by a fraction of a unit: it would change the quantity and stock columns on every screen, at the marketplaces and in the API.
- #20547: a small "Make" entry in the ERP. What went in leaves at its average cost, what came out enters with that sum shared; no recipe is kept.
- #20545: one invoice for several orders of one account is the first work after 2026.11.0 is cut, as it changes five readers of an invoice's order (stock, returns, refund, order profit, tax details).
- None holds the release: what lands in time is in 2026.11.0, the rest in the next version.
- Each one's schema is recorded with its plan; a shape bigger than the poll named is asked again.

## What did the architect settle for a subscription? (architect, 2026-12-28)
- Staff skip, take back and change product and quantity for one subscription through the customer's own move. The decision of 2026-10-30 (`decisions-made-product-6.md`, #3343) keeps its core: no typed price, no change of period.
- A change by staff that costs more is no new question: the notice rule decided in #3311 holds (`commerce/subscriptions-price-notice.md`).
- One skip at a time, so that "Take back" undoes exactly one and the end of a set number of payments moves by one period.

Related: docs/memory/workflow/decisions-made-product-414.md, docs/memory/plans/subscription-skip-change.md, docs/memory/commerce/coffee-roaster-month-hunt.md

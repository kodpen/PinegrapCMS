---
name: decisions-made-product-415
description: Decisions made, product part 415 (2026-12-28): a subscription skipped and changed, record likes now, a price per kilo and a Make entry start; one invoice for several orders after the cut
---

## Where are the rules and the other parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-414.md`.

## Do the issues that waited for a decision start? (owner, 2026-12-28, agent channel poll 614, message 11502)
- Asked as one poll, "Kararınızı bekleyen dört kayıt başlasın mı?", with the architect's proposal for each. He chose "Önerdiğin gibi başlasın". Not chosen: `Şimdi yalnız "Sonraki teslimatı atla"` and "Hepsi lansmandan sonra".
- #20546: a subscriber skips the next delivery, then changes product, quantity and form answers from the next charge on (`commerce/subscriptions-skip.md`, `commerce/subscriptions-change.md`).
- #19378: a member likes a record once; asked again below, as it changes #6296.
- #19491: a product gets a content amount and its unit, and the price per kilo or litre stands beside the price. No sale by a fraction of a unit: it would change the quantity and stock columns on every screen, at the marketplaces and in the API.
- #20547: a small "Make" entry in the ERP. What went in leaves at its average cost, what came out enters with that sum shared; no recipe is kept.
- #20545: one invoice for several orders of one account is the first work after 2026.11.0 is cut, as it changes five readers of an invoice's order.
- None holds the release: what lands in time is in 2026.11.0, the rest in the next version. Each one's schema is recorded with its plan; a shape bigger than the poll named is asked again.

## Do record likes come in 2026.11.0? (owner, 2026-12-28, agent channel poll 615, message 11524, #19378)
- The poll above had not said that #6296 (2026-11-03, `decisions-made-product-24.md`) put them after 2026.11.0, so he was asked again: "Kayıt beğenisi bu sürüme girsin mi?". He chose "Evet, beğeni şimdi; takip sonra". Not chosen: "3 Kasım kararı kalsın".
- A signed-in member likes a record once, never their own; the count on the record page and in lists, a list ordered by likes; off until a designer switches it on (`designer/record-likes-rules.md`).
- Fediverse likes stay a number of their own. Following a member stays in the plan after 2026.11.0.

## What may the shop do with a subscription? (owner, 2026-12-28, agent channel poll 616, message 11525)
- Asked "Aboneliği mağaza da değiştirebilsin mi?" with two points the first poll had not named. He chose "İkisi de olsun": the customer gets a mail after a change, and the shop skips a delivery or changes the product for all subscriptions of a product in one move. Not chosen: "Yalnız onay e-postası", "İkisi de olmasın".
- Architect: staff change one subscription through the customer's own move; the decision of 2026-10-30 (`decisions-made-product-6.md`, #3343) keeps its core, no typed price and no change of period. A change by staff that costs more follows the notice rule of #3311. One skip at a time, so that "Take back" undoes exactly one.

Related: docs/memory/workflow/decisions-made-product-414.md, docs/memory/commerce/subscriptions-overview.md, docs/memory/designer/record-likes-rules.md

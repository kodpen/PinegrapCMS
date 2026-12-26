---
name: decisions-made-product-374
description: Decisions made, product part 374 (2026-12-25, architect): which page is a checkout, its default terms, a changed arrival date, a seasonal shop's closed periods, a renamed choice in a list's filter
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-373.md`.
- All of this part is the architect's, settled on a coordinator's question; none is an owner decision.

## Which page counts as a checkout? (architect, 2026-12-25, #20683)
- Every way the checkout reaches a page today: a classic page of the type, the widget on the live layout, in a shared component on it, in a pop-up the page opens, and through a `<cregion>` tag in a page region. One function answers, and a test names each way. A draft layout does not count.
- Reason: an update never takes a shop's own fields, terms and next page from a page that sells today.
- A page in the Recycle Bin stays "not found"; an order already at a payment service finishes with the settings it began with; a placed order's receipt still reads the page's row.
- A failed PayTR payment whose page no longer carries the form sends the buyer to the site's checkout.

## Which return period do the checkout's default terms name? (architect, 2026-12-25, #20693)
- The shop's own, read from `pg_return_period()` when the page is drawn; without a period the sentence carries no number. Before, it said 14 days whatever the shop had set.
- A text the shop wrote itself is never touched. The Store template's texts get the sentence without a number in its next version.

## What happens to the shipping method when the buyer changes the arrival date? (architect, 2026-12-25)
- Nothing is chosen for the buyer. Where the chosen method is not offered for the new day the page says so and asks for a new choice; the total shows no shipping until then. Before, the first method of the list was taken, which could be "Shop pickup".
- One exception: a single method left that also sends the goods.
- The submit refuses a method not offered for the day with the same sentence, in the classic and the designed checkout and the storefront API.

## How does the customer rhythm treat a shop closed for a season? (architect, 2026-12-25, #20703)
- Rhythm settings gets "Closed periods": a list of periods with two dates each and a tick "Every year"; a period may run over New Year. A passed period stays in the list.
- One function says how many counted days lie between two days. Days in a period are no silence and are left out of the gap between two orders. No stage change is announced while a period runs; on its last day stages are counted anew without an event (`commerce/customer-rhythm-curve-change.md`).
- Kept in the `config_text` row `shop_closed_periods`, named for the shop so the Sales watch and Stock Planning can read it later; only the rhythm reads it now.

## Does a list's filter find records that carry a choice's earlier name? (architect, 2026-12-25, #20707)
- Yes. "is equal to", "is not equal to" and "is one of", from the address and fixed, take the choice's earlier names through `pg_cf_option_earlier()`, as the Summary and the panel's filter do. The page prints today's name; the stored answer stays as given.
- A name given to another choice later belongs to that one alone from then on.

## What else was settled the same day? (architect, 2026-12-25)
- The sweep of unpaid bank transfers skips an order with any tracking number, on purpose: a job never cancels an order somebody bought a label for (#20664).
- Paid on behalf: its second step lands before the release (#20636).
- 3D drawings: a place's width and height are read along its own turned sides (TH4, #20600), until the platform says otherwise.

Related: docs/memory/commerce/customer-rhythm.md, docs/memory/commerce/shop-return-period.md

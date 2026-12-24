---
name: decisions-made-product-323
description: Decisions made, product part 323 (2026-12-23): the shop moves or hands over one booking, an offer on a product group counts the groups under it, a saved order report holds the level Offer
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-322.md`.

## May the shop move a booking or hand it to another staff member? (owner, 2026-12-23, agent channel poll 402, message 6400)
- Why asked: booking hunt #18938. A staff member left with 40 bookings ahead and nobody could take one over; the shop cancelled and booked again, and a paid deposit stayed on the cancelled booking.
- Owner: "Tek tek taşınsın ve devredilsin". On Edit Booking, "Move or hand over": another staff member who gives the service, another day or time, or both. The booking keeps its number and its deposit; the moved-booking mail goes to the customer, ticked by default; the calendars follow. The API, MCP and the assistants do the same.
- Not chosen: handing over all of a member's bookings in one action; leaving it as it was.
- Architect's readings: the free times are the agenda's, as "New booking" reads them, not the visitor's lead time and horizon; a member who sees only their own bookings moves them in time and hands none over; a booking of a member who no longer takes bookings moves only together with a hand-over.
- Built: `commerce/booking-move.md`, `api/api-booking-move.md` and the assistants' change card (PRs #19436, #19731, #19950).

## Does an offer on a product group count the groups under it? (owner, 2026-12-23, agent channel poll 404, message 6469)
- Why asked: #18975. An offer and the condition "Cart contains a product from these groups" read only the products placed in the group itself, so 20% on "Spring", whose products stand in variant sets below it, discounted nothing.
- Owner: "Her zaman alt gruplar da sayılsın". The products of every group under the named group count, variant sets included, for the discount and for the condition. No box on the offer, no schema step.
- Stored offers read the same way from the update on: an offer on a group may discount more products than before. The offer screen's count of products reached shows it, and the PR's body says it.
- Not chosen: a box "Also the groups under it", off on stored offers (the recommended choice); leaving it as it was.
- One reading: `pg_offer_group_products()` gives the whole tree under the group, and every place that asks which products an offer's group holds asks it.

## May a saved order report hold the level "Offer"? (owner, 2026-12-23, agent channel poll 405, message 6486)
- Why asked: #19038. Order Reports gain the level "Offer" (`decisions-made-product-324.md`), and `order_reports.summarize_by_1` to `_3` are ENUMs without it: Save stored an empty value.
- Owner: "Kaydedilebilsin, şema adımıyla". The step: `decisions-made-schema-92.md`.
- Not chosen: a ready report that cannot be saved; no grouping by offer.

Related: docs/memory/commerce/booking-move.md, docs/memory/workflow/decisions-made-schema-92.md, docs/memory/commerce/booking-manage.md

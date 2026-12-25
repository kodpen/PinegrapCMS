---
name: florist-week-hunt
description: Bug hunt of a florist's busiest week in the Netherlands (2026-12-24, PR #20255): bouquets for several people on chosen days, card text, a moved day, the day's work, a part refund, a standing order
module: pick_waves, pick_pack, order_list, store_lookups, legal_documents
---

## What was walked?
- A sandbox shop in Utrecht (euro, 9% and 21% tax, day first): one guest order on a phone with a bouquet for a mother and one for an aunt, each with its own address, day and card text (accents, an emoji, line ends), partly paid with a gift card; then the shop's side at 1,440 and 390 px.

## What was fixed?
- Shipping Report: a bouquet refunded before it was made stood under Unshipped and Any on its day, though the pick list, Pack and the slip had dropped it; the "No date" link's list held its order too (`shipping-report.md`).
- Pick wave: Addresses, and the API's wave, kept the ship-by day the wave was made with after staff moved the ship date; Pack showed the new one (`pick-pack-waves.md`).
- Packing slip: it named no day at all (`ui/print-views-light-paper.md`).
- Contract and pre-information form: two addresses on two days were followed by "30/12/2026, 31/12/2026", with nothing to say whose is whose. Each address says its own day in brackets when they differ (`pg_legal_document_values()`).
- Pack's list of addresses said "1 units".

## What read clean?
- The card text through the cart, preview, receipt, both mail parts, the order screen, the printed order, the slip and Pack; no price on the slip.
- Tax by rate over the lines (one cent apart from a sum by line, as the invoice has it), the gift card's part, the total everywhere.
- The last bouquet is not sold to a second recipient of the same cart; the cart and the product page say so.
- A weekly charge keeps its weekday and hour over a clock change (`pg_subscription_next_charge_at()`).

## What was left?
- Staff correct the card text (`order-line-answers-edit.md`). Nothing on a placed order changes its address or Requested Arrival Date: staff move the ship and delivery dates, and the buyer's order page goes on naming the day first asked for.
- A Sunday can be asked for although the method does not ship on it: the goods go out the day before (`cake-shop-new-year-hunt.md`). No limit of deliveries a day.
- An own delivery without a tracking number reads Shipped, never Delivered (`order-shipped-from-facts.md`).
- All Orders has no filter by Requested Arrival Date; contact groups cannot ask who bought between two dates.

## What was not walked?
- A refund through a payment service (its record was written by hand), a renewal charged on a sandbox, the month's invoice, the campaign, the designed Express Order.

Tests: `tests/florist_week_hunt_test.php`.

Related: docs/memory/commerce/cake-shop-new-year-hunt.md, docs/memory/commerce/order-several-addresses-hunt.md, docs/memory/commerce/gift-for-another-hunt.md

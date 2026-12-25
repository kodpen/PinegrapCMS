---
name: decisions-made-product-359
description: Decisions made, product part 359 (2026-12-25, architect): who pays a return's way back, one reading for every price box, the cash on delivery day, the goods lost line of Profit and loss
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-358.md`.
- All of this part is the architect's, settled on a coordinator's question; none is an owner decision.

## Who pays the way back of a return? (architect, 2026-12-25, under owner poll 498)
- Before: "Return Shipping" on the SEO screen went to the page markup alone; no mail and no screen told a buyer who pays.
- It moves to the E-Commerce settings with the period, as two selects, inside the legal period and after it, each "The shop" or "The customer"; both start from the stored value and count once saved. Until then nothing is told anywhere.
- One function answers from the shop's country, the day the buyer asked and the reason. The country list of the period holds, for inside the legal period, "the shop, by law" (Türkiye, Brazil; the select is shown fixed) or "the shop chooses". In Türkiye the sentence names the carrier of the approval.
- A reason that is the shop's fault: the shop pays, everywhere, no setting. Which reasons those are is a mark on `pg_return_reasons()`.
- EU, EEA and United Kingdom: the customer owes the cost only if told before the order. Saved with "The customer", the sentence stands in the text for the shop's own terms, the receipt mail and the withdrawal page's first step.
- The setting takes nothing off a refund. The markup says free only when the shop pays in both parts. A fixed return fee is not in it.
- Until saved every shop stays at 14 days. Withdrawal documents use the legal day, never the shop's later one.

## How is a typed price read? (architect, 2026-12-25, #20461)
- Before: "0.085" was 85.00 in a product's Unit Price, the product import and `/price`, and 0.09 in the bulk edits.
- One reading, `pg_amount_typed_figure()`, for every price door: with one mark and three digits behind it the site's decimal mark decides. A figure whose whole part is 0 is never a grouped number: "0.085" and "0,085" are a fraction on every site.
- A third decimal other than 0 is refused with the sentence of #20461, never rounded and never made larger; an import names the row and skips it.

## Which day is cash on delivery owed? (architect, 2026-12-25, #20470)
- The day the address was announced as delivered (`ship_tos.delivered_told_at`), not a later parcel's arrival: it is a date of the sale. The pill, its filters, the dashboard box, the delivery tower and the marketplace privacy rule go on reading the parcels.

## What does "goods lost" in Profit and loss leave out? (architect, 2026-12-25, #20453)
- A unit whose cost still stands in Cost of goods sold, so nothing comes off twice. The loss stands in the month the goods were received, so a later return invoice can move a past month; the report books nothing.
- A stock figure typed, imported or sent by another system is no loss. A write-off with a reason is not built; it is on the architect's list for the owner.

---
name: decisions-made-product-379
description: Decisions made, product part 379 (2026-12-25, architect): typed quantity at Mark as shipped, a present's return e-mail, ERP measure units, a placed order's currency, withdrawal edges
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-378.md`.
- All of this part is the architect's, settled on a coordinator's question; none is an owner decision.

## Does "Mark as shipped" write over a typed quantity? (architect, 2026-12-25, #20767)
- No. A figure staff typed on a line stands; a line nobody touched goes in full, which is what the owner's "every line shipped" (poll 264, `decisions-made-product-123.md`) is read for. An order with a line left short does not read "Shipped".
- A shipping label marked as shipped counts as sent; a label only made ready does not (#20664).

## Who is mailed when a present is brought back? (architect, 2026-12-25, #20735)
- Approve, reject and refund of a return carry a tick "Tell the customer by e-mail", on by default, asked at every press. Where the line went to a named recipient other than the buyer, a line beside the tick reads "The goods went to …; the e-mail goes to the buyer, who paid".
- A refund recorded by hand names its sum, its way and the typed reference, unless staff tick "The money did not go to the buyer" beside the e-mail tick; then the e-mail says that the return was settled. The tick is offered on every refund by hand and stands ticked at first only when the goods went to a named recipient other than the buyer. A press's choice, no column. Reason: paying back by bank transfer is usual where the payment was a transfer or cash on delivery.
- A refund through the payment service names its sum always.

## What does an ERP line in a weight or measure unit do to a stock counted in pieces? (architect, 2026-12-25, #20743)
- The stock moves as before. After the document is issued one notice names each such line of a stock-tracked product: the product, the figure, the stock left, the way to a stock count. It never stops the issue. No column.
- A product's own stock unit with a conversion ("1 box = 2.22 m²") belongs to the plan on prices by weight and measure (poll 448) and is put to the owner after the release.

## In which currency does the designed Order View show a placed order? (architect, 2026-12-25, #20755)
- As the order keeps it, with what was charged where it was charged in another currency, by the function the printed summary uses (#20732). The buyer's picked currency changes nothing on a placed order. The classic View Order page stays as it is.

## Which edges of the online withdrawal are settled? (architect, 2026-12-25, WD1 and WD2)
- An estimated delivery day never closes the withdrawal function. The switch cannot be turned on while the legal period is 0, and a later 0 reads as off.
- The reasons "digital content" and "service carried out in full" carry a sentence on Edit Product about the consent they need. This rests on general knowledge of the EU rule; no text was read on the day.
- A statement's pieces count as taken for a return request.

## Which price does a renewal ask? (architect, 2026-12-25, #20682)
- The customer's own price, as the cart asks it. A fault put right: nothing charged before is paid back by itself.

Related: docs/memory/workflow/decisions-made-product-123.md, docs/memory/plans/withdrawal-online-rules.md, docs/memory/workflow/decisions-made-product-378.md

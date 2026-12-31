---
name: decisions-made-product-468
description: Decisions made, product part 468 (2026-12-29, architect): shipping's VAT over the shipped lines, waiting units on no delivery note, back-order estimate, Channel Islands, US units on a new site
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-467.md`.
- All of this part is the architect's, ruled on 2026-12-29 in the round that closes the open issues (`hunts-beside-work.md`), each on a coordinator's proposal. None changes the schema.

## How is shipping's VAT shared over an order's lines? (#23376)
- Over the lines that are shipped, those with a recipient; over all lines only when none is. Orders already placed and invoices already written keep their shares.

## Are units that wait on a delivery note? (#23164)
- No. A unit on pre-order that is not out yet, or on back order and not in the shop, is on no delivery note, like goods waiting for their proof. The note asks the rule picking and packing ask: `pg_pack_line_states()` and its `waits`.
- What has come in gets a partial note. The invoice's shipment date is filled only from a note really written.

## What does an address with back-ordered goods show for its delivery? (#23406)
- No estimate, as no day is known, with the words "On back order, ships when it comes in". The order's other addresses keep their estimate.

## How do Jersey, Guernsey and the Isle of Man start on a new site? (#23225)
- All three stand in the shipping zone of the United Kingdom. In tax only the Isle of Man is taxed as the United Kingdom; Jersey and Guernsey get no British VAT.
- New sites only: a running site gets no rows, and the update notes say how to add one.

## In which units does a new site for the United States start? (#23211)
- A new site for the United States or Liberia starts in pounds and inches. Running sites are not touched (`platform/install-region-built.md`).

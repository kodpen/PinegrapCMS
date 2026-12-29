---
name: printed-to-order-hunt
description: Bug hunt of a shop that prints each shirt, mug and poster after it is ordered (2026-12-28, #22702): variants, proof, blanks, exchange, sent again, parcels and papers walked as one; fixed, clean, left
module: order_proofs, order_line_answers, return_exchange_press
---

## What was walked?
- A made-to-order print shop over the seams between features, on a sandbox: a shirt as a set that takes a blank from the stock, its proof in two versions, a plain mug in the same order, two parcels, a name printed on each of three shirts, an exchange for a larger size, a misprint sent again, the delivery note.

## What was fixed?
- A misprinted shirt sent again waited for a second proof: goods sent again get no mark (`order-line-proofs-model.md`).
- A name corrected after the buyer approved the proof said nothing of the proof with the old name (`order-line-answers-edit.md`).
- The delivery note of the mugs listed the shirts that still waited for their proof (`erp/erp-waybill-in-parts.md`).
- The third of three named shirts, exchanged for a larger one, became a shirt with the first name (`order-returns-pieces.md`).

## What read clean?
- Tried: changes asked for and a second version; the mugs marked as shipped first and the shirts after the approval; the blanks taken by the set's sale, by the exchange and by nothing else; the exchange's sums, 2,900 against 2,500 with 400 due.
- Read, not run: the labels, waves, Pack, ShipWorks, tracking file, API and Workspace doors of a waiting line; the reminder and mails of a proof; a copied product and a variant set's change keep the proof and withdrawal marks; the uploaded picture shared by the first and the following order; a colour switched off is offered for no exchange; the return period of an order in two parts; the review request.

## What was left?
- Decision: a delivery note where all goods still wait for their proof (#22715).
- Decision: a buyer may cancel an order after approving its proof (#22716).
- An exchange while nobody said which piece comes back takes the texts of the line's first pieces.
- Not a fault: no purchase order is made from an order; Stock Planning suggests by the minimum and what is there.
- Walked later: a marketplace's order in another currency and the month's report (`shop-walks-left-untried-hunt.md`), the artist's payout (`affiliate-payout-hunt.md`, `consignment-sale-hunt.md`).

Tests: `tests/order_proofs_test.php`, `tests/order_line_answers_test.php`, `tests/erp_waybill_units_test.php`, `tests/return_exchange_card_test.php`.

Related: docs/memory/commerce/print-shop-files-hunt.md, docs/memory/commerce/order-line-proofs-hunt.md, docs/memory/commerce/personalised-goods-hunt.md

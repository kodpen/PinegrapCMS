---
name: chocolate-maker-hunt
description: Bug hunt of a chocolate maker with a workshop, a counter and a web shop (2026-12-29): goods made from ingredients, filled boxes, Valentine's week, a firm's order, summer, resellers, a tasting
---

## Which story does the hunt walk?
- A chocolate maker buys cocoa, sugar and wrappers, makes bars in the workshop, sells them at a counter and on its site: what one feature does to another. Each feature alone was hunted before.

## What was fixed?
- Undoing a make whose made goods were partly sold said nothing of the units the stock no longer held: `erp_make_undo()` answers `short`, the make's screen names each product and Stock counts (`erp/erp-stock-shortage-message.md`).
- A make that filled orders already waiting for the goods did not say so: both make screens name the orders and what is on sale (`arrived-goods-waiting-orders.md`).
- The make form gave its shortage texts to `add_warning()` as a list, which printed "Array". `add_warning()` and `add_notice()` take one text each.

## What was walked and read right?
- Making: ingredients bought in euros, a make undone after a sale (sold goods keep their cost, the ingredients come back in full), with two locations, after the made product was deleted and after an ingredient's stock tracking was switched off.
- Boxes: a filling that runs out lowers the box in the cart, then takes it out, with a message each time. The counter refuses loose pieces and boxes that together pass the stock, and marks both lines (390 px). One box of two returned with pieces kept.
- A checkout of boxes, bars and event tickets with a 10% coupon; the tickets alone returned: the refund is their share after the coupon with its tax, both tickets void, the goods stay. An invoice made after that refund, its credit, and a cancel of the rest add up.
- A cancel after the order was sent leaves the sent units out; with a delivery note alone they go back: a note is not a parcel (`units-to-send.md`).
- 300 boxes: quote, deposit, on account, three delivery notes, returns against the invoice. Seven melted boxes refunded without the goods and sent again free.
- Arrival on Monday 15 February, two transit days, none at the weekend and the Friday closed: it ships on Wednesday the 10th.
- A market in euros: price ending in .99, price per piece and per kilo, cart and express order add up at 390 px.

## What was left?
- Not tried: 200 orders at once, a set in two parcels or on a marketplace, a month's count of consignment goods, mails in a second language, a card payment.
- The product stock row a set has per location is never kept up; its readers leave sets out (`stock-locations-hunt.md`). A test that changes a part's stock by SQL has to change its location row and refresh the set.
- Goods are made only from the default location, by decision (`erp/erp-make-rules.md`).

Tests: `tests/erp_stock_shortage_test.php`, `tests/erp_make_screens_test.php`.

Related: docs/memory/erp/erp-make-rules.md, docs/memory/erp/erp-make-screens.md, docs/memory/commerce/product-bundles-hunt.md

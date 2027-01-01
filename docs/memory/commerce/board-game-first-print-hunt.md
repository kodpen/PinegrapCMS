---
name: board-game-first-print-hunt
description: "Bug hunt (2027-01-01) of a game printed only if enough people order it ahead: many orders of one product over five months, both endings, year's end between money and parcel; fixed, clean, left"
module: preorder, order_bulk
---

## What was walked? (#24253)
- On a sandbox with the clock moved from November 2027 to March 2028: a euro shop with VAT inside its prices, markets in pounds and dollars, accounting with automatic invoices and receipts, a stand-in for Stripe. 45 orders from six countries over the storefront API: the game, an early price, a set with wooden pieces, five games for a shop, a dice bag that ships today; by card, transfer, gift card and store credit from points.
- The day moved twice over the Site API, a letter to the buyers, then both endings from the same kept copy of the database.

## What was fixed?
- The order page said "Estimated delivery 1/26/2028" beside "Pre-order, ships from 3/10/2028", and went on saying it after the goods were sent in March: [[order-estimate-too-early]].

## What read clean? (confirmed 1, 2027-01-01)
- Day moved twice: product pages, sets, order page, View Order and the last day of withdrawal name the new day. A group by the rule "Bought a product" held the 39 buyers, those of a set too, without the cancelled order and the dice bag's buyer; each got one letter.
- Not enough came: Cancel Selected on 39 orders: 26 cards refunded, 10 transfers and both gift cards named, two unpaid ones owed nothing; "Refund Pending" and the limit's count (0) agree to the cent. Sent dice bags stay out of the stock, also after the return invoice; points turned into credit are taken back.
- Return invoices and refunds of January for sales of November: Tax Report and VAT report keep each in its own year; tax charged = tax invoiced + that of the unpaid orders.
- Enough came, in two deliveries: 30 games to the oldest orders, a set short of its wood waits, unpaid orders stay out of To ship and the waves; letters name what is still to come; a replacement waits last; a late buyer pays 49.00 and reads no pre-order note.
- `GET /reports/sales` over the year's end equals the orders. A Workspace card moves a product's day; its order card names the units that go back.

## What was left?
- The day on the order page once the goods are in (#24264), in the Shipping Report and in `GET /orders/{id}` (#24265): both since follow a moved day, [[preorder-moved-day]].

## What does the software not have (no fault)?
- `GET /orders` has no product filter and ignores an unknown name (`api-endpoint-rules.md`).
- Cancel Selected does not name orders of which a part was sent, and pays that part back too; refund such an order by its lines instead.
- No return invoices for many orders at once, nor one record of many refunds by transfer.
- The rule "Bought a product" drops a cancelled buyer: to write to them after an ending (b), make the group by hand first.
- A page shows no count of pieces sold ahead.

## What was not tried?
- Questions before the order, a changed address or level on a placed order (none exists, [[presale-campaign-hunt]]), reviews, a real payment service, MySQL, other designs than Online Store, packing with a label.

Tests: `tests/preorder_moved_estimate_test.php`.

Related: docs/memory/commerce/presale-campaign-hunt.md, docs/memory/commerce/preorder-real-checkout-hunt.md

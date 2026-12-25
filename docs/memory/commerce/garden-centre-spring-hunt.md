---
name: garden-centre-spring-hunt
description: Bug hunt of a garden centre's spring in the Netherlands (2026-12-25, PR #20527): advance orders older than 90 days, goods that came early, dates and contract of a pre-order; read clean, left
module: preorder, units_to_send, stock_waiting, order_completion, legal_documents
---

## What was walked?
- A sandbox shop in Utrecht (euro, 9% and 21% tax, two stock locations): plants pre-ordered for April in two pot sizes, soil that goes by pallet or is collected, 20% off two bags of bulbs, a gift card, a credit for dead bulbs, pick waves and Pack; the clock was moved by shifting the orders' days.

## What was fixed?
- A pre-order taken off by hand on Edit Product (the plants are there) leaves the product no day: its orders older than 90 days left the pick waves, the automatic labels and the dashboard's waiting time. `pg_preorder_out_lately()` asks the order lines too.
- Goods that came in were not given to advance orders older than 90 days and went on sale again: `units-to-send.md`, `arrived-goods-waiting-orders.md`.
- Plants that came early and were all owed left the stock at 0, so their addresses waited for the day with the goods on the shelf: `preorder-ship-dates.md`.
- An advance order got the ship and delivery dates of a product in stock: "Right of withdrawal until … (Ended)" stood on plants not sent yet, and the Shipping Report had them in the past. A parcel was offered for an arrival on the very day the goods come in: `preorder-ship-dates.md`.
- The contract and the pre-information form named no day for a pre-order.

## What read clean?
- Tax of a mixed order, the bulbs' offer with a gift card, soil and secateurs in one cart (only collection is offered), collection taking its units from the desk's location, a wave by location, a part return with the gift card's part and store credit offered beside money.

## What was left?
- #20552: the packers' screens do not say that a line is a pre-order. #20553: no credit without "Mark the Goods Received". #20554: the contract's thirty days.
- An order placed before the fix keeps its dates until staff mark it shipped. A day moved later changes no placed order and tells no buyer.
- An address with a tool and a plant: the ship date is the tool's, the delivery date the plant's, so the report has both units on the tool's day.
- Not walked: a payment service, the designed pages, the ERP's invoice and return invoice, sets of plants (unit test only).

Tests: `tests/garden_centre_spring_hunt_test.php`.

Related: docs/memory/commerce/product-preorder.md, docs/memory/commerce/florist-week-hunt.md, docs/memory/commerce/stock-pickup-hunt.md

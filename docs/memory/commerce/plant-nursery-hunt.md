---
name: plant-nursery-hunt
description: "Bug hunt of a plant nursery that takes its spring orders in January (2027-01-01, #24198): branches on account, pre-orders, sets, a frost, one monthly invoice, dead plants; fixed, clean, left"
module: units_to_send, preorder
---

## What was walked?
- On a sandbox in Boskoop (euro, 9 and 21 %), by the shop's own functions, View Order and My Account in a browser: a garden centre's order for three branches on its account (birches and maples on pre-order, a tray of twelve kinds with one of them on pre-order, yews, bark by the kilo, rope by the metre), a second order for a fourth branch, a German landscaper with a VAT id, a gardener with one tree. The clock was moved by shifting the orders' days.
- One branch taken off, the birches lost to the frost, half of the maples, six parcels with a delivery note each, one invoice for both orders, a down payment, credits by lines, dead plants before and after the payment, goods sent again.

## What was fixed? (#24198)
- Goods in stock beside a pre-order for the same address were "not known" 90 days after the order, while the pre-order went on waiting: 50 yews were missing from "Still to come", no delivery note could be written for what was there, and a shelf count did not know that they were sold: [[preorder-ship-dates]].
- The documents card listed the other orders' return invoices of a shared invoice as this order's: [[erp-order-card-returns]].

## What read clean when tried? (confirmed 1, 2027-01-01)
- A tray short of one kind: 4 of 12 leave, then 8; the other branch gets 2, then 4. Parcel, delivery note, "Still to come" and each kind's stock agree at every step.
- A branch taken off gives back its units, its places of the limit and the trays' parts; the order reads Shipped and Delivered by the other branches.
- Shared invoice 7,860.33, credits 3,582.83, 1,090.00 and 201.87, down payment 2,000.00, rest 985.63: account, statement, receipts, VAT report, accountant's totals, Profit and loss by product and the orders' paid marks agree to the cent.
- Plants dead after the payment: the refund offered is the lines' worth with tax; the card then asks for the money going back.
- Goods sent again: no price, no invoice, their own delivery note, the cost in Profit and loss, stock down once.
- Reverse charge: the note with the VAT id stands on the shared invoice and on its return invoice; the VAT report has it at 0 %.
- The gardener's order takes a place of the limit and gives it back when cancelled; the moved day is named, and no day once it is cancelled.

## What was left?
- An order from stock with a requested arrival date more than 90 days ahead left the waves before its day: fixed by #24210 (`arrival-date-counts-the-days.md`).
- #24201: half of a line came and the rest never will: on an unpaid order on the account nothing closes the rest; needs a decision.
- Goods by weight or length are whole units in an order ([[sale-by-weight-hunt]]); "piece" stands on their papers.
- A shop that records no shipment and puts a product on pre-order again within a year sees the first run's lines again ([[preorder-ship-dates]]), now with the rest of their address.

## What was not tried?
- The checkout in a browser with an account's price list, a real card payment and its refund, pages and mails in German, the accountant's file opened in a program, a real e-document service, two people at once.

Tests: `tests/plant_nursery_hunt_test.php`.

Related: docs/memory/commerce/garden-centre-spring-hunt.md, docs/memory/commerce/uniforms-ahead-and-by-class-hunt.md, docs/memory/erp/one-invoice-several-orders-hunt.md

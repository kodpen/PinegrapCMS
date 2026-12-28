---
name: bridal-shop-hunt
description: Bug hunt of a bridal shop from the first fitting to the wedding (2026-12-28, #22689), over the seams between bookings, a made-to-measure order, a hired tiara, the till, an exchange and the books
---

## Which story is walked?
- A fitting with a fee booked online; the dress to the bride's measures with a deposit; further fittings, one moved; a veil from stock and a hired tiara in the same order; a wedding date that moves; an alteration as a service line; the rest at the till; a bridesmaid's dress exchanged; receipt, invoice, VAT, calendar, My Account and the month's report held against each other.

## What was fixed?
- A bridesmaid's dress exchanged on an order with a deposit: the return never closed, or was refused with a reason that was not true (`return-refund-part-paid.md`).
- The mother is the ERP account the order is billed to; the exchange order's invoice went to the bride (`order-follow.md`).
- A gift card as the fitting's deposit product was made and paid, but nobody was told its code; a form's fee did the same (`booking-deposits.md`).

## What read clean?
- 2,000.00 with 1,700.00 received, by transfer and in cash, on the mother's account: exchange of 500.00, return invoice, new invoice, 300.00 in cash. The first order is paid after the return invoice and asks for nothing.
- A made-to-order gown beside a veil and a tiara reservation: the withdrawal page refuses the gown alone. The tiara line is taken back by staff only once the order is paid.
- Read in the code, not walked: moving a reservation line (`event-ticket-move.md`), a cash receipt that rounds (`counter-sale-cash-rounding.md`).

## What was left?
- My Account offers a return for a product marked as having no right of withdrawal: a product decision (issue #22696).
- Between the exchange and the return invoice both orders ask for the 300.00; the exchange card links to that step (`order-exchange-press.md`).
- Known limits, no faults: staff change no line of a placed order, so an alteration is an invoice of its own; no package of visits; no field for a price left after a booking's deposit; a form record an order made keeps the date typed at the order.

## What was not walked?
- A real card payment, mail, carrier or e-document service. A deposit refunded whose gift card was spent and two tax rates in one part-paid exchange ran clean later: `shop-walks-left-untried-hunt.md`.

Related: docs/memory/commerce/venue-for-weddings-hunt.md, docs/memory/commerce/made-to-measure-furniture-hunt.md, docs/memory/commerce/rental-shop-hunt.md

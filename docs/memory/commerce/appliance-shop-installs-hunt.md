---
name: appliance-shop-installs-hunt
description: Business hunt of a shop that sells large appliances and installs them at home (#22670), quote to return to reports: what was walked, the three faults of a set with services, what was left
module: pick_pack
---

## Which way was walked?
- A cart with a machine, an installation and a removal at different tax rates, prices with tax inside, an offer on the machine alone, offline payment; the order's invoice, delivery note, Mark shipped, a part refund with its return invoice, the customer's ERP account.
- The machine exchanged for the dearer model; the same machine sold as a set with its installation and removal, returned with both services kept, sent again.
- A machine in stock beside a fridge on back order; two sets of which one was delivered and the order then cancelled; a firm as the buyer; an order of a service alone.
- A cart quote and an ERP quote accepted after the stock and the price had changed.
- Profit and loss, the order's Profit card, Profitability, the returns report, Stock and cost; My Account's order pages and Reorder of a sent again and a cancelled order.

## What was fixed?
- The installation and the removal inside a set stood on the Picking list, Pack and the packing slip as goods to take from the shelf ([[pick-pack-bundles]]).
- An invoice draft said nothing of missing stock when the machine was sold inside a set ([[erp-stock-shortage-message]]).
- The machine came back and the free installation was kept: a tenth of the machine's cost stayed on the order's profit, as the cost came off by the share of the price ([[erp-order-profit-returns]]).

## What read clean?
- The papers, the stock and the account after each step above; what a return of a set puts back; the cost of goods and goods lost in Profit and loss; a quote's prices at the later invoice; the packing slip of the second part.

## What was left, and why?
- A delivery note without an address, and one of a typed invoice, lists services too: decided, only a donation is left out (#18689, #19133).
- A cart quote's list checks each line's stock alone, so a set and a single machine that share the last piece are not warned of; the cart itself says which one it took out.
- No feature, so no fault: a serial number field (a product form field stands in), a link between an order and its installation booking, the customer's address on a booking, an exchange outside the variant group (a refund and a new order).

## What was not walked?
- Bookings on a running site (read in memory only: [[booking-deposits-hunt]], [[booking-service-place]]), the second store place, the repair and the warranty case; each has a hunt of its own ([[stock-pickup-hunt]], [[repair-counter-to-warranty-hunt]]).
- The counter sale of a set, a form field's serial number on the papers, real carriers and payments.

Related: [[order-returns-set-parts]], [[order-returns-set-kept-amount]]

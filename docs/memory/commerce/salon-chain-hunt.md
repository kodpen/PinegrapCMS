---
name: salon-chain-hunt
description: Bug hunt of a hair salon chain with three branches over two months: twelve stylists, bookings, an ill stylist, a package of blow-dries, shampoo sold at the counter, deposits, the manager's figures
---

## What was followed?
- One story on the Beauty Salon template: three branches, twelve stylists with their own services and days; bookings by a guest, a signed-in customer and the reception; a late customer, a no-show, a stylist who falls ill on a full day; a package of five blow-dries; shampoo sold at the counter; a deposit kept or given back; the manager's week.

## What was fixed?
- A booking's deposit chosen as "Pay on arrival" read "Awaiting bank transfer" on the order, the orders list and the printed order, and Payment Received asked about a transfer. It reads "Payment on arrival" (`pg_order_paid_on_arrival()`, `pg_order_booking_deposit_sql()`).
- Reorder of a deposit's or a form fee's order put the money alone into the cart, with no time kept and no form sent. `order_history_reorder.php` refuses it with a sentence (`pg_order_reorder_paid_record()`).
- An unfinished deposit or form fee, an `incomplete` order without `order_date`, counted as a left cart in My Account, audiences, cart recovery and product insights. `pg_cart_started_sql()` is the one condition.

## What read clean?
- The booking: slots of twelve stylists, "whoever is free", two people under one address, a guest and a signed-in customer, 390 px, Turkish; the manage page read from New York and Tokyo names the shop's zone.
- The staff side: agenda scope of a stylist, the reception and the manager, a hand-over to a colleague (only their free times are offered, and the shop is told when no message went), status moves, bell lines, the contact's bookings, panel search, Workspace tags and events, erasure and retention.
- The shop with a deposit's order: return requests, review and feedback mails (they follow a shipment or a delivery, a deposit has neither), abandoned cart mails, the transfer sweep, the order page of the customer.
- The counter sale of the shampoo and its stock, the walk-in queue's desk.

## What was left, known or decided?
- A booking names the place of its service, not a branch (`booking-service-place.md`); hours are of a stylist, not of a branch; no package of visits is counted; no report of income by stylist or by stock location; a counter sale takes from the default location (#5042).
- The price left to pay after a deposit is not on the booking. A stylist's full day is handed over one booking at a time.
- An order that is deleted leaves its number in `bookings.order_id`; what the booking said of its refund is kept (`booking-deposit-given-back.md`).

## Traps?
- `pg_form_payment_order_insert()` writes the order of a deposit or a fee: `incomplete`, `last_modified_timestamp` set, `order_date` empty. A reader of "carts" asks `pg_cart_started_sql()`.

Tests: `tests/salon_chain_hunt_test.php`

Related: docs/memory/commerce/booking-deposits.md, docs/memory/commerce/booking-deposits-hunt.md, docs/memory/commerce/cart-comes-back.md, docs/memory/commerce/order-history-reorder.md

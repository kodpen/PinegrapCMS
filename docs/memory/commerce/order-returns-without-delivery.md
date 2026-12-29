---
name: order-returns-without-delivery
description: Staff's return of a line that was sent to no address (event tickets, #20508): which lines, a paid order only, received at once with ship_to_id 0, how a ticket is named, the API's door
module: returns, return_pieces, return_tickets
---

## May a part of an order without a delivery be returned?
- Yes, by staff: Record a Return Request (`add_return.php`) offers every returnable line, with or without a delivery (`decisions-made-product-362.md`). Before, an order of tickets alone answered "Nothing on this order can be returned" and only Cancel Order was left.
- The lines without a delivery are a choice of their own beside the deliveries ("Not sent to an address"). Their return is written as `received` with `ship_to_id` 0, as a counter sale's (`counter-sale-returns.md`); the order's parcels go through their own returns and states.
- The customer's own form does not offer them.

## Which lines without a delivery are returnable?
- A ticket line: a calendar event's reservation, or a "Gives tickets" product; on a counter sale too.
- Otherwise what a counter sale's rule calls goods (`pg_return_counter_goods()`): with shipping on, a download or a service is not; with shipping off, every product but a donation, a membership, folder access and a subscription.
- A gift card never.

## What of an order that is not paid?
- Its lines without a delivery are not offered until the payment is recorded (`pg_return_refund_payment_waiting()`); the screen says so and the API answers 409 `order_unpaid`. Goods sent to an address can be returned as before.

## How are tickets named?
- As pieces: a tick per ticket, its number is the ticket's `unit`. A void ticket and one another return holds cannot be ticked; a checked-in one says so and staff decide. Nothing ticked: unchecked first, highest unit first.
- They can still be named on the return's screen until the refund.

## How is the event's date told?
- Under the line's name stands the event, its day, hours and place: Record a Return Request, View Return, the customer's list, the return on the buyer's own order (#23113) and the return mails (`pg_return_event_lines()`, called by `pg_return_tickets_lines()`; the mail writes it again in its own language). View Order's "Choose what came back" box has it too (`erp_order_refund_lines_events()`), also when its lines are the invoice's.
- Before, four nights of one stay were four equal lines "First dog, one night", and the wrong night's place could go back on sale (#22790).

## What does the API do?
- `POST /orders/{id}/returns` and its MCP tool take the same lines: when every named line has no delivery, `ship_to_id` is left out and the return answers `received`. With `customer_rules` they are refused as before (409 `no_shipping_address`).

## What does the refund e-mail of tickets say?
- "We refunded … You do not need to send anything back.", as for a return without the goods (`pg_return_tickets_alone()` in `pg_return_send_refund_mail()`, #23041). Before, the buyer of two places nobody came to read "We received the items you returned". A return that also holds goods keeps those words.

## What does closing a return of tickets without a refund do?
- View Return asks no "Did the goods go back to the customer?" when every line is a ticket sent to no address (`pg_return_tickets_alone()`): the customer still has them. The return ends as `given_back`, so they can be returned again. A return that also holds goods, and a ticket sent in a parcel, are asked as before. The status keeps its one label, "Goods went back to the customer".

## Where is the code loaded?
- `includes/fn/return_tickets.php` is not in `functions.php`: each screen or function that calls it loads it first (a test holds this).

Tests: `tests/returns_without_delivery_test.php`, `tests/return_event_date_test.php`, `tests/event_tickets_returns_test.php`.

Related: docs/memory/commerce/event-tickets-returns-which.md, docs/memory/commerce/order-returns-pieces.md, docs/memory/commerce/order-returns-staff-request.md

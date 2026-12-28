---
name: event-ticket-fewer-pieces
description: Fewer pieces on View Order: the reservation line of an order that awaits its payment is made smaller; when it is refused, how the amounts are worked out, what a payment of the old total meets
module: event_ticket_fewer
---

## May an unpaid order's reservation take fewer pieces?
- Yes: "Fewer pieces" on the line, beside "Move to another date" (`fewer_event_tickets.php`, `includes/fn/event_ticket_fewer.php`). Each number to choose stands with the order's new total. Before, the order was cancelled and placed again.
- Architect (2026-12-27): only while the order awaits its payment, from one piece up to one fewer than now (none is a cancel); staff who may edit the order, never the buyer.

## How are the amounts worked out?
- Architect (2026-12-27): again, from the order's own stored unit price and rate, by the function that made them (`pg_order_line_taxes()` over all lines), so the order equals one placed with that number; never the old total less a share. The tax of another line at the same rate can move by a minor unit.
- First the order as it stands is worked out the same way. Where its lines do not come to its stored amounts, or a line keeps a tax without its rate, it is refused: "The amounts of this order cannot be worked out again". So is a delivery charge fitted to the total for the invoice (`pg_order_charges_settle_rates()`).
- A line without a rate and without a tax was sold while the Commerce tax was off (`counter-sale-tax-switched-off.md`): its rate is 0. Before (#23043), a shop that charges no tax was refused on every order.

## When is it refused?
- An invoice or delivery note: the sentence names the two ways that void the tickets, with "Open the invoice": cancel the document and use "Fewer pieces" again, or a return recorded on the order (a web order's only once it is paid). Before, it named the ERP's return, which corrects the invoice alone: every ticket stayed valid and no place came back (#22781). A counter sale with the ERP on always has one.
- Money received (a deposit, a part payment), a payment pending at a provider, a refund or a return.
- A discount, an offer on any line, a gift card or store credit, a surcharge, an instalment charge, a marketplace order.
- A ticket checked in, a single ticket, an affiliate's commission, a product that gives more than a place (stock, access, a membership, a bundle), a line that made several form records.

## What may still be paid at the old total?
- No payment link exists for a placed order. PayPal and Stripe payments still pending refuse the change; a card payment started before the order was placed by transfer comes back as a second payment and is given back.
- The order page, View Order and the bank details read the total as it is now. A mail sent before keeps the old amount: the tick "Tell the buyer the new amount by e-mail" is on, and the mail names both amounts.
- "Payment Received" posts the total its page showed (`payment_total`) and records nothing once the order asks for another; compared under the cancel lock in `pg_order_record_payment()`.

## Two people at once?
- The order's cancel, ship mark, invoice and payment locks, then the date's; the order is read again under them. A second press finds another number or total and changes nothing.

## What happens to the tickets, the places and the points?
- The highest units become void, the places come back once with the waiting list's mail, the reward points of the dropped pieces are taken back. The buyer's answers for them stay on the order.
- A dropped unit's ticket never comes back: Restore and a return's swap skip units above the line's quantity (`pg_event_ticket_unit_stands_sql()`). (confirmed 2, 2026-12-27)
- The door's list, its file, the buyer's tickets page and the return screens (#22438) count and list by the same condition: a line lowered from 3 to 1 reads "ticket 1 of 1". A ticket voided by a refunded return stays within the quantity, so it is counted and listed as returned.

Tests: `tests/event_ticket_fewer_test.php`.

Related: docs/memory/commerce/event-ticket-kinds.md, docs/memory/commerce/event-ticket-move.md, docs/memory/commerce/event-refunded-places-read.md

---
name: event-ticket-only-by-date
description: A product that is only an event's ticket is not sold without its date: which products that is, the one function that answers, where the refusal is made, what an open cart and the pages say
module: event_ticket_only
---

## Which product is refused without a date?
- `pg_event_ticket_only($product_ids)` (`includes/fn/event_ticket_only.php`) is the one answer, for a whole list at once: product id => event. Both must hold:
- It is nothing but a ticket: it does not ship, keeps no stock, is no set, gift card, donation or subscription, and gives no membership days or folder access. "Gives tickets" does not save it: such a ticket has no place on a date.
- An event sells it now, as any of its kinds: Calendars on, the event published, "Accept Reservations" on, a date that has not ended (removed dates do not count). A full date and one closed by "Bookings close" still count.
- So an event that is over, unpublished or deleted makes nothing unsellable: its product is sold as any other, and its screen says that the last date is over. A shop that wants it off sale then switches it off.
- Architect (2026-12-26): a set that holds such a product is refused too, with the sentence naming the part: its buyer would pay for a ticket that holds no place.
- Owner (2026-12-26): only a product that is nothing but a ticket is refused; one that ships or keeps its own stock is sold as before, and its screen says "Also sold without a date".

## Where is it refused?
- In `add_order_item()`, through `pg_line_quantity_refusal()`: a door that forgets to ask is closed too. Doors print it with `pg_line_quantity_refusal_html()`, which puts "Choose a date" (the event's page, on its first open date) behind the sentence when a page shows the event.
- Offers write gift lines beside it: `pg_offer_gift_dated_sql()` leaves such a gift out of every offer query.
- Create Order and `POST /orders` ask through `local_sale_product_refusal()`; the order form asks before it adds anything, or a second press would add its other products twice.
- A cart quote and a reorder link leave it out of their plan (`needs_date`, reason `date`) and say so; a new quote with it is refused as `product_unavailable`.
- Not asked: marketplace orders (paid elsewhere), subscription renewals, form fees.

## What becomes of a cart that holds such a line already?
- `check_reservations()` takes it off with one sentence that names the event, on the cart, at checkout and at the last press. Never while the order is being paid (`pg_cart_checks_wait()`). A line saved for later stays saved.
- Placed orders keep their lines.

## What do the pages draw?
- Order Form and the classic product page: no box, "Choose a date" where the out of stock message stands (`pg_event_ticket_only_rows()`). The designed product page: the link in place of the add button, with its classes, and no quantity box.
- A catalog card and a Favourites row lose the button, as for an open-amount donation: an event's address costs several queries each, so a list does not look them up; the product page has the link.
- The quick add list still names the product; the press says where its date is.

## What does it cost?
- A cart without such a product: one query. A list of products: two, five when an event sells one of them, whatever the length.
- The file is loaded by `require_once` in each function that calls it; a test reads every caller.

Tests: `tests/event_ticket_only_test.php`. PR #21580.

Related: [[event-ticket-kinds]], [[calendar-reserve-occurrence]], [[cart-quotes]], [[list-add-to-cart-open-amount-donation]], [[cart-save-for-later]]

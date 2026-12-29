---
name: event-ticket-kinds-site
description: How the site sells an event's kinds of ticket: the reserve form with a quantity a kind, what refuses it, a press sent twice, the waiting list by kind, the ticket and mails that name the kind
module: event_ticket_form
---

## When does an event page list kinds?
- With two rows or more in "Ticket kinds" (`pg_event_ticket_form_on()`). An event with one product keeps its one button, page and mails to the byte (`tests/event_ticket_form_test.php`; compared with the base commit on a sandbox).
- `pg_event_ticket_form()` (`includes/fn/event_ticket_form.php`) draws it on the classic and the designed page: a row a kind (name, price, places it takes, a stepper), the places left, one button.
- A kind that no longer fits reads "Full" and links to the waiting line; one out of stock "Out of stock"; a kind without a place is full once no other can be bought. The boxes open at 0, at 1 when one kind alone is left.
- 7 to 9 queries more than the page of an event with one product, whatever the number of kinds.

## What does the Reserve button do?
- The boxes are `ticket_quantity[<product id>]`. `pg_event_ticket_form_add()` puts all of them in the cart, a line a kind, or none: nothing is cut, the visitor reads what is left (`pg_event_ticket_form_problem()`). What the cart holds of the date counts, so a child may be added beside an adult already there.
- A post without the boxes (a page opened before the event had kinds) asks for one of the kind that can be bought.
- The same tickets asked again within 10 seconds are the same press (`$_SESSION['ecommerce']['last_tickets']`); the one-product button still adds one each time.
- Later doors (the cart's box, an order copied again, the checkout) go through `check_reservations()`.

## When is a date full?
- When every kind is. `get_calendar_event()` and "Day with times" take the first kind that can still be bought on the date (`pg_event_ticket_offer_row($row, $spots, $date)`); with none left, the first one. Before, a date read full once its first kind was sold out.
- The bound price of an event page is the first kind on sale that takes a place, so a free child ticket in the first row does not read as the price.

## How does the waiting list know the kind?
- `stock_notify.product_id` holds the kind beside `calendar_event_id`; 0 is any kind, and always on an event with one product. The table has no unique key: one address may wait for two kinds of a date and for the product itself.
- `pg_stock_notify_event_send()` leaves out who waits for a kind that is still full: one place back tells who waits for an adult ticket, not who waits for a family ticket of four. The mail names the kind.
- "A product's own request" is `calendar_event_id = 0`, written in `pg_stock_notify_product_only_sql()` alone. Who asks it: the request, the notice and its listener (`pg_stock_notify_waiting_where()`), the general job's pass, "Stop waiting", the Product screen's waiting count (`product_insights.php`). A test fails on a new reader by `product_id` without it.
- Who takes both on purpose: a product deleted for good (its kind's requests go too), a person's erasure and export (by address or account; the export names the kind), the trim, the door's waiting count (by event). No API route, MCP tool, dashboard or product merge reads the table.
- "Stop waiting" takes back all requests of the address for the date.

## Where is the kind named?
- Cart, order page and receipt: each kind is a line with the event under it, as before. The block above a checkout or an order, and the tickets mail, write "2 × Adult: Entry 10:00, …" (`pg_event_ticket_order_lines()`). The mail counts the tickets, so it then names every reservation line (`$whole`): it said 4 and named 3.
- The ticket: "Family · Admits 4 people", in the door's words. The door's list, answer and file: `event-check-in-list.md`.

Related: docs/memory/commerce/event-ticket-kinds.md, docs/memory/commerce/event-tickets-waiting-list-requests.md, docs/memory/commerce/calendar-reserve-occurrence.md

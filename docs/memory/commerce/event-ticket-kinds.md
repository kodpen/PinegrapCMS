---
name: event-ticket-kinds
description: Ticket kinds of a calendar event (Edit Event, "Ticket kinds"): several products sharing a date's places, "Places per piece", "Most per date", "Bookings close", the function that answers them
module: event_ticket_kinds
---

## Which products does an event sell?
- One function answers: `pg_event_ticket_kinds($event_id)` (`includes/fn/event_ticket_kinds.php`): the rows of `calendar_event_products` in `sort_order` or, with none, the event's own product taking one place. `pg_event_ticket_kinds_prime($ids)` reads all a list of events asks (rows, pieces sold, products offered) in 4 queries, for one event or sixty. Nothing else reads `calendar_events.product_id` for it (a test lists the files that name the column).
- Is a product some event's ticket: `pg_event_ticket_product_sql()`.
- `product_id` stays the first kind. Every write goes through `pg_event_ticket_kinds_save()`: Edit and Create Event, Duplicate (`pg_event_ticket_kinds_copy()`) and a deleted product (`pg_event_ticket_kinds_forget_product()`: the next kind moves up). The API and the Workspace create events without a product.
- The file is loaded by `require_once` in each function that calls it, never by `functions.php`. A load inside an `if` serves that `if` alone: every call outside it needs its own (the cart without a reservation failed on it; a test reads all callers).
- Saves take turns, whatever their event (`pg_turn_take('calendar_event_products')`, #24275): two at once ended in a deadlock.
- An event with one product, one place a piece and no most per date has no row and stays as it was; saving it writes none.

## How is a date's count shared?
- A piece takes its kind's places (a family 4, a child in arms 0) at completion; `order_items.places_taken` keeps the places the line took, not its pieces.
- A cancel, refund or restore reads the places a piece took from the line (`order_items.piece_places`), before the kind of today: a kind changed or taken off after the sale gives back what was taken.
- `check_reservations()` cuts the cart over all its lines (`pg_event_kind_take()`) and drops a piece without a place that stands alone on its date.
- As before kinds, two orders paid at the same moment can pass the check together: neither is refused after its payment, the `oversold` bell names it, for a most per date too, with or without a limit of places (`pg_order_complete_places_short()`, #22438).

## What is "Most per date"?
- The most pieces of a kind on one date, 0 for none, counted from placed orders less refunded units (`pg_event_kind_left()`), read anew at each question outside a primed list, so a cancel frees it with "Tickets" off too, and also where the event does not limit its places.
- `pg_event_date_full()`: fewer places left than one piece takes, or the most is sold. The waiting list follows it.

## What does "Bookings close" do?
- `calendar_events.reservations_close_minutes` before a date's start; 0 sells until the date ends. At most a year. The event page, the Reserve button, the cart, the waiting list and an entry of "Day with times" read "Closed", never full.
- A series that shares its places sells in the cart until its last date closes (`pg_event_sale_closed_for_line()`).

## What does the site offer with several kinds?
- A row a kind with a quantity each: `event-ticket-kinds-site.md`. A product switched off, deleted or in the Recycle Bin is passed over; sold tickets stay valid.
- `GET /calendars/events` gives `reservations.ticket_kinds` and `close_minutes`, read only.

## How is the form posted?
- The first row as `product_id`, the others `kind_product[]`; `kind_places[]` and `kind_max[]` one a row (`includes/forms/calendar_event_kinds_form.php`, `assets/js/pg_ticket_kinds.js`). A form without `kind_places` keeps the stored kinds and changes the first product.

Tests: `tests/event_ticket_kinds_test.php`. PR #20779.

Related: [[event-tickets]], [[reservation-spots-write]], [[calendar-reserve-occurrence]], [[event-tickets-waiting-list-requests]], [[calendar-day-with-times]], [[event-check-in-day]]

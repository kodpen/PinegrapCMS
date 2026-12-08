---
name: bug-hunt-areas-reserve-calendar-event
description: Bug hunt of reserving a calendar event from the site (reserve_calendar_event.php): what was read, the three faults fixed (line occurrence, disabled product, calendars off), what was read clean
---

## What was read?
- `pinegrap/reserve_calendar_event.php` and `tests/reserve_calendar_event_test.php`; for comparison the legacy event page (`get_calendar_event_view_screen_content.php`), the event view widget (`_render_system_widget_calendar_event_view()` in `includes/fn/widgets.php`), `get_calendar_event()`, `add_order_item()`, the cart's `check_reservations()` and the order completion's `pg_order_complete_line_reservation()`.

## What was fixed?
- Line occurrence: an event that no longer repeats but keeps an old repeat count (or has an unknown repeat type) reads its places on number 0, while the handler kept the posted `recurrence_number` on the cart line (it tested `total_recurrence_number`, not `recurrence`). The completed order took the places off another row and the event never filled up. The line now takes `pg_stock_notify_event_date()`, the rule `get_calendar_event()` reads places by.
- Disabled product: the page hides Reserve for a switched-off product, but a page opened before was still posted; `add_order_item()` refused the line and the visitor went on to the next page as if it were in the cart. The handler now sends the visitor back with the cart's "Sorry, that product could not be added…" message, also when `add_order_item()` returns false.
- Calendars off: the cart checks no reservation and a completed order takes no place, yet a posted Reserve form still put the line in the cart. It is now refused with "Reservations are not allowed for this calendar event."

## What was read clean?
- Full date and stock: `remaining_reservation_spots.number_of_remaining_spots` and `products.inventory_quantity` are unsigned, so the `== 0` tests cannot miss a negative count.
- Double submit: a second click adds one to the same line; the cart (`check_reservations()`) lowers a line above the places left, with a notice.
- Waiting list: `pg_stock_notify_event_request()` answers "open" for a date with places and refuses a date that cannot be reserved.
- Messages after the redirect show on a designed page: the widget names its messages node `reserve_calendar_event`.

## What was left?
- A deleted Next Page sends the visitor to the home page after the line is added. The event form requires Next Page; a later deletion is rare, so it was left.

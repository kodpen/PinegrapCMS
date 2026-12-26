---
name: calendar-reserve-occurrence
description: Which occurrence of a calendar event a visitor may reserve through reserve_calendar_event.php, why a posted number is checked, and when a series with shared places leaves the cart
module: calendar_writes, calendar, ecommerce
---

## Which occurrence may a visitor reserve?
- `reserve_calendar_event.php` asks `pg_calendar_reserve_occurrence_ok()` (`includes/fn/calendar_writes.php`) before it adds the line.
- The posted `recurrence_number` is empty (the first occurrence) or digits; anything else is refused.
- A recurring event (`recurrence = 1`) takes only 0 up to its stored repeat count (0 alone when none is stored), and not a number in `calendar_event_exceptions` (an occurrence removed from the calendar), whether its spots are separate per occurrence or shared.
- Shared spots book order line number 0, but the posted number still dates the occurrence that the "event has ended" check reads. Until the fix in PR "Bug hunt: calendars and event locations write path" a hand-typed number past the last occurrence put a finished series in the future and took a paid reservation for it.
- A single event ignores the number, so only the digit rule applies.
- The cart line takes `pg_stock_notify_event_date()`: the posted number only for a repeating event (`recurrence = 1`) with separate places, else 0. Until the reserve hunt fix the handler tested the stored repeat count, so an event that no longer repeats booked the posted number and its places were never taken.

## Does the event page keep the same rule?
- Yes: the calendar event view page and the calendar event widget draw an occurrence only when `pg_calendar_event_occurrence_takes_place()` (`includes/fn/calendar.php`, over the same `pg_calendar_reserve_occurrence_ok()`) allows it; otherwise the not-found message. Before, a number past the series or a removed date showed with its date, places and Reserve button.

## Does the cart check the date again?
- Yes, for a repeating event with separate places: `check_reservations()` drops a line whose date was removed or lies past a shortened series (`pg_calendar_reserved_date_gone()`), with the "no longer available" notice. Shared places and single events have no date to lose there.

## When does a series with shared places end in the cart?
- When its last date that was not removed ends: `check_reservations()` asks `check_for_recurring_instance_in_the_future()` (`includes/fn/ecommerce.php`) once the first date has passed; that reads the event and hands it to the pure `pg_calendar_event_repeat_left()` (`includes/fn/calendar.php`).
- A date comes from `pg_calendar_occurrence_date()`, its end from `pg_calendar_occurrence_window()`, as on the event page and in the room check. The walk stops at the first date left, so a huge stored repeat count stays cheap.
- Until #17656 (PR #17748) the cart had its own copy of the repeat rule and took the end as the start plus the first date's seconds: an event first held on the night the clocks go forward left the cart an hour early on its later dates, one first held as they go back stayed an hour late.
- An event that no longer repeats but keeps an old repeat count has no repeat left. Tests: `tests/cart_repeating_event_end_test.php`.

- A line whose date's sale closed ("Bookings close") is dropped too: `event-ticket-kinds.md`.

## What did it fix?
- The number came from the hidden field of the event page (the link's `recurrence_number`) unchecked. A number past the last occurrence, or a removed one, had no `remaining_reservation_spots` row, so `get_calendar_event()` gave the initial spots: a full event could be booked again, and the visitor paid for a date that does not take place.

## Which page does the designed event page post?
- The calendar event view widget's reservation form posts `page_id` from `pg_sw_drawn_page_id()` (the page being drawn, home page included). `_pg_sw_current_page_id()` reads only `?page=`, so on the home page it posted 0 and `reserve_calendar_event.php` refused every reservation as a page that does not exist.

---
name: event-reservations-hunt
description: Bug hunt of calendar event reservations and tickets (2026-12-12): the oversold place count, the removed date left in the cart, the duplicate places row (#15309), what read clean
module: order_completion, calendar_writes, reservation_spots
---

## What was the area?
- A visitor reserving on the site (`reserve_calendar_event.php`, the event page and widget's Reserve form), the cart's reservation check (`check_reservations()`), the order completion's place count (`pg_order_complete_line_reservation()`), places back on cancel, restore and refunded return, the waiting list line, and `GET /calendars/events/{id}/reservations` and `/tickets`.

## What was fixed?
- An order whose line took more places than the date had left (sold out while the payment was pending) ran `number_of_remaining_spots - n` on the unsigned column: MySQL error 1690, and the completion stopped with "Query failed." after the payment. The take now stops at 0, and a first reservation never stores below 0.
- Two first reservations of one date at once left two rows (#15309, architect's decision): every write of a date now goes through `pg_reservation_spots_write()` under a named lock (`reservation-spots-write.md`).
- A date of a repeating event with separate places that was removed from the calendar (or cut off by a shorter series) after the visitor put it in the cart went through checkout. `check_reservations()` now drops the line with "no longer available" (`pg_calendar_reserved_date_gone()`).

- Two recipients who reserve one date are two lines, and each was held alone against the places left: 4 of 3 were sold (#19208). `check_reservations()` now carries the places the lines before took (`pg_cart_reservation_take()`), by event and the date the places are counted on (`pg_stock_notify_event_date()`: a series that shares its places is one date), oldest line first. Fewer left cuts the line, none left removes it with the "limited" notice.

## What was read clean?
- The reserve handler's gates: calendars off, page and calendar check, published, reservations on, product gone or off, occurrence check, ended, view access, full date and stock.
- Places back on cancel and restore and a refunded return (`pg_order_event_places_sql()`, never below 0, refunded units left out), the waiting list state and answers, the cart's spots and quantity lowering, the reservation and ticket API routes (status filter, cursor, counts, customer gate).

## What was left?
- An order screen or receipt line of a deleted event reads offsets of `false` (blank name, PHP warning); cosmetic, not changed.

Related: docs/memory/commerce/calendar-reserve-occurrence.md, docs/memory/commerce/event-tickets.md

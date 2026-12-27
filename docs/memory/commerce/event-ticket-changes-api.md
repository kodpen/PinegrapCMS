---
name: event-ticket-changes-api
description: The API writes on an order reservation (move to another date, fewer pieces), what they ask, a call sent twice, a dry run, and the events reservation moved, reduced and day closed
---

## What may an application do with a sold reservation?
- Architect (2026-12-27): move a line to another date and make an unpaid line smaller, behind the screens' own functions and refusals, with a dry run; one line a call, no route for many.
- `POST /orders/{id}/reservations/{line_id}/move` and `…/reduce` (`includes/api/resources/order_reservations.php`), over `pg_event_ticket_move()` and `pg_event_ticket_fewer()`.
- Closing a day has no write: `skipped_occurrences` of an event reads it, `calendar_day.closed` tells it.

## What do they ask?
- Both `orders:write`. Moving asks the event's right on the screen, so the call needs `calendars:write` too and an owner who may manage the event.
- `notify` has no default: without it the call is refused (422). An agent never mails a buyer by leaving a field out.
- The smaller line is given as the pieces that stay, with the order's total as it was read: another one is 409 `total_changed`.

## Sent twice?
- A line that stands on that date, or has that many pieces, answers `changed` false with 200: nothing is written, nobody is mailed.

## How is a dry run judged?
- The real write runs in its transaction and is rolled back (`$try` of `pg_event_ticket_move_write()` and `pg_event_ticket_fewer_write()`), so it knows every refusal, the places included.

## Which events are there?
- `calendar_event.reservation_moved`, `calendar_event.reservation_reduced` (`orders:read`), `calendar_day.closed` (`calendars:read`), announced by the functions, so staff's changes tell them as well. Webhooks only: no flow starts on them yet.

Tests: `tests/api_order_reservations_test.php`, `tests/event_ticket_move_test.php`, `tests/event_ticket_fewer_test.php`.

Related: docs/memory/commerce/event-ticket-move.md, docs/memory/commerce/event-ticket-fewer-pieces.md, docs/memory/commerce/event-visitors-by-kind.md

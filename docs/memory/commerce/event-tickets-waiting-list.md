---
name: event-tickets-waiting-list
description: Event tickets TK4: a cancelled order's places back (tickets on), taken again on restore; the waiting list of a full date in stock_notify (11.0.248), its line, request, send and the product/event split
module: stock_notify
---

## When do places come back?
- `process_order_cancellation()` calls `pg_order_event_places_cancelled()` after the tickets are voided; `pg_order_restore_cancelled()` calls `pg_order_event_places_restored()` (`includes/fn/ecommerce.php`).
- Only with tickets on (`pg_event_tickets_on()`) and the calendars on; off, a cancel gives nothing back, as before (owner, agent channel poll 88).
- `pg_order_event_places()` (pure): reservation lines of an event with `reservations = 1` and `limit_reservations = 1`, places summed per date (a piece takes its kind's, `event-ticket-kinds.md`). The date is `pg_stock_notify_event_date()`: the occurrence for a recurring event with separate spots, else 0.
- Cancel: the places the lines got, less those refunds opened (`order-places-taken.md`); a date's orders sold without a place get them first and only the rest mails the list (`oversold-place-covers-order.md`). Restore: down again, never below 0 (a place a waiting visitor took stays theirs). A date with no `remaining_reservation_spots` row is left alone: it reads the initial spots already.
- The cancel's guarded status write runs it once per cancellation. A switch turned off between cancel and restore leaves the places given back, and the restored line then holds none.
- Architect (2026-12-20, agent channel message 4592): an order cancelled with tickets off takes no places when tickets were switched on before the restore (#17077, PR #17079).
- How the restore tells it: by the note its cancel left (`event-places-restore-note.md`). Until #23231 it went by the tickets brought back from void, so an order sold before tickets were on took none.

## Where is the waiting list kept?
- `stock_notify`, step 11.0.248: `calendar_event_id`, `recurrence_number` (INT UNSIGNED, default 0), `idx_event_sent (calendar_event_id, recurrence_number, sent_at)`. An event's request has the kind of ticket waited for in `product_id`, 0 for any (`event-ticket-kinds-site.md`); older rows are products'.
- Architect (2026-11-20, agent channel message 10143): the two columns and the index confirmed (owner's permission: poll 91); a deleted event's rows go with it; the export shows the event and its date.
- `pg_stock_notify_waiting_where()` is the only WHERE of waiting rows: a product pins its own id and `calendar_event_id = 0`, an event pins the event and date, so a product's notice never mails an event's requests, nor the reverse.
- Erasure by address or account, the trim and the account delete cover these rows. Deleting an event (Edit Event, the API, the Workspace) calls `pg_stock_notify_forget_event()`. The export adds `event_name` and `event_date` (the date's start, `pg_stock_notify_export_event_dates()`).

- Who may ask and when the mail goes: `event-tickets-waiting-list-requests.md`.

Tests: `tests/event_waiting_list_test.php` (step run twice on stubs).

Related: docs/memory/commerce/event-tickets-model.md, docs/memory/commerce/back-in-stock-notices.md, docs/memory/commerce/event-tickets.md

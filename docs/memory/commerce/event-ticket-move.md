---
name: event-ticket-move
description: Staff move sold tickets to another date ("Move to another date" on View Order and on Ticket check-in's list): what may be moved and where, the places, the reminders, the message, the rights
module: event_ticket_move, event_ticket_move_html
---

## How is a sold ticket moved to another date?
- "Move to another date" on a reservation line of View Order, or on a guest's row at the door, opens a window: what moves (pieces × kind, read only), the dates with enough places from a day on with their places left, "Tell the buyer by e-mail" (on), "Move" (`move_event_ticket.php`).
- To another date of the same event, or of a published event that sells the same product. The price paid stays, no money field is touched, nothing changes in the ERP.
- The whole line moves, never a part: a line holds one date, a ticket's code is drawn from its line and unit, and invoice lines stand for order lines by their position. At the door a guest's row moves the whole reservation.
- The tickets keep their codes: the old paper is answered "For another event or date" with the new day under the old date, and is valid on the new one.

## What is not moved?
- A line with a ticket already checked in (a series ticket: entered on any date), a cancelled order's, one whose every piece was refunded. The window says which. An unpaid placed order moves.
- Refunded pieces stay void; only the pieces that stand take places on the new date.
- Not offered: a date that is over, removed, without enough places, or past the kind's "Most per date". "Bookings close" does not bind staff. A series that shares its places is one choice.
- A reservation on a removed date can be moved (its guests are still listed at the door).

## How are the places kept right?
- `pg_event_ticket_move_write()`: the locks of both dates (`reservation-spots-write.md`) in one order, a transaction, the order's row held, everything read anew, then the line, its tickets, `take` on the new date, `give` on the old. A lock not had in 10 seconds moves nothing.
- The old date is posted with the move: pressed twice, or moved by two people, the second finds the line gone and moves nothing.
- With "Tickets" off the old places come back too (a cancel gives none back then).
- A piece takes the places of its kind on the new event. `places_taken` is written anew, NULL where the new event has no limit.
- A piece without a place may be moved away from the one it was sold beside: line by line is the only way.

## What follows a move?
- The old date's waiting list is mailed as on a cancel, also when only a "Most per date" opened.
- Reminders timed from the old start or end are cancelled and made anew by the new event's profiles; another waiting message about the reservation names the new date. With another reservation of the same contact on the old date its messages stay. Without this the old reminder was sent: the job cancels one only while the order still has a line on that date.
- Open flow runs the reservation started carry the new event, date, start and end.
- The buyer gets the message of a moved event (Before, Now, the tickets page) with "Order #…: 2 × Adult" in front, in the order's language, by text where the order has no address.
- The new `.ics` of a series date has its own UID: an old entry in the buyer's calendar stays until they remove it.
- Site Log: who, the order, pieces × kind, from and to. No webhook or API yet (plan step TT9).

## Who may move?
- Who may check in both events' tickets (`pg_check_in_allowed()`), on View Order too: commerce rights alone get no button, and `move_event_ticket.php` answers them 404.

## What does it cost?
- 60 daily entries of a year each and 5,000 tickets today (sandbox, MariaDB 10.11, 2026-12-26): the window 185 ms, 17 queries, 22 KB; the move with its message 20 ms, 68 queries. The door's list of the day stays at 46 ms (confirmed 1, 2026-12-26).

Tests: `tests/event_ticket_move_test.php`.

Related: docs/memory/commerce/event-tickets.md, docs/memory/commerce/event-ticket-kinds.md, docs/memory/commerce/event-changed-notice.md, docs/memory/commerce/event-check-in-list.md

---
name: booking-agenda-rooms
description: Rooms and devices on the staff's booking screens: the agenda's cards, the filter "Room or device", what is marked, New booking's line on what it takes, the selects of Edit Booking, what a move says
module: booking_agenda_rooms
---

## Where does the agenda name a room or device?
- A line of its own under the customer and the service on a card (day and week), a column "Room or device" in the list view (on a phone under the service, whose card shows the first columns only), only on a site with a room or device. A long name is cut with the whole text in its `title`; the booking itself shows it whole.
- `pg_booking_agenda_rows()` with `$resource_id` set (0: every one) reads `took_resources` with the rows and `pg_booking_agenda_rows_rooms()` the names in one query for all of them. Without it (dashboard, a site with no room) the query is the one of before, to the letter.

## What does the filter "Room or device" hold?
- `?resource=<id>`, kept by the arrows, the chips and the views (`pg_booking_agenda_rooms()`). A switched-off one is listed, marked "(switched off)", while a booking of the shown days and status chips has it or it is the one chosen.
- A viewer who sees only their own bookings gets the ones their own bookings took; another id in the address is no filter, so it tells nothing of a colleague's booking. With none there is no select.

## Which bookings are marked?
- A requested, confirmed or held one that has not ended and has a room or device switched off or out of use in what is left of it (`pg_booking_agenda_room_faults()`): "Room 1 is switched off", "Room 1 is out of use at this time". A finished one needs nobody to act and is not marked.

## What does New booking say?
- The free times are the engine's (`pg_booking_agenda_service_on()` reads the needs once for the times and for the names). What will be taken: one line under Time when it is the same at every start, else after each time in the select.
- A refused time says which side ran out, staff member or room (`pg_booking_agenda_taken_text()` asks the engine again without the needs). The answer of the write stays `taken`.

## How is a room changed on Edit Booking?
- For a booking under way only what is left of it counts (`pg_booking_service_rest()`): a device that came back an hour ago is offered. Before, only one free since the start was (#22973).
- A select a need, with the free ones of its group and the one taken now, for a requested or confirmed booking that has its slot and has not ended; else, or with nothing to choose from, it is text. What the booking has beyond the service's needs of today, a second one of the same need included, stays and is text.
- The choice goes with the status and the details in one UPDATE inside the locks (`pg_booking_agenda_status_write()`'s `$rooms`, `pg_booking_resource_chosen()`), so `updated_at` rises. One taken meanwhile is refused beside its select and nothing is written; what was typed stays.
- A change to cancelled, no-show or done leaves the rooms as they are.
- The customer is not written to about another room; with "Name it to the customer" on, the help under the select says so.

## What does "Move or hand over" say?
- Each free time that would change the room names the new one; after the move the notice says from which to which.

## What goes into the audit trail?
- The field `resources`: the names before and after, only where there are any.

## What does it cost?
- A site without a room: the agenda asks one query more (the empty list), Edit Booking and New booking none, and the HTML is the one of before to the byte. With rooms the agenda asks 48 queries for 8 bookings and for 48 (45 before) (confirmed 1, 2026-12-27).

## Who does not name the room?
- The staff's bell line and the staff member's own calendar (Workspace, Google, Outlook) name the service and the customer only.

Test: `tests/booking_agenda_rooms_test.php`.

Related: docs/memory/ui/booking-agenda.md, docs/memory/commerce/booking-resources-taken.md, docs/memory/commerce/booking-resources-model.md

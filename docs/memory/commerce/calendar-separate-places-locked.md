---
name: calendar-separate-places-locked
description: Edit Event's "Manage Reservations Separately" switch cannot change while a placed order holds places of the event (#18560): what counts as sold, what the screen shows, what was left
module: calendar_writes
---

## When can "Manage Reservations Separately" change?
- Only while no order holds a place of the event, on any date. Reason: `remaining_reservation_spots` has a row per date with separate places and one row on date 0 with shared places; a switch left the sold places on rows nobody read, so the event was sold past its size.
- An order holds a place when its line counts in `pg_reservation_spots_recount()` (placed, not cancelled, not saved for later) and its refunds, returns or View Order's refund by lines, did not take all of its units (`event-refunded-places-read.md`). An unfinished cart holds none.
- Once every such order is cancelled or fully refunded, the switch opens again.
- `pg_calendar_event_separate_change_ok()` (stored value, sent value, sold or not) decides; `pg_calendar_event_places_sold()` reads the orders. A read that fails counts as sold.

## What does Edit Event show and save?
- The switch is disabled with "Places of this event are sold, so this cannot be changed." under it. A disabled box is not posted, and neither is an unticked one, so a hidden field of the same name carries the stored value: without it a locked box and a box just unticked look alike to the server.
- A form opened before the first sale and saved after it with the switch moved is refused with the same sentence under the field. Everything else typed stays; the switch shows the stored value again.

## Does switching Repeat off get round it?
- No. Repeat off reads and writes date 0 whatever the switch says, but the stored setting and the other dates' rows stay, so Repeat on again finds every sold place counted as before. Repeat is therefore not locked.

## Who else writes the setting?
- Create Event, Duplicate, the Site API's create and the Workspace change card's create: a new event has no sales. The API's update and the change card's update do not write it. A new writer of an existing event's setting asks `pg_calendar_event_separate_change_ok()` first.

## What was left?
- Events switched while places were sold, before this lock: their counts are not repaired. Remaining Spots on Edit Event corrects them by hand.
- Tickets needed nothing: the setting stays, so a ticket keeps its meaning.
- A refused switch drew liveform's inline red border as a square frame inside its rounded one; this field drops the inline border, other panel switches still have it (#18666).

Test: `tests/calendar_separate_places_test.php`.

Related: docs/memory/commerce/reservation-spots-write.md, docs/memory/commerce/event-changed-after-sale-hunt.md, docs/memory/ui/calendar-event-edit-screen.md

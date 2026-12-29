---
name: assistant-agenda-cards-hunt
description: Bug hunt of the calendar, booking and room changes an assistant proposes on a card (#22704): what was fixed, what read clean, what was left
module: calendar_event_days
---

## What was read?
- `includes/workspace/ai_agenda_kinds.php`, `ai_booking_room_kinds.php`, `ai_times.php`, the kind `calendar_event` of `changes.php`, `change_calendar_day.php`, and the functions they end in, beside `edit_booking.php` and the event screens.

## What was fixed (#22704)?
- An all-day event proposed with its day alone was stored as ending at 00:00 of that day, so it was over from its first minute: gone from the upcoming list on the day itself. `ws_change_event_times_fill()` (`change_event_times.php`), called in `ws_changes_input()`, gives an all-day event 00:00 of its first day and 23:59 of its last, as the event screen does; the card shows the end.
- The card that deletes a repeating event said "This deletes the record for good" and nothing of its other dates: `ws_event_repeats_delete_warning()` says how many go and the last of them (`workspace-event-repeat-told.md`).
- A room's change of days proposed one day and applied the next was refused as "The record changed after … proposed this" when a day out of use had gone by: the kept value started at the day of the proposal, the room's own at today. `ws_ai_br_days_since()` drops the days gone by before the two are compared.

## Which places share the all-day rule?
- Every way into `ws_changes_input()`: a card, the drawer's new event and quick edit, `/create event`, flows. Rows stored before #22704 keep their 00:00 end until they are saved again.

## When does a new event sent without an end end?
- An hour after its start (`ws_change_event_times_hour()`, #23446), as a plan item does; the card shows it. An end equal to the start is refused as on the event screen. Before, it ended as it started, and Edit Calendar Event then refused every save of it.
- Such old events keep their times when another field changes.

## What read clean?
- A new booking (free time asked at the proposal and at Apply, `pg_booking_confirm()`), its statuses and mails, the warnings of its cards; a time with an offset or in UTC is turned to the site's zone; an hour the clocks skip is refused for a booking.
- A second Apply: the proposal's status is taken first. `booking_room` and `booking_needs` have no Undo. A calendar with events is not deleted.
- `closed_hours` over days the room has, a day given back meanwhile (still refused as changed), a room needed that is gone.

## What was left?
- The card of a new booking names its start, not its end; a day alone for a whole-day service shows as 12:00 AM.
- A booking hour that comes twice, on the night the clocks go back, is taken as the first of the two.
- A changed name, place or publishing of a repeating event has no line on its card (`workspace-event-repeat-told.md`).

## Tests
- `workspace_change_event_times_test.php`, `calendar_event_days_test.php`, `workspace_ai_booking_rooms_test.php`.

Related: docs/memory/workspace/pinegrap-ai-agenda-writes.md, docs/memory/workspace/assistant-booking-rooms.md

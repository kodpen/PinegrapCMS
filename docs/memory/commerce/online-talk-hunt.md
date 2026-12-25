---
name: online-talk-hunt
description: Bug hunt of an online talk from the sign-up to the recording (2026-12-23): who still gets a reminder, by campaign or by flow, the calendar file, what was left
module: calendar_event_changed
---

## Does a person who cancelled still get the reminder?
- No (#19092). The reminders of an event ("Calendar Event Reserved" profiles) are made at the sign-up as one campaign per person, with no order on the row. A cancelled or wholly returned order left them waiting, so a person who had given the place back was reminded.
- When such a message is due, the campaign job asks whether its contact still holds a place on that event's date (`pg_calendar_event_messages_cancel_unreserved()`) and cancels it when every placed order that held one is cancelled or returned. With no order found (a deleted one) the message stays.
- Nothing is decided at the cancel itself, so an order restored in time loses nothing.

## And when a flow sends the reminder?
- The converter makes a profile a flow that waits until `{{trigger.start_at}}`. Such a run knew nothing of a later change: it wrote at the old hour, and to people whose order was cancelled or whose date was removed.
- A moved event moves its open runs (`pg_calendar_event_flow_runs_follow()`, called by `pg_calendar_event_messages_follow()`): the `start_at` and `end_at` the run carries, and a Wait box whose date is exactly `{{trigger.start_at}}` or `{{trigger.end_at}}`. A box waiting for a time or for a written date keeps its own.
- The moment has passed but the event is still to come: the box ends now, as a waiting campaign goes at once. The new start has passed too: the wait is left as it was.
- A moved wait may be longer than the box's 90 days; it is not cut, or the reminder would be lost.
- The e-mail, SMS and WhatsApp boxes that write to the record's person ask as they send (`ws_flow_reservation_over_line()`): the date is gone, or this order line's place was given back. The box ends done with `sent` 0 and the reason; the run goes on.

## And the calendar file?
- It had no zone, no revision, and a second UID on the tickets page (issue #19121). Now a visitor in another zone gets the right hour and a later file moves the entry: `docs/memory/commerce/calendar-event-ics.md`.
- An entry saved from the tickets page before the change keeps its old UID, so a new file adds one beside it.

## What read clean?
- Places come back at a cancel only with event tickets on, as decided. An undone check-in cancels the waiting survey. A begun event closes its "before" messages.

## What was left?
- A calendar file already saved is not updated by itself: the visitor opens the new one.
- A join link typed into a campaign profile reaches the reminders still waiting (`core/campaign-waiting-present-text.md`).
- A reminder already sent is not sent again for the new date.
- Not read: the waiting list, the recording's page, the consent of the next invitation, the figures.

Tests: `tests/calendar_event_changed_test.php`, `tests/calendar_event_ics_test.php`.

Related: docs/memory/commerce/event-changed-after-sale-hunt.md, docs/memory/commerce/calendar-event-ics.md, docs/memory/core/campaign-profile-flow-map.md

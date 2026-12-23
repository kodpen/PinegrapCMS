---
name: online-talk-hunt
description: Bug hunt of an online talk held as a calendar event, from the sign-up to the recording (2026-12-23): who still gets a reminder, the calendar file, what read clean, what was left
module: calendar_event_changed
---

## Does a person who cancelled still get the reminder?
- No. The reminders of an event ("Calendar Event Reserved" profiles) are made at the sign-up as one campaign per person, with no order on the row. A cancelled or wholly returned order left them waiting, so a person who had given the place back was reminded the day before and an hour before.
- When such a message is due, the campaign job asks whether its contact still holds a place on that event's date and cancels it when every order that held one is cancelled, returned or deleted. Nothing is decided at the cancel itself, so an order restored in time loses nothing.

Related: docs/memory/commerce/event-changed-after-sale-hunt.md, docs/memory/commerce/calendar-event-ics.md

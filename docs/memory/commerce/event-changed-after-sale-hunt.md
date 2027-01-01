---
name: event-changed-after-sale-hunt
description: Bug hunt of an event moved, made smaller, removed or deleted after its tickets were sold (2026-12-23, #18555): waiting reminders cancelled or moved, ticket and door, places per date, what staff read
module: calendar_event_changed
---

## What happens to a reminder that waits for the event?
- A profile "before/after a reserved event" writes its campaign when the order is placed, with the start of that day. Nothing looked at the event again, so holders were sent to the old day, or to a deleted event.
- The event is deleted, or its date is removed from the series or cut off by a shorter one: `email_campaign_job.php` marks the campaign `cancelled` before it sends and writes a log line (`pg_calendar_event_messages_cancel_gone()`).
- The event is moved on Edit Event, through the API or by a change approved in the Workspace: the waiting campaign's start is worked out again from the new one (`pg_calendar_event_messages_waiting()` before the write, `pg_calendar_event_messages_follow()` after). A start changed by hand moves by as many days as the event; one already sent is not repeated.
- The reservation was cancelled or refunded whole: `pg_calendar_event_messages_cancel_unreserved()` marks its due campaign `cancelled` in the same job (by the order's contact, when none of its orders of that date stands). Asked when due, so an order restored before it loses nothing.
- An unpublished event keeps its reminders and tickets: off the site is not cancelled.

## What do the holder and the door see?
- Tickets page: "Not on the calendar" and a sentence to write to the site, no "Add to calendar", the `.ics` address 404. My Account does not count such tickets as valid. Before, both said "Valid" for a deleted event.
- The check-in list leaves such a date out. The ticket itself stays valid in the table, so a date put back works again.
- Whether a date takes place: `pg_calendar_event_date_gone()`; the shared places of a series (date 0) are gone only when no date is left.

## Are the places left counted right?
- Series with separate places: each reserved date has a row, so a new Initial Spots reached only the dates nobody had reserved, and a smaller hall was oversold. `pg_calendar_event_spots_follow()` moves every row by the difference, never below 0 and never above what the orders leave free. The open date keeps a Remaining Spots typed in the same save. Dates that gain places mail their waiting list.
- Which orders have a place then: `event-places-resized.md`.
- An event that does not repeat, or shares its places, still has Remaining Spots typed by staff on the same screen.

## What do staff read?
- The Delete question, the save that moves an event (a series only made longer moves nobody, `pg_calendar_event_moved()`) and Remove of one date say how many places are reserved on dates to come and whether holders will be told (`pg_calendar_event_places_reserved()`: placed orders, not cancelled, less the units refunds took, `event-refunded-places-read.md`).
- Holders are mailed only when staff turn on "Notify the people who reserved" (`event-changed-notice.md`).

## What was read clean?
- The cart drops a deleted event and a removed date (`event-reservations-hunt.md`); search leaves unpublished and deleted events out; pages print no Event structured data; the API's tickets and reservations of an event follow the event's own answer (deleted: 404).

Test: `tests/calendar_event_changed_test.php`.

Related: docs/memory/commerce/event-tickets-page.md, docs/memory/ui/calendar-event-edit-screen.md, docs/memory/core/campaign-profile-flow-map.md

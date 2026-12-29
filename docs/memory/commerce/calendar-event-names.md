---
name: calendar-event-names
description: Two calendar events of one name (a film at 16:00 and at 20:30) told apart where one is chosen or reported by name: hour, first date, number; the screens that use it
module: calendar_event_names
---

## How are two events of one name told apart?
- A repeating event has one hour a day, so a film shown twice a day is two events with one name. A list that prints names alone showed two equal lines, and nobody could tell which one they picked.
- `pg_calendar_event_names_apart($events)` (`includes/fn/calendar_event_names.php`; rows of name, start_time, all_day by event id): a name that repeats gets ", <hour>", then ", <first date>" where the hour is the same too, then " (#id)". A name that stands alone stays as it is. An all-day event has no hour and goes on to its date.
- Only the events of one list are compared: the name says which of the lines shown it is.
- `pg_calendar_event_names()` is the pure part. The texts are plain: the caller escapes them.

## Where is it used?
- "Visitors by kind", its event picker and CSV (#22781).
- Add and Edit survey, "Sent after", the Event choice of a survey after an event (#22801).
- Survey results grouped by event: the table, its export and `name` of `GET /feedback/summary?group=event`, beside `key`, the event's id.
- A campaign profile's Calendar Event (`get_calendar_event_options()`): there the name and the short description are compared as one label.
- Campaign Profiles, the Action Item column and `action_item` of the export, which the import skips (`pg_calendar_event_names_of($ids)`).

## Which places need nothing?
- Those that show a date or an hour already: the door's lists, moving a ticket, Workspace tags and search, the assistant's cards, order lines, the calendars, Studio's record search.
- `GET /calendars/visitors` gives `event_name` plain beside `event_id`.

Tests: `tests/calendar_event_names_test.php`.

Related: docs/memory/commerce/event-visitors-by-kind.md, docs/memory/ui/messages-area-survey-edit.md, docs/memory/platform/feedback-report.md

---
name: bell-event-waits
description: Bell line "Event waits for being published" (event_waits): who gets it when somebody without the publish right adds or changes a calendar event, one line an event, when it goes
module: calendar_event_waits
---

## When does the bell say that an event waits for being published?
- When a user who may not publish calendar events saves an unpublished event on Add Event or Edit Event, or duplicates one, and when a Workspace change or the API (its application's owner) writes one (#20191), by `pg_calendar_event_waits_saved()`, while its last date is not over (PR #19598). Before, nobody who may publish heard of it.
- One shared row in `notifications`, action `event_waits`, `reference_id` the event, `title` its name: a series has one line, never one a date. A second save only refreshes the name; who read it is not asked again.
- A draft of somebody who may publish makes no line.

## Who sees it?
- `pg_calendar_event_waits_visible()`: roles above User, and a User with calendar management, the publish right and one of the event's calendars. The author has no publish right, so never sees it.

## When does it go?
- Visibility reads the event itself: published on any screen, by the API or a Workspace change, or deleted, the line is gone for everybody at once. The row is deleted by the next save of a published event and when the event is deleted, on Edit Event, by a Workspace change or the API. Unpublished again by hand, a row not yet deleted shows again.

Tests: `tests/calendar_event_waits_test.php`, `tests/bell_row_test.php`.

Related: docs/memory/workspace/workspace-shared-rules-on-write.md, docs/memory/ui/bell-row.md, docs/memory/ui/bell-row-deleted-record.md

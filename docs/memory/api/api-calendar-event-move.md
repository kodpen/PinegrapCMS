---
name: api-calendar-event-move
description: External API POST /calendars/events/{id}: what moving an event (start, end, all_day) does to its cancelled repeats and its room bookings
---

## When does the API count an event as moved?
- `api_calendar_events_update()` (`includes/api/resources/calendars.php`) works the times out again whenever `start`, `end` or `all_day` is sent. The event is moved only when the result differs from the stored `start_time` / `end_time`; sending the same times, or a name alone, changes nothing about its repeats.

## What happens to the cancelled repeats when it moves?
- They are kept when only the clock time or the end changes: every repeat keeps its day, so a cancelled one stays cancelled. They are deleted (`calendar_event_exceptions` rows of the event) only when the first day changes, because a cancelled repeat is stored by its number in the series, not by its date, and the number then points at another day.
- The rule is the event screen's: `pg_calendar_event_exceptions_moved()` (`ui/calendars-and-events-hunt.md`), asked through `api_calendar_event_repeats_moved()`. The repeat pattern cannot be changed through the API, so only the start's date counts.
- The answer's `skipped_occurrences` lists the cancelled numbers that are left, empty after a move to another day; a dry run gives how many it would clear as `detail.skipped_occurrences_cleared` (absent when there is none).
- Symptoms fixed: a daily event moved one day forward kept `recurrence_number = 2`, so another day dropped off the calendar (#921, PR #1053); then a weekly class whose clock time alone changed lost every cancelled date, so the cancelled classes came back and could be reserved.

## Does a change proposed in the Workspace clear them?
- Yes, by the same rule: `ws_change_write_calendar_event()` (`includes/workspace/changes.php`) clears them when the first day changes and keeps them for a new clock time (`workspace/workspace-change-event-moved.md`).

## What about rooms?
- A one-off event that books a room is checked against the room's other bookings (409 `room_taken`); a repeating event that books a room is refused (409 `repeating_event_books_room`) and is moved on its own screen, which checks every repeat. `remaining_reservation_spots` is not touched: the API does not write the reservation fields.

## Are the people who reserved told?
- Only with `notify_reserved` true, false when not sent (#18720): `commerce/event-changed-notice.md`. A dry run tells nobody.
- Sent with it, the change and both deletes answer `reserved_told`: `people`, `email`, `text`, `waiting` (e-mails no scheduled job sends) and `not_told`. Counts alone, no name or number: `commerce/event-changed-notice-sms.md`.
- How many places are reserved is answered without it too: `reserved_places` (`api-calendar-reserved-places.md`).

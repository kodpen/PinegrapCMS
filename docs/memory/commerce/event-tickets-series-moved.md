---
name: event-tickets-series-moved
description: A series whose first day or repeat pattern changes after people were entered at the door: the entries go with their day, a coming date never reads "Checked in" (#23242)
module: event_checkins_moved
---

## What was wrong?
- `event_ticket_checkins` names the date entered by its number in the series. A course moved by a week kept the numbers, so an entry of 21 December became one of 28 December: at the door a paid guest who had not come yet read "Already checked in", and the evenings before counted the wrong people.

## What happens now?
- `pg_event_checkins_before()` reads the days before the event is saved, `pg_event_checkins_follow()` brings the entries after. Asked by Edit Event, `PATCH /calendars/events/{id}` and a Workspace change. A new writer of `start_time` or the repeat columns asks both too.
- The rule is `pg_event_checkins_moved()` (pure): an entry takes the number its day has now. One whose day left the series keeps its number when the date now on it is over, and is dropped when that date is today or to come, or when the ticket has an entry there already.
- A new clock time, or a longer series, changes nothing. An event that stops being a series keeps its entries.

## What is lost?
- A ticket entered only on a day that left the series: it reads as entered on the past date that took the number, and moving the series back does not bring the old day again.

## Tests?
- `tests/event_checkins_moved_test.php`. Tried on MariaDB with Edit Event and the door at 390 and 1440 px, and with the move over the API and MCP (2026-12-29).

Related: [[event-tickets-series]], [[event-tickets-check-in]], [[event-changed-after-sale-hunt]]

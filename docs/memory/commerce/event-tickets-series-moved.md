---
name: event-tickets-series-moved
description: The door's entries of a series whose days move, or that starts or stops repeating, go with their day; a coming date never reads "Checked in" (#23242, #23917)
module: event_checkins_moved
---

## What was wrong?
- `event_ticket_checkins` names the date entered by its number in the series. A course moved by a week kept the numbers, so an entry of 21 December became one of 28 December: at the door a paid guest who had not come yet read "Already checked in", and the evenings before counted the wrong people.

## What happens now?
- `pg_event_checkins_before()` reads the days before the event is saved, `pg_event_checkins_follow()` brings the entries after. Asked by Edit Event, `PATCH /calendars/events/{id}` and a Workspace change. A new writer of `start_time` or the repeat columns asks both too.
- The rule is `pg_event_checkins_moved()` (pure): an entry takes the number its day has now. One whose day left the series keeps its number when the date now on it is over, and is dropped when that date is today or to come, or when the ticket has an entry there already.
- A new clock time, or a longer series, changes nothing.

## What when the event starts or stops repeating (#23917)?
- Outside a series a ticket is marked used on its own row (`used_at`), in a series by an entry of the date. `pg_event_checkins_follow()` brings one into the other.
- One event made a series: each used ticket becomes the entry of its day and its row is valid again (dropped when that day is not in the series and date 0 is to come). Before, the row stayed used: every scan on a later date answered "could not be checked in", and the guest of tonight read valid.
- A series made one event: the entries of the date it has now make their tickets used; those of other days stay. Before, the guests let in tonight read valid again.
- Switched on again: the entries kept go to the day they were made on (`checked_at`, or the day before until six in the morning), as their numbers may stand for other days.
- Only Edit Event can switch the repeat. "Reserve each date separately" cannot change once places are sold.

## What is lost?
- A ticket entered only on a day that left the series: it reads as entered on the past date that took the number, and moving the series back does not bring the old day again.

## Tests?
- `tests/event_checkins_moved_test.php`. Tried on MariaDB with Edit Event and the door at 390 and 1440 px, and with the move over the API and MCP (2026-12-29).

Related: [[event-tickets-series]], [[event-tickets-check-in]], [[event-changed-after-sale-hunt]]

---
name: bookings-clock-change-hunt
description: Walk of bookings, events, queue numbers, volunteer hours and the jobs over the days summer time begins and ends (2026-12-26): what was fixed, what read clean, what was left
module: volunteer_shifts, bookings
---

## Which area was walked?
- A site in Europe/Berlin, America/New_York, Australia/Sydney and, without a change, Europe/Istanbul, on a sandbox whose PHP and database clocks were moved to the days themselves.

## How are volunteer hours counted that night?
- As time that passed: `core/volunteer-shift-rules.md`. Before, a night shift of seven or nine hours counted as eight, in the approval, the certificate and the report. Rows approved before keep what was approved.

## What read clean?
- Times offered: half hours give 46, 50 and 48 a day, none in the skipped hour, each of the repeated ones once; two people book the two 2:30s, a third is refused, an overlap too; a service keeps its length.
- Reminders and "until N hours before" count hours that pass; each reminder went once through `job.php`. The .ics is in UTC. A move across the change and a cancel.
- Repeating events (daily, weekly), a let of three nights over the change (3 nights), an all-day event, an event's .ics; a queue's day and closing time, past midnight and around the clock.
- "Move or hand over" onto the change day and back: the service keeps its length, the slot moves with it, a start off the steps is refused.
- A weekly class with places of its own on each date, 01:00 to 04:00 on the change day: full, over and next week's places at the right moments; its waiting list takes a request once and mails once when a place is freed.
- Queue numbers taken from 23:50 to past the change, a call and the lobby screen, at a place open until 04:00 and one open around the clock.
- `job.php` every 30 minutes through Berlin's skipped and repeated hours: each daily job ran once.

## What was left?
- A check-in or check-out typed by the clock inside the repeated hour does not say which of the two it is: the hours can be one off, the coordinator sees them before approving.
- Volunteer windows compare clock times: a shift that starts within half an hour before the spring change reads "Did not come" after fewer than 30 minutes, and check-out can stay closed for an hour after a check-in in the repeated hour.
- A repeating event wholly inside the skipped hour (02:30 to 03:00) stands at 03:30 with no length that day.
- How a booking in the repeated hour is told apart in words is issue #21232.
- Event tickets at the door were read only: a date goes by its number, its end by the calendar day.

Tests: `tests/bookings_clock_change_test.php`, `tests/volunteer_shifts_test.php`.

Related: docs/memory/commerce/bookings-model.md, docs/memory/commerce/booking-past-midnight.md, docs/memory/data/site-other-time-zone-hunt.md

---
name: booking-past-midnight
description: Booking hours past midnight: typed as two ranges, a service may run into the next day, which day a start belongs to; how staff read an end on another day
module: bookings, booking_agenda
---

## How are hours past midnight kept?
- As two ranges: Friday `21:00`-`24:00` (typed `00:00`, `ui/booking-settings-hours-ranges.md`) and Saturday `00:00`-`02:00`. One range that ends before it starts is refused.

## May a booking run across midnight?
- Yes (#19083): `pg_booking_slots()` lets a service that starts in a range ending at `24:00` go on into the next day's first range when that one starts at `00:00`. `pg_booking_day_ranges()` gives a day's hours (special hours, else none on a holiday, else the weekly ones) for both days.
- Before, a 90 minute service was not offered after 22:30 by a branch open until 02:00.
- A start after midnight belongs to the next day and is listed there only.
- A service of 24 hours stays inside its day and starts with it, whatever the slot step: started later it would take two days.
- A gap at midnight, a day off, a holiday or shorter special hours of the next day end the hours where they say.

## How do staff read a time whose end is on another day?
- With the end's date: `3/13/2027 12:00 AM – 3/14/2027 12:00 AM`, `22:00 – 9/1/2027 02:00`. `pg_booking_agenda_range($start, $end, $with_date)` writes every range of the staff screens: Edit Booking's Time row, the times of New booking and of "Move or hand over", the cards of Bookings by day and week.
- The end names its day from 82,800 seconds on (a whole day of 23 hours) or when it falls on another date. An evening until exactly midnight stays `18:00 – 00:00`.
- Before (#19333), a whole day read "12:00 AM – 12:00 AM" to staff.
- The bookings screens call `log_activity()` without a second argument: it is the user name, and a word there ("ACTIVITY") stood in the Site Log as the user.
- What the customer reads (`pg_booking_message_times()`) dates the end of a whole day only; a night booking stays `22:00 – 02:00` there.
- An end that is offered comes from `pg_booking_end_at()`, never from start plus minutes: a whole day is 23 or 25 hours when the clocks change.
- In the hour the clocks repeat, New booking and "Move or hand over" name the zone of two times that read the same (`1:00 AM – 1:30 AM CDT`, `… CST`: `pg_booking_agenda_slot_labels()`), and a range that would read backwards names it on both ends. Before, New booking kept its times by their text and offered only the second of the two.

## On which days do the staff screens draw it?
- Bookings by day and by week: on every day it touches (#20061), as the Workspace calendars do. On a later day it reads from the day's first minute, `00:00 – 02:00`, with "Started at 12/23/2026 22:00" under it; both pieces open the same booking, and each day's count holds it. One that ends exactly at midnight is not on the next day.
- Before, a night stood on its first day only, so the staff of the second day read the place as free.
- `pg_booking_agenda_rows(…, $under_way = true)` also reads what began up to two days before the period and is still on (a service is a day at most); `pg_booking_agenda_by_day()` adds `piece_start`. The staff member's own scope is the same condition.
- The month's list names a booking once, on its start. The dashboard's Bookings card lists one still on from yesterday, its time with the date.

Tests: `tests/three_branches_hunt_test.php`, `tests/booking_agenda_test.php`.

Related: docs/memory/commerce/bookings-model.md

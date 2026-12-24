---
name: walk-in-queue-day
description: Which day a walk-in queue number belongs to: the day its opening began, so a place open past midnight keeps its numbers, cap and waiting people until it closes (#19136)
module: walk_in_queue
---

## Which day is it for a queue place now?
- Architect (2026-12-23, #19136): the day its opening began. A place open on Friday from 18:00 to 00:00 and on Saturday from 00:00 to 02:00 is on Friday until 02:00: its numbering, desk, lobby screen, kiosk, count, cap and report.
- A place that is not open across midnight keeps the calendar day in the site's zone, also with no hours and while closed.
- `pg_waiting_day($hours, $exceptions, $now, $zone)` answers it (pure); every reader asks `pg_waiting_place_day($place, $now)`. `pg_waiting_today()` (the calendar day) is left for `walk_in_queue_tickets.php` alone.

## When does an evening run on?
- When its last range ends at 24:00 and the next day's first range starts at 00:00 (`pg_waiting_night_ends_at()`); a dated day off or special hours count as that day's hours.
- `pg_waiting_closes_at()` then gives the end of the hours after midnight, so a number is not refused as "closing" at 23:50.
- The day never changes before the closing time given: a number taken is still on the desk's day when its turn comes. A test walks whole weeks for it.

## What of a place open 24 hours for several days?
- A day open from 00:00 to 24:00 is an opening of its own, so the calendar day holds: joined to the evening before, the place would stay on one day for ever and its count and cap would never start again.
- So at midnight such a place still starts again at 001, and who waits then is not called.

## Which symptom was it?
- At 23:50 a place open until 02:00 refused numbers as closing; at 00:00 everybody waiting left the desk, the lobby screen and the count, and their page said they had left.

Tests: `tests/walk_in_queue_day_test.php`

Related: docs/memory/commerce/walk-in-queue-rules.md, docs/memory/commerce/walk-in-queue-desk.md

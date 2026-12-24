---
name: walk-in-queue-day
description: Which day a walk-in queue number belongs to: the day its opening began, kept until the next opening for a place open past midnight, so its numbers, cap and waiting people outlive 00:00 (#19136)
module: walk_in_queue
---

## Which day is it for a queue place now?
- Architect (2026-12-24, #19136): numbers stop when the opening ends, and the place's day stays the day that opening began until its next opening begins, so the desk still calls and closes the last people. A desk that shows Friday on Saturday noon while the place is shut is right.
- Example: Friday 18:00 to 00:00 and Saturday 00:00 to 02:00. It is Friday until the next opening: for the numbering, desk, lobby screen, kiosk, count, cap, bookings joined and report.
- A place that is not open across midnight keeps the calendar day in the site's zone, also with no hours.
- `pg_waiting_day($hours, $exceptions, $now, $zone)` answers it (pure); every reader asks `pg_waiting_place_day($place, $now)`. No reader works out "today" itself.

## When does an evening run on?
- When its last range ends at 24:00 and the next day's first range starts at 00:00 (`pg_waiting_night_ends_at()`); a day off or special hours count as that day's hours.
- `pg_waiting_closes_at()` then gives the end of the hours after midnight, so a number is not refused as "closing" at 23:50.
- The day never changes before the closing time given; a test walks whole weeks for it.

## What of a place open 24 hours for several days?
- Owner (2026-12-24, #19443): whoever waits or is called at 00:00 stays in the queue and is called first; the new day's first number of a service is one more than the highest still waiting or called, 001 with nobody left, so no two people in the place hold the same number.
- Each calendar day stays a day of its own: the daily cap and the report count the numbers taken on it. A day open from 00:00 to 24:00 is not joined to the evening before, or the count and the cap would never start again.

## Which symptom was it?
- At 23:50 a place open until 02:00 refused numbers as closing; at 00:00 everybody waiting left the desk, the lobby screen and the count, and their page said they had left.

Tests: `tests/walk_in_queue_day_test.php`

Related: docs/memory/commerce/walk-in-queue-rules.md, docs/memory/commerce/walk-in-queue-desk.md

---
name: bug-hunt-areas-volunteer-shifts-tab
description: Bug hunt of a volunteer programme's Shifts tab (2026-12-06, PR #14146): the board, the place filter, Add shift, a shift's drawer; four faults fixed, what read clean
module: volunteer_board_view
---

## What was the area?
- `includes/fn/volunteer_board_view.php` (the board, the week line, the place filter, the Add shift drawer, a shift's drawer), with the helpers of `includes/fn/volunteer_board.php` it calls.
- Earlier hunts of the volunteer code: `bug-hunt-areas-volunteer-shifts.md`, `bug-hunt-areas-volunteers.md`, `bug-hunt-areas-volunteer-hours.md`.

## What did it fix? (PR #14146)
- The place filter disappeared in a week where the chosen place had no shift and only one other place had: every day read "No shifts." with no way back to All places. `pg_volunteer_board_places_html()` keeps a chosen place in the control.
- A shift starting at a time a spring clock change skips (01:30 in London) read an hour later on the board, in its drawer and in every message using `pg_volunteer_shift_when()`. The stored wall-clock time is now shown as is (`pg_volunteer_shift_clock()`).
- At 390 px the toolbar's three buttons (Add shift, Copy last week, Pause/Open) stood in the primary slot, whose phone row never wraps, and pushed the page sideways. Copy last week and Pause/Open are now the secondary slot (`edit_volunteer_programme.php`).
- A paused programme's shift drawer said "Nobody to ask: every role is full…"; `pg_volunteer_call_hint()` now says the programme is paused.

## What read clean?
- Escaping: place, note, role names, volunteer names and the pill text all pass through `h()`; the place in links through `rawurlencode()`; the week is a checked Monday.
- A shift crossing midnight is stored with the next day's end and shown on its start day as "22:00–06:00"; a role with no places is dropped by the Add shift reading, so no "0 of 0" pill is made.
- Remove stays off for a shift with a check-in or approved hours; the confirm counts signed and waiting volunteers once.

## What was left?
- The board's "N waiting" counts a swap waiting for approval with the waitlist (`pg_volunteer_board_shifts()`); the drawer tells them apart. Left as is: it still points the coordinator to something pending.

Related: docs/memory/core/volunteer-board.md, docs/memory/workflow/bug-hunt.md

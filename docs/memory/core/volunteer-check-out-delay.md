---
name: volunteer-check-out-delay
description: No volunteer check-out within 5 minutes of the check-in: scan page, Hours tab and the write all ask pg_volunteer_check_out_open()
module: volunteer_hours, volunteer_hours_view
---

## What is the rule?
- No check-out within 5 minutes of the check-in (`PG_VOLUNTEER_CHECK_OUT_AFTER_MINUTES` in `includes/fn/volunteer_hours.php`). The pure helper `pg_volunteer_check_out_open($check_in, $now)` answers it: false with no check-in, true from exactly 5:00 after it.
- Architect (2026-12-06): a wait after the check-in, not a "Check out now?" question.

## Where does it apply?
- Scan page (`volunteer_check_in.php`): `pg_volunteer_scan_step()` returns `checked_in` within the 5 minutes; the page shows "Checked in at 09:02." with no button. `pg_volunteer_scan_pick()` ranks `checked_in` with `check_out`, so a fresh check-in stays the pick over the next shift.
- Hours tab, list of the day (`pg_volunteer_day_html()`): no "Check out" button within the 5 minutes; the pill "Checked in 09:02" stays.
- The write (`pg_volunteer_check_write()`): its check-out UPDATE needs `check_in <= now - 5 minutes`, so a check-out sent sooner changes nothing, whoever sends it.

## Why?
- The scan page reloads with the big "Check out" where "Check in" was; a double tap or slow reload checked the volunteer out at once, the step became `done`, and the shift's hours hung on the clock minute (whole shift in the same minute, 1 minute in the next) (#13883).

Related: docs/memory/core/volunteer-hours.md

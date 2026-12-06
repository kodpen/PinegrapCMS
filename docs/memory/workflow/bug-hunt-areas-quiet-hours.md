---
name: bug-hunt-areas-quiet-hours
description: The bug hunt of Workspace quiet hours (2026-12-06): three faults fixed, the banner leak on another wake left as issue #13837, what read clean
---

## What was the area?
- A person's quiet hours: `includes/fn/quiet_hours.php`, `includes/workspace/api_quiet_hours.php`, the quiet hours parts of `includes/workspace/notify.php`, and `quietHoursPart()` in `assets/js/workspace.js`. Start files `workspace/quiet-hours.md`, `workspace/workspace-push-delay.md`, `api/api-workspace-quiet-hours.md`.

## What did it fix? (tests/quiet_hours_test.php)
- A range whose end falls in the hour the clock skips (00:00-02:30 in Europe/Berlin on 29 March) held the push until 03:30: `setTime()` moved the missing end an hour past the jump. The zone's clock changes are now candidate end moments in `pg_quiet_hours_left()`.
- A refused Start or End time put the focus on the hidden time input, so nothing was focused. `pgFields.focus()` now moves it to the drawn box.
- Cleared or shortened quiet hours still held the pushes already queued until the old end. Saving now times them again (`ws_quiet_hours_requeue()`, `pg_quiet_hours_send_after()`).

## What was left?
- Issue #13837: during quiet hours, any other push (a panel notification, a panel chat) wakes the device and the pending list in `includes/panel/notifications.php` draws the held Workspace bell rows as banners. The file lay outside the hunt.
- Saving with only "Also quiet on the days I do not work" ticked and no times clears the setting (the "cleared" toast): a range is needed for the days-off switch. Read as the setting's rule, not changed.
- A mention does not break through and a call still rings in quiet hours: decided or already asked (`decisions-made-workspace-35.md`, `bug-hunt-areas-workspace-calls.md`).

## What read clean?
- The range over midnight, the days off with a range over midnight, the fall-back hour, a zone that skips midnight (America/Havana), the look-ahead.
- The route's order (own words only, ready, check, dry run, write), its 403 / 422 / 503 answers, `GET /auth/me`'s key, the panel action, the person's zone falling back to the site's as the person card does.
- Not run: a database or a device; the fixes are checked by unit tests only.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/workspace/quiet-hours.md, docs/memory/workspace/workspace-push-delay.md

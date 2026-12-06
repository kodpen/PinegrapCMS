---
name: bug-hunt-areas-volunteer-hours
description: Bug hunt of volunteer check-in and hours (2026-12-06, PR #13879): what it fixed in volunteer_hours.php, the issues it opened, what read clean
module: volunteer_hours
---

## What was the area?
- `includes/fn/volunteer_hours.php`, `includes/fn/volunteer_hours_view.php`, root `volunteer_check_in.php` and `volunteer_certificate.php`, `includes/fn/volunteer_certificate.php`, with `tests/volunteer_hours_test.php` and `tests/volunteer_certificate_test.php`.
- Left alone: `volunteer_signup.php` and `volunteer_messages.php` (PR #13855 open).

## What did it fix? (PR #13879)
- A double press of "Send for approval" under "Add hours outside a shift" stored two rows. "Approve selected" then counted the hours twice. `pg_volunteer_outside_add()` now reads and writes under a lock per volunteer. If the same day, hours and note are still waiting from the last 10 minutes (`PG_VOLUNTEER_OUTSIDE_REPEAT_SECONDS`, `pg_volunteer_outside_repeat()`), it adds nothing and still answers that the hours were sent.
- Once a coordinator had approved a checked-in row, the phone still showed "Check out" until 4 hours after the end. Every press then failed with "the shift changed meanwhile". `pg_volunteer_scan_step()` now returns `done` for approved rows.

## What became an issue?
- #13882: a browser that opened a volunteer's link still checks them in and prints their certificate after "Send sign-up link" replaced the link. The fix lies in `volunteer.php` and `get_file.php`.
- #13883: a second tap right after "Check in" checks the volunteer out. The hours then count as the whole shift or as 1 minute. The fix needs the architect's decision.

## What read clean?
- The poster code: HMAC under `ENCRYPTION_KEY` with `hash_equals`, checked before any shift is read. The POST acts only on the row the scan picks for this browser's volunteers, and only after its form token.
- Check-in and check-out writes are conditional: a second phone changes nothing, and an approved row is never rewritten. A manual "Did not come" and the 30-minute pass both need `check_in IS NULL`, so they never mark someone who came.
- Approval recounts the queue on the POST and stamps each row once. The certificate sums only approved, signed rows, and a code holds only while the period's approved minutes reach it. The poster scan JavaScript opens only this site's check-in page.

Related: docs/memory/core/volunteer-hours.md, docs/memory/workflow/bug-hunt.md

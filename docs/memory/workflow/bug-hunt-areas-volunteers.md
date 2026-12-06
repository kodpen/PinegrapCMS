---
name: bug-hunt-areas-volunteers
description: The second bug hunt of volunteer programmes, sign-up and shifts (2026-12-05, PR #13795): three faults fixed, two issues, what read clean
---

## What was the area?
- `includes/fn/volunteer_programmes.php`, `volunteer_signup.php`, `volunteer_shifts.php`, with `volunteer_board.php`, `volunteer_report.php`, `edit_volunteer_programme.php`, `volunteer.php` and `includes/api/resources/volunteers.php` that call them.
- The first hunt of the area: `bug-hunt-areas-volunteer-shifts.md` (#11338).

## What did it fix? (PR #13795)
- A waiting row given up by Pause, Leave or Mark as left kept a cancel stamp, so the Report counted it as a late cancel (#11345 had fixed only "Leave the waitlist"). `_pg_volunteer_signup_give_up()` now stamps signed places only.
- Set-up gave a new role the key of a role removed earlier (keys came from the posted rows only), so the removed role's shift places and sign-ups showed up under the new role. `pg_volunteer_roles_input()` takes the keys used before (`pg_volunteer_role_keys_used()`: stored roles, shifts, sign-ups).
- "Call volunteers" and the job asked volunteers of a paused programme for a place their page never offers. `pg_volunteer_shift_call_ids()` gives nobody while the programme is paused.

## What became an issue?
- #13805: the coordinator's Pause kept the volunteer's coming places (reminded, but no check-in for a paused volunteer); fixed in #13840, it gives them up as Mark as left does.
- #13806: a waiting volunteer who comes to fit after the waitlist pass skipped them never gets the free place; others sign up ahead.

## What read clean?
- The shift lock and the conditional writes of sign-up, take, cancel, offer and keep; the swap approval's fit check; the link token and its hash.
- Fit reasons (free hours with 24:00, documents to the shift's last day, busy), the waitlist order, the cut-off, the show-up rate, the API's cursors and the programme list's week figures.
- Not fixed, low harm: a Turkish 3-letter day "Paz" in a free-days answer reads as Monday (`pg_volunteer_weekday()`).

Related: docs/memory/workflow/bug-hunt.md, docs/memory/core/volunteer-signup.md, docs/memory/workflow/bug-hunt-areas-volunteer-shifts.md

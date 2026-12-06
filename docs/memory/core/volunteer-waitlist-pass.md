---
name: volunteer-waitlist-pass
description: When the volunteer waitlist pass runs: at Sign up before a newcomer, after a volunteer's own place is given up, and in the general job for coming shifts with a free place
module: volunteer_signup, volunteer_messages
---

## What is the rule?
- A free place goes to the first waiting volunteer who fits (`core/volunteer-shift-rules.md`, `pg_volunteer_waitlist_pass()`); the write is `pg_volunteer_waitlist_write()` in `includes/fn/volunteer_signup.php`, under the shift's lock, with the "a place opened for you" e-mail and `shift.signed_up` (how `waitlist`) after the lock.
- Which roles of a shift may move someone: `pg_volunteer_waitlist_roles()` (pure): shift not started, fewer signed than the count, a waiting row with no `swap_from`.

## Where does the pass run?
- When a signed place is given up (Cancel, Pause, Leave, Mark as left), for its role, as before.
- At Sign up (`pg_volunteer_self_act()`), under the shift's lock and before the newcomer's choices are read: a waiting volunteer who fits takes the place first. When they took the last one, the newcomer's press is refused ("the shift changed meanwhile") and the page then offers the waitlist.
- After a volunteer's own signed place is given up (Cancel, a swap finished by Take this place or by Approve), `pg_volunteer_waitlist_own()` runs it for every role that volunteer waits on in a coming shift, each shift under its own lock (`pg_volunteer_waitlist_shift()`), after the first shift's lock is released: they are no longer busy at that hour.
- In the general job (`pg_volunteer_waitlist_run()`, first in `pg_volunteer_job_run()`): every coming shift with a waiting row, at most 200 a run (`PG_VOLUNTEER_PASS_ROWS`), nearest first, at any hour (only an e-mail goes). It catches a document renewed or any other change that makes a waiting volunteer fit.

## What was not chosen?
- No "Sign up" button for a waiting volunteer (the place would wait for a press) and no pass on a view of the page (a write on a read); architect, 2026-12-06 (`workflow/decisions-made-product-170.md`). Issue #13806.

## What was not verified?
- No database in the cloud session: the passes were not run against real rows; tests read the pure roles and the code's order (`tests/volunteer_waitlist_pass_test.php`).

Related: docs/memory/core/volunteer-signup.md, docs/memory/core/volunteer-shift-rules.md, docs/memory/core/volunteer-messages.md

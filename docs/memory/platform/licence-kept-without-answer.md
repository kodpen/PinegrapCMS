---
name: licence-kept-without-answer
description: A licence confirmed before stays on the licence card until its last day when the licence server does not answer (pg_license_state_kept()), and is asked again after 15 minutes
module: output
---

## What does the licence card show when the licence server does not answer?
- The licence the server confirmed before, until its last day: type, site rights, end date and the days left, counted from today. The avatar dot follows it.
- `license_check()` clears the session's state before it asks; `pg_license_state_kept($before, $status, $today)` (`includes/fn/output.php`, pure) gives back what to restore.
- The symptom it fixed (#18233): twelve hours into a session, with api.kodpen.com closed, a valid licence turned to "Unavailable" with "License verification failed due to technical reason…".

## What counts as no answer?
- Status '' of `pg_license_map_v1()`: a timeout, a 5xx, a 400, 413 or 422, a proxy's HTML page, a call refused before it left (`license-check.md`).
- Asked with the Site keeper's field `keeper` and answered 400, 413 or 422, the check is asked once more without it (`pg_license_verify_ask()`).

## What is not kept?
- A refusal (`error`: unknown key, suspended, seats full, closed access) replaces the state at once.
- A licence whose last day has passed, and a state without `source` 'v1' (the old server): the card shows the technical failure.
- Nothing outlives the session: a new sign-in during the outage has no state to keep. A changed key or Hostname empties the state of the session that saved it (`general.save.php`).

## When is the server asked again?
- After 15 minutes, as after any failed attempt: `kept` in the session's licence state makes `pg_license_check_due()` use the short wait although the status is `success`. The next check clears the mark; an answer then counts for 12 hours.

## How is it tested without the server?
- `tests/license_kept_test.php`; `tests/helpers/license_check_run.php` runs `license_check()` in a process of its own (it asks once a process) with a `PG_VENDOR_API_URL` no call is made to.

Related: docs/memory/platform/license-check.md

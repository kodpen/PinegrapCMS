---
name: workspace-calendar-write-refused
description: Google/Outlook calendar writer (calendar_sync.php): one event the service refuses, two runs at once, and Stop writing or the plans switch pressed while a run is going
---

## What happens when the service refuses one event?
- `ws_calsync_event_refused()` (pure): 400, 409, 413 and 422 are about the event; the run goes on with the others (`ws_calsync_write_calls()`, tested with stubbed calls). Any other failure (401, 403 and 429 rate limits, 404, 5xx, no answer) ends the run, tried again an hour later.
- The refused event keeps `WS_CALSYNC_REFUSED` in place of its hash: `ws_calsync_plan()` tries it again after all others and does not count it in `left`. The error shows on the card.
- Before #17571 the first refusal ended the run, so every event after it, and the person's plans, were never written.

## What if two runs meet?
- `ws_calsync_alone()` holds a named lock per person (GET_LOCK with the database's name): the job skips the person, "Write now" says "Your calendar is being written right now. Please try again in a moment.", turning writing on waits up to 10 seconds.
- Before, two runs could each make a plans calendar, and the last save lost what the other had written.

## What if the person switches writing off during a run?
- Stop writing and the plans switch do not wait for the lock. When the run ends, `ws_calsync_run_state()` (pure, tested) lays the stored entry over its own copy: no entry stays no entry, a stopped tasks part stays stopped, a changed plans switch stays changed and sets `left` to 1.
- Before, the run saved the copy it had begun with, and writing was on again without the person knowing.

Related: docs/memory/workspace/workspace-calendar-write.md, docs/memory/workspace/workspace-calendar-write-job.md. Test: `tests/workspace_calendar_sync_test.php`.

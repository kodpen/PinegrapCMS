---
name: site-keeper-day-changes
description: What a run says and does when the site's "Changes a day" (Site Settings, Assistant jobs in flows) is used up: the one sentence for the Site keeper and a flow, a new record, "This week", the next day
---

## What does a run say when the site's day is used up?
- "The site's changes of the day are used up (200, Site Settings, Assistant jobs in flows). It goes on tomorrow." `ws_assist_day_used_said()` (`assist_card.php`) is the only place of the sentence: the card, the run record, the keeper's summary, "Latest runs" and "This week" take it from there. The figure is the setting's.
- Architect (2026-12-28): the box's own "Most changes" keeps its own sentence, "The job reached its limit of changes."; no mail, no other limit, and nothing promises that what was missed is made up.
- Symptom before: both limits read "The job reached its limit of changes.", so a keeper with "Most changes" 20 and three changes looked broken and nobody found the setting.

## How are the two limits told apart?
- `ws_assist_log()` adds `of` "day" and `day` (the setting then) to a line `stopped` with why `changes`: `ws_assist_changes_stop()` (pure) compares the box's figure with `ws_assist_changes_cap()`. Whoever logs the stop gives only the why. A line written before has no `of` and reads as the box's.
- "Changes a day" 0 reads as the job's own limit: nothing goes on tomorrow there.

## What does a run do then? (sandbox, stand-in model, 2026-12-29, confirmed 1)
- A change of a record there is: "Left unfinished" with the sentence, nothing proposed.
- A new record: the same. `ws_assist_rn_over()` refuses it in the job's own words and the run logs the stop; the summary still says "A new record could not be made." (beside one it made: "One more proposal for a new record was not accepted."). Before it read "Nothing to do" with no reason.
- No mail, no failure of the duty, no pause: a used-up day is a wait.
- The next day the duty goes on at its next start; the start that was cut is not made up.
- The day is the site's: what the keeper used up stops a person's flow too, and the other way round.

## What does "This week" show?
- The sentence above the duties while nothing is left of the day (`ws_keeper_week_day_used()`); not while the keeper is paused or has no duty, as nothing starts then. Drawn with the page.

Tests: `tests/workspace_assist_limits_test.php`, `tests/workspace_flow_assist_record_new_test.php`, `tests/site_keeper_week_screen_test.php`.
Related: docs/memory/workspace/workspace-flows-assist-limits.md, docs/memory/workspace/site-keeper-allowance.md, docs/memory/workspace/keeper-week-screen.md
